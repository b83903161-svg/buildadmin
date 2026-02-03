<?php
/**
 * 正确初始化框架后测试GlobalLimit控制器
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');

// 改变工作目录到项目根目录
chdir(__DIR__);
define('APP_PATH', __DIR__ . '/app/');

// 引入自动加载
require __DIR__ . '/vendor/autoload.php';

// 初始化应用
$app = require __DIR__ . '/public/index.php';

echo "=== 全局限额配置测试 ===\n\n";

try {
    // 获取全局限额配置
    echo "获取全局限额配置...\n";
    
    $limits = \think\facade\Db::name('config')
        ->where('group', 'global_limits')
        ->select()
        ->toArray();
    
    echo "数据库中的记录数: " . count($limits) . "\n";
    
    if (empty($limits)) {
        $limitsData = [
            ['key' => 'six_tm', 'name' => '特码', 'single' => 0, 'period' => 0],
            ['key' => 'six_liangmian', 'name' => '两面', 'single' => 0, 'period' => 0],
            ['key' => 'six_bose', 'name' => '波色', 'single' => 0, 'period' => 0],
            ['key' => 'six_texiao', 'name' => '特肖', 'single' => 0, 'period' => 0],
            ['key' => 'six_liuxiao', 'name' => '六肖', 'single' => 0, 'period' => 0],
        ];
        echo "使用默认值\n";
    } else {
        $limitsData = [];
        foreach ($limits as $limit) {
            $value = json_decode($limit['value'], true) ?? [];
            $limitsData[] = [
                'key' => $limit['name'],
                'name' => $limit['title'],
                'single' => isset($value['single']) ? floatval($value['single']) : 0,
                'period' => isset($value['period']) ? floatval($value['period']) : 0,
            ];
        }
        echo "使用数据库值\n";
    }
    
    // 构建响应
    $response = [
        'code' => 1,
        'msg' => '成功',
        'data' => [
            'limits' => $limitsData,
            'remark' => '单注限额：单次投注最大金额；每期限额：单期所有用户投注总额上限（0表示不限制）',
        ]
    ];
    
    $json = json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
    // 验证JSON
    echo "\nJSON验证:\n";
    if (json_last_error() === JSON_ERROR_NONE) {
        echo "✓ JSON有效\n";
        echo "\n响应数据:\n";
        echo $json . "\n";
    } else {
        echo "✗ JSON错误: " . json_last_error_msg() . "\n";
    }
    
} catch (\Exception $e) {
    echo "✗ 错误: " . $e->getMessage() . "\n";
    echo "文件: " . $e->getFile() . ":" . $e->getLine() . "\n";
}
?>
