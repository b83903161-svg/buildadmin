<?php

namespace think;

require_once __DIR__ . '/../../../../vendor/autoload.php';

ini_set('display_errors', 'on');
error_reporting(E_ALL);

function open_processes($processFiles)
{
    $cmd            = '"' . PHP_BINARY . '" ' . implode(' ', $processFiles);
    $descriptorSpec = [STDIN, STDOUT, STDOUT];
    $resource       = proc_open($cmd, $descriptorSpec, $pipes, null, null, ['bypass_shell' => true]);
    if (!$resource) {
        exit("Can not execute $cmd\r\n");
    }
    return $resource;
}

$prefix  = __DIR__ . '/';
$servers = explode(',', $argv[1]);
foreach ($servers as &$server) {
    $server .= '.php';
    $server = '"' . $prefix . $server . '"';
}

open_processes($servers);