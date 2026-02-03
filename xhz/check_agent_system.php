<?php
// 检查代理系统配置
use think\facade\Db;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/vendor/topthink/framework/src/think/App.php';

$app = new \think\App(__DIR__);
$app->initialize();

echo "=== 管理员/代理账号 ===\n";
$admins = Db::name('admin')->order('id')->select()->toArray();
foreach ($admins as $admin) {
    $levelName = match((int)($admin['level'] ?? 0)) {
        0 => '超管',
        1 => '一级代理',
        2 => '二级代理',
        3 => '三级代理',
        default => '未知'
    };
    echo "ID:{$admin['id']} | {$admin['username']} | {$admin['nickname']} | {$levelName} | 上级:" . ($admin['parent_id'] ?? 0) . " | 余额:" . ($admin['money'] ?? 0) . " | 状态:{$admin['status']}\n";
}

echo "\n=== 代理角色组 ===\n";
$groups = Db::name('admin_group')->where('id', '>=', 5)->whereOr('name', 'like', '%代理%')->select()->toArray();
foreach ($groups as $group) {
    $rulesCount = !empty($group['rules']) ? substr_count($group['rules'], ',') + 1 : 0;
    echo "ID:{$group['id']} | {$group['name']} | 规则数:{$rulesCount}\n";
    echo "  规则IDs: " . ($group['rules'] ?? 'null') . "\n";
}

echo "\n=== 代理相关菜单 ===\n";
$rules = Db::name('admin_rule')
    ->where('status', 'normal')
    ->where(function($query) {
        $query->whereLike('title', '%agent%')
              ->whereOrLike('title', '%Agent%')
              ->whereOrLike('title', '%代理%')
              ->whereOrLike('title', '%上下分%')
              ->whereOrLike('title', '%用户%')
              ->whereOrLike('name', '%agent%')
              ->whereOrLike('name', '%Agent%')
              ->whereOrLike('name', '%upperlower%')
              ->whereOrLike('name', '%Upperlower%');
    })
    ->order('weigh', 'desc')
    ->order('id', 'asc')
    ->select()->toArray();
foreach ($rules as $rule) {
    $typeName = match($rule['type']) {
        'menu' => '菜单',
        'menu_dir' => '目录',
        'button' => '按钮',
        default => $rule['type']
    };
    echo "ID:{$rule['id']} | PID:{$rule['pid']} | [{$typeName}] {$rule['title']} | {$rule['name']}\n";
}

echo "\n=== 管理员-角色关联 ===\n";
$relations = Db::name('admin')
    ->alias('a')
    ->leftJoin('admin_group_access aga', 'a.id = aga.uid')
    ->leftJoin('admin_group g', 'aga.group_id = g.id')
    ->field('a.id, a.username, a.nickname, a.level, g.id as group_id, g.name as group_name')
    ->order('a.id')
    ->select()->toArray();
foreach ($relations as $rel) {
    echo "管理员:{$rel['username']}(ID:{$rel['id']}) | Level:" . ($rel['level'] ?? 0) . " | 角色:{$rel['group_name']}(ID:{$rel['group_id']})\n";
}

echo "\n完成检查\n";
