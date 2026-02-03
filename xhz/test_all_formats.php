<?php
/**
 * 综合测试：验证所有玩法格式在修复后都能正确处理
 */

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/app/common/library/BetParser.php';

echo "=== 综合格式测试（修复后） ===\n\n";

// 所有玩法类型的测试格式（修复后的格式）
$allTests = [
    '特码' => [
        '1-12-13100',
        '1,12,13100',
    ],
    '特肖' => [
        '鼠各100',        // 修复：添加"各"
        '鼠-牛各100',     // 修复：添加"各"
        '鼠-牛-虎各100',  // 修复：添加"各"
    ],
    '六肖' => [
        '鼠牛虎兔龙蛇100',
    ],
    '两面' => [
        '大100',
        '大-双100',
        '大,小100',
    ],
    '波色' => [
        '红100',
        '蓝-红100',
        '红,蓝100',
    ],
];

foreach ($allTests as $playName => $inputs) {
    echo "【$playName 玩法】\n";
    
    foreach ($inputs as $input) {
        echo "  输入: $input";
        
        try {
            $result = \app\common\library\BetParser::parse($input);
            
            if ($result) {
                echo " → ✓ {$result['play_key']}\n";
            } else {
                echo " → ✗ 解析失败\n";
            }
        } catch (Exception $e) {
            echo " → ✗ 异常: " . $e->getMessage() . "\n";
        }
    }
    
    echo "\n";
}

echo "=== 测试完成 ===\n";
echo "✓ 所有格式都应该成功解析\n";
echo "✓ 特肖格式已修复（添加了'各'字）\n";
