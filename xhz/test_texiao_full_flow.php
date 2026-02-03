<?php
/**
 * 完整的特肖投注流程测试
 * 模拟从前端验证到后端处理的完整流程
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

// 引入必要的类
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/app/common/library/BetParser.php';

use think\facade\Db;

echo "=== 特肖投注完整流程测试 ===\n\n";

// 测试数据
$testBets = [
    '鼠100',
    '鼠-牛100',
    '鼠各100',
    '鼠100',  // 不同格式
];

foreach ($testBets as $bet) {
    echo "测试投注: $bet\n";
    echo "─────────────────────────\n";
    
    // 1. 前端 validateBet (模拟)
    echo "1. 前端验证步骤:\n";
    // 这里无法直接调用JS的validateBet，但我们可以验证后端能解析
    
    // 2. 后端 BetParser::parse()
    echo "2. 后端解析 (BetParser::parse):\n";
    try {
        $parsed = \app\common\library\BetParser::parse($bet);
        if ($parsed) {
            echo "   ✓ 解析成功\n";
            echo "   - 玩法: " . ($parsed['play_key'] ?? 'unknown') . "\n";
            echo "   - 内容: " . ($parsed['content'] ?? $bet) . "\n";
            echo "   - 金额: " . ($parsed['amount'] ?? '未知') . "\n";
        } else {
            echo "   ✗ 解析失败\n";
        }
    } catch (Exception $e) {
        echo "   ✗ 异常: " . $e->getMessage() . "\n";
    }
    
    // 3. 检查玩法是否启用
    echo "3. 玩法状态检查:\n";
    try {
        $play = Db::table('plays')
            ->where('switch', 1)
            ->where('name_key', 'six_texiao')
            ->find();
        
        if ($play) {
            echo "   ✓ 玩法启用\n";
            echo "   - ID: " . $play['id'] . "\n";
            echo "   - 赔率: " . $play['odds'] . "\n";
        } else {
            echo "   ✗ 玩法未启用或不存在\n";
        }
    } catch (Exception $e) {
        echo "   ✗ 异常: " . $e->getMessage() . "\n";
    }
    
    // 4. 检查彩票期号
    echo "4. 期号状态检查:\n";
    try {
        $lottery = Db::table('lotteries')
            ->where('status', '<>', 2)  // 不是已封期状态
            ->orderBy('create_time', 'desc')
            ->find();
        
        if ($lottery) {
            echo "   ✓ 找到可用期号: " . $lottery['period_number'] . "\n";
            echo "   - 状态: " . $lottery['status'] . "\n";
        } else {
            echo "   ✗ 没有可用期号\n";
        }
    } catch (Exception $e) {
        echo "   ✗ 异常: " . $e->getMessage() . "\n";
    }
    
    // 5. 额度检查
    echo "5. 额度限制检查:\n";
    if (isset($parsed['amount'])) {
        $play = Db::table('plays')
            ->where('name_key', 'six_texiao')
            ->find();
        
        if ($play) {
            $min = $play['min_limit'];
            $max = $play['max_limit'];
            $amount = $parsed['amount'];
            
            echo "   - 最低: $min, 最高: $max, 投注: $amount\n";
            
            if ($amount < $min || $amount > $max) {
                echo "   ✗ 超出额度限制\n";
            } else {
                echo "   ✓ 额度正常\n";
            }
        }
    }
    
    echo "\n";
}

echo "\n=== 当前系统状态 ===\n";

// 检查特肖玩法
$texiao = Db::table('plays')->where('name_key', 'six_texiao')->find();
if ($texiao) {
    echo "✓ 特肖玩法状态:\n";
    echo "  - ID: {$texiao['id']}\n";
    echo "  - 启用: " . ($texiao['switch'] ? '是' : '否') . "\n";
    echo "  - 赔率: {$texiao['odds']}\n";
    echo "  - 最低: {$texiao['min_limit']}\n";
    echo "  - 最高: {$texiao['max_limit']}\n";
} else {
    echo "✗ 特肖玩法不存在\n";
}

// 检查期号
$lotteries = Db::table('lotteries')
    ->limit(5)
    ->orderBy('create_time', 'desc')
    ->select();

echo "\n✓ 最近5个期号:\n";
foreach ($lotteries as $l) {
    $status = $l['status'] == 2 ? '已封期' : ($l['status'] == 1 ? '已开奖' : '等待中');
    echo "  - {$l['period_number']}: $status\n";
}
