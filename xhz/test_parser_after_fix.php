<?php
/**
 * 验证前端修复后的格式是否能被后端正确解析
 */

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/app/common/library/BetParser.php';

echo "=== 验证前端修复格式兼容性 ===\n\n";

// 前端修复后会发送的格式
$testInputs = [
    '鼠各100',
    '鼠-牛各100',
    '鼠-牛-虎各100',
    '鼠牛虎兔龙蛇100',  // 六肖格式
];

foreach ($testInputs as $input) {
    echo "测试输入: $input\n";
    
    try {
        $result = \app\common\library\BetParser::parse($input);
        
        if ($result) {
            echo "✓ 解析成功\n";
            echo "  - 玩法: {$result['play_key']}\n";
            echo "  - 内容: {$result['content']}\n";
            if (isset($result['bets']) && is_array($result['bets'])) {
                echo "  - 投注项数: " . count($result['bets']) . "\n";
                foreach ($result['bets'] as $idx => $bet) {
                    $betInfo = isset($bet['zodiac']) ? "生肖:{$bet['zodiac']}" : (isset($bet['zodiacs']) ? "生肖:" . implode(',', $bet['zodiacs']) : 'N/A');
                    echo "    [$idx] $betInfo, 金额:{$bet['amount']}\n";
                }
            }
        } else {
            echo "✗ 解析失败\n";
        }
    } catch (Exception $e) {
        echo "✗ 异常: " . $e->getMessage() . "\n";
    }
    
    echo "\n";
}
