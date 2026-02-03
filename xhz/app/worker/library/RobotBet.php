<?php

namespace app\worker\library;

use think\facade\Db;
use Workerman\Timer;
use GatewayWorker\Lib\Gateway;
use app\common\model\User;
use app\common\model\Lottery;
use app\common\model\Orders;
use app\common\model\Plays;
use app\common\model\Codes;
use app\common\model\Zodiac;
use app\common\model\UserMoneyLog;
use app\common\model\ChatMessage;
use app\common\library\BetParser;
use app\common\library\AdminHelper;

/**
 * 机器人自动投注类
 */
class RobotBet
{
    /**
     * 档位配置（秒）- 使用随机范围，更真实
     */
    protected static array $typeIntervals = [
        'key1' => [20, 60],   // 松散：20-60秒随机
        'key2' => [10, 30],   // 普通：10-30秒随机
        'key3' => [5, 15],    // 紧凑：5-15秒随机
        'key4' => [2, 8],     // 狂暴：2-8秒随机
    ];

    /**
     * 执行机器人投注
     * @param string $betType 投注档位（key1-key4）
     */
    public static function execute(string $betType = 'key2'): void
    {
        try {
            // 检查配置
            $robotAutoBet = get_sys_config('robot_auto_bet');
            $openStatus = get_sys_config('open_status');
            
            echo "[机器人投注执行-{$betType}] 开始检查...\n";
            echo "[机器人投注执行-{$betType}] robot_auto_bet = ";
            print_r($robotAutoBet);
            echo "\n";
            echo "[机器人投注执行-{$betType}] open_status = ";
            print_r($openStatus);
            echo "\n";
            error_log("机器人投注检查 - 档位: {$betType}, robot_auto_bet: " . var_export($robotAutoBet, true) . ", open_status: " . var_export($openStatus, true));
            
            if (!$robotAutoBet || $openStatus == 0) {
                echo "[机器人投注执行-{$betType}] 跳过 - 配置未启用或游戏已关闭\n";
                error_log("机器人投注跳过 - 配置未启用或游戏已关闭 (robot_auto_bet: " . var_export($robotAutoBet, true) . ", open_status: " . var_export($openStatus, true) . ")");
                return; // 机器人投注未启用或游戏已关闭
            }

            // 查询所有启用的机器人
            $robots = User::where('robot', 1)
                ->where('auto_bet', 1)
                ->select();

            echo "[机器人投注执行-{$betType}] 找到机器人数量: " . $robots->count() . "\n";
            error_log("机器人投注检查 - 找到机器人数量: " . $robots->count());

            if ($robots->isEmpty()) {
                echo "[机器人投注执行-{$betType}] 跳过 - 没有启用的机器人\n";
                error_log("机器人投注跳过 - 没有启用的机器人");
                return;
            }

            // 获取当前可投注的期号（状态为1：等待开奖）
            $lottery = Lottery::where('status', '1')
                ->order('id', 'desc')
                ->find();

            if (!$lottery) {
                echo "[机器人投注执行-{$betType}] 跳过 - 没有可投注的期号（状态为1）\n";
                error_log("机器人投注跳过 - 没有可投注的期号（状态为1）");
                return; // 没有可投注的期号
            }
            
            echo "[机器人投注执行-{$betType}] 找到期号: {$lottery->issue}, ID: {$lottery->id}\n";
            error_log("机器人投注检查 - 找到期号: {$lottery->issue}, ID: {$lottery->id}");

            // 获取游戏ID
            $gamesId = $lottery->games_id ?? 1;

            // 获取所有启用的玩法
            $plays = Plays::where('games_id', $gamesId)
                ->where('switch', 1)
                ->select();

            echo "[机器人投注执行-{$betType}] 找到玩法数量: " . $plays->count() . "\n";
            error_log("机器人投注检查 - 找到玩法数量: " . $plays->count());

            if ($plays->isEmpty()) {
                echo "[机器人投注执行-{$betType}] 跳过 - 没有启用的玩法\n";
                error_log("机器人投注跳过 - 没有启用的玩法");
                return;
            }

            // 优化：每次只选择1个机器人投注，更符合真实用户行为（不会批量投注）
            // 真实场景：用户投注是分散的，不会同时多个用户一起投注
            // 从 Collection 中随机选择一个机器人
            $robotsArray = $robots->toArray();
            if (empty($robotsArray)) {
                echo "[机器人投注执行-{$betType}] 跳过 - 没有可用的机器人\n";
                return;
            }
            shuffle($robotsArray);
            $selectedRobotId = $robotsArray[0]['id'] ?? null;
            
            if (!$selectedRobotId) {
                echo "[机器人投注执行-{$betType}] 跳过 - 没有可用的机器人\n";
                return;
            }
            
            // 重新查询选中的机器人（确保获取完整的模型对象）
            $selectedRobot = User::find($selectedRobotId);
            
            if (!$selectedRobot) {
                echo "[机器人投注执行-{$betType}] 跳过 - 机器人不存在（ID: {$selectedRobotId}）\n";
                return;
            }
            
            echo "[机器人投注执行-{$betType}] 总机器人: {$robots->count()}, 本次选中: 用户ID {$selectedRobot->id}\n";
            
            // 随机延迟：模拟真实用户思考时间（更真实：不是立即投注）
            // 延迟时间根据档位调整：key1更慢，key4更快
            // 真实用户投注间隔：更分散，不会集中在短时间内
            $delayRanges = [
                'key1' => [5000, 30000],   // 松散：5-30秒（思考更久，更分散）
                'key2' => [3000, 20000],   // 普通：3-20秒
                'key3' => [2000, 15000],   // 紧凑：2-15秒
                'key4' => [1000, 10000],   // 狂暴：1-10秒
            ];
            $range = $delayRanges[$betType] ?? [2000, 15000];
            // 使用加权随机，更偏向较小值（大部分用户思考时间较短）
            $delay = self::weightedRandom($range[0], $range[1], 0.6); // 60%概率偏向较小值
            
            // 使用定时器延迟执行，分散投注时间
            Timer::add($delay / 1000, function () use ($selectedRobot, $plays, $gamesId, $lottery, $betType) {
                self::executeRobotBet($selectedRobot, $plays, $gamesId, $lottery, $betType);
            }, [], false);
            
            echo "[机器人投注执行-{$betType}] 已安排投注任务，用户ID: {$selectedRobot->id}，延迟: " . round($delay / 1000, 2) . "秒\n\n";
        } catch (\Exception $e) {
            echo "[机器人投注执行-{$betType}] ✗ 异常：" . $e->getMessage() . "\n";
            echo "[机器人投注执行-{$betType}] 堆栈：" . $e->getTraceAsString() . "\n";
            error_log('机器人投注异常：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }

    /**
     * 执行单个机器人的投注
     */
    protected static function executeRobotBet($robot, $plays, int $gamesId, $lottery, string $betType): void
    {
        try {
            // 重新查询期号状态（延迟执行时可能已经封盘）
            $currentLottery = Lottery::find($lottery->id);
            if (!$currentLottery) {
                echo "[机器人投注执行-{$betType}] 跳过 - 用户ID: {$robot->id}, 期号不存在（ID: {$lottery->id}）\n";
                error_log("机器人投注跳过 - 用户ID: {$robot->id}, 期号不存在（ID: {$lottery->id}）");
                return;
            }
            
            // 检查期号状态：只有状态为1（等待开奖）才能投注，状态为2（封盘）不能投注
            if ($currentLottery->status != '1') {
                echo "[机器人投注执行-{$betType}] 跳过 - 用户ID: {$robot->id}, 期号状态为 {$currentLottery->status}（已封盘或已开奖），无法投注\n";
                error_log("机器人投注跳过 - 用户ID: {$robot->id}, 期号状态为 {$currentLottery->status}（已封盘或已开奖），无法投注");
                return;
            }
            
            // 按概率选择玩法：特码40%，其它玩法各15%
            $play = self::selectPlayByProbability($plays);
            if (!$play) {
                echo "[机器人投注执行-{$betType}] 跳过 - 用户ID: {$robot->id}, 无法选择玩法\n";
                error_log("机器人投注跳过 - 用户ID: {$robot->id}, 无法选择玩法");
                return;
            }
            
            echo "[机器人投注执行-{$betType}] 用户ID: {$robot->id}, 玩法: {$play->name_key}\n";
            error_log("机器人投注 - 用户ID: {$robot->id}, 玩法: {$play->name_key}");
            
            // 生成投注内容
            $betMessage = self::generateBetMessage($play, $gamesId);
            if (!$betMessage) {
                echo "[机器人投注执行-{$betType}] 跳过 - 用户ID: {$robot->id}, 生成投注内容失败\n";
                error_log("机器人投注跳过 - 用户ID: {$robot->id}, 生成投注内容失败");
                return;
            }
            
            echo "[机器人投注执行-{$betType}] 用户ID: {$robot->id}, 投注内容: {$betMessage}\n";
            error_log("机器人投注 - 用户ID: {$robot->id}, 投注内容: {$betMessage}");

            // 解析投注内容
            $betData = BetParser::parse($betMessage);
            if (!$betData) {
                return;
            }

            // 计算总金额
            $totalAmount = 0;
            foreach ($betData['bets'] as $bet) {
                $totalAmount += $bet['amount'] ?? 0;
            }

            // 获取用户当前余额（数据库存储的是分，需要转换为元）
            $userData = $robot->getData();
            $currentMoney = isset($userData['money']) ? bcdiv($userData['money'], 100, 2) : 0;

            // 如果余额不足，自动加钱
            if ($currentMoney < $totalAmount) {
                // 固定加1000元
                $addMoney = 1000;
                self::addMoneyToRobot($robot->id, $addMoney, "机器人自动投注余额不足，自动加钱");
                // 重新获取余额（加钱后）
                $robot->refresh();
                $userData = $robot->getData();
            }

            // 查询用户在本期的历史投注记录
            $historyOrders = Orders::where('user_id', $robot->id)
                ->where('lottery_id', $currentLottery->id)
                ->where('plays_type', $betData['play_key'])
                ->where('status', '1')
                ->select();

            // 解析历史订单，累加每个投注项的金额
            $historyBetAmounts = self::parseHistoryOrders($historyOrders, $betData['play_key']);

            // 验证本次投注的每个投注项
            $betSuccess = true;
            $errorMessage = '';
            foreach ($betData['bets'] as $bet) {
                $amount = $bet['amount'] ?? 0;
                $betKey = self::getBetKey($bet, $betData['play_key']);

                // 验证单个投注项的金额范围
                if ($amount < $play->min_limit) {
                    $betSuccess = false;
                    $errorMessage = "金额 {$amount} 元低于最小限额 {$play->min_limit} 元";
                    echo "[机器人投注执行-{$betType}] 验证失败 - 用户ID {$robot->id}: {$errorMessage}\n";
                    break;
                }

                // 计算历史金额 + 本次金额
                $historyAmount = $historyBetAmounts[$betKey] ?? 0;
                $totalAmountForItem = $historyAmount + $amount;

                // 验证最大限额
                if ($totalAmountForItem > $play->max_limit) {
                    $betSuccess = false;
                    $errorMessage = "金额 {$amount} 元（历史 {$historyAmount} 元）超过最大限额 {$play->max_limit} 元";
                    echo "[机器人投注执行-{$betType}] 验证失败 - 用户ID {$robot->id}: {$errorMessage}\n";
                    break;
                }
            }

            // 如果验证通过，创建订单并扣除余额
            if ($betSuccess) {
                // 获取用户当前余额（分）
                $userData = $robot->getData();
                $beforeMoney = $userData['money'] ?? 0;

                // 生成订单号
                $orderNo = 'ROB' . date('YmdHis') . rand(1000, 9999) . $robot->id;

                $order = new Orders();
                $order->user_id = $robot->id;
                $order->games_id = $gamesId;
                $order->lottery_id = $currentLottery->id;
                $order->robot_order = '1'; // 标记为机器人订单
                $order->order_issue = (string)$currentLottery->issue;
                $order->orderNo = $orderNo;
                $order->content = $betData['content'];
                $order->plays_type = $betData['play_key'];
                $order->pay = $totalAmount;
                $order->odds = $play->odds ?? '0.00';
                $order->status = '1';
                $order->type = '1';
                
                // 从 content 中提取单价（money字段）
                // 格式：1-2-3各200，提取出 200
                $money = '0.00';
                if (preg_match('/各(\d+)$/u', $betData['content'], $matches)) {
                    $money = (string)(int)$matches[1]; // 提取金额并转换为字符串
                }
                $order->money = $money; // 单价
                
                $order->save();

                // 扣除用户余额（通过 UserMoneyLog 记录并更新用户余额）
                $totalAmountInCents = bcmul($totalAmount, 100, 0); // 转换为分
                $afterMoneyInCents = bcsub($beforeMoney, $totalAmountInCents, 0); // 计算扣除后的余额（分）
                $afterMoneyInYuan = bcdiv($afterMoneyInCents, 100, 2); // 转换为元（用于显示）
                
                // 保存余额变动记录
                $moneyLog = new UserMoneyLog();
                $moneyLog->user_id = $robot->id;
                $moneyLog->money = -$totalAmount; // 负数表示扣除（元）
                $moneyLog->before = bcdiv($beforeMoney, 100, 2); // 扣除前余额（元）
                $moneyLog->after = $afterMoneyInYuan; // 扣除后余额（元）
                $moneyLog->memo = "机器人投注扣款：{$betData['content']}，期号：{$currentLottery->issue}";
                $moneyLog->save();
                
                // 更新用户余额（User 模型的 setMoneyAttr 会自动将元转换为分）
                $robot->money = $afterMoneyInYuan;
                $robot->save();

                // 获取群组ID（默认22）
                $groupId = '22';
                
                // 获取用户信息
                $userInfo = [
                    'id' => $robot->id,
                    'username' => $robot->username ?? '',
                    'nickname' => $robot->nickname ?? $robot->username ?? '用户',
                    'avatar' => $robot->avatar ?? '',
                ];
                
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
                
                // 构建投注消息数据
                $messageData = [
                    'message_id' => ChatMessage::generateMessageId(),
                    'group_id' => $groupId,
                    'sender_id' => (string)$userInfo['id'],
                    'sender_type' => 'user',
                    'type' => 'text',
                    'payload' => [
                        'text' => $betMessage
                    ],
                    'sender_data' => $senderData,
                    'lottery_id' => $currentLottery->id ?? null,
                    'order_id' => $order->id ?? null,
                    'games_id' => $gamesId,
                    'status' => 'success',
                    'recalled' => '0',
                    'is_hide' => '0',
                    'timestamp' => (int)(microtime(true) * 1000),
                    'extra_data' => [
                        'bet_success' => true,
                        'bet_message' => $betMessage,
                        'total_amount' => $totalAmount,
                        'issue' => $currentLottery->issue ?? '',
                    ]
                ];
                
                // 保存到数据库
                ChatMessage::saveMessage($messageData);
                
                // 广播用户投注消息
                $broadcastData = [
                    'type' => 'bet-message',
                    'data' => [
                        'messageId' => $messageData['message_id'],
                        'groupId' => $groupId,
                        'senderId' => (string)$userInfo['id'],
                        'senderData' => $senderData,
                        'type' => 'text',
                        'payload' => $messageData['payload'],
                        'timestamp' => $messageData['timestamp'],
                        'recalled' => false,
                        'status' => 'success',
                        'isHide' => 0,
                        'betSuccess' => true,
                        'totalAmount' => $totalAmount,
                        'orderId' => $order->id ?? null,
                        'lotteryId' => $currentLottery->id ?? null,
                    ],
                    'path' => 'worker/Game/bet',
                    'time' => time(),
                ];
                
                Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                
                // 投注成功后，发送管理员引用回复消息
                $adminReplyMessage = self::createBetSuccessReplyMessage(
                    $messageData,
                    $senderData,
                    $totalAmount,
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
                        'path' => 'worker/Game/bet',
                        'time' => time(),
                    ];
                    
                    Gateway::sendToAll(json_encode($adminBroadcastData, JSON_UNESCAPED_UNICODE));
                }

                echo "[机器人投注执行-{$betType}] ✓ 成功：用户ID {$robot->id}，投注内容：{$betMessage}，金额：{$totalAmount}元\n";
                error_log("机器人投注成功：用户ID {$robot->id}，投注内容：{$betMessage}，金额：{$totalAmount}元");
            } else {
                echo "[机器人投注执行-{$betType}] ✗ 失败：用户ID {$robot->id}，验证未通过" . ($errorMessage ? " - {$errorMessage}" : "") . "\n";
                error_log("机器人投注失败：用户ID {$robot->id}，验证未通过" . ($errorMessage ? " - {$errorMessage}" : ""));
            }
        } catch (\Exception $e) {
            echo "[机器人投注执行-{$betType}] ✗ 异常：用户ID {$robot->id}，" . $e->getMessage() . "\n";
            error_log("机器人投注异常：用户ID {$robot->id}，" . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }

    /**
     * 选择投注档位
     */
    protected static function selectBetType(array $robotAutoBetType): ?string
    {
        // 随机选择档位（简单实现，可以根据配置的概率优化）
        $types = array_keys($robotAutoBetType);
        if (empty($types)) {
            return null;
        }
        return $types[array_rand($types)];
    }

    /**
     * 生成投注消息
     */
    protected static function generateBetMessage(Plays $play, int $gamesId): ?string
    {
        $amount = self::generateBetAmount($play->min_limit, $play->max_limit);
        
        switch ($play->name_key) {
            case 'six_tm': // 特码
                return self::generateTemaBet($gamesId, $amount);
                
            case 'six_liangmian': // 两面
                return self::generateLiangmianBet($amount);
                
            case 'six_texiao': // 特肖
                return self::generateTexiaoBet($amount);
                
            case 'six_liuxiao': // 六肖
                return self::generateLiuxiaoBet($amount);
                
            case 'six_bose': // 波色
                return self::generateBoseBet($amount);
                
            default:
                return null;
        }
    }

    /**
     * 生成投注金额（更真实：符合真人投注习惯）
     */
    protected static function generateBetAmount(int $minLimit, int $maxLimit): int
    {
        // 真实用户投注金额分布：
        // - 小额（5-50元）：60%概率
        // - 中额（50-200元）：30%概率
        // - 大额（200-500元）：10%概率
        
        $rand = mt_rand(1, 100);
        
        if ($rand <= 60) {
            // 小额投注：5-50元，更偏向常用整数
            $smallAmounts = [5, 10, 15, 20, 25, 30, 40, 50];
            $validSmall = array_filter($smallAmounts, function($amount) use ($minLimit, $maxLimit) {
                return $amount >= $minLimit && $amount <= $maxLimit;
            });
            if (!empty($validSmall)) {
                // 80%概率选择常用金额，20%概率在范围内随机
                if (mt_rand(1, 100) <= 80) {
                    return $validSmall[array_rand($validSmall)];
                }
                return mt_rand(max($minLimit, 5), min($maxLimit, 50));
            }
        } elseif ($rand <= 90) {
            // 中额投注：50-200元
            $mediumAmounts = [50, 60, 80, 100, 120, 150, 180, 200];
            $validMedium = array_filter($mediumAmounts, function($amount) use ($minLimit, $maxLimit) {
                return $amount >= $minLimit && $amount <= $maxLimit;
            });
            if (!empty($validMedium)) {
                // 70%概率选择常用金额，30%概率在范围内随机
                if (mt_rand(1, 100) <= 70) {
                    return $validMedium[array_rand($validMedium)];
                }
                return mt_rand(max($minLimit, 50), min($maxLimit, 200));
            }
        } else {
            // 大额投注：200-500元（较少）
            $largeAmounts = [200, 250, 300, 350, 400, 500];
            $validLarge = array_filter($largeAmounts, function($amount) use ($minLimit, $maxLimit) {
                return $amount >= $minLimit && $amount <= $maxLimit;
            });
            if (!empty($validLarge)) {
                return $validLarge[array_rand($validLarge)];
            }
        }
        
        // 如果都不符合，在范围内随机（但更偏向较小值）
        $preferredMax = min($maxLimit, 200); // 更偏向200以下
        return mt_rand($minLimit, $preferredMax);
    }
    
    /**
     * 加权随机数生成（更偏向较小值）
     * @param int $min 最小值
     * @param int $max 最大值
     * @param float $weight 权重（0-1，越大越偏向最小值）
     * @return int
     */
    protected static function weightedRandom(int $min, int $max, float $weight = 0.7): int
    {
        // 使用指数分布，更真实
        $range = $max - $min;
        $random = mt_rand() / mt_getrandmax();
        
        // 使用权重调整分布
        if ($random < $weight) {
            // 偏向较小值
            $adjusted = pow($random / $weight, 2) * $range;
        } else {
            // 偏向较大值
            $adjusted = (1 - pow((1 - $random) / (1 - $weight), 2)) * $range;
        }
        
        return $min + (int)$adjusted;
    }

    /**
     * 生成特码投注
     * 概率分布：
     * - 1个数：15%
     * - 2个数：35%
     * - 3个数：35%
     * - 4个数：5%
     * - 5个数：5%
     * - 6个数：5%
     */
    protected static function generateTemaBet(int $gamesId, int $amount): string
    {
        $rand = mt_rand(1, 100);
        
        if ($rand <= 15) {
            // 1个数：15%
            $count = 1;
        } elseif ($rand <= 50) {
            // 2个数：35%
            $count = 2;
        } elseif ($rand <= 85) {
            // 3个数：35%
            $count = 3;
        } elseif ($rand <= 90) {
            // 4个数：5%
            $count = 4;
        } elseif ($rand <= 95) {
            // 5个数：5%
            $count = 5;
        } else {
            // 6个数：5%
            $count = 6;
        }
        
        $numbers = [];
        $maxAttempts = 50; // 防止无限循环
        $attempts = 0;
        while (count($numbers) < $count && $attempts < $maxAttempts) {
            $number = mt_rand(1, 24);
            if (!in_array($number, $numbers)) {
                $numbers[] = $number;
            }
            $attempts++;
        }
        if (empty($numbers)) {
            $numbers = [mt_rand(1, 24)];
        }
        return implode('-', $numbers) . $amount;
    }

    /**
     * 按概率选择玩法：特码40%，其它玩法各15%
     */
    protected static function selectPlayByProbability($plays)
    {
        if ($plays->isEmpty()) {
            return null;
        }
        
        // 分类玩法：特码和其他玩法
        $temaPlays = [];
        $otherPlays = [];
        
        foreach ($plays as $play) {
            if ($play->name_key === 'six_tm') {
                $temaPlays[] = $play;
            } else {
                $otherPlays[] = $play;
            }
        }
        
        // 计算概率：特码40%，其它玩法各15%
        $rand = mt_rand(1, 100);
        
        if ($rand <= 40 && !empty($temaPlays)) {
            // 40%概率选择特码
            return $temaPlays[array_rand($temaPlays)];
        } else {
            // 60%概率选择其它玩法（平均分配）
            if (!empty($otherPlays)) {
                return $otherPlays[array_rand($otherPlays)];
            } elseif (!empty($temaPlays)) {
                // 如果没有其它玩法，选择特码
                return $temaPlays[array_rand($temaPlays)];
            }
        }
        
        // 如果都没有，随机选择一个
        $playsArray = $plays->toArray();
        return $playsArray[array_rand($playsArray)];
    }

    /**
     * 生成两面投注（大不能跟小一起下，单不能跟双一起下）
     */
    protected static function generateLiangmianBet(int $amount): string
    {
        // 分组：大小一组，单双一组
        $sizeGroup = ['大', '小'];
        $oddEvenGroup = ['单', '双'];
        
        // 70%概率选择1个，30%概率选择2个（但必须来自不同组）
        $count = mt_rand(1, 100) <= 70 ? 1 : 2;
        
        $selected = [];
        
        if ($count == 1) {
            // 选择1个：从两组中随机选择一组，然后从该组中随机选择一个
            $group = mt_rand(1, 100) <= 50 ? $sizeGroup : $oddEvenGroup;
            $selected[] = $group[array_rand($group)];
        } else {
            // 选择2个：必须来自不同组，每组各选1个
            $selected[] = $sizeGroup[array_rand($sizeGroup)];
            $selected[] = $oddEvenGroup[array_rand($oddEvenGroup)];
        }
        
        return implode('-', $selected) . '各' . $amount;
    }

    /**
     * 生成特肖投注（更真实：大部分选择1-2个）
     */
    protected static function generateTexiaoBet(int $amount): string
    {
        $zodiacs = ['鼠', '牛', '虎', '兔', '龙', '蛇', '马', '羊', '猴', '鸡', '狗', '猪'];
        // 50%概率选择1个，40%概率选择2个，10%概率选择3个
        $rand = mt_rand(1, 100);
        if ($rand <= 50) {
            $count = 1;
        } elseif ($rand <= 90) {
            $count = 2;
        } else {
            $count = 3;
        }
        $selected = [];
        $maxAttempts = 30;
        $attempts = 0;
        while (count($selected) < $count && $attempts < $maxAttempts) {
            $zodiac = $zodiacs[array_rand($zodiacs)];
            if (!in_array($zodiac, $selected)) {
                $selected[] = $zodiac;
            }
            $attempts++;
        }
        if (empty($selected)) {
            $selected = [$zodiacs[array_rand($zodiacs)]];
        }
        return implode('-', $selected) . $amount;
    }

    /**
     * 生成六肖投注
     */
    protected static function generateLiuxiaoBet(int $amount): string
    {
        $zodiacs = ['鼠', '牛', '虎', '兔', '龙', '蛇', '马', '羊', '猴', '鸡', '狗', '猪'];
        shuffle($zodiacs);
        $selected = array_slice($zodiacs, 0, 6);
        return implode('', $selected) . $amount;
    }

    /**
     * 生成波色投注
     */
    protected static function generateBoseBet(int $amount): string
    {
        $colors = ['红', '蓝', '绿'];
        $count = mt_rand(1, 2);
        $selected = [];
        for ($i = 0; $i < $count; $i++) {
            $color = $colors[array_rand($colors)];
            if (!in_array($color, $selected)) {
                $selected[] = $color;
            }
        }
        if (empty($selected)) {
            $selected = [$colors[array_rand($colors)]];
        }
        return implode('-', $selected) . $amount;
    }

    /**
     * 给机器人加钱
     */
    protected static function addMoneyToRobot(int $userId, float $amount, string $memo): void
    {
        try {
            $user = User::find($userId);
            if (!$user) {
                return;
            }

            // 获取用户当前余额（分）
            $userData = $user->getData();
            $beforeMoney = $userData['money'] ?? 0;
            
            // 计算加钱后的余额
            $addMoneyInCents = bcmul($amount, 100, 0); // 转换为分
            $afterMoneyInCents = bcadd($beforeMoney, $addMoneyInCents, 0); // 计算加钱后的余额（分）
            $afterMoneyInYuan = bcdiv($afterMoneyInCents, 100, 2); // 转换为元（用于显示）
            
            // 保存余额变动记录
            $moneyLog = new UserMoneyLog();
            $moneyLog->user_id = $userId;
            $moneyLog->money = $amount; // 正数表示增加（元）
            $moneyLog->before = bcdiv($beforeMoney, 100, 2); // 加钱前余额（元）
            $moneyLog->after = $afterMoneyInYuan; // 加钱后余额（元）
            $moneyLog->memo = $memo;
            $moneyLog->save();
            
            // 更新用户余额（User 模型的 setMoneyAttr 会自动将元转换为分）
            $user->money = $afterMoneyInYuan;
            $user->save();
        } catch (\Exception $e) {
            error_log("机器人加钱失败：用户ID {$userId}，" . $e->getMessage());
        }
    }

    /**
     * 解析历史订单，累加每个投注项的金额
     */
    protected static function parseHistoryOrders($historyOrders, string $playKey): array
    {
        $historyBetAmounts = [];
        
        foreach ($historyOrders as $order) {
            $content = $order->content ?? '';
            if (empty($content)) {
                continue;
            }
            
            // 解析订单内容
            $betData = BetParser::parse($content);
            if (!$betData || $betData['play_key'] !== $playKey) {
                continue;
            }
            
            foreach ($betData['bets'] as $bet) {
                $betKey = self::getBetKey($bet, $playKey);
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
     * 获取投注项的key（用于累加历史金额）
     */
    protected static function getBetKey(array $bet, string $playKey): string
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
                return '';
        }
    }

    /**
     * 创建投注成功回复消息（管理员引用回复）
     */
    protected static function createBetSuccessReplyMessage(array $originalMessage, array $userSenderData, float $totalAmount, string $groupId): ?array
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
            $replyText = "@{$userNickname}\n投注成功，总金额：{$totalAmount}元";
            
            // 检查是否需要显示余额
            $balanceShow = get_sys_config('balance_show');
            error_log('余额显示配置检查：' . var_export($balanceShow, true));
            $shouldShowBalance = $balanceShow;
            
            error_log('是否显示余额：' . ($shouldShowBalance ? '是' : '否') . '，用户数据：' . json_encode($userSenderData, JSON_UNESCAPED_UNICODE));
            
            // 如果需要显示余额，查询用户余额
            if ($shouldShowBalance) {
                try {
                    $userId = $userSenderData['id'] ?? null;
                    error_log('查询用户余额，用户ID：' . var_export($userId, true));
                    if ($userId) {
                        $userModel = new \app\common\model\User();
                        $user = $userModel->find($userId);
                        if ($user) {
                            // User 模型的 getMoneyAttr 会自动将分转换为元
                            $balance = $user->money;
                            // 格式化余额，保留2位小数
                            $balanceStr = number_format((float)$balance, 2, '.', '');
                            error_log('用户余额查询成功，余额：' . $balanceStr);
                            $replyText .= "  ，剩余积分：{$balanceStr}";
                        } else {
                            error_log('用户不存在，用户ID：' . $userId);
                        }
                    } else {
                        error_log('用户ID为空，userSenderData：' . json_encode($userSenderData, JSON_UNESCAPED_UNICODE));
                    }
                } catch (\Exception $e) {
                    // 查询余额失败不影响投注成功消息
                    error_log('查询用户余额失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
                }
            }
            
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
                    'bet_reply' => true,
                    'original_message_id' => $originalMessage['message_id'],
                    'total_amount' => $totalAmount,
                ]
            ];
            
            return $replyMessageData;
        } catch (\Exception $e) {
            error_log('创建投注成功回复消息失败：' . $e->getMessage());
            return null;
        }
    }
}

