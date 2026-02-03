<?php
require 'vendor/autoload.php';

use think\facade\Db;
use think\App;

try {
    $app = new App();
    $app->initialize();

    // 获取全局限额菜单
    $menu = Db::name('admin_rule')
        ->where('name', 'globallimit')
        ->find();

    if (!$menu) {
        echo "错误：菜单不存在\n";
        exit(1);
    }

    echo "菜单ID: {$menu['id']}\n";

    // 检查是否已有权限规则
    $rules = Db::name('admin_rule')
        ->where('pid', $menu['id'])
        ->select();

    if (count($rules) > 0) {
        echo "权限规则已存在：\n";
        foreach ($rules as $rule) {
            echo "- {$rule['name']}\n";
        }
    } else {
        echo "添加权限规则...\n";
        
        // 添加权限规则
        $rulesData = [
            [
                'pid' => $menu['id'],
                'type' => 'button',
                'name' => 'global_limit/index',
                'title' => '查看配置',
                'remark' => '查看全局限额配置',
            ],
            [
                'pid' => $menu['id'],
                'type' => 'button',
                'name' => 'global_limit/save',
                'title' => '保存配置',
                'remark' => '保存全局限额配置',
            ],
            [
                'pid' => $menu['id'],
                'type' => 'button',
                'name' => 'global_limit/reset',
                'title' => '重置配置',
                'remark' => '重置全局限额配置',
            ],
        ];

        foreach ($rulesData as $rule) {
            // 检查是否已存在
            $exists = Db::name('admin_rule')
                ->where('name', $rule['name'])
                ->where('pid', $menu['id'])
                ->find();
            
            if (!$exists) {
                Db::name('admin_rule')->insert($rule + [
                    'status' => 1,
                    'create_time' => time(),
                    'update_time' => time(),
                ]);
                echo "✓ 添加规则：{$rule['name']}\n";
            } else {
                echo "⊘ 规则已存在：{$rule['name']}\n";
            }
        }
    }

    echo "\n✓ 所有权限规则已配置\n";

} catch (\Exception $e) {
    echo "错误：" . $e->getMessage() . "\n";
    exit(1);
}
?>
