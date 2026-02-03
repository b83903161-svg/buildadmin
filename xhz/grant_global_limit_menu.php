<?php
require 'vendor/autoload.php';

use think\facade\Db;
use think\App;

try {
    $app = new App();
    $app->initialize();

    // 获取超级管理组（ID=1）
    $group = Db::name('admin_group')->where('id', 1)->find();
    
    if (!$group) {
        echo "错误：超级管理组不存在\n";
        exit(1);
    }

    echo "当前分组权限：\n";
    $currentRuleIds = explode(',', $group['rules'] ?: '');
    echo "- 权限ID: " . implode(', ', $currentRuleIds) . "\n";

    // 获取全局限额菜单ID
    $globalLimitMenu = Db::name('admin_rule')
        ->where('name', 'globallimit')
        ->find();

    if (!$globalLimitMenu) {
        echo "错误：全局限额菜单不存在\n";
        exit(1);
    }

    // 将全局限额菜单ID添加到分组权限中
    $newRuleIds = $currentRuleIds;
    if (!in_array($globalLimitMenu['id'], $newRuleIds)) {
        $newRuleIds[] = $globalLimitMenu['id'];
        
        // 也添加子权限（按钮权限）
        $childRules = Db::name('admin_rule')
            ->where('pid', $globalLimitMenu['id'])
            ->select();
        
        foreach ($childRules as $rule) {
            if (!in_array($rule['id'], $newRuleIds)) {
                $newRuleIds[] = $rule['id'];
            }
        }

        // 更新分组权限
        $newRulesString = implode(',', $newRuleIds);
        Db::name('admin_group')->where('id', 1)->update(['rules' => $newRulesString]);
        
        echo "\n✓ 已添加权限到超级管理组\n";
        echo "- 新增的权限ID: {$globalLimitMenu['id']}\n";
        foreach ($childRules as $rule) {
            echo "  - 子权限: {$rule['id']} ({$rule['name']})\n";
        }
        echo "\n✓ 权限更新完成！\n";
        echo "请刷新前端页面以显示新菜单。\n";
    } else {
        echo "✓ 权限已存在，无需添加\n";
    }

} catch (\Exception $e) {
    echo "错误：" . $e->getMessage() . "\n";
    exit(1);
}
?>
