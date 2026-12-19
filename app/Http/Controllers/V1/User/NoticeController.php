<?php

namespace App\Http\Controllers\V1\User;

use App\Http\Controllers\Controller;
use App\Models\Notice;
use Illuminate\Http\Request;

class NoticeController extends Controller
{
    public function fetch(Request $request)
    {
        $current = $request->input('current') ? $request->input('current') : 1;
        $pageSize = 5;
        $visible = fn () => Notice::orderBy('sort', 'ASC')
            ->orderBy('id', 'DESC')
            ->where('show', true)
            // 定时发布的公告到点才可见
            ->where(fn ($q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', time()));
        $model = $visible();
        $total = $model->count();
        $res = $model->forPage($current, $pageSize)
            ->get();
        return response([
            'data' => $res,
            'total' => $total,
            // 首次进入首页时要弹窗的公告（不受分页影响；每人只弹一次由前端记录）
            'popup' => $current == 1 ? $visible()->where('popup', true)->limit(10)->get() : [],
        ]);
    }
}
