<?php

namespace App\Services;

use App\Models\UserTag;
use Illuminate\Support\Facades\DB;

/**
 * 用户标签：手动给用户打标签，用于筛选、批量操作和群发。
 */
class UserTagService
{
    public const MAX_LENGTH = 32;
    public const MAX_PER_USER = 20;

    /**
     * 清洗标签：去空白、去重、限制长度，不允许逗号（前端用逗号分隔输入）
     * @param mixed $tags
     * @return list<string>
     */
    public static function normalize(mixed $tags): array
    {
        if (is_string($tags)) {
            $tags = preg_split('/[,，\n]/u', $tags) ?: [];
        }
        if (!is_array($tags)) {
            return [];
        }
        $out = [];
        foreach ($tags as $tag) {
            if (!is_scalar($tag)) {
                continue;
            }
            $tag = trim(preg_replace('/\s+/u', ' ', str_replace([',', '，'], ' ', (string) $tag)) ?? '');
            if ($tag === '') {
                continue;
            }
            $out[mb_substr($tag, 0, self::MAX_LENGTH)] = true;
        }
        return array_keys($out);
    }

    /** 全部标签和人数，按人数倒序 */
    public static function all(): array
    {
        return UserTag::query()->select('tag', DB::raw('count(*) as count'))
            ->groupBy('tag')->orderByDesc('count')->orderBy('tag')->limit(500)
            ->get()->map(fn ($r) => ['tag' => (string) $r->tag, 'count' => (int) $r->getAttribute('count')])->all();
    }

    /**
     * @param list<int> $userIds
     * @return array<int, list<string>>
     */
    public static function forUsers(array $userIds): array
    {
        $map = [];
        if (!$userIds) {
            return $map;
        }
        UserTag::whereIn('user_id', $userIds)->orderBy('id')->get(['user_id', 'tag'])
            ->each(function (UserTag $t) use (&$map) {
                $map[$t->user_id][] = $t->tag;
            });
        return $map;
    }

    /** 覆盖设置一个用户的标签 @param list<string> $tags */
    public static function set(int $userId, array $tags): void
    {
        $tags = array_slice($tags, 0, self::MAX_PER_USER);
        DB::transaction(function () use ($userId, $tags) {
            UserTag::where('user_id', $userId)->whereNotIn('tag', $tags ?: [''])->delete();
            self::add([$userId], $tags);
        });
    }

    /**
     * 给一批用户加标签（已有的跳过）
     * @param list<int> $userIds
     * @param list<string> $tags
     */
    public static function add(array $userIds, array $tags): int
    {
        if (!$userIds || !$tags) {
            return 0;
        }
        $now = time();
        $rows = [];
        foreach ($userIds as $id) {
            foreach ($tags as $tag) {
                $rows[] = ['user_id' => $id, 'tag' => $tag, 'created_at' => $now];
            }
        }
        $added = 0;
        foreach (array_chunk($rows, 1000) as $chunk) {
            $added += UserTag::insertOrIgnore($chunk);
        }
        return $added;
    }

    /**
     * @param list<int> $userIds
     * @param list<string> $tags
     */
    public static function remove(array $userIds, array $tags): int
    {
        if (!$userIds || !$tags) {
            return 0;
        }
        return UserTag::whereIn('user_id', $userIds)->whereIn('tag', $tags)->delete();
    }

    /** 重命名或合并标签（新名字已存在时合并） */
    public static function rename(string $from, string $to): int
    {
        if ($from === $to) {
            return 0;
        }
        return DB::transaction(function () use ($from, $to) {
            $ids = UserTag::where('tag', $from)->pluck('user_id')->all();
            self::add(array_map('intval', $ids), [$to]);
            return UserTag::where('tag', $from)->delete();
        });
    }

    public static function delete(string $tag): int
    {
        return UserTag::where('tag', $tag)->delete();
    }
}
