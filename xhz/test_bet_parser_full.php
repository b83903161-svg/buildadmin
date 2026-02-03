<?php

// 模拟BetParser

class BetParser {
    protected static array $zodiacMap = [
        '鼠' => 1, '牛' => 2, '虎' => 3, '兔' => 4, '龙' => 5, '蛇' => 6,
        '马' => 7, '羊' => 8, '猴' => 9, '鸡' => 10, '狗' => 11, '猪' => 12,
    ];

    public static function parse(string $message): array|false
    {
        $message = trim($message);
        
        // 测试六肖
        if ($bet = self::parseLiuxiao($message)) {
            return $bet;
        }
        
        // 测试特肖
        if ($bet = self::parseTexiao($message)) {
            return $bet;
        }
        
        return false;
    }

    protected static function parseTexiao(string $message): array|false
    {
        // 匹配格式：生肖(分隔符生肖)*各金额 或 生肖(分隔符生肖)*金额（支持带或不带"各"）
        if (!preg_match('/^(.+?)(?:各)?(\d+)$/u', $message, $parts)) {
            return false;
        }
        
        $zodiacsStr = trim($parts[1]);
        $amount = (int)$parts[2];
        
        echo "DEBUG parseTexiao:\n";
        echo "  Message: $message\n";
        echo "  Zodiacs string: '$zodiacsStr'\n";
        echo "  Amount: $amount\n";
        
        // 先检查是否包含分隔符
        if (!preg_match('/[-,，]/u', $zodiacsStr)) {
            // 不包含分隔符，检查是否是单个生肖
            $trimmed = trim($zodiacsStr);
            if (isset(self::$zodiacMap[$trimmed]) && mb_strlen($trimmed, 'UTF-8') == 1) {
                echo "  -> Single zodiac\n";
                return [
                    'play_key' => 'six_texiao',
                    'play_name' => '特肖',
                    'content' => $trimmed . '各' . $amount,
                ];
            } else {
                echo "  -> Not a single zodiac, returning false\n";
                return false;
            }
        }
        
        // 包含分隔符，分割
        $zodiacs = preg_split('/[-,，]+/u', $zodiacsStr);
        echo "  After split: " . json_encode($zodiacs) . "\n";
        
        $zodiacs = array_filter($zodiacs, function($zodiac) {
            $zodiac = trim($zodiac);
            return !empty($zodiac) && isset(self::$zodiacMap[$zodiac]);
        });
        
        echo "  After filter: " . json_encode($zodiacs) . "\n";
        
        // 去重并重新索引
        $zodiacs = array_values(array_unique(array_map('trim', $zodiacs)));
        
        if (count($zodiacs) < 1) {
            echo "  -> No valid zodiacs\n";
            return false;
        }
        
        echo "  -> Multiple zodiacs: " . implode(', ', $zodiacs) . "\n";
        
        return [
            'play_key' => 'six_texiao',
            'play_name' => '特肖',
            'content' => implode('-', $zodiacs) . '各' . $amount,
        ];
    }

    protected static function parseLiuxiao(string $message): array|false
    {
        // 先检查是否包含分隔符，如果包含分隔符，则不是六肖格式
        if (preg_match('/[-,，]/u', $message)) {
            return false;
        }
        
        $zodiacs = implode('|', array_keys(self::$zodiacMap));
        
        // 优先匹配：生肖+各+金额（前端转换后的格式）
        if (preg_match('/^((?:' . $zodiacs . ')+)各(\d+)$/u', $message, $matches)) {
            $zodiacsStr = $matches[1];
            $amount = (int)$matches[2];
        } 
        // 兼容旧格式：生肖+金额（元可选）
        elseif (preg_match('/^((?:' . $zodiacs . ')+)(\d+)(?:元)?$/u', $message, $matches)) {
            $zodiacsStr = $matches[1];
            $amount = (int)$matches[2];
        } else {
            return false;
        }
            
        // 提取所有生肖（每个生肖是一个字符）
        $zodiacsArray = [];
        for ($i = 0; $i < mb_strlen($zodiacsStr, 'UTF-8'); $i++) {
            $char = mb_substr($zodiacsStr, $i, 1, 'UTF-8');
            if (isset(self::$zodiacMap[$char])) {
                $zodiacsArray[] = $char;
            }
        }
            
        // 六肖必须恰好6个生肖
        if (count($zodiacsArray) != 6) {
            return false;
        }
            
        // 去重
        $uniqueZodiacs = array_unique($zodiacsArray);
            
        // 六肖必须恰好6个不同的生肖
        if (count($uniqueZodiacs) != 6) {
            return false;
        }
        
        $zodiacs = array_values($uniqueZodiacs);
            
        return [
            'play_key' => 'six_liuxiao',
            'play_name' => '六肖',
            'content' => implode('', $zodiacs) . '各' . $amount,
        ];
    }
}

// 测试
$tests = [
    '鼠-龙-猴100',    // 前端验证后发送的格式
    '鼠-龙-猴/100',   // 用户输入的格式（前端应处理，不应发送）
    '鼠100',           // 单个生肖
    '鼠龙100',         // 两个生肖，无分隔符（应为六肖处理）
    '鼠龙猴虎蛇马100', // 6个生肖，无分隔符（六肖）
];

foreach ($tests as $test) {
    echo "\n=== 测试: '$test' ===\n";
    $result = BetParser::parse($test);
    if ($result) {
        echo "✓ 解析成功\n";
        echo "  play_key: " . $result['play_key'] . "\n";
        echo "  content: " . $result['content'] . "\n";
    } else {
        echo "✗ 解析失败\n";
    }
}

?>
