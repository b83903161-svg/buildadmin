<?php
/**
 * 测试代理上分功能
 */
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/vendor/topthink/framework/src/think/App.php';

$app = new \think\App(__DIR__);
$app->initialize();

use think\facade\Db;

echo "=== 测试代理上分功能 ===\n\n";

try {
    // 1. 检查表是否存在
    echo "1. 检查表结构...\n";
    $tables = ['ba_admin', 'ba_admin_money_log'];
    foreach ($tables as $table) {
        $exists = Db::query("SHOW TABLES LIKE '{$table}'");
        if (empty($exists)) {
            echo "  ✗ 表 {$table} 不存在！\n";
            exit(1);
        }
        echo "  ✓ 表 {$table} 存在\n";
    }
    
    // 2. 检查总后端账号
    echo "\n2. 检查总后端账号...\n";
    $superAdmin = Db::name('admin')->where('id', 1)->find();
    if (!$superAdmin) {
        echo "  ✗ 总后端账号不存在！\n";
        exit(1);
    }
    echo "  ✓ 总后端账号存在：{$superAdmin['username']}\n";
    echo "  ✓ 当前余额：" . number_format($superAdmin['money'], 2) . " 元\n";
    
    // 3. 检查一级代理
    echo "\n3. 检查一级代理...\n";
    $agents = Db::name('admin')->where('level', 1)->limit(1)->select()->toArray();
    if (empty($agents)) {
        echo "  ✗ 没有找到一级代理！\n";
        exit(1);
    }
    $targetAgent = $agents[0];
    echo "  ✓ 找到一级代理：{$targetAgent['username']} (ID: {$targetAgent['id']})\n";
    echo "  ✓ 当前余额：" . number_format($targetAgent['money'], 2) . " 元\n";
    
    // 4. 测试插入日志
    echo "\n4. 测试插入日志记录...\n";
    $testMoney = 10.00;
    $testData = [
        'admin_id' => $targetAgent['id'],
        'operator_id' => 1,
        'type' => 1,
        'money' => $testMoney,
        'before' => $targetAgent['money'],
        'after' => $targetAgent['money'] + $testMoney,
        'remark' => '测试上分',
        'create_time' => time(),
    ];
    
    echo "  测试数据：\n";
    print_r($testData);
    
    Db::startTrans();
    try {
        $result = Db::name('admin_money_log')->insert($testData);
        echo "  插入结果：" . var_export($result, true) . "\n";
        
        if ($result === false || $result === 0) {
            throw new \Exception('插入失败，返回结果：' . var_export($result, true));
        }
        
        // 验证插入的数据
        $inserted = Db::name('admin_money_log')->where('admin_id', $targetAgent['id'])->order('id', 'desc')->find();
        if (!$inserted) {
            throw new \Exception('无法找到刚插入的记录');
        }
        echo "  ✓ 插入成功，记录ID：{$inserted['id']}\n";
        
        // 删除测试数据
        Db::name('admin_money_log')->where('id', $inserted['id'])->delete();
        echo "  ✓ 测试数据已清理\n";
        
        Db::commit();
    } catch (\Exception $e) {
        Db::rollback();
        echo "  ✗ 测试失败：" . $e->getMessage() . "\n";
        throw $e;
    }
    
    // 5. 测试更新余额
    echo "\n5. 测试更新余额...\n";
    $originalMoney = (float)$targetAgent['money'];
    $testUpdateMoney = $originalMoney + 1.00;
    
    Db::startTrans();
    try {
        $updateResult = Db::name('admin')
            ->where('id', $targetAgent['id'])
            ->update(['money' => $testUpdateMoney]);
        
        echo "  更新结果：" . var_export($updateResult, true) . "\n";
        
        if ($updateResult === false) {
            throw new \Exception('更新失败');
        }
        
        // 验证更新
        $updated = Db::name('admin')->where('id', $targetAgent['id'])->find();
        if (abs((float)$updated['money'] - $testUpdateMoney) > 0.01) {
            throw new \Exception('更新后的余额不匹配');
        }
        echo "  ✓ 更新成功，新余额：" . number_format($updated['money'], 2) . " 元\n";
        
        // 恢复原余额
        Db::name('admin')
            ->where('id', $targetAgent['id'])
            ->update(['money' => $originalMoney]);
        echo "  ✓ 余额已恢复\n";
        
        Db::commit();
    } catch (\Exception $e) {
        Db::rollback();
        echo "  ✗ 测试失败：" . $e->getMessage() . "\n";
        throw $e;
    }
    
    echo "\n=== 所有测试通过 ===\n";
    echo "数据库操作正常，可以尝试在后台进行上分操作。\n";
    
} catch (\Exception $e) {
    echo "\n=== 测试失败 ===\n";
    echo "错误：" . $e->getMessage() . "\n";
    echo "文件：" . $e->getFile() . "\n";
    echo "行号：" . $e->getLine() . "\n";
    exit(1);
}
