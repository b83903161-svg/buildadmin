<?php

namespace app\worker\controller;

use Throwable;
use think\App;
use GatewayWorker\Lib\Gateway;
use app\common\library\Auth as UserAuth;
use app\common\model\Games;
use app\common\model\Lottery;
use app\common\model\Orders;
use app\common\model\Plays;
use app\common\model\ChatMessage;
use app\common\model\UserMoneyLog;
use app\common\model\Upperlower;
use app\common\library\BetParser;
use app\common\library\LotteryHelper;
use app\worker\library\WorkerWsApp;
use think\facade\Cache;
use think\facade\Log;

/**
 * 游戏 WebSocket 服务控制器
 * 用于处理 H5 前端的游戏相关 WebSocket 消息
 * 前端访问示例：websocket.send('{"pathInfo":"worker/Game/index"}')
 */
class Game
{
    /**
     * 构造方法
     * @param WorkerWsApp $app 应用对象
     * @throws Throwable
     */
    public function __construct(protected App $app)
    {
    }

    /**
     * 默认入口
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/index"}')
     */
    public function index(): void
    {
        $this->app->send('game-index', [
            'message' => '游戏 WebSocket 服务已连接',
            'clientId' => $this->app->clientId,
            'time' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * 用户认证并绑定 UID
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/auth","token":"用户token"}')
     * 
     * @throws Throwable
     */
    public function auth(): void
    {
        // 从消息中获取 token，或从连接参数中获取
        $token = $this->app->message['token'] ?? $this->app->request->get('ba_user_token', '');
        
        if (empty($token)) {
            $this->app->send('auth-error', [
                'message' => 'Token 不能为空',
                'code' => 401,
            ]);
            return;
        }

        // 初始化用户认证
        $userAuth = UserAuth::instance();
        $userAuth->init($token);

        if (!$userAuth->isLogin()) {
            $this->app->send('auth-error', [
                'message' => 'Token 无效或已过期',
                'code' => 401,
            ]);
            return;
        }

        // 绑定 UID（建议加上自定义后缀）
        $userId = $userAuth->id . '|game';
        Gateway::bindUid($this->app->clientId, $userId);

        $this->app->send('auth-success', [
            'message' => '认证成功',
            'userId' => $userAuth->id,
            'clientId' => $this->app->clientId,
            'code' => 200,
        ], $userId);
    }

    /**
     * 获取游戏列表
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/getGames"}')
     */
    public function getGames(): void
    {
        try {
            $games = Games::where('status', 'enable')
                ->order('weigh', 'desc')
                ->order('id', 'desc')
                ->select()
                ->toArray();

            $this->app->send('games-list', [
                'games' => $games,
                'count' => count($games),
            ]);
        } catch (Throwable $e) {
            $this->app->send('error', [
                'message' => '获取游戏列表失败：' . $e->getMessage(),
                'code' => 500,
            ]);
        }
    }

    /**
     * 初始化数据（连接成功后调用）
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/init","groupId":"22","gamesId":1}')
     * 返回：当前开奖信息、当前期号、历史聊天记录
     */
    public function init(): void
    {
        try {
            $groupId = $this->app->message['groupId'] ?? '22';
            $gamesId = $this->app->message['gamesId'] ?? 1;
            $limit = $this->app->message['limit'] ?? 50; // 默认返回50条历史消息
            
            // 1. 获取当前期号（状态为1=等待开奖、2=封盘中、3=开奖中的期号）
            $currentLottery = Lottery::where('games_id', $gamesId)
                ->whereIn('status', ['1', '2', '3'])
                ->order('id', 'desc')
                ->find();
            
            // 2. 获取最新已开奖的期号（用于显示开奖信息）
            $latestLottery = Lottery::where('games_id', $gamesId)
                ->where('status', '4') // 已开奖
                ->order('id', 'desc')
                ->find();
            
            // 3. 获取上一期开奖信息（如果有）
            $previousLottery = null;
            if ($latestLottery) {
                $previousLottery = $latestLottery;
            } else {
                // 如果没有已开奖的期号，尝试获取今日的上一期
                $previousLottery = LotteryHelper::getTodayPreviousIssue($gamesId);
                if ($previousLottery === false) {
                    $previousLottery = null;
                }
            }
            
            // 4. 获取历史聊天记录
            // 获取当前用户ID（从绑定的UID中提取，或从token中获取）
            $currentUserId = null;
            try {
                // 尝试从绑定的UID中获取用户ID
                $uid = Gateway::getUidByClientId($this->app->clientId);
                if ($uid) {
                    // UID格式可能是 "userId|game"，需要提取userId
                    $uidParts = explode('|', $uid);
                    $currentUserId = $uidParts[0] ?? null;
                }
            } catch (\Exception $e) {
                // 如果获取失败，尝试从token中获取
            }
            
            // 如果还是没有获取到，尝试从消息中获取token并解析
            if (!$currentUserId) {
                try {
                    $token = $this->app->message['token'] ?? $this->app->request->get('ba_user_token', '');
                    if ($token) {
                        $userAuth = UserAuth::instance();
                        $userAuth->init($token);
                        if ($userAuth->isLogin()) {
                            $currentUserId = $userAuth->id;
                        }
                    }
                } catch (\Exception $e) {
                    // 获取失败，继续使用null
                }
            }
            
            // 查询聊天记录
            // 根据用户需求：sender_id默认值是0，查询条件为0和自身id
            // 但是，聊天室应该是公开的，所有人都能看到所有消息
            // 所以这里查询所有消息，不限制sender_id
            $chatMessages = ChatMessage::where('group_id', $groupId)
                ->where('is_hide', '0')
                ->where('receive',0)
                ->whereOr('receive',$currentUserId)
                ->order('timestamp', 'desc')
                ->limit($limit)
                ->select();
            
            // 处理聊天消息数据
            $messages = [];
            foreach ($chatMessages as $msg) {
                // 安全地解析 JSON 字段，处理 null 值
                $senderData = !empty($msg->sender_data) ? json_decode($msg->sender_data, true) : [];
                if (!is_array($senderData)) {
                    $senderData = [];
                }
                
                $payload = !empty($msg->payload) ? json_decode($msg->payload, true) : [];
                if (!is_array($payload)) {
                    $payload = [];
                }
                
                $extraData = !empty($msg->extra_data) ? json_decode($msg->extra_data, true) : [];
                if (!is_array($extraData)) {
                    $extraData = [];
                }
                
                $messageData = [
                    'messageId' => $msg->message_id,
                    'groupId' => $msg->group_id,
                    'senderId' => $msg->sender_id,
                    'senderData' => $senderData,
                    'type' => $msg->type,
                    'payload' => $payload,
                    'timestamp' => $msg->timestamp,
                    'recalled' => $msg->recalled == '1',
                    'status' => $msg->status,
                    'isHide' => $msg->is_hide == '1',
                    'orderId' => $msg->order_id ?? null, // 添加订单ID
                    'extra_data' => $extraData, // 添加扩展数据
                ];
                $messages[] = $messageData;
            }
            
            // 获取站点名称（使用缓存）
            $siteName = get_sys_config('site_name');
            if (!$siteName) {
                $siteName = '';
            }
            
            // 构建响应数据
            $responseData = [
                'currentLottery' => $currentLottery ? $currentLottery->toArray() : null,
                'previousLottery' => $previousLottery ? (is_object($previousLottery) ? $previousLottery->toArray() : $previousLottery) : null,
                'latestLottery' => $latestLottery ? $latestLottery->toArray() : null,
                'messages' => array_reverse($messages), // 反转数组，让最早的消息在前
                'groupId' => $groupId,
                'gamesId' => $gamesId,
                'siteName' => $siteName, // 添加站点名称
            ];
            
            $this->app->send('init-success', $responseData);
        } catch (Throwable $e) {
            \think\facade\Log::error('初始化数据失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
            $this->app->send('error', [
                'message' => '初始化数据失败：' . $e->getMessage(),
                'code' => 500,
            ]);
        }
    }

    /**
     * 获取最新开奖信息
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/getLatestLottery","gamesId":1}')
     */
    public function getLatestLottery(): void
    {
        try {
            $gamesId = $this->app->message['gamesId'] ?? 0;
            
            if (empty($gamesId)) {
                $this->app->send('error', [
                    'message' => '游戏ID不能为空',
                    'code' => 400,
                ]);
                return;
            }

            $lottery = Lottery::where('games_id', $gamesId)
                ->order('id', 'desc')
                ->find();

            if ($lottery) {
                $this->app->send('lottery-latest', [
                    'lottery' => $lottery->toArray(),
                ]);
            } else {
                $this->app->send('lottery-latest', [
                    'lottery' => null,
                    'message' => '暂无开奖信息',
                ]);
            }
        } catch (Throwable $e) {
            $this->app->send('error', [
                'message' => '获取开奖信息失败：' . $e->getMessage(),
                'code' => 500,
            ]);
        }
    }

    /**
     * 获取用户订单列表
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/getOrders","token":"用户token","page":1,"limit":10}')
     * 
     * @throws Throwable
     */
    public function getOrders(): void
    {
        try {
            // 验证用户身份
            $token = $this->app->message['token'] ?? $this->app->request->get('ba_user_token', '');
            $userAuth = UserAuth::instance();
            $userAuth->init($token);

            if (!$userAuth->isLogin()) {
                $this->app->send('error', [
                    'message' => '请先登录',
                    'code' => 401,
                ]);
                return;
            }

            $page = $this->app->message['page'] ?? 1;
            $limit = $this->app->message['limit'] ?? 10;

            $orders = Orders::where('user_id', $userAuth->id)
                ->with(['games', 'lottery'])
                ->order('id', 'desc')
                ->page($page, $limit)
                ->select()
                ->toArray();

            $total = Orders::where('user_id', $userAuth->id)->count();

            $this->app->send('orders-list', [
                'orders' => $orders,
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
            ]);
        } catch (Throwable $e) {
            $this->app->send('error', [
                'message' => '获取订单列表失败：' . $e->getMessage(),
                'code' => 500,
            ]);
        }
    }

    /**
     * 创建订单
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/createOrder","token":"用户token","gamesId":1,"lotteryId":1,"amount":100}')
     * 
     * @throws Throwable
     */
    public function createOrder(): void
    {
        try {
            // 验证用户身份
            $token = $this->app->message['token'] ?? $this->app->request->get('ba_user_token', '');
            $userAuth = UserAuth::instance();
            $userAuth->init($token);

            if (!$userAuth->isLogin()) {
                $this->app->send('error', [
                    'message' => '请先登录',
                    'code' => 401,
                ]);
                return;
            }

            // 获取订单参数
            $gamesId = $this->app->message['gamesId'] ?? 0;
            $lotteryId = $this->app->message['lotteryId'] ?? 0;
            $amount = $this->app->message['amount'] ?? 0;

            // 参数验证
            if (empty($gamesId) || empty($lotteryId) || $amount <= 0) {
                $this->app->send('error', [
                    'message' => '参数不完整',
                    'code' => 400,
                ]);
                return;
            }

            // 这里可以添加更多业务逻辑，比如余额检查等
            // 创建订单
            $order = new Orders();
            $order->user_id = $userAuth->id;
            $order->games_id = $gamesId;
            $order->lottery_id = $lotteryId;
            $order->amount = $amount;
            $order->save();

            $this->app->send('order-created', [
                'message' => '订单创建成功',
                'order' => $order->toArray(),
                'code' => 200,
            ]);
        } catch (Throwable $e) {
            $this->app->send('error', [
                'message' => '创建订单失败：' . $e->getMessage(),
                'code' => 500,
            ]);
        }
    }

    /**
     * 发送消息给指定用户
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/sendToUser","targetUserId":123,"message":"消息内容"}')
     */
    public function sendToUser(): void
    {
        try {
            $targetUserId = $this->app->message['targetUserId'] ?? 0;
            $message = $this->app->message['message'] ?? '';

            if (empty($targetUserId) || empty($message)) {
                $this->app->send('error', [
                    'message' => '参数不完整',
                    'code' => 400,
                ]);
                return;
            }

            $uid = $targetUserId . '|game';
            if (Gateway::isUidOnline($uid)) {
                Gateway::sendToUid($uid, json_encode([
                    'type' => 'user-message',
                    'data' => [
                        'message' => $message,
                        'from' => 'system',
                        'time' => date('Y-m-d H:i:s'),
                    ],
                ]));

                $this->app->send('send-success', [
                    'message' => '消息发送成功',
                    'code' => 200,
                ]);
            } else {
                $this->app->send('error', [
                    'message' => '目标用户不在线',
                    'code' => 404,
                ]);
            }
        } catch (Throwable $e) {
            $this->app->send('error', [
                'message' => '发送消息失败：' . $e->getMessage(),
                'code' => 500,
            ]);
        }
    }

    /**
     * 广播消息给所有在线用户
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/broadcast","message":"广播消息"}')
     */
    public function broadcast(): void
    {
        try {
            $message = $this->app->message['message'] ?? '';

            if (empty($message)) {
                $this->app->send('error', [
                    'message' => '消息内容不能为空',
                    'code' => 400,
                ]);
                return;
            }

            // 广播给所有在线用户
            Gateway::sendToAll(json_encode([
                'type' => 'broadcast',
                'data' => [
                    'message' => $message,
                    'time' => date('Y-m-d H:i:s'),
                ],
            ]));

            $this->app->send('broadcast-success', [
                'message' => '广播发送成功',
                'code' => 200,
            ]);
        } catch (Throwable $e) {
            $this->app->send('error', [
                'message' => '广播失败：' . $e->getMessage(),
                'code' => 500,
            ]);
        }
    }

    /**
     * 获取在线用户数
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/getOnlineCount"}')
     */
    public function getOnlineCount(): void
    {
        try {
            $clientList = Gateway::getAllClientIdList();
            $count = count($clientList);

            $this->app->send('online-count', [
                'count' => $count,
                'time' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            $this->app->send('error', [
                'message' => '获取在线用户数失败：' . $e->getMessage(),
                'code' => 500,
            ]);
        }
    }

    /**
     * 处理投注消息（聊天模式）
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/bet","token":"用户token","message":"1-12-13100","gamesId":1}')
     * 
     * @throws Throwable
     */
    public function bet(): void
    {
        // 先检查是否是上分/下分指令
        $message = $this->app->message['message'] ?? '';
        $trimmedMessage = trim($message);
        
        // 用户不能再申请上下分，只能由代理直接操作
        // 如果用户发送上下分指令，提示需要通过代理操作
        $upperlowerMatch = preg_match('/^(上分|下分|上|下)(\d+(?:\.\d+)?)$/u', $trimmedMessage, $matches);
        if ($upperlowerMatch) {
            $this->app->send('error', [
                'message' => '上下分功能已改为由代理直接操作，请联系您的代理进行上下分',
                'code' => 403,
            ]);
            return;
        }
        
        $game_open = get_sys_config('open_status');
        if ($game_open == 0) {
            $this->app->send('error', [
                'message' => '游戏已关闭',
                'code' => 400,
            ]);
            return;
        }
        try {
            // 验证用户身份
            // 优先从绑定的UID中获取用户ID（因为连接时已经绑定了）
            $userId = null;
            try {
                $uid = Gateway::getUidByClientId($this->app->clientId);
                if ($uid) {
                    // UID格式可能是 "userId|game"，需要提取userId
                    $uidParts = explode('|', $uid);
                    $userId = $uidParts[0] ?? null;
                }
            } catch (\Exception $e) {
                // 如果获取失败，继续使用token验证
            }
            
            // 如果从UID中获取失败，尝试从token中获取
            $token = null;
            $userAuth = null;
            if (!$userId) {
                // 优先从消息中获取token，其次从URL参数中获取
                $token = $this->app->message['token'] ?? '';
                if (empty($token)) {
                    $token = $this->app->request->get('ba_user_token', '') ?: 
                             $this->app->request->get('token', '');
                }
                if ($token) {
                    $userAuth = UserAuth::instance();
                    $userAuth->init($token);
                    if ($userAuth->isLogin()) {
                        $userId = $userAuth->id;
                    }
                }
            } else {
                // 如果从UID中获取到了用户ID，仍然需要获取用户信息
                // 优先从消息中获取token，其次从URL参数中获取
                $token = $this->app->message['token'] ?? '';
                if (empty($token)) {
                    $token = $this->app->request->get('ba_user_token', '') ?: 
                             $this->app->request->get('token', '');
                }
                if ($token) {
                    $userAuth = UserAuth::instance();
                    $userAuth->init($token);
                } else {
                    // 如果没有token，尝试从绑定的UID中获取用户信息
                    // 这里需要重新查询数据库获取用户信息
                    try {
                        $userModel = \app\common\model\User::find($userId);
                        if ($userModel) {
                            // 创建一个临时的用户认证对象
                            $userAuth = UserAuth::instance();
                            // 手动设置用户信息（这里需要根据实际情况调整）
                            // 由于无法直接设置，我们仍然需要token
                        }
                    } catch (\Exception $e) {
                        // 查询失败，继续使用token验证
                    }
                }
            }

            // 如果还是没有用户信息，返回错误
            if (!$userId || !$userAuth || !$userAuth->isLogin()) {
                $this->app->send('error', [
                    'message' => '请先登录',
                    'code' => 401,
                ]);
                return;
            }

            $message = $this->app->message['message'] ?? '';
            $gamesId = $this->app->message['gamesId'] ?? 0;

            if (empty($message) || empty($gamesId)) {
                $this->app->send('error', [
                    'message' => '投注消息和游戏ID不能为空',
                    'code' => 400,
                ]);
                return;
            }

            // 使用 Redis 过滤重复请求（1秒内同个用户同个订单内容）
            $contentHash = md5($message); // 对订单内容进行哈希
            $duplicateKey = 'bet:duplicate:' . $userId . ':' . $contentHash;
            
            // 检查 Redis 中是否存在该键（使用 Cache 门面，底层可能是 Redis）
            try {
                $exists = Cache::has($duplicateKey);
                if ($exists) {
                    // 1秒内重复请求，记录日志并返回明确错误给客户端
                    \think\facade\Log::info('【投注调试】检测到重复投注请求，已忽略', [
                        'userId' => $userId,
                        'message' => $message,
                        'duplicateKey' => $duplicateKey,
                    ]);
                    $this->app->send('error', [
                        'message' => '请勿重复提交投注（1秒内重复）',
                        'code' => 429,
                    ]);
                    return;
                }
                // 设置键，过期时间为 1 秒
                Cache::set($duplicateKey, time(), 1);
            } catch (\Exception $e) {
                // Redis 连接失败时记录日志但不影响主流程
                \think\facade\Log::warning('Redis 去重检查失败：' . $e->getMessage());
            }

            // 用户不能再申请上下分，只能由代理直接操作
            $upperlowerMatch = preg_match('/^(上分|下分|上|下)(\d+(?:\.\d+)?)$/u', $trimmedMessage, $matches);
            if ($upperlowerMatch) {
                $this->app->send('error', [
                    'message' => '上下分功能已改为由代理直接操作，请联系您的代理进行上下分',
                    'code' => 403,
                ]);
                return;
            }
            
            // 解析投注内容
            \think\facade\Log::info('【投注调试】开始解析投注消息', [
                'message' => $message,
                'trimmed' => $trimmedMessage,
            ]);
            
            $betData = BetParser::parse($message);
            
            \think\facade\Log::info('【投注调试】解析结果', [
                'success' => !empty($betData),
                'betData' => $betData,
            ]);
            
            if (!$betData) {
                $this->app->send('error', [
                    'message' => '投注格式不正确，请检查投注内容',
                    'code' => 400,
                ]);
                return;
            }

            // 【六肖特殊验证】六肖投注必须选择恰好6个生肖
            if ($betData['play_key'] === 'six_liuxiao') {
                if (empty($betData['bets']) || count($betData['bets']) === 0) {
                    $this->app->send('error', [
                        'message' => '六肖投注至少需要选择一项',
                        'code' => 400,
                    ]);
                    return;
                }
                
                // 六肖格式中，bets数组应该只有一个元素，包含所有选中的生肖
                $liuxiaoBet = $betData['bets'][0];
                if (!isset($liuxiaoBet['zodiacs']) || !is_array($liuxiaoBet['zodiacs'])) {
                    $this->app->send('error', [
                        'message' => '六肖投注数据格式错误',
                        'code' => 400,
                    ]);
                    return;
                }
                
                $selectedZodiacs = $liuxiaoBet['zodiacs'];
                $zodiacCount = count(array_unique($selectedZodiacs)); // 计算不重复的生肖数
                
                if ($zodiacCount !== 6) {
                    $this->app->send('error', [
                        'message' => "六肖投注必须选择恰好6个生肖，您选择了 {$zodiacCount} 个",
                        'code' => 400,
                    ]);
                    return;
                }
            }

            // 获取当前期号
            $lottery = Lottery::where('games_id', $gamesId)
                ->whereIn('status', ['1', '2']) // 等待开奖或封盘中
                ->order('id', 'desc')
                ->find();

            if (!$lottery) {
                $this->app->send('error', [
                    'message' => '当前没有可投注的期号',
                    'code' => 400,
                ]);
                return;
            }

            // 检查期号状态
            if ($lottery->status == '2') {
                $this->app->send('error', [
                    'message' => '当前期号已封盘，无法投注',
                    'code' => 400,
                ]);
                return;
            }

            // 获取玩法信息
            $play = Plays::where('games_id', $gamesId)
                ->where('name_key', $betData['play_key'])
                ->where('switch', 1)
                ->find();

            if (!$play) {
                $this->app->send('error', [
                    'message' => '该玩法未启用',
                    'code' => 400,
                ]);
                return;
            }

            // 【投注调试】打印玩法限额信息
            \think\facade\Log::record('【投注调试】玩法限额配置: ' . json_encode([
                'play_key' => $betData['play_key'],
                'min_limit' => $play->min_limit,
                'max_limit' => $play->max_limit,
                'odds' => $play->odds
            ]));

            // 【投注配置限额校验】每期限额检查（在玩法配置处）
            try {
                $playsType = $betData['play_key'] ?? '';
                $globalLimit = config('global_limits.' . $playsType, []);
                if (!empty($globalLimit) && is_array($globalLimit)) {
                    $singleLimit = isset($globalLimit['single']) ? floatval($globalLimit['single']) : 0;
                    $periodLimit = isset($globalLimit['period']) ? floatval($globalLimit['period']) : 0; // 每期限额

                    // 单注限额校验
                    if ($singleLimit > 0) {
                        foreach ($betData['bets'] as $betCheck) {
                            $betAmount = isset($betCheck['amount']) ? floatval($betCheck['amount']) : 0;
                            if ($betAmount > $singleLimit) {
                                $betItem = $this->getBetItemDescription($betCheck, $playsType);
                                $this->app->send('error', [
                                    'message' => "投注项「{$betItem}」的金额 {$betAmount} 元超过单注限额 {$singleLimit} 元",
                                    'code' => 400,
                                ]);
                                return;
                            }
                        }
                    }

                    // 每期累计限额校验
                    if ($periodLimit > 0) {
                        try {
                            // 统计该期该玩法所有用户已投注总额
                            // 注意：这个查询可能会影响性能，建议在 Orders 表的 (lottery_id, plays_type, status) 三个字段建立复合索引
                            $periodSum = Orders::where('lottery_id', $lottery->id)
                                ->where('plays_type', $playsType)
                                ->where('status', '1')
                                ->sum('pay');
                            $periodSum = floatval($periodSum ?: 0);
                        } catch (\Exception $e) {
                            \think\facade\Log::error('全局限额查询异常：' . $e->getMessage());
                            $periodSum = 0;
                        }

                        $currentRequestSum = 0;
                        foreach ($betData['bets'] as $b) {
                            $currentRequestSum += isset($b['amount']) ? floatval($b['amount']) : 0;
                        }

                        if (($periodSum + $currentRequestSum) > $periodLimit) {
                            $remaining = $periodLimit - $periodSum;
                            if ($remaining <= 0) {
                                $msg = "本期{$playsType}投注已达上限 {$periodLimit} 元，无法继续投注";
                            } else {
                                $msg = "本期{$playsType}剩余可投注额为 {$remaining} 元，本次投注 {$currentRequestSum} 元将超出上限 {$periodLimit} 元";
                            }
                            $this->app->send('error', [
                                'message' => $msg,
                                'code' => 400,
                            ]);
                            return;
                        }
                    }
                }
            } catch (\Exception $e) {
                \think\facade\Log::error('每期限额校验异常：' . $e->getMessage());
            }

            // 获取用户信息
            $userModel = $userAuth->getUser();
            $userInfo = [
                'id' => $userModel->id ?? 0,
                'username' => $userModel->username ?? '',
                'nickname' => $userModel->nickname ?? $userModel->username ?? '用户',
                'avatar' => $userModel->avatar ?? '',
            ];
            
            // 判断用户是否是机器人（根据 user 表的 robot 字段，robot=1 是机器人）
            $userData = $userModel->getData();
            $isRobot = isset($userData['robot']) && $userData['robot'] == 1;
            
            // 获取群组ID（从消息中获取，默认22）
            $groupId = $this->app->message['groupId'] ?? '22';
            

            
            // 创建订单（每个投注项创建一个订单）
            $orders = [];
            $totalAmount = 0;
            $betSuccess = true;
            $errorMessage = '';

            // 先计算总金额，用于余额检查
            // 同时验证每个投注项的金额是否在限额范围内
            // 需要查询用户在本期的历史投注，累加同一投注项的金额
            
            // 查询用户在本期的历史投注记录
            $historyOrders = Orders::where('user_id', $userAuth->id)
                ->where('lottery_id', $lottery->id)
                ->where('plays_type', $playsType)
                ->where('status', '1') // 等待开奖的订单
                ->select();
            
            // 解析历史订单，累加每个投注项的金额
            $historyBetAmounts = $this->parseHistoryOrders($historyOrders, $betData['play_key']);
            
            // 验证本次投注的每个投注项
            foreach ($betData['bets'] as $index => $bet) {
                $amount = $bet['amount'] ?? 0;
                $betKey = $this->getBetKey($bet, $betData['play_key']);
                
                // 验证单个投注项的金额范围
                // min_limit: 单个投注项不能低于这个值
                if ($amount < $play->min_limit) {
                    $betSuccess = false;
                    $betItem = $this->getBetItemDescription($bet, $betData['play_key']);
                    $errorMessage = "投注项「{$betItem}」的金额 {$amount} 元低于最小限额 {$play->min_limit} 元";
                    \think\facade\Log::record('【投注调试】限额检查失败 - 低于最小限额: ' . json_encode([
                        'item' => $betItem,
                        'amount' => $amount,
                        'min_limit' => $play->min_limit
                    ]));
                    break;
                }
                
                // 计算历史金额 + 本次金额
                $historyAmount = $historyBetAmounts[$betKey] ?? 0;
                $totalAmountForItem = $historyAmount + $amount;
                
                // max_limit: 单个投注项（历史+本次）不能超过这个值
                if ($totalAmountForItem > $play->max_limit) {
                    $betSuccess = false;
                    $betItem = $this->getBetItemDescription($bet, $betData['play_key']);
                    $remainingLimit = $play->max_limit - $historyAmount;
                    if ($remainingLimit > 0) {
                        $errorMessage = "投注项「{$betItem}」的金额 {$amount} 元超过最大限额，本期已投注 {$historyAmount} 元，剩余限额 {$remainingLimit} 元";
                    } else {
                        $errorMessage = "投注项「{$betItem}」的金额 {$amount} 元超过最大限额，本期已投注 {$historyAmount} 元，已达到最大限额 {$play->max_limit} 元";
                    }
                    \think\facade\Log::record('【投注调试】限额检查失败 - 超过最大限额: ' . json_encode([
                        'item' => $betItem,
                        'amount' => $amount,
                        'history_amount' => $historyAmount,
                        'total_amount' => $totalAmountForItem,
                        'max_limit' => $play->max_limit
                    ]));
                    break;
                }

                $totalAmount += $amount;
            }

            // 【投注调试】检查所有限额都通过了
            if ($betSuccess) {
                \think\facade\Log::record('【投注调试】限额校验通过: ' . json_encode([
                    'play_key' => $betData['play_key'],
                    'total_amount' => $totalAmount,
                    'min_limit' => $play->min_limit,
                    'max_limit' => $play->max_limit,
                    'bets_count' => count($betData['bets'])
                ]));
            }

            // 检查个人限额
            if ($betSuccess) {
                // 个人每期限额
                $personalLimitPerIssue = (float)get_sys_config('personal_limit_per_issue');
                if ($personalLimitPerIssue > 0) {
                    // 查询该用户在当期已投注的总金额
                    $userIssueBetTotal = Orders::where('user_id', $userAuth->id)
                        ->where('order_issue', (string)$lottery->issue)
                        ->sum('pay');
                    
                    if (($userIssueBetTotal + $totalAmount) > $personalLimitPerIssue) {
                        $betSuccess = false;
                        $remaining = $personalLimitPerIssue - $userIssueBetTotal;
                        $errorMessage = "超出个人每期限额（限额：{$personalLimitPerIssue}元，已投：{$userIssueBetTotal}元，剩余：" . max(0, $remaining) . "元）";
                    }
                }
                
                // 个人每日限额
                if ($betSuccess) {
                    $personalLimitPerDay = (float)get_sys_config('personal_limit_per_day');
                    if ($personalLimitPerDay > 0) {
                        $todayStart = strtotime(date('Y-m-d 00:00:00'));
                        $todayEnd = strtotime(date('Y-m-d 23:59:59'));
                        
                        // 查询该用户今日已投注的总金额
                        $userDayBetTotal = Orders::where('user_id', $userAuth->id)
                            ->whereBetween('create_time', [$todayStart, $todayEnd])
                            ->sum('pay');
                        
                        if (($userDayBetTotal + $totalAmount) > $personalLimitPerDay) {
                            $betSuccess = false;
                            $remaining = $personalLimitPerDay - $userDayBetTotal;
                            $errorMessage = "超出个人每日限额（限额：{$personalLimitPerDay}元，已投：{$userDayBetTotal}元，剩余：" . max(0, $remaining) . "元）";
                        }
                    }
                }
            }

            // 检查余额是否足够
            if ($betSuccess) {
                // 获取用户当前余额（数据库存储的是分，需要转换为元进行比较）
                $userData = $userModel->getData();
                $currentMoney = isset($userData['money']) ? bcdiv($userData['money'], 100, 2) : 0;
                
                if ($currentMoney < $totalAmount) {
                    $betSuccess = false;
                    $errorMessage = '余额不足，无法完成投注';
                }
            }

            // 如果验证通过，创建订单并扣除余额
            if ($betSuccess) {
                // 获取用户当前余额（分）
                $userData = $userModel->getData();
                $beforeMoney = $userData['money'] ?? 0; // 数据库存储的是分
                
                // 一次投注只生成一个订单（包含所有投注项）
                // 生成订单号
                $orderNo = 'ORD' . date('YmdHis') . rand(1000, 9999) . $userAuth->id;

                $order = new Orders();
                $order->user_id = $userAuth->id;
                $order->games_id = $gamesId;
                $order->lottery_id = $lottery->id;
                $order->robot_order = $isRobot ? '1' : '0'; // 根据用户表的 robot 字段判断是否是机器人订单
                $order->order_issue = (string)$lottery->issue;
                $order->orderNo = $orderNo;
                $order->content = $betData['content']; // 完整的投注内容，如 "1-2各100"
                $order->plays_type = $playsType; // 设置玩法类型
                $order->pay = $totalAmount; // 订单消费，本次订单消费了多少
                $order->odds = $play->odds ?? '0.00'; // 玩法赔率，从plays表获取
                $order->status = '1'; // 等待开奖
                $order->type = '1'; // 未结算
                
                // 从 content 中提取单价（money字段）
                // 格式：1-2-3200 或 1-2-3各200，提取出 200
                $money = '0.00';
                // 支持两种格式：带"各"的格式和不带"各"的格式
                if (preg_match('/(?:各)?(\d+)$/u', $betData['content'], $matches)) {
                    $money = (string)(int)$matches[1]; // 提取金额并转换为字符串
                }
                $order->money = $money; // 单价
                
                $order->save();

                $orders[] = $order->toArray();
                
                // 扣除用户余额（通过 UserMoneyLog 记录并更新用户余额）
                $totalAmountInCents = bcmul($totalAmount, 100, 0); // 转换为分
                $afterMoneyInCents = bcsub($beforeMoney, $totalAmountInCents, 0); // 计算扣除后的余额（分）
                $afterMoneyInYuan = bcdiv($afterMoneyInCents, 100, 2); // 转换为元（用于显示）
                
                // 保存余额变动记录
                $moneyLog = new UserMoneyLog();
                $moneyLog->user_id = $userAuth->id;
                $moneyLog->money = -$totalAmount; // 负数表示扣除（元）
                $moneyLog->before = bcdiv($beforeMoney, 100, 2); // 扣除前余额（元）
                $moneyLog->after = $afterMoneyInYuan; // 扣除后余额（元）
                $moneyLog->memo = "投注扣款：{$betData['content']}，期号：{$lottery->issue}";
                $moneyLog->save();
                
                // 更新用户余额（User 模型的 setMoneyAttr 会自动将元转换为分）
                $userModel->money = $afterMoneyInYuan;
                $userModel->save();
            }

            // 构建投注消息文本（添加投注类型标记）
            $betMessageText = $this->formatBetMessageWithType($message, $playsType, $totalAmount);
            
            // 构建发送者信息
            $senderData = [
                'id' => $userInfo['id'],
                'username' => $userInfo['username'],
                'nickname' => $userInfo['nickname'],
                'avatar' => $userInfo['avatar'] ?? '',
                'name' => $userInfo['nickname'],
                'member_id' => $userInfo['id'],
                'group_id' => $groupId,
            ];
            
            // 构建消息数据
            $messageData = [
                'message_id' => ChatMessage::generateMessageId(),
                'group_id' => $groupId,
                'sender_id' => (string)$userInfo['id'], // 使用纯数字ID，与前端 myid 格式一致
                'sender_type' => 'user',
                'type' => 'text',
                'payload' => [
                    'text' => $betMessageText
                ],
                'sender_data' => $senderData,
                'lottery_id' => $lottery->id ?? null,
                'order_id' => $betSuccess ? ($order->id ?? null) : null, // 投注成功时保存订单ID
                'games_id' => $gamesId,
                'status' => $betSuccess ? 'success' : 'error',
                'recalled' => '0',
                'is_hide' => '0',
                'timestamp' => (int)(microtime(true) * 1000),
                'extra_data' => [
                    'bet_success' => $betSuccess,
                    'bet_message' => $betMessageText,
                    'total_amount' => $totalAmount,
                    'issue' => $lottery->issue ?? '',
                ]
            ];
            
            // 保存到数据库
            $savedMessage = ChatMessage::saveMessage($messageData);
            
            if ($betSuccess) {
                // 投注成功，广播用户投注消息
                $broadcastData = [
                    'type' => 'bet-message',
                    'data' => [
                        'messageId' => $messageData['message_id'],
                        'groupId' => $groupId,
                        'senderId' => (string)$userInfo['id'], // 使用纯数字ID，与前端 myid 格式一致
                        'senderData' => $senderData,
                        'type' => 'text',
                        'payload' => $messageData['payload'],
                        'timestamp' => $messageData['timestamp'],
                        'recalled' => false,
                        'status' => 'success',
                        'isHide' => 0,
                        'betSuccess' => true,
                        'totalAmount' => $totalAmount,
                        'orderId' => $order->id ?? null, // 添加订单ID
                        'lotteryId' => $lottery->id ?? null, // 添加期号ID
                    ],
                    'path' => 'worker/Game/bet',
                    'time' => time(),
                ];
                
                Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                
                // 投注成功后，发送管理员引用回复消息
                $adminReplyMessage = $this->createBetSuccessReplyMessage(
                    $messageData,
                    $senderData,
                    $totalAmount,
                    $groupId
                );
                
                if ($adminReplyMessage) {
                    // 保存管理员回复消息到数据库
                    ChatMessage::saveMessage($adminReplyMessage);
                    
                    // 广播管理员回复消息
                    // 注意：$adminReplyMessage 中的 sender_data 和 payload 已经是数组，不需要 json_decode
                    $adminBroadcastData = [
                        'type' => 'bet-reply',
                        'data' => [
                            'messageId' => $adminReplyMessage['message_id'],
                            'groupId' => $groupId,
                            'senderId' => $adminReplyMessage['sender_id'],
                            'senderData' => is_array($adminReplyMessage['sender_data']) 
                                ? $adminReplyMessage['sender_data'] 
                                : (!empty($adminReplyMessage['sender_data']) ? json_decode($adminReplyMessage['sender_data'], true) : []),
                            'type' => 'text_quote',
                            'payload' => is_array($adminReplyMessage['payload']) 
                                ? $adminReplyMessage['payload'] 
                                : (!empty($adminReplyMessage['payload']) ? json_decode($adminReplyMessage['payload'], true) : []),
                            'timestamp' => $adminReplyMessage['timestamp'],
                            'recalled' => false,
                            'status' => 'success',
                            'isHide' => 0,
                        ],
                        'path' => 'worker/Game/bet',
                        'time' => time(),
                    ];
                    
                    Gateway::sendToAll(json_encode($adminBroadcastData, JSON_UNESCAPED_UNICODE));
                }
                
                $this->app->send('bet-success', [
                    'message' => '投注成功',
                    'orders' => $orders,
                    'totalAmount' => $totalAmount,
                    'betData' => $betData,
                    'code' => 200,
                ]);
            } else {
                // 投注失败，也广播消息
                $broadcastData = [
                    'type' => 'bet-message',
                    'data' => [
                        'messageId' => $messageData['message_id'],
                        'groupId' => $groupId,
                        'senderId' => (string)$userInfo['id'], // 使用纯数字ID，与前端 myid 格式一致
                        'senderData' => $senderData,
                        'type' => 'text',
                        'payload' => $messageData['payload'],
                        'timestamp' => $messageData['timestamp'],
                        'recalled' => false,
                        'status' => 'error',
                        'isHide' => 0,
                        'betSuccess' => false,
                        'errorMessage' => $errorMessage,
                    ],
                    'path' => 'worker/Game/bet',
                    'time' => time(),
                ];
                
                Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                
                $this->app->send('error', [
                    'message' => $errorMessage,
                    'code' => 400,
                ]);
            }
        } catch (Throwable $e) {
            // 投注异常，也尝试保存和广播消息
            try {
                // 重新获取用户认证信息
                $token = $this->app->message['token'] ?? $this->app->request->get('ba_user_token', '');
                $userAuth = UserAuth::instance();
                $userAuth->init($token);
                
                if ($userAuth->isLogin()) {
                    $userModel = $userAuth->getUser();
                    $userInfo = [
                        'id' => $userModel->id ?? 0,
                        'username' => $userModel->username ?? '',
                        'nickname' => $userModel->nickname ?? $userModel->username ?? '用户',
                        'avatar' => $userModel->avatar ?? '',
                    ];
                    
                    $groupId = $this->app->message['groupId'] ?? '22';
                    $betMessageText = $this->app->message['message'] ?? '';
                    
                    $senderData = [
                        'id' => $userInfo['id'],
                        'username' => $userInfo['username'],
                        'nickname' => $userInfo['nickname'],
                        'avatar' => $userInfo['avatar'] ?? '',
                        'name' => $userInfo['nickname'],
                        'member_id' => $userInfo['id'],
                        'group_id' => $groupId,
                    ];
                    
                    $messageData = [
                        'message_id' => ChatMessage::generateMessageId(),
                        'group_id' => $groupId,
                        'sender_id' => (string)$userInfo['id'], // 使用纯数字ID，与前端 myid 格式一致
                        'sender_type' => 'user',
                        'type' => 'text',
                        'payload' => [
                            'text' => $betMessageText
                        ],
                        'sender_data' => $senderData,
                        'status' => 'error',
                        'recalled' => '0',
                        'is_hide' => '0',
                        'timestamp' => (int)(microtime(true) * 1000),
                    ];
                    
                    ChatMessage::saveMessage($messageData);
                    
                    $broadcastData = [
                        'type' => 'bet-message',
                        'data' => [
                            'messageId' => $messageData['message_id'],
                            'groupId' => $groupId,
                            'senderId' => (string)$userInfo['id'], // 使用纯数字ID，与前端 myid 格式一致
                            'senderData' => $senderData,
                            'type' => 'text',
                            'payload' => $messageData['payload'],
                            'timestamp' => $messageData['timestamp'],
                            'recalled' => false,
                            'status' => 'error',
                            'isHide' => 0,
                            'betSuccess' => false,
                            'errorMessage' => '投注失败：' . $e->getMessage(),
                        ],
                        'path' => 'worker/Game/bet',
                        'time' => time(),
                    ];
                    
                    Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                }
            } catch (\Exception $broadcastError) {
                // 广播失败不影响错误响应
            }
            
            $this->app->send('error', [
                'message' => '投注失败：' . $e->getMessage(),
                'code' => 500,
            ]);
        }
    }

    /**
     * 创建投注成功的管理员引用回复消息
     * 
     * @param array $originalMessage 原始投注消息数据
     * @param array $userSenderData 用户发送者信息
     * @param float $totalAmount 总投注金额
     * @param string $groupId 群组ID
     * @return array|null 消息数据数组，失败返回null
     */
    /**
     * 获取投注项的描述信息（用于错误提示）
     * 
     * @param array $bet 投注项数据
     * @param string $playKey 玩法类型
     * @return string 投注项描述
     */
    protected function getBetItemDescription(array $bet, string $playKey): string
    {
        switch ($playKey) {
            case 'six_tm': // 特码
                $number = $bet['number'] ?? '';
                return "号码 {$number}";
                
            case 'six_liangmian': // 两面
                $side = $bet['side'] ?? '';
                return "两面 {$side}";
                
            case 'six_texiao': // 特肖
                $zodiac = $bet['zodiac'] ?? '';
                return "特肖 {$zodiac}";
                
            case 'six_liuxiao': // 六肖
                $zodiacs = $bet['zodiacs'] ?? [];
                $zodiacsStr = is_array($zodiacs) ? implode('', $zodiacs) : '';
                return "六肖 {$zodiacsStr}";
                
            case 'six_bose': // 波色
                $color = $bet['color'] ?? '';
                return "波色 {$color}";
                
            default:
                return '未知投注项';
        }
    }

    /**
     * 获取投注项的键值（用于累加历史金额）
     * 
     * @param array $bet 投注项数据
     * @param string $playKey 玩法类型
     * @return string 投注项键值
     */
    protected function getBetKey(array $bet, string $playKey): string
    {
        switch ($playKey) {
            case 'six_tm': // 特码
                return 'tm_' . ($bet['number'] ?? '');
                
            case 'six_liangmian': // 两面
                return 'lm_' . ($bet['side'] ?? '');
                
            case 'six_texiao': // 特肖
                return 'tx_' . ($bet['zodiac'] ?? '');
                
            case 'six_liuxiao': // 六肖
                // 六肖是组合投注，使用组合作为键值
                $zodiacs = $bet['zodiacs'] ?? [];
                if (is_array($zodiacs)) {
                    sort($zodiacs); // 排序以确保一致性
                    return 'lx_' . implode('', $zodiacs);
                }
                return 'lx_';
                
            case 'six_bose': // 波色
                return 'bs_' . ($bet['color'] ?? '');
                
            default:
                return 'unknown_' . md5(json_encode($bet));
        }
    }

    /**
     * 解析历史订单，累加每个投注项的金额
     * 
     * @param \think\Collection $orders 历史订单集合
     * @param string $playKey 玩法类型
     * @return array 投注项键值 => 累计金额
     */
    protected function parseHistoryOrders($orders, string $playKey): array
    {
        $historyBetAmounts = [];
        
        foreach ($orders as $order) {
            $content = $order->content ?? '';
            if (empty($content)) {
                continue;
            }
            
            // 解析订单内容，提取投注项和金额
            $parsedBets = $this->parseOrderContent($content, $playKey);
            
            foreach ($parsedBets as $bet) {
                $betKey = $this->getBetKey($bet, $playKey);
                $amount = $bet['amount'] ?? 0;
                
                if (!isset($historyBetAmounts[$betKey])) {
                    $historyBetAmounts[$betKey] = 0;
                }
                
                $historyBetAmounts[$betKey] += $amount;
            }
        }
        
        return $historyBetAmounts;
    }

    /**
     * 解析订单内容，提取投注项和金额
     * 
     * @param string $content 订单内容，如 "1-2100" 或 "鼠牛虎兔龙蛇100"
     * @param string $playKey 玩法类型
     * @return array 投注项数组
     */
    protected function parseOrderContent(string $content, string $playKey): array
    {
        $bets = [];
        
        // 支持的投注消息格式：
        // 1. 旧格式：xxx各金额 或 xxx金额
        // 2. 特肖新格式：-xxx-各肖金额总金额：总数
        // 3. 六肖格式：xxx金额
        
        // 先尝试匹配特肖新格式：-xxx-各肖金额总金额：总数
        if (preg_match('/^-(.+?)-各肖(\d+)总金额：(\d+)$/u', $content, $matches)) {
            // 特肖新格式
            $itemsStr = $matches[1];
            $amount = (int)$matches[2];
            // 注意：$matches[3] 是总金额，但我们用 $amount 作为单个金额
            
            // 后续处理会根据 playKey 来解析 itemsStr
        } else if (!preg_match('/^(.+?)(?:各)?(\d+)$/u', $content, $matches)) {
            // 旧格式都不匹配，返回空
            return $bets;
        } else {
            $itemsStr = $matches[1];
            $amount = (int)$matches[2];
        }
        
        switch ($playKey) {
            case 'six_tm': // 特码
                // 格式：1-2100 或 1,2100
                $numbers = preg_split('/[-,，]/u', $itemsStr);
                foreach ($numbers as $number) {
                    $number = trim($number);
                    if (is_numeric($number)) {
                        $bets[] = [
                            'number' => (int)$number,
                            'amount' => $amount,
                        ];
                    }
                }
                break;
                
            case 'six_liangmian': // 两面
                // 格式：大-双100 或 大,双100
                $sides = preg_split('/[-,，]/u', $itemsStr);
                foreach ($sides as $side) {
                    $side = trim($side);
                    if (in_array($side, ['大', '小', '单', '双'])) {
                        $bets[] = [
                            'side' => $side,
                            'amount' => $amount,
                        ];
                    }
                }
                break;
                
            case 'six_texiao': // 特肖
                // 格式：鼠-牛100 或 鼠,牛100 或 鼠100
                if (preg_match('/[-,，]/u', $itemsStr)) {
                    $zodiacs = preg_split('/[-,，]/u', $itemsStr);
                } else {
                    $zodiacs = [$itemsStr];
                }
                foreach ($zodiacs as $zodiac) {
                    $zodiac = trim($zodiac);
                    if (mb_strlen($zodiac, 'UTF-8') == 1) {
                        $bets[] = [
                            'zodiac' => $zodiac,
                            'amount' => $amount,
                        ];
                    }
                }
                break;
                
            case 'six_liuxiao': // 六肖
                // 格式：鼠牛虎兔龙蛇100（组合投注，总金额是100）
                // 六肖是组合投注，需要特殊处理
                $zodiacs = [];
                $itemLen = mb_strlen($itemsStr, 'UTF-8');
                // 设置最大长度限制，防止死机
                if ($itemLen > 12) {
                    $itemLen = 12; // 最多12个生肖
                }
                for ($i = 0; $i < $itemLen; $i++) {
                    $char = mb_substr($itemsStr, $i, 1, 'UTF-8');
                    if (in_array($char, ['鼠', '牛', '虎', '兔', '龙', '蛇', '马', '羊', '猴', '鸡', '狗', '猪'])) {
                        $zodiacs[] = $char;
                    }
                }
                if (count($zodiacs) == 6) {
                    // 六肖是组合投注，总金额是amount，不是每个生肖amount
                    $bets[] = [
                        'zodiacs' => $zodiacs,
                        'amount' => $amount, // 总金额
                    ];
                }
                break;
                
            case 'six_bose': // 波色
                // 格式：红-蓝100 或 红,蓝100 或 红100
                if (preg_match('/[-,，]/u', $itemsStr)) {
                    $colors = preg_split('/[-,，]/u', $itemsStr);
                } else {
                    $colors = [$itemsStr];
                }
                foreach ($colors as $color) {
                    $color = trim($color);
                    if (in_array($color, ['红', '蓝', '绿'])) {
                        $bets[] = [
                            'color' => $color,
                            'amount' => $amount,
                        ];
                    }
                }
                break;
        }
        
        return $bets;
    }

    /**
     * 撤单功能
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/cancelOrder","orderId":123,"messageId":"xxx"}')
     * 
     * @throws Throwable
     */
    public function cancelOrder(): void
    {
        try {
            // 检查是否允许撤单
            $cancelOrderEnabled = get_sys_config('cancel_order');
            if ($cancelOrderEnabled == 0) {
                $this->app->send('error', [
                    'message' => '当前不允许撤单',
                    'code' => 400,
                ]);
                return;
            }

            // 验证用户身份
            $userId = null;
            try {
                $uid = Gateway::getUidByClientId($this->app->clientId);
                if ($uid) {
                    $uidParts = explode('|', $uid);
                    $userId = $uidParts[0] ?? null;
                }
            } catch (\Exception $e) {
                // 如果获取失败，继续使用token验证
            }
            
            $token = null;
            $userAuth = null;
            if (!$userId) {
                $token = $this->app->message['token'] ?? '';
                if (empty($token)) {
                    $token = $this->app->request->get('ba_user_token', '') ?: 
                             $this->app->request->get('token', '');
                }
                if ($token) {
                    $userAuth = UserAuth::instance();
                    $userAuth->init($token);
                    if ($userAuth->isLogin()) {
                        $userId = $userAuth->id;
                    }
                }
            } else {
                $token = $this->app->message['token'] ?? '';
                if (empty($token)) {
                    $token = $this->app->request->get('ba_user_token', '') ?: 
                             $this->app->request->get('token', '');
                }
                if ($token) {
                    $userAuth = UserAuth::instance();
                    $userAuth->init($token);
                }
            }

            if (!$userId || !$userAuth || !$userAuth->isLogin()) {
                $this->app->send('error', [
                    'message' => '请先登录',
                    'code' => 401,
                ]);
                return;
            }

            $orderId = $this->app->message['orderId'] ?? 0;
            $messageId = $this->app->message['messageId'] ?? '';

            if (empty($orderId) || empty($messageId)) {
                $this->app->send('error', [
                    'message' => '订单ID和消息ID不能为空',
                    'code' => 400,
                ]);
                return;
            }

            // 查询订单
            $order = Orders::where('id', $orderId)
                ->where('user_id', $userId)
                ->find();

            if (!$order) {
                $this->app->send('error', [
                    'message' => '订单不存在或无权操作',
                    'code' => 404,
                ]);
                return;
            }

            // 检查订单状态（必须是等待开奖才能撤单）
            if ($order->status != '1') {
                $this->app->send('error', [
                    'message' => '该订单已无法撤单',
                    'code' => 400,
                ]);
                return;
            }

            // 查询期号状态（必须是等待开奖才能撤单，封盘后不允许撤单）
            $lottery = Lottery::find($order->lottery_id);
            if (!$lottery) {
                $this->app->send('error', [
                    'message' => '期号不存在',
                    'code' => 404,
                ]);
                return;
            }

            // 只允许在等待开奖状态（status = '1'）时撤单，封盘后（status = '2'）不允许撤单
            if ($lottery->status != '1') {
                $statusText = '';
                switch ($lottery->status) {
                    case '2':
                        $statusText = '已封盘';
                        break;
                    case '3':
                        $statusText = '开奖中';
                        break;
                    case '4':
                        $statusText = '已开奖';
                        break;
                    default:
                        $statusText = '当前状态';
                }
                $this->app->send('error', [
                    'message' => "当前期号已{$statusText}，不允许撤单",
                    'code' => 400,
                ]);
                return;
            }

            // 获取用户信息
            $userModel = $userAuth->getUser();
            $userInfo = [
                'id' => $userModel->id ?? 0,
                'username' => $userModel->username ?? '',
                'nickname' => $userModel->nickname ?? $userModel->username ?? '用户',
                'avatar' => $userModel->avatar ?? '',
            ];

            // 获取群组ID
            $groupId = $this->app->message['groupId'] ?? '22';

            // 退还用户余额
            $refundAmount = $order->pay ?? 0; // 退款金额（元）
            $userData = $userModel->getData();
            $beforeMoney = $userData['money'] ?? 0; // 数据库存储的是分
            $refundAmountInCents = bcmul($refundAmount, 100, 0); // 转换为分
            $afterMoneyInCents = bcadd($beforeMoney, $refundAmountInCents, 0); // 计算退款后的余额（分）
            $afterMoneyInYuan = bcdiv($afterMoneyInCents, 100, 2); // 转换为元（用于显示）

            // 保存余额变动记录
            $moneyLog = new UserMoneyLog();
            $moneyLog->user_id = $userId;
            $moneyLog->money = $refundAmount; // 正数表示退款（元）
            $moneyLog->before = bcdiv($beforeMoney, 100, 2); // 退款前余额（元）
            $moneyLog->after = $afterMoneyInYuan; // 退款后余额（元）
            $moneyLog->memo = "撤单退款：{$order->content}，期号：{$order->order_issue}，订单号：{$order->orderNo}";
            $moneyLog->save();

            // 更新用户余额
            $userModel->money = $afterMoneyInYuan;
            $userModel->save();

            // 更新订单状态为撤单
            $order->status = '5'; // 撤单
            $order->save();

            // 查询原始投注消息
            $originalMessage = ChatMessage::where('message_id', $messageId)
                ->where('sender_id', (string)$userId)
                ->find();

            if ($originalMessage) {
                $originalMessageData = [
                    'message_id' => $originalMessage->message_id,
                    'sender_id' => $originalMessage->sender_id,
                    'payload' => !empty($originalMessage->payload) ? json_decode($originalMessage->payload, true) : [],
                    'timestamp' => $originalMessage->timestamp,
                ];
            } else {
                // 如果找不到消息，使用订单信息构建
                $originalMessageData = [
                    'message_id' => $messageId,
                    'sender_id' => (string)$userId,
                    'payload' => [
                        'text' => $order->content
                    ],
                    'timestamp' => $order->create_time * 1000 ?? time() * 1000,
                ];
            }

            // 创建撤单成功的管理员引用回复消息
            $adminReplyMessage = $this->createCancelOrderReplyMessage(
                $originalMessageData,
                $userInfo,
                $refundAmount,
                $groupId
            );

            if ($adminReplyMessage) {
                // 保存管理员回复消息到数据库
                ChatMessage::saveMessage($adminReplyMessage);

                // 广播管理员回复消息
                $adminBroadcastData = [
                    'type' => 'bet-reply',
                    'data' => [
                        'messageId' => $adminReplyMessage['message_id'],
                        'groupId' => $groupId,
                        'senderId' => $adminReplyMessage['sender_id'],
                        'senderData' => is_array($adminReplyMessage['sender_data']) 
                            ? $adminReplyMessage['sender_data'] 
                            : (!empty($adminReplyMessage['sender_data']) ? json_decode($adminReplyMessage['sender_data'], true) : []),
                        'type' => 'text_quote',
                        'payload' => is_array($adminReplyMessage['payload']) 
                            ? $adminReplyMessage['payload'] 
                            : (!empty($adminReplyMessage['payload']) ? json_decode($adminReplyMessage['payload'], true) : []),
                        'timestamp' => $adminReplyMessage['timestamp'],
                        'recalled' => false,
                        'status' => 'success',
                        'isHide' => 0,
                    ],
                    'path' => 'worker/Game/cancelOrder',
                    'time' => time(),
                ];

                Gateway::sendToAll(json_encode($adminBroadcastData, JSON_UNESCAPED_UNICODE));
            }

            // 发送成功响应
            $this->app->send('cancel-order-success', [
                'message' => '撤单成功',
                'code' => 200,
                'orderId' => $orderId,
                'refundAmount' => $refundAmount,
            ]);

        } catch (Throwable $e) {
            \think\facade\Log::error('撤单失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
            $this->app->send('error', [
                'message' => '撤单失败：' . $e->getMessage(),
                'code' => 500,
            ]);
        }
    }

    /**
     * 创建撤单成功的管理员引用回复消息
     * 
     * @param array $originalMessage 原始投注消息数据
     * @param array $userSenderData 用户发送者信息
     * @param float $refundAmount 退款金额
     * @param string $groupId 群组ID
     * @return array|null 消息数据数组，失败返回null
     */
    protected function createCancelOrderReplyMessage(array $originalMessage, array $userSenderData, float $refundAmount, string $groupId): ?array
    {
        try {
            // 获取管理员信息（从数据库查询id为1的用户）
            $adminSenderData = \app\common\library\AdminHelper::getAdminInfo(1, $groupId);
            
            // 构建引用源（原始投注消息）
            $quoteSource = [
                'messageId' => $originalMessage['message_id'],
                'groupId' => $groupId,
                'senderId' => $originalMessage['sender_id'],
                'senderData' => $userSenderData,
                'type' => 'text',
                'payload' => $originalMessage['payload'],
                'timestamp' => $originalMessage['timestamp'],
                'recalled' => false,
                'status' => 'success',
                'isHide' => 0,
            ];
            
            // 构建回复消息文本
            // 格式：@{用户名}\n{消息}
            $userNickname = $userSenderData['nickname'] ?? $userSenderData['name'] ?? '用户';
            $replyText = "@{$userNickname}\n撤单成功，已退款：{$refundAmount}元";
            
            // 构建消息数据
            $replyMessageData = [
                'message_id' => ChatMessage::generateMessageId(),
                'group_id' => $groupId,
                'sender_id' => 'admin_' . ($adminSenderData['id'] ?? 0),
                'sender_type' => 'admin',
                'type' => 'text_quote',
                'payload' => [
                    'text' => $replyText,
                    'quoteSource' => $quoteSource,
                ],
                'sender_data' => $adminSenderData,
                'status' => 'success',
                'recalled' => '0',
                'is_hide' => '0',
                'timestamp' => (int)(microtime(true) * 1000),
                'extra_data' => [
                    'cancel_order_reply' => true,
                    'original_message_id' => $originalMessage['message_id'],
                    'refund_amount' => $refundAmount,
                ]
            ];
            
            return $replyMessageData;
        } catch (Throwable $e) {
            \think\facade\Log::error('创建撤单回复消息失败：' . $e->getMessage());
            return null;
        }
    }

    protected function createBetSuccessReplyMessage(array $originalMessage, array $userSenderData, float $totalAmount, string $groupId): ?array
    {
        try {
            // 获取管理员信息（从数据库查询id为1的用户）
            $adminSenderData = \app\common\library\AdminHelper::getAdminInfo(1, $groupId);
            
            // 构建引用源（原始投注消息）
            $quoteSource = [
                'messageId' => $originalMessage['message_id'],
                'groupId' => $groupId,
                'senderId' => $originalMessage['sender_id'],
                'senderData' => $userSenderData,
                'type' => 'text',
                'payload' => $originalMessage['payload'],
                'timestamp' => $originalMessage['timestamp'],
                'recalled' => false,
                'status' => 'success',
                'isHide' => 0,
            ];
            
            // 构建回复消息文本
            // 格式：@{用户名}-{投注内容}-投注成功，总金额：{总金额}元
            $userNickname = $userSenderData['nickname'] ?? $userSenderData['name'] ?? '用户';
            
            // 获取投注内容（从原始消息的 payload 或 extra_data 中）
            $betContent = $originalMessage['payload']['text'] ?? '';
            if (empty($betContent) && isset($originalMessage['extra_data'])) {
                $betContent = $originalMessage['extra_data']['bet_message'] ?? '';
            }
            
            // 回复文本格式：@用户名-{投注内容}
            // 注意：投注内容已经在 formatBetMessageWithType 中添加了"投注成功，总金额：X元"
            // 如果投注内容中已经包含"投注成功"，就直接使用；否则添加"投注成功，总金额：X元"
            if (strpos($betContent, '投注成功') !== false || strpos($betContent, '总金额') !== false) {
                // 投注内容中已经有完整格式，直接使用
                $replyText = "@{$userNickname}-{$betContent}";
            } else {
                // 投注内容没有格式标记，补充"投注成功，总金额：X元"
                $replyText = "@{$userNickname}-{$betContent}-投注成功，总金额：{$totalAmount}元";
            }
            
            // 检查是否需要显示余额
            $balanceShow = get_sys_config('balance_show');
            error_log('【投注成功】余额显示配置检查：' . var_export($balanceShow, true));
            $shouldShowBalance = $balanceShow;
            
            error_log('【投注成功】是否显示余额：' . ($shouldShowBalance ? '是' : '否') . '，用户数据：' . json_encode($userSenderData, JSON_UNESCAPED_UNICODE));
            
            // 如果需要显示余额，查询用户余额
            if ($shouldShowBalance) {
                try {
                    $userId = $userSenderData['id'] ?? null;
                    error_log('【投注成功】查询用户余额，用户ID：' . var_export($userId, true));
                    if ($userId) {
                        $userModel = new \app\common\model\User();
                        $user = $userModel->find($userId);
                        if ($user) {
                            // User 模型的 getMoneyAttr 会自动将分转换为元
                            $balance = $user->money;
                            // 格式化余额，保留2位小数
                            $balanceStr = number_format((float)$balance, 2, '.', '');
                            error_log('【投注成功】用户余额查询成功，余额：' . $balanceStr);
                            $replyText .= "  ，剩余积分：{$balanceStr}";
                        } else {
                            error_log('【投注成功】用户不存在，用户ID：' . $userId);
                        }
                    } else {
                        error_log('【投注成功】用户ID为空，userSenderData：' . json_encode($userSenderData, JSON_UNESCAPED_UNICODE));
                    }
                } catch (\Exception $e) {
                    // 查询余额失败不影响投注成功消息
                    error_log('【投注成功】查询用户余额失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
                }
            }
            
            // 构建消息数据
            $replyMessageData = [
                'message_id' => ChatMessage::generateMessageId(),
                'group_id' => $groupId,
                'sender_id' => 'admin_' . ($adminSenderData['id'] ?? 0),
                //可设置单接收人，如果设置了就同样要设置不是广播而是单独发送
                // 'receive' => $originalMessage['sender_id'],
                'sender_type' => 'admin',
                'type' => 'text_quote',
                'payload' => [
                    'text' => $replyText,
                    'quoteSource' => $quoteSource,
                ],
                'sender_data' => $adminSenderData,
                'lottery_id' => $originalMessage['lottery_id'] ?? null,
                'games_id' => $originalMessage['games_id'] ?? null,
                'status' => 'success',
                'recalled' => '0',
                'is_hide' => '0',
                'timestamp' => (int)(microtime(true) * 1000),
                'extra_data' => [
                    'bet_reply' => true,
                    'original_message_id' => $originalMessage['message_id'],
                    'total_amount' => $totalAmount,
                ]
            ];
            
            return $replyMessageData;
        } catch (\Exception $e) {
            error_log('【投注成功】创建投注成功回复消息失败：' . $e->getMessage());
            return null;
        }
    }

    /**
     * 查询用户信息和余额
     * 前端访问：websocket.send('{"pathInfo":"worker/Game/profile","action":"query"}')
     * 返回格式参照 /api/account/profile 接口
     * 
     * @throws Throwable
     */
    public function profile(): void
    {
        try {
            // 验证用户身份
            // 优先从消息中获取 token，其次从 URL 参数中获取
            $token = $this->app->message['token'] ?? '';
            
            // 如果消息中没有 token，尝试从 URL 参数中获取
            if (empty($token)) {
                $token = $this->app->request->get('token', '') ?: 
                         $this->app->request->get('ba_user_token', '');
            }
            
            if (empty($token)) {
                $this->app->send('profile-error', [
                    'message' => 'Token 不能为空',
                    'code' => 401,
                ]);
                return;
            }
            
            $userAuth = UserAuth::instance();
            $userAuth->init($token);

            if (!$userAuth->isLogin()) {
                $this->app->send('profile-error', [
                    'message' => '请先登录',
                    'code' => 401,
                ]);
                return;
            }

            // 获取用户信息（格式与 /api/account/profile 一致）
            // 注意：需要重新查询数据库获取最新的用户信息，避免缓存问题
            $userModel = $userAuth->getUser();
            if ($userModel) {
                // 重新从数据库查询，确保获取最新的余额
                $freshUser = \app\common\model\User::find($userModel->id);
                if ($freshUser) {
                    // 使用 getData() 获取原始数据，避免访问器的影响
                    $userData = $freshUser->getData();
                    // 手动处理 money 字段（数据库存储的是分，需要转换为元）
                    if (isset($userData['money'])) {
                        $userData['money'] = bcdiv($userData['money'], 100, 2);
                    }
                    // 只保留允许输出的字段
                    $allowFields = $userAuth->getAllowFields();
                    $userInfo = array_intersect_key($userData, array_flip($allowFields));
                    // 添加 token 和 refresh_token
                    $userInfo['token'] = $userAuth->getToken();
                    $userInfo['refresh_token'] = $userAuth->getRefreshToken();
                } else {
                    // 如果查询失败，使用原来的方法
                    $userInfo = $userAuth->getUserInfo();
                }
            } else {
                $userInfo = $userAuth->getUserInfo();
            }
            
            // 构建响应数据，格式与 /api/account/profile 接口一致
            // 注意：在 worker 环境中，get_account_verification_type() 可能不可用，使用空数组
            $accountVerificationType = [];
            if (function_exists('get_account_verification_type')) {
                $accountVerificationType = get_account_verification_type();
            }
            
            $responseData = [
                'accountVerificationType' => $accountVerificationType,
                'userInfo' => $userInfo,
            ];
            
            // 添加调试日志
            \think\facade\Log::info('查询用户信息返回:', [
                'userId' => $userAuth->id,
                'money' => $userInfo['money'] ?? 'N/A',
                'userInfo' => $userInfo,
            ]);

            // 发送成功响应
            $this->app->send('profile-success', $responseData);
        } catch (Throwable $e) {
            \think\facade\Log::error('查询用户信息失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
            $this->app->send('profile-error', [
                'message' => '查询用户信息失败：' . $e->getMessage(),
                'code' => 500,
            ]);
        }
    }

    /**
     * 处理上分/下分申请
     * 
     * @param string $originalMessage 原始消息文本
     * @param string $typeText 类型文本（"上分"或"下分"）
     * @param string $moneyText 金额文本
     * @throws Throwable
     */
    protected function handleUpperlowerRequest(string $originalMessage, string $typeText, string $moneyText): void
    {
        try {
            // 验证用户身份
            $userId = null;
            try {
                $uid = Gateway::getUidByClientId($this->app->clientId);
                if ($uid) {
                    $uidParts = explode('|', $uid);
                    $userId = $uidParts[0] ?? null;
                }
            } catch (\Exception $e) {
                // 如果获取失败，继续使用token验证
            }
            
            $token = null;
            $userAuth = null;
            if (!$userId) {
                $token = $this->app->message['token'] ?? '';
                if (empty($token)) {
                    $token = $this->app->request->get('ba_user_token', '') ?: 
                             $this->app->request->get('token', '');
                }
                if ($token) {
                    $userAuth = UserAuth::instance();
                    $userAuth->init($token);
                    if ($userAuth->isLogin()) {
                        $userId = $userAuth->id;
                    }
                }
            } else {
                $token = $this->app->message['token'] ?? '';
                if (empty($token)) {
                    $token = $this->app->request->get('ba_user_token', '') ?: 
                             $this->app->request->get('token', '');
                }
                if ($token) {
                    $userAuth = UserAuth::instance();
                    $userAuth->init($token);
                }
            }

            if (!$userId || !$userAuth || !$userAuth->isLogin()) {
                $this->app->send('error', [
                    'message' => '请先登录',
                    'code' => 401,
                ]);
                return;
            }

            // 解析金额
            $money = floatval($moneyText);
            if ($money <= 0) {
                $this->app->send('error', [
                    'message' => '金额必须大于0',
                    'code' => 400,
                ]);
                return;
            }

            // 确定类型：1=上分，2=下分（支持：上分/上=上分，下分/下=下分）
            $type = ($typeText === '上分' || $typeText === '上') ? '1' : '2';

            // 创建上下分申请记录（待审核状态）
            $upperlower = new Upperlower();
            $upperlower->user_id = $userId;
            $upperlower->type = $type;
            $upperlower->money = $money;
            $upperlower->status = '0'; // 待审核
            $upperlower->save();

            // 更新用户余额（上分=加钱，下分=减钱）
            $userModel = \app\common\model\User::find($userId);
            if ($userModel) {
                // 暂不更新余额，待审核时更新
            }

            // 获取用户信息
            $userModel = $userModel ?? \app\common\model\User::find($userId);
            $userInfo = [
                'id' => $userModel->id ?? 0,
                'username' => $userModel->username ?? '',
                'nickname' => $userModel->nickname ?? $userModel->username ?? '用户',
                'avatar' => $userModel->avatar ?? '',
            ];

            // 获取群组ID
            $groupId = $this->app->message['groupId'] ?? '22';

            // 构建发送者信息
            $senderData = [
                'id' => $userInfo['id'],
                'username' => $userInfo['username'],
                'nickname' => $userInfo['nickname'],
                'avatar' => $userInfo['avatar'] ?? '',
                'name' => $userInfo['nickname'],
                'member_id' => $userInfo['id'],
                'group_id' => $groupId,
            ];

            // 构建用户发送的消息数据（保存原始消息）
            $userMessageData = [
                'message_id' => ChatMessage::generateMessageId(),
                'group_id' => $groupId,
                'sender_id' => (string)$userInfo['id'],
                'sender_type' => 'user',
                'type' => 'text',
                'payload' => [
                    'text' => $originalMessage
                ],
                'sender_data' => $senderData,
                'status' => 'success',
                'recalled' => '0',
                'is_hide' => '0',
                'timestamp' => (int)(microtime(true) * 1000),
                'extra_data' => [
                    'upperlower_application' => true,
                    'upperlower_id' => $upperlower->id,
                    'type' => $type,
                    'money' => $money,
                ]
            ];

            // 保存用户消息到数据库
            ChatMessage::saveMessage($userMessageData);

            // 广播用户消息
            $userBroadcastData = [
                'type' => 'text',
                'data' => [
                    'messageId' => $userMessageData['message_id'],
                    'groupId' => $groupId,
                    'senderId' => (string)$userInfo['id'],
                    'senderData' => $senderData,
                    'type' => 'text',
                    'payload' => $userMessageData['payload'],
                    'timestamp' => $userMessageData['timestamp'],
                    'recalled' => false,
                    'status' => 'success',
                    'isHide' => 0,
                ],
                'path' => 'worker/Game/bet',
                'time' => time(),
            ];
            Gateway::sendToAll(json_encode($userBroadcastData, JSON_UNESCAPED_UNICODE));

            // 获取机器人管理员信息（用于回复消息）
            $robotAdminUser = \app\common\model\User::find(1);
            $adminSenderData = [
                'id' => 1,
                'username' => $robotAdminUser->username ?? 'admin',
                'nickname' => $robotAdminUser->nickname ?? '机器人',
                'avatar' => $robotAdminUser->avatar ?? '',
                'name' => $robotAdminUser->nickname ?? '机器人',
                'member_id' => 1,
                'group_id' => $groupId,
            ];

            // 获取更新后的用户余额
            $currentBalance = floatval($userModel->balance ?? 0);
            
            // 构建机器人回复消息（待审核）
            $replyText = "{$typeText}{$money}待审核";
            
            $replyMessageData = [
                'message_id' => ChatMessage::generateMessageId(),
                'group_id' => $groupId,
                'sender_id' => 'admin_1',
                'sender_type' => 'admin',
                'type' => 'text_quote',
                'payload' => [
                    'text' => $replyText,
                    'quoteSource' => [
                        'messageId' => $userMessageData['message_id'],
                        'groupId' => $groupId,
                        'senderId' => (string)$userInfo['id'],
                        'senderData' => $senderData,
                        'type' => 'text',
                        'payload' => $userMessageData['payload'],
                        'timestamp' => $userMessageData['timestamp'],
                        'recalled' => false,
                        'status' => 'success',
                        'isHide' => 0,
                    ],
                ],
                'sender_data' => $adminSenderData,
                'status' => 'success',
                'recalled' => '0',
                'is_hide' => '0',
                'timestamp' => (int)(microtime(true) * 1000),
                'extra_data' => [
                    'upperlower_reply' => true,
                    'upperlower_id' => $upperlower->id,
                    'status' => 'approved',
                    'current_balance' => $currentBalance,
                ]
            ];

            // 保存机器人回复消息到数据库
            ChatMessage::saveMessage($replyMessageData);

            // 广播机器人回复消息到所有在线用户
            $replyBroadcastData = [
                'type' => 'bet-reply',
                'data' => [
                    'messageId' => $replyMessageData['message_id'],
                    'groupId' => $groupId,
                    'senderId' => $replyMessageData['sender_id'],
                    'senderData' => $adminSenderData,
                    'type' => 'text_quote',
                    'payload' => $replyMessageData['payload'],
                    'timestamp' => $replyMessageData['timestamp'],
                    'recalled' => false,
                    'status' => 'success',
                    'isHide' => 0,
                ],
                'path' => 'worker/Game/bet',
                'time' => time(),
                'userBalance' => $currentBalance,
            ];
            Gateway::sendToAll(json_encode($replyBroadcastData, JSON_UNESCAPED_UNICODE));

            // 发送成功响应
            $this->app->send('upperlower-success', [
                'message' => '申请提交成功',
                'code' => 200,
                'upperlowerId' => $upperlower->id,
            ]);

        } catch (Throwable $e) {
            \think\facade\Log::error('处理上下分申请失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
            $this->app->send('error', [
                'message' => '申请提交失败：' . $e->getMessage(),
                'code' => 500,
            ]);
        }
    }

    /**
     * 发送上下分通知给用户的上级和超管
     * @param int $userId 用户ID
     * @param string $type 上下分类型（1=上分，2=下分）
     * @param float $money 金额
     * @param int $upperlowerId 上下分申请ID
     * @return void
     */
    protected function sendUpperlowerNotification(int $userId, string $type, float $money, int $upperlowerId): void
    {
        try {
            // 检查是否已发送过通知（使用缓存）
            $cacheKey = "upperlower_notification_{$upperlowerId}";
            if (Cache::has($cacheKey)) {
                \think\facade\Log::info("上下分通知已发送过，ID：{$upperlowerId}，跳过重复发送");
                return;
            }

            // 获取用户信息
            $user = \app\admin\model\User::find($userId);
            if (!$user) {
                \think\facade\Log::warning("发送上下分通知失败：用户不存在，ID：{$userId}");
                return;
            }

            $typeText = $type === '1' ? '上分' : '下分';
            $content = "用户 {$user->username}(ID:{$user->id}) 申请{$typeText}，金额：{$money}元";

            // 获取需要发送通知的管理员ID列表
            $adminIds = [];

            // 如果有上级，添加上级ID
            if (!empty($user->admin_id) && $user->admin_id > 0) {
                $adminIds[] = (int)$user->admin_id;
            }

            // 添加超管ID（id=1），避免重复
            if (!in_array(1, $adminIds)) {
                $adminIds[] = 1;
            }

            // 发送通知给指定的管理员
            $notificationLib = new \modules\notification\library\NotificationAdmin();
            foreach ($adminIds as $adminId) {
                try {
                    \modules\notification\library\NotificationAdmin::send($adminId, $content);
                    \think\facade\Log::info("上下分通知已发送，管理员ID：{$adminId}，上下分ID：{$upperlowerId}");
                } catch (\Exception $e) {
                    \think\facade\Log::error("发送上下分通知失败，管理员ID：{$adminId}，错误：" . $e->getMessage());
                }
            }

            // 标记通知已发送（缓存24小时）
            Cache::set($cacheKey, true, 86400);

        } catch (\Exception $e) {
            \think\facade\Log::error("处理上下分通知异常：" . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }

    /**
     * 格式化投注消息，添加投注类型标记和统计信息
     * 例如：
     * - 特肖：-鼠-（特肖）各肖100总金额：100
     * - 特肖多个：-鼠,龙-（特肖）各肖100总金额：200
     * - 六肖：-鼠牛虎兔龙蛇-（六肖）各肖100总金额：600
     * 
     * @param string $message 投注消息内容（如鼠100、鼠-龙100等）
     * @param string $playType 玩法类型（如six_texiao、six_liuxiao等）
     * @param float $totalAmount 总金额
     * @return string 格式化后的投注消息
     */
     protected function formatBetMessageWithType(string $message, string $playType, float $totalAmount): string
    {
        if (empty($message) || empty($playType)) {
            return $message;
        }

        // 生肖列表
        $zodiacs = ['鼠', '牛', '虎', '兔', '龙', '蛇', '马', '羊', '猴', '鸡', '狗', '猪'];

        // 检查是否包含生肖
        $containsZodiac = false;
        $zodiacCount = 0;
        foreach ($zodiacs as $zodiac) {
            $count = substr_count($message, $zodiac);
            if ($count > 0) {
                $containsZodiac = true;
                $zodiacCount += $count;
            }
        }

        // 分离内容部分和金额部分（通用正则，适用所有投注类型）
        if (!preg_match('/^(.+?)(\d+(?:\.\d+)?)$/', $message, $matches)) {
            return $message;
        }

        $itemsStr = $matches[1]; // 投注项部分（如鼠、红-蓝、大-小等）
        $amount = $matches[2];   // 金额部分

        // 处理颜色投注（红蓝、大-小、单双等）
        // 标准化颜色顺序：红蓝、大小、单双等
        $standardizedItems = $this->standardizeBetItems($itemsStr);
        
        // 处理生肖投注
        if ($containsZodiac) {
            // 判断投注类型
            if ($playType === 'six_liuxiao' && $zodiacCount === 6) {
                // 六肖投注：保持原样，不添加类型标记
                return $standardizedItems;
            } elseif ($playType === 'six_texiao') {
                // 特肖投注（1肖到12肖，但不是恰好6个）：改为 -{生肖}-各{金额}投注成功，总金额：{总金额}元
                return "-{$standardizedItems}-各{$amount}投注成功，总金额：{$totalAmount}元";
            }
            // 其他包含生肖的类型直接返回原消息
            return $standardizedItems;
        }

        // 处理特码投注（使用逗号分隔，不添加-号）
        if ($playType === 'six_tm') {
            // 特码格式：保持原样，用逗号识别，不添加-号
            return $standardizedItems;
        }

        // 处理不含生肖的其他投注类型（波色、两面等）
        // 格式：-{投注项}-各{金额}投注成功，总金额：{总金额}元
        return "-{$standardizedItems}-各{$amount}投注成功，总金额：{$totalAmount}元";
    }

    /**
     * 标准化投注项顺序（主要用于颜色投注）
     * 例如：蓝红 -> 红蓝，大-小 -> 大小
     * 
     * @param string $items 投注项字符串
     * @return string 标准化后的投注项
     */
    protected function standardizeBetItems(string $items): string
    {
        if (empty($items)) {
            return $items;
        }

        // 定义标准顺序
        $orderMap = [
            '红' => 1,
            '蓝' => 2,
            '绿' => 3,
            '大' => 4,
            '小' => 5,
            '单' => 6,
            '双' => 7,
        ];

        // 处理用分隔符连接的项目（如：红蓝、大-小、红-蓝-绿等）
        $separators = ['-', '/'];
        $itemArray = [];
        
        // 尝试用不同的分隔符分割
        foreach ($separators as $sep) {
            if (strpos($items, $sep) !== false) {
                $itemArray = explode($sep, $items);
                break;
            }
        }
        
        // 如果没有找到分隔符，返回原样
        if (empty($itemArray)) {
            return $items;
        }

        // 根据标准顺序排序
        usort($itemArray, function($a, $b) use ($orderMap) {
            $orderA = $orderMap[$a] ?? 999;
            $orderB = $orderMap[$b] ?? 999;
            return $orderA - $orderB;
        });

        // 用原分隔符连接
        $separator = strpos($items, '-') !== false ? '-' : '/';
        return implode($separator, $itemArray);
    }

    /**
     * 格式化投注内容，添加生肖数统计
     * 例如：鼠牛100 → 鼠牛（两肖）100，鼠牛虎兔龙蛇100 → 鼠牛虎兔龙蛇（六肖）100
     * 
     * @param string $betContent 投注内容
     * @return string 格式化后的投注内容
     */
    protected function formatBetContentWithZodiacCount(string $betContent): string
    {
        if (empty($betContent)) {
            return $betContent;
        }

        // 生肖列表
        $zodiacs = ['鼠', '牛', '虎', '兔', '龙', '蛇', '马', '羊', '猴', '鸡', '狗', '猪'];
        
        // 从投注内容中提取生肖和金额
        // 支持多种格式：鼠牛虎100、鼠-牛-虎100、1-2-3100、大-双100等
        
        // 先尝试分离内容和金额
        if (!preg_match('/^(.+?)(\d+)$/', $betContent, $matches)) {
            return $betContent; // 无法识别格式，返回原内容
        }
        
        $itemsStr = $matches[1]; // 生肖或选项部分
        $amount = $matches[2];   // 金额部分
        
        // 统计生肖个数
        $zodiacCount = 0;
        foreach ($zodiacs as $zodiac) {
            $zodiacCount += substr_count($itemsStr, $zodiac);
        }
        
         // 如果找到了生肖，格式化为带生肖数的格式
        if ($zodiacCount > 0) {
            // 生肖数量对应的中文表示
            $zodiacCountText = ['', '一肖', '两肖', '三肖', '四肖', '五肖', '六肖', '七肖', '八肖', '九肖', '十肖', '十一肖', '十二肖'];
            $countText = $zodiacCountText[$zodiacCount] ?? "{$zodiacCount}肖";
            
            return "{$itemsStr}（{$countText}）{$amount}";
        }
        
        // 如果没有生肖，检查是否是其他投注类型（两面、特码等），直接返回
        return $betContent;
    }
}

