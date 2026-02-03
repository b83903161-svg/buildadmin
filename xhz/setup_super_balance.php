<?php
/**
 * 设置超管初始余额
 */
use think\facade\Db;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/vendor/topthink/framework/src/think/App.php';

$app = new \think\App(__DIR__);
$app->initialize();

echo "=== 设置超管初始余额 ===\n";

// 给超管设置100万初始余额
$superAdminId = 1;
$initialBalance = 1000000.00;

$admin = Db::name('admin')->where('id', $superAdminId)->find();
if ($admin) {
    Db::name('admin')->where('id', $superAdminId)->update(['money' => $initialBalance]);
    echo "超管({$admin['username']})余额已设置为: " . number_format($initialBalance, 2) . " 元\n";
} else {
    echo "找不到超管账号\n";
}

// 显示所有账号余额
echo "\n=== 当前所有账号余额 ===\n";
$admins = Db::name('admin')
    ->field('id, username, nickname, level, parent_id, money')
    ->order('id')
    ->select()->toArray();

$levelNames = [0 => '超管', 1 => '一级代理', 2 => '二级代理', 3 => '三级代理'];

foreach ($admins as $a) {
    $level = $levelNames[$a['level']] ?? '未知';
    $parentInfo = $a['parent_id'] > 0 ? "上级ID:{$a['parent_id']}" : "无上级";
    echo "ID:{$a['id']} | {$a['username']} | {$level} | {$parentInfo} | 余额:" . number_format($a['money'], 2) . "元\n";
}

echo "\n完成！\n";
echo "现在超管可以登录后台，给一级代理上分了。\n";
