<?php

namespace app\common\model;

use think\Model;

/**
 * Orders
 */
class Orders extends Model
{
    // 表名
    protected $name = 'orders';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = true;

    // 字段类型转换
    protected $type = [
        'timestamp' => 'timestamp:Y-m-d H:i:s',
    ];

    /**
     * 订单新增后事件
     */
    public static function onAfterInsert($order): void
    {
        // 如果订单有期号ID，推送订单统计更新
        if (isset($order->lottery_id) && $order->lottery_id > 0) {
            self::broadcastOrderStats($order->lottery_id);
        }
    }

    /**
     * 订单更新后事件
     */
    public static function onAfterUpdate($order): void
    {
        // 如果订单有期号ID，推送订单统计更新
        if (isset($order->lottery_id) && $order->lottery_id > 0) {
            self::broadcastOrderStats($order->lottery_id);
        }
    }

    /**
     * 订单删除后事件
     */
    public static function onAfterDelete($order): void
    {
        // 如果订单有期号ID，推送订单统计更新
        if (isset($order->lottery_id) && $order->lottery_id > 0) {
            self::broadcastOrderStats($order->lottery_id);
        }
    }

    /**
     * 广播订单统计更新
     */
    protected static function broadcastOrderStats(int $lotteryId): void
    {
        try {
            // 检查 Gateway 是否可用
            if (!class_exists('GatewayWorker\Lib\Gateway')) {
                return;
            }

            // 获取订单统计
            $stats = self::getOrderStatsForLottery($lotteryId);

            // 构建消息数据
            $messageData = [
                'type' => 'order-stats-update',
                'data' => [
                    'lottery_id' => $lotteryId,
                    'order_count' => $stats['order_count'],
                    'order_amount' => $stats['order_amount'],
                    'win_amount' => $stats['win_amount'],
                    'lose_amount' => $stats['lose_amount'],
                ],
                'path' => 'worker/Game/orderStats',
                'time' => time(),
            ];

            // 广播给所有在线用户
            \GatewayWorker\Lib\Gateway::sendToAll(json_encode($messageData, JSON_UNESCAPED_UNICODE));
        } catch (\Exception $e) {
            // 记录错误但不影响主流程
            \think\facade\Log::error('广播订单统计更新失败：' . $e->getMessage());
        }
    }

    /**
     * 获取指定期号的订单统计
     */
    protected static function getOrderStatsForLottery(int $lotteryId): array
    {
        // 查询本期订单（排除机器人订单，robot_order=1 是机器人订单）
        $orders = self::where('lottery_id', $lotteryId)
            ->where('robot_order', '!=', '1')
            ->select();

        $orderCount = count($orders);
        $orderAmount = '0.00';
        $winAmount = '0.00';
        $loseAmount = '0.00';

        foreach ($orders as $order) {
            // 订单金额
            $amount = (float)($order->pay ?? 0);
            if ($amount <= 0) {
                $amount = (float)($order->money ?? 0);
            }
            $orderAmount = bcadd($orderAmount, (string)$amount, 2);

            // 赢取金额（result > 0 的订单）
            $result = (float)($order->result ?? 0);
            if (bccomp((string)$result, '0', 2) > 0) {
                $winAmount = bcadd($winAmount, (string)$result, 2);
            } elseif (bccomp((string)$result, '0', 2) < 0) {
                // 亏损金额（result < 0 的订单，取绝对值）
                $loseAmount = bcadd($loseAmount, (string)abs($result), 2);
            }
        }

        return [
            'order_count' => $orderCount,
            'order_amount' => $orderAmount,
            'win_amount' => $winAmount,
            'lose_amount' => $loseAmount,
        ];
    }

    public function games(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(\app\common\model\Games::class, 'games_id', 'id');
    }

    public function lottery(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(\app\common\model\Lottery::class, 'lottery_id', 'id');
    }

    public function user(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(\app\common\model\User::class, 'user_id', 'id');
    }
}