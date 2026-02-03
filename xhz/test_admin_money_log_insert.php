<?php
/**
 * 测试 admin_money_log 表插入操作
 */
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/vendor/topthink/framework/src/think/App.php';

$app = new \think\App(__DIR__);
$app->initialize();

use think\facade\Db;

echo "=== 测试 admin_money_log 表插入操作 ===\n\n";

try {
    // 检查表是否存在
    $tableExists = Db::query("SHOW TABLES LIKE 'ba_admin_money_log'");
    if (empty($tableExists)) {
        echo "错误：ba_admin_money_log 表不存在！\n";
        exit(1);
    }
    echo "✓ ba_admin_money_log 表存在\n";
    
    // 检查表结构
    $columns = Db::query("SHOW COLUMNS FROM ba_admin_money_log");
    echo "\n表结构：\n";
    foreach ($columns as $col) {
        echo "  - {$col['Field']} ({$col['Type']})\n";
    }
    
    // 测试插入操作
    echo "\n测试插入操作...\n";
    $testData = [
        'admin_id' => 1,
        'operator_id' => 1,
        'type' => 1,
        'money' => 100.00,
        'before' => 1000000.00,
        'after' => 1000100.00,
        'remark' => '测试插入',
        'create_time' => time(),
    ];
    
    echo "插入数据：\n";
    print_r($testData);
    
    Db::startTrans();
    try {
        $result = Db::name('admin_money_log')->insert($testData);
        if ($result) {
            echo "\n✓ 插入成功！插入ID：" . Db::getLastInsID() . "\n";
            
            // 查询刚插入的数据
            $inserted = Db::name('admin_money_log')->where('id', Db::getLastInsID())->find();
            echo "\n插入的数据：\n";
            print_r($inserted);
            
            // 删除测试数据
            Db::name('admin_money_log')->where('id', $insertId)->delete();
            echo "\n✓ 测试数据已删除\n";
            
            Db::commit();
        } else {
            throw new Exception('插入失败，返回值为：' . var_export($result, true));
        }
    } catch (Exception $e) {
        Db::rollback();
        throw $e;
    }
    
    echo "\n✓ 所有测试通过！\n";
    
} catch (Exception $e) {
    echo "\n✗ 错误：" . $e->getMessage() . "\n";
    echo "文件：" . $e->getFile() . "\n";
    echo "行号：" . $e->getLine() . "\n";
    echo "堆栈：\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
