<?php
// +----------------------------------------------------------------------
// | 默认http服务启动文件
// | 面向过程以便更好的兼容 Windows，它一次只能启动一个服务
// +----------------------------------------------------------------------

use modules\plantask\library\Redis;
use modules\plantask\library\Task;
use Workerman\Lib\Timer;
use Workerman\Worker;
use think\facade\App;

if (!extension_loaded('redis')) {
    $output->writeln("<error>请先安装Redis服务！</error>");
    return false;
}

try {
    $redis = Redis::instance();
} catch (\Throwable $th) {
    $output->writeln('<error>' . $th->getMessage() . '</error>');
    return false;
}

$action = $input->getArgument('action');

$is_win = true;
if (DIRECTORY_SEPARATOR !== '\\') {
    if (!in_array($action, ['start', 'stop', 'reload', 'restart', 'status', 'connections'])) {
        $output->writeln("<error>Invalid argument action:{$action}, Expected start|stop|restart|reload|status|connections .</error>");
        return false;
    }

    global $argv;
    array_shift($argv);
    array_shift($argv);
    array_unshift($argv, 'plantask', $action);
    $is_win = false;
} elseif ('start' != $action) {
    $output->writeln("<error>Not Support action:{$action} on Windows.</error>");
    return false;
}

if ('start' == $action) {
    $output->writeln('Starting Workerman server...');
}

$library_path = root_path() . 'modules/plantask/library/';
foreach (glob($library_path . '*.php') as $file) {
    require_once $file;
}

Task::init($is_win);

$worker = new Worker();
$worker->name = 'plantask';
$worker->count = Task::$processes;

$worker::$pidFile = App::getRootPath() . 'runtime/plantask.pid';
$worker::$logFile = Task::$logFile ? Task::$logFile : App::getRootPath() . 'runtime/plantask.log';

// 开启守护进程模式
if ($this->input->hasOption('daemon')) {
    Worker::$daemonize = true;
}

$redis->set(Task::TASK_QUEUE_READY, 0);
$redis->close();

$worker->onWorkerStart = function($worker)
{
    if($worker->id === 0){
        Task::initTask();
        Timer::add(Task::$listenTaskInterval, [Task::class, 'listenNewTask']);
    }

    if($worker->count === 1 || $worker->id > 0){
        Timer::add(Task::$interval, [Task::class, 'getTask'], [$worker->id]);
    }
};

Worker::runAll();