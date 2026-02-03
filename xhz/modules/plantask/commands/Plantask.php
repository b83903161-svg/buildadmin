<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK IT ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006-2018 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------

namespace modules\plantask\commands;

use ba\Filesystem;
use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\input\Option;
use think\console\Output;
use Workerman\Worker;

/**
 * plantask 命令行类
 */
class Plantask extends Command
{
    protected $config = [];

    public function configure()
    {
        $this->setName('plantask')
            ->addArgument('action', Argument::OPTIONAL, "start|stop|restart|reload|status|connections", 'start')
            ->addOption('daemon', 'd', Option::VALUE_NONE, 'Run the workerman server in daemon mode.')
            ->setDescription('Workerman Server for ThinkPHP');
    }

    public function execute(Input $input, Output $output)
    {
        $server = Filesystem::fsFit(root_path() . "modules/plantask/servers/plantask/startPlantask.php");

        if (!file_exists($server)) {
            $output->writeln("<error>$server file does not exist.</error>");
        }

        require_once $server;

        Worker::runAll();
    }
}
