<?php
/**
 * 测试全局限额API
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PROJECT_ROOT', dirname(__FILE__));
require_once PROJECT_ROOT . '/public/index.php';

use think\facade\Db;
use think\facade\Log;

echo "=== 全局限额 API 测试 ===\n\n";

// 测试数据库连接
echo "1. 测试数据库连接...\n";
try {
    $result = Db::name('config')->where('group', 'global_limits')->select();
    echo "✓ 数据库连接成功\n";
    echo "  查询到 " . count($result) . " 条记录\n\n";
    
    // 显示原始数据
    echo "2. 原始数据库记录:\n";
    foreach ($result as $item) {
        echo "   - name: {$item['name']}\n";
        echo "     value: {$item['value']}\n";
        echo "     type: " . gettype($item['value']) . "\n";
    }
    echo "\n";
} catch (\Exception $e) {
    echo "✗ 数据库连接失败: " . $e->getMessage() . "\n";
    exit(1);
}

// 测试数据转换
echo "3. 测试数据转换:\n";
$limits = Db::name('config')
    ->where('group', 'global_limits')
    ->select();

echo "   select() 返回类型: " . get_class($limits) . "\n";

try {
    $limitsArray = $limits->toArray();
    echo "   toArray() 成功，返回类型: " . gettype($limitsArray) . "\n";
    echo "   项目数: " . count($limitsArray) . "\n\n";
} catch (\Exception $e) {
    echo "   toArray() 失败: " . $e->getMessage() . "\n";
}

// 测试 JSON 编码
echo "4. 测试 JSON 编码:\n";
$limitsData = [];

foreach ($limitsArray as $limit) {
    echo "   处理记录: {$limit['name']}\n";
    
    $value = json_decode($limit['value'], true) ?? [];
    echo "     JSON 解码结果: " . json_encode($value) . "\n";
    
    $single = isset($value['single']) ? floatval($value['single']) : 0;
    $period = isset($value['period']) ? floatval($value['period']) : 0;
    
    echo "     single (floatval): " . var_export($single, true) . "\n";
    echo "     period (floatval): " . var_export($period, true) . "\n";
    
    $limitsData[] = [
        'key' => $limit['name'],
        'name' => $limit['title'] ?? '未知',
        'single' => $single,
        'period' => $period,
    ];
}

echo "\n5. 最终数据结构:\n";
echo json_encode(['limits' => $limitsData], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n\n";

// 测试 JSON 编码是否有效
$json = json_encode(['code' => 1, 'msg' => '成功', 'data' => ['limits' => $limitsData]]);
echo "6. 完整响应 JSON (第一100个字符):\n";
echo substr($json, 0, 100) . "...\n";
echo "   JSON 错误: " . json_last_error_msg() . "\n";

// 验证 JSON 可以被解析
$decoded = json_decode($json, true);
if (json_last_error() === JSON_ERROR_NONE) {
    echo "✓ JSON 有效\n";
} else {
    echo "✗ JSON 无效: " . json_last_error_msg() . "\n";
}
?>
