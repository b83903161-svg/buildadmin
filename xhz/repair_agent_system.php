<?php
/**
 * 修复代理系统
 * 1. 修正代理level字段
 * 2. 设置正确的parent_id
 * 3. 添加完整的权限
 */
use think\facade\Db;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/vendor/topthink/framework/src/think/App.php';

$app = new \think\App(__DIR__);
$app->initialize();

echo "========== 开始修复代理系统 ==========\n\n";

// 1. 首先检查并创建代理需要的菜单权限
echo "=== 步骤1: 检查/创建代理权限菜单 ===\n";

// 找到上下分菜单ID
$upperlowerMenu = Db::name('admin_rule')->where('name', 'upperlower')->find();
if (!$upperlowerMenu) {
    echo "警告：找不到上下分菜单\n";
} else {
    echo "上下分菜单ID: {$upperlowerMenu['id']}\n";
    
    // 检查是否有子权限
    $subRules = [
        ['name' => 'upperlower/index', 'title' => '查看', 'type' => 'button'],
        ['name' => 'upperlower/approve', 'title' => '通过', 'type' => 'button'],
        ['name' => 'upperlower/reject', 'title' => '拒绝', 'type' => 'button'],
        ['name' => 'upperlower/directUpper', 'title' => '直接上分', 'type' => 'button'],
        ['name' => 'upperlower/directLower', 'title' => '直接下分', 'type' => 'button'],
    ];
    
    foreach ($subRules as $rule) {
        $exists = Db::name('admin_rule')->where('name', $rule['name'])->find();
        if (!$exists) {
            $insertId = Db::name('admin_rule')->insertGetId([
                'pid' => $upperlowerMenu['id'],
                'type' => $rule['type'],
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
            echo "  创建权限: {$rule['title']} ({$rule['name']}) ID:{$insertId}\n";
        } else {
            echo "  已存在: {$rule['title']} ({$rule['name']}) ID:{$exists['id']}\n";
        }
    }
}

// 找到代理上分菜单
$agentMoneyMenu = Db::name('admin_rule')->where('name', 'agentMoney')->find();
if (!$agentMoneyMenu) {
    // 创建代理上分菜单
    $agentMenuDir = Db::name('admin_rule')->where('name', 'menu_agent')->find();
    $parentId = $agentMenuDir ? $agentMenuDir['id'] : 0;
    
    $agentMoneyId = Db::name('admin_rule')->insertGetId([
        'pid' => $parentId,
        'type' => 'menu',
        'title' => '💵 代理上分',
        'name' => 'agentMoney',
        'path' => 'agentmoney',
        'icon' => 'fa fa-money',
        'menu_type' => 'tab',
        'url' => '',
        'component' => '/src/views/backend/agentmoney/index.vue',
        'keepalive' => 0,
        'extend' => 'none',
        'remark' => '',
        'weigh' => 0,
        'status' => 'normal',
        'update_time' => time(),
        'create_time' => time(),
    ]);
    echo "创建代理上分菜单 ID:{$agentMoneyId}\n";
    
    // 创建子权限
    $agentMoneySubRules = [
        ['name' => 'agentMoney/index', 'title' => '查看'],
        ['name' => 'agentMoney/addMoney', 'title' => '上分'],
        ['name' => 'agentMoney/subMoney', 'title' => '下分'],
        ['name' => 'agentMoney/myBalance', 'title' => '我的余额'],
        ['name' => 'agentMoney/logs', 'title' => '记录'],
    ];
    foreach ($agentMoneySubRules as $rule) {
        $insertId = Db::name('admin_rule')->insertGetId([
            'pid' => $agentMoneyId,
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
            'status' => 'normal',
            'update_time' => time(),
            'create_time' => time(),
        ]);
        echo "  创建权限: {$rule['title']} ({$rule['name']}) ID:{$insertId}\n";
    }
} else {
    echo "代理上分菜单已存在 ID:{$agentMoneyMenu['id']}\n";
}

// 2. 更新代理角色组权限
echo "\n=== 步骤2: 更新代理角色组权限 ===\n";

// 获取所有代理需要的权限ID
$agentRuleNames = [
    // 基础
    'dashboard', 'dashboard/index',
    // 用户管理
    'user', 'user/user', 'user/user/index', 'user/user/add', 'user/user/edit', 'user/user/del',
    'user/moneyLog', 'user/moneyLog/index', 'user/moneyLog/add',
    'user/User/generate',
    // 上下分
    'upperlower', 'upperlower/index', 'upperlower/approve', 'upperlower/reject',
    'upperlower/directUpper', 'upperlower/directLower',
    // 代理上分（超管给代理）
    'agentMoney', 'agentMoney/index', 'agentMoney/addMoney', 'agentMoney/subMoney', 
    'agentMoney/myBalance', 'agentMoney/logs',
    // 投注记录
    'orders', 'orders/index',
    // 代理管理（仅限可以创建下级代理的）
    'agent', 'agent/index', 'agent/add',
];

$ruleIds = Db::name('admin_rule')
    ->whereIn('name', $agentRuleNames)
    ->column('id');

$ruleIdsStr = implode(',', $ruleIds);
echo "代理权限IDs: {$ruleIdsStr}\n";

// 更新一级代理权限
Db::name('admin_group')->where('id', 5)->update(['rules' => $ruleIdsStr]);
echo "更新一级代理(ID:5)权限\n";

// 二级代理（不能再创建代理，只能管理会员）
$level2RuleNames = [
    'dashboard', 'dashboard/index',
    'user', 'user/user', 'user/user/index', 'user/user/add', 'user/user/edit', 'user/user/del',
    'user/moneyLog', 'user/moneyLog/index', 'user/moneyLog/add',
    'user/User/generate',
    'upperlower', 'upperlower/index', 'upperlower/approve', 'upperlower/reject',
    'upperlower/directUpper', 'upperlower/directLower',
    'agentMoney', 'agentMoney/index', 'agentMoney/myBalance', 'agentMoney/logs',
    'orders', 'orders/index',
];
$level2RuleIds = Db::name('admin_rule')->whereIn('name', $level2RuleNames)->column('id');
$level2RuleIdsStr = implode(',', $level2RuleIds);
Db::name('admin_group')->where('id', 6)->update(['rules' => $level2RuleIdsStr]);
echo "更新二级代理(ID:6)权限\n";

// 三级代理（仅会员管理）
$level3RuleNames = [
    'dashboard', 'dashboard/index',
    'user', 'user/user', 'user/user/index', 'user/user/add', 'user/user/edit',
    'user/moneyLog', 'user/moneyLog/index',
    'user/User/generate',
    'upperlower', 'upperlower/index', 'upperlower/approve', 'upperlower/reject',
    'upperlower/directUpper', 'upperlower/directLower',
    'agentMoney', 'agentMoney/myBalance',
    'orders', 'orders/index',
];
$level3RuleIds = Db::name('admin_rule')->whereIn('name', $level3RuleNames)->column('id');
$level3RuleIdsStr = implode(',', $level3RuleIds);
Db::name('admin_group')->where('id', 7)->update(['rules' => $level3RuleIdsStr]);
echo "更新三级代理(ID:7)权限\n";

// 3. 修正代理账号的level字段
echo "\n=== 步骤3: 修正代理账号level字段 ===\n";

// 根据角色组设置正确的level
$admins = Db::name('admin')
    ->alias('a')
    ->leftJoin('admin_group_access aga', 'a.id = aga.uid')
    ->field('a.id, a.username, a.level, aga.group_id')
    ->where('a.id', '>', 1)
    ->select()->toArray();

foreach ($admins as $admin) {
    $correctLevel = match((int)$admin['group_id']) {
        5 => 1, // 一级代理
        6 => 2, // 二级代理
        7 => 3, // 三级代理
        default => 0
    };
    
    if ($admin['level'] != $correctLevel) {
        Db::name('admin')->where('id', $admin['id'])->update(['level' => $correctLevel]);
        echo "修正 {$admin['username']}(ID:{$admin['id']}) level: {$admin['level']} -> {$correctLevel}\n";
    } else {
        echo "{$admin['username']}(ID:{$admin['id']}) level正确: {$admin['level']}\n";
    }
}

// 4. 设置一级代理的parent_id为1（超管）
echo "\n=== 步骤4: 设置代理上级关系 ===\n";
$level1Agents = Db::name('admin')
    ->alias('a')
    ->leftJoin('admin_group_access aga', 'a.id = aga.uid')
    ->where('aga.group_id', 5)
    ->where('a.parent_id', 0)
    ->column('a.id');

if ($level1Agents) {
    Db::name('admin')->whereIn('id', $level1Agents)->update(['parent_id' => 1]);
    echo "设置一级代理上级为超管(ID:1): " . implode(',', $level1Agents) . "\n";
}

echo "\n========== 修复完成 ==========\n";

// 最终检查
echo "\n=== 最终状态 ===\n";
$finalAdmins = Db::name('admin')
    ->alias('a')
    ->leftJoin('admin_group_access aga', 'a.id = aga.uid')
    ->leftJoin('admin_group g', 'aga.group_id = g.id')
    ->field('a.id, a.username, a.nickname, a.level, a.parent_id, a.money, g.name as group_name')
    ->order('a.id')
    ->select()->toArray();

foreach ($finalAdmins as $admin) {
    $levelName = match((int)$admin['level']) {
        0 => '超管',
        1 => '一级代理',
        2 => '二级代理',
        3 => '三级代理',
        default => '未知'
    };
    echo "ID:{$admin['id']} | {$admin['username']} | {$admin['nickname']} | {$levelName}(L:{$admin['level']}) | 上级:{$admin['parent_id']} | 余额:{$admin['money']} | 角色:{$admin['group_name']}\n";
}
