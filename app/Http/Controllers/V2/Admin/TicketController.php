<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketConfigService;
use App\Services\TicketService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    private function applyFiltersAndSorts(Request $request, $builder)
    {
        if ($request->has('filter')) {
            collect($request->input('filter'))->each(function ($filter) use ($builder) {
                $key = $filter['id'];
                $value = $filter['value'];
                $builder->where(function ($query) use ($key, $value) {
                    if (is_array($value)) {
                        $query->whereIn($key, $value);
                    } else {
                        $query->where($key, 'like', "%{$value}%");
                    }
                });
            });
        }

        if ($request->has('sort')) {
            collect($request->input('sort'))->each(function ($sort) use ($builder) {
                $key = $sort['id'];
                $value = $sort['desc'] ? 'DESC' : 'ASC';
                $builder->orderBy($key, $value);
            });
        }
    }
    public function fetch(Request $request)
    {
        if ($request->input('id')) {
            return $this->fetchTicketById($request);
        } else {
            return $this->fetchTickets($request);
        }
    }

    /**
     * Summary of fetchTicketById
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function fetchTicketById(Request $request)
    {
        $ticket = Ticket::with('messages', 'user')->find($request->input('id'));

        if (!$ticket) {
            return $this->fail([400202, '工单不存在']);
        }
        $ticket->messages->each(fn($msg) => $msg->setRelation('ticket', $ticket));
        $result = $ticket->toArray();
        $result['user'] = UserController::transformUserData($ticket->user);
        // 多个管理员时显示是谁回复的
        $adminIds = $ticket->messages->pluck('user_id')->unique()->reject(fn ($id) => (int) $id === (int) $ticket->user_id);
        $emails = $adminIds->isEmpty() ? collect() : User::whereIn('id', $adminIds)->pluck('email', 'id');
        foreach ($result['messages'] as $i => $msg) {
            $result['messages'][$i]['admin_email'] = (int) $msg['user_id'] !== (int) $ticket->user_id ? ($emails[$msg['user_id']] ?? null) : null;
        }
        $result['user_ticket_count'] = Ticket::where('user_id', $ticket->user_id)->count();

        return $this->success($result);
    }

    /**
     * Summary of fetchTickets
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Contracts\Routing\ResponseFactory|\Illuminate\Http\Response
     */
    private function fetchTickets(Request $request)
    {
        $ticketModel = Ticket::with('user')
            ->when($request->has('status'), function ($query) use ($request) {
                $query->where('status', $request->input('status'));
            })
            ->when($request->has('reply_status'), function ($query) use ($request) {
                $query->whereIn('reply_status', $request->input('reply_status'));
            })
            ->when($request->filled('category'), function ($query) use ($request) {
                $category = (string) $request->input('category');
                $category === '__none__' ? $query->whereNull('category') : $query->where('category', $category);
            })
            ->when($request->boolean('overdue'), function ($query) {
                $query->where('status', Ticket::STATUS_OPENING)
                    ->where('reply_status', Ticket::REPLY_STATUS_WAITING)
                    ->where('updated_at', '<', time() - TicketConfigService::overdueHours() * 3600);
            })
            ->when($request->filled('email'), function ($query) use ($request) {
                $query->whereHas('user', function ($q) use ($request) {
                    $q->where('email', User::normalizeEmail($request->input('email')));
                });
            });

        $this->applyFiltersAndSorts($request, $ticketModel);
        $tickets = $ticketModel
            ->latest('updated_at')
            ->paginate(
                perPage: $request->integer('pageSize', 10),
                page: $request->integer('current', 1)
            );

        // 获取items然后映射转换
        $items = collect($tickets->items())->map(function ($ticket) {
            $ticketData = $ticket->toArray();
            $ticketData['user'] = UserController::transformUserData($ticket->user);
            return $ticketData;
        })->all();

        return response([
            'data' => $items,
            'total' => $tickets->total()
        ]);
    }

    public function reply(Request $request)
    {
        $request->validate([
            'id' => 'required|numeric',
            'message' => 'required|string'
        ], [
            'id.required' => '工单ID不能为空',
            'message.required' => '消息不能为空'
        ]);
        $ticketService = new TicketService();
        $ticketService->replyByAdmin(
            $request->input('id'),
            $request->input('message'),
            $request->user()->id
        );
        return $this->success(true);
    }

    public function close(Request $request)
    {
        $request->validate([
            'id' => 'required|numeric'
        ], [
            'id.required' => '工单ID不能为空'
        ]);
        try {
            $ticket = Ticket::findOrFail($request->input('id'));
            $ticket->status = Ticket::STATUS_CLOSED;
            $ticket->save();
            return $this->success(true);
        } catch (ModelNotFoundException $e) {
            return $this->fail([400202, '工单不存在']);
        } catch (\Exception $e) {
            return $this->fail([500101, '关闭失败']);
        }
    }

    /** 设置分类（传空清除） */
    public function category(Request $request)
    {
        $request->validate(['id' => 'required|integer', 'category' => 'nullable|string|max:32']);
        $ticket = Ticket::find((int) $request->input('id'));
        if (!$ticket) {
            return $this->fail([400202, '工单不存在']);
        }
        $category = trim((string) $request->input('category', ''));
        if ($category !== '' && !in_array($category, TicketConfigService::categories(), true)) {
            return $this->fail([422, '分类不存在，请先在工单设置里添加']);
        }
        // 只改分类，不动 updated_at（它代表最后一次消息时间，用于超时判断）
        Ticket::whereKey($ticket->id)->toBase()->update(['category' => $category === '' ? null : $category]);
        return $this->success(true);
    }

    public function config()
    {
        return $this->success([
            'categories' => TicketConfigService::categories(),
            'quick_replies' => TicketConfigService::quickReplies(),
            'overdue_hours' => TicketConfigService::overdueHours(),
        ]);
    }

    public function saveConfig(Request $request)
    {
        $request->validate([
            'categories' => 'nullable|array|max:30',
            'categories.*' => 'nullable|string|max:32',
            'quick_replies' => 'nullable|array|max:50',
            'quick_replies.*.title' => 'nullable|string|max:40',
            'quick_replies.*.content' => 'nullable|string|max:4000',
            'overdue_hours' => 'nullable|integer|min:1|max:168',
        ]);
        TicketConfigService::save($request->only(['categories', 'quick_replies', 'overdue_hours']));
        return $this->config();
    }

    public function stats(Request $request)
    {
        $days = (int) $request->input('days', 30);
        return $this->success(TicketConfigService::stats(in_array($days, [7, 30, 90], true) ? $days : 30));
    }

    public function show($ticketId)
    {
        $ticket = Ticket::with([
            'user',
            'messages' => function ($query) {
                $query->with(['user']);
            }
        ])->findOrFail($ticketId);

        $ticket->messages->each(fn($msg) => $msg->setRelation('ticket', $ticket));

        return response()->json([
            'data' => $ticket
        ]);
    }
}
