<?php
/**
 * 测试全局限额API返回
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');

define('PROJECT_ROOT', dirname(__FILE__));
require_once PROJECT_ROOT . '/public/index.php';

header('Content-Type: application/json');

// 模拟HTTP请求
$_REQUEST = [];
$_POST = [];
$_GET = [];

echo json_encode([
    'request_method' => $_SERVER['REQUEST_METHOD'],
    'test' => 'API test endpoint created'
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
?>
