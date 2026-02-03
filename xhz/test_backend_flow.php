<?php

// 完整模拟后端BetParser的处理

class BetParser {
    protected static array $zodiacMap = [
        '鼠' => 1, '牛' => 2, '虎' => 3, '兔' => 4, '龙' => 5, '蛇' => 6,
        '马' => 7, '羊' => 8, '猴' => 9, '鸡' => 10, '狗' => 11, '猪' => 12,
    ];

    public static function parse(string $message): array|false
    {
        $message = trim($message);
        echo "【后端接收】: '$message'\n";
        
        // 依次尝试各种格式
        echo "  > 尝试六肖...\n";
        if ($bet = self::parseLiuxiao($message)) {
            echo "  ✓ 六肖匹配成功\n";
            return $bet;
        }
        echo "  ✗ 六肖匹配失败\n";
        
        echo "  > 尝试特肖...\n";
        if ($bet = self::parseTexiao($message)) {
            echo "  ✓ 特肖匹配成功\n";
            return $bet;
        }
        echo "  ✗ 特肖匹配失败\n";
        
        return false;
    }

    protected static function parseLiuxiao(string $message): array|false
    {
        if (preg_match('/[-,，]/u', $message)) {
            return false;
        }
        
        $zodiacs = implode('|', array_keys(self::$zodiacMap));
        
        if (preg_match('/^((?:' . $zodiacs . ')+)各(\d+)$/u', $message, $matches)) {
            $zodiacsStr = $matches[1];
            $amount = (int)$matches[2];
        } 
        elseif (preg_match('/^((?:' . $zodiacs . ')+)(\d+)(?:元)?$/u', $message, $matches)) {
            $zodiacsStr = $matches[1];
            $amount = (int)$matches[2];
        } else {
            return false;
        }
        
        // 检查是否恰好6个生肖
        $zodiacsArray = [];
        for ($i = 0; $i < mb_strlen($zodiacsStr, 'UTF-8'); $i++) {
            $char = mb_substr($zodiacsStr, $i, 1, 'UTF-8');
            if (isset(self::$zodiacMap[$char])) {
                $zodiacsArray[] = $char;
            }
        }
        
        if (count($zodiacsArray) != 6) {
            return false;
        }
        
        $uniqueZodiacs = array_unique($zodiacsArray);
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

    protected static function parseTexiao(string $message): array|false
    {
        echo "    检查正则: /^(.+?)(?:各)?(\\d+)$/u\n";
        if (!preg_match('/^(.+?)(?:各)?(\d+)$/u', $message, $parts)) {
            echo "    ✗ 正则不匹配\n";
            return false;
        }
        
        echo "    ✓ 正则匹配成功\n";
        echo "    - parts[1] (zodiacsStr): '{$parts[1]}'\n";
        echo "    - parts[2] (amount): '{$parts[2]}'\n";
        
        $zodiacsStr = trim($parts[1]);
        $amount = (int)$parts[2];
        
        // 检查是否包含分隔符
        if (!preg_match('/[-,，]/u', $zodiacsStr)) {
            echo "    > 不包含分隔符，检查是否是单个生肖\n";
            
            $trimmed = trim($zodiacsStr);
            echo "      - trimmed: '$trimmed'\n";
            echo "      - strlen: " . mb_strlen($trimmed, 'UTF-8') . "\n";
            echo "      - in zodiacMap: " . (isset(self::$zodiacMap[$trimmed]) ? 'yes' : 'no') . "\n";
            
            if (isset(self::$zodiacMap[$trimmed]) && mb_strlen($trimmed, 'UTF-8') == 1) {
                echo "      ✓ 是单个生肖\n";
                return [
                    'play_key' => 'six_texiao',
                    'play_name' => '特肖',
                    'content' => $trimmed . '各' . $amount,
                ];
            } else {
                echo "      ✗ 不是单个生肖\n";
                return false;
            }
        }
        
        echo "    > 包含分隔符，分割处理\n";
        // ... 分割逻辑 ...
        return false;
    }
}

// 测试场景
echo "=== 场景1：用户输入 '鼠/100' ===\n";
echo "前端处理：validateTexiao('鼠/100') -> { isValid: true, content: '鼠100' }\n";
echo "前端发送给后端：message = '鼠100'\n\n";

echo "【后端处理】\n";
$result = BetParser::parse('鼠100');
if ($result) {
    echo "\n✓ 解析成功！\n";
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
} else {
    echo "\n✗ 解析失败！\n";
}

echo "\n" . str_repeat("=", 50) . "\n\n";

echo "=== 场景2：如果后端直接接收 '鼠/100' 会怎样 ===\n";
$result2 = BetParser::parse('鼠/100');
if ($result2) {
    echo "\n✓ 解析成功！\n";
    echo json_encode($result2, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
} else {
    echo "\n✗ 解析失败！\n";
}

?>
