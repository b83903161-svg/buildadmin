<?php
require 'vendor/autoload.php';

use think\facade\Db;
use think\App;

try {
    $app = new App();
    $app->initialize();

    // 直接查询菜单
    $menus = Db::name('admin_rule')
        ->where('status', 1)
        ->where('pid', 0)
        ->order('weigh', 'desc')
        ->order('id', 'asc')
        ->select();
    
    echo "【后端菜单列表（直接查询）】\n";
    echo "总菜单数: " . count($menus) . "\n\n";
    
    foreach ($menus as $menu) {
        echo "菜单: {$menu['title']} (name: {$menu['name']})\n";
        echo "  - id: {$menu['id']}\n";
        echo "  - path: {$menu['path']}\n";
        echo "  - component: " . ($menu['component'] ?? 'N/A') . "\n";
        echo "  - type: {$menu['type']}\n";
        
        // 获取子菜单
        $children = Db::name('admin_rule')
            ->where('pid', $menu['id'])
            ->where('status', 1)
            ->select();
        
        if (count($children) > 0) {
            echo "  - 子项数: " . count($children) . "\n";
            foreach ($children as $child) {
                echo "    - {$child['name']} ({$child['title']}) [type: {$child['type']}]\n";
            }
        }
        echo "\n";
    }

    // 检查全局限额菜单
    $globalLimitMenu = Db::name('admin_rule')
        ->where('name', 'globallimit')
        ->find();
    
    if ($globalLimitMenu) {
        echo "✓ 全局限额菜单存在且配置信息：\n";
        echo "  - ID: {$globalLimitMenu['id']}\n";
        echo "  - Title: {$globalLimitMenu['title']}\n";
        echo "  - Path: {$globalLimitMenu['path']}\n";
        echo "  - Component: {$globalLimitMenu['component']}\n";
        echo "  - Type: {$globalLimitMenu['type']}\n";
        echo "  - Status: {$globalLimitMenu['status']}\n";
    } else {
        echo "✗ 全局限额菜单不存在\n";
    }

} catch (\Exception $e) {
    echo "错误：" . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}
?>
