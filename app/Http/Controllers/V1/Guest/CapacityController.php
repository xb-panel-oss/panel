<?php

namespace App\Http\Controllers\V1\Guest;

use App\Http\Controllers\Controller;
use App\Services\CapacityService;

/** 用户规模（访客可看）：当前付费用户数、上限、是否满员 */
class CapacityController extends Controller
{
    public function fetch()
    {
        return $this->success(CapacityService::publicStatus());
    }
}
