<?php

// 模拟后端的BetParser

class BetParser {
    protected static array $zodiacMap = [
        '鼠' => 1, '牛' => 2, '虎' => 3, '兔' => 4, '龙' => 5, '蛇' => 6,
        '马' => 7, '羊' => 8, '猴' => 9, '鸡' => 10, '狗' => 11, '猪' => 12,
    ];

    public static function parse(string $message): array|false
    {
        $message = trim($message);
        
        echo "【开始解析】消息: '$message'\n";
        
        // 尝试六肖
        if ($bet = self::parseLiuxiao($message)) {
            echo "✓ 六肖解析成功\n";
            return $bet;
        }
        echo "✗ 六肖解析失败\n";
        
        // 尝试特肖
        if ($bet = self::parseTexiao($message)) {
            echo "✓ 特肖解析成功\n";
            return $bet;
        }
        echo "✗ 特肖解析失败\n";
        
        return false;
    }

    protected static function parseTexiao(string $message): array|false
    {
        echo "  > 尝试特肖解析...\n";
        
        // 匹配格式：生肖(分隔符生肖)*各金额 或 生肖(分隔符生肖)*金额（支持带或不带"各"）
        if (!preg_match('/^(.+?)(?:各)?(\d+)$/u', $message, $parts)) {
            echo "    × 正则匹配失败: /^(.+?)(?:各)?(\\d+)$/u\n";
            return false;
        }
        
        echo "    ✓ 正则匹配成功\n";
        
        $zodiacsStr = trim($parts[1]);
        $amount = (int)$parts[2];
        
        echo "    - zodiacsStr: '$zodiacsStr'\n";
        echo "    - amount: $amount\n";
        
        // 先检查是否包含分隔符
        if (!preg_match('/[-,，]/u', $zodiacsStr)) {
            echo "    > 不包含分隔符，检查是否是单个生肖\n";
            
            // 不包含分隔符，检查是否是单个有效生肖
            $trimmed = trim($zodiacsStr);
            echo "      - trimmed: '$trimmed'\n";
            echo "      - strlen (UTF-8): " . mb_strlen($trimmed, 'UTF-8') . "\n";
            echo "      - isset(zodiacMap[$trimmed]): " . (isset(self::$zodiacMap[$trimmed]) ? 'true' : 'false') . "\n";
            
            if (isset(self::$zodiacMap[$trimmed]) && mb_strlen($trimmed, 'UTF-8') == 1) {
                echo "      ✓ 是单个生肖\n";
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
                echo "      ✗ 不是有效的单个生肖\n";
                return false;
            }
        }
        
        echo "    > 包含分隔符，分割处理\n";
        
        // 包含分隔符，分割
        $zodiacs = preg_split('/[-,，]+/u', $zodiacsStr);
        echo "      - 分割后: " . json_encode($zodiacs) . "\n";
        
        $zodiacs = array_filter($zodiacs, function($zodiac) {
            $zodiac = trim($zodiac);
            return !empty($zodiac) && isset(self::$zodiacMap[$zodiac]);
        });
        
        echo "      - 过滤后: " . json_encode($zodiacs) . "\n";
        
        // 去重并重新索引
        $zodiacs = array_values(array_unique(array_map('trim', $zodiacs)));
        
        // 特肖至少需要1个生肖
        if (count($zodiacs) < 1) {
            echo "      ✗ 没有有效的生肖\n";
            return false;
        }
        
        echo "      ✓ 分割处理成功\n";
        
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

    protected static function parseLiuxiao(string $message): array|false
    {
        echo "  > 尝试六肖解析...\n";
        
        if (preg_match('/[-,，]/u', $message)) {
            echo "    × 包含分隔符，不是六肖格式\n";
            return false;
        }
        
        $zodiacs = implode('|', array_keys(self::$zodiacMap));
        
        if (preg_match('/^((?:' . $zodiacs . ')+)各(\d+)$/u', $message, $matches)) {
            echo "    ✓ 六肖格式1匹配\n";
            $zodiacsStr = $matches[1];
            $amount = (int)$matches[2];
        } 
        elseif (preg_match('/^((?:' . $zodiacs . ')+)(\d+)(?:元)?$/u', $message, $matches)) {
            echo "    ✓ 六肖格式2匹配\n";
            $zodiacsStr = $matches[1];
            $amount = (int)$matches[2];
        } else {
            echo "    × 六肖格式不匹配\n";
            return false;
        }
            
        // 提取所有生肖
        $zodiacsArray = [];
        for ($i = 0; $i < mb_strlen($zodiacsStr, 'UTF-8'); $i++) {
            $char = mb_substr($zodiacsStr, $i, 1, 'UTF-8');
            if (isset(self::$zodiacMap[$char])) {
                $zodiacsArray[] = $char;
            }
        }
        
        if (count($zodiacsArray) != 6) {
            echo "    × 生肖数不是6个\n";
            return false;
        }
            
        $uniqueZodiacs = array_unique($zodiacsArray);
            
        if (count($uniqueZodiacs) != 6) {
            echo "    × 有重复生肖\n";
            return false;
        }
        
        echo "    ✓ 六肖解析成功\n";
        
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
    '鼠100',
    '鼠/100',
];

foreach ($tests as $test) {
    echo "\n========================================\n";
    echo "测试: '$test'\n";
    echo "========================================\n";
    
    $result = BetParser::parse($test);
    
    if ($result) {
        echo "\n✓ 解析成功！\n";
        echo "Result: " . json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
    } else {
        echo "\n✗ 解析失败！\n";
    }
}

?>
