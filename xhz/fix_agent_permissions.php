<?php
/**
 * 修复代理权限 - 确保代理有完整的上下分权限
 */
use think\facade\Db;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/vendor/topthink/framework/src/think/App.php';

$app = new \think\App(__DIR__);
$app->initialize();

echo "========== 修复代理权限 ==========\n\n";

// 1. 检查并添加 agentMoney 的子权限
echo "=== 步骤1: 检查代理上分子权限 ===\n";

$agentMoneyMenu = Db::name('admin_rule')->where('name', 'agentmoney')->find();
if (!$agentMoneyMenu) {
    $agentMoneyMenu = Db::name('admin_rule')->where('name', 'agentMoney')->find();
}

if ($agentMoneyMenu) {
    echo "代理上分菜单ID: {$agentMoneyMenu['id']}\n";
    
    $subRules = [
        ['name' => 'agentMoney/index', 'title' => '查看'],
        ['name' => 'agentMoney/addMoney', 'title' => '上分'],
        ['name' => 'agentMoney/subMoney', 'title' => '下分'],
        ['name' => 'agentMoney/myBalance', 'title' => '我的余额'],
        ['name' => 'agentMoney/logs', 'title' => '记录'],
    ];
    
    foreach ($subRules as $rule) {
        $exists = Db::name('admin_rule')->where('name', $rule['name'])->find();
        if (!$exists) {
            $insertId = Db::name('admin_rule')->insertGetId([
                'pid' => $agentMoneyMenu['id'],
                'type' => 'button',
                'title' => $rule['title'],
                'name' => $rule['name'],
                'path' => '',
                'icon' => '',
                'menu_type' => null,
                'url' => '',
                'component' => '',
                'keepalive' => 0,
                'extend' => 'none',
                'remark' => '',
                'weigh' => 0,
                'status' => 1,
                'update_time' => time(),
                'create_time' => time(),
            ]);
            echo "  创建: {$rule['title']} ({$rule['name']}) ID:{$insertId}\n";
        } else {
            echo "  已存在: {$rule['title']} ({$rule['name']}) ID:{$exists['id']}\n";
        }
    }
} else {
    echo "警告：找不到代理上分菜单\n";
}

// 2. 更新代理角色组权限
echo "\n=== 步骤2: 更新代理角色组权限 ===\n";

// 一级代理需要的所有权限
$level1RuleNames = [
    // 基础
    'dashboard', 'dashboard/index',
    // 用户管理（给会员上分）
    'user', 'user/user', 'user/user/index', 'user/user/add', 'user/user/edit', 'user/user/del',
    'user/moneyLog', 'user/moneyLog/index', 'user/moneyLog/add',
    'user/User/generate',
    // 上下分（审核会员申请、直接给会员上下分）
    'upperlower', 'upperlower/index', 'upperlower/approve', 'upperlower/reject',
    'upperlower/directUpper', 'upperlower/directLower',
    // 代理上分（给下级代理上分）- 一级代理可以给二级代理上分
    'agentmoney', 'agentMoney/index', 'agentMoney/addMoney', 'agentMoney/subMoney', 
    'agentMoney/myBalance', 'agentMoney/logs',
    // 投注记录
    'orders', 'orders/index',
    // 代理管理（创建下级代理）
    'agent', 'agent/index', 'agent/add', 'agent/edit',
];

$level1RuleIds = Db::name('admin_rule')->whereIn('name', $level1RuleNames)->column('id');
$level1RuleIdsStr = implode(',', $level1RuleIds);
echo "一级代理权限IDs({count}个): {$level1RuleIdsStr}\n";
Db::name('admin_group')->where('id', 5)->update(['rules' => $level1RuleIdsStr]);
echo "更新一级代理(ID:5)权限完成\n";

// 二级代理权限（可以给三级代理上分，可以给会员上分）
$level2RuleNames = [
    'dashboard', 'dashboard/index',
    'user', 'user/user', 'user/user/index', 'user/user/add', 'user/user/edit', 'user/user/del',
    'user/moneyLog', 'user/moneyLog/index', 'user/moneyLog/add',
    'user/User/generate',
    'upperlower', 'upperlower/index', 'upperlower/approve', 'upperlower/reject',
    'upperlower/directUpper', 'upperlower/directLower',
    // 二级代理也可以给三级代理上分
    'agentmoney', 'agentMoney/index', 'agentMoney/addMoney', 'agentMoney/subMoney',
    'agentMoney/myBalance', 'agentMoney/logs',
    'orders', 'orders/index',
    // 二级代理可以创建三级代理
    'agent', 'agent/index', 'agent/add', 'agent/edit',
];

$level2RuleIds = Db::name('admin_rule')->whereIn('name', $level2RuleNames)->column('id');
$level2RuleIdsStr = implode(',', $level2RuleIds);
Db::name('admin_group')->where('id', 6)->update(['rules' => $level2RuleIdsStr]);
echo "更新二级代理(ID:6)权限完成\n";

// 三级代理权限（只能给会员上分，不能创建下级代理）
$level3RuleNames = [
    'dashboard', 'dashboard/index',
    'user', 'user/user', 'user/user/index', 'user/user/add', 'user/user/edit',
    'user/moneyLog', 'user/moneyLog/index',
    'user/User/generate',
    'upperlower', 'upperlower/index', 'upperlower/approve', 'upperlower/reject',
    'upperlower/directUpper', 'upperlower/directLower',
    // 三级代理只能查看自己余额
    'agentmoney', 'agentMoney/myBalance',
    'orders', 'orders/index',
];

$level3RuleIds = Db::name('admin_rule')->whereIn('name', $level3RuleNames)->column('id');
$level3RuleIdsStr = implode(',', $level3RuleIds);
Db::name('admin_group')->where('id', 7)->update(['rules' => $level3RuleIdsStr]);
echo "更新三级代理(ID:7)权限完成\n";

// 3. 检查一级代理的权限详情
echo "\n=== 步骤3: 验证权限 ===\n";
$group = Db::name('admin_group')->where('id', 5)->find();
if ($group) {
    $ruleIds = explode(',', $group['rules'] ?? '');
    $ruleIds = array_filter($ruleIds);
    if ($ruleIds) {
        $ruleList = Db::name('admin_rule')->whereIn('id', $ruleIds)->field('id, title, name')->select()->toArray();
        echo "一级代理权限列表:\n";
        foreach ($ruleList as $r) {
            echo "  - {$r['title']} ({$r['name']})\n";
        }
    }
}

echo "\n========== 完成 ==========\n";

// 显示当前代理账号状态
echo "\n=== 当前代理账号 ===\n";
$admins = Db::name('admin')
    ->alias('a')
    ->leftJoin('admin_group_access aga', 'a.id = aga.uid')
    ->leftJoin('admin_group g', 'aga.group_id = g.id')
    ->field('a.id, a.username, a.nickname, a.level, a.parent_id, a.money, g.name as group_name')
    ->order('a.id')
    ->select()->toArray();

foreach ($admins as $admin) {
    $levelName = match((int)$admin['level']) {
        0 => '超管',
        1 => '一级代理',
        2 => '二级代理',
        3 => '三级代理',
        default => '未知'
    };
    echo "ID:{$admin['id']} | {$admin['username']} | {$levelName} | 上级:{$admin['parent_id']} | 余额:{$admin['money']} | 角色:{$admin['group_name']}\n";
}

echo "\n提示：请使用超管账号给一级代理上分，然后一级代理就可以给下级代理/会员上分了！\n";
