<?php
require 'vendor/autoload.php';
$app = new \think\App();
$app->initialize();

$row = \think\facade\Db::table('ba_admin_rule')->limit(1)->select()->toArray()[0] ?? null;
if ($row) {
    echo json_encode($row, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
