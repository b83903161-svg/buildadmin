<?php
// 快速测试 Dashboard 统计逻辑

require 'think';

use think\facade\Db;

// 获取时间范围（模仿 Dashboard::getTodayTimeRange）
$start = strtotime(date('Y-m-d 06:00:00'));
$end = strtotime(date('Y-m-d', strtotime('+1 day')) . ' 05:59:59') + 59;

echo "=== 时间范围 ===\n";
echo "Start: " . date('Y-m-d H:i:s', $start) . " ($start)\n";
echo "End: " . date('Y-m-d H:i:s', $end) . " ($end)\n\n";

// 检查 upperlower 表数据
echo "=== upperlower 表数据 ===\n";
$totalCount = Db::name('upperlower')->count();
echo "总数据条数: $totalCount\n";

$todayCount = Db::name('upperlower')
    ->where('create_time', '>=', $start)
    ->where('create_time', '<=', $end)
    ->count();
echo "今日数据条数（秒级）: $todayCount\n";

$todayCountMs = Db::name('upperlower')
    ->where('create_time', '>=', $start * 1000)
    ->where('create_time', '<=', $end * 1000)
    ->count();
echo "今日数据条数（毫秒级）: $todayCountMs\n";

if ($totalCount > 0) {
    // 看一个示例记录
    $sample = Db::name('upperlower')->find();
    echo "\n示例记录:\n";
    echo "ID: " . $sample['id'] . "\n";
    echo "create_time: " . $sample['create_time'] . " (类型: " . gettype($sample['create_time']) . ")\n";
    echo "type: " . $sample['type'] . "\n";
    echo "money: " . $sample['money'] . "\n";
    echo "status: " . $sample['status'] . "\n";
}

// 计算上下分统计
echo "\n=== 上下分统计 ===\n";

$upperReq = Db::name('upperlower')
    ->where('create_time', '>=', $start)
    ->where('create_time', '<=', $end)
    ->where('type', '1')
    ->sum('money');
echo "今日上分请求（秒级）: " . ($upperReq ?: 0) . "\n";

$lowerReq = Db::name('upperlower')
    ->where('create_time', '>=', $start)
    ->where('create_time', '<=', $end)
    ->where('type', '2')
    ->sum('money');
echo "今日下分请求（秒级）: " . ($lowerReq ?: 0) . "\n";

$upperApproved = Db::name('upperlower')
    ->where('create_time', '>=', $start)
    ->where('create_time', '<=', $end)
    ->where('status', '1')
    ->where('type', '1')
    ->sum('money');
echo "今日上分通过（秒级）: " . ($upperApproved ?: 0) . "\n";

// 计算用户余额总和
echo "\n=== 用户余额 ===\n";
$sumMoney = Db::name('user')->where('robot', '0')->sum('money');
echo "用户余额总和（原始）: " . ($sumMoney ?: 0) . "\n";
if ($sumMoney && abs($sumMoney) > 100000) {
    echo "用户余额总和（转换为元）: " . bcdiv((string)$sumMoney, '100', 2) . "\n";
}
