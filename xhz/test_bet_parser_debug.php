<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PROJECT_ROOT', dirname(__FILE__));
require_once PROJECT_ROOT . '/public/index.php';

use app\common\library\BetParser;

echo "=== 投注解析测试 ===\n\n";

// 测试用例
$testCases = [
    '鼠100',
    '鼠各100',
    '鼠/100',  // 这个应该失败
    '鼠-牛-虎100',
    '鼠-牛-虎各100',
    '龙-蛇各100',
];

foreach ($testCases as $test) {
    echo "输入: \"$test\"\n";
    $result = BetParser::parse($test);
    if ($result) {
        echo "✓ 解析成功\n";
        echo "  - 玩法类型: {$result['play_key']}\n";
        echo "  - 玩法名称: {$result['play_name']}\n";
        echo "  - 内容: {$result['content']}\n";
        echo "  - 注项数: " . count($result['bets']) . "\n";
        if (count($result['bets']) > 0) {
            foreach ($result['bets'] as $i => $bet) {
                if (isset($bet['zodiac'])) {
                    echo "    [{$i}] 生肖: {$bet['zodiac']}, 金额: {$bet['amount']}\n";
                } elseif (isset($bet['number'])) {
                    echo "    [{$i}] 号码: {$bet['number']}, 金额: {$bet['amount']}\n";
                } elseif (isset($bet['zodiacs'])) {
                    $zodiacs = implode('-', $bet['zodiacs']);
                    echo "    [{$i}] 生肖组: $zodiacs, 金额: {$bet['amount']}\n";
                } else {
                    echo "    [{$i}] " . json_encode($bet) . "\n";
                }
            }
        }
    } else {
        echo "✗ 解析失败\n";
    }
    echo "\n";
}
?>
