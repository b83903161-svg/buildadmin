<?php
// 修复代理系统
use think\facade\Db;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/vendor/topthink/framework/src/think/App.php';

$app = new \think\App(__DIR__);
$app->initialize();

echo "=== 当前管理员-角色关联 ===\n";
$relations = Db::name('admin')
    ->alias('a')
    ->leftJoin('admin_group_access aga', 'a.id = aga.uid')
    ->leftJoin('admin_group g', 'aga.group_id = g.id')
    ->field('a.id, a.username, a.nickname, a.level, a.parent_id, a.money, g.id as group_id, g.name as group_name')
    ->order('a.id')
    ->select()->toArray();
foreach ($relations as $rel) {
    echo "ID:{$rel['id']} | {$rel['username']} | Level:{$rel['level']} | 上级:{$rel['parent_id']} | 余额:{$rel['money']} | 角色:{$rel['group_name']}(GID:{$rel['group_id']})\n";
}

echo "\n=== 所有菜单 ===\n";
$rules = Db::name('admin_rule')
    ->where('status', 'normal')
    ->field('id, pid, title, name, type')
    ->order('weigh', 'desc')
    ->order('id', 'asc')
    ->select()->toArray();
foreach ($rules as $rule) {
    $typeName = match($rule['type']) {
        'menu' => '[菜单]',
        'menu_dir' => '[目录]',
        'button' => '[按钮]',
        default => "[{$rule['type']}]"
    };
    $indent = str_repeat('  ', $rule['pid'] > 0 ? 1 : 0);
    echo "{$indent}ID:{$rule['id']} | PID:{$rule['pid']} | {$typeName} {$rule['title']} | {$rule['name']}\n";
}

echo "\n=== 一级代理角色组权限详情 ===\n";
$group = Db::name('admin_group')->where('id', 5)->find();
if ($group) {
    $ruleIds = explode(',', $group['rules'] ?? '');
    $ruleIds = array_filter($ruleIds);
    if ($ruleIds) {
        $ruleList = Db::name('admin_rule')->whereIn('id', $ruleIds)->field('id, title, name')->select()->toArray();
        echo "一级代理可访问的菜单:\n";
        foreach ($ruleList as $r) {
            echo "  - {$r['title']} ({$r['name']})\n";
        }
    }
}

echo "\n完成\n";
