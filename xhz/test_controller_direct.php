<?php
/**
 * 直接测试GlobalLimit控制器
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');

$basePath = __DIR__;
chdir($basePath);

// 引入ThinkPHP框架
require_once __DIR__ . '/vendor/autoload.php';

use think\facade\Db;
use think\facade\Config;

// 初始化框架
\think\App::getInstance()->bind('app', \think\App::class);

echo "=== 直接测试GlobalLimit控制器 ===\n\n";

try {
    // 测试数据库连接
    echo "1. 测试数据库连接...\n";
    $result = Db::name('config')->where('group', 'global_limits')->select();
    echo "✓ 数据库连接成功\n";
    echo "  找到 " . count($result) . " 条记录\n\n";
    
    // 创建控制器实例
    echo "2. 创建GlobalLimit控制器实例...\n";
    $controller = new \app\admin\controller\GlobalLimit();
    echo "✓ 控制器实例创建成功\n\n";
    
    // 调用index方法
    echo "3. 调用index()方法...\n";
    // 由于index方法调用$this->success()，这会输出JSON并结束脚本
    // 我们需要捕获输出
    ob_start();
    $controller->index();
    $output = ob_get_clean();
    
    echo "响应数据:\n";
    echo $output . "\n";
    
    // 验证JSON格式
    $decoded = json_decode($output, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        echo "\n✓ 返回的是有效JSON\n";
        echo "  响应码: " . $decoded['code'] . "\n";
        echo "  消息: " . $decoded['msg'] . "\n";
        if (isset($decoded['data']['limits'])) {
            echo "  limits数组有 " . count($decoded['data']['limits']) . " 项\n";
        }
    } else {
        echo "\n✗ JSON 无效: " . json_last_error_msg() . "\n";
    }
    
} catch (\Exception $e) {
    echo "✗ 错误: " . $e->getMessage() . "\n";
    echo "堆栈跟踪:\n";
    echo $e->getTraceAsString() . "\n";
}
?>
