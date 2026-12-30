<?php

namespace Plugin\Telegram;

use App\Models\Order;
use App\Models\Server;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Plugin\AbstractPlugin;
use App\Services\Plugin\HookManager;
use App\Services\CityGuardService;
use App\Services\TelegramAiReply;
use App\Services\TelegramApiClaimService;
use App\Services\TelegramCouponService;
use App\Services\TelegramGroupAdmin;
use App\Services\TelegramGroupFun;
use App\Services\TelegramGroupGuard;
use App\Services\TelegramService;
use App\Services\TicketService;
use App\Utils\Helper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class Plugin extends AbstractPlugin
{
  protected array $commands = [];
  protected TelegramService $telegramService;

  protected array $commandConfigs = [
    '/start' => ['description' => '开始使用', 'handler' => 'handleStartCommand'],
    '/bind' => ['description' => '绑定账号', 'handler' => 'handleBindCommand'],
    '/traffic' => ['description' => '查看流量', 'handler' => 'handleTrafficCommand'],
    '/getlatesturl' => ['description' => '获取订阅链接', 'handler' => 'handleGetLatestUrlCommand'],
    '/unbind' => ['description' => '解绑账号', 'handler' => 'handleUnbindCommand'],
    '/price' => ['description' => '查看套餐价格', 'handler' => 'handlePriceCommand'],
    '/nodes' => ['description' => '查看节点在线情况', 'handler' => 'handleNodesCommand'],
    '/help' => ['description' => '查看帮助', 'handler' => 'handleHelpCommand'],
    '/checkin' => ['description' => '每日签到领流量', 'handler' => 'handleCheckinCommand'],
    '/dice' => ['description' => '掷骰子赢流量（群里）', 'handler' => 'handleDiceCommand'],
    '/rank' => ['description' => '本周群活跃榜', 'handler' => 'handleRankCommand'],
    '/report' => ['description' => '举报（回复那条消息）', 'handler' => 'handleReportCommand'],
  ];

  /** 只给管理员用的群命令（不放进机器人命令菜单） */
  protected array $adminCommandConfigs = [
    '/hongbao' => 'handleRedPacketCommand',
    '/giveaway' => 'handleGiveawayCommand',
    '/quiz' => 'handleQuizCommand',
  ];

  public function boot(): void
  {
    $this->telegramService = new TelegramService();
    $this->registerDefaultCommands();

    $this->filter('telegram.message.handle', [$this, 'handleMessage'], 10);
    $this->listen('telegram.message.unhandled', [$this, 'handleUnknownCommand'], 10);
    $this->listen('telegram.message.error', [$this, 'handleError'], 10);
    $this->filter('telegram.bot.commands', [$this, 'addBotCommands'], 10);
    $this->listen('ticket.create.after', [$this, 'sendTicketNotify'], 10);
    $this->listen('ticket.reply.user.after', [$this, 'sendTicketNotify'], 10);
    $this->listen('payment.notify.success', [$this, 'sendPaymentNotify'], 10);
    $this->listen('recharge.paid', [$this, 'sendRechargeNotify'], 10);
  }

  /**
   * 用户套餐到期提醒：每小时检查一次，提前 N 天一次、到期前 24 小时一次，发送记录持久去重（见 TelegramRemindService）。
   */
  public function schedule(\Illuminate\Console\Scheduling\Schedule $schedule): void
  {
    if ($this->getConfig('enable_expire_remind', true)) {
      $days = (int) $this->getConfig('expire_remind_days', 3);
      $schedule->command('telegram:remind-expire', ['--days' => max(0, min(30, $days))])
        ->hourly()
        ->onOneServer();
    }

    // 入群验证提示清理：每 5 分钟把入群 30 分钟仍未验证的人的群提示删掉（人继续禁言，不移出）
    if ($this->getConfig('group_join_verify_enable', true)) {
      $schedule->call(fn() => $this->scanExpiredJoinVerify())
        ->everyFiveMinutes()
        // 闭包任务必须先 name 再 onOneServer，否则 Laravel 抛异常、后面的任务都注册不上
        ->name('telegram-join-verify-scan')
        ->onOneServer();
    }

    // 群管 + 群娱乐定时任务：夜间模式、定时消息、抽奖开奖、红包过期、每日一题、周榜
    $schedule->call(function () {
      $this->ensureTelegramService();
      $admin = $this->groupAdmin();
      foreach ([fn() => $admin->runNightMode(), fn() => $admin->runScheduledMessages()] as $task) {
        try {
          $task();
        } catch (\Exception $e) {
          Log::error('Telegram 群管定时任务失败', ['error' => $e->getMessage()]);
        }
      }
      $this->groupFun()->runTicks();
    })->everyMinute()->name('telegram-group-ticks')->onOneServer();

    // 过期用户：到期提醒、超时禁言/移出、续费恢复
    $schedule->call(function () {
      $this->ensureTelegramService();
      $this->groupAdmin()->runExpiredMembers();
    })->hourly()->name('telegram-group-expire')->onOneServer();
  }

  protected function groupAdmin(): TelegramGroupAdmin
  {
    return new TelegramGroupAdmin($this->telegramService, (array) $this->getConfig(), fn(int $c, int $u) => $this->isGroupAdmin($c, $u));
  }

  protected function groupFun(): TelegramGroupFun
  {
    return new TelegramGroupFun($this->telegramService, (array) $this->getConfig(), fn(int $c, int $u) => $this->isGroupAdmin($c, $u));
  }

  public function handleCheckinCommand(object $msg): void
  {
    $this->groupFun()->handleCheckin($msg);
  }

  public function handleDiceCommand(object $msg): void
  {
    $this->groupFun()->handleDice($msg);
  }

  public function handleRankCommand(object $msg): void
  {
    if (!$this->groupFun()->handleRankCommand($msg) && ($msg->is_private ?? true)) {
      $this->telegramService->sendMessage($msg->chat_id, '活跃榜请在群里发送 /rank 查看。');
    }
  }

  public function handleReportCommand(object $msg): void
  {
    $this->groupAdmin()->handleReport($msg);
  }

  public function handleRedPacketCommand(object $msg): void
  {
    $this->groupFun()->handleRedPacketCommand($msg);
    $this->deleteGroupCommand($msg);
  }

  public function handleGiveawayCommand(object $msg): void
  {
    $this->groupFun()->handleGiveawayCommand($msg);
    $this->deleteGroupCommand($msg);
  }

  public function handleQuizCommand(object $msg): void
  {
    $this->groupFun()->handleQuizCommand($msg);
    $this->deleteGroupCommand($msg);
  }

  /** 管理员命令消息本身删掉，群里只留结果 */
  protected function deleteGroupCommand(object $msg): void
  {
    if (!($msg->is_private ?? true)) {
      $this->safeDeleteMessage((int) $msg->chat_id, (int) $msg->message_id);
    }
  }

  /**
   * 按钮点击（抢红包、参与抽奖、答题）。认不出的按钮也要回应，免得一直转圈。
   */
  protected function handleCallbackQuery(object $msg): bool
  {
    // CityGuard 待审核按钮（处理/放行），只有管理员能点，服务内校验
    if (CityGuardService::handleTelegramCallback($msg)) {
      return true;
    }
    if ($this->groupFun()->handleCallback($msg)) {
      return true;
    }
    try {
      $this->telegramService->answerCallbackQuery((string) ($msg->callback_id ?? ''), '这个按钮已失效');
    } catch (\Exception $e) {
      // 忽略
    }
    return true;
  }

  public function sendPaymentNotify(Order $order): void
  {
    if (!$this->getConfig('enable_payment_notify', true)) {
      return;
    }

    $payment = $order->payment;
    if (!$payment) {
      Log::warning('支付通知失败：订单关联的支付方式不存在', ['order_id' => $order->id]);
      return;
    }

    $message = sprintf(
      "💰成功收款%s元\n" .
      "———————————————\n" .
      "支付接口：%s\n" .
      "支付渠道：%s\n" .
      "本站订单：`%s`",
      $order->total_amount / 100,
      Helper::escapeMarkdown($payment->payment),
      Helper::escapeMarkdown($payment->name),
      $order->trade_no
    );
    $this->telegramService->sendMessageWithAdmin($message, true);
  }

  public function sendRechargeNotify(\App\Models\RechargeOrder $recharge): void
  {
    if (!$this->getConfig('enable_payment_notify', true)) {
      return;
    }
    $payment = $recharge->payment;
    $message = sprintf(
      "💰成功收款%s元（余额充值）\n" .
      "———————————————\n" .
      "支付接口：%s\n" .
      "支付渠道：%s\n" .
      "赠送：%s元\n" .
      "充值单号：`%s`",
      $recharge->amount / 100,
      Helper::escapeMarkdown($payment->payment ?? '-'),
      Helper::escapeMarkdown($payment->name ?? '-'),
      $recharge->bonus_amount / 100,
      $recharge->trade_no
    );
    $this->telegramService->sendMessageWithAdmin($message, true);
  }

  public function sendTicketNotify(Ticket $ticket): void
  {
    if (!$this->getConfig('enable_ticket_notify', true)) {
      return;
    }

    $message = $ticket->messages()->latest()->first();
    $user = User::find($ticket->user_id);
    if (!$user)
      return;
    $user->load('plan');
    $transfer_enable = $this->transferToGBString($user->transfer_enable);
    $remaining_traffic = $this->transferToGBString($user->transfer_enable - $user->u - $user->d);
    $u = $this->transferToGBString($user->u);
    $d = $this->transferToGBString($user->d);
    $expired_at = $user->expired_at ? date('Y-m-d H:i:s', $user->expired_at) : '长期有效';
    $money = $user->balance / 100;
    $affmoney = $user->commission_balance / 100;
    $plan = $user->plan;
    $ip = request()?->ip() ?? '';
    $region = $ip ? (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? (new \Ip2Region())->simple($ip) : 'NULL') : '';
    $TGmessage = "📮 *工单提醒* #{$ticket->id}\n";
    $TGmessage .= "━━━━━━━━━━━━━━━━━━━━\n";
    $TGmessage .= "📧 邮箱: `{$user->email}`\n";
    $TGmessage .= "📍 位置: `{$region}`\n";

    if ($plan) {
      $TGmessage .= "📦 套餐: `" . Helper::escapeMarkdown($plan->name) . "`\n";
      $TGmessage .= "📊 流量: `{$remaining_traffic}G / {$transfer_enable}G` (剩余/总计)\n";
      $TGmessage .= "⬆️⬇️ 已用: `{$u}G / {$d}G`\n";
      $TGmessage .= "⏰ 到期: `{$expired_at}`\n";
    } else {
      $TGmessage .= "📦 套餐: `未订购任何套餐`\n";
    }

    $TGmessage .= "💰 余额: `{$money}元`\n";
    $TGmessage .= "💸 佣金: `{$affmoney}元`\n";
    $TGmessage .= "━━━━━━━━━━━━━━━━━━━━\n";
    $TGmessage .= "📝 *主题*: `" . Helper::escapeMarkdown($ticket->subject) . "`\n";
    $TGmessage .= "💬 *内容*: `" . Helper::escapeMarkdown($message->message) . "`";
    $this->telegramService->sendMessageWithAdmin($TGmessage, true);
  }

  protected function registerDefaultCommands(): void
  {
    foreach ($this->commandConfigs as $command => $config) {
      $this->registerTelegramCommand($command, [$this, $config['handler']]);
    }
    foreach ($this->adminCommandConfigs as $command => $handler) {
      $this->registerTelegramCommand($command, [$this, $handler]);
    }

    $this->registerReplyHandler('/(📮.*?工单提醒.*?#?|工单ID: ?)(\\d+)/', [$this, 'handleTicketReply']);
  }

  public function registerTelegramCommand(string $command, callable $handler): void
  {
    $this->commands['commands'][$command] = $handler;
  }

  public function registerReplyHandler(string $regex, callable $handler): void
  {
    $this->commands['replies'][$regex] = $handler;
  }

  /**
   * 发送消息给用户
   */
  protected function sendMessage(object $msg, string $message): void
  {
    $this->telegramService->sendMessage($msg->chat_id, $message, 'markdown');
  }

  /**
   * 检查是否为私聊
   */
  protected function checkPrivateChat(object $msg): bool
  {
    if (!$msg->is_private) {
      $this->sendMessage($msg, '请在私聊中使用此命令');
      return false;
    }
    return true;
  }

  /**
   * 获取绑定的用户
   */
  protected function getBoundUser(object $msg): ?User
  {
    $user = User::where('telegram_id', $msg->chat_id)->first();
    if (!$user) {
      $this->sendMessage($msg, '请先绑定账号');
      return null;
    }
    return $user;
  }

  public function handleStartCommand(object $msg): void
  {
    // 首页「打开机器人领取」深链：t.me/<bot>?start=coupon，私聊直接走领码
    if (($msg->is_private ?? true) && ($msg->args[0] ?? '') === TelegramCouponService::START_PARAM
      && $this->handleCouponPromo($msg, true)) {
      return;
    }

    $welcomeTitle = $this->getConfig('start_welcome_title', '🎉 欢迎使用 XBoard Telegram Bot！');
    $botDescription = $this->getConfig('start_bot_description', '🤖 我是您的专属助手，可以帮助您：\\n• 绑定您的 XBoard 账号\\n• 查看流量使用情况\\n• 获取最新订阅链接\\n• 管理账号绑定状态');
    $footer = $this->getConfig('start_footer', '💡 提示：所有命令都需要在私聊中使用');

    $welcomeText = $welcomeTitle . "\n\n" . $botDescription . "\n\n";

    $user = User::where('telegram_id', $msg->chat_id)->first();
    if ($user) {
      $welcomeText .= "✅ 您已绑定账号：{$user->email}\n\n";
      $welcomeText .= $this->getConfig('start_unbind_guide', '📋 可用命令：\\n/traffic - 查看流量使用情况\\n/getlatesturl - 获取订阅链接\\n/unbind - 解绑账号');
    } else {
      $welcomeText .= $this->getConfig('start_bind_guide', '🔗 请先绑定您的 XBoard 账号：\\n1. 登录您的 XBoard 账户\\n2. 复制您的订阅链接\\n3. 发送 /bind + 订阅链接') . "\n\n";
      $welcomeText .= $this->getConfig('start_bind_commands', '📋 可用命令：\\n/bind [订阅链接] - 绑定账号');
    }

    $welcomeText .= "\n\n" . $footer;
    $welcomeText = str_replace('\\n', "\n", $welcomeText);

    $this->sendMessage($msg, $welcomeText);
  }

  public function handleMessage(bool $handled, array $data): bool
  {
    list($msg) = $data;
    if ($handled)
      return $handled;

    try {
      return match ($msg->message_type) {
        'message' => $this->handleCommandMessage($msg),
        // 工单回复只发生在管理员私聊；群里的回复消息按普通群消息走守卫+关键词
        'reply_message' => ($msg->is_private ?? true)
          ? $this->handleReplyMessage($msg)
          : $this->handleCommandMessage($msg),
        'new_members' => $this->handleNewMembers($msg),
        'callback_query' => $this->handleCallbackQuery($msg),
        default => false
      };
    } catch (\Exception $e) {
      Log::error('Telegram 命令处理意外错误', [
        'command' => $msg->command ?? 'unknown',
        'chat_id' => $msg->chat_id ?? 'unknown',
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
      ]);

      if (isset($msg->chat_id)) {
        $this->telegramService->sendMessage($msg->chat_id, '系统繁忙，请稍后重试');
      }

      return true;
    }
  }

  protected function handleCommandMessage(object $msg): bool
  {
    $isGroup = !($msg->is_private ?? true);
    // 群服务消息（退群、置顶等提示）：按设置删掉，不再往下处理
    if ($isGroup && !empty($msg->service_type)) {
      return $this->groupAdmin()->handleServiceMessage($msg);
    }

    // 群消息先过群组管理（防刷屏/防广告），被删或被禁言的消息不再继续处理
    if ($isGroup && $this->handleGroupGuard($msg)) {
      return true;
    }

    if ($isGroup) {
      $groupAdmin = $this->groupAdmin();
      // 管理员命令 /warn /mute 等
      if ($groupAdmin->handleAdminCommand($msg)) {
        return true;
      }
      // 违禁词：删掉并记警告
      if ($groupAdmin->checkBannedWords($msg)) {
        return true;
      }
      // 有效发言计入本周活跃榜
      $this->groupFun()->recordActivity($msg);
    }

    if (isset($this->commands['commands'][$msg->command])) {
      call_user_func($this->commands['commands'][$msg->command], $msg);
      return true;
    }

    // 私聊发「领取API」领内测 API Key（群里发只引导私聊，Key 不进群）
    if ($this->handleApiClaim($msg)) {
      return true;
    }

    // 发「优惠码」领专属折扣码（群里为主；入群待验证被禁言的人可以私聊机器人领）
    if ($this->handleCouponPromo($msg)) {
      return true;
    }

    // 私聊直接发订阅链接：自动识别为绑定/入群验证
    if (($msg->is_private ?? true)
      && ($token = TelegramGroupGuard::extractSubscribeToken($msg->text ?? '')) !== null) {
      $this->verifyAndBind($msg, $token);
      return true;
    }

    // 群里非命令消息：关键词自动回复
    if (!($msg->is_private ?? true)) {
      return $this->handleGroupKeyword($msg);
    }

    return false;
  }

  /**
   * 注入 TelegramService（测试用；正常走 boot() 里创建的实例）。
   */
  public function setTelegramService(TelegramService $telegramService): void
  {
    $this->telegramService = $telegramService;
  }

  /**
   * 入群处理：删系统入群提示，只发新人验证提示。
   * 入群验证开启时，未绑定有效套餐的新人先禁言，私聊机器人发订阅链接
   * 验证通过后自动解禁；已绑定有效套餐和管理员免验证、不发纯欢迎消息。
   */
  public function handleNewMembers(object $msg): bool
  {
    $welcomeOn = (bool) $this->getConfig('group_welcome_enable', true);
    $verifyOn = (bool) $this->getConfig('group_join_verify_enable', true);
    if (!$welcomeOn && !$verifyOn) {
      return false;
    }

    $members = array_values(array_filter(
      $msg->new_chat_members ?? [],
      fn($member) => empty($member['is_bot']) && !empty($member['id'])
    ));
    if (empty($members)) {
      return true;
    }

    $welcomeMembers = [];
    $verifyMembers = [];
    foreach ($members as $member) {
      $memberId = (int) $member['id'];
      if (!$verifyOn
        || $this->isGroupAdmin($msg->chat_id, $memberId)
        || $this->boundAvailableUser($memberId)) {
        $welcomeMembers[] = $member;
        // 之前待验证被禁言、现在满足免验证条件（如已绑定续费后重新入群）：
        // 解禁并清掉待验证记录
        foreach (TelegramGroupGuard::pendingVerifyForUser($memberId) as $entry) {
          if ((int) $entry['chat_id'] === (int) $msg->chat_id) {
            $this->safeUnrestrict($msg->chat_id, $memberId);
            $this->finishPendingVerify($entry);
          }
        }
        continue;
      }
      $verifyMembers[] = $member;
      $this->safeMute($msg->chat_id, $memberId);
    }

    $this->safeDeleteMessage($msg->chat_id, $msg->message_id);
    $promo = $this->couponPromo();
    $text = TelegramGroupGuard::buildJoinText(
      [],
      $verifyMembers,
      $promo->enabled()
        ? "🎁 还没开通套餐？绑定后私聊机器人发送「{$promo->keyword()}」，领一张只限本人使用的 {$promo->discountLabel()}优惠码。"
        : ''
    );

    if (empty($verifyMembers)) {
      if ($text !== '') {
        $this->telegramService->sendMessage($msg->chat_id, $text, 'markdown');
      }
      return true;
    }

    // 有待验证的人：记下提示消息 id，验证通过或 30 分钟后自动删掉这条提示。
    // 发送失败也要把人记进待验证名单，否则验证后没法解禁。
    $promptMessageId = null;
    try {
      $promptMessageId = $this->telegramService->sendMessageForId($msg->chat_id, $text, 'markdown');
    } catch (\Exception $e) {
      Log::warning('Telegram 入群验证提示发送失败', [
        'chat_id' => $msg->chat_id,
        'error' => $e->getMessage(),
      ]);
    }
    foreach ($verifyMembers as $member) {
      TelegramGroupGuard::addPendingVerify($msg->chat_id, (int) $member['id'], null, $promptMessageId);
    }
    return true;
  }

  /**
   * 移出待验证名单；对应的群提示如果已经没人在等，就把它删掉，保持群干净。
   */
  protected function finishPendingVerify(array $entry): void
  {
    $chatId = (int) $entry['chat_id'];
    TelegramGroupGuard::removePendingVerify($chatId, (int) $entry['user_id']);

    $promptMessageId = (int) ($entry['prompt_message_id'] ?? 0);
    if ($promptMessageId > 0 && !TelegramGroupGuard::promptStillNeeded($chatId, $promptMessageId)) {
      $this->safeDeleteMessage($chatId, $promptMessageId);
    }
  }

  /**
   * 已绑定且套餐有效的用户（入群免验证）。套餐有效 = 有套餐、未到期、未封禁。
   */
  protected function boundAvailableUser(int $telegramId): ?User
  {
    $user = User::where('telegram_id', $telegramId)->first();
    return ($user && $this->isPlanAvailable($user)) ? $user : null;
  }

  protected function isPlanAvailable(User $user): bool
  {
    return !$user->banned
      && !empty($user->plan_id)
      && ($user->expired_at === null || $user->expired_at > time());
  }

  /**
   * 入群验证提示清理（每 5 分钟由 schedule 调用）：入群 30 分钟仍未验证的人
   * 不移出群组，继续保持禁言、留在待验证名单里（随时私聊验证都能解禁），
   * 只把群里那条「请私聊验证」提示删掉，保持群干净。
   * 同一条提示 @ 了多个人时，等所有人的提示都过期才删。返回本次删掉的提示条数。
   */
  public function scanExpiredJoinVerify(): int
  {
    if (!$this->getConfig('group_join_verify_enable', true)) {
      return 0;
    }
    $this->ensureTelegramService();

    $prompts = [];
    foreach (TelegramGroupGuard::promptExpiredPendingVerify() as $entry) {
      $chatId = (int) $entry['chat_id'];
      TelegramGroupGuard::clearPendingPrompt($chatId, (int) $entry['user_id']);
      $prompts["{$chatId}:{$entry['prompt_message_id']}"] = [$chatId, (int) $entry['prompt_message_id']];
    }

    $deleted = 0;
    foreach ($prompts as [$chatId, $promptMessageId]) {
      if (!TelegramGroupGuard::promptStillNeeded($chatId, $promptMessageId)) {
        $this->safeDeleteMessage($chatId, $promptMessageId);
        $deleted++;
      }
    }
    return $deleted;
  }

  /**
   * schedule 注册时插件不走 boot()，telegramService 可能未初始化，懒加载。
   */
  protected function ensureTelegramService(): void
  {
    if (!isset($this->telegramService)) {
      $this->telegramService = new TelegramService();
    }
  }

  /**
   * 群组守卫：防刷屏 + 防广告。返回 true 表示消息已被处理（删除/禁言），
   * 调用方不要再做命令分发和关键词回复。管理员和机器人消息一律放行。
   */
  protected function handleGroupGuard(object $msg): bool
  {
    $fromId = $msg->from_id ?? null;
    if (!$fromId || ($msg->from_is_bot ?? false)) {
      return false;
    }

    $antiFlood = (bool) $this->getConfig('group_antiflood_enable', true);
    $antiAd = (bool) $this->getConfig('group_anti_ad_enable', true);
    if (!$antiFlood && !$antiAd) {
      return false;
    }

    if ($this->isGroupAdmin($msg->chat_id, $fromId)) {
      return false;
    }

    if ($antiFlood && TelegramGroupGuard::recordMessageAndCheckFlood($msg->chat_id, $fromId)) {
      $this->safeRestrict($msg->chat_id, $fromId, time() + TelegramGroupGuard::FLOOD_MUTE_SECONDS);
      $this->telegramService->sendMessage(
        $msg->chat_id,
        '🚫 刷屏提醒：消息发得太快了，已禁言 5 分钟，请稍后再聊。'
      );
      return true;
    }

    if ($antiAd && TelegramGroupGuard::isAdMessage($msg->text ?? '', $msg->is_forward ?? false)) {
      $this->safeDeleteMessage($msg->chat_id, $msg->message_id);
      $strikes = TelegramGroupGuard::recordAdStrike($msg->chat_id, $fromId);
      if ($strikes >= TelegramGroupGuard::AD_STRIKE_LIMIT) {
        TelegramGroupGuard::clearAdStrikes($msg->chat_id, $fromId);
        $this->safeRestrict($msg->chat_id, $fromId, time() + TelegramGroupGuard::AD_MUTE_SECONDS);
        $this->telegramService->sendMessage(
          $msg->chat_id,
          '🚫 广告提醒：群里禁止发链接、@他人和转发消息，多次违规已禁言 1 小时。'
        );
      }
      return true;
    }

    return false;
  }

  /**
   * 群关键词自动回复（管理员发言不触发，免得和管理员的解释重复）。
   */
  protected function handleGroupKeyword(object $msg): bool
  {
    if (!$this->getConfig('group_keyword_enable', true)) {
      return false;
    }
    $fromId = $msg->from_id ?? null;
    if (!$fromId || ($msg->from_is_bot ?? false)) {
      return false;
    }
    // 回复别人的消息是在和人对话，不插嘴
    if (($msg->message_type ?? '') === 'reply_message' || !empty($msg->reply_to_from_id)) {
      return false;
    }

    $rule = TelegramGroupGuard::matchKeywordRule($msg->text ?? '');
    if (!$rule) {
      return false;
    }
    if ($this->isGroupAdmin($msg->chat_id, $fromId)) {
      return false;
    }
    if (!TelegramGroupGuard::claimKeywordReply($msg->chat_id, $fromId, $rule['key'])) {
      return false;
    }

    $reply = $rule['reply'];
    if ($this->getConfig('group_ai_enable', false)) {
      $ai = TelegramAiReply::reply($msg->text ?? '', $rule['key'], [
        'api_key' => $this->getConfig('group_ai_api_key', ''),
        'base_url' => $this->getConfig('group_ai_base_url', TelegramAiReply::DEFAULT_BASE_URL),
        'model' => $this->getConfig('group_ai_model', TelegramAiReply::DEFAULT_MODEL),
      ]);
      if ($ai === TelegramAiReply::SKIP) {
        return true; // AI 判定误触，不回复
      }
      if (is_string($ai) && $ai !== '') {
        $reply = $ai;
      }
      // AI 未配置/失败时回退静态回复
    }

    $this->telegramService->sendMessage($msg->chat_id, $reply, '', $msg->message_id);
    return true;
  }

  /**
   * 是否群管理员（creator/administrator），结果缓存 10 分钟。
   * 查询失败只记日志并按非管理员处理，且不缓存失败结果。
   */
  protected function isGroupAdmin(int $chatId, int $userId): bool
  {
    $key = "tg_admin:{$chatId}:{$userId}";
    $cached = Cache::get($key);
    if ($cached !== null) {
      return (bool) $cached;
    }

    try {
      $member = $this->telegramService->getChatMember($chatId, $userId);
      $isAdmin = in_array($member->result->status ?? '', ['creator', 'administrator'], true);
      Cache::put($key, $isAdmin, 600);
      return $isAdmin;
    } catch (\Exception $e) {
      Log::warning('Telegram 查询群成员状态失败', [
        'chat_id' => $chatId,
        'user_id' => $userId,
        'error' => $e->getMessage(),
      ]);
      return false;
    }
  }

  /**
   * 删消息失败（权限不足/消息太旧）只记日志，不抛错打断处理。
   */
  protected function safeDeleteMessage(int $chatId, int $messageId): void
  {
    try {
      $this->telegramService->deleteMessage($chatId, $messageId);
    } catch (\Exception $e) {
      Log::warning('Telegram 删除群消息失败（检查机器人管理员权限）', [
        'chat_id' => $chatId,
        'message_id' => $messageId,
        'error' => $e->getMessage(),
      ]);
    }
  }

  protected function safeRestrict(int $chatId, int $userId, int $untilDate): void
  {
    try {
      $this->telegramService->restrictChatMember($chatId, $userId, $untilDate);
    } catch (\Exception $e) {
      Log::warning('Telegram 禁言群成员失败（检查机器人管理员权限）', [
        'chat_id' => $chatId,
        'user_id' => $userId,
        'error' => $e->getMessage(),
      ]);
    }
  }

  protected function safeMute(int $chatId, int $userId): void
  {
    try {
      $this->telegramService->muteChatMember($chatId, $userId);
    } catch (\Exception $e) {
      Log::warning('Telegram 入群验证禁言失败（检查机器人管理员权限）', [
        'chat_id' => $chatId,
        'user_id' => $userId,
        'error' => $e->getMessage(),
      ]);
    }
  }

  protected function safeUnrestrict(int $chatId, int $userId): void
  {
    try {
      $this->telegramService->unrestrictChatMember($chatId, $userId);
    } catch (\Exception $e) {
      Log::warning('Telegram 解禁群成员失败（检查机器人管理员权限）', [
        'chat_id' => $chatId,
        'user_id' => $userId,
        'error' => $e->getMessage(),
      ]);
    }
  }

  protected function couponPromo(): TelegramCouponService
  {
    $config = [];
    foreach (array_keys(TelegramCouponService::DEFAULTS) as $key) {
      $config[$key] = $this->getConfig($key);
    }
    return new TelegramCouponService($config);
  }

  /**
   * 领专属优惠码：关注频道 + 在群里发关键词 → 机器人在群里回复一张只有本人能用的折扣码。
   * 账号靠已绑定的 Telegram 识别（没绑定先引导私聊绑定）。
   * 私聊也能领，但要求已经在群里（含入群待验证被禁言、发不了言的人）。
   * 返回 false 表示不是领码消息，继续走后面的处理。
   */
  public function handleCouponPromo(object $msg, bool $force = false): bool
  {
    $promo = $this->couponPromo();
    if (!$promo->enabled() || (!$force && !$promo->matchesKeyword((string) ($msg->text ?? '')))) {
      return false;
    }
    $isPrivate = (bool) ($msg->is_private ?? true);
    $groupId = $promo->groupId();
    // 指定了群：别的群里发不算（交给关键词回复等后续处理）
    if (!$isPrivate && $groupId !== null && (int) $msg->chat_id !== $groupId) {
      return false;
    }
    $telegramId = (int) ($msg->from_id ?? $msg->chat_id);
    if ($telegramId <= 0 || ($msg->from_is_bot ?? false)) {
      return false;
    }

    $replyTo = $isPrivate ? null : ((int) ($msg->message_id ?? 0) ?: null);
    $reply = function (string $text, string $parseMode = '') use ($msg, $replyTo) {
      $this->telegramService->sendMessage((int) $msg->chat_id, $text, $parseMode, $replyTo);
    };

    // 冷却：同一人 20 秒内重复发只处理第一条，免得刷屏
    if (!Cache::add("tg_coupon_promo_cd:{$telegramId}", 1, TelegramCouponService::COOLDOWN_SECONDS)) {
      return true;
    }

    $user = User::where('telegram_id', $telegramId)->first();
    if (!$user) {
      $reply("🔗 领取专属 {$promo->discountLabel()}优惠码前，需要先绑定账号：\n"
        . "私聊 @" . TelegramGroupGuard::BOT_USERNAME . " 发送「/bind 你的订阅链接」（订阅链接只私聊发，不要发到群里），"
        . "绑定后再发送「{$promo->keyword()}」即可领取。\n"
        . "还没有账号？先到商城注册：" . TelegramGroupGuard::STORE_URL);
      return true;
    }
    if ($user->banned) {
      $reply('❌ 该账号状态异常，暂时不能领取，如有疑问请联系管理员。');
      return true;
    }

    // 已经领过：直接把原来那张再发一次
    $existing = $promo->findClaim($user->id);
    if ($existing) {
      $reply($promo->claimMessage($existing, false), 'markdown');
      return true;
    }

    $channel = $promo->channelChat();
    if ($channel !== null) {
      $inChannel = $this->isChatMember($channel, $telegramId);
      if ($inChannel === null) {
        $reply('⚠️ 暂时无法确认你是否已关注频道，请稍后再试；一直不行请联系管理员。');
        return true;
      }
      if (!$inChannel) {
        $reply("📣 还差一步：先关注我们的频道 {$promo->channelUrl()} ，关注后再发送「{$promo->keyword()}」即可领取。");
        return true;
      }
    }

    if ($isPrivate) {
      if ($groupId === null) {
        $reply("请在我们的用户群里发送「{$promo->keyword()}」领取" . ($promo->groupUrl() ? "：{$promo->groupUrl()}" : '。'));
        return true;
      }
      $inGroup = $this->isChatMember($groupId, $telegramId);
      if ($inGroup === null) {
        $reply('⚠️ 暂时无法确认你是否已加入群组，请稍后再试；一直不行请联系管理员。');
        return true;
      }
      if (!$inGroup) {
        $reply("💬 还差一步：先加入我们的用户群" . ($promo->groupUrl() ? " {$promo->groupUrl()} " : '') . "，在群里发送「{$promo->keyword()}」即可领取。");
        return true;
      }
    }

    $result = $promo->claim($user, $telegramId, (int) $msg->chat_id);
    if ($result === null) {
      $reply('❌ 这个 Telegram 账号已经给其他账号领取过专属优惠码了，每个 Telegram 限领一次。');
      return true;
    }
    $reply($promo->claimMessage($result['claim'], $result['created']), 'markdown');
    return true;
  }

  protected function apiClaim(): TelegramApiClaimService
  {
    $config = [];
    foreach (array_keys(TelegramApiClaimService::DEFAULTS) as $key) {
      $config[$key] = $this->getConfig($key);
    }
    return new TelegramApiClaimService($config);
  }

  /**
   * 领内测 API Key：已验证的群成员私聊发「领取API」，一人一份，
   * Key + API 地址 + CC Switch 教程只私聊发；群里发只引导私聊。
   * 返回 false 表示不是领取消息，继续走后面的处理。
   */
  public function handleApiClaim(object $msg): bool
  {
    $claim = $this->apiClaim();
    if (!$claim->enabled() || !$claim->matchesKeyword((string) ($msg->text ?? ''))) {
      return false;
    }
    $telegramId = (int) ($msg->from_id ?? $msg->chat_id);
    if ($telegramId <= 0 || ($msg->from_is_bot ?? false)) {
      return false;
    }
    $isPrivate = (bool) ($msg->is_private ?? true);
    $reply = function (string $text) use ($msg, $isPrivate) {
      $replyTo = $isPrivate ? null : ((int) ($msg->message_id ?? 0) ?: null);
      $this->telegramService->sendMessage((int) $msg->chat_id, $text, '', $replyTo);
    };

    if (!$isPrivate) {
      // 只在指定群里引导，别的群不接话；Key 绝不发到群里
      $groupId = $claim->groupId();
      if ($groupId !== null && (int) $msg->chat_id !== $groupId) {
        return false;
      }
      $reply('🔑 内测 API 请私聊 @' . TelegramGroupGuard::BOT_USERNAME . ' 发送「' . $claim->keyword() . '」领取，Key 只私聊发，不要在群里发。');
      return true;
    }

    // 冷却：同一人 20 秒内重复发只处理第一条
    if (!Cache::add("tg_api_claim_cd:{$telegramId}", 1, TelegramApiClaimService::COOLDOWN_SECONDS)) {
      return true;
    }

    $groupId = $claim->groupId();
    if ($groupId === null) {
      $reply('⚠️ 内测 API 领取暂未开放，请等群公告。');
      return true;
    }
    $inGroup = $this->isChatMember($groupId, $telegramId);
    if ($inGroup === null) {
      $reply('⚠️ 暂时无法确认你是否已加入群组，请稍后再试；一直不行请联系管理员。');
      return true;
    }
    if (!$inGroup) {
      $reply('💬 内测 API 只发给群成员：先加入我们的用户群，完成入群验证后再私聊发送「' . $claim->keyword() . '」领取。');
      return true;
    }
    // 在群里但还没完成入群验证（待验证名单里、被禁言中）：先验证
    foreach (TelegramGroupGuard::pendingVerifyForUser($telegramId) as $entry) {
      if ((int) ($entry['chat_id'] ?? 0) === $groupId) {
        $reply('🔐 你还没完成入群验证：私聊发送你的订阅链接（或 /bind + 订阅链接）验证通过后，再发送「' . $claim->keyword() . '」领取。订阅链接只私聊发，不要发到群里。');
        return true;
      }
    }

    $result = $claim->claim($telegramId);
    if ($result === null) {
      $reply('😢 本轮内测 API 已经发完了（先到先得、领完即止），下一轮发放时间看群公告。');
      return true;
    }
    $reply($claim->claimMessage($result['claim'], $result['created']));
    return true;
  }

  /**
   * 是否频道/群成员。查询失败（机器人不是该频道管理员、频道名填错等）返回 null。
   * 被禁言的群成员（restricted 且 is_member）也算在群里。
   */
  protected function isChatMember(int|string $chatId, int $userId): ?bool
  {
    try {
      $member = $this->telegramService->getChatMember($chatId, $userId);
    } catch (\Exception $e) {
      Log::warning('Telegram 领优惠码：查询成员状态失败（检查机器人是否为频道/群管理员、频道配置是否正确）', [
        'chat_id' => $chatId,
        'user_id' => $userId,
        'error' => $e->getMessage(),
      ]);
      return null;
    }
    $status = $member->result->status ?? '';
    if (in_array($status, ['creator', 'administrator', 'member'], true)) {
      return true;
    }
    return $status === 'restricted' && !empty($member->result->is_member);
  }

  public function handlePriceCommand(object $msg): void
  {
    $this->telegramService->sendMessage($msg->chat_id, TelegramGroupGuard::priceText());
  }

  public function handleHelpCommand(object $msg): void
  {
    $this->telegramService->sendMessage($msg->chat_id, TelegramGroupGuard::helpText());
  }

  /**
   * 节点在线情况：只报数量，不列节点名/IP/host。
   * 防失联假节点（id 97）不算真实节点，排除。
   */
  public function handleNodesCommand(object $msg): void
  {
    $servers = Server::where('show', 1)->where('id', '!=', 97)->get();
    $total = $servers->count();
    $online = $servers->filter(
      fn($server) => $server->available_status !== Server::STATUS_OFFLINE
    )->count();
    $offline = $total - $online;

    $text = "🟢 节点状态：在线 {$online} / 共 {$total} 个节点";
    if ($offline > 0) {
      $text .= "\n有 {$offline} 个节点暂时离线（维护或波动），可以先切换到其他节点使用，恢复后会自动回来。";
    } else {
      $text .= "\n全部节点正常运行中。";
    }

    $this->telegramService->sendMessage($msg->chat_id, $text);
  }

  protected function handleReplyMessage(object $msg): bool
  {
    if (!isset($this->commands['replies'])) {
      return false;
    }

    foreach ($this->commands['replies'] as $regex => $handler) {
      if (preg_match($regex, $msg->reply_text, $matches)) {
        call_user_func($handler, $msg, $matches);
        return true;
      }
    }

    return false;
  }

  public function handleUnknownCommand(array $data): void
  {
    list($msg) = $data;
    if (!$msg->is_private || $msg->message_type !== 'message')
      return;

    $helpText = $this->getConfig('help_text', '未知命令，请查看帮助');
    $this->telegramService->sendMessage($msg->chat_id, $helpText);
  }

  public function handleError(array $data): void
  {
    list($msg, $e) = $data;
    Log::error('Telegram 消息处理错误', [
      'chat_id' => $msg->chat_id ?? 'unknown',
      'command' => $msg->command ?? 'unknown',
      'message_type' => $msg->message_type ?? 'unknown',
      'error' => $e->getMessage(),
      'file' => $e->getFile(),
      'line' => $e->getLine()
    ]);
  }

  public function handleBindCommand(object $msg): void
  {
    if (!$this->checkPrivateChat($msg)) {
      return;
    }

    $subscribeUrl = $msg->args[0] ?? null;
    if (!$subscribeUrl) {
      $this->sendMessage($msg, '参数有误，请携带订阅地址发送，例如：/bind + 您的订阅链接（只在私聊发，不要发群里）');
      return;
    }

    $token = TelegramGroupGuard::extractSubscribeToken($subscribeUrl)
      ?? $this->extractTokenFromUrl($subscribeUrl);
    if (!$token) {
      $this->sendMessage($msg, '订阅链接无效，请确认复制完整后重试（只在私聊发，不要发群里）');
      return;
    }

    $this->verifyAndBind($msg, $token);
  }

  /**
   * 私聊订阅链接验证 + 绑定（/bind 和私聊直发链接共用）：
   * token 对应用户存在则绑定 telegram_id；套餐有效则同时解除入群验证禁言。
   * 套餐无效/过期不解禁，回复原因，可续费后重新发送重试。
   */
  protected function verifyAndBind(object $msg, string $token): void
  {
    $telegramId = (int) ($msg->from_id ?? $msg->chat_id);

    $user = User::where('token', $token)->first();
    if (!$user) {
      $this->sendMessage($msg, '❌ 验证失败：订阅链接无效，请确认复制完整后重试。订阅链接只在私聊发，不要发到群里。');
      return;
    }

    if ($user->telegram_id && (int) $user->telegram_id !== $telegramId) {
      $this->sendMessage($msg, '❌ 该账号已经绑定了其他 Telegram 账号，如需更换请联系管理员。');
      return;
    }

    $boundUser = User::where('telegram_id', $telegramId)->first();
    if ($boundUser && $boundUser->id !== $user->id) {
      $this->sendMessage($msg, '❌ 您的 Telegram 已绑定其他账号，如需换绑请先发送 /unbind 解绑后再重试。');
      return;
    }

    if (!$user->telegram_id) {
      $user->telegram_id = $telegramId;
      if (!$user->save()) {
        $this->sendMessage($msg, '设置失败，请稍后重试');
        return;
      }
      HookManager::call('user.telegram.bind.after', [$user]);
    }

    if (!$this->isPlanAvailable($user)) {
      $reason = $user->banned
        ? '该账号已被封禁'
        : (empty($user->plan_id) ? '该账号还没有开通套餐' : '该账号套餐已到期');
      $promo = $this->couponPromo();
      $promoHint = $promo->enabled() && !$user->banned
        ? "\n\n🎁 账号已绑定。现在发送「{$promo->keyword()}」给我，就能领一张只限你本人使用的 {$promo->discountLabel()}优惠码，下单开通后自动解禁。"
        : '';
      $this->sendMessage($msg, "❌ 验证未通过：{$reason}，暂时不能解禁。开通或续费后，重新把订阅链接发给我即可完成验证。商城：" . TelegramGroupGuard::STORE_URL . $promoHint);
      return;
    }

    $pending = TelegramGroupGuard::pendingVerifyForUser($telegramId);
    foreach ($pending as $entry) {
      $this->safeUnrestrict((int) $entry['chat_id'], $telegramId);
      $this->finishPendingVerify($entry);
    }

    $this->sendMessage($msg, !empty($pending)
      ? '✅ 验证成功，已为您解禁，现在可以在群里发言了。之后查流量发 /traffic，获取订阅链接发 /getlatesturl。'
      : '✅ 绑定成功。之后查流量发 /traffic，获取订阅链接发 /getlatesturl。');
  }

  protected function extractTokenFromUrl(string $url): ?string
  {
    $parsedUrl = parse_url($url);

    if (isset($parsedUrl['query'])) {
      parse_str($parsedUrl['query'], $query);
      if (isset($query['token'])) {
        return $query['token'];
      }
    }

    if (isset($parsedUrl['path'])) {
      $pathParts = explode('/', trim($parsedUrl['path'], '/'));
      $lastPart = end($pathParts);
      return $lastPart ?: null;
    }

    return null;
  }

  public function handleTrafficCommand(object $msg): void
  {
    if (!$this->checkPrivateChat($msg)) {
      return;
    }

    $user = $this->getBoundUser($msg);
    if (!$user) {
      return;
    }

    $transferUsed = $user->u + $user->d;
    $transferTotal = $user->transfer_enable;
    $transferRemaining = $transferTotal - $transferUsed;
    $usagePercentage = $transferTotal > 0 ? ($transferUsed / $transferTotal) * 100 : 0;

    $text = sprintf(
      "📊 流量使用情况\n\n已用流量：%sG\n总流量：%sG\n剩余流量：%sG\n使用率：%.2f%%",
      $this->transferToGBString($transferUsed),
      $this->transferToGBString($transferTotal),
      $this->transferToGBString($transferRemaining),
      $usagePercentage
    );

    $this->sendMessage($msg, $text);
  }

  public function handleGetLatestUrlCommand(object $msg): void
  {
    if (!$this->checkPrivateChat($msg)) {
      return;
    }

    $user = $this->getBoundUser($msg);
    if (!$user) {
      return;
    }

    $subscribeUrl = Helper::getSubscribeUrl($user->token);
    $text = sprintf("🔗 您的订阅链接：\n\n%s", $subscribeUrl);

    $this->sendMessage($msg, $text);
  }

  public function handleUnbindCommand(object $msg): void
  {
    if (!$this->checkPrivateChat($msg)) {
      return;
    }

    $user = $this->getBoundUser($msg);
    if (!$user) {
      return;
    }

    $user->telegram_id = null;
    if (!$user->save()) {
      $this->sendMessage($msg, '解绑失败');
      return;
    }

    $this->sendMessage($msg, '解绑成功');
  }

  public function handleTicketReply(object $msg, array $matches): void
  {
    $user = $this->getBoundUser($msg);
    if (!$user) {
      return;
    }

    if (!isset($matches[2]) || !is_numeric($matches[2])) {
      Log::warning('Telegram 工单回复正则未匹配到工单ID', ['matches' => $matches, 'msg' => $msg]);
      $this->sendMessage($msg, '未能识别工单ID，请直接回复工单提醒消息。');
      return;
    }

    $ticketId = (int) $matches[2];
    $ticket = Ticket::where('id', $ticketId)->first();
    if (!$ticket) {
      $this->sendMessage($msg, '工单不存在');
      return;
    }

    $ticketService = new TicketService();
    $ticketService->replyByAdmin(
      $ticketId,
      $msg->text,
      $user->id
    );

    $this->sendMessage($msg, "工单 #{$ticketId} 回复成功");
  }

  /**
   * 添加 Bot 命令到命令列表
   */
  public function addBotCommands(array $commands): array
  {
    foreach ($this->commandConfigs as $command => $config) {
      $commands[] = [
        'command' => $command,
        'description' => $config['description']
      ];
    }

    return $commands;
  }

  private function transferToGBString(float $transfer_enable, int $decimals = 2): string
  {
    return number_format(Helper::transferToGB($transfer_enable), $decimals, '.', '');
  }

}