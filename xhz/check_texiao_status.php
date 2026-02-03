<?php
// 检查特肖玩法是否启用
// 获取数据库配置
$config = require 'config/database.php';

try {
    // 创建数据库连接
    $dsn = "mysql:host={$config['hostname']};dbname={$config['database']};charset={$config['charset']}";
    $pdo = new PDO($dsn, $config['username'], $config['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // 查询特肖玩法信息
    $stmt = $pdo->prepare("
        SELECT id, name, name_key, games_id, switch, min_limit, max_limit, odds
        FROM ba_plays
        WHERE name_key = 'six_texiao'
        LIMIT 1
    ");
    $stmt->execute();
    $play = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo "=== 特肖玩法状态 ===\n";
    if ($play) {
        echo "✓ 找到特肖玩法记录\n";
        echo "ID: " . $play['id'] . "\n";
        echo "名称: " . $play['name'] . "\n";
        echo "键值: " . $play['name_key'] . "\n";
        echo "游戏ID: " . $play['games_id'] . "\n";
        echo "状态 (switch): " . $play['switch'] . " (" . ($play['switch'] == 1 ? '启用✓' : '禁用✗') . ")\n";
        echo "最低金额: " . $play['min_limit'] . "\n";
        echo "最高金额: " . $play['max_limit'] . "\n";
        echo "赔率: " . $play['odds'] . "\n";
        
        if ($play['switch'] != 1) {
            echo "\n⚠️ 警告：特肖玩法已被禁用！需要启用才能下注。\n";
        }
    } else {
        echo "✗ 未找到特肖玩法记录\n";
        echo "\n可用的玩法:\n";
        $stmt = $pdo->prepare("SELECT id, name, name_key, switch FROM ba_plays ORDER BY id");
        $stmt->execute();
        $plays = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($plays as $p) {
            echo "  - {$p['name']} ({$p['name_key']}) - " . ($p['switch'] == 1 ? '启用' : '禁用') . "\n";
        }
    }
    
    // 检查是否有活跃的期号
    echo "\n=== 期号状态 ===\n";
    $stmt = $pdo->prepare("
        SELECT id, games_id, issue, status, open_time
        FROM ba_lottery
        WHERE games_id = 1
        ORDER BY issue DESC
        LIMIT 3
    ");
    $stmt->execute();
    $lotteries = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($lotteries as $lottery) {
        $statusText = match($lottery['status']) {
            '0' => '等待开盘',
            '1' => '等待开奖',
            '2' => '封盘中',
            '3' => '开奖中',
            '4' => '已开奖',
            '5' => '等待下一期',
            default => '未知'
        };
        echo "期号 {$lottery['issue']}: 状态={$statusText}\n";
    }
    
} catch (Exception $e) {
    echo "数据库连接或查询错误: " . $e->getMessage() . "\n";
}
?>
