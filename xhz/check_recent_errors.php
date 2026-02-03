<?php
/**
 * 查看最近的错误日志
 */
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/vendor/topthink/framework/src/think/App.php';

$app = new \think\App(__DIR__);
$app->initialize();

echo "=== 查看最近的错误日志 ===\n\n";

$logPath = __DIR__ . '/runtime/log';
$logFiles = [];

// 查找所有日志文件
if (is_dir($logPath)) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($logPath, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'log') {
            $logFiles[] = [
                'path' => $file->getPathname(),
                'time' => $file->getMTime(),
            ];
        }
    }
}

// 按时间排序
usort($logFiles, function($a, $b) {
    return $b['time'] - $a['time'];
});

// 显示最近的日志文件
$count = 0;
foreach ($logFiles as $logFile) {
    if ($count >= 5) break; // 只显示最近5个文件
    
    echo "文件: " . $logFile['path'] . "\n";
    echo "修改时间: " . date('Y-m-d H:i:s', $logFile['time']) . "\n";
    
    // 读取最后50行
    $lines = file($logFile['path']);
    $recentLines = array_slice($lines, -50);
    
    // 查找包含"代理上分失败"或"error"的行
    $errorLines = [];
    foreach ($recentLines as $line) {
        if (stripos($line, '代理上分失败') !== false || 
            stripos($line, 'error') !== false ||
            stripos($line, 'exception') !== false) {
            $errorLines[] = trim($line);
        }
    }
    
    if (!empty($errorLines)) {
        echo "相关错误行:\n";
        foreach ($errorLines as $errorLine) {
            echo "  " . $errorLine . "\n";
        }
    } else {
        echo "  无相关错误\n";
    }
    
    echo "\n" . str_repeat('-', 80) . "\n\n";
    $count++;
}

if (empty($logFiles)) {
    echo "未找到日志文件\n";
}
