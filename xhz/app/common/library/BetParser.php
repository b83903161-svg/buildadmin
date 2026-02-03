<?php

namespace app\common\library;

use app\common\model\Plays;

/**
 * 投注解析类
 * 用于解析WebSocket聊天消息中的投注内容
 */
class BetParser
{
    /**
     * 生肖映射
     */
    protected static array $zodiacMap = [
        '鼠' => 1, '牛' => 2, '虎' => 3, '兔' => 4, '龙' => 5, '蛇' => 6,
        '马' => 7, '羊' => 8, '猴' => 9, '鸡' => 10, '狗' => 11, '猪' => 12,
    ];

    /**
     * 波色映射
     */
    protected static array $colorMap = [
        '红' => '红',
        '红波' => '红',
        '蓝' => '蓝',
        '蓝波' => '蓝',
        '绿' => '绿',
        '绿波' => '绿',
    ];

    /**
     * 两面映射
     */
    protected static array $sidesMap = [
        '大' => '大',
        '小' => '小',
        '单' => '单',
        '双' => '双',
    ];

    /**
     * 解析投注消息
     * 
     * @param string $message 投注消息
     * @return array|false 解析结果或false
     */
    public static function parse(string $message): array|false
    {
        $message = trim($message);
        
        // 尝试解析各种投注格式
        // 注意：特肖和六肖的解析顺序很重要
        // 特肖格式：生肖-生肖各金额（包含分隔符）或 单个生肖各金额
        // 六肖格式：6个连续生肖字符+各+金额（不包含分隔符，必须是6个）
        // 判断依据：是否有分隔符
        // 所以先解析特肖，再解析六肖，避免误判
        
        if ($bet = self::parseTema($message)) {
            return $bet;
        }
        
        if ($bet = self::parseLiangmian($message)) {
            return $bet;
        }
        
        // 先解析六肖（不包含分隔符，必须是6个生肖+各+金额）
        // 必须在特肖之前，因为特肖的正则可能会误匹配六肖格式
        if ($bet = self::parseLiuxiao($message)) {
            return $bet;
        }
        
        // 再解析特肖（包含分隔符的格式或单个生肖）
        if ($bet = self::parseTexiao($message)) {
            return $bet;
        }
        
        if ($bet = self::parseBose($message)) {
            return $bet;
        }
        
        return false;
    }

    /**
     * 解析特码投注
     * 格式：1-12-13各100、1,12,13各100、1/12/13各100、1-12-13100、1,12,13100、1/12/13100（支持-、,、/三种分隔符）
     * 
     * @param string $message
     * @return array|false
     */
    protected static function parseTema(string $message): array|false
    {
        // 只处理特码投注（纯数字+分隔符+金额）
        // 不匹配其他玩法类型（如波色、两面等）
        if (preg_match('/^(\d+(?:[-,/]\d+)*)(?:各)?(\d+)$/u', $message, $matches)) {
            $numbersStr = $matches[1];
            $amount = (int)$matches[2];
            
            // 分割数字（支持-、,、/三种分隔符，包括混合使用）
            $numbers = preg_split('/[-,/，]/u', $numbersStr);
            $numbers = array_map('intval', $numbers);
            $numbers = array_filter($numbers, function($n) {
                return $n >= 1 && $n <= 24;
            });
            
            if (empty($numbers)) {
                return false;
            }
            
            return [
                'play_key' => 'six_tm',
                'play_name' => '特码',
                'content' => implode('-', $numbers) . '各' . $amount,
                'bets' => array_map(function($number) use ($amount) {
                    return [
                        'number' => $number,
                        'amount' => $amount,
                    ];
                }, $numbers),
            ];
        }
        
        return false;
    }

    /**
     * 解析两面投注
     * 格式：小-单各100 或 小,单各100
     * 
     * @param string $message
     * @return array|false
     */
    protected static function parseLiangmian(string $message): array|false
    {
        // 匹配格式：两面-两面各金额 或 两面-两面金额（支持带或不带"各"）
        if (preg_match('/^([大小单双]+(?:[-,，][大小单双]+)*)(?:各)?(\d+)$/u', $message, $matches)) {
            $sidesStr = $matches[1];
            $amount = (int)$matches[2];
            
            // 分割两面选项
            $sides = preg_split('/[-,，]/u', $sidesStr);
            $sides = array_filter($sides, function($side) {
                return isset(self::$sidesMap[$side]);
            });
            
            if (empty($sides)) {
                return false;
            }
            
            return [
                'play_key' => 'six_liangmian',
                'play_name' => '两面',
                'content' => implode('-', $sides) . '各' . $amount,
                'bets' => array_map(function($side) use ($amount) {
                    return [
                        'side' => $side,
                        'amount' => $amount,
                    ];
                }, $sides),
            ];
        }
        
        return false;
    }

    /**
     * 解析特肖投注
     * 格式：龙-蛇各100、龙,蛇各100、龙-蛇100、龙,蛇100、龙/蛇100、蛇-龙-兔-虎各100等（支持带或不带"各"）
     * 注意：特肖格式必须包含分隔符（-或,或，或/），或者是单个生肖
     * 
     * @param string $message
     * @return array|false
     */
    protected static function parseTexiao(string $message): array|false
    {
        // 匹配格式：生肖(分隔符生肖)*各金额 或 生肖(分隔符生肖)*金额（支持带或不带"各"）
        // 支持单个或多个生肖：鼠各100 或 鼠100 或 鼠-牛-虎各100 或 鼠-牛-虎100
        if (!preg_match('/^(.+?)(?:各)?(\d+)$/u', $message, $parts)) {
            return false;
        }
        
        $zodiacsStr = trim($parts[1]);
        $amount = (int)$parts[2];
        
        // 先检查是否包含分隔符
        // 如果不包含分隔符，检查是否是单个生肖
        if (!preg_match('/[-,，\/]/u', $zodiacsStr)) {
            // 不包含分隔符，检查是否是单个有效生肖
            $trimmed = trim($zodiacsStr);
            if (isset(self::$zodiacMap[$trimmed]) && mb_strlen($trimmed, 'UTF-8') == 1) {
                // 是单个生肖，特肖格式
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
                return false;
            }
        }
        
        // 包含分隔符，分割（支持 - , ， /）
        $zodiacs = preg_split('/[-,，\/]+/u', $zodiacsStr);
        // 先 trim，再过滤，确保有效生肖
        $zodiacs = array_map('trim', $zodiacs);
        $zodiacs = array_filter($zodiacs, function($zodiac) {
            return !empty($zodiac) && isset(self::$zodiacMap[$zodiac]);
        });
        
        // 去重并重新索引
        $zodiacs = array_values(array_unique($zodiacs));
        
        // 特肖至少需要1个生肖（允许单个生肖）
        if (count($zodiacs) < 1) {
                return false;
            }
            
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

    /**
     * 解析六肖投注
     * 格式：鼠牛虎兔龙蛇各100 或 鼠牛虎兔龙蛇100元 或 鼠牛虎兔龙蛇100
     * 注意：六肖是连买多个生肖，只下100元，开出来一个就算中
     * 重要：六肖格式不能包含分隔符（-或,或，），必须是连续的6个生肖字符
     * 
     * @param string $message
     * @return array|false
     */
    protected static function parseLiuxiao(string $message): array|false
    {
        // 先检查是否包含分隔符，如果包含分隔符，则不是六肖格式
        if (preg_match('/[-,，]/u', $message)) {
            return false;
        }
        
        // 匹配格式：多个生肖+各+金额 或 多个生肖+金额（元可选）
        // 六肖格式：连续的生肖字符+各+数字 或 连续的生肖字符+数字+可选"元"
        // 注意：需要将生肖字符用括号和+号包裹，确保匹配连续的多个生肖
        $zodiacs = implode('|', array_keys(self::$zodiacMap));
        
        // 优先匹配：生肖+各+金额（前端转换后的格式）
        // 使用非捕获组 (?:...) 包裹生肖模式，然后用 + 匹配一个或多个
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
            $zodiacs = [];
            for ($i = 0; $i < mb_strlen($zodiacsStr, 'UTF-8'); $i++) {
                $char = mb_substr($zodiacsStr, $i, 1, 'UTF-8');
                if (isset(self::$zodiacMap[$char])) {
                    $zodiacs[] = $char;
                }
            }
            
        // 六肖必须恰好6个生肖
        if (count($zodiacs) != 6) {
                return false;
            }
            
            // 去重
        $uniqueZodiacs = array_unique($zodiacs);
            
        // 六肖必须恰好6个不同的生肖
        if (count($uniqueZodiacs) != 6) {
                return false;
            }
        
        // 使用去重后的数组
        $zodiacs = array_values($uniqueZodiacs);
            
            return [
                'play_key' => 'six_liuxiao',
                'play_name' => '六肖',
            'content' => implode('', $zodiacs) . '各' . $amount, // 统一使用"各"格式
                'bets' => [
                    [
                        'zodiacs' => $zodiacs,
                        'amount' => $amount, // 总金额，不是每个生肖的金额
                    ],
                ],
            ];
    }

    /**
     * 解析波色投注
     * 格式：红各100 或 红-蓝各100 或 红,蓝各100 或 红100 或 红-蓝100 或 红,蓝100（支持带或不带"各"）
     * 
     * @param string $message
     * @return array|false
     */
    protected static function parseBose(string $message): array|false
    {
        // 匹配格式：波色各金额 或 波色-波色各金额 或 波色金额 或 波色-波色金额
        $colors = implode('|', array_keys(self::$colorMap));
        
        // 先检查是否包含分隔符
        if (preg_match('/[-,，]/u', $message)) {
            // 包含分隔符，多个波色格式
            // 使用非捕获组包裹整个颜色模式，确保 + 作用于整个组
            if (preg_match('/^((?:' . $colors . ')(?:[-,，](?:' . $colors . '))+)(?:各)?(\d+)$/u', $message, $matches)) {
            $colorsStr = $matches[1];
            $amount = (int)$matches[2];
            
            // 分割波色
                $colorsArray = preg_split('/[-,，]/u', $colorsStr);
                $colorsArray = array_map(function($color) {
                return self::$colorMap[$color] ?? null;
                }, $colorsArray);
                $colorsArray = array_filter($colorsArray);
            
                if (empty($colorsArray)) {
                return false;
            }
            
            return [
                'play_key' => 'six_bose',
                'play_name' => '波色',
                    'content' => implode('-', $colorsArray) . '各' . $amount,
                'bets' => array_map(function($color) use ($amount) {
                    return [
                        'color' => $color,
                        'amount' => $amount,
                    ];
                    }, $colorsArray),
            ];
            }
        } else {
            // 不包含分隔符，单个波色格式
            if (preg_match('/^(' . $colors . ')(?:各)?(\d+)$/u', $message, $matches)) {
                $color = $matches[1];
                $amount = (int)$matches[2];
                
                // 验证波色是否有效
                $mappedColor = self::$colorMap[$color] ?? null;
                if (!$mappedColor) {
                    return false;
                }
                
                return [
                    'play_key' => 'six_bose',
                    'play_name' => '波色',
                    'content' => $mappedColor . '各' . $amount,
                    'bets' => [
                        [
                            'color' => $mappedColor,
                            'amount' => $amount,
                        ],
                    ],
                ];
            }
        }
        
        return false;
    }
}

