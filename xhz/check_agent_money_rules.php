<?php
use think\facade\Db;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/vendor/topthink/framework/src/think/App.php';

$app = new \think\App(__DIR__);
$app->initialize();

echo "=== 代理上分菜单权限 ===\n";
$agentMoneyRules = Db::name('admin_rule')->where('name', 'like', 'agentMoney%')->select()->toArray();
foreach ($agentMoneyRules as $r) {
    echo "ID:{$r['id']} | PID:{$r['pid']} | {$r['title']} | {$r['name']}\n";
}

// 检查是否需要添加子权限
if (count($agentMoneyRules) < 6) {
    echo "\n需要添加代理上分子权限...\n";
    
    $parentId = null;
    foreach ($agentMoneyRules as $r) {
        if ($r['name'] === 'agentMoney') {
            $parentId = $r['id'];
            break;
        }
    }
    
    if ($parentId) {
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
                    'pid' => $parentId,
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
                echo "  创建权限: {$rule['title']} ({$rule['name']}) ID:{$insertId}\n";
            }
        }
    }
}

// 更新代理组权限
echo "\n=== 更新代理组权限 ===\n";

// 获取所有代理相关权限
$allAgentRules = Db::name('admin_rule')
    ->where(function($q) {
        $q->whereIn('name', [
            'dashboard', 'dashboard/index',
            'user', 'user/user', 'user/user/index', 'user/user/add', 'user/user/edit', 'user/user/del',
            'user/moneyLog', 'user/moneyLog/index', 'user/moneyLog/add',
            'user/User/generate',
            'orders', 'orders/index',
            'agent', 'agent/index', 'agent/add',
        ])
        ->whereOrLike('name', 'upperlower%')
        ->whereOrLike('name', 'agentMoney%');
    })
    ->column('id');

$ruleIds = implode(',', $allAgentRules);
echo "代理权限IDs: {$ruleIds}\n";

// 更新一级代理权限
Db::name('admin_group')->where('id', 5)->update(['rules' => $ruleIds]);
echo "已更新一级代理(ID:5)权限\n";

// 显示最终结果
echo "\n=== 一级代理最终权限 ===\n";
$group = Db::name('admin_group')->where('id', 5)->find();
$finalRuleIds = explode(',', $group['rules']);
$finalRules = Db::name('admin_rule')->whereIn('id', $finalRuleIds)->column('title', 'name');
foreach ($finalRules as $name => $title) {
    echo "  {$title} ({$name})\n";
}
