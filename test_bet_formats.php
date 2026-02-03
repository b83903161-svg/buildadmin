<?php

// 测试三种格式
require_once 'xhz/app/common/library/BetParser.php';

use app\common\library\BetParser;

echo "=== 测试特肖投注格式 ===\n\n";

$testCases = [
    '鼠,龙,猴/100' => '格式1：逗号和斜杠分隔符混合',
    '鼠,龙,猴各100' => '格式2：逗号分隔符+各',
    '鼠,龙,猴100' => '格式3：逗号分隔符，不带各',
    '鼠-龙-猴100' => '格式4：短横线分隔符',
    '鼠龙猴虎兔蛇100' => '格式5：六肖格式（连续6个生肖）',
    '鼠100' => '格式6：单个生肖',
];

foreach ($testCases as $input => $description) {
    echo "测试：{$description}\n";
    echo "输入：{$input}\n";
    
    $result = BetParser::parse($input);
    
    if ($result) {
        echo "✓ 解析成功\n";
        echo "  玩法类型：{$result['play_key']}\n";
        echo "  玩法名称：{$result['play_name']}\n";
        echo "  投注内容：{$result['content']}\n";
        echo "  投注项数：" . count($result['bets']) . "\n";
        
        foreach ($result['bets'] as $i => $bet) {
            echo "  投注项 " . ($i+1) . "：";
            if (isset($bet['zodiac'])) {
                echo "生肖=" . $bet['zodiac'] . ", 金额=" . $bet['amount'];
            } elseif (isset($bet['zodiacs'])) {
                echo "生肖=" . implode('', $bet['zodiacs']) . ", 金额=" . $bet['amount'];
            }
            echo "\n";
        }
    } else {
        echo "✗ 解析失败（返回 false）\n";
    }
    
    echo "\n";
}
