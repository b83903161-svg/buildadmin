<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PROJECT_ROOT', dirname(__FILE__));
require_once PROJECT_ROOT . '/public/index.php';

use think\facade\Db;

echo "=== 特肖玩法状态 ===\n\n";

try {
    // 查询特肖玩法信息
    $play = Db::name('plays')
        ->where('name_key', 'six_texiao')
        ->find();
    
    if ($play) {
        echo "✓ 找到特肖玩法记录\n";
        echo "  ID: " . $play['id'] . "\n";
        echo "  名称: " . $play['name'] . "\n";
        echo "  键值: " . $play['name_key'] . "\n";
        echo "  游戏ID: " . $play['games_id'] . "\n";
        echo "  状态 (switch): " . $play['switch'] . " (" . ($play['switch'] == 1 ? '✓ 启用' : '✗ 禁用') . ")\n";
        echo "  最低金额: " . $play['min_limit'] . "\n";
        echo "  最高金额: " . $play['max_limit'] . "\n";
        echo "  赔率: " . $play['odds'] . "\n";
        
        if ($play['switch'] != 1) {
            echo "\n⚠️ 警告：特肖玩法已被禁用！\n";
            echo "执行以下 SQL 来启用特肖玩法：\n";
            echo "  UPDATE ba_plays SET switch = 1 WHERE name_key = 'six_texiao';\n";
        }
    } else {
        echo "✗ 未找到特肖玩法记录\n";
        echo "\n可用的玩法:\n";
        $plays = Db::name('plays')->select();
        foreach ($plays as $p) {
            echo "  - {$p['name']} ({$p['name_key']}) - " . ($p['switch'] == 1 ? '启用' : '禁用') . "\n";
        }
    }
    
    echo "\n=== 期号状态 ===\n";
    $lotteries = Db::name('lottery')
        ->where('games_id', 1)
        ->order('issue', 'desc')
        ->limit(3)
        ->select();
    
    if (count($lotteries) > 0) {
        foreach ($lotteries as $lottery) {
            $statusText = match($lottery['status']) {
                '0' => '等待开盘',
                '1' => '等待开奖',
                '2' => '封盘中',
                '3' => '开奖中',
                '4' => '已开奖',
                '5' => '等待下一期',
                default => '未知(' . $lottery['status'] . ')'
            };
            echo "期号 {$lottery['issue']}: 状态={$statusText}\n";
        }
    } else {
        echo "✗ 未找到期号记录\n";
    }
    
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString();
}
?>
