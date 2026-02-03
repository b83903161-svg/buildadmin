<?php
require_once __DIR__ . '/vendor/autoload.php';

use think\facade\Db;
use think\App;

$app = new App(__DIR__);
$app->initialize();

echo "=== 当前启用的菜单 ===\n\n";

$menus = Db::name('admin_rule')
    ->where('type', 'in', ['menu', 'menu_dir'])
    ->where('status', 1)
    ->field('id, pid, title, name, type, weigh')
    ->order('weigh desc')
    ->order('id asc')
    ->select();

foreach ($menus as $m) {
    $indent = str_repeat('  ', $m['pid'] > 0 ? 1 : 0);
    echo "{$indent}[{$m['type']}] {$m['title']} ({$m['name']}) - weigh: {$m['weigh']}\n";
}

echo "\n=== 查找控制台和系统管理 ===\n\n";

// 查找控制台
$dashboard = Db::name('admin_rule')->where('name', 'like', '%dashboard%')->select();
echo "控制台相关菜单:\n";
foreach ($dashboard as $d) {
    echo "  - ID:{$d['id']}, name:{$d['name']}, title:{$d['title']}, type:{$d['type']}, status:{$d['status']}\n";
}

// 查找系统管理
$system = Db::name('admin_rule')->where('name', 'like', '%routine%')->orWhere('name', 'like', '%config%')->select();
echo "\n系统管理相关菜单:\n";
foreach ($system as $s) {
    echo "  - ID:{$s['id']}, name:{$s['name']}, title:{$s['title']}, type:{$s['type']}, status:{$s['status']}\n";
}
