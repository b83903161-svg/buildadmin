<?php
/**
 * 简化后台菜单结构
 * 只保留：控制台、上下分、代理列表、会员列表、所有用户投注列表、代理管理、开奖管理、系统管理、其他选项
 */

require_once __DIR__ . '/vendor/autoload.php';

use think\facade\Db;
use think\App;

$app = new App(__DIR__);
$app->initialize();

echo "=== 开始简化菜单结构 ===\n\n";

try {
    Db::startTrans();
    
    // 1. 先禁用所有菜单
    echo "1. 禁用所有菜单...\n";
    Db::name('admin_rule')->where('type', 'in', ['menu', 'menu_dir'])->update(['status' => 0]);
    echo "   ✓ 完成\n\n";
    
    // 2. 创建或获取"其他选项"目录
    echo "2. 创建/获取'其他选项'目录...\n";
    $otherMenu = Db::name('admin_rule')->where('name', 'other')->where('type', 'menu_dir')->find();
    if (!$otherMenu) {
        $otherMenuId = Db::name('admin_rule')->insertGetId([
            'pid' => 0,
            'type' => 'menu_dir',
            'title' => '其他选项',
            'name' => 'other',
            'path' => 'other',
            'icon' => 'fa fa-ellipsis-h',
            'menu_type' => 'tab',
            'weigh' => 10,
            'status' => 1,
            'create_time' => time(),
            'update_time' => time(),
        ]);
        echo "   ✓ 创建'其他选项'目录，ID: {$otherMenuId}\n\n";
    } else {
        $otherMenuId = $otherMenu['id'];
        Db::name('admin_rule')->where('id', $otherMenuId)->update(['status' => 1]);
        echo "   ✓ '其他选项'目录已存在，ID: {$otherMenuId}\n\n";
    }
    
    // 3. 启用并调整核心菜单
    echo "3. 启用核心菜单...\n";
    
    // 控制台
    $dashboard = Db::name('admin_rule')->where('name', 'dashboard/dashboard')->find();
    if ($dashboard) {
        Db::name('admin_rule')->where('id', $dashboard['id'])->update([
            'status' => 1,
            'weigh' => 999,
            'pid' => 0,
            'title' => '控制台',
        ]);
        echo "   ✓ 控制台 (weigh: 999)\n";
    }
    
    // 上下分
    $upperlower = Db::name('admin_rule')->where('name', 'upperlower')->find();
    if ($upperlower) {
        Db::name('admin_rule')->where('id', $upperlower['id'])->update([
            'status' => 1,
            'weigh' => 998,
            'pid' => 0,
            'title' => '上下分',
        ]);
        echo "   ✓ 上下分 (weigh: 998)\n";
    }
    
    // 代理列表（使用 auth/admin）
    $agent = Db::name('admin_rule')->where('name', 'auth/admin')->find();
    if ($agent) {
        Db::name('admin_rule')->where('id', $agent['id'])->update([
            'status' => 1,
            'weigh' => 997,
            'pid' => 0,
            'title' => '代理列表',
        ]);
        echo "   ✓ 代理列表 (weigh: 997)\n";
    }
    
    // 会员列表
    $user = Db::name('admin_rule')->where('name', 'user/user')->find();
    if ($user) {
        Db::name('admin_rule')->where('id', $user['id'])->update([
            'status' => 1,
            'weigh' => 996,
            'pid' => 0,
            'title' => '会员列表',
        ]);
        echo "   ✓ 会员列表 (weigh: 996)\n";
    }
    
    // 所有用户投注列表
    $orders = Db::name('admin_rule')->where('name', 'orders')->find();
    if ($orders) {
        Db::name('admin_rule')->where('id', $orders['id'])->update([
            'status' => 1,
            'weigh' => 995,
            'pid' => 0,
            'title' => '所有用户投注列表',
        ]);
        echo "   ✓ 所有用户投注列表 (weigh: 995)\n";
    }
    
    // 代理管理（代理上分）
    $agentmoney = Db::name('admin_rule')->where('name', 'agentmoney')->find();
    if ($agentmoney) {
        Db::name('admin_rule')->where('id', $agentmoney['id'])->update([
            'status' => 1,
            'weigh' => 994,
            'pid' => 0,
            'title' => '代理管理',
        ]);
        echo "   ✓ 代理管理 (weigh: 994)\n";
    }
    
    // 开奖管理
    $lottery = Db::name('admin_rule')->where('name', 'lottery')->find();
    if ($lottery) {
        Db::name('admin_rule')->where('id', $lottery['id'])->update([
            'status' => 1,
            'weigh' => 993,
            'pid' => 0,
            'title' => '开奖管理',
        ]);
        echo "   ✓ 开奖管理 (weigh: 993)\n";
    }
    
    // 系统管理（routine/config 目录或系统设置）
    $system = Db::name('admin_rule')
        ->where(function($query) {
            $query->where('name', 'routine/config')
                  ->whereOr('name', 'like', 'routine%')
                  ->whereOr('title', 'like', '%系统设置%')
                  ->whereOr('title', 'like', '%系统管理%');
        })
        ->where('type', 'menu_dir')
        ->find();
    if ($system) {
        Db::name('admin_rule')->where('id', $system['id'])->update([
            'status' => 1,
            'weigh' => 992,
            'pid' => 0,
            'title' => '系统管理',
        ]);
        echo "   ✓ 系统管理 (weigh: 992)\n";
    } else {
        echo "   ⚠ 未找到系统管理菜单\n";
    }
    
    echo "\n";
    
    // 4. 将不常用的菜单移到"其他选项"下
    echo "4. 移动不常用菜单到'其他选项'...\n";
    
    $otherMenus = [
        ['name' => 'plays', 'title' => '玩法设置', 'weigh' => 100],
        ['name' => 'notification', 'title' => '消息通知管理', 'weigh' => 99],
        ['name' => 'user/group', 'title' => '用户组管理', 'weigh' => 98],
        ['name' => 'chat', 'title' => '聊天消息', 'weigh' => 97],
    ];
    
    foreach ($otherMenus as $menu) {
        $menuItem = Db::name('admin_rule')
            ->where('name', 'like', $menu['name'] . '%')
            ->where('type', 'in', ['menu', 'menu_dir'])
            ->find();
        
        if ($menuItem) {
            Db::name('admin_rule')->where('id', $menuItem['id'])->update([
                'status' => 1,
                'pid' => $otherMenuId,
                'weigh' => $menu['weigh'],
                'title' => $menu['title'],
            ]);
            echo "   ✓ {$menu['title']}\n";
        }
    }
    
    // 权限管理相关（除了 auth/admin）
    $authMenus = Db::name('admin_rule')
        ->where('name', 'like', 'auth/%')
        ->where('name', '<>', 'auth/admin')
        ->where('type', 'menu')
        ->select();
    
    foreach ($authMenus as $authMenu) {
        Db::name('admin_rule')->where('id', $authMenu['id'])->update([
            'status' => 1,
            'pid' => $otherMenuId,
            'weigh' => 96,
        ]);
    }
    if (count($authMenus) > 0) {
        echo "   ✓ 权限管理相关 (" . count($authMenus) . " 项)\n";
    }
    
    // 其他未分类的菜单
    $unclassified = Db::name('admin_rule')
        ->where('type', 'menu')
        ->where('pid', 0)
        ->where('status', 0)
        ->where('name', 'not in', ['dashboard/dashboard', 'upperlower', 'auth/admin', 'user/user', 'orders', 'agentmoney', 'lottery'])
        ->where('name', 'not like', 'routine%')
        ->select();
    
    $weigh = 50;
    foreach ($unclassified as $item) {
        Db::name('admin_rule')->where('id', $item['id'])->update([
            'status' => 1,
            'pid' => $otherMenuId,
            'weigh' => $weigh--,
        ]);
    }
    if (count($unclassified) > 0) {
        echo "   ✓ 其他未分类菜单 (" . count($unclassified) . " 项)\n";
    }
    
    echo "\n";
    
    Db::commit();
    
    echo "=== 菜单简化完成 ===\n\n";
    echo "核心菜单：\n";
    echo "  1. 控制台\n";
    echo "  2. 上下分\n";
    echo "  3. 代理列表\n";
    echo "  4. 会员列表\n";
    echo "  5. 所有用户投注列表\n";
    echo "  6. 代理管理\n";
    echo "  7. 开奖管理\n";
    echo "  8. 系统管理\n";
    echo "  9. 其他选项（包含不常用功能）\n\n";
    echo "请刷新后台页面查看效果！\n";
    
} catch (\Exception $e) {
    Db::rollback();
    echo "错误：" . $e->getMessage() . "\n";
    echo "已回滚所有更改\n";
}
