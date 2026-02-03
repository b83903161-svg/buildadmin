<?php
require 'vendor/autoload.php';

use think\facade\Db;
use think\App;

try {
    $app = new App();
    $app->initialize();

    // 列出所有表
    $tables = Db::query("SHOW TABLES");
    
    echo "数据库中的表列表：\n";
    foreach ($tables as $table) {
        $tableName = array_values($table)[0];
        if (strpos($tableName, 'admin') !== false || strpos($tableName, 'group') !== false) {
            echo "- $tableName\n";
        }
    }
} catch (\Exception $e) {
    echo "错误：" . $e->getMessage() . "\n";
}
?>
