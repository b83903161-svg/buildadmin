<?php

namespace app\common\library;

use app\common\model\Lottery;
use app\common\model\Orders;
use app\common\model\User;
use app\common\model\UserMoneyLog;
use app\common\model\ChatMessage;
use think\facade\Db;
use app\common\library\RedisHelper;
use GatewayWorker\Lib\Gateway;

/**
 * 开奖辅助类
 * 用于处理期号生成、开奖逻辑等
 */
class LotteryHelper
{
    /**
     * 生成下一期期号
     * 格式：{年月日}+0001递增
     * 例如：202511120001, 202511120002, ...
     * 
     * @param int $gamesId 游戏ID
     * @return string 期号（字符串格式，避免超出 int 范围）
     */
    public static function generateNextIssue(int $gamesId): string
    {
        $today = date('Ymd'); // 例如：20251112
        $todayPrefix = $today; // 日期前缀：20251112
        $todayInt = (int)$today; // 转换为整数用于计算
        
        // 查找今天该游戏的最后一期（使用字符串比较）
        $lastLottery = Lottery::where('games_id', $gamesId)
            ->where('issue', '>=', $todayPrefix . '0001') // 今天的第一期：202511120001
            ->where('issue', '<', ($todayInt + 1) . '0001') // 明天的第一期：202511130001
            ->order('issue', 'desc')
            ->find();
        
        if ($lastLottery && $lastLottery->issue) {
            // 如果今天已有期号，递增
            $lastIssue = (string)$lastLottery->issue;
            // 获取后4位序列号
            $sequence = (int)substr($lastIssue, -4);
            $nextSequence = $sequence + 1;
            
            // 如果序列号超过9999，则从0001重新开始（理论上一天不会超过9999期）
            if ($nextSequence > 9999) {
                $nextSequence = 1;
            }
            
            // 格式化为4位数字，前面补0
            return $todayPrefix . str_pad($nextSequence, 4, '0', STR_PAD_LEFT);
        } else {
            // 今天的第一期
            return $todayPrefix . '0001'; // 202511120001
        }
    }

    /**
     * 获取今日的上一期期号信息
     * 注意：这里查找的是已开奖的期数（status = '4'），用于在创建新期号时获取上一期的开奖信息
     * 
     * @param int $gamesId 游戏ID
     * @return Lottery|false 成功返回上一期 Lottery 对象，没有则返回 false
     */
    public static function getTodayPreviousIssue(int $gamesId)
    {
        $today = date('Ymd'); // 例如：20251112
        $todayPrefix = $today; // 日期前缀：20251112
        $todayInt = (int)$today; // 转换为整数用于计算
        
        // 查找今日的上一期（只查找已开奖的期数，status = '4'）
        // 不包括当前正在创建的期号（因为新期号还没有保存）
        $previousLottery = Lottery::where('games_id', $gamesId)
            ->where('issue', '>=', $todayPrefix . '0001') // 今天的第一期：202511120001
            ->where('issue', '<', ($todayInt + 1) . '0001') // 明天的第一期：202511130001
            ->where('status', '4') // 只查找已开奖的期数
            ->order('issue', 'desc')
            ->find();
        
        return $previousLottery ?: false;
    }

    /**
     * 开启新一期
     * 
     * @param int $gamesId 游戏ID
     * @return array|false 成功返回 ['lottery' => Lottery对象, 'previousLottery' => 上一期Lottery对象或false]，失败返回 false
     */
    public static function openNewIssue(int $gamesId)
    {
        // 检查是否有状态小于 4 的期号（0=等待开盘, 1=等待开奖, 2=封盘中, 3=开奖中）
        // 只要所有期号状态都 >= 4（4=已开奖, 5=等待下一期），就可以开启新期号
        $unfinishedLottery = Lottery::where('games_id', $gamesId)
            ->where('status', '<', '4')
            ->find();
        
        if ($unfinishedLottery) {
            // 有未完成的期号，返回 false
            return false;
        }
        
        // 生成新期号（返回字符串格式，避免超出 int 范围）
        $issue = self::generateNextIssue($gamesId);
        
        // 检查期号是否已存在（防止重复创建）
        $existsLottery = Lottery::where('games_id', $gamesId)
            ->where('issue', $issue)
            ->find();
        
        if ($existsLottery) {
            // 期号已存在，返回 false
            return false;
        }
        
        // 查找今日的上一期信息（在创建新期号之前查找，确保找到的是已开奖的期数）
        // 注意：这里查找的是已开奖的期数（status = '4'），而不是所有期数
        $previousLottery = self::getTodayPreviousIssue($gamesId);
        
        // 记录日志以便调试
        \think\facade\Log::info("开启新期 - 查找上一期：游戏ID {$gamesId}，新期号 {$issue}，上一期：" . ($previousLottery ? ('期号ID：' . $previousLottery->id . '，期号：' . $previousLottery->issue . '，状态：' . $previousLottery->status) : 'false（今日没有上一期）'));
        
        // 创建新期号记录
        $lottery = new Lottery();
        $lottery->games_id = $gamesId;
        $lottery->issue = $issue;
        $lottery->status = '1'; // 等待开奖（开盘）
        $lottery->status1_time = date('Y-m-d H:i:s'); // 开盘时间
        
        $result = $lottery->save();
        
        if ($result === false) {
            // 保存失败，返回 false
            return false;
        }
        
        // 成功，返回 Lottery 对象和上一期信息
        return [
            'lottery' => $lottery,
            'previousLottery' => $previousLottery,
        ];
    }

    /**
     * 封盘
     * 
     * @param int $lotteryId 期号ID
     * @param string $closeTime 封盘时间（格式：Y-m-d H:i:s），如果不传则使用当前时间
     * @param bool $immediate 是否立即封盘，true=立即封盘并更新状态，false=只设置封盘时间，由定时器检查
     * @return bool
     */
    public static function closeBetting(int $lotteryId, string $closeTime = '', bool $immediate = false): bool
    {
        try {
            $lottery = Lottery::find($lotteryId);
            if (!$lottery) {
                \think\facade\Log::error("封盘失败：期号 {$lotteryId} 不存在");
                return false;
            }
            
            // 只有状态为1（等待开奖）才能封盘
            if ($lottery->status != '1') {
                \think\facade\Log::error("封盘失败：期号 {$lotteryId} 状态为 {$lottery->status}，不是等待开奖状态");
                return false;
            }
            
            // 设置封盘时间（如果传入了时间则使用，否则使用当前时间）
            $lottery->status2_time = !empty($closeTime) ? $closeTime : date('Y-m-d H:i:s');
            
            // 如果立即封盘，更新状态为封盘中；否则只设置封盘时间，由定时器检查
            if ($immediate) {
                $lottery->status = '2'; // 封盘中
            }
            // 否则保持状态为 '1'（等待开奖），只设置封盘时间
            
            // 保存数据
            $result = $lottery->save();
            
            // 记录保存结果
            \think\facade\Log::info("封盘操作：期号 {$lotteryId}，封盘时间：{$lottery->status2_time}，立即封盘：" . ($immediate ? '是' : '否') . "，save() 返回值：" . var_export($result, true));
            
            // 验证保存是否成功
            $lottery->refresh(); // 重新加载数据
            if ($immediate && $lottery->status == '2') {
                \think\facade\Log::info("封盘成功：期号 {$lotteryId} 状态已更新为封盘中，封盘时间：{$lottery->status2_time}");
                return true;
            } elseif (!$immediate && $lottery->status == '1' && !empty($lottery->status2_time)) {
                \think\facade\Log::info("封盘时间已设置：期号 {$lotteryId}，封盘时间：{$lottery->status2_time}，等待定时器检查");
                return true;
            } else {
                \think\facade\Log::error("封盘失败：期号 {$lotteryId} 状态更新失败，当前状态：{$lottery->status}，封盘时间：{$lottery->status2_time}");
                return false;
            }
        } catch (\Exception $e) {
            \think\facade\Log::error('封盘异常：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
            return false;
        }
    }
    
    /**
     * 检查并执行延迟封盘
     * 检查 status = '1' 且 status2_time 等于当前时间的期号，更新状态为封盘
     * 
     * @return array 返回封盘的期号ID数组
     */
    public static function checkAndCloseBetting(): array
    {
        try {
            $currentTime = date('Y-m-d H:i:s');
            
            // 查找需要封盘的期号：状态为1（等待开奖）且封盘时间等于当前时间
            $lotteries = Lottery::where('status', '1')
                ->where('status2_time', $currentTime)
                ->select();
            
            $closedLotteryIds = [];
            foreach ($lotteries as $lottery) {
                // 更新状态为封盘中
                $lottery->status = '2';
                $result = $lottery->save();
                
                if ($result) {
                    $closedLotteryIds[] = $lottery->id;
                    // 在 Workerman 环境中，使用 error_log 记录日志，避免 ThinkPHP Log 未初始化的问题
                    error_log("定时器封盘成功：期号 {$lottery->id}，期号：{$lottery->issue}，封盘时间：{$lottery->status2_time}");
                } else {
                    error_log("定时器封盘失败：期号 {$lottery->id}，期号：{$lottery->issue}");
                }
            }
            
            return $closedLotteryIds;
        } catch (\Exception $e) {
            error_log('定时器检查封盘异常：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
            return [];
        }
    }

    /**
     * 开奖
     * 
     * @param int $lotteryId 期号ID
     * @param int $openNumber 开奖号码（1-24）
     * @param string $image 开奖图片URL
     * @param string $code 开奖码号（如 "02"）
     * @param array $openArr 开奖参数数组
     * @param bool $autoCreateNewIssue 是否自动创建新期数，默认 false
     * @return array|bool 如果自动创建新期数，返回 ['success' => true, 'newLottery' => Lottery对象或false, 'previousLottery' => 上一期对象或false]；否则返回 bool
     */
    public static function openLottery(int $lotteryId, int $openNumber, string $image = '', string $code = '', array $openArr = [], bool $autoCreateNewIssue = false)
    {
        try {
            $lottery = Lottery::find($lotteryId);
            if (!$lottery) {
                return false;
            }
            
            // 状态为1（等待开奖）、2（封盘中）或3（开奖中）都可以开奖
            if (!in_array($lottery->status, ['1', '2', '3'])) {
                return false;
            }
            
            // 验证开奖号码范围（1-24）
            if ($openNumber < 1 || $openNumber > 24) {
                return false;
            }
            
            // 如果传入了 openArr，使用传入的；否则计算开奖参数
            if (empty($openArr)) {
                $openArr = self::calculateOpenArr($openNumber);
            }
            
            // 更新开奖信息
            $lottery->status = '4'; // 已开奖
            $lottery->open_number = !empty($code) ? $code : (string)$openNumber; // 优先使用 code
            $lottery->open_time = time();
            $lottery->image = $image;
            
            // 记录保存前的 open_arr 数据以便调试
            \think\facade\Log::info("开奖操作：期号 {$lotteryId}，保存前的 open_arr：" . json_encode($openArr, JSON_UNESCAPED_UNICODE));
            
            // open_arr 字段定义为 json 类型，ThinkPHP 会自动进行 JSON 编码，不需要手动 json_encode
            $lottery->open_arr = $openArr;
            $result = $lottery->save();
            
            // 记录保存结果
            \think\facade\Log::info("开奖操作：期号 {$lotteryId}，save() 返回值：" . var_export($result, true));
            
            // 验证保存是否成功：检查数据库中的实际状态
            $lottery->refresh(); // 重新加载数据
            
            // 记录保存后的 open_arr 数据以便调试
            $savedOpenArr = $lottery->open_arr;
            \think\facade\Log::info("开奖操作：期号 {$lotteryId}，保存后的 open_arr（通过访问器）：" . json_encode($savedOpenArr, JSON_UNESCAPED_UNICODE));
            
            // 获取原始数据（不经过访问器）
            $rawOpenArr = $lottery->getData('open_arr');
            \think\facade\Log::info("开奖操作：期号 {$lotteryId}，保存后的 open_arr（原始数据）：" . var_export($rawOpenArr, true));
            
            if ($lottery->status == '4') {
                \think\facade\Log::info("开奖成功：期号 {$lotteryId} 状态已更新为已开奖");
            } else {
                \think\facade\Log::error("开奖失败：期号 {$lotteryId} 状态更新失败，当前状态：{$lottery->status}");
                return false;
            }
            
            // 将结算任务放入Redis队列，由workerman定时器异步处理
            // 设置Redis键值，值为期号ID，workerman定时器会检测并处理结算
            try {
                $result = RedisHelper::set('lottery_settlement_queue', $lottery->id, 3600); // 1小时过期，防止数据堆积
                if ($result) {
                    \think\facade\Log::info("开奖成功：期号 {$lotteryId}，已将结算任务放入Redis队列");
                } else {
                    throw new \Exception('Redis set 返回 false');
                }
            } catch (\Exception $e) {
                \think\facade\Log::error("设置Redis结算队列失败：期号 {$lotteryId}，错误：" . $e->getMessage());
                // Redis失败时，降级为同步结算（保证功能可用）
                \think\facade\Log::warning("Redis失败，降级为同步结算：期号 {$lotteryId}");
                self::settleOrders($lottery);
            }
            
            // 如果需要自动创建新期数
            if ($autoCreateNewIssue) {
                $newLotteryResult = self::openNewIssue($lottery->games_id);
                if ($newLotteryResult === false) {
                    // 生成下一期失败，记录日志但不阻止开奖流程
                    \think\facade\Log::error('自动生成下一期失败：存在未完成的期号');
                    return ['success' => true, 'newLottery' => false, 'previousLottery' => false];
                } else {
                    // 成功创建新期数
                    return [
                        'success' => true,
                        'newLottery' => $newLotteryResult['lottery'],
                        'previousLottery' => $newLotteryResult['previousLottery'],
                    ];
                }
            }
            
            return true;
        } catch (\Exception $e) {
            \think\facade\Log::error('开奖失败：' . $e->getMessage());
            return false;
        }
    }

    /**
     * 结算订单
     * 根据开奖号码计算中奖情况并更新订单状态
     * 
     * @param Lottery $lottery 开奖记录
     * @return void
     */
    public static function settleOrders(Lottery $lottery): void
    {
        try {
            // 获取该期号的所有待结算订单
            $orders = Orders::where('lottery_id', $lottery->id)
                ->where('status', '1') // 等待开奖
                ->where('type', '1') // 未结算
                ->select();

            $openNumber = (int)$lottery->open_number;
            $openArr = $lottery->open_arr ?? [];
            
            if (empty($openArr) || !is_array($openArr)) {
                $openArr = self::calculateOpenArr($openNumber);
            }

            foreach ($orders as $order) {
                $isWin = self::checkOrderWin($order, $openNumber, $openArr);
                
                // 解析订单内容，获取单个号码的投注金额
                $orderAmount = self::parseOrderAmount($order->content);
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
                
                if ($isWin) {
                    $order->status = '3'; // 已中奖
                    
                    // 计算输赢金额：单个号码投注金额 * 赔率 - 单个号码投注金额
                    // 例如：1-2-3-4-5各20，中奖号码1，赔率21.0
                    // 输赢金额 = 20 * 21.0 - 20 = 420 - 20 = 400
                    $winProfit = bcsub(bcmul($singleAmount, $odds, 2), $singleAmount, 2);
                    // result 字段存储的是输赢金额（元）
                    $order->result = $winProfit; // 存储元
                    
                    // 计算中奖总金额：单个号码投注金额 * 赔率（用于给用户加钱）
                    $winAmount = bcmul($singleAmount, $odds, 2); // 中奖总金额（元）
                    
                    // 更新 open_result 字段（开奖号码）
                    $order->open_result = $openNumber;
                    
                    // 给用户加钱
                    try {
                        $user = User::find($order->user_id);
                        if ($user) {
                            // 获取用户当前余额（分）
                            $userData = $user->getData();
                            $beforeMoney = $userData['money'] ?? 0; // 数据库存储的是分
                            
                            // 计算加钱后的余额
                            $winAmountInCents = bcmul($winAmount, 100, 0); // 转换为分
                            $afterMoneyInCents = bcadd($beforeMoney, $winAmountInCents, 0); // 计算加钱后的余额（分）
                            $afterMoneyInYuan = bcdiv($afterMoneyInCents, 100, 2); // 转换为元（用于显示）
                            
                            // 保存余额变动记录
                            $moneyLog = new UserMoneyLog();
                            $moneyLog->user_id = $order->user_id;
                            $moneyLog->money = $winAmount; // 正数表示增加（元）
                            $moneyLog->before = bcdiv($beforeMoney, 100, 2); // 加钱前余额（元）
                            $moneyLog->after = $afterMoneyInYuan; // 加钱后余额（元）
                            $moneyLog->memo = "中奖奖励：{$order->content}，期号：{$lottery->issue}，中奖金额：{$winAmount}元";
                            $moneyLog->save();
                            
                            // 更新用户余额（User 模型的 setMoneyAttr 会自动将元转换为分）
                            $user->money = $afterMoneyInYuan;
                            $user->save();
                            
                            // 在 workerman 环境中使用 error_log（更可靠）
                            error_log("结算中奖订单：订单ID {$order->id}，用户ID {$order->user_id}，中奖金额 {$winAmount}元，输赢金额 {$winProfit}元");
                        }
                    } catch (\Exception $e) {
                        // 在 workerman 环境中使用 error_log（更可靠）
                        error_log("结算中奖订单失败：订单ID {$order->id}，错误：" . $e->getMessage());
                    }
                } else {
                    $order->status = '2'; // 未中奖
                    
                    // 计算输的金额：总金额的负数
                    // 例如：1-2-3-4-5各20，总金额100，输 = -100
                    $loseAmount = bcmul($totalAmount, -1, 2);
                    // result 字段存储的是输赢金额（元）
                    $order->result = $loseAmount; // 存储元（负数）
                    
                    // 更新 open_result 字段（开奖号码）
                    $order->open_result = $openNumber;
                    
                    // 在 workerman 环境中使用 error_log（更可靠）
                    error_log("结算未中奖订单：订单ID {$order->id}，用户ID {$order->user_id}，输的金额 {$loseAmount}元");
                }
                
                $order->type = '2'; // 已结算
                $order->timestamp = time(); // 结算时间
                $order->save();
            }
        } catch (\Exception $e) {
            // 记录错误但不影响主流程
            // 在 workerman 环境中使用 error_log（更可靠）
            error_log('结算订单失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
        }
    }

    /**
     * 检查订单是否中奖
     * 
     * @param Orders $order 订单
     * @param int $openNumber 开奖号码
     * @param array $openArr 开奖参数
     * @return bool
     */
    public static function checkOrderWin(Orders $order, int $openNumber, array $openArr): bool
    {
        $content = $order->content;
        
        // 根据投注内容判断中奖
        // 这里需要根据实际的投注内容格式来判断
        // 由于投注内容存储在content字段中，我们需要解析它
        
        // 特码：检查是否包含开奖号码
        if (preg_match('/^(\d+(?:[-,]\d+)*)各\d+$/u', $content, $matches)) {
            $numbers = preg_split('/[-,，]/u', $matches[1]);
            $numbers = array_map('intval', $numbers);
            return in_array($openNumber, $numbers);
        }
        
        // 两面：检查大小单双
        if (preg_match('/^([大小单双]+(?:[-,，][大小单双]+)*)各\d+$/u', $content, $matches)) {
            $sides = preg_split('/[-,，]/u', $matches[1]);
            $size = $openArr['size'] ?? ($openNumber <= 12 ? '小' : '大');
            $evenOdd = $openArr['evenOdd'] ?? ($openNumber % 2 == 0 ? '双' : '单');
            return in_array($size, $sides) || in_array($evenOdd, $sides);
        }
        
        // 特肖：检查生肖
        $zodiacMap = [
            '鼠' => [1, 13], '牛' => [2, 14], '虎' => [3, 15], '兔' => [4, 16],
            '龙' => [5, 17], '蛇' => [6, 18], '马' => [7, 19], '羊' => [8, 20],
            '猴' => [9, 21], '鸡' => [10, 22], '狗' => [11, 23], '猪' => [12, 24],
        ];
        
        if (preg_match('/^([鼠牛虎兔龙蛇马羊猴鸡狗猪]+(?:[-,，][鼠牛虎兔龙蛇马羊猴鸡狗猪]+)+)各\d+$/u', $content, $matches)) {
            $zodiacs = preg_split('/[-,，]/u', $matches[1]);
            $openZodiac = $openArr['zodiac'] ?? '';
            return in_array($openZodiac, $zodiacs);
        }
        
        // 六肖：检查是否包含开奖号码对应的生肖
        // 格式：鼠牛虎兔龙蛇各100 或 鼠牛虎兔龙蛇100元（兼容旧格式）
        if (preg_match('/^([鼠牛虎兔龙蛇马羊猴鸡狗猪]+)各(\d+)$/u', $content, $matches) || 
            preg_match('/^([鼠牛虎兔龙蛇马羊猴鸡狗猪]+)(\d+)元?$/u', $content, $matches)) {
            $zodiacs = [];
            for ($i = 0; $i < mb_strlen($matches[1], 'UTF-8'); $i++) {
                $zodiacs[] = mb_substr($matches[1], $i, 1, 'UTF-8');
            }
            $openZodiac = $openArr['zodiac'] ?? '';
            return in_array($openZodiac, $zodiacs);
        }
        
        // 波色：检查波色
        if (preg_match('/^([红蓝绿]+(?:[-,，][红蓝绿]+)+)各\d+$/u', $content, $matches)) {
            $colors = preg_split('/[-,，]/u', $matches[1]);
            $openColor = $openArr['color'] ?? '';
            return in_array($openColor, $colors);
        }
        
        return false;
    }

    /**
     * 解析订单内容，提取单个号码的投注金额
     * 
     * @param string $content 订单内容，如 "1-2-3-4-5各20"
     * @return array ['single_amount' => 单个号码投注金额, 'total_amount' => 总金额, 'count' => 号码数量]
     */
    public static function parseOrderAmount(string $content): array
    {
        // 匹配格式：xxx各金额
        if (preg_match('/^(.+?)各(\d+)$/u', $content, $matches)) {
            $itemsStr = $matches[1];
            $singleAmount = (float)$matches[2]; // 单个号码的投注金额
            
            // 计算号码数量（根据分隔符分割）
            $items = preg_split('/[-,，]/u', $itemsStr);
            $count = count(array_filter($items, function($item) {
                return trim($item) !== '';
            }));
            
            $totalAmount = bcmul($singleAmount, $count, 2);
            
            return [
                'single_amount' => $singleAmount,
                'total_amount' => $totalAmount,
                'count' => $count,
            ];
        }
        
        // 如果无法解析，返回默认值（使用总金额作为单个金额）
        return [
            'single_amount' => 0,
            'total_amount' => 0,
            'count' => 1,
        ];
    }

    /**
     * 计算开奖参数
     * 根据开奖号码计算：大小、单双、生肖、波色等
     * 
     * @param int $number 开奖号码（1-24）
     * @return array
     */
    public static function calculateOpenArr(int $number): array
    {
        // 号码对应的生肖和波色映射
        $zodiacMap = [
            1 => '鼠', 2 => '牛', 3 => '虎', 4 => '兔', 5 => '龙', 6 => '蛇',
            7 => '马', 8 => '羊', 9 => '猴', 10 => '鸡', 11 => '狗', 12 => '猪',
            13 => '鼠', 14 => '牛', 15 => '虎', 16 => '兔', 17 => '龙', 18 => '蛇',
            19 => '马', 20 => '羊', 21 => '猴', 22 => '鸡', 23 => '狗', 24 => '猪',
        ];
        
        $colorMap = [
            1 => '红', 2 => '红', 3 => '蓝', 4 => '蓝', 5 => '绿', 6 => '绿',
            7 => '红', 8 => '红', 9 => '蓝', 10 => '蓝', 11 => '绿', 12 => '绿',
            13 => '红', 14 => '红', 15 => '蓝', 16 => '蓝', 17 => '绿', 18 => '绿',
            19 => '红', 20 => '红', 21 => '蓝', 22 => '蓝', 23 => '绿', 24 => '绿',
        ];
        
        $zodiac = $zodiacMap[$number] ?? '';
        $color = $colorMap[$number] ?? '';
        $size = $number <= 12 ? '小' : '大';
        $evenOdd = $number % 2 == 0 ? '双' : '单';
        
        return [
            'number' => $number,
            'zodiac' => $zodiac,
            'color' => $color,
            'size' => $size,
            'evenOdd' => $evenOdd,
        ];
    }
}

