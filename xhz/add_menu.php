<?php
// 添加全局限额菜单到数据库

require 'vendor/autoload.php';

use think\facade\Db;
use think\App;

// 初始化 ThinkPHP 应用
$app = new App();
$app->initialize();

try {
    // 检查菜单是否已存在
    $exists = Db::name('admin_rule')
        ->where('name', 'globallimit')
        ->find();
    
    if ($exists) {
        echo "菜单已存在，跳过添加\n";
    } else {
        // 插入菜单项
        $menuId = Db::name('admin_rule')->insertGetId([
            'pid' => 0,
            'name' => 'globallimit',
            'title' => '全局限额',
            'icon' => 'el-icon-setting',
            'path' => 'global_limit/index',  // 改为指向实际的后端路由
            'type' => 'menu',
            'menu_type' => 'tab',
            'component' => '/src/views/backend/globallimit/index.vue',
            'keepalive' => 0,
            'extend' => 'none',
            'remark' => '投注配置限额管理',
            'weigh' => 100,
            'create_time' => time(),
            'update_time' => time(),
            'status' => 1
        ]);
        echo "菜单添加成功！\n";
    }
    
    // 添加或更新权限规则
    $rules = [
        [
            'pid' => $exists['id'] ?? $menuId ?? 0,
            'name' => 'global_limit/index',
            'title' => '获取全局限额配置',
            'icon' => '',
            'path' => '',
            'type' => 'api',
            'menu_type' => 'none',
            'component' => '',
            'keepalive' => 0,
            'extend' => 'none',
            'remark' => '获取全局限额配置的 API',
            'weigh' => 0,
        ],
        [
            'pid' => $exists['id'] ?? $menuId ?? 0,
            'name' => 'global_limit/save',
            'title' => '保存全局限额配置',
            'icon' => '',
            'path' => '',
            'type' => 'api',
            'menu_type' => 'none',
            'component' => '',
            'keepalive' => 0,
            'extend' => 'none',
            'remark' => '保存全局限额配置的 API',
            'weigh' => 0,
        ],
        [
            'pid' => $exists['id'] ?? $menuId ?? 0,
            'name' => 'global_limit/reset',
            'title' => '重置全局限额配置',
            'icon' => '',
            'path' => '',
            'type' => 'api',
            'menu_type' => 'none',
            'component' => '',
            'keepalive' => 0,
            'extend' => 'none',
            'remark' => '重置全局限额配置的 API',
            'weigh' => 0,
        ],
    ];
    
    foreach ($rules as $rule) {
        $exists_rule = Db::name('admin_rule')
            ->where('name', $rule['name'])
            ->find();
        
        if ($exists_rule) {
            echo "规则 {$rule['name']} 已存在\n";
        } else {
            Db::name('admin_rule')->insert($rule + [
                'create_time' => time(),
                'update_time' => time(),
                'status' => 1,
            ]);
            echo "规则 {$rule['name']} 添加成功\n";
        }
    }
    
    echo "\n菜单和权限规则设置完成！\n";
} catch (\Exception $e) {
    echo "错误：" . $e->getMessage() . "\n";
    exit(1);
}
