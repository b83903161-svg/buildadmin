<?php

namespace modules\plantask;

use app\common\library\Menu;
use app\admin\model\AdminRule;
use modules\plantask\library\Helper;
use think\facade\Console;
use think\facade\Db;
use think\facade\Config;

class Plantask
{
    /**
     * 安装模块时执行的方法
     */
    public function install()
    {
        // 往后台常规管理内添加一个菜单
        $pMenu = AdminRule::where('name', 'routine')->value('id');
        $menu  = [
            [
                'type'      => 'menu',
                'title'     => '计划任务',
                'name'      => 'routine/plantask',
                'path'      => 'routine/plantask',
                'icon'      => 'el-icon-Timer',
                'menu_type' => 'tab',
                'component' => '/src/views/backend/routine/plantask/index.vue',
                'keepalive' => '1',
                'pid'       => $pMenu ? $pMenu : 0,
                'children'  => [
                    ['type' => 'button', 'title' => '查看', 'name' => 'routine/plantask/index'],
                    ['type' => 'button', 'title' => '添加', 'name' => 'routine/plantask/add'],
                    ['type' => 'button', 'title' => '编辑', 'name' => 'routine/plantask/edit'],
                    ['type' => 'button', 'title' => '删除', 'name' => 'routine/plantask/del'],
                    ['type' => 'button', 'title' => '查看日志', 'name' => 'routine/plantask/getTasklog'],
                    ['type' => 'button', 'title' => '删除日志', 'name' => 'routine/plantask/deleteTask'],
                    ['type' => 'button', 'title' => '下载日志', 'name' => 'routine/plantask/downloadLog'],
                    ['type' => 'button', 'title' => '检查cron表达式', 'name' => 'routine/plantask/checkCronRule'],
                    ['type' => 'button', 'title' => '测试执行', 'name' => 'routine/plantask/executeOnce'],
                ],
            ]
        ];
        Menu::create($menu);
    }

    public function AppInit()
    {
        if (request()->isCli()) {
            Console::starting(function (\think\Console $console) {
                $console->addCommands([
                    'modules\plantask\commands\Plantask',
                ]);
            });
        }
    }

    /**
     * 卸载模块时执行的方法
     */
    public function uninstall()
    {
        // 删除添加的菜单
        Menu::delete('routine/plantask', true);
    }

    /**
     * 启用模块时执行的方法
     */
    public function enable()
    {
        // 启用模块添加的菜单
        Menu::enable('routine/plantask');
    }

    /**
     * 禁用模块时执行的方法
     */
    public function disable()
    {
        // 禁用模块添加的菜单
        Menu::disable('routine/plantask');
    }

    /**
     * 升级模块时执行的方法
     */
    public function update()
    {
        if (Helper::serverIsRunning()) {
            throw new \think\Exception('请先停止服务再进行升级操作');
        }

        $prefix = Config::get('database.connections.mysql.prefix');
        $tableExists = Db::query("SHOW TABLES LIKE '{$prefix}plantask'");
        if (!empty($tableExists)) {
            $columns = Db::query("SHOW COLUMNS FROM `{$prefix}plantask`");
            $fields = array_column($columns, 'Field');

            Db::startTrans();
            try {
                Db::execute("ALTER TABLE `{$prefix}plantask` MODIFY COLUMN `type` enum('method', 'url', 'sql') NOT NULL COMMENT '任务类型:method=执行类方法,url=访问url,sql=执行sql'");

                //从v1升级到v2
                if (in_array('class_method', $fields)) {
                    Db::execute("ALTER TABLE `{$prefix}plantask` CHANGE COLUMN `class_method` `goal` text NOT NULL COMMENT '执行的类方法(\\namespace\\class@method)|访问的URL|执行的SQL语句'");
                }

                if (in_array('url', $fields)) {
                    Db::execute("UPDATE `{$prefix}plantask` SET `goal` = `url` WHERE `type` = 'url'");
                    Db::execute("ALTER TABLE `{$prefix}plantask` DROP COLUMN `url`");
                }

                if (in_array('interval', $fields)) {
                    Db::execute("ALTER TABLE `{$prefix}plantask` CHANGE COLUMN `interval` `rule` VARCHAR(100) NOT NULL DEFAULT '' COMMENT '任务规则: 定时器风格，间隔(s) | crontab规则'");
                }

                if (in_array('is_amend', $fields)) {
                    Db::execute("ALTER TABLE `{$prefix}plantask` DROP COLUMN `is_amend`");
                }

                if (in_array('error_description', $fields)) {
                    $tasklist = Db::name('plantask')->field('task_id,status,error_description,last_time')->where('error_description', '<>', '')->select();
                    $error_log = [];
                    foreach ($tasklist as $task) {
                        $error_log[] = [
                            'task_id'       => $task['task_id'],
                            'start_time'    => $task['last_time'],
                            'status'        => 0,
                            'response'      => $task['error_description']
                        ];
                    }
                    if ($error_log) {
                        Db::name('plantask_log')->insertAll($error_log);
                    }
                    Db::execute("ALTER TABLE `{$prefix}plantask` DROP COLUMN `error_description`");
                }
                
                if (!in_array('weigh', $fields)) {
                    Db::execute("ALTER TABLE `{$prefix}plantask` ADD COLUMN `weigh` int(11) NOT NULL DEFAULT '0' COMMENT '排序（降序）' AFTER `start_id`");
                }

                Db::commit();
            } catch (\Throwable $th) {

                Db::rollback();
                throw new \think\Exception($th->getMessage());
            }
        }
        
        $tableExists = Db::query("SHOW TABLES LIKE '{$prefix}plantask_log'");
        if (!empty($tableExists)) {
            $columns = Db::query("SHOW COLUMNS FROM `{$prefix}plantask_log`");
            $fields = array_column($columns, 'Field');
            //v2.0.0升级到v2.1.0
            if(!in_array('unread_err', $fields)){
                Db::execute("ALTER TABLE `{$prefix}plantask_log` ADD COLUMN `unread_err` tinyint(1) NOT NULL DEFAULT '0' COMMENT '执行失败未读' AFTER `response`");
            }
        }
    }
}
