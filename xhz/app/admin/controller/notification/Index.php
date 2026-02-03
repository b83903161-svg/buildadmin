<?php

namespace app\admin\controller\notification;

use app\common\controller\Backend;
use think\facade\Db;
use Throwable;

/**
 * 管理端通知管理
 */
class Index extends Backend
{
    /**
     * Index模型对象
     * @var object
     * @phpstan-var \app\admin\model\notification\Index
     */
    protected object $model;

    protected array|string $preExcludeFields = ['id', 'admin_id', 'createtime'];

    protected string|array $quickSearchField = ['id'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new \app\admin\model\notification\Index;
    }


    /**
     * 若需重写查看、编辑、删除等方法，请复制 @see \app\admin\library\traits\Backend 中对应的方法至此进行重写
     */

    public function push()
    {
        $msg = Db::name('admin_notification')->where(['admin_id' => $this->auth->id, 'send_status' => 0])->order('id desc')->find();
        if ($msg) {
            $sound = Db::name('admin_notification_config')->where('admin_id', $this->auth->id)->value('sound');
            Db::name('admin_notification')->where('id', $msg['id'])->update(['send_status' => 1]);
            $this->success('新消息来了', ['msg' => $msg['msg'], 'sound' => $sound ?? 'alarm']);
        } else {
            $this->success('没有新消息');
        }
    }

    public function index(): void
    {
        if ($this->request->param('select')) {
            $this->select();
        }

        list($where, $alias, $limit, $order) = $this->queryBuilder();
        $where[] = ['admin_id', '=', $this->auth->id];
        $res = $this->model->field($this->indexField)->withJoin($this->withJoinTable, $this->withJoinType)->alias($alias)->where($where)->order($order)->paginate($limit);

        $this->success('', [
            'list'   => $res->items(),
            'total'  => $res->total(),
            'remark' => get_route_remark(),
        ]);
    }

    public function read()
    {
        $id = $this->request->param('id');
        if (!$id) {
            $this->error('参数错误');
        }
        Db::name('admin_notification')->where(['admin_id' => $this->auth->id, 'id' => $id])->update(['read_status' => 1]);
        $this->success('操作成功');
    }

    public function readall()
    {
        Db::name('admin_notification')->where(['admin_id' => $this->auth->id, 'read_status' => 0])->update(['read_status' => 1]);
        $this->success('操作成功');
    }

    public function del(array $ids = []): void
    {
        if (!$this->request->isDelete() || !$ids) {
            $this->error(__('Parameter error'));
        }

        $where = [];
        $dataLimitAdminIds = $this->getDataLimitAdminIds();
        if ($dataLimitAdminIds) {
            $where[] = [$this->dataLimitField, 'in', $dataLimitAdminIds];
        }

        $pk = $this->model->getPk();
        $where[] = [$pk, 'in', $ids];
        $where[] = ['admin_id', '=', $this->auth->id];

        $count = 0;
        $data = $this->model->where($where)->select();
        $this->model->startTrans();
        try {
            foreach ($data as $v) {
                $count += $v->delete();
            }
            $this->model->commit();
        } catch (Throwable $e) {
            $this->model->rollback();
            $this->error($e->getMessage());
        }
        if ($count) {
            $this->success(__('Deleted successfully'));
        } else {
            $this->error(__('No rows were deleted'));
        }
    }

    public function setup()
    {
        $sound = $this->request->param('sound');
        if (empty($sound) || !is_string($sound)) {
            $this->error('参数错误');
        }
        
        // 验证sound参数是否在允许的值范围内
        $allowedSounds = [
            'silence', 'alarm', 'anticipate', 'bell', 'birdsong', 'bloom', 
            'calypso', 'chime', 'choo', 'descent', 'fanfare', 'glass', 
            'gotosleep', 'healthnotification', 'horn', 'ladder', 'mailsent', 
            'minuet', 'multiwayinvitation', 'newmail', 'newsflash', 'noir', 
            'paymentsuccess', 'shake', 'sherwoodforest', 'spell', 'suspense', 
            'telegraph', 'tiptoes', 'typewriters', 'update'
        ];
        
        if (!in_array($sound, $allowedSounds)) {
            $this->error('无效的提示音参数');
        }
        
        Db::name('admin_notification_config')->where(['admin_id' => $this->auth->id])->update(['sound' => $sound]);
        $this->success('操作成功');
    }

    public function getsetup()
    {
        $sound = Db::name('admin_notification_config')->where('admin_id', $this->auth->id)->value('sound');
        $this->success('', ['sound' => $sound ?? 'alarm']);
    }
}