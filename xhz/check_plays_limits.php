<?php
// 检查 game_plays 表的限额配置
error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PROJECT_ROOT', dirname(__FILE__));
require_once PROJECT_ROOT . '/public/index.php';

use think\facade\Db;

echo "=== 游戏玩法限额配置 ===\n\n";

try {
    // 查询所有玩法
    $plays = Db::name('plays')
        ->where('games_id', 1)
        ->select();
    
    if ($plays) {
        foreach ($plays as $play) {
            echo "玩法: " . $play['name'] . " (" . $play['name_key'] . ")\n";
            echo "  状态: " . ($play['switch'] == 1 ? '✓ 启用' : '✗ 禁用') . "\n";
            echo "  最低金额 (min_limit): " . $play['min_limit'] . " 元\n";
            echo "  最高金额 (max_limit): " . $play['max_limit'] . " 元\n";
            echo "  赔率: " . $play['odds'] . "\n";
            echo "\n";
        }
    } else {
        echo "❌ 没有找到玩法配置\n";
    }
} catch (\Throwable $e) {
    echo "错误: " . $e->getMessage() . "\n";
    echo "文件: " . $e->getFile() . "\n";
    echo "行号: " . $e->getLine() . "\n";
}
?>
