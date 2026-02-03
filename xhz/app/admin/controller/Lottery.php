<?php

namespace app\admin\controller;

use Throwable;
use app\common\controller\Backend;
use app\common\library\LotteryHelper;
use app\common\model\Lottery as LotteryModel;
use app\common\model\ChatMessage;
use app\common\model\Orders;
use app\common\model\User;
use GatewayWorker\Lib\Gateway;

/**
 * 开奖管理
 */
class Lottery extends Backend
{
    /**
     * Lottery模型对象
     * @var object
     * @phpstan-var \app\common\model\Lottery
     */
    protected object $model;

    protected array|string $preExcludeFields = ['id', 'create_time', 'update_time'];

    protected array $withJoinTable = ['games'];

    protected string|array $quickSearchField = ['id'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new \app\common\model\Lottery();
    }

    /**
     * 查看
     * @throws Throwable
     */
    public function index(): void
    {
        // 如果是 select 则转发到 select 方法，若未重写该方法，其实还是继续执行 index
        if ($this->request->param('select')) {
            $this->select();
        }

        /**
         * 1. withJoin 不可使用 alias 方法设置表别名，别名将自动使用关联模型名称（小写下划线命名规则）
         * 2. 以下的别名设置了主表别名，同时便于拼接查询参数等
         * 3. paginate 数据集可使用链式操作 each(function($item, $key) {}) 遍历处理
         */
        list($where, $alias, $limit, $order) = $this->queryBuilder();
        $res = $this->model
            ->withJoin($this->withJoinTable, $this->withJoinType)
            ->visible(['games' => ['name']])
            ->alias($alias)
            ->where($where)
            ->order($order)
            ->paginate($limit);

        $this->success('', [
            'list'   => $res->items(),
            'total'  => $res->total(),
            'remark' => get_route_remark(),
        ]);
    }

    /**
     * 开启新一期
     */
    public function openNewIssue(): void
    {
        $gamesId = $this->request->post('games_id', 0);
        
        if (empty($gamesId)) {
            $this->error('游戏ID不能为空');
        }
        
        $result = LotteryHelper::openNewIssue($gamesId);
        
        if ($result === false) {
            $this->error('开启新期失败，请先完成当前期号');
        }
        
        // 提取新期号和上一期信息
        $lottery = $result['lottery'];
        $previousLottery = $result['previousLottery'];
        
        // 记录日志以便调试
        \think\facade\Log::info('开启新期 - 新期号ID：' . $lottery->id . '，期号：' . $lottery->issue);
        \think\facade\Log::info('开启新期 - 上一期信息类型：' . gettype($previousLottery) . '，值：' . ($previousLottery === false ? 'false' : ($previousLottery instanceof LotteryModel ? ('期号ID：' . $previousLottery->id . '，期号：' . $previousLottery->issue) : var_export($previousLottery, true))));
        
        // 通过WebSocket广播新期号消息（广播失败不影响主流程）
        try {
            \think\facade\Log::info('开始广播开启新期消息：期号 ' . $lottery->issue . '，上一期类型：' . gettype($previousLottery));
            $this->broadcastLotteryStatus($lottery->id, '开启新期', $previousLottery);
            \think\facade\Log::info('开启新期广播完成：期号 ' . $lottery->issue);
        } catch (\Exception $e) {
            // 广播失败不影响开启新期成功
            \think\facade\Log::error('开启新期广播失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
        
        // 返回新期号信息和上一期信息
        $responseData = [
            'lottery' => $lottery->toArray(),
            'previousLottery' => $previousLottery ? $previousLottery->toArray() : false,
        ];
        
        $this->success('开启新期成功', $responseData);
    }

    /**
     * 封盘
     * @throws Throwable
     */
    public function closeBetting(): void
    {
        $lotteryId = $this->request->post('id', 0);
        $delay = $this->request->post('delay', 0); // 延迟秒数，0表示立即封盘
        
        if (empty($lotteryId)) {
            $this->error('期号ID不能为空');
        }
        
        // 先检查期号是否存在
        $lottery = LotteryModel::find($lotteryId);
        if (!$lottery) {
            $this->error('期号不存在');
        }
        
        // 检查状态
        if ($lottery->status != '1') {
            $this->error('只有等待开奖状态的期号才能封盘，当前状态：' . $lottery->status);
        }
        
        // 计算封盘时间：当前时间 + 延迟秒数
        $closeTime = date('Y-m-d H:i:s', time() + $delay);
        
        // 执行封盘：delay=0 立即封盘，delay>0 只设置封盘时间，由定时器检查
        $immediate = ($delay == 0);
        $result = LotteryHelper::closeBetting($lotteryId, $closeTime, $immediate);
        
        if (!$result) {
            // 再次检查状态，确认是否真的失败
            $lottery->refresh();
            if ($immediate && $lottery->status == '2') {
                // 立即封盘时，实际上已经封盘成功了，可能是 save() 返回值的问题
                \think\facade\Log::warning("封盘操作：期号 {$lotteryId} save() 返回 false，但状态已更新为封盘中");
                // 继续执行，不返回错误
            } elseif (!$immediate && $lottery->status == '1' && $lottery->status2_time == $closeTime) {
                // 延迟封盘时，状态应该还是1，但封盘时间应该已设置
                \think\facade\Log::warning("封盘操作：期号 {$lotteryId} save() 返回 false，但封盘时间已设置");
                // 继续执行，不返回错误
            } else {
                $this->error('封盘失败，请检查期号状态');
            }
        }
        
        // 重新加载数据，确保获取最新的封盘时间
        $lottery->refresh();
        
        // 通过WebSocket广播封盘消息（广播失败不影响主流程）
        try {
            $this->broadcastLotteryStatus($lotteryId, '封盘', null, [
                'issue' => $lottery->issue,
                'closeTime' => $lottery->status2_time, // 封盘时间（格式：Y-m-d H:i:s）
                'delay' => $delay, // 延迟秒数
            ]);
        } catch (\Exception $e) {
            // 广播失败不影响封盘成功
            \think\facade\Log::error('封盘广播失败：' . $e->getMessage());
        }
        
        // 只有立即封盘（delay=0）时才发送本局数据，延时封盘由定时器发送
        if ($delay == 0) {
            // 封盘后，如果配置了 stop_data，查询并广播本期投注数据
            try {
                $stopData = get_sys_config('stop_data');
                // 检查配置是否为真（简化判断逻辑）
                $shouldBroadcast = $stopData;
                
                if ($shouldBroadcast) {
                    // 等待close_img广播完成后再发送本局数据（延迟100ms）
                    usleep(100000);
                    $this->broadcastLotteryBettingData($lotteryId);
                }
            } catch (\Exception $e) {
                // 广播投注数据失败不影响封盘成功
                \think\facade\Log::error('广播本期投注数据失败：' . $e->getMessage());
            }
        }
        
        $this->success('封盘成功');
    }

    /**
     * 开奖
     * @throws Throwable
     */
    public function openLottery(): void
    {
        $lotteryId = $this->request->post('id', 0);
        $code = $this->request->post('code', ''); // 接收 code（如 "02"）
        $image = $this->request->post('image', '');
        $autoCreateNewIssue = $this->request->post('auto_create_new_issue', false); // 是否自动创建新期数，默认 false
        
        if (empty($lotteryId)) {
            $this->error('期号ID不能为空');
        }
        
        if (empty($code)) {
            $this->error('开奖码号不能为空');
        }
        
        // 查询 codes 表，根据 code 查找对应的记录
        $codesModel = new \app\common\model\Codes();
        $codeRecord = $codesModel->where('code', $code)->with('zodiac')->find();
        
        if (!$codeRecord) {
            $this->error('未找到对应的码号记录');
        }
        
        // 将 code 转换为 number（例如 "02" -> 2）
        $openNumber = (int)$codeRecord->number;
        
        // 构建 open_arr
        $openArr = [
            ['key' => 'color', 'value' => $codeRecord->color],
            ['key' => 'zodiac', 'value' => $codeRecord->zodiac ? $codeRecord->zodiac->name : ''],
            ['key' => 'odd_even', 'value' => $codeRecord->odd_even == '1' ? '单' : '双'],
            ['key' => 'sized', 'value' => $codeRecord->sized == '1' ? '小' : '大'],
        ];
        
        // 先检查期号是否存在和状态
        $lottery = LotteryModel::find($lotteryId);
        if (!$lottery) {
            $this->error('期号不存在');
        }
        
        // 检查状态
        if (!in_array($lottery->status, ['1', '2', '3'])) {
            $this->error('只有等待开奖、封盘中或开奖中状态的期号才能开奖，当前状态：' . $lottery->status);
        }
        
        // 执行开奖（传入是否自动创建新期数的参数）
        $result = LotteryHelper::openLottery($lotteryId, $openNumber, $image, $codeRecord->code, $openArr, $autoCreateNewIssue);
        
        // 处理返回结果
        $newLottery = null;
        $previousLottery = null;
        
        if (is_array($result)) {
            // 自动创建新期数的情况
            if (!$result['success']) {
                // 开奖失败
                $lottery->refresh();
                if ($lottery->status == '4') {
                    // 实际上已经开奖成功了
                    \think\facade\Log::warning("开奖操作：期号 {$lotteryId} save() 返回 false，但状态已更新为已开奖");
                } else {
                    $this->error('开奖失败，请检查期号状态');
                }
            } else {
                // 开奖成功，获取新期数和上一期信息
                $newLottery = $result['newLottery'];
                $previousLottery = $result['previousLottery'];
            }
        } elseif (!$result) {
            // 不自动创建新期数的情况，返回 bool
            $lottery->refresh();
            if ($lottery->status == '4') {
                // 实际上已经开奖成功了
                \think\facade\Log::warning("开奖操作：期号 {$lotteryId} save() 返回 false，但状态已更新为已开奖");
            } else {
                $this->error('开奖失败，请检查期号状态');
            }
        }
        
        // 重新加载数据，确保获取最新的开奖信息
        $lottery->refresh();
        
        // 通过WebSocket广播开奖消息（广播失败不影响主流程）
        // 注意：历史走势广播会在 broadcastLotteryResult 方法内部调用
        \think\facade\Log::info('开始广播开奖结果：期号 ' . $lottery->issue);
        try {
            $this->broadcastLotteryResult($lottery);
            \think\facade\Log::info('开奖广播完成：期号 ' . $lottery->issue);
        } catch (\Exception $e) {
            // 广播失败不影响开奖成功
            \think\facade\Log::error('开奖广播异常：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
        
        // 根据配置统计本期投注者并广播
        try {
            $userBetCountConfig = get_sys_config('user_bet_count');
            \think\facade\Log::info("【统计检查】检查 user_bet_count 配置：值=" . var_export($userBetCountConfig, true) . "，类型=" . gettype($userBetCountConfig));
            
            // 配置存在判断：只要不是 null，就执行统计
            if ($userBetCountConfig !== null) {
                // 配置存在，统计并广播
                \think\facade\Log::info("【统计检查】user_bet_count 配置存在（值：{$userBetCountConfig}），开始统计并广播投注者数量");
                $this->broadcastUserBetCount($lottery);
            } else {
                \think\facade\Log::info("【统计检查】user_bet_count 配置不存在（为 null），跳过统计");
            }
        } catch (\Exception $e) {
            // 统计失败不影响开奖成功
            \think\facade\Log::error('【统计检查】统计投注者失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
        
        // 如果自动创建了新期数，也广播新期数消息
        if ($autoCreateNewIssue && $newLottery) {
            \think\facade\Log::info('开始广播自动创建的新期数：期号 ' . $newLottery->issue);
            try {
                $this->broadcastLotteryStatus($newLottery->id, '开启新期', $previousLottery);
                \think\facade\Log::info('自动创建新期数广播完成：期号 ' . $newLottery->issue);
            } catch (\Exception $e) {
                // 广播失败不影响开奖成功
                \think\facade\Log::error('自动创建新期数广播异常：' . $e->getMessage());
            }
        }
        
        // 构建响应数据
        $responseData = [
            'lottery' => $lottery->toArray(),
        ];
        
        // 如果自动创建了新期数，添加新期数信息
        if ($autoCreateNewIssue && $newLottery) {
            $responseData['newLottery'] = $newLottery->toArray();
            $responseData['previousLottery'] = $previousLottery ? $previousLottery->toArray() : false;
        }
        
        $this->success('开奖成功', $responseData);
    }

    /**
     * 广播期号状态变化（封盘等）
     * 
     * @param int $lotteryId 期号ID
     * @param string $action 操作名称
     * @param LotteryModel|false|null $previousLottery 上一期期号信息（可选，仅用于开启新期）
     * @param array $extraData 额外数据（可选，用于封盘时传递期号、封盘时间、延迟秒数等）
     */
    protected function broadcastLotteryStatus(int $lotteryId, string $action, $previousLottery = null, array $extraData = []): void
    {
        try {
            // 检查 Gateway 是否可用（在 HTTP 请求中可能不可用）
            if (!class_exists('GatewayWorker\Lib\Gateway')) {
                \think\facade\Log::error('Gateway 类不存在，无法发送 WebSocket 消息');
                return;
            }
            
            $lottery = LotteryModel::with('games')->find($lotteryId);
            if (!$lottery) {
                \think\facade\Log::error('广播期号状态变化失败：期号ID ' . $lotteryId . ' 不存在');
                return;
            }
            
            // 获取当前管理员信息
            $userInfo = null;
            try {
                if (isset($this->auth) && $this->auth) {
                    $adminData = $this->auth->getInfo();
                    if ($adminData) {
                        $userInfo = [
                            'type' => 'admin',
                            'id' => $adminData['id'] ?? 0,
                            'username' => $adminData['username'] ?? '',
                            'nickname' => $adminData['nickname'] ?? '',
                            'avatar' => $adminData['avatar'] ?? '',
                        ];
                    }
                }
            } catch (\Exception $e) {
                // 获取管理员信息失败，不影响广播
                \think\facade\Log::error('获取管理员信息失败：' . $e->getMessage());
            }
            
            // 构建消息数据
            $messageData = [
                'type' => 'lottery-status',
                'data' => [
                    'lottery' => $lottery->toArray(),
                    'action' => $action,
                    'time' => date('Y-m-d H:i:s'),
                ],
                'path' => 'worker/Game/lotteryStatus',
                'time' => time(),
            ];
            
            // 如果有管理员信息，添加到消息中（使用 user 键，包含 type 字段）
            if ($userInfo) {
                $messageData['data']['user'] = $userInfo;
            }
            
            // 如果有额外数据（如封盘时的期号、封盘时间、延迟秒数），添加到消息中
            if (!empty($extraData)) {
                $messageData['data'] = array_merge($messageData['data'], $extraData);
            }
            
            // 如果是开启新期，添加上一期信息
            if ($action === '开启新期' && $previousLottery !== null) {
                try {
                    // 记录上一期信息的类型和值，便于调试
                    \think\facade\Log::info('广播开启新期 - 上一期信息类型：' . gettype($previousLottery) . '，值：' . var_export($previousLottery, true));
                    
                    if ($previousLottery === false) {
                        // 今日没有上一期
                        $messageData['data']['previousLottery'] = false;
                        \think\facade\Log::info('广播开启新期 - 今日没有上一期');
                    } elseif ($previousLottery instanceof LotteryModel) {
                        // 有上一期，加载关联数据并转换为数组
                        try {
                            // 尝试加载关联数据（如果失败不影响）
                            $previousLottery->load('games');
                        } catch (\Exception $e) {
                            \think\facade\Log::warning('加载上一期关联数据失败：' . $e->getMessage() . '，继续使用现有数据');
                        }
                        
                        // 转换为数组
                        $previousLotteryArray = $previousLottery->toArray();
                        $messageData['data']['previousLottery'] = $previousLotteryArray;
                        \think\facade\Log::info('广播开启新期 - 上一期期号：' . $previousLottery->issue . '，状态：' . $previousLottery->status . '，数组键：' . implode(',', array_keys($previousLotteryArray)) . '，数组内容：' . json_encode($previousLotteryArray, JSON_UNESCAPED_UNICODE));
                    } else {
                        // 其他情况，尝试转换为数组
                        if (is_object($previousLottery) && method_exists($previousLottery, 'toArray')) {
                            // 如果是对象且有 toArray 方法，尝试调用
                            $messageData['data']['previousLottery'] = $previousLottery->toArray();
                            \think\facade\Log::info('广播开启新期 - 上一期信息通过 toArray() 转换成功');
                        } else {
                            // 其他情况，传空数组
                            $messageData['data']['previousLottery'] = [];
                            \think\facade\Log::warning('广播开启新期 - 上一期信息类型异常：' . gettype($previousLottery) . '，值：' . var_export($previousLottery, true));
                        }
                    }
                } catch (\Exception $e) {
                    // 处理上一期信息时出错，记录日志但不影响广播
                    \think\facade\Log::error('处理上一期信息失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
                    // 出错时，尝试直接使用原始值（如果是 false 或数组）
                    if ($previousLottery === false) {
                        $messageData['data']['previousLottery'] = false;
                    } else {
                        $messageData['data']['previousLottery'] = [];
                    }
                }
            }
            
            $message = json_encode($messageData);
            
            \think\facade\Log::info('准备广播期号状态变化：期号 ' . $lottery->issue . '，操作：' . $action . '，消息长度：' . strlen($message));
            
            // 广播给所有在线用户
            // 注意：在 HTTP 请求中使用 Gateway 时，Gateway 可能无法直接使用
            // 如果失败，会抛出异常，但不会影响主流程
            Gateway::sendToAll($message);
            \think\facade\Log::info('期号状态变化已通过 WebSocket 广播：期号 ' . $lottery->issue . '，操作：' . $action);
            
            // 保存消息到数据库
            $this->saveLotteryStatusMessage($lottery, $action, $userInfo, $extraData, $previousLottery);
        } catch (\Exception $e) {
            // 记录错误但不影响主流程
            \think\facade\Log::error('广播期号状态变化失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }
    
    /**
     * 保存期号状态消息到数据库
     * 
     * @param LotteryModel $lottery 期号对象
     * @param string $action 操作名称
     * @param array|null $userInfo 管理员信息
     * @param array $extraData 额外数据
     * @param LotteryModel|false|null $previousLottery 上一期信息
     */
    protected function saveLotteryStatusMessage(LotteryModel $lottery, string $action, ?array $userInfo, array $extraData = [], $previousLottery = null): void
    {
        try {
            // 构建消息文本
            $messageText = '';
            if ($action === '封盘') {
                // 检查是否有延迟秒数（从 extraData 中获取）
                $delay = $extraData['delay'] ?? 0;
                if ($delay > 0) {
                    // 有延迟，显示"n秒后停止攻击"
                    $messageText = "第{$lottery->issue}期{$delay}秒后停止攻击";
                } else {
                    // 立即封盘，显示"已封盘"
                $messageText = "第{$lottery->issue}期已封盘";
                }
            } else if ($action === '开启新期') {
                $messageText = "第{$lottery->issue}期已开启";
            } else {
                $messageText = $action;
            }
            
            // 构建发送者信息
            // 如果没有用户信息，使用默认管理员信息（id为1）
            if (!$userInfo) {
                $userInfo = \app\common\library\AdminHelper::getAdminInfo(1, '22');
            }
            
                $senderData = [
                    'name' => $userInfo['nickname'] ?? $userInfo['username'] ?? '管理员',
                    'avatar' => $userInfo['avatar'] ?? '',
                    'id' => $userInfo['id'] ?? 0,
                    'username' => $userInfo['username'] ?? '',
                    'nickname' => $userInfo['nickname'] ?? '',
                'type' => $userInfo['type'] ?? 'admin',
                'member_id' => $userInfo['id'] ?? 0,
                'group_id' => '22',
                ];
            
            // 检查是否需要发送图片消息
            $imageUrl = null;
            // 对于"n秒后封盘"的情况，强制发送文字消息，不发送图片
            $delay = $extraData['delay'] ?? 0;
            $forceTextMessage = ($action === '封盘' && $delay > 0);
            
            if (!$forceTextMessage) {
                if ($action === '开启新期') {
                    // 获取开启新期的图片配置
                    $imageUrl = get_sys_config('open_img');
                } else if ($action === '封盘') {
                    // 获取封盘的图片配置
                    $imageUrl = get_sys_config('close_img');
                }
            }
            
            // 如果配置了图片且图片地址不为空，且不是强制文字消息，发送图片消息
            if (!empty($imageUrl) && !$forceTextMessage) {
                // 构建图片消息的 payload
                $imagePayload = [
                    'contentType' => 'image/jpg',
                    'name' => $action === '开启新期' ? 'open-issue.jpg' : 'close-issue.jpg',
                    'size' => 0,
                    'url' => $imageUrl,
                    'width' => 0,
                    'height' => 0,
                    'thumbnail' => $imageUrl
                ];
                
                // 构建图片消息数据
                $imageMessageData = [
                    'message_id' => ChatMessage::generateMessageId(),
                    'group_id' => '22',
                    'sender_id' => 'admin_' . ($userInfo['id'] ?? 0),
                    'sender_type' => 'admin',
                    'type' => 'image',
                    'payload' => $imagePayload,
                    'sender_data' => $senderData,
                    'lottery_id' => $lottery->id,
                    'games_id' => $lottery->games_id ?? null,
                    'status' => 'success',
                    'recalled' => '0',
                    'is_hide' => '0',
                    'timestamp' => (int)(microtime(true) * 1000),
                    'extra_data' => array_merge([
                        'action' => $action,
                        'issue' => $lottery->issue,
                    ], $extraData)
                ];
                
                // 如果是开启新期，添加上一期信息到 extra_data
                if ($action === '开启新期' && $previousLottery !== null) {
                    if ($previousLottery === false) {
                        $imageMessageData['extra_data']['previousLottery'] = false;
                    } else if ($previousLottery instanceof LotteryModel) {
                        $imageMessageData['extra_data']['previousLottery'] = $previousLottery->toArray();
                    }
                }
                
                // 保存图片消息到数据库
                $savedImageMessage = ChatMessage::saveMessage($imageMessageData);
                \think\facade\Log::info('期号状态图片消息已保存到数据库：期号 ' . $lottery->issue . '，操作：' . $action . '，图片地址：' . $imageUrl);
                
                // 通过WebSocket推送图片消息到前端
                if ($savedImageMessage && class_exists('GatewayWorker\Lib\Gateway')) {
                    try {
                        $broadcastData = [
                            'type' => 'text',
                            'data' => [
                                'messageId' => $imageMessageData['message_id'],
                                'groupId' => $imageMessageData['group_id'],
                                'senderId' => $imageMessageData['sender_id'],
                                'senderData' => $senderData,
                                'type' => 'image',
                                'payload' => $imagePayload,
                                'timestamp' => $imageMessageData['timestamp'],
                                'recalled' => false,
                                'status' => 'success',
                                'isHide' => 0,
                            ],
                            'path' => 'admin/Lottery/chatMessage',
                            'time' => time(),
                        ];
                        Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                        \think\facade\Log::info('期号状态图片消息已通过WebSocket推送：期号 ' . $lottery->issue);
                    } catch (\Exception $e) {
                        \think\facade\Log::error('推送期号状态图片消息失败：' . $e->getMessage());
                    }
                }
            } else {
                // 没有配置图片，发送文字消息
            // 构建 payload
            $payload = [
                'text' => $messageText
            ];
            
            // 如果是开启新期，添加上一期信息
            if ($action === '开启新期' && $previousLottery !== null) {
                if ($previousLottery === false) {
                    $payload['previousLottery'] = false;
                } else if ($previousLottery instanceof LotteryModel) {
                    $payload['previousLottery'] = $previousLottery->toArray();
                }
            }
            
            // 构建消息数据
            $messageData = [
                'message_id' => ChatMessage::generateMessageId(),
                'group_id' => '22', // 默认群组ID，可根据实际情况调整
                'sender_id' => 'admin_' . ($userInfo['id'] ?? 0),
                'sender_type' => 'admin',
                'type' => 'lottery-status',
                'payload' => $payload,
                'sender_data' => $senderData,
                'lottery_id' => $lottery->id,
                'games_id' => $lottery->games_id ?? null,
                'status' => 'success',
                'recalled' => '0', // enum('0','1') 需要字符串
                'is_hide' => '0', // enum('0','1') 需要字符串
                'timestamp' => (int)(microtime(true) * 1000), // 毫秒级时间戳
                'extra_data' => array_merge([
                    'action' => $action,
                    'issue' => $lottery->issue,
                ], $extraData)
            ];
            
            // 保存到数据库
                $savedMessage = ChatMessage::saveMessage($messageData);
            \think\facade\Log::info('期号状态消息已保存到数据库：期号 ' . $lottery->issue . '，操作：' . $action);
                
                // 通过WebSocket推送文字消息到前端
                if ($savedMessage && class_exists('GatewayWorker\Lib\Gateway')) {
                    try {
                        $broadcastData = [
                            'type' => 'text',
                            'data' => [
                                'messageId' => $messageData['message_id'],
                                'groupId' => $messageData['group_id'],
                                'senderId' => $messageData['sender_id'],
                                'senderData' => $senderData,
                                'type' => $messageData['type'],
                                'payload' => $payload,
                                'timestamp' => $messageData['timestamp'],
                                'recalled' => false,
                                'status' => 'success',
                                'isHide' => 0,
                            ],
                            'path' => 'admin/Lottery/chatMessage',
                            'time' => time(),
                        ];
                        Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                        \think\facade\Log::info('期号状态消息已通过WebSocket推送：期号 ' . $lottery->issue);
                    } catch (\Exception $e) {
                        \think\facade\Log::error('推送期号状态消息失败：' . $e->getMessage());
                    }
                }
            }
            
            // 如果是开启新期，处理额外的广播数据
            if ($action === '开启新期') {
                $this->handleOpenSendData($lottery, $userInfo, $previousLottery, $extraData);
            }
        } catch (\Exception $e) {
            // 保存失败不影响主流程
            \think\facade\Log::error('保存期号状态消息失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }
    
    /**
     * 处理开启新期的额外广播数据
     * 
     * @param LotteryModel $lottery 期号对象
     * @param array|null $userInfo 管理员信息
     * @param LotteryModel|false|null $previousLottery 上一期信息
     * @param array $extraData 额外数据
     */
    protected function handleOpenSendData(LotteryModel $lottery, ?array $userInfo, $previousLottery = null, array $extraData = []): void
    {
        try {
            // 1. 获取 open_send_data 配置
            $openSendData = get_sys_config('open_send_data');
            
            // 2. 如果配置为否（null/空），不做操作
            if (empty($openSendData)) {
                \think\facade\Log::info('开启新期额外广播：open_send_data 配置为空，跳过');
                return;
            }
            
            // 将配置转换为数组（如果是字符串，尝试解析）
            if (is_string($openSendData)) {
                $openSendData = json_decode($openSendData, true);
            }
            
            if (!is_array($openSendData)) {
                \think\facade\Log::warning('开启新期额外广播：open_send_data 配置格式错误，跳过');
                return;
            }
            
            // 3. 如果存在 key1（关闭发送），不做操作
            if (in_array('key1', $openSendData)) {
                \think\facade\Log::info('开启新期额外广播：存在 key1（关闭发送），跳过');
                return;
            }
            
            // 构建发送者信息
            if (!$userInfo) {
                $userInfo = \app\common\library\AdminHelper::getAdminInfo(1, '22');
            }
            
            $senderData = [
                'name' => $userInfo['nickname'] ?? $userInfo['username'] ?? '管理员',
                'avatar' => $userInfo['avatar'] ?? '',
                'id' => $userInfo['id'] ?? 0,
                'username' => $userInfo['username'] ?? '',
                'nickname' => $userInfo['nickname'] ?? '',
                'type' => $userInfo['type'] ?? 'admin',
                'member_id' => $userInfo['id'] ?? 0,
                'group_id' => '22',
            ];
            
            $hasKey2 = in_array('key2', $openSendData);
            $hasKey3 = in_array('key3', $openSendData);
            
            // 4. 如果只存在 key2，发送文字消息
            if ($hasKey2 && !$hasKey3) {
                $this->sendOpenTextMessages($lottery, $senderData, $previousLottery, $extraData);
            }
            // 5. 如果只存在 key3，发送图片消息
            elseif ($hasKey3 && !$hasKey2) {
                $this->sendOpenImageMessages($lottery, $senderData, $previousLottery, $extraData);
            }
            // 6. 如果 key2 和 key3 都存在，文字和图片都发送
            elseif ($hasKey2 && $hasKey3) {
                $this->sendOpenTextMessages($lottery, $senderData, $previousLottery, $extraData);
                $this->sendOpenImageMessages($lottery, $senderData, $previousLottery, $extraData);
            }
        } catch (\Exception $e) {
            \think\facade\Log::error('处理开启新期额外广播数据失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }
    
    /**
     * 发送开启新期的文字消息
     * 
     * @param LotteryModel $lottery 期号对象
     * @param array $senderData 发送者信息
     * @param LotteryModel|false|null $previousLottery 上一期信息
     * @param array $extraData 额外数据
     */
    protected function sendOpenTextMessages(LotteryModel $lottery, array $senderData, $previousLottery = null, array $extraData = []): void
    {
        try {
            // 获取文字配置
            $textConfig = get_sys_config('open_send_data_text');
            if (empty($textConfig)) {
                \think\facade\Log::warning('开启新期额外广播：open_send_data_text 配置为空，跳过文字消息');
                return;
            }
            
            // 使用 "|" 切割成数组
            $textArray = explode('|', $textConfig);
            $textArray = array_filter(array_map('trim', $textArray)); // 去除空值和空格
            
            if (empty($textArray)) {
                \think\facade\Log::warning('开启新期额外广播：文字内容为空，跳过文字消息');
                return;
            }
            
            \think\facade\Log::info('开启新期额外广播：准备发送 ' . count($textArray) . ' 条文字消息');
            
            // 遍历发送文字消息
            foreach ($textArray as $text) {
                if (empty($text)) {
                    continue;
                }
                
                $payload = [
                    'text' => $text
                ];
                
                // 如果是开启新期，添加上一期信息
                if ($previousLottery !== null) {
                    if ($previousLottery === false) {
                        $payload['previousLottery'] = false;
                    } else if ($previousLottery instanceof LotteryModel) {
                        $payload['previousLottery'] = $previousLottery->toArray();
                    }
                }
                
                // 构建消息数据
                $messageData = [
                    'message_id' => ChatMessage::generateMessageId(),
                    'group_id' => '22',
                    'sender_id' => 'admin_' . ($senderData['id'] ?? 0),
                    'sender_type' => 'admin',
                    'type' => 'lottery-status',
                    'payload' => $payload,
                    'sender_data' => $senderData,
                    'lottery_id' => $lottery->id,
                    'games_id' => $lottery->games_id ?? null,
                    'status' => 'success',
                    'recalled' => '0',
                    'is_hide' => '0',
                    'timestamp' => (int)(microtime(true) * 1000),
                    'extra_data' => array_merge([
                        'action' => '开启新期',
                        'issue' => $lottery->issue,
                        'source' => 'open_send_data_text',
                    ], $extraData)
                ];
                
                // 保存到数据库
                $savedMessage = ChatMessage::saveMessage($messageData);
                if ($savedMessage) {
                    \think\facade\Log::info('开启新期额外广播文字消息已保存到数据库：期号 ' . $lottery->issue . '，内容：' . $text);
                    
                    // 通过WebSocket推送文字消息到前端
                    if (class_exists('GatewayWorker\Lib\Gateway')) {
                        try {
                            $broadcastData = [
                                'type' => 'text',
                                'data' => [
                                    'messageId' => $messageData['message_id'],
                                    'groupId' => $messageData['group_id'],
                                    'senderId' => $messageData['sender_id'],
                                    'senderData' => $senderData,
                                    'type' => $messageData['type'],
                                    'payload' => $payload,
                                    'timestamp' => $messageData['timestamp'],
                                    'recalled' => false,
                                    'status' => 'success',
                                    'isHide' => 0,
                                ],
                                'path' => 'admin/Lottery/chatMessage',
                                'time' => time(),
                            ];
                            Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                            \think\facade\Log::info('开启新期额外广播文字消息已通过WebSocket推送：期号 ' . $lottery->issue . '，内容：' . $text);
                        } catch (\Exception $e) {
                            \think\facade\Log::error('推送开启新期额外广播文字消息失败：' . $e->getMessage());
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            \think\facade\Log::error('发送开启新期文字消息失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }
    
    /**
     * 发送开启新期的图片消息
     * 
     * @param LotteryModel $lottery 期号对象
     * @param array $senderData 发送者信息
     * @param LotteryModel|false|null $previousLottery 上一期信息
     * @param array $extraData 额外数据
     */
    protected function sendOpenImageMessages(LotteryModel $lottery, array $senderData, $previousLottery = null, array $extraData = []): void
    {
        try {
            // 获取图片配置
            $imageConfig = get_sys_config('open_send_data_img');
            if (empty($imageConfig)) {
                \think\facade\Log::warning('开启新期额外广播：open_send_data_img 配置为空，跳过图片消息');
                return;
            }
            
            // 使用 "," 切割成数组
            $imageArray = explode(',', $imageConfig);
            $imageArray = array_filter(array_map('trim', $imageArray)); // 去除空值和空格
            
            if (empty($imageArray)) {
                \think\facade\Log::warning('开启新期额外广播：图片内容为空，跳过图片消息');
                return;
            }
            
            \think\facade\Log::info('开启新期额外广播：准备发送 ' . count($imageArray) . ' 条图片消息');
            
            // 遍历发送图片消息
            foreach ($imageArray as $imageUrl) {
                if (empty($imageUrl)) {
                    continue;
                }
                
                // 构建图片消息的 payload
                $imagePayload = [
                    'contentType' => 'image/jpg',
                    'name' => 'open-send-data.jpg',
                    'size' => 0,
                    'url' => $imageUrl,
                    'width' => 0,
                    'height' => 0,
                    'thumbnail' => $imageUrl
                ];
                
                // 构建图片消息数据
                $imageMessageData = [
                    'message_id' => ChatMessage::generateMessageId(),
                    'group_id' => '22',
                    'sender_id' => 'admin_' . ($senderData['id'] ?? 0),
                    'sender_type' => 'admin',
                    'type' => 'image',
                    'payload' => $imagePayload,
                    'sender_data' => $senderData,
                    'lottery_id' => $lottery->id,
                    'games_id' => $lottery->games_id ?? null,
                    'status' => 'success',
                    'recalled' => '0',
                    'is_hide' => '0',
                    'timestamp' => (int)(microtime(true) * 1000),
                    'extra_data' => array_merge([
                        'action' => '开启新期',
                        'issue' => $lottery->issue,
                        'source' => 'open_send_data_img',
                    ], $extraData)
                ];
                
                // 如果是开启新期，添加上一期信息到 extra_data
                if ($previousLottery !== null) {
                    if ($previousLottery === false) {
                        $imageMessageData['extra_data']['previousLottery'] = false;
                    } else if ($previousLottery instanceof LotteryModel) {
                        $imageMessageData['extra_data']['previousLottery'] = $previousLottery->toArray();
                    }
                }
                
                // 保存图片消息到数据库
                $savedImageMessage = ChatMessage::saveMessage($imageMessageData);
                if ($savedImageMessage) {
                    \think\facade\Log::info('开启新期额外广播图片消息已保存到数据库：期号 ' . $lottery->issue . '，图片地址：' . $imageUrl);
                    
                    // 通过WebSocket推送图片消息到前端
                    if (class_exists('GatewayWorker\Lib\Gateway')) {
                        try {
                            $broadcastData = [
                                'type' => 'text',
                                'data' => [
                                    'messageId' => $imageMessageData['message_id'],
                                    'groupId' => $imageMessageData['group_id'],
                                    'senderId' => $imageMessageData['sender_id'],
                                    'senderData' => $senderData,
                                    'type' => 'image',
                                    'payload' => $imagePayload,
                                    'timestamp' => $imageMessageData['timestamp'],
                                    'recalled' => false,
                                    'status' => 'success',
                                    'isHide' => 0,
                                ],
                                'path' => 'admin/Lottery/chatMessage',
                                'time' => time(),
                            ];
                            Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                            \think\facade\Log::info('开启新期额外广播图片消息已通过WebSocket推送：期号 ' . $lottery->issue . '，图片地址：' . $imageUrl);
                        } catch (\Exception $e) {
                            \think\facade\Log::error('推送开启新期额外广播图片消息失败：' . $e->getMessage());
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            \think\facade\Log::error('发送开启新期图片消息失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }

    /**
     * 广播开奖结果
     * 
     * @param LotteryModel $lottery 开奖记录
     */
    protected function broadcastLotteryResult(LotteryModel $lottery): void
    {
        try {
            // 检查 Gateway 是否可用（在 HTTP 请求中可能不可用）
            if (!class_exists('GatewayWorker\Lib\Gateway')) {
                \think\facade\Log::error('Gateway 类不存在，无法发送 WebSocket 消息');
                return;
            }
            
            // 确保加载关联数据（和封盘广播方法保持一致）
            $lottery = LotteryModel::with('games')->find($lottery->id);
            if (!$lottery) {
                \think\facade\Log::error('广播开奖结果失败：期号不存在');
                return;
            }
            
            // 获取 open_arr
            // 由于模型中 open_arr 定义为 json 类型，ThinkPHP 会自动解码
            // 但为了确保数据正确，我们从多个途径获取
            $openArr = [];
            
            // 方法1：通过访问器获取（优先）
            $openArrFromAttr = $lottery->open_arr;
            if (!empty($openArrFromAttr) && is_array($openArrFromAttr)) {
                $openArr = $openArrFromAttr;
            }
            
            // 方法2：如果访问器返回空，从原始数据获取（不经过访问器）
            if (empty($openArr)) {
                $rawData = $lottery->getData();
                if (isset($rawData['open_arr'])) {
                    $rawOpenArr = $rawData['open_arr'];
                    // 如果是字符串，解析为数组
                    if (is_string($rawOpenArr) && !empty($rawOpenArr)) {
                        $decoded = json_decode($rawOpenArr, true);
                        if (is_array($decoded) && !empty($decoded)) {
                            $openArr = $decoded;
                        }
                    } elseif (is_array($rawOpenArr) && !empty($rawOpenArr)) {
                        $openArr = $rawOpenArr;
                    }
                }
            }
            
            // 方法3：如果还是空，尝试从 toArray() 中获取
            if (empty($openArr)) {
                $lotteryArray = $lottery->toArray();
                if (isset($lotteryArray['open_arr']) && is_array($lotteryArray['open_arr']) && !empty($lotteryArray['open_arr'])) {
                    $openArr = $lotteryArray['open_arr'];
                }
            }
            
            // 记录日志以便调试
            \think\facade\Log::info('广播开奖结果 - 期号：' . $lottery->issue . '，open_arr 原始数据：' . json_encode($lottery->getData('open_arr'), JSON_UNESCAPED_UNICODE));
            \think\facade\Log::info('广播开奖结果 - 期号：' . $lottery->issue . '，open_arr 最终数据：' . json_encode($openArr, JSON_UNESCAPED_UNICODE));
            
            // 获取当前管理员信息
            $userInfo = null;
            try {
                if (isset($this->auth) && $this->auth) {
                    $adminData = $this->auth->getInfo();
                    if ($adminData) {
                        $userInfo = [
                            'type' => 'admin',
                            'id' => $adminData['id'] ?? 0,
                            'username' => $adminData['username'] ?? '',
                            'nickname' => $adminData['nickname'] ?? '',
                            'avatar' => $adminData['avatar'] ?? '',
                        ];
                    }
                }
            } catch (\Exception $e) {
                // 获取管理员信息失败，不影响广播
                \think\facade\Log::error('获取管理员信息失败：' . $e->getMessage());
            }
            
            // 构建消息数据（和封盘广播方法格式保持一致）
            $lotteryArray = $lottery->toArray();
            $messageData = [
                'type' => 'lottery-result',
                'data' => [
                    'lottery' => $lotteryArray,
                    'openArr' => $openArr ?: [], // 确保是数组
                    // 单独提取关键字段，方便前端使用
                    'open_number' => $lotteryArray['open_number'] ?? '',
                    'issue' => $lotteryArray['issue'] ?? '',
                    'open_time' => $lotteryArray['open_time'] ?? null,
                    'image' => $lotteryArray['image'] ?? '', // 开奖图片
                    'time' => date('Y-m-d H:i:s'),
                ],
                'path' => 'worker/Game/lotteryResult',
                'time' => time(),
            ];
            
            // 如果有管理员信息，添加到消息中（使用 user 键，包含 type 字段）
            if ($userInfo) {
                $messageData['data']['user'] = $userInfo;
            }
            
            $message = json_encode($messageData);
            
            \think\facade\Log::info('准备广播开奖结果：期号 ' . $lottery->issue . '，消息长度：' . strlen($message));
            
            // 广播给所有在线用户（和封盘广播方法保持一致）
            // 注意：在 HTTP 请求中使用 Gateway 时，Gateway 可能无法直接使用
            // 如果失败，会抛出异常，但不会影响主流程
            Gateway::sendToAll($message);
            \think\facade\Log::info('开奖结果已通过 WebSocket 广播：期号 ' . $lottery->issue);
            
            // 保存消息到数据库
            $this->saveLotteryResultMessage($lottery, $userInfo, $openArr);
            
            // 广播历史走势（在开奖广播之后）
            try {
                \think\facade\Log::info('【历史走势】在开奖广播后开始广播历史走势：期号 ' . $lottery->issue);
                $this->broadcastHistoryTrend($lottery);
                \think\facade\Log::info('【历史走势】历史走势广播完成：期号 ' . $lottery->issue);
            } catch (\Exception $e) {
                // 历史走势广播失败不影响开奖广播
                \think\facade\Log::error('【历史走势】历史走势广播异常：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
            }
            
            // 开奖后，如果配置了 result_data，查询并广播中奖名单
            try {
                $resultData = get_sys_config('result_data');
                // 检查配置是否为真（可能是数组或布尔值）
                $shouldBroadcast = false;
                if (is_array($resultData)) {
                    foreach ($resultData as $item) {
                        if (isset($item['key']) && $item['key'] === 'result_data' && !empty($item['value'])) {
                            $shouldBroadcast = true;
                            break;
                        }
                    }
                } elseif ($resultData === true || $resultData === '1' || $resultData === 1) {
                    $shouldBroadcast = true;
                }
                
                if ($shouldBroadcast) {
                    $this->broadcastWinningList($lottery, $userInfo, $openArr);
                }
            } catch (\Exception $e) {
                // 广播中奖名单失败不影响开奖广播
                \think\facade\Log::error('广播中奖名单失败：' . $e->getMessage());
            }
        } catch (\Exception $e) {
            // 记录错误但不影响主流程
            \think\facade\Log::error('广播开奖结果失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }
    
    /**
     * 保存开奖结果消息到数据库
     * 
     * @param LotteryModel $lottery 期号对象
     * @param array|null $userInfo 管理员信息
     * @param array $openArr 开奖数组
     */
    protected function saveLotteryResultMessage(LotteryModel $lottery, ?array $userInfo, array $openArr = []): void
    {
        try {
            // 构建开奖信息文本
            $color = '';
            $zodiac = '';
            $oddEven = '';
            $size = '';
            
            if (is_array($openArr)) {
                foreach ($openArr as $item) {
                    if (isset($item['key']) && isset($item['value'])) {
                        if ($item['key'] === 'color') {
                            // 将英文颜色转换为中文
                            $colorValue = strtolower($item['value']);
                            if ($colorValue === 'red') {
                                $color = '红';
                            } else if ($colorValue === 'blue') {
                                $color = '蓝';
                            } else if ($colorValue === 'green') {
                                $color = '绿';
                            } else {
                                $color = $item['value']; // 如果已经是中文或其他值，保持原样
                            }
                        }
                        else if ($item['key'] === 'zodiac') $zodiac = $item['value'];
                        else if ($item['key'] === 'odd_even') $oddEven = $item['value'];
                        else if ($item['key'] === 'sized') $size = $item['value'];
                    }
                }
            }
            
            $messageText = "第{$lottery->issue}期开奖结果：{$lottery->open_number}，{$zodiac}，{$color}，{$size}，{$oddEven}";
            
            // 构建发送者信息
            // 如果没有用户信息，使用默认管理员信息（id为1）
            if (!$userInfo) {
                $userInfo = \app\common\library\AdminHelper::getAdminInfo(1, '22');
            }
            
                $senderData = [
                    'name' => $userInfo['nickname'] ?? $userInfo['username'] ?? '管理员',
                    'avatar' => $userInfo['avatar'] ?? '',
                    'id' => $userInfo['id'] ?? 0,
                    'username' => $userInfo['username'] ?? '',
                    'nickname' => $userInfo['nickname'] ?? '',
                'type' => $userInfo['type'] ?? 'admin',
                'member_id' => $userInfo['id'] ?? 0,
                'group_id' => '22',
                ];
            
            // 构建 payload
            $payload = [
                'text' => $messageText
            ];
            
            // 构建消息数据
            $messageData = [
                'message_id' => ChatMessage::generateMessageId(),
                'group_id' => '22', // 默认群组ID，可根据实际情况调整
                'sender_id' => 'admin_' . ($userInfo['id'] ?? 0),
                'sender_type' => 'admin',
                'type' => 'lottery-result',
                'payload' => $payload,
                'sender_data' => $senderData,
                'lottery_id' => $lottery->id,
                'games_id' => $lottery->games_id ?? null,
                'status' => 'success',
                'recalled' => '0', // enum('0','1') 需要字符串
                'is_hide' => '0', // enum('0','1') 需要字符串
                'timestamp' => (int)(microtime(true) * 1000), // 毫秒级时间戳
                'extra_data' => [
                    'issue' => $lottery->issue,
                    'open_number' => $lottery->open_number ?? '',
                    'open_time' => $lottery->open_time ?? null,
                    'image' => $lottery->image ?? '',
                    'openArr' => $openArr
                ]
            ];
            
            // 保存到数据库
            $savedMessage = ChatMessage::saveMessage($messageData);
            \think\facade\Log::info('开奖结果消息已保存到数据库：期号 ' . $lottery->issue);
            
            // 通过WebSocket推送文字消息到前端
            if ($savedMessage && class_exists('GatewayWorker\Lib\Gateway')) {
                try {
                    $broadcastData = [
                        'type' => 'text',
                        'data' => [
                            'messageId' => $messageData['message_id'],
                            'groupId' => $messageData['group_id'],
                            'senderId' => $messageData['sender_id'],
                            'senderData' => $senderData,
                            'type' => $messageData['type'],
                            'payload' => $payload,
                            'timestamp' => $messageData['timestamp'],
                            'recalled' => false,
                            'status' => 'success',
                            'isHide' => 0,
                        ],
                        'path' => 'admin/Lottery/chatMessage',
                        'time' => time(),
                    ];
                    Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                    \think\facade\Log::info('开奖结果消息已通过WebSocket推送：期号 ' . $lottery->issue);
                } catch (\Exception $e) {
                    \think\facade\Log::error('推送开奖结果消息失败：' . $e->getMessage());
                }
            }
            
            // 如果有开奖图片，再保存一条图片消息
            if (!empty($lottery->image)) {
                $imagePayload = [
                    'contentType' => 'image/jpg',
                    'name' => 'lottery-image.jpg',
                    'size' => 0,
                    'url' => $lottery->image,
                    'width' => 0,
                    'height' => 0,
                    'thumbnail' => $lottery->image
                ];
                
                $imageMessageData = [
                    'message_id' => ChatMessage::generateMessageId(),
                    'group_id' => '22',
                    'sender_id' => $userInfo ? ('admin_' . ($userInfo['id'] ?? 0)) : 'system',
                    'sender_type' => $userInfo ? 'admin' : 'system',
                    'type' => 'image',
                    'payload' => $imagePayload,
                    'sender_data' => $senderData,
                    'lottery_id' => $lottery->id,
                    'games_id' => $lottery->games_id ?? null,
                    'status' => 'success',
                    'recalled' => '0', // enum('0','1') 需要字符串
                    'is_hide' => '0', // enum('0','1') 需要字符串
                    'timestamp' => (int)(microtime(true) * 1000) + 1, // 比文本消息晚1毫秒
                    'extra_data' => [
                        'related_to' => 'lottery-result',
                        'issue' => $lottery->issue
                    ]
                ];
                
                $savedImageMessage = ChatMessage::saveMessage($imageMessageData);
                \think\facade\Log::info('开奖图片消息已保存到数据库：期号 ' . $lottery->issue);
                
                // 通过WebSocket推送图片消息到前端
                if ($savedImageMessage && class_exists('GatewayWorker\Lib\Gateway')) {
                    try {
                        $broadcastData = [
                            'type' => 'text',
                            'data' => [
                                'messageId' => $imageMessageData['message_id'],
                                'groupId' => $imageMessageData['group_id'],
                                'senderId' => $imageMessageData['sender_id'],
                                'senderData' => $senderData,
                                'type' => 'image',
                                'payload' => $imagePayload,
                                'timestamp' => $imageMessageData['timestamp'],
                                'recalled' => false,
                                'status' => 'success',
                                'isHide' => 0,
                            ],
                            'path' => 'admin/Lottery/chatMessage',
                            'time' => time(),
                        ];
                        Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                        \think\facade\Log::info('开奖图片消息已通过WebSocket推送：期号 ' . $lottery->issue);
                    } catch (\Exception $e) {
                        \think\facade\Log::error('推送开奖图片消息失败：' . $e->getMessage());
                    }
                }
            }
        } catch (\Exception $e) {
            // 保存失败不影响主流程
            \think\facade\Log::error('保存开奖结果消息失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }

    /**
     * 广播历史走势（近20期已开奖记录）
     * 
     * @param LotteryModel $lottery 当前期号对象
     * @return void
     */
    protected function broadcastHistoryTrend(LotteryModel $lottery): void
    {
        try {
            \think\facade\Log::info('【历史走势】开始执行，期号ID：' . $lottery->id . '，期号：' . $lottery->issue . '，游戏ID：' . $lottery->games_id);
            
            // 检查 Gateway 是否可用
            if (!class_exists('GatewayWorker\Lib\Gateway')) {
                \think\facade\Log::error('【历史走势】Gateway 类不存在，无法发送 WebSocket 消息');
                return;
            }
            
            \think\facade\Log::info('【历史走势】Gateway 类存在，开始查询历史记录');
            
            // 查询近20期已开奖的记录（id倒序，状态为4=已开奖，包括当前期号）
            $historyLotteries = LotteryModel::where('games_id', $lottery->games_id)
                ->where('status', '4') // 已开奖
                ->where('id', '<=', $lottery->id) // 包括当前期号
                ->order('id', 'desc')
                ->limit(20)
                ->select();
            
            \think\facade\Log::info('【历史走势】查询到历史记录数量：' . $historyLotteries->count());
            
            if ($historyLotteries->isEmpty()) {
                \think\facade\Log::info('【历史走势】没有历史开奖记录，跳过广播');
                return;
            }
            
            // 构建历史走势文本
            $trendLines = [];
            foreach ($historyLotteries as $historyLottery) {
                // 获取开奖号码
                $openNumber = $historyLottery->open_number ?? '';
                
                // 格式化号码为两位数（如：03）
                // 如果 open_number 是 code（如 "02"），直接使用；如果是数字，转换为两位数
                if (is_numeric($openNumber)) {
                    $formattedNumber = str_pad((string)$openNumber, 2, '0', STR_PAD_LEFT);
                } else {
                    // 如果是字符串格式的 code（如 "02"），直接使用
                    $formattedNumber = str_pad($openNumber, 2, '0', STR_PAD_LEFT);
                }
                
                // 解析 open_arr
                $openArr = $historyLottery->open_arr ?? [];
                if (empty($openArr) || !is_array($openArr)) {
                    // 如果 open_arr 为空，尝试从开奖号码计算
                    if ($openNumber) {
                        $openArr = \app\common\library\LotteryHelper::calculateOpenArr((int)$openNumber);
                    }
                }
                
                // 提取生肖、颜色、大小、单双
                $zodiac = '';
                $color = '';
                $size = '';
                $evenOdd = '';
                
                // open_arr 可能是两种格式：
                // 1. 对象格式：['zodiac' => '羊', 'color' => '红', ...]
                // 2. 数组格式：[{key: 'zodiac', value: '羊'}, ...]
                if (is_array($openArr)) {
                    // 先检查是否是对象格式（直接有键名）
                    if (isset($openArr['zodiac']) || isset($openArr['color']) || isset($openArr['size']) || isset($openArr['evenOdd'])) {
                        // 对象格式
                        $zodiac = $openArr['zodiac'] ?? '';
                        $color = $openArr['color'] ?? '';
                        $size = $openArr['size'] ?? ($openArr['sized'] ?? '');
                        $evenOdd = $openArr['evenOdd'] ?? ($openArr['odd_even'] ?? '');
                    } else {
                        // 数组格式：[{key: 'zodiac', value: '羊'}, ...]
                        foreach ($openArr as $item) {
                            if (is_array($item)) {
                                $key = $item['key'] ?? '';
                                $value = $item['value'] ?? '';
                                
                                if ($key === 'zodiac') {
                                    $zodiac = $value;
                                } elseif ($key === 'color') {
                                    $color = $value;
                                } elseif ($key === 'size' || $key === 'sized') {
                                    $size = $value;
                                } elseif ($key === 'odd_even' || $key === 'evenOdd') {
                                    $evenOdd = $value;
                                }
                            }
                        }
                    }
                }
                
                // 如果从 open_arr 中获取不到，尝试从计算的结果中获取
                if (empty($zodiac) || empty($color) || empty($size) || empty($evenOdd)) {
                    if ($openNumber) {
                        $calculated = \app\common\library\LotteryHelper::calculateOpenArr((int)$openNumber);
                        $zodiac = $zodiac ?: ($calculated['zodiac'] ?? '');
                        $color = $color ?: ($calculated['color'] ?? '');
                        $size = $size ?: ($calculated['size'] ?? '');
                        $evenOdd = $evenOdd ?: ($calculated['evenOdd'] ?? '');
                    }
                }
                
                // 将英文颜色转换为中文
                if (!empty($color)) {
                    $colorLower = strtolower($color);
                    if ($colorLower === 'red') {
                        $color = '红';
                    } elseif ($colorLower === 'blue') {
                        $color = '蓝';
                    } elseif ($colorLower === 'green') {
                        $color = '绿';
                    }
                    // 如果已经是中文或其他值，保持原样
                }
                
                // 构建单行文本：只显示期号后3位，如：005期，羊，03，红，小，单
                $issueShort = substr($historyLottery->issue, -3); // 只取后3位
                $line = "    {$issueShort}期，{$zodiac}，{$formattedNumber}，{$color}，{$size}，{$evenOdd}";
                $trendLines[] = $line;
            }
            
            // 组合完整消息
            $messageText = "历史走势：\n" . implode("\n", $trendLines);
            
            // 获取群组ID（默认22）
            $groupId = '22';
            if ($lottery->games_id) {
                $game = \app\common\model\Games::find($lottery->games_id);
                if ($game && $game->group_id) {
                    $groupId = (string)$game->group_id;
                }
            }
            
            // 获取系统管理员信息（用于发送广播）
            // 参考 broadcastLotteryResult 方法，使用 AdminHelper 或 Admin 模型
            $userInfo = null;
            try {
                // 方法1：尝试使用 AdminHelper（推荐）
                if (class_exists('\app\common\library\AdminHelper')) {
                    $userInfo = \app\common\library\AdminHelper::getAdminInfo(1, $groupId);
                } else {
                    // 方法2：直接使用 Admin 模型
                    $adminModel = \app\admin\model\Admin::find(1);
                    if ($adminModel) {
                        $adminData = $adminModel->toArray();
                        $avatar = $adminModel->avatar ?? '';
                        // 格式化头像URL
                        if ($avatar && !preg_match('/^https?:\/\//', $avatar)) {
                            if (function_exists('full_url')) {
                                $avatar = full_url($avatar, false);
                            }
                        }
                            $userInfo = [
                            'id' => $adminData['id'] ?? 1,
                            'username' => $adminData['username'] ?? 'admin',
                            'nickname' => $adminData['nickname'] ?? $adminData['username'] ?? '系统管理员',
                            'avatar' => $avatar,
                            'name' => $adminData['nickname'] ?? $adminData['username'] ?? '系统管理员',
                                'type' => 'admin',
                            'member_id' => $adminData['id'] ?? 1,
                            ];
                    }
                }
            } catch (\Exception $e) {
                \think\facade\Log::error('【历史走势】获取系统管理员信息失败：' . $e->getMessage());
            }
            
            // 构建完整的 senderData
            $senderData = $userInfo ?: [
                'name' => '系统管理员',
                'avatar' => '',
                'id' => 0,
                'username' => 'admin',
                'nickname' => '系统管理员',
                'type' => 'admin',
                'member_id' => 0,
                'group_id' => $groupId,
            ];
            
            // 确保 senderData 包含 group_id
            if (!isset($senderData['group_id'])) {
                $senderData['group_id'] = $groupId;
            }
            
            // 生成消息ID（先保存到数据库，再广播）
            $messageId = \app\common\model\ChatMessage::generateMessageId();
            
            // 保存消息到数据库（使用 saveMessage 方法，与其他消息保持一致）
            $savedMessage = null;
            try {
                $dbMessageData = [
                    'message_id' => $messageId,
                    'group_id' => $groupId,
                    'sender_id' => $userInfo ? ('admin_' . $userInfo['id']) : 'admin_0',
                    'sender_type' => 'admin',
                    'type' => 'text',
                    'payload' => [
                        'text' => $messageText
                    ],
                    'sender_data' => $senderData,
                    'lottery_id' => $lottery->id,
                    'games_id' => $lottery->games_id ?? null,
                    'status' => 'success',
                    'recalled' => '0',
                    'is_hide' => '0',
                    'timestamp' => (int)(microtime(true) * 1000),
                    'extra_data' => [
                        'type' => 'history_trend',
                        'issue' => $lottery->issue,
                        'count' => count($trendLines)
                    ]
                ];
                
                $savedMessage = \app\common\model\ChatMessage::saveMessage($dbMessageData);
                if ($savedMessage) {
                    \think\facade\Log::info("【历史走势】消息已保存到数据库，message_id: " . $messageId);
                } else {
                    \think\facade\Log::error("【历史走势】保存消息到数据库失败：saveMessage 返回 false");
                }
            } catch (\Exception $e) {
                \think\facade\Log::error("【历史走势】保存消息到数据库失败：" . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
            }
            
            // 构建广播消息（使用保存到数据库的 message_id）
            $messageData = [
                'type' => 'text',
                'data' => [
                    'messageId' => $messageId,
                    'groupId' => $groupId,
                    'senderId' => $userInfo ? ('admin_' . $userInfo['id']) : 'admin_0',
                    'senderData' => $senderData,
                    'type' => 'text',
                    'payload' => [
                        'text' => $messageText,
                    ],
                    'timestamp' => (int)(microtime(true) * 1000),
                    'recalled' => false,
                    'status' => 'success',
                    'isHide' => 0,
                ],
                'path' => 'admin/Lottery/broadcastHistoryTrend',
                'time' => time(),
            ];
            
            $message = json_encode($messageData, JSON_UNESCAPED_UNICODE);
            
            \think\facade\Log::info("【历史走势】准备广播历史走势消息，包含 " . count($trendLines) . " 期记录，message_id: " . $messageId);
            
            // 广播给所有在线用户
            try {
                Gateway::sendToAll($message);
                \think\facade\Log::info("【历史走势】WebSocket 广播成功");
            } catch (\Exception $e) {
                \think\facade\Log::error("【历史走势】WebSocket 广播失败：" . $e->getMessage());
            }
            
        } catch (\Exception $e) {
            \think\facade\Log::error('【历史走势】广播历史走势失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }

    /**
     * 统计并广播本期投注者数量
     * 
     * @param LotteryModel $lottery 期号对象
     * @return void
     */
    protected function broadcastUserBetCount(LotteryModel $lottery): void
    {
        try {
            \think\facade\Log::info("【统计开始】开始统计本期投注者战绩：期号 {$lottery->issue}，期号ID {$lottery->id}");
            
            // 检查 Gateway 是否可用（在 HTTP 请求中可能不可用）
            if (!class_exists('GatewayWorker\Lib\Gateway')) {
                \think\facade\Log::error('【统计错误】Gateway 类不存在，无法发送 WebSocket 消息');
                return;
            }
            
            \think\facade\Log::info("【统计查询】查询条件：lottery_id={$lottery->id}，查询所有订单并实时计算");
            
            // 查询本期所有订单（不管状态，因为开奖后订单状态可能已改变），然后根据开奖号码实时计算输赢
            $orders = Orders::where('lottery_id', $lottery->id)
                ->with('user')
                ->select();
            
            \think\facade\Log::info("【统计查询】查询到订单数量：" . $orders->count());
            
            if ($orders->isEmpty()) {
                \think\facade\Log::info("【统计结束】本期没有订单，跳过统计");
                return;
            }
            
            // 获取开奖号码和开奖参数
            $openNumber = (int)$lottery->open_number;
            $openArr = $lottery->open_arr ?? [];
            if (empty($openArr) || !is_array($openArr)) {
                $openArr = \app\common\library\LotteryHelper::calculateOpenArr($openNumber);
            }
            
            // 记录前几条订单信息用于调试
            $sampleCount = 0;
            foreach ($orders as $sampleOrder) {
                if ($sampleCount >= 3) break;
                \think\facade\Log::info("【统计样本】订单ID：{$sampleOrder->id}，用户ID：{$sampleOrder->user_id}，result：{$sampleOrder->result}，status：{$sampleOrder->status}，type：{$sampleOrder->type}");
                $sampleCount++;
            }
            
            // 获取配置：战力结算是否带成本
            $settlementWithCost = get_sys_config('Settlement_with_cost');
            $withCost = !empty($settlementWithCost) && ($settlementWithCost == '1' || $settlementWithCost === true || $settlementWithCost === 'true');
            \think\facade\Log::info("【统计配置】Settlement_with_cost 配置值：" . var_export($settlementWithCost, true) . "，是否带成本：" . ($withCost ? '是' : '否'));
            
            // 按用户分组，累加每个用户的输赢金额（实时计算）
            $userResults = [];
            foreach ($orders as $order) {
                $userId = $order->user_id;
                
                // 实时计算订单是否中奖
                $isWin = \app\common\library\LotteryHelper::checkOrderWin($order, $openNumber, $openArr);
                
                // 解析订单内容，获取单个号码的投注金额
                $orderAmount = \app\common\library\LotteryHelper::parseOrderAmount($order->content);
                $singleAmount = $orderAmount['single_amount']; // 单个号码的投注金额
                $totalAmount = $orderAmount['total_amount']; // 总金额
                
                // 如果解析失败，使用 pay 字段作为后备
                if ($singleAmount <= 0) {
                    $pay = (float)($order->pay ?? 0);
                    if ($pay <= 0) {
                        $pay = (float)($order->money ?? 0);
                    }
                    $singleAmount = $pay;
                    $totalAmount = $pay;
                }
                
                $odds = (float)($order->odds ?? 0); // 赔率
                
                // 计算输赢金额
                if ($isWin) {
                    // 中奖：单个号码投注金额 * 赔率 - 单个号码投注金额
                    // 例如：1-2-3-4-5各20，中奖号码1，赔率21.0
                    // 输赢金额 = 20 * 21.0 - 20 = 420 - 20 = 400
                    $result = bcsub(bcmul($singleAmount, $odds, 2), $singleAmount, 2);
                } else {
                    // 未中奖：总金额的负数
                    // 例如：1-2-3-4-5各20，总金额100，输 = -100
                    $result = bcmul($totalAmount, -1, 2);
                }
                
                // 如果配置为带成本，需要加上成本
                if ($withCost) {
                    // 如果中奖（result > 0），加上成本后显示总收益
                    if (bccomp($result, 0, 2) > 0) {
                        // 中奖：result = singleAmount * odds - singleAmount，加上成本后 = singleAmount * odds
                        $result = bcadd($result, $singleAmount, 2);
                    }
                    // 未中奖：result = -totalAmount，已经是负数，不需要再加成本
                }
                
                \think\facade\Log::info("【统计处理】处理订单：订单ID={$order->id}，用户ID={$userId}，是否中奖={$isWin}，计算result={$result}，是否带成本：" . ($withCost ? '是' : '否'));
                
                if (!isset($userResults[$userId])) {
                    $userResults[$userId] = [
                        'user_id' => $userId,
                        'username' => $order->user->username ?? '未知用户',
                        'nickname' => $order->user->nickname ?? '',
                        'total_result' => 0,
                    ];
                    \think\facade\Log::info("【统计处理】新增用户：用户ID={$userId}，用户名={$userResults[$userId]['username']}，昵称={$userResults[$userId]['nickname']}");
                }
                
                $userResults[$userId]['total_result'] = bcadd($userResults[$userId]['total_result'], (string)$result, 2);
                \think\facade\Log::info("【统计处理】用户ID={$userId}，累计结果={$userResults[$userId]['total_result']}");
            }
            
            \think\facade\Log::info("【统计处理】共处理 " . count($userResults) . " 位用户");
            
            // 按总输赢金额排序（从高到低）
            uasort($userResults, function($a, $b) {
                return bccomp($b['total_result'], $a['total_result'], 2);
            });
            
            // 构建消息文本
            $messageText = "{$lottery->issue}战绩：\n";
            foreach ($userResults as $userResult) {
                $displayName = !empty($userResult['nickname']) ? $userResult['nickname'] : $userResult['username'];
                $totalResult = $userResult['total_result'];
                
                if (bccomp($totalResult, 0, 2) > 0) {
                    // 赢 -> 盈
                    $messageText .= "    {$displayName} 盈" . number_format($totalResult, 2, '.', '') . "\n";
                } elseif (bccomp($totalResult, 0, 2) < 0) {
                    // 输 -> 亏
                    $messageText .= "    {$displayName} 亏" . number_format(abs($totalResult), 2, '.', '') . "\n";
                } else {
                    // 不输不赢（理论上不应该出现，但保留处理）
                    $messageText .= "    {$displayName} 不输不赢\n";
                }
            }
            
            // 去除最后的换行符
            $messageText = rtrim($messageText, "\n");
            
            \think\facade\Log::info("【统计消息】统计结果消息：" . $messageText);
            
            if (empty($messageText) || $messageText === "{$lottery->issue}战绩：") {
                \think\facade\Log::warning("【统计警告】消息内容为空，跳过广播");
                return;
            }
            
            // 获取管理员信息（用于发送消息）
            $userInfo = null;
            try {
                // 优先从当前认证的管理员获取
                if (isset($this->auth) && $this->auth) {
                    $adminData = $this->auth->getInfo();
                    if ($adminData) {
                        // 构建完整的发送者信息，包含所有必需字段
                        $userInfo = [
                            'name' => $adminData['nickname'] ?? $adminData['username'] ?? '管理员',
                            'avatar' => $adminData['avatar'] ?? '',
                            'id' => $adminData['id'] ?? 0,
                            'username' => $adminData['username'] ?? '',
                            'nickname' => $adminData['nickname'] ?? '',
                            'type' => 'admin',
                            'member_id' => $adminData['id'] ?? 0,
                            'group_id' => '22',
                        ];
                    }
                }
                
                // 如果获取失败，使用 AdminHelper 获取系统管理员（ID=1）
                if (!$userInfo) {
                    $userInfo = \app\common\library\AdminHelper::getAdminInfo(1, '22');
                }
            } catch (\Exception $e) {
                \think\facade\Log::error('获取管理员信息失败：' . $e->getMessage());
                // 如果都失败了，使用 AdminHelper 获取系统管理员（ID=1）
                try {
                    $userInfo = \app\common\library\AdminHelper::getAdminInfo(1, '22');
                } catch (\Exception $e2) {
                    \think\facade\Log::error('使用 AdminHelper 获取管理员信息也失败：' . $e2->getMessage());
                }
            }
            
            // 获取群组ID（使用与其他消息一致的群组ID）
            $groupId = '22'; // 默认群组ID，与其他消息保持一致
            
            // 构建完整的 senderData（确保包含所有必需字段）
            $senderData = $userInfo ?: [
                'name' => '系统',
                'avatar' => '',
                'id' => 0,
                'username' => '系统',
                'nickname' => '系统',
                'type' => 'admin',
                'member_id' => 0,
                'group_id' => '22',
            ];
            
            // 构建广播消息（格式与其他聊天消息保持一致）
            $messageData = [
                'type' => 'text',
                'data' => [
                    'messageId' => 'bet_count_' . $lottery->id . '_' . time(),
                    'groupId' => (string)$groupId,
                    'senderId' => $userInfo ? 'admin_' . $userInfo['id'] : 'admin_0',
                    'senderData' => $senderData,
                    'type' => 'text', // 消息类型
                    'payload' => [
                        'text' => $messageText,
                    ],
                    'timestamp' => (int)(microtime(true) * 1000),
                    'recalled' => false,
                    'status' => 'success',
                    'isHide' => 0,
                ],
                'path' => 'admin/Lottery/broadcastUserBetCount',
                'time' => time(),
            ];
            
            $message = json_encode($messageData, JSON_UNESCAPED_UNICODE);
            
            \think\facade\Log::info("【统计广播】准备广播投注者统计消息，消息长度：" . strlen($message));
            
            // 广播给所有在线用户
            try {
                Gateway::sendToAll($message);
                \think\facade\Log::info("【统计广播】WebSocket 广播成功");
            } catch (\Exception $e) {
                \think\facade\Log::error("【统计广播】WebSocket 广播失败：" . $e->getMessage());
            }
            
            // 保存消息到数据库
            $chatMessageData = [
                'message_id' => $messageData['data']['messageId'],
                'group_id' => $groupId,
                'sender_id' => $userInfo ? 'admin_' . $userInfo['id'] : 'admin_0',
                'sender_type' => 'admin',
                'sender_data' => $senderData,
                'type' => 'text',
                'payload' => [
                    'text' => $messageText,
                ],
                'timestamp' => $messageData['data']['timestamp'],
                'is_hide' => '0',
            ];
            
            try {
                $savedMessage = ChatMessage::saveMessage($chatMessageData);
                if ($savedMessage) {
                    \think\facade\Log::info("【统计保存】消息已保存到数据库，消息ID：{$savedMessage->id}");
                } else {
                    \think\facade\Log::error("【统计保存】消息保存失败");
                }
            } catch (\Exception $e) {
                \think\facade\Log::error("【统计保存】保存消息异常：" . $e->getMessage());
            }
            
            \think\facade\Log::info("【统计完成】本期投注者统计完成：期号 {$lottery->issue}，共 " . count($userResults) . " 位用户");
            
            // 检查是否需要发送在线名单广播
            try {
                $balanceListConfig = get_sys_config('balance_list');
                if ($balanceListConfig !== null && ($balanceListConfig == '1' || $balanceListConfig === true || $balanceListConfig === 'true')) {
                    \think\facade\Log::info("【在线名单】balance_list 配置为真，开始发送在线名单广播");
                    $this->broadcastOnlineList($lottery, $userResults);
                } else {
                    \think\facade\Log::info("【在线名单】balance_list 配置为假或不存在，跳过在线名单广播");
                }
            } catch (\Exception $e) {
                // 在线名单广播失败不影响主流程
                \think\facade\Log::error('【在线名单】发送在线名单广播失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
            }
        } catch (\Exception $e) {
            // 记录错误但不影响主流程
            \think\facade\Log::error('广播投注者统计失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }
    
    /**
     * 广播在线名单
     * 
     * @param LotteryModel $lottery 期号对象
     * @param array $userResults 用户盈亏结果数组
     * @return void
     */
    protected function broadcastOnlineList(LotteryModel $lottery, array $userResults): void
    {
        try {
            \think\facade\Log::info("【在线名单】开始执行，期号：{$lottery->issue}");
            
            // 检查 Gateway 是否可用
            if (!class_exists('GatewayWorker\Lib\Gateway')) {
                \think\facade\Log::error('【在线名单】Gateway 类不存在，无法发送 WebSocket 消息');
                return;
            }
            
            // 1. 获取 workerman 在线人数
            $onlineClientCount = 0;
            try {
                $clientList = Gateway::getAllClientIdList();
                $onlineClientCount = count($clientList);
                \think\facade\Log::info("【在线名单】workerman 在线客户端数：{$onlineClientCount}");
            } catch (\Exception $e) {
                \think\facade\Log::error("【在线名单】获取在线客户端数失败：" . $e->getMessage());
            }
            
            // 2. 查询本期下过注的机器人用户ID列表（查询所有订单，不管状态）
            $robotUserIds = [];
            $robotBetCount = 0;
            try {
                // 使用 distinct 查询去重的用户ID
                $robotUserIds = Orders::where('lottery_id', $lottery->id)
                    ->join('user u', 'orders.user_id = u.id')
                    ->where('u.robot', '1')
                    ->distinct(true)
                    ->column('u.id');
                
                // 转换为整数数组
                $robotUserIds = array_map('intval', $robotUserIds);
                // 去重
                $robotUserIds = array_unique($robotUserIds);
                $robotBetCount = count($robotUserIds);
                \think\facade\Log::info("【在线名单】下过注的机器人用户ID列表：" . implode(',', $robotUserIds) . "，总数：{$robotBetCount}");
            } catch (\Exception $e) {
                \think\facade\Log::error("【在线名单】查询机器人用户ID失败：" . $e->getMessage());
            }
            
            // 在线总人数 = workerman在线人数 + 下过注的机器人总数
            $totalOnlineCount = $onlineClientCount + $robotBetCount;
            
            // 3. 获取所有在线用户的UID列表
            $onlineUserIds = [];
            try {
                $clientList = Gateway::getAllClientIdList();
                foreach ($clientList as $clientId) {
                    try {
                        $uid = Gateway::getUidByClientId($clientId);
                        if ($uid) {
                            // UID格式可能是 "userId|game"，需要提取userId
                            $uidParts = explode('|', $uid);
                            $userId = $uidParts[0] ?? null;
                            if ($userId && is_numeric($userId)) {
                                $onlineUserIds[] = (int)$userId;
                            }
                        }
                    } catch (\Exception $e) {
                        // 忽略单个客户端获取失败的情况
                    }
                }
                // 去重
                $onlineUserIds = array_unique($onlineUserIds);
                \think\facade\Log::info("【在线名单】在线用户ID列表：" . implode(',', $onlineUserIds));
            } catch (\Exception $e) {
                \think\facade\Log::error("【在线名单】获取在线用户ID列表失败：" . $e->getMessage());
            }
            
            // 5. 从 $userResults 中获取所有下过注的用户ID（包括机器人和普通用户）
            $betUserIds = array_keys($userResults);
            \think\facade\Log::info("【在线名单】下过注的用户ID列表（从userResults）：" . implode(',', $betUserIds) . "，总数：" . count($betUserIds));
            
            // 6. 合并在线用户ID、机器人用户ID和下过注的用户ID
            $allUserIds = array_unique(array_merge($onlineUserIds, $robotUserIds, $betUserIds));
            \think\facade\Log::info("【在线名单】合并后的所有用户ID列表：" . implode(',', $allUserIds) . "，总数：" . count($allUserIds));
            
            // 7. 查询所有用户的用户名和昵称（包括在线用户和机器人）
            $onlineUsers = [];
            if (!empty($allUserIds)) {
                try {
                    $users = \app\common\model\User::whereIn('id', $allUserIds)
                        ->field('id, username, nickname')
                        ->select();
                    foreach ($users as $user) {
                        $onlineUsers[$user->id] = [
                            'id' => $user->id,
                            'username' => $user->username,
                            'nickname' => $user->nickname ?: $user->username,
                        ];
                    }
                    \think\facade\Log::info("【在线名单】查询到的用户数量：" . count($onlineUsers));
                } catch (\Exception $e) {
                    \think\facade\Log::error("【在线名单】查询用户信息失败：" . $e->getMessage());
                }
            }
            
            // 7. 构建消息文本
            $messageText = "==在线名单==\n";
            $messageText .= "    在线人数：{$totalOnlineCount}。\n";
            
            // 按用户ID排序，确保顺序一致
            ksort($onlineUsers);
            
            foreach ($onlineUsers as $userId => $userInfo) {
                $displayName = !empty($userInfo['nickname']) ? $userInfo['nickname'] : $userInfo['username'];
                
                // 获取本局盈亏（从 $userResults 中获取，如果没有下注就是0）
                $profit = '0';
                if (isset($userResults[$userId])) {
                    $profit = $userResults[$userId]['total_result'];
                }
                
                // 格式化盈亏金额（保留2位小数）
                $profitStr = number_format((float)$profit, 2, '.', '');
                
                $messageText .= "    {$displayName}：[{$profitStr}]\n";
            }
            
            // 去除最后的换行符
            $messageText = rtrim($messageText, "\n");
            
            \think\facade\Log::info("【在线名单】消息内容：" . $messageText);
            
            // 6. 获取管理员信息（用于发送消息）
            $userInfo = null;
            try {
                // 优先从当前认证的管理员获取
                if (isset($this->auth) && $this->auth) {
                    $adminData = $this->auth->getInfo();
                    if ($adminData) {
                        $userInfo = [
                            'name' => $adminData['nickname'] ?? $adminData['username'] ?? '管理员',
                            'avatar' => $adminData['avatar'] ?? '',
                            'id' => $adminData['id'] ?? 0,
                            'username' => $adminData['username'] ?? '',
                            'nickname' => $adminData['nickname'] ?? '',
                            'type' => 'admin',
                            'member_id' => $adminData['id'] ?? 0,
                            'group_id' => '22',
                        ];
                    }
                }
                
                // 如果获取失败，使用 AdminHelper 获取系统管理员（ID=1）
                if (!$userInfo) {
                    $userInfo = \app\common\library\AdminHelper::getAdminInfo(1, '22');
                }
            } catch (\Exception $e) {
                \think\facade\Log::error('【在线名单】获取管理员信息失败：' . $e->getMessage());
                try {
                    $userInfo = \app\common\library\AdminHelper::getAdminInfo(1, '22');
                } catch (\Exception $e2) {
                    \think\facade\Log::error('【在线名单】使用 AdminHelper 获取管理员信息也失败：' . $e2->getMessage());
                }
            }
            
            // 获取群组ID
            $groupId = '22';
            if ($lottery->games_id) {
                $game = \app\common\model\Games::find($lottery->games_id);
                if ($game && $game->group_id) {
                    $groupId = (string)$game->group_id;
                }
            }
            
            // 构建完整的 senderData
            $senderData = $userInfo ?: [
                'name' => '系统',
                'avatar' => '',
                'id' => 0,
                'username' => '系统',
                'nickname' => '系统',
                'type' => 'admin',
                'member_id' => 0,
                'group_id' => '22',
            ];
            
            // 构建广播消息
            $messageData = [
                'type' => 'text',
                'data' => [
                    'messageId' => 'online_list_' . $lottery->id . '_' . time(),
                    'groupId' => (string)$groupId,
                    'senderId' => $userInfo ? 'admin_' . $userInfo['id'] : 'admin_0',
                    'senderData' => $senderData,
                    'type' => 'text',
                    'payload' => [
                        'text' => $messageText,
                    ],
                    'timestamp' => (int)(microtime(true) * 1000),
                    'recalled' => false,
                    'status' => 'success',
                    'isHide' => 0,
                ],
                'path' => 'admin/Lottery/broadcastOnlineList',
                'time' => time(),
            ];
            
            $message = json_encode($messageData, JSON_UNESCAPED_UNICODE);
            
            \think\facade\Log::info("【在线名单】准备广播在线名单消息，消息长度：" . strlen($message));
            
            // 广播给所有在线用户
            try {
                Gateway::sendToAll($message);
                \think\facade\Log::info("【在线名单】WebSocket 广播成功");
            } catch (\Exception $e) {
                \think\facade\Log::error("【在线名单】WebSocket 广播失败：" . $e->getMessage());
            }
            
            // 保存消息到数据库
            $chatMessageData = [
                'message_id' => $messageData['data']['messageId'],
                'group_id' => $groupId,
                'sender_id' => $userInfo ? 'admin_' . $userInfo['id'] : 'admin_0',
                'sender_type' => 'admin',
                'sender_data' => $senderData,
                'type' => 'text',
                'payload' => [
                    'text' => $messageText,
                ],
                'timestamp' => $messageData['data']['timestamp'],
                'is_hide' => '0',
            ];
            
            try {
                $savedMessage = ChatMessage::saveMessage($chatMessageData);
                if ($savedMessage) {
                    \think\facade\Log::info("【在线名单】消息已保存到数据库，消息ID：{$savedMessage->id}");
                } else {
                    \think\facade\Log::error("【在线名单】消息保存失败");
                }
            } catch (\Exception $e) {
                \think\facade\Log::error("【在线名单】保存消息异常：" . $e->getMessage());
            }
            
            \think\facade\Log::info("【在线名单】在线名单广播完成");
        } catch (\Exception $e) {
            \think\facade\Log::error('【在线名单】广播在线名单失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }
    
    /**
     * 广播本期投注数据
     * 
     * @param int $lotteryId 期号ID
     */
    protected function broadcastLotteryBettingData(int $lotteryId): void
    {
        try {
            // 查询期号信息
            $lottery = LotteryModel::find($lotteryId);
            if (!$lottery) {
                \think\facade\Log::error('广播本期投注数据失败：期号ID ' . $lotteryId . ' 不存在');
                return;
            }
            
            // 连表查询本期投注数据（orders 和 user 表）
            $orders = Orders::alias('o')
                ->join('user u', 'o.user_id = u.id')
                ->where('o.lottery_id', $lotteryId)
                ->field('u.username, u.nickname, o.content')
                ->select();
            
            if (empty($orders)) {
                \think\facade\Log::info('本期投注数据为空，期号：' . $lottery->issue);
                return;
            }
            
            // 格式化消息文本：每个投注项一行
            $messageText = "本局数据：\n";
            foreach ($orders as $order) {
                $username = $order->nickname ?: $order->username;
                $content = $order->content ?: '';
                
                // 如果 content 为空，跳过
                if (!empty($content)) {
                    $messageText .= "     {$username}  {$content}\n";
                }
            }
            
            // 获取管理员信息
            $userInfo = null;
            try {
                if (isset($this->auth) && $this->auth) {
                    $adminData = $this->auth->getInfo();
                    if ($adminData) {
                        $userInfo = [
                            'name' => $adminData['nickname'] ?? $adminData['username'] ?? '管理员',
                            'avatar' => $adminData['avatar'] ?? '',
                            'id' => $adminData['id'] ?? 0,
                            'username' => $adminData['username'] ?? '',
                            'nickname' => $adminData['nickname'] ?? '',
                            'type' => 'admin',
                            'member_id' => $adminData['id'] ?? 0,
                            'group_id' => '22',
                        ];
                    }
                }
            } catch (\Exception $e) {
                \think\facade\Log::error('获取管理员信息失败：' . $e->getMessage());
            }
            
            // 如果获取失败，使用 AdminHelper 获取系统管理员（ID=1）
            if (!$userInfo) {
                $userInfo = \app\common\library\AdminHelper::getAdminInfo(1, '22');
            }
            
            // 构建发送者信息
            $senderData = $userInfo ?: [
                'name' => '系统',
                'avatar' => '',
                'id' => 0,
                'username' => '系统',
                'nickname' => '系统',
                'type' => 'admin',
                'member_id' => 0,
                'group_id' => '22',
            ];
            
            // 构建消息数据
            $groupId = '22';
            $messageId = ChatMessage::generateMessageId();
            $timestamp = (int)(microtime(true) * 1000);
            
            $messageData = [
                'message_id' => $messageId,
                'group_id' => $groupId,
                'sender_id' => $userInfo ? 'admin_' . $userInfo['id'] : 'admin_0',
                'sender_type' => 'admin',
                'sender_data' => $senderData,
                'type' => 'text',
                'payload' => [
                    'text' => $messageText,
                ],
                'lottery_id' => $lotteryId,
                'games_id' => $lottery->games_id ?? null,
                'status' => 'success',
                'recalled' => '0',
                'is_hide' => '0',
                'timestamp' => $timestamp,
            ];
            
            // 保存消息到数据库
            $savedMessage = ChatMessage::saveMessage($messageData);
            if ($savedMessage) {
                \think\facade\Log::info('本期投注数据消息已保存到数据库：期号 ' . $lottery->issue);
            }
            
            // 通过WebSocket广播消息
            if (class_exists('GatewayWorker\Lib\Gateway')) {
                try {
                    $broadcastData = [
                        'type' => 'text',
                        'data' => [
                            'messageId' => $messageId,
                            'groupId' => $groupId,
                            'senderId' => $messageData['sender_id'],
                            'senderData' => $senderData,
                            'type' => 'text',
                            'payload' => [
                                'text' => $messageText,
                            ],
                            'timestamp' => $timestamp,
                            'recalled' => false,
                            'status' => 'success',
                            'isHide' => 0,
                        ],
                        'path' => 'admin/Lottery/bettingData',
                        'time' => time(),
                    ];
                    Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                    \think\facade\Log::info('本期投注数据已通过WebSocket广播：期号 ' . $lottery->issue);
                } catch (\Exception $e) {
                    \think\facade\Log::error('推送本期投注数据失败：' . $e->getMessage());
                }
            }
        } catch (\Exception $e) {
            \think\facade\Log::error('广播本期投注数据失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }
    
    /**
     * 广播中奖名单
     * 
     * @param LotteryModel $lottery 期号对象
     * @param array|null $userInfo 管理员信息
     * @param array $openArr 开奖数组
     */
    protected function broadcastWinningList(LotteryModel $lottery, ?array $userInfo, array $openArr = []): void
    {
        try {
            // 构建开奖结果文本
            $color = '';
            $zodiac = '';
            $oddEven = '';
            $size = '';
            
            if (is_array($openArr)) {
                foreach ($openArr as $item) {
                    if (isset($item['key']) && isset($item['value'])) {
                        if ($item['key'] === 'color') {
                            // 颜色转换：red→红，blue→蓝，green→绿
                            $colorValue = $item['value'];
                            if ($colorValue === 'red') {
                                $color = '红';
                            } elseif ($colorValue === 'blue') {
                                $color = '蓝';
                            } elseif ($colorValue === 'green') {
                                $color = '绿';
                            } else {
                                $color = $colorValue; // 如果已经是中文，直接使用
                            }
                        } else if ($item['key'] === 'zodiac') $zodiac = $item['value'];
                        else if ($item['key'] === 'odd_even') $oddEven = $item['value'];
                        else if ($item['key'] === 'sized') $size = $item['value'];
                    }
                }
            }
            
            // 获取开奖号码和开奖参数
            $openNumber = (int)$lottery->open_number;
            if (empty($openArr) || !is_array($openArr)) {
                $openArr = \app\common\library\LotteryHelper::calculateOpenArr($openNumber);
                // 重新解析颜色（因为 calculateOpenArr 可能返回英文）
                foreach ($openArr as $item) {
                    if (isset($item['key']) && $item['key'] === 'color') {
                        $colorValue = $item['value'];
                        if ($colorValue === 'red') {
                            $color = '红';
                        } elseif ($colorValue === 'blue') {
                            $color = '蓝';
                        } elseif ($colorValue === 'green') {
                            $color = '绿';
                        } else {
                            $color = $colorValue;
                        }
                    }
                }
            }
            
            // 查询本期所有订单（包括未结算的），然后实时计算中奖情况
            $orders = Orders::alias('o')
                ->join('user u', 'o.user_id = u.id')
                ->where('o.lottery_id', $lottery->id)
                ->where('o.status', '1') // 等待开奖
                ->field('u.username, u.nickname, o.content, o.odds, o.id, o.user_id, o.pay, o.money')
                ->select();
            
            if (empty($orders)) {
                \think\facade\Log::info('本期没有订单，期号：' . $lottery->issue);
                return;
            }
            
            // 实时计算中奖订单和盈利金额，同时收集失败订单
            $winningOrders = [];
            $losingOrders = [];
            $userBalances = []; // 缓存用户余额，避免重复查询
            
            foreach ($orders as $order) {
                $userId = $order->user_id;
                $username = $order->nickname ?: $order->username;
                
                // 查询用户余额（如果还没查询过）
                if (!isset($userBalances[$userId])) {
                    try {
                        $userModel = new \app\common\model\User();
                        $user = $userModel->find($userId);
                        if ($user) {
                            // User 模型的 getMoneyAttr 会自动将分转换为元
                            $userBalances[$userId] = number_format((float)$user->money, 2, '.', '');
                        } else {
                            $userBalances[$userId] = '0.00';
                        }
                    } catch (\Exception $e) {
                        $userBalances[$userId] = '0.00';
                    }
                }
                
                // 实时计算订单是否中奖
                $isWin = \app\common\library\LotteryHelper::checkOrderWin($order, $openNumber, $openArr);
                
                // 解析订单内容，获取单个号码的投注金额
                $orderAmount = \app\common\library\LotteryHelper::parseOrderAmount($order->content);
                $singleAmount = $orderAmount['single_amount']; // 单个号码的投注金额
                
                // 如果解析失败，使用 pay 字段作为后备
                if ($singleAmount <= 0) {
                    $pay = (float)($order->pay ?? 0);
                    if ($pay <= 0) {
                        $pay = (float)($order->money ?? 0);
                    }
                    $singleAmount = $pay;
                }
                
                if ($isWin) {
                    $odds = (float)($order->odds ?? 0); // 赔率
                    
                    // 计算中奖总金额：单个号码投注金额 * 赔率（包含本金）
                    $winAmount = bcmul($singleAmount, $odds, 2);
                    
                    // 添加到中奖列表
                    $winningOrders[] = [
                        'username' => $username,
                        'content' => $order->content ?: '',
                        'profit' => $winAmount, // 总中奖金额（包含本金）
                        'user_id' => $userId,
                    ];
                } else {
                    // 添加到失败列表（亏损金额就是投注金额）
                    $losingOrders[] = [
                        'username' => $username,
                        'content' => $order->content ?: '',
                        'loss' => $singleAmount, // 亏损金额（投注金额）
                        'user_id' => $userId,
                    ];
                }
            }
            
            // 如果没有订单，直接返回
            if (empty($winningOrders) && empty($losingOrders)) {
                \think\facade\Log::info('本期没有订单，期号：' . $lottery->issue);
                return;
            }
            
            // 按盈利金额降序排列（中奖订单）
            usort($winningOrders, function($a, $b) {
                return bccomp($b['profit'], $a['profit'], 2);
            });
            
            // 按亏损金额降序排列（失败订单）
            usort($losingOrders, function($a, $b) {
                return bccomp($b['loss'], $a['loss'], 2);
            });
            
            // 格式化消息文本
            $messageText = "--------------------\n";
            $messageText .= "{$lottery->issue}期开奖结果：{$lottery->open_number}，{$zodiac}，{$color}，{$size}，{$oddEven}\n";
            $messageText .= "--------------------\n";
            $messageText .= "获胜名单：\n";
            
            foreach ($winningOrders as $winningOrder) {
                $username = $winningOrder['username'];
                $content = $winningOrder['content'];
                $profit = $winningOrder['profit'];
                $userId = $winningOrder['user_id'];
                $balance = $userBalances[$userId] ?? '0.00';
                
                // 格式化中奖金额（保留2位小数）
                $profitStr = number_format((float)$profit, 2, '.', '');
                
                $messageText .= "  （{$username}） {$content} 盈 {$profitStr}，剩余：{$balance}\n";
            }
            
            // 添加失败名单
            if (!empty($losingOrders)) {
                $messageText .= "--------------------\n";
                $messageText .= "失败名单：\n";
                
                foreach ($losingOrders as $losingOrder) {
                    $username = $losingOrder['username'];
                    $content = $losingOrder['content'];
                    $loss = $losingOrder['loss'];
                    $userId = $losingOrder['user_id'];
                    $balance = $userBalances[$userId] ?? '0.00';
                    
                    // 格式化亏损金额（保留2位小数）
                    $lossStr = number_format((float)$loss, 2, '.', '');
                    
                    $messageText .= "   ({$username}) {$content} 亏 {$lossStr}，剩余：{$balance}\n";
                }
            }
            
            // 如果没有管理员信息，使用默认管理员信息（id为1）
            if (!$userInfo) {
                $userInfo = \app\common\library\AdminHelper::getAdminInfo(1, '22');
            }
            
            // 构建发送者信息
            $senderData = $userInfo ?: [
                'name' => '系统',
                'avatar' => '',
                'id' => 0,
                'username' => '系统',
                'nickname' => '系统',
                'type' => 'admin',
                'member_id' => 0,
                'group_id' => '22',
            ];
            
            // 构建消息数据
            $groupId = '22';
            $messageId = ChatMessage::generateMessageId();
            $timestamp = (int)(microtime(true) * 1000);
            
            $messageData = [
                'message_id' => $messageId,
                'group_id' => $groupId,
                'sender_id' => $userInfo ? 'admin_' . $userInfo['id'] : 'admin_0',
                'sender_type' => 'admin',
                'sender_data' => $senderData,
                'type' => 'text',
                'payload' => [
                    'text' => $messageText,
                ],
                'lottery_id' => $lottery->id,
                'games_id' => $lottery->games_id ?? null,
                'status' => 'success',
                'recalled' => '0',
                'is_hide' => '0',
                'timestamp' => $timestamp,
            ];
            
            // 保存消息到数据库
            $savedMessage = ChatMessage::saveMessage($messageData);
            if ($savedMessage) {
                \think\facade\Log::info('中奖名单消息已保存到数据库：期号 ' . $lottery->issue);
            }
            
            // 通过WebSocket广播消息
            if (class_exists('GatewayWorker\Lib\Gateway')) {
                try {
                    $broadcastData = [
                        'type' => 'text',
                        'data' => [
                            'messageId' => $messageId,
                            'groupId' => $groupId,
                            'senderId' => $messageData['sender_id'],
                            'senderData' => $senderData,
                            'type' => 'text',
                            'payload' => [
                                'text' => $messageText,
                            ],
                            'timestamp' => $timestamp,
                            'recalled' => false,
                            'status' => 'success',
                            'isHide' => 0,
                        ],
                        'path' => 'admin/Lottery/winningList',
                        'time' => time(),
                    ];
                    Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                    \think\facade\Log::info('中奖名单已通过WebSocket广播：期号 ' . $lottery->issue);
                } catch (\Exception $e) {
                    \think\facade\Log::error('推送中奖名单失败：' . $e->getMessage());
                }
            }
        } catch (\Exception $e) {
            \think\facade\Log::error('广播中奖名单失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }
}