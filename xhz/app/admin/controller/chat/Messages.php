<?php

namespace app\admin\controller\chat;

use app\common\controller\Backend;

/**
 * 聊天消息管理
 */
class Messages extends Backend
{
    /**
     * Messages模型对象
     * @var object
     * @phpstan-var \app\common\model\chat\Messages
     */
    protected object $model;

    protected array|string $preExcludeFields = ['id', 'create_time', 'update_time'];

    protected string|array $quickSearchField = ['id'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new \app\common\model\chat\Messages();
    }


    /**
     * 若需重写查看、编辑、删除等方法，请复制 @see \app\admin\library\traits\Backend 中对应的方法至此进行重写
     */
}