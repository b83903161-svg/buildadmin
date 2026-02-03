<?php
use think\facade\Db;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/vendor/topthink/framework/src/think/App.php';

$app = new \think\App(__DIR__);
$app->initialize();

$rule = Db::name('admin_rule')->where('id', 1)->find();
echo "admin_rule 示例:\n";
print_r($rule);

// 检查现有规则
$existingUpperlower = Db::name('admin_rule')->where('name', 'like', 'upperlower%')->select()->toArray();
echo "\n现有上下分权限:\n";
foreach ($existingUpperlower as $r) {
    echo "ID:{$r['id']} | {$r['title']} | {$r['name']} | status:{$r['status']}\n";
}
