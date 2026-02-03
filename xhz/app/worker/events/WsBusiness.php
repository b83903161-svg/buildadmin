<?php

namespace app\worker\events;

use think\facade\Db;
use think\facade\App;
use think\facade\Config;
use Workerman\Timer;
use app\worker\library\Monitor;
use GatewayWorker\BusinessWorker;
use app\worker\library\WorkerWsApp;
use app\admin\library\module\Server;
use app\common\library\LotteryHelper;
use app\common\library\RedisHelper;
use think\db\exception\PDOException;

/**
 * ws的业务(Business)进程回调类
 */
class WsBusiness
{
    /**
     * 文件监听配置
     */
    protected static array $monitorConfig = [];

    /**
     * 初始 $_SERVER 数据
     */
    protected static array $serverData;

    protected static ?\think\Db $db = null;

    protected static BusinessWorker $worker;
    
    /**
     * 机器人投注定时器状态（用于检测配置变化）
     * @var array ['key1' => timer_id, 'key2' => timer_id, ...]
     */
    protected static array $robotBetTimers = [];
    
    /**
     * 上次检查的机器人投注配置状态
     * @var array ['robot_auto_bet' => bool, 'robot_auto_bet_type' => array]
     */
    protected static array $lastRobotBetConfig = [];

    /**
     * Worker子进程启动时的回调函数，每个子进程启动时都会执行。
     */
    public static function onWorkerStart(BusinessWorker $worker): void
    {
        self::$worker = $worker;
        if (!self::$monitorConfig) {
            self::$monitorConfig = Config::get('worker_monitor');
        }

        if (!self::$db) {
            try {
                Db::execute("SELECT 1");
                $app      = App::getInstance();
                self::$db = $app->db;
            } catch (PDOException) {
            }
        }

        if (0 == $worker->id) {
            echo "\n[Worker 0] 启动，开始初始化定时器\n";
            error_log('Worker 0 启动，开始初始化定时器');
            new Monitor(self::$monitorConfig);
            
            // 启动封盘定时器：每秒检查一次需要封盘的期号
            Timer::add(1, function () {
                try {
                    $closedLotteryIds = LotteryHelper::checkAndCloseBetting();
                    if (!empty($closedLotteryIds)) {
                        // 在 Workerman 环境中，使用 error_log 记录日志，避免 ThinkPHP Log 未初始化的问题
                        error_log("定时器封盘：本次封盘了 " . count($closedLotteryIds) . " 个期号，ID：" . implode(',', $closedLotteryIds));
                        
                        // 广播封盘消息（使用和手动封盘完全相同的格式）
                        if (class_exists('GatewayWorker\Lib\Gateway')) {
                            $lotteryModel = new \app\common\model\Lottery();
                            
                            // 获取管理员id为1的基本信息
                            $userInfo = null;
                            try {
                                $adminModel = new \app\admin\model\Admin();
                                $admin = $adminModel->find(1);
                                if ($admin) {
                                    // 使用 getData() 获取原始数据，避免触发访问器（在 Workerman 环境中访问器可能有问题）
                                    $adminData = $admin->getData();
                                    $avatar = $adminData['avatar'] ?? '';
                                    // 在 Workerman 环境中，直接返回原始头像值，不进行 URL 处理
                                    // 前端可以根据需要自行处理头像 URL
                                    
                                    $userInfo = [
                                        'type' => 'admin',
                                        'id' => $adminData['id'] ?? 0,
                                        'username' => $adminData['username'] ?? '',
                                        'nickname' => $adminData['nickname'] ?? '',
                                        'avatar' => $avatar, // 原始头像值，前端自行处理
                                    ];
                                }
                            } catch (\Exception $e) {
                                error_log('获取管理员信息失败：' . $e->getMessage());
                            }
                            
                            foreach ($closedLotteryIds as $lotteryId) {
                                try {
                                    $lottery = $lotteryModel->with('games')->find($lotteryId);
                                    if ($lottery) {
                                        // 使用和手动封盘完全相同的消息格式（参考 broadcastLotteryStatus 方法）
                                        $messageData = [
                                            'type' => 'lottery-status',
                                            'data' => [
                                                'lottery' => $lottery->toArray(),
                                                'action' => '封盘',
                                                'time' => date('Y-m-d H:i:s'),
                                            ],
                                            'path' => 'worker/Game/lotteryStatus',
                                            'time' => time(),
                                        ];
                                        
                                        // 添加管理员信息（使用 user 键，包含 type 字段）
                                        if ($userInfo) {
                                            $messageData['data']['user'] = $userInfo;
                                        }
                                        
                                        // 添加封盘相关的额外数据（和手动封盘时传入的 extraData 格式一致）
                                        $messageData['data'] = array_merge($messageData['data'], [
                                            'issue' => $lottery->issue,
                                            'closeTime' => $lottery->status2_time, // 封盘时间（格式：Y-m-d H:i:s）
                                            'delay' => 0, // 定时器封盘，delay为0
                                        ]);
                                        
                                        $message = json_encode($messageData);
                                        \GatewayWorker\Lib\Gateway::sendToAll($message);
                                        error_log("定时器封盘广播成功：期号 {$lottery->issue}，封盘时间：{$lottery->status2_time}");
                                        
                                        // 保存消息到数据库
                                        try {
                                            // 构建消息文本
                                            $messageText = "第{$lottery->issue}期已封盘";
                                            
                                            // 构建发送者信息
                                            $senderData = [
                                                'name' => $userInfo['nickname'] ?? $userInfo['username'] ?? '管理员',
                                                'avatar' => $userInfo['avatar'] ?? '',
                                                'id' => $userInfo['id'] ?? 0,
                                                'username' => $userInfo['username'] ?? '',
                                                'nickname' => $userInfo['nickname'] ?? '',
                                                'type' => $userInfo['type'] ?? 'admin'
                                            ];
                                            
                                            // 获取封盘的图片配置
                                            $imageUrl = get_sys_config('close_img');
                                            
                                            // 如果配置了图片且图片地址不为空，发送图片消息
                                            if (!empty($imageUrl)) {
                                                // 构建图片消息的 payload
                                                $imagePayload = [
                                                    'contentType' => 'image/jpg',
                                                    'name' => 'close-issue.jpg',
                                                    'size' => 0,
                                                    'url' => $imageUrl,
                                                    'width' => 0,
                                                    'height' => 0,
                                                    'thumbnail' => $imageUrl
                                                ];
                                                
                                                // 构建图片消息数据
                                                $saveMessageData = [
                                                    'message_id' => \app\common\model\ChatMessage::generateMessageId(),
                                                    'group_id' => '22', // 默认群组ID
                                                    'sender_id' => 'admin_' . ($userInfo['id'] ?? 1),
                                                    'sender_type' => 'admin',
                                                    'type' => 'image',
                                                    'payload' => $imagePayload,
                                                    'sender_data' => $senderData,
                                                    'lottery_id' => $lottery->id,
                                                    'games_id' => $lottery->games_id ?? null,
                                                    'status' => 'success',
                                                    'recalled' => '0', // enum('0','1') 需要字符串
                                                    'is_hide' => '0', // enum('0','1') 需要字符串
                                                    'timestamp' => (int)(microtime(true) * 1000), // 毫秒级时间戳
                                                    'extra_data' => [
                                                        'action' => '封盘',
                                                        'issue' => $lottery->issue,
                                                        'closeTime' => $lottery->status2_time,
                                                        'delay' => 0,
                                                        'auto_close' => true // 标记为自动封盘
                                                    ]
                                                ];
                                                
                                                // 保存图片消息到数据库
                                                $savedImageMessage = \app\common\model\ChatMessage::saveMessage($saveMessageData);
                                                error_log("定时器封盘图片消息已保存到数据库：期号 {$lottery->issue}，图片地址：{$imageUrl}");
                                                
                                                // 通过WebSocket推送图片消息到前端
                                                if ($savedImageMessage && class_exists('GatewayWorker\Lib\Gateway')) {
                                                    try {
                                                        $broadcastData = [
                                                            'type' => 'text',
                                                            'data' => [
                                                                'messageId' => $saveMessageData['message_id'],
                                                                'groupId' => $saveMessageData['group_id'],
                                                                'senderId' => $saveMessageData['sender_id'],
                                                                'senderData' => $senderData,
                                                                'type' => 'image',
                                                                'payload' => $imagePayload,
                                                                'timestamp' => $saveMessageData['timestamp'],
                                                                'recalled' => false,
                                                                'status' => 'success',
                                                                'isHide' => 0,
                                                            ],
                                                            'path' => 'worker/Game/chatMessage',
                                                            'time' => time(),
                                                        ];
                                                        \GatewayWorker\Lib\Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                                                        error_log("定时器封盘图片消息已通过WebSocket推送：期号 {$lottery->issue}");
                                                    } catch (\Exception $e) {
                                                        error_log("推送定时器封盘图片消息失败：期号 {$lottery->issue}，" . $e->getMessage());
                                                    }
                                                }
                                            } else {
                                                // 没有配置图片，发送文字消息
                                            // 构建 payload
                                            $payload = [
                                                'text' => $messageText
                                            ];
                                            
                                            // 构建消息数据
                                            $saveMessageData = [
                                                'message_id' => \app\common\model\ChatMessage::generateMessageId(),
                                                'group_id' => '22', // 默认群组ID
                                                'sender_id' => 'admin_' . ($userInfo['id'] ?? 1),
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
                                                'extra_data' => [
                                                    'action' => '封盘',
                                                    'issue' => $lottery->issue,
                                                    'closeTime' => $lottery->status2_time,
                                                    'delay' => 0,
                                                    'auto_close' => true // 标记为自动封盘
                                                ]
                                            ];
                                            
                                            // 保存到数据库
                                                $savedMessage = \app\common\model\ChatMessage::saveMessage($saveMessageData);
                                            error_log("定时器封盘消息已保存到数据库：期号 {$lottery->issue}");
                                                
                                                // 通过WebSocket推送文字消息到前端
                                                if ($savedMessage && class_exists('GatewayWorker\Lib\Gateway')) {
                                                    try {
                                                        $broadcastData = [
                                                            'type' => 'text',
                                                            'data' => [
                                                                'messageId' => $saveMessageData['message_id'],
                                                                'groupId' => $saveMessageData['group_id'],
                                                                'senderId' => $saveMessageData['sender_id'],
                                                                'senderData' => $senderData,
                                                                'type' => $saveMessageData['type'],
                                                                'payload' => $payload,
                                                                'timestamp' => $saveMessageData['timestamp'],
                                                                'recalled' => false,
                                                                'status' => 'success',
                                                                'isHide' => 0,
                                                            ],
                                                            'path' => 'worker/Game/chatMessage',
                                                            'time' => time(),
                                                        ];
                                                        \GatewayWorker\Lib\Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                                                        error_log("定时器封盘消息已通过WebSocket推送：期号 {$lottery->issue}");
                                                    } catch (\Exception $e) {
                                                        error_log("推送定时器封盘消息失败：期号 {$lottery->issue}，" . $e->getMessage());
                                                    }
                                                }
                                            }
                                        } catch (\Exception $saveException) {
                                            // 保存失败不影响广播
                                            error_log("定时器封盘消息保存失败：期号ID {$lotteryId}，" . $saveException->getMessage());
                                        }
                                        
                                        // 封盘后，如果配置了 stop_data，查询并广播本期投注数据
                                        // 确保在close_img广播之后发送（延迟100ms）
                                        try {
                                            $stopData = get_sys_config('stop_data');
                                            // 检查配置是否为真（简化判断逻辑）
                                            $shouldBroadcast = $stopData;
                                            // print_r("yanshi===========");
                                            // print_r($shouldBroadcast);
                                            // print_r("yanshi===========end");
                                            if ($shouldBroadcast) {
                                                // 等待close_img广播完成后再发送本局数据（延迟100ms）
                                                // usleep(100000);
                                                self::broadcastLotteryBettingData($lotteryId, $userInfo);
                                            }
                                        } catch (\Exception $e) {
                                            // 广播投注数据失败不影响封盘成功
                                            error_log("广播本期投注数据失败：期号ID {$lotteryId}，" . $e->getMessage());
                                        }
                                    }
                                } catch (\Exception $e) {
                                    error_log("定时器封盘广播失败：期号ID {$lotteryId}，" . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
                                }
                            }
                        }
                    }
                } catch (\Exception $e) {
                    error_log('定时器封盘异常：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
                }
            });
            
            echo "[Worker 0] 封盘定时器已启动，每秒检查一次需要封盘的期号\n";
            error_log('封盘定时器已启动，每秒检查一次需要封盘的期号');
            
            // 启动聊天记录清理定时器：每30秒检查一次需要清理的聊天记录
            Timer::add(30, function () {
                try {
                    // 获取系统配置：保存聊天记录的天数
                    $saveChatRecordTime = get_sys_config('save_chat_record_time');
                    $days = 7; // 默认7天
                    
                    if (is_array($saveChatRecordTime)) {
                        foreach ($saveChatRecordTime as $item) {
                            if (isset($item['key']) && isset($item['value']) && $item['key'] === 'save_chat_record_time') {
                                $days = intval($item['value']);
                                break;
                            }
                        }
                    } elseif (is_numeric($saveChatRecordTime)) {
                        $days = intval($saveChatRecordTime);
                    }
                    
                    // 如果天数无效，使用默认值7
                    if ($days <= 0) {
                        $days = 7;
                    }
                    
                    // 计算删除的时间点（当前时间减去指定天数）
                    $deleteBeforeTimestamp = time() - ($days * 86400); // 86400秒 = 1天
                    
                    // 删除指定天数前的聊天记录
                    $deletedCount = Db::name('chat_messages')
                        ->where('create_time', '<', $deleteBeforeTimestamp)
                        ->delete();
                    
                    if ($deletedCount > 0) {
                        error_log("聊天记录清理定时器：删除了 {$deletedCount} 条 {$days} 天前的聊天记录（删除时间点：" . date('Y-m-d H:i:s', $deleteBeforeTimestamp) . "）");
                    }
                } catch (\Exception $e) {
                    error_log('聊天记录清理定时器异常：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
                }
            });
            echo "[Worker 0] 聊天记录清理定时器已启动，每30秒检查一次需要清理的聊天记录\n";
            error_log('聊天记录清理定时器已启动，每30秒检查一次需要清理的聊天记录');
            
            // 启动机器人自动投注定时器
            echo "[Worker 0] 准备启动机器人投注定时器...\n";
            error_log('准备启动机器人投注定时器...');
            self::startRobotBetTimers();
            echo "[Worker 0] 机器人投注定时器启动方法调用完成\n";
            error_log('机器人投注定时器启动方法调用完成');
            
            // 启动机器人投注配置监控定时器：每5秒检查一次配置变化
            Timer::add(5, function () {
                try {
                    self::checkAndUpdateRobotBetTimers();
                } catch (\Exception $e) {
                    error_log('机器人投注配置监控异常：' . $e->getMessage());
                }
            });
            echo "[Worker 0] 机器人投注配置监控定时器已启动，每5秒检查一次配置变化\n";
            error_log('机器人投注配置监控定时器已启动，每5秒检查一次配置变化');
        } elseif (1 == $worker->id) {
            // Worker 1 专门处理结算任务
            echo "\n[Worker 1] 启动，开始初始化结算定时器\n";
            error_log('Worker 1 启动，开始初始化结算定时器');
            
            // 启动时处理历史未结算订单
            try {
                self::processUnsettledOrders();
            } catch (\Exception $e) {
                error_log('Worker 1 启动时处理未结算订单失败：' . $e->getMessage());
            }
            
            // 启动结算处理定时器：每秒检查一次Redis中的结算队列和未结算订单
            Timer::add(1, function () {
                try {
                    // 先尝试连接Redis（确保连接正常）
                    try {
                        $redis = RedisHelper::getInstance();
                        // 测试连接
                        $redis->ping();
                    } catch (\Exception $redisException) {
                        error_log("结算定时器：Redis连接失败：" . $redisException->getMessage());
                        return;
                    }
                    
                    // 1. 优先处理Redis队列中的结算任务
                    $exists = RedisHelper::exists('lottery_settlement_queue');
                    if ($exists) {
                        // 从Redis读取结算队列
                        $lotteryId = RedisHelper::get('lottery_settlement_queue');
                        
                        // 如果获取成功且不为空，处理结算任务
                        if ($lotteryId !== false && $lotteryId !== null && $lotteryId !== '') {
                            error_log("结算定时器：检测到结算任务，期号ID：{$lotteryId}");
                            
                            try {
                                // 获取期号信息
                                $lotteryModel = new \app\common\model\Lottery();
                                $lottery = $lotteryModel->find($lotteryId);
                                
                                if ($lottery && $lottery->status == '4') {
                                    // 执行结算
                                    error_log("结算定时器：开始执行结算，期号ID：{$lotteryId}，期号：{$lottery->issue}");
                                    LotteryHelper::settleOrders($lottery);
                                    error_log("结算定时器：期号ID {$lotteryId} 结算完成");
                                    
                                    // 结算完成后，清除Redis键值
                                    $deleteResult = RedisHelper::delete('lottery_settlement_queue');
                                    if ($deleteResult) {
                                        error_log("结算定时器：已清除Redis结算队列");
                                    } else {
                                        error_log("结算定时器：清除Redis结算队列失败");
                                    }
                                } else {
                                    // 期号不存在或状态不正确，清除Redis键值
                                    error_log("结算定时器：期号ID {$lotteryId} 不存在或状态不正确（status=" . ($lottery ? $lottery->status : 'null') . "），清除队列");
                                    RedisHelper::delete('lottery_settlement_queue');
                                }
                            } catch (\Exception $e) {
                                error_log("结算定时器：处理结算任务失败，期号ID {$lotteryId}，错误：" . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
                                // 发生异常时，清除Redis键值，避免重复处理
                                try {
                                    RedisHelper::delete('lottery_settlement_queue');
                                } catch (\Exception $deleteException) {
                                    error_log("结算定时器：清除Redis键值失败：" . $deleteException->getMessage());
                                }
                            }
                            // 处理完Redis队列任务后返回，避免同时处理未结算订单
                            return;
                        }
                    }
                    
                    // 2. 处理未结算订单（每10秒检查一次，避免频繁查询）
                    static $lastUnsettledCheck = 0;
                    $currentTime = time();
                    if ($currentTime - $lastUnsettledCheck >= 10) {
                        $lastUnsettledCheck = $currentTime;
                        self::processUnsettledOrders();
                    }
                } catch (\Exception $e) {
                    error_log('结算定时器异常：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
                }
            });
            echo "[Worker 1] 结算处理定时器已启动，每秒检查一次Redis结算队列\n";
            error_log('结算处理定时器已启动，每秒检查一次Redis结算队列');
        } else {
            echo "[Worker {$worker->id}] 跳过定时器初始化\n";
            error_log('Worker ID: ' . $worker->id . '，跳过定时器初始化');
        }

        self::callModuleEvent('onWorkerStart', [
            'worker' => $worker,
        ]);
    }

    /**
     * 启动机器人自动投注定时器
     */
    protected static function startRobotBetTimers(): void
    {
        echo "\n=== 开始启动机器人投注定时器 ===\n";
        error_log('=== 开始启动机器人投注定时器 ===');
        try {
            // 确保 ThinkPHP 应用已初始化（用于 get_sys_config）
            echo "[机器人投注] 检查数据库连接...\n";
            error_log('检查数据库连接...');
            if (!self::$db) {
                try {
                    Db::execute("SELECT 1");
                    $app      = App::getInstance();
                    self::$db = $app->db;
                    echo "[机器人投注] 数据库连接成功\n";
                    error_log('数据库连接成功');
                } catch (PDOException $e) {
                    echo "[机器人投注] 数据库连接错误: " . $e->getMessage() . "\n";
                    error_log('机器人投注定时器初始化失败 - 数据库连接错误: ' . $e->getMessage());
                    return;
                }
            } else {
                echo "[机器人投注] 数据库连接已存在\n";
                error_log('数据库连接已存在');
            }
            
            // 检查机器人投注是否启用
            echo "[机器人投注] 获取 robot_auto_bet 配置...\n";
            error_log('获取 robot_auto_bet 配置...');
            $robotAutoBet = get_sys_config('robot_auto_bet');
            echo "[机器人投注] robot_auto_bet = ";
            print_r($robotAutoBet);
            echo "\n";
            error_log('机器人投注定时器初始化 - robot_auto_bet: ' . var_export($robotAutoBet, true));
            
            if (!$robotAutoBet) {
                echo "[机器人投注] 机器人自动投注未启用，跳过定时器启动\n";
                error_log('机器人自动投注未启用，跳过定时器启动');
                return;
            }

            // 获取机器人投注类型配置
            $robotAutoBetType = get_sys_config('robot_auto_bet_type');
            echo "[机器人投注] robot_auto_bet_type = ";
            print_r($robotAutoBetType);
            echo "\n";
            error_log('机器人投注定时器初始化 - robot_auto_bet_type: ' . var_export($robotAutoBetType, true));
            
            // 档位配置（秒）- 使用随机范围，更真实
            $typeIntervals = [
                'key1' => [20, 60],   // 松散：20-60秒随机
                'key2' => [10, 30],   // 普通：10-30秒随机
                'key3' => [5, 15],    // 紧凑：5-15秒随机
                'key4' => [2, 8],     // 狂暴：2-8秒随机
            ];
            
            // 处理配置：如果是字符串（单个值），转换为数组；如果是数组，直接使用
            $enabledTypes = [];
            if (is_string($robotAutoBetType) && !empty($robotAutoBetType)) {
                // 单个值，只启用这个档位
                $enabledTypes = [$robotAutoBetType => []];
                echo "[机器人投注] 配置为字符串格式，启用档位: {$robotAutoBetType}\n";
            } elseif (is_array($robotAutoBetType) && !empty($robotAutoBetType)) {
                // 数组格式，使用所有启用的档位
                $enabledTypes = $robotAutoBetType;
                echo "[机器人投注] 配置为数组格式，启用档位数量: " . count($robotAutoBetType) . "\n";
            } else {
                // 默认启用 key2（普通档位）
                echo "[机器人投注] 配置格式错误，使用默认档位 key2\n";
                error_log('机器人投注类型配置格式错误，使用默认档位 key2');
                $enabledTypes = ['key2' => []];
            }

            // 为每个启用的档位启动定时器
            foreach ($enabledTypes as $key => $config) {
                if (!isset($typeIntervals[$key])) {
                    echo "[机器人投注] 跳过未知档位: {$key}\n";
                    error_log("机器人投注定时器跳过 - 未知档位: {$key}");
                    continue;
                }
                
                // 启动定时器（每个档位独立执行，使用随机间隔）
                // 注意：每次执行时都重新读取配置，实现动态响应配置变化
                $scheduleNext = function () use ($key, &$scheduleNext) {
                    try {
                        // 检查机器人投注是否仍然启用
                        $robotAutoBet = get_sys_config('robot_auto_bet');
                        $openStatus = get_sys_config('open_status');
                        
                        if (!$robotAutoBet || $openStatus == 0) {
                            // 如果配置已禁用，不再继续执行
                            echo "[机器人投注] 档位 {$key} 已禁用，停止定时器\n";
                            error_log("机器人投注定时器停止 - 档位 {$key} 已禁用");
                            return;
                        }
                        
                        // 执行投注
                        \app\worker\library\RobotBet::execute($key);
                    } catch (\Exception $e) {
                        echo "[机器人投注] 定时器异常（{$key}）：" . $e->getMessage() . "\n";
                        error_log("机器人投注定时器异常（{$key}）：" . $e->getMessage());
                    }
                    
                    // 重新读取配置，获取当前档位的间隔范围（动态响应配置变化）
                    $currentTypeIntervals = [
                        'key1' => [20, 60],   // 松散：20-60秒随机
                        'key2' => [10, 30],   // 普通：10-30秒随机
                        'key3' => [5, 15],    // 紧凑：5-15秒随机
                        'key4' => [2, 8],     // 狂暴：2-8秒随机
                    ];
                    
                    // 检查当前档位是否仍然启用
                    $robotAutoBetType = get_sys_config('robot_auto_bet_type');
                    $isEnabled = false;
                    
                    if (is_string($robotAutoBetType) && $robotAutoBetType === $key) {
                        $isEnabled = true;
                    } elseif (is_array($robotAutoBetType) && isset($robotAutoBetType[$key])) {
                        $isEnabled = true;
                    }
                    
                    if (!$isEnabled) {
                        // 如果档位已禁用，不再继续执行
                        echo "[机器人投注] 档位 {$key} 已从配置中移除，停止定时器\n";
                        error_log("机器人投注定时器停止 - 档位 {$key} 已从配置中移除");
                        return;
                    }
                    
                    // 获取当前档位的间隔范围
                    $intervalRange = $currentTypeIntervals[$key] ?? [10, 30];
                    
                    // 计算下次执行时间（随机间隔，使用最新配置）
                    $nextInterval = mt_rand($intervalRange[0], $intervalRange[1]);
                    Timer::add($nextInterval, $scheduleNext, [], false);
                };
                
                // 首次执行（随机延迟启动，避免所有档位同时执行）
                $initialRange = $typeIntervals[$key];
                $firstDelay = mt_rand(1, $initialRange[1]);
                Timer::add($firstDelay, $scheduleNext, [], false);
                
                echo "[机器人投注] 定时器已启动：档位 {$key}，间隔动态读取（当前：{$initialRange[0]}-{$initialRange[1]} 秒随机）\n";
                error_log("机器人投注定时器已启动：档位 {$key}，间隔动态读取（当前：{$initialRange[0]}-{$initialRange[1]} 秒随机）");
            }
            // 保存当前配置状态
            self::$lastRobotBetConfig = [
                'robot_auto_bet' => (bool)$robotAutoBet,
                'robot_auto_bet_type' => $enabledTypes,
            ];
            
            echo "=== 机器人投注定时器启动完成 ===\n\n";
        } catch (\Exception $e) {
            echo "[机器人投注] 启动失败：" . $e->getMessage() . "\n";
            echo "[机器人投注] 堆栈：" . $e->getTraceAsString() . "\n";
            error_log('启动机器人投注定时器失败：' . $e->getMessage());
        }
    }
    
    /**
     * 检查并更新机器人投注定时器（响应配置变化）
     */
    protected static function checkAndUpdateRobotBetTimers(): void
    {
        try {
            // 获取当前配置
            $robotAutoBet = get_sys_config('robot_auto_bet');
            $robotAutoBetType = get_sys_config('robot_auto_bet_type');
            $openStatus = get_sys_config('open_status');
            
            // 处理配置格式
            $enabledTypes = [];
            if (is_string($robotAutoBetType) && !empty($robotAutoBetType)) {
                $enabledTypes = [$robotAutoBetType => []];
            } elseif (is_array($robotAutoBetType) && !empty($robotAutoBetType)) {
                $enabledTypes = $robotAutoBetType;
            }
            
            $currentConfig = [
                'robot_auto_bet' => (bool)$robotAutoBet,
                'robot_auto_bet_type' => $enabledTypes,
            ];
            
            // 检查配置是否变化
            $configChanged = false;
            if (empty(self::$lastRobotBetConfig)) {
                // 首次检查，保存配置并启动定时器
                self::$lastRobotBetConfig = $currentConfig;
                if ($robotAutoBet && $openStatus != 0) {
                    echo "[机器人投注监控] 首次检测到配置启用，启动定时器\n";
                    error_log("机器人投注配置监控：首次检测到配置启用，启动定时器");
                    self::startRobotBetTimers();
                }
                return;
            }
            
            // 比较配置
            if (self::$lastRobotBetConfig['robot_auto_bet'] !== $currentConfig['robot_auto_bet']) {
                $configChanged = true;
                echo "[机器人投注监控] 检测到 robot_auto_bet 配置变化：" . 
                     (self::$lastRobotBetConfig['robot_auto_bet'] ? '开启' : '关闭') . 
                     " -> " . ($currentConfig['robot_auto_bet'] ? '开启' : '关闭') . "\n";
                error_log("机器人投注配置变化：robot_auto_bet " . 
                         (self::$lastRobotBetConfig['robot_auto_bet'] ? '开启' : '关闭') . 
                         " -> " . ($currentConfig['robot_auto_bet'] ? '开启' : '关闭'));
            }
            
            // 比较档位配置
            $oldKeys = array_keys(self::$lastRobotBetConfig['robot_auto_bet_type'] ?? []);
            $newKeys = array_keys($currentConfig['robot_auto_bet_type'] ?? []);
            $addedKeys = array_diff($newKeys, $oldKeys);
            $removedKeys = array_diff($oldKeys, $newKeys);
            
            if (!empty($addedKeys) || !empty($removedKeys)) {
                $configChanged = true;
                if (!empty($addedKeys)) {
                    echo "[机器人投注监控] 检测到新增档位：" . implode(', ', $addedKeys) . "\n";
                    error_log("机器人投注配置变化：新增档位 " . implode(', ', $addedKeys));
                }
                if (!empty($removedKeys)) {
                    echo "[机器人投注监控] 检测到移除档位：" . implode(', ', $removedKeys) . "\n";
                    error_log("机器人投注配置变化：移除档位 " . implode(', ', $removedKeys));
                }
            }
            
            // 如果配置变化，重新启动定时器
            if ($configChanged) {
                if (!$robotAutoBet || $openStatus == 0) {
                    echo "[机器人投注监控] 配置已禁用或游戏关闭\n";
                    error_log("机器人投注配置监控：配置已禁用或游戏关闭");
                    // 定时器会在下次执行时自动停止（因为检查到配置禁用）
                } else {
                    // 配置从关闭变为开启，或者档位变化，重新启动定时器
                    echo "[机器人投注监控] 配置已启用或变化，重新启动定时器\n";
                    error_log("机器人投注配置监控：配置已启用或变化，重新启动定时器");
                    self::startRobotBetTimers();
                }
                
                // 更新配置状态
                self::$lastRobotBetConfig = $currentConfig;
            }
        } catch (\Exception $e) {
            error_log('检查机器人投注配置变化异常：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }

    /**
     * 处理未结算订单
     * 查询所有未结算的订单，根据订单查询期号，处理结算
     */
    protected static function processUnsettledOrders(): void
    {
        try {
            // 获取Redis中已排除的期号ID列表（不存在的期号）
            $excludedLotteryIds = [];
            try {
                $excludedStr = RedisHelper::get('settlement_excluded_lottery_ids');
                if ($excludedStr !== false && $excludedStr !== '') {
                    $excludedLotteryIds = json_decode($excludedStr, true) ?: [];
                }
            } catch (\Exception $e) {
                error_log("获取排除期号列表失败：" . $e->getMessage());
            }
            
            // 查询所有未结算的订单（倒序）
            $ordersModel = new \app\common\model\Orders();
            $unsettledOrders = $ordersModel->where('status', '1') // 等待开奖
                ->where('type', '1') // 未结算
                ->order('id', 'desc') // 倒序查询
                ->limit(100) // 每次处理100条，避免一次性处理太多
                ->select();
            
            if ($unsettledOrders->isEmpty()) {
                return;
            }
            
            error_log("处理未结算订单：找到 " . $unsettledOrders->count() . " 条未结算订单");
            
            $lotteryModel = new \app\common\model\Lottery();
            $processedLotteryIds = []; // 已处理的期号ID，避免重复处理
            
            foreach ($unsettledOrders as $order) {
                $lotteryId = $order->lottery_id;
                
                // 跳过已排除的期号
                if (in_array($lotteryId, $excludedLotteryIds)) {
                    continue;
                }
                
                // 跳过已处理的期号
                if (in_array($lotteryId, $processedLotteryIds)) {
                    continue;
                }
                
                $processedLotteryIds[] = $lotteryId;
                
                try {
                    // 查询期号
                    $lottery = $lotteryModel->find($lotteryId);
                    
                    if (!$lottery) {
                        // 数据库没有这一期，存入Redis排除列表
                        error_log("未结算订单处理：期号ID {$lotteryId} 不存在，加入排除列表");
                        $excludedLotteryIds[] = $lotteryId;
                        // 更新Redis排除列表（最多保存1000个，避免过多）
                        if (count($excludedLotteryIds) > 1000) {
                            $excludedLotteryIds = array_slice($excludedLotteryIds, -1000);
                        }
                        RedisHelper::set('settlement_excluded_lottery_ids', json_encode($excludedLotteryIds), 86400 * 7); // 7天过期
                        continue;
                    }
                    
                    // 如果没开奖，跳过
                    if ($lottery->status != '4') {
                        print_r('机器人状态：');
                        print_r(get_sys_config("robot_auto_bet"));
                        print_r('机器人状态结速');
                        error_log("未结算订单处理：期号ID {$lotteryId}，期号 {$lottery->issue}，状态 {$lottery->status}，未开奖，跳过");
                        continue;
                    }
                    
                    // 如果已开奖，执行结算
                    error_log("未结算订单处理：期号ID {$lotteryId}，期号 {$lottery->issue}，已开奖，开始结算");
                    LotteryHelper::settleOrders($lottery);
                    error_log("未结算订单处理：期号ID {$lotteryId} 结算完成");
                    
                } catch (\Exception $e) {
                    error_log("未结算订单处理：期号ID {$lotteryId} 处理失败：" . $e->getMessage());
                }
            }
            
            // 更新排除列表到Redis
            if (!empty($excludedLotteryIds)) {
                try {
                    RedisHelper::set('settlement_excluded_lottery_ids', json_encode($excludedLotteryIds), 86400 * 7);
                } catch (\Exception $e) {
                    error_log("更新排除期号列表失败：" . $e->getMessage());
                }
            }
            
        } catch (\Exception $e) {
            error_log('处理未结算订单异常：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }

    public static function onWorkerStop(BusinessWorker $worker): void
    {
        self::callModuleEvent('onWorkerStop', [
            'worker' => $worker,
        ]);
    }

    /**
     * WebSocket 链接成功
     *
     * @param string $clientId 连接id
     * @param array  $data     websocket握手时的http头数据，包含get、server等变量
     */
    public static function onWebSocketConnect(string $clientId, array $data): void
    {
        self::$serverData        = $_SERVER;
        $_SESSION['requestData'] = $data;

        self::callModuleEvent('onWebSocketConnect', [
            'clientId' => $clientId,
            'data'     => $data,
        ]);
    }

    /**
     * 当客户端发来消息时触发
     * @param string $clientId 连接id
     * @param mixed  $message  具体消息
     */
    public static function onMessage(string $clientId, mixed $message): bool
    {
        // 处理心跳消息：支持纯字符串 'ping' 和 JSON 格式 {'type':'ping',...}
        if ($message == 'ping') {
            return true;
        }

        // 尝试解析 JSON 格式的心跳消息
        $messageData = json_decode($message, true);
        $jsonError = json_last_error();
        
        if ($jsonError == JSON_ERROR_NONE && is_array($messageData)) {
            // 如果是心跳消息（JSON 格式）
            if (isset($messageData['type']) && $messageData['type'] == 'ping') {
                // 发送 pong 响应
                $app              = new WorkerWsApp(root_path());
                $app->db          = self::$db;
                $app->worker      = self::$worker;
                $app->clientId    = $clientId;
                $app->requestData = $_SESSION['requestData'] ?? [];
                $app->message     = ['MESSAGE_TIME' => time()];
                
                $app->send('pong', [
                    'timestamp' => $messageData['timestamp'] ?? time(),
                ]);
                return true;
            }
        }

        $app              = new WorkerWsApp(root_path());
        $app->db          = self::$db;
        $app->worker      = self::$worker;
        $app->clientId    = $clientId;
        $app->requestData = $_SESSION['requestData'] ?? [];

        // 如果之前已经解析过，直接使用；否则重新解析
        if ($jsonError == JSON_ERROR_NONE && $messageData !== null) {
            $app->message = $messageData;
        } else {
            $app->message = json_decode($message, true);
            if (json_last_error() != JSON_ERROR_NONE) {
                return $app->send('error', [
                    'message' => 'Message parsing error:' . json_last_error_msg(),
                    'code'    => 500,
                ]);
            }
        }

        $app->init(self::$serverData ?? []);

        $http     = $app->http;
        $response = $http->run();
        $code     = $response->getCode();

        if ($code >= 300) {
            $content     = $response->getContent();
            $contentJson = json_decode($content, true);
            $app->send('error', [
                'code'    => $code,
                'content' => json_last_error() != JSON_ERROR_NONE ? $contentJson : $content,
                'data'    => $response->getData(),
                'header'  => $response->getHeader(),
            ]);
        }

        $http->end($response);
        return true;
    }
    
    /**
     * 广播本期投注数据
     * 
     * @param int $lotteryId 期号ID
     * @param array|null $userInfo 管理员信息（可选）
     */
    public static function broadcastLotteryBettingData(int $lotteryId, ?array $userInfo = null): void
    {
        try {
            // 查询期号信息
            $lotteryModel = new \app\common\model\Lottery();
            $lottery = $lotteryModel->find($lotteryId);
            if (!$lottery) {
                error_log('广播本期投注数据失败：期号ID ' . $lotteryId . ' 不存在');
                return;
            }
            
            // 连表查询本期投注数据（orders 和 user 表）
            $ordersModel = new \app\common\model\Orders();
            $orders = $ordersModel->alias('o')
                ->join('user u', 'o.user_id = u.id')
                ->where('o.lottery_id', $lotteryId)
                ->field('u.username, u.nickname, o.content')
                ->select();
            
            if (empty($orders)) {
                error_log('本期投注数据为空，期号：' . $lottery->issue);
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
            
            // 如果没有管理员信息，获取系统管理员（ID=1）
            if (!$userInfo) {
                try {
                    $adminModel = new \app\admin\model\Admin();
                    $admin = $adminModel->find(1);
                    if ($admin) {
                        $adminData = $admin->getData();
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
                } catch (\Exception $e) {
                    error_log('获取管理员信息失败：' . $e->getMessage());
                }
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
            $messageId = \app\common\model\ChatMessage::generateMessageId();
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
            $savedMessage = \app\common\model\ChatMessage::saveMessage($messageData);
            if ($savedMessage) {
                error_log('本期投注数据消息已保存到数据库：期号 ' . $lottery->issue);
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
                        'path' => 'worker/Game/bettingData',
                        'time' => time(),
                    ];
                    \GatewayWorker\Lib\Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                    error_log('本期投注数据已通过WebSocket广播：期号 ' . $lottery->issue);
                } catch (\Exception $e) {
                    error_log('推送本期投注数据失败：' . $e->getMessage());
                }
            }
        } catch (\Exception $e) {
            error_log('广播本期投注数据失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }

    /**
     * 当用户断开连接时触发
     * @param string $clientId 连接id
     */
    public static function onClose(string $clientId): void
    {
        self::callModuleEvent('onWebSocketClose', [
            'clientId' => $clientId,
        ]);
    }

    /**
     * 兼容模块开发：调用所有模块的核心控制器中的指定方法
     */
    public static function callModuleEvent($fun, $params): void
    {
        $installed = Server::installedList(root_path() . 'modules' . DIRECTORY_SEPARATOR);
        foreach ($installed as $item) {
            if ($item['state'] != 1) continue;
            $moduleClass = Server::getClass($item['uid']);
            if (class_exists($moduleClass) && method_exists($moduleClass, $fun)) {
                $handle = new $moduleClass();
                $handle->$fun($params);
            }
        }
    }
}