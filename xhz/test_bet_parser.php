<?php

// 模拟zodiacMap
$zodiacMap = [
    '鼠' => 1, '牛' => 2, '虎' => 3, '兔' => 4, '龙' => 5, '蛇' => 6,
    '马' => 7, '羊' => 8, '猴' => 9, '鸡' => 10, '狗' => 11, '猪' => 12,
];

function parseTexiao(string $message): array|false
{
    global $zodiacMap;
    
    // 匹配格式：生肖(分隔符生肖)*各金额 或 生肖(分隔符生肖)*金额（支持带或不带"各"）
    // 支持单个或多个生肖：鼠各100 或 鼠100 或 鼠-牛-虎各100 或 鼠-牛-虎100
    if (!preg_match('/^(.+?)(?:各)?(\d+)$/u', $message, $parts)) {
        return false;
    }
    
    $zodiacsStr = trim($parts[1]);
    $amount = (int)$parts[2];
    
    echo "Message: $message\n";
    echo "Zodiacs string: $zodiacsStr\n";
    echo "Amount: $amount\n";
    
    // 先检查是否包含分隔符
    // 如果不包含分隔符，检查是否是单个生肖
    if (!preg_match('/[-,，]/u', $zodiacsStr)) {
        // 不包含分隔符，检查是否是单个有效生肖
        $trimmed = trim($zodiacsStr);
        if (isset($zodiacMap[$trimmed]) && mb_strlen($trimmed, 'UTF-8') == 1) {
            // 是单个生肖，特肖格式
            echo "Result: Single zodiac\n";
            return [
                'play_key' => 'six_texiao',
                'play_name' => '特肖',
                'content' => $trimmed . '各' . $amount,
                'bets' => [
                    [
                        'zodiac' => $trimmed,
                        'amount' => $amount,
                    ],
                ],
            ];
        } else {
            // 不包含分隔符，且不是单个生肖，可能是六肖格式，返回null让六肖处理
            echo "Result: Not a single zodiac\n";
            return false;
        }
    }
    
    // 包含分隔符，分割
    $zodiacs = preg_split('/[-,，]+/u', $zodiacsStr);
    $zodiacs = array_filter($zodiacs, function($zodiac) use ($zodiacMap) {
        $zodiac = trim($zodiac);
        return !empty($zodiac) && isset($zodiacMap[$zodiac]);
    });
    
    // 去重并重新索引
    $zodiacs = array_values(array_unique(array_map('trim', $zodiacs)));
    
    echo "Parsed zodiacs: " . implode(', ', $zodiacs) . "\n";
    
    // 特肖至少需要1个生肖（允许单个生肖）
    if (count($zodiacs) < 1) {
        echo "Result: No valid zodiacs\n";
        return false;
    }
    
    echo "Result: Multiple zodiacs\n";
    return [
        'play_key' => 'six_texiao',
        'play_name' => '特肖',
        'content' => implode('-', $zodiacs) . '各' . $amount,
        'bets' => array_map(function($zodiac) use ($amount) {
            return [
                'zodiac' => $zodiac,
                'amount' => $amount,
            ];
        }, $zodiacs),
    ];
}

// 测试
$tests = [
    '鼠-龙-猴100',
    '鼠-龙-猴/100',  // 注意：前端处理后不会有"/"
];

foreach ($tests as $test) {
    echo "\n=== 测试: $test ===\n";
    $result = parseTexiao($test);
    if ($result) {
        echo "Valid: YES\n";
        echo "Content: " . $result['content'] . "\n";
    } else {
        echo "Valid: NO\n";
    }
}
?>
