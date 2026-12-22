<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserGenerate;
use App\Http\Requests\Admin\UserSendMail;
use App\Http\Requests\Admin\UserUpdate;
use App\Jobs\SendEmailJob;
use App\Models\MailSchedule;
use App\Models\Plan;
use App\Models\BalanceLog;
use App\Models\User;
use App\Models\UserTag;
use App\Services\UserTagService;
use App\Services\BalanceLogService;
use App\Services\DeviceStateService;
use App\Services\SubscribeLogService;
use App\Services\NodeConnectionLogService;
use App\Services\AuthService;
use App\Services\NodeSyncService;
use App\Services\Plugin\HookManager;
use App\Services\UserService;
use App\Services\UserTimelineService;
use App\Support\AdminPermission;
use App\Traits\QueryOperators;
use App\Utils\Helper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserController extends Controller
{
    use QueryOperators;

    public function resetSecret(Request $request)
    {
        $user = User::find($request->input('id'));
        if (!$user)
            return $this->fail([400202, '用户不存在']);
        if ($user->is_admin && !AdminPermission::isSuper($request->user())) {
            return $this->fail([403, '只有超级管理员可以修改管理员账号']);
        }
        $user->token = Helper::guid();
        $user->uuid = Helper::guid(true);
        $result = $user->save();

        if ($result) {
            HookManager::call('admin.user.secret.reset', [
                'user' => $user,
                'request' => $request,
            ]);
        }

        return $this->success($result);
    }

    // Apply filters and sorts to the query builder.
    private function applyFiltersAndSorts(Request $request, Builder|QueryBuilder $builder): void
    {
        $this->applyFilters($request, $builder);
        $this->applySorting($request, $builder);
    }

    // Apply filters to the query builder.
    private function applyFilters(Request $request, Builder|QueryBuilder $builder): void
    {
        if (!$request->has('filter')) {
            return;
        }

        collect($request->input('filter'))->each(function ($filter) use ($builder) {
            $field = $filter['id'];
            $value = $filter['value'];
            $logic = strtolower($filter['logic'] ?? 'and');

            if ($logic === 'or') {
                $builder->orWhere(function ($query) use ($field, $value) {
                    $this->buildFilterQuery($query, $field, $value);
                });
            } else {
                $builder->where(function ($query) use ($field, $value) {
                    $this->buildFilterQuery($query, $field, $value);
                });
            }
        });
    }

    // Build one filter query condition.
    private function buildFilterQuery(Builder|QueryBuilder $query, string $field, mixed $value): void
    {
        // 标签：数组 = 有其中任一标签；"none:" = 没有任何标签；其它字符串 = 有这个标签
        if ($field === 'tag') {
            $idColumn = (new User())->getTable() . '.id';
            if ($value === 'none:') {
                $query->whereNotIn($idColumn, fn ($q) => $q->select('user_id')->from('v2_user_tag'));
                return;
            }
            $tags = is_array($value)
                ? UserTagService::normalize($value)
                : UserTagService::normalize(preg_replace('/^(eq|like):/', '', (string) $value));
            $query->whereIn($idColumn, fn ($q) => $q->select('user_id')->from('v2_user_tag')->whereIn('tag', $tags ?: ['']));
            return;
        }
        // 处理关联查询
        if (str_contains($field, '.')) {
            if (!method_exists($query, 'whereHas')) {
                return;
            }
            [$relation, $relationField] = explode('.', $field);
            $query->whereHas($relation, function ($q) use ($relationField, $value) {
                if (is_array($value)) {
                    $values = $relationField === 'email'
                        ? array_map(static fn ($value) => User::normalizeEmail((string) $value), $value)
                        : $value;
                    $q->whereIn($relationField, $values);
                } elseif (is_string($value) && str_contains($value, ':')) {
                    [$operator, $filterValue] = explode(':', $value, 2);
                    if ($relationField === 'email') {
                        $filterValue = User::normalizeEmail($filterValue);
                    }
                    $this->applyQueryCondition($q, $relationField, $operator, $filterValue);
                } else {
                    $filterValue = $relationField === 'email' ? User::normalizeEmail((string) $value) : $value;
                    $q->where($relationField, 'like', "%{$filterValue}%");
                }
            });
            return;
        }

        // 处理数组值的 'in' 操作
        if (is_array($value)) {
            $values = $field === 'email'
                ? array_map(static fn ($value) => User::normalizeEmail((string) $value), $value)
                : $value;
            $query->whereIn($field === 'group_ids' ? 'group_id' : $field, $values);
            return;
        }

        // 处理基于运算符的过滤
        if (!is_string($value) || !str_contains($value, ':')) {
            $filterValue = $field === 'email' ? User::normalizeEmail((string) $value) : $value;
            $query->where($field, 'like', "%{$filterValue}%");
            return;
        }

        [$operator, $filterValue] = explode(':', $value, 2);
        if ($field === 'email') {
            $filterValue = User::normalizeEmail($filterValue);
        }

        // 转换数字字符串为适当的类型
        if (is_numeric($filterValue)) {
            $filterValue = strpos($filterValue, '.') !== false
                ? (float) $filterValue
                : (int) $filterValue;
        }

        // 处理计算字段
        $queryField = match ($field) {
            'total_used' => DB::raw('(u + d)'),
            default => $field
        };

        $this->applyQueryCondition($query, $queryField, $operator, $filterValue);
    }

    // Apply sorting rules to the query builder.
    private function applySorting(Request $request, Builder|QueryBuilder $builder): void
    {
        if (!$request->has('sort')) {
            return;
        }

        collect($request->input('sort'))->each(function ($sort) use ($builder) {
            $field = $sort['id'];
            $direction = $sort['desc'] ? 'DESC' : 'ASC';
            $builder->orderBy($field, $direction);
        });
    }

    // Resolve bulk operation scope and normalize user_ids.
    private function resolveScope(Request $request): array
    {
        $scope = $request->input('scope');
        $userIds = $request->input('user_ids');

        $hasSelection = is_array($userIds) && count(array_filter($userIds, static fn($v) => is_numeric($v))) > 0;
        $hasFilter = $request->has('filter') && !empty($request->input('filter'));

        if (!in_array($scope, ['selected', 'filtered', 'all'], true)) {
            if ($hasSelection) {
                $scope = 'selected';
            } elseif ($hasFilter) {
                $scope = 'filtered';
            } else {
                $scope = 'all';
            }
        }

        $normalizedIds = [];
        if ($scope === 'selected') {
            $normalizedIds = is_array($userIds) ? $userIds : [];
            $normalizedIds = array_values(array_unique(array_map(static function ($v) {
                return is_numeric($v) ? (int) $v : null;
            }, $normalizedIds)));
            $normalizedIds = array_values(array_filter($normalizedIds, static fn($v) => is_int($v)));
        }

        return [
            'scope' => $scope,
            'user_ids' => $normalizedIds,
        ];
    }

    // Fetch paginated user list (filters + sorting).
    public function fetch(Request $request)
    {
        $current = $request->input('current', 1);
        $pageSize = $request->input('pageSize', 10);

        $userModel = User::query()
            ->with(['plan:id,name', 'invite_user:id,email', 'group:id,name'])
            ->select((new User())->getTable() . '.*')
            ->selectRaw('(u + d) as total_used');

        $userModel = HookManager::filter('admin.user.fetch.query', $userModel, $request);

        $this->applyFiltersAndSorts($request, $userModel);

        $users = $userModel->orderBy('id', 'desc')
            ->paginate($pageSize, ['*'], 'page', $current);

        $pageIds = $users->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $tags = UserTagService::forUsers($pageIds);
        $subDevices = SubscribeLogService::deviceCounts($pageIds);
        $onlineIps = app(DeviceStateService::class)->getUsersDevices($pageIds);
        $users->getCollection()->transform(function ($user) use ($tags, $subDevices, $onlineIps): array {
            $row = self::transformUserData($user);
            $row['tags'] = $tags[$user->id] ?? [];
            $row['subscribe_devices'] = $subDevices[$user->id] ?? 0;
            $row['online_ips'] = $onlineIps[$user->id] ?? [];
            return $row;
        });

        return $this->paginate($users);
    }

    // Transform user fields for API response.
    public static function transformUserData(User $user): array
    {
        $model = $user;
        $user = $user->toArray();
        $user['balance'] = $user['balance'] / 100;
        $user['commission_balance'] = $user['commission_balance'] / 100;
        $user['subscribe_url'] = Helper::getSubscribeUrl($user['token']);
        return HookManager::filter('admin.user.transform', $user, $model);
    }

    public function getUserInfoById(Request $request)
    {
        $request->validate([
            'id' => 'required|numeric'
        ], [
            'id.required' => '用户ID不能为空'
        ]);
        $user = User::find($request->input('id'))->load('invite_user');
        $user = HookManager::filter('admin.user.detail', $user, $request);
        $data = $user instanceof User ? $user->toArray() : (array) $user;
        $id = (int) $request->input('id');
        $data['tags'] = UserTagService::forUsers([$id])[$id] ?? [];
        $data['subscribe_devices'] = SubscribeLogService::deviceCounts([$id])[$id] ?? 0;
        $data['online_ips'] = app(DeviceStateService::class)->getUsersDevices([$id])[$id] ?? [];
        return $this->success($data);
    }

    public function setInviteUser(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|integer|exists:App\\Models\\User,id',
            'invite_user_id' => 'nullable|integer|different:id|exists:App\\Models\\User,id',
        ]);
        $parent = $data['invite_user_id'] ?? null;
        $visited = [(int) $data['id']];
        for ($cursor = $parent; $cursor; $cursor = User::find($cursor)?->invite_user_id) {
            if (in_array((int) $cursor, $visited, true)) {
                return $this->fail([422, '邀请关系不能形成循环']);
            }
            $visited[] = (int) $cursor;
        }
        User::findOrFail($data['id'])->update(['invite_user_id' => $parent]);
        return $this->success(true);
    }

    public function update(UserUpdate $request)
    {
        $params = $request->validated();

        $user = User::find($request->input('id'));
        if (!$user) {
            return $this->fail([400202, '用户不存在']);
        }
        if ($error = $this->adminEditError($request, $user, $params)) {
            return $this->fail([403, $error]);
        }
        if (isset($params['email'])) {
            $existingUser = User::byEmail($params['email'])->first();
            if ($existingUser && $existingUser->id !== $user->id) {
                return $this->fail([400201, '邮箱已被使用']);
            }
        }
        // 处理密码
        if (isset($params['password'])) {
            $params['password'] = password_hash($params['password'], PASSWORD_DEFAULT);
            $params['password_algo'] = NULL;
        } else {
            unset($params['password']);
        }
        // 处理订阅计划
        if (isset($params['plan_id'])) {
            $plan = Plan::find($params['plan_id']);
            if (!$plan) {
                return $this->fail([400202, '订阅计划不存在']);
            }
            $params['group_id'] = $plan->group_id;
        }
        // 处理邀请用户
        if ($request->input('invite_user_email') && $inviteUser = User::byEmail($request->input('invite_user_email'))->first()) {
            $params['invite_user_id'] = $inviteUser->id;
        } else {
            $params['invite_user_id'] = null;
        }

        if (isset($params['banned']) && (int) $params['banned'] === 1) {
            $authService = new AuthService($user);
            $authService->removeAllSessions();
        }
        if (isset($params['balance'])) {
            $params['balance'] = (int) round($params['balance'] * 100);
        }
        if (isset($params['commission_balance'])) {
            $params['commission_balance'] = (int) round($params['commission_balance'] * 100);
        }

        $params = HookManager::filter('admin.user.update.params', $params, $request, $user);

        HookManager::call('admin.user.update.before', [
            'user' => $user,
            'params' => $params,
            'request' => $request,
        ]);

        try {
            $remark = trim((string) $request->input('balance_remark', ''));
            BalanceLogService::with(
                [
                    'type' => BalanceLog::TYPE_ADMIN,
                    'operator_id' => $request->user()?->id,
                    'remark' => $remark !== '' ? $remark : '后台编辑用户',
                ],
                fn () => $user->update($params)
            );
        } catch (\Exception $e) {
            Log::error($e);
            return $this->fail([500, '保存失败']);
        }

        HookManager::call('admin.user.update.after', [
            'user' => $user->refresh(),
            'params' => $params,
            'request' => $request,
        ]);

        return $this->success(true);
    }

    // Export users to CSV.
    public function dumpCSV(Request $request)
    {
        ini_set('memory_limit', '-1');
        gc_enable(); // 启用垃圾回收

        $scopeInfo = $this->resolveScope($request);
        $scope = $scopeInfo['scope'];
        $userIds = $scopeInfo['user_ids'];

        if ($scope === 'selected') {
            if (empty($userIds)) {
                return $this->fail([422, 'user_ids不能为空']);
            }
        }

        // 优化查询：使用with预加载plan关系，避免N+1问题
        $query = User::query()
            ->with('plan:id,name')
            ->orderBy('id', 'asc')
            ->select([
                'email',
                'balance',
                'commission_balance',
                'transfer_enable',
                'u',
                'd',
                'expired_at',
                'token',
                'plan_id'
            ]);

        if ($scope === 'selected') {
            $query->whereIn('id', $userIds);
        } elseif ($scope === 'filtered') {
            $this->applyFiltersAndSorts($request, $query);
        } // all: ignore filter/sort

        $filename = 'users_' . date('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            // 打开输出流
            $output = fopen('php://output', 'w');

            // 添加BOM标记，确保Excel正确显示中文
            fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // 写入CSV头部
            fputcsv($output, [
                '邮箱',
                '余额',
                '推广佣金',
                '总流量',
                '剩余流量',
                '套餐到期时间',
                '订阅计划',
                '订阅地址'
            ]);

            // 分批处理数据以减少内存使用
            $query->chunk(500, function ($users) use ($output) {
                foreach ($users as $user) {
                    try {
                        $row = [
                            $user->email,
                            number_format($user->balance / 100, 2),
                            number_format($user->commission_balance / 100, 2),
                            Helper::trafficConvert($user->transfer_enable),
                            Helper::trafficConvert($user->transfer_enable - ($user->u + $user->d)),
                            $user->expired_at ? date('Y-m-d H:i:s', $user->expired_at) : '长期有效',
                            $user->plan ? $user->plan->name : '无订阅',
                            Helper::getSubscribeUrl($user->token)
                        ];
                        fputcsv($output, $row);
                    } catch (\Exception $e) {
                        Log::error('CSV导出错误: ' . $e->getMessage(), [
                            'user_id' => $user->id,
                            'email' => $user->email
                        ]);
                        continue; // 继续处理下一条记录
                    }
                }

                // 清理内存
                gc_collect_cycles();
            });

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"'
        ]);
    }

    public function generate(UserGenerate $request)
    {
        if ($request->input('email_prefix')) {
            // If generate_count is specified with email_prefix, generate multiple users with incremented emails
            if ($request->input('generate_count')) {
                return $this->multiGenerateWithPrefix($request);
            }
            
            // Single user generation with email_prefix
            $email = User::normalizeEmail($request->input('email_prefix') . '@' . $request->input('email_suffix'));

            if (User::byEmail($email)->exists()) {
                return $this->fail([400201, '邮箱已存在于系统中']);
            }

            $userService = app(UserService::class);
            $user = $userService->createUser([
                'email' => $email,
                'password' => $request->input('password') ?? $email,
                'plan_id' => $request->input('plan_id'),
                'expired_at' => $request->input('expired_at'),
            ]);

            if (!$user->save()) {
                return $this->fail([500, '生成失败']);
            }
            return $this->success(true);
        }

        if ($request->input('generate_count')) {
            return $this->multiGenerate($request);
        }
    }

    private function multiGenerate(Request $request)
    {
        $userService = app(UserService::class);
        $usersData = [];

        for ($i = 0; $i < $request->input('generate_count'); $i++) {
            $email = User::normalizeEmail(Helper::randomChar(6) . '@' . $request->input('email_suffix'));
            $usersData[] = [
                'email' => $email,
                'password' => $request->input('password') ?? $email,
                'plan_id' => $request->input('plan_id'),
                'expired_at' => $request->input('expired_at'),
            ];
        }



        try {
            DB::beginTransaction();
            $users = [];
            foreach ($usersData as $userData) {
                $user = $userService->createUser($userData);
                $user->save();
                $users[] = $user;
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->fail([500, '生成失败']);
        }

        // 判断是否导出 CSV
        if ($request->input('download_csv')) {
            $headers = [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="users.csv"',
            ];
            $callback = function () use ($users, $request) {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['账号', '密码', '过期时间', 'UUID', '创建时间', '订阅地址']);
                foreach ($users as $user) {
                    $user = $user->refresh();
                    $expireDate = $user['expired_at'] === NULL ? '长期有效' : date('Y-m-d H:i:s', $user['expired_at']);
                    $createDate = date('Y-m-d H:i:s', $user['created_at']);
                    $password = $request->input('password') ?? $user['email'];
                    $subscribeUrl = Helper::getSubscribeUrl($user['token']);
                    fputcsv($handle, [$user['email'], $password, $expireDate, $user['uuid'], $createDate, $subscribeUrl]);
                }
                fclose($handle);
            };
            return response()->streamDownload($callback, 'users.csv', $headers);
        }

        // 默认返回 JSON
        $data = collect($users)->map(function ($user) use ($request) {
            return [
                'email' => $user['email'],
                'password' => $request->input('password') ?? $user['email'],
                'expired_at' => $user['expired_at'] === NULL ? '长期有效' : date('Y-m-d H:i:s', $user['expired_at']),
                'uuid' => $user['uuid'],
                'created_at' => date('Y-m-d H:i:s', $user['created_at']),
                'subscribe_url' => Helper::getSubscribeUrl($user['token']),
            ];
        });
        return response()->json([
            'code' => 0,
            'message' => '批量生成成功',
            'data' => $data,
        ]);
    }

    private function multiGenerateWithPrefix(Request $request)
    {
        $userService = app(UserService::class);
        $usersData = [];
        $emailPrefix = $request->input('email_prefix');
        $emailSuffix = $request->input('email_suffix');
        $generateCount = $request->input('generate_count');

        // Check if any of the emails with prefix already exist
        for ($i = 1; $i <= $generateCount; $i++) {
            $email = User::normalizeEmail($emailPrefix . '_' . $i . '@' . $emailSuffix);
            if (User::byEmail($email)->exists()) {
                return $this->fail([400201, '邮箱 ' . $email . ' 已存在于系统中']);
            }
        }

        // Generate user data for batch creation
        for ($i = 1; $i <= $generateCount; $i++) {
            $email = User::normalizeEmail($emailPrefix . '_' . $i . '@' . $emailSuffix);
            $usersData[] = [
                'email' => $email,
                'password' => $request->input('password') ?? $email,
                'plan_id' => $request->input('plan_id'),
                'expired_at' => $request->input('expired_at'),
            ];
        }

        try {
            DB::beginTransaction();
            $users = [];
            foreach ($usersData as $userData) {
                $user = $userService->createUser($userData);
                $user->save();
                $users[] = $user;
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->fail([500, '生成失败']);
        }

        // 判断是否导出 CSV
        if ($request->input('download_csv')) {
            $headers = [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="users.csv"',
            ];
            $callback = function () use ($users, $request) {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['账号', '密码', '过期时间', 'UUID', '创建时间', '订阅地址']);
                foreach ($users as $user) {
                    $user = $user->refresh();
                    $expireDate = $user['expired_at'] === NULL ? '长期有效' : date('Y-m-d H:i:s', $user['expired_at']);
                    $createDate = date('Y-m-d H:i:s', $user['created_at']);
                    $password = $request->input('password') ?? $user['email'];
                    $subscribeUrl = Helper::getSubscribeUrl($user['token']);
                    fputcsv($handle, [$user['email'], $password, $expireDate, $user['uuid'], $createDate, $subscribeUrl]);
                }
                fclose($handle);
            };
            return response()->streamDownload($callback, 'users.csv', $headers);
        }

        // 默认返回 JSON
        $data = collect($users)->map(function ($user) use ($request) {
            return [
                'email' => $user['email'],
                'password' => $request->input('password') ?? $user['email'],
                'expired_at' => $user['expired_at'] === NULL ? '长期有效' : date('Y-m-d H:i:s', $user['expired_at']),
                'uuid' => $user['uuid'],
                'created_at' => date('Y-m-d H:i:s', $user['created_at']),
                'subscribe_url' => Helper::getSubscribeUrl($user['token']),
            ];
        });
        return response()->json([
            'code' => 0,
            'message' => '批量生成成功',
            'data' => $data,
        ]);
    }

    public function sendMail(UserSendMail $request)
    {
        $scopeInfo = $this->resolveScope($request);
        if ($scopeInfo['scope'] === 'selected' && empty($scopeInfo['user_ids'])) {
            return $this->fail([422, 'user_ids不能为空']);
        }

        // 定时群发：存起来，由 mail:send-scheduled 到点发送；按筛选条件选人时，条件在发送那一刻重新计算
        $sendAt = (int) $request->input('send_at', 0);
        if ($sendAt > 0) {
            if ($sendAt < time() + 60) {
                return $this->fail([422, '定时发送时间至少要在 1 分钟后']);
            }
            if ($sendAt > time() + 90 * 86400) {
                return $this->fail([422, '定时发送时间不能超过 90 天']);
            }
            $schedule = MailSchedule::create([
                'subject' => (string) $request->input('subject'),
                'content' => (string) $request->input('content'),
                'payload' => $request->only(['scope', 'user_ids', 'filter', 'sort', 'sort_type']),
                'scope_text' => mb_substr((string) $request->input('scope_text', ''), 0, 255),
                'send_at' => $sendAt,
                'status' => MailSchedule::STATUS_PENDING,
                'admin_id' => $request->user()?->id,
            ]);
            return $this->success(['scheduled_id' => $schedule->id, 'send_at' => $sendAt]);
        }

        $this->queueMassMail($request);
        return $this->success(true);
    }

    /**
     * 按请求里的范围（selected / filtered / all）给用户逐个排队发群发邮件，返回排队的封数。
     * 立即发送和定时发送（mail:send-scheduled）共用。
     */
    public function queueMassMail(Request $request): int
    {
        ini_set('memory_limit', '-1');
        $scopeInfo = $this->resolveScope($request);
        $scope = $scopeInfo['scope'];
        $userIds = $scopeInfo['user_ids'];
        if ($scope === 'selected' && empty($userIds)) {
            return 0;
        }

        $sortType = in_array($request->input('sort_type'), ['ASC', 'DESC']) ? $request->input('sort_type') : 'DESC';
        $sort = $request->input('sort') ? $request->input('sort') : 'created_at';

        $builder = User::query()
            ->with('plan:id,name')
            ->orderBy('id', 'desc');

        if ($scope === 'filtered') {
            // filtered: apply filters/sort
            $builder->orderBy($sort, $sortType);
            $this->applyFiltersAndSorts($request, $builder);
        } elseif ($scope === 'selected') {
            $builder->whereIn('id', $userIds);
        } // all: ignore filter/sort

        $subject = $request->input('subject');
        $content = $request->input('content');
        $appName = admin_setting('app_name', 'XBoard');
        $appUrl = admin_setting('app_url');

        $chunkSize = 1000;
        $queued = 0;

        $builder->chunk($chunkSize, function ($users) use ($subject, $content, $appName, $appUrl, &$queued) {
            foreach ($users as $user) {
                $queued++;
                $vars = [
                    'app.name' => $appName,
                    'app.url' => $appUrl,
                    'now' => now()->format('Y-m-d H:i:s'),
                    'user.id' => $user->id,
                    'user.email' => $user->email,
                    'user.uuid' => $user->uuid,
                    'user.plan_name' => $user->plan?->name ?? '',
                    'user.expired_at' => $user->expired_at ? date('Y-m-d H:i:s', $user->expired_at) : '',
                    'user.transfer_enable' => (int) ($user->transfer_enable ?? 0),
                    'user.transfer_used' => (int) (($user->u ?? 0) + ($user->d ?? 0)),
                    'user.transfer_left' => (int) (($user->transfer_enable ?? 0) - (($user->u ?? 0) + ($user->d ?? 0))),
                ];

                $templateValue = [
                    'name' => $appName,
                    'url' => $appUrl,
                    'content' => $content,
                    'vars' => $vars,
                    'content_mode' => 'text',
                ];

                dispatch(new SendEmailJob([
                    'email' => $user->email,
                    'subject' => $subject,
                    'template_name' => 'notify',
                    'template_value' => $templateValue
                ], 'send_email_mass'));
            }
        });

        return $queued;
    }

    /** 用户时间线：订单、工单、流量重置、礼品卡、佣金、邮件和后台操作按时间合在一起 */
    public function timeline(Request $request, UserTimelineService $service)
    {
        $user = User::find((int) $request->input('id'));
        if (!$user) {
            return $this->fail([400202, '用户不存在']);
        }
        return $this->success($service->build($user));
    }

    /** 订阅拉取记录（最近 50 条）+ 24 小时 / 7 天内不同 IP 数 */
    public function subscribeLog(Request $request)
    {
        $id = (int) $request->input('id');
        if (!User::whereKey($id)->exists()) {
            return $this->fail([400202, '用户不存在']);
        }
        return $this->success(SubscribeLogService::forUser($id));
    }

    /** 节点连接记录（真实连接源 IP，按用户+节点+IP 合并）+ 24 小时 / 7 天内不同连接 IP 数 */
    public function nodeConnectionLog(Request $request)
    {
        $id = (int) $request->input('id');
        if (!User::whereKey($id)->exists()) {
            return $this->fail([400202, '用户不存在']);
        }
        return $this->success(NodeConnectionLogService::forUser($id));
    }

    /** 某个用户的登录记录（复用账号安全页的查询） */
    public function loginLog(Request $request)
    {
        $request->validate(['id' => 'required|integer']);
        $request->merge(['user_id' => (int) $request->input('id'), 'email' => null]);
        return app(SecurityController::class)->loginLog($request);
    }

    /**
     * 编辑用户时的管理员保护：非超级管理员不能改管理员账号、不能授予管理员；
     * 不能取消自己的管理员身份，也不能让系统里没有超级管理员。
     *
     * @param array<string, mixed> $params
     */
    private function adminEditError(Request $request, User $target, array $params): ?string
    {
        /** @var User $actor */
        $actor = $request->user();
        $grantAdmin = array_key_exists('is_admin', $params) && (bool) $params['is_admin'] && !$target->is_admin;
        $revokeAdmin = array_key_exists('is_admin', $params) && !(bool) $params['is_admin'] && $target->is_admin;
        $staffChange = array_key_exists('is_staff', $params) && (bool) $params['is_staff'] !== (bool) $target->is_staff;
        if (!AdminPermission::isSuper($actor)) {
            if ($target->is_admin || $grantAdmin || $staffChange) {
                return '只有超级管理员可以修改管理员账号或授予管理员身份';
            }
            return null;
        }
        if ($revokeAdmin && $target->id === $actor->id) {
            return '不能取消自己的管理员身份';
        }
        if ($revokeAdmin && AdminPermission::isSuper($target) && AdminPermission::superCount() <= 1) {
            return '至少要保留一个超级管理员';
        }
        return null;
    }

    /** 某个用户最近的余额流水 */
    public function balanceLog(Request $request)
    {
        $id = (int) $request->input('id');
        $logs = BalanceLog::where('user_id', $id)->orderByDesc('id')->limit(20)->get();
        $operatorEmails = User::whereIn('id', $logs->pluck('operator_id')->filter()->unique())->pluck('email', 'id');
        return $this->success($logs->map(fn ($log) => [
            'id' => $log->id,
            'type' => $log->type,
            'type_name' => BalanceLog::TYPE_NAMES[$log->type] ?? $log->type,
            'amount' => (int) $log->amount,
            'balance_after' => (int) $log->balance_after,
            'trade_no' => $log->trade_no,
            'operator_email' => $log->operator_id ? ($operatorEmails[$log->operator_id] ?? null) : null,
            'remark' => $log->remark,
            'created_at' => (int) $log->getRawOriginal('created_at'),
        ]));
    }

    public function ban(Request $request)
    {
        $scopeInfo = $this->resolveScope($request);
        $scope = $scopeInfo['scope'];
        $userIds = $scopeInfo['user_ids'];

        if ($scope === 'selected') {
            if (empty($userIds)) {
                return $this->fail([422, 'user_ids不能为空']);
            }
        }

        $builder = User::query();
        if ($scope === 'filtered') {
            // 包一层括号：筛选条件里可能有 or，不能和下面追加的条件混在一起
            $builder->where(fn ($q) => $this->applyFilters($request, $q));
        } elseif ($scope === 'selected') {
            $builder->whereIn('id', $userIds);
        } // all: 不加条件
        // 已封禁的不用再处理
        $builder->where(fn ($q) => $q->where('banned', 0)->orWhereNull('banned'));
        // 批量封禁不碰管理员账号（避免「全部」把自己也封了），管理员要封请在编辑里单独改
        $builder->where(fn ($q) => $q->where('is_admin', 0)->orWhereNull('is_admin'));

        // 逐个保存而不是批量 update，这样 UserObserver 会触发节点同步，被封用户立刻从节点移除
        $banned = 0;
        try {
            $builder->chunkById(500, function ($users) use (&$banned) {
                DB::transaction(function () use ($users, &$banned) {
                    foreach ($users as $user) {
                        $user->banned = 1;
                        $user->save();
                        $banned++;
                    }
                    \Laravel\Sanctum\PersonalAccessToken::where('tokenable_type', (new User())->getMorphClass())
                        ->whereIn('tokenable_id', $users->pluck('id'))->delete();
                });
            });
        } catch (\Exception $e) {
            Log::error($e);
            return $this->fail([500, '处理失败，已封禁 ' . $banned . ' 个用户']);
        }
        return $this->success(true);
    }

    /**
     * 批量修改用户：延长到期、增加流量、更换套餐、解除封禁。
     * 范围与发邮件/封禁一致（selected / filtered / all）。逐个保存，让节点同步和流量重置时间照常更新。
     */
    public function batchUpdate(Request $request)
    {
        $data = $request->validate([
            'action' => 'required|in:extend,add_traffic,set_plan,unban',
            'days' => 'required_if:action,extend|nullable|integer|min:1|max:3650',
            'include_expired' => 'nullable|boolean',
            'traffic_gb' => 'required_if:action,add_traffic|nullable|numeric|min:0.01|max:100000',
            'plan_id' => 'required_if:action,set_plan|nullable|integer|exists:App\Models\Plan,id',
        ], [
            'action.in' => '不支持的批量操作',
            'days.required_if' => '请填写延长天数',
            'traffic_gb.required_if' => '请填写增加的流量',
            'plan_id.required_if' => '请选择套餐',
            'plan_id.exists' => '套餐不存在',
        ]);

        $scopeInfo = $this->resolveScope($request);
        $scope = $scopeInfo['scope'];
        $userIds = $scopeInfo['user_ids'];
        if ($scope === 'selected' && empty($userIds)) {
            return $this->fail([422, 'user_ids不能为空']);
        }

        $builder = User::query();
        if ($scope === 'filtered') {
            // 包一层括号：筛选条件里可能有 or，不能和下面追加的条件混在一起
            $builder->where(fn ($q) => $this->applyFilters($request, $q));
        } elseif ($scope === 'selected') {
            $builder->whereIn('id', $userIds);
        }

        $action = $data['action'];
        $now = time();
        $plan = $action === 'set_plan' ? Plan::find($data['plan_id']) : null;
        if ($action === 'extend') {
            // 长期有效的不动；默认只延长还没过期的，勾选后过期的从现在起算
            $builder->whereNotNull('expired_at');
            if (empty($data['include_expired'])) {
                $builder->where('expired_at', '>', $now);
            }
        } elseif ($action === 'unban') {
            $builder->where('banned', 1);
        }

        $matched = (clone $builder)->count();
        $updated = 0;
        try {
            $builder->chunkById(500, function ($users) use ($action, $data, $now, $plan, &$updated) {
                DB::transaction(function () use ($users, $action, $data, $now, $plan, &$updated) {
                    foreach ($users as $user) {
                        switch ($action) {
                            case 'extend':
                                $user->expired_at = max((int) $user->expired_at, $now) + (int) $data['days'] * 86400;
                                break;
                            case 'add_traffic':
                                $user->transfer_enable = (int) $user->transfer_enable + (int) round((float) $data['traffic_gb'] * 1073741824);
                                break;
                            case 'set_plan':
                                $user->plan_id = $plan->id;
                                $user->group_id = $plan->group_id;
                                break;
                            case 'unban':
                                $user->banned = 0;
                                break;
                        }
                        if ($user->isDirty()) {
                            $user->save();
                            $updated++;
                        }
                    }
                });
            });
        } catch (\Exception $e) {
            Log::error($e);
            return $this->fail([500, '处理失败，已处理 ' . $updated . ' 个用户']);
        }

        return $this->success(['matched' => $matched, 'updated' => $updated]);
    }

    /** 全部标签及人数 */
    public function tags()
    {
        return $this->success(UserTagService::all());
    }

    /** 覆盖设置单个用户的标签 */
    public function setTags(Request $request)
    {
        $request->validate(['user_id' => 'required|integer|exists:App\Models\User,id', 'tags' => 'present|array|max:' . UserTagService::MAX_PER_USER]);
        $tags = UserTagService::normalize($request->input('tags'));
        UserTagService::set($request->integer('user_id'), $tags);
        return $this->success(UserTagService::forUsers([$request->integer('user_id')])[$request->integer('user_id')] ?? []);
    }

    /** 批量加/去标签，范围同其它批量操作（selected / filtered / all） */
    public function batchTag(Request $request)
    {
        $request->validate(['action' => 'required|in:add,remove', 'tags' => 'required|array|min:1|max:10']);
        $tags = UserTagService::normalize($request->input('tags'));
        if (!$tags) {
            return $this->fail([422, '请填写标签']);
        }
        $scopeInfo = $this->resolveScope($request);
        if ($scopeInfo['scope'] === 'selected' && empty($scopeInfo['user_ids'])) {
            return $this->fail([422, 'user_ids不能为空']);
        }
        $builder = User::query()->select('id');
        if ($scopeInfo['scope'] === 'filtered') {
            $builder->where(fn ($q) => $this->applyFilters($request, $q));
        } elseif ($scopeInfo['scope'] === 'selected') {
            $builder->whereIn('id', $scopeInfo['user_ids']);
        }
        $matched = 0;
        $changed = 0;
        $action = (string) $request->input('action');
        $builder->chunkById(1000, function ($users) use ($tags, $action, &$matched, &$changed) {
            $ids = $users->pluck('id')->map(fn ($id) => (int) $id)->all();
            $matched += count($ids);
            $changed += $action === 'add' ? UserTagService::add($ids, $tags) : UserTagService::remove($ids, $tags);
        });
        return $this->success(['matched' => $matched, 'changed' => $changed]);
    }

    /** 标签重命名（新名字已存在时合并）或删除 */
    public function manageTag(Request $request)
    {
        $request->validate(['tag' => 'required|string|max:64', 'action' => 'required|in:rename,delete', 'to' => 'required_if:action,rename|nullable|string|max:64']);
        $from = (string) $request->input('tag');
        if ($request->input('action') === 'delete') {
            return $this->success(['changed' => UserTagService::delete($from)]);
        }
        $to = UserTagService::normalize([(string) $request->input('to')])[0] ?? '';
        if ($to === '') {
            return $this->fail([422, '请填写新的标签名']);
        }
        return $this->success(['changed' => UserTagService::rename($from, $to)]);
    }

    // Delete user and related data.
    public function destroy(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:App\Models\User,id'
        ], [
            'id.required' => '用户ID不能为空',
            'id.exists' => '用户不存在'
        ]);
        $user = User::find($request->input('id'));
        if ($user->is_admin) {
            return $this->fail([403, '不能直接删除管理员账号，请先在「管理员与权限」里移除管理员身份']);
        }
        HookManager::call('admin.user.destroy.before', [
            'user' => $user,
            'request' => $request,
        ]);

        try {
            DB::beginTransaction();
            $user->orders()->delete();
            $user->codes()->delete();
            $user->stat()->delete();
            $user->tickets()->delete();
            UserTag::where('user_id', $user->id)->delete();
            $user->delete();
            DB::commit();

            HookManager::call('admin.user.destroy.after', [
                'user' => $user,
                'request' => $request,
            ]);

            return $this->success(true);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error($e);
            return $this->fail([500, '删除失败']);
        }
    }
}
