<?php

namespace app\admin\controller\notification_admin;

use app\admin\model\Admin;
use app\admin\model\AdminGroup;
use app\common\controller\Backend;
use modules\notification\library\NotificationAdmin;

class Send extends Backend
{
    protected array $noNeedPermission = ['groupList', 'adminList'];

    public function send(): void
    {
        $content = $this->request->post('content');
        $send_type = $this->request->post('send_type');
        $group_id = $this->request->post('group_id');
        $admin_id = $this->request->post('admin_id');

        if ($content === '') {
            $this->error('消息内容不能为空');
        } elseif ($send_type === '') {
            $this->error('发送类型不能为空');
        } elseif ($send_type === 'group' && $group_id === '') {
            $this->error('分组不能为空');
        } elseif ($send_type === 'admin' && $admin_id === '') {
            $this->error('管理员不能为空');
        }

        switch ($send_type) {
            case 'all':
                NotificationAdmin::sendAll($content);
                break;
            case 'group':
                NotificationAdmin::sendByGroup($group_id, $content);
                break;
            case 'admin':
                NotificationAdmin::send($admin_id, $content);
                break;
        }

        $this->success('发送成功');
    }

    public function groupList(): void
    {
        if (!$this->auth->check('notification_admin/send/send')) {
            $this->error(__('You have no permission'), [], 401);
        }
        $this->success('', [
            'list' => (new AdminGroup())->select()
        ]);
    }

    public function adminList(): void
    {
        if (!$this->auth->check('notification_admin/send/send')) {
            $this->error(__('You have no permission'), [], 401);
        }
        $this->success('', [
            'list' => (new Admin())->select()
        ]);
    }
}