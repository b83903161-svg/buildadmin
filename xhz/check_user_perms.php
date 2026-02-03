<?php
require 'vendor/autoload.php';

use think\facade\Db;
use think\App;

try {
    $app = new App();
    $app->initialize();

    // 假设登录用户是 ID=1 的管理员
    $adminId = 1;
    $admin = Db::name('admin')->where('id', $adminId)->find();
    
    if (!$admin) {
        echo "找不到管理员ID=$adminId\n";
        exit;
    }

    echo "【管理员信息】\n";
    echo "- ID: {$admin['id']}\n";
    echo "- Username: {$admin['username']}\n";

    // 查看用户所在的分组
    $groups = Db::name('admin_group_access')
        ->where('uid', $admin['id'])
        ->select();

    echo "\n【用户所在分组】\n";
    if (count($groups) == 0) {
        echo "用户未属于任何分组\n";
    } else {
        foreach ($groups as $group) {
            $groupInfo = Db::name('admin_group')->where('id', $group['group_id'])->find();
            echo "✓ 分组ID: {$group['group_id']}, 分组名称: {$groupInfo['name']}\n";
            
            // 查看该分组的权限
            $groupRules = Db::name('admin_group')->where('id', $group['group_id'])->find();
            if ($groupRules && $groupRules['rules']) {
                $ruleIds = explode(',', $groupRules['rules']);
                echo "  分组权限数量: " . count($ruleIds) . "\n";
                
                // 检查全局限额菜单是否在这个分组的权限中
                $globalLimitRule = Db::name('admin_rule')
                    ->where('name', 'globallimit')
                    ->find();
                
                if ($globalLimitRule) {
                    if (in_array($globalLimitRule['id'], $ruleIds)) {
                        echo "  ✓ 该分组已授予全局限额菜单权限\n";
                    } else {
                        echo "  ✗ 该分组未授予全局限额菜单权限，菜单ID: {$globalLimitRule['id']}\n";
                    }
                }
            }
        }
    }

    // 检查全局限额菜单
    echo "\n【全局限额菜单信息】\n";
    $globalLimitMenu = Db::name('admin_rule')
        ->where('name', 'globallimit')
        ->find();
    
    if ($globalLimitMenu) {
        echo "✓ 菜单存在\n";
        echo "  - ID: {$globalLimitMenu['id']}\n";
        echo "  - Title: {$globalLimitMenu['title']}\n";
        echo "  - Path: {$globalLimitMenu['path']}\n";
        echo "  - Component: {$globalLimitMenu['component']}\n";
    } else {
        echo "✗ 菜单不存在\n";
    }

} catch (\Exception $e) {
    echo "错误：" . $e->getMessage() . "\n";
    var_dump($e->getTraceAsString());
}
?>
