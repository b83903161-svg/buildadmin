<?php
require 'vendor/autoload.php';

use think\facade\Db;
use think\App;

try {
    $app = new App();
    $app->initialize();

    // 查看全局限额菜单
    $menu = Db::name('admin_rule')
        ->where('name', 'globallimit')
        ->find();

    if ($menu) {
        echo "✓ 菜单存在\n\n";
        echo "菜单详细信息：\n";
        echo "ID: " . $menu['id'] . "\n";
        echo "name: " . $menu['name'] . "\n";
        echo "title: " . $menu['title'] . "\n";
        echo "path: " . $menu['path'] . "\n";
        echo "type: " . $menu['type'] . "\n";
        echo "menu_type: " . $menu['menu_type'] . "\n";
        echo "component: " . $menu['component'] . "\n";
        echo "icon: " . $menu['icon'] . "\n";
        echo "\n";

        // 检查子菜单/权限规则
        $children = Db::name('admin_rule')
            ->where('pid', $menu['id'])
            ->select();
        
        echo "子菜单/权限规则数量：" . count($children) . "\n\n";
        foreach ($children as $child) {
            echo "- name: {$child['name']}, type: {$child['type']}, title: {$child['title']}\n";
        }
    } else {
        echo "✗ 菜单不存在\n";
        
        // 查看是否有类似的名称
        $similar = Db::name('admin_rule')
            ->where('name', 'like', '%global%')
            ->select();
        
        if (count($similar) > 0) {
            echo "\n找到类似的菜单：\n";
            foreach ($similar as $item) {
                echo "- id: {$item['id']}, name: {$item['name']}, title: {$item['title']}, type: {$item['type']}\n";
            }
        } else {
            echo "\n没有找到类似的菜单\n";
        }
    }

    echo "\n\n=== 前端路由生成参考 ===\n";
    echo "如果菜单存在且配置正确，前端路由应该是：\n";
    if ($menu) {
        $finalPath = '/admin/' . ltrim($menu['path'], '/');
        echo "前端路由 path: $finalPath\n";
        echo "component: " . $menu['component'] . "\n";
        echo "\n前端应该能找到这个component: viewsComponent['" . $menu['component'] . "']\n";
    }
} catch (\Exception $e) {
    echo "错误：" . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}
?>
