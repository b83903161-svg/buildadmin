<?php

namespace modules\notification;

use think\facade\Config;
use think\facade\Db;
use Throwable;
use app\common\library\Menu;

class Notification
{
    private string $uid = 'notification';

    /**
     * 安装
     * @throws Throwable
     */
    public function install(): void
    {
        $menu = [
            [
                'type'      => 'menu',
                'title'     => '消息通知',
                'name'      => 'notification/index',
                'path'      => 'notification/index',
                'icon'      => 'fa fa-bell',
                'menu_type' => 'tab',
                'component' => '/src/views/backend/notification/index/index.vue',
                'keepalive' => '1',
                'pid'       => 0,
                'weigh'     => 998,
                'children'  => [
                    ['type' => 'button', 'title' => '查看', 'name' => 'notification/index/index'],
                    ['type' => 'button', 'title' => '通知轮询', 'name' => 'notification/index/push'],
                    ['type' => 'button', 'title' => '标为已读', 'name' => 'notification/index/read'],
                    ['type' => 'button', 'title' => '全部标为已读', 'name' => 'notification/index/allread'],
                    ['type' => 'button', 'title' => '删除', 'name' => 'notification/index/del'],
                    ['type' => 'button', 'title' => '查看通知设置', 'name' => 'notification/index/getsetup'],
                    ['type' => 'button', 'title' => '修改通知设置', 'name' => 'notification/index/setup'],
                ],
            ],
            [
                'type'      => 'menu_dir',
                'title'     => '消息通知管理',
                'name'      => 'notification_admin',
                'path'      => 'notification_admin',
                'icon'      => 'fa fa-bell',
                'menu_type' => 'tab',
                'children'  => [
                    [
                        'type'      => 'menu',
                        'title'     => '发送通知',
                        'name'      => 'notification_admin/send',
                        'path'      => 'notification_admin/send',
                        'icon'      => 'fa fa-bullhorn',
                        'menu_type' => 'tab',
                        'component' => '/src/views/backend/notification_admin/send/index.vue',
                        'keepalive' => '1',
                        'children'  => [
                            ['type' => 'button', 'title' => '发送', 'name' => 'notification_admin/send/send'],
                        ]
                    ]
                ],
            ]
        ];
        Menu::create($menu);
    }

    /**
     * 卸载
     * @throws Throwable
     */
    public function uninstall(): void
    {
        Menu::delete('notification/index', true);
        Menu::delete('notification_admin', true);
    }

    /**
     * 启用
     * @throws Throwable
     */
    public function enable(): void
    {
        Menu::enable('notification/index');
        Menu::enable('notification_admin');
    }

    /**
     * 禁用
     * @throws Throwable
     */
    public function disable(): void
    {
        Menu::disable('notification/index');
        Menu::disable('notification_admin');
    }

    /**
     * 更新
     * @throws Throwable
     */
    public function update(): void
    {

    }
}