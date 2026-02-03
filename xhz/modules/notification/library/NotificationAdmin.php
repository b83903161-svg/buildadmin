<?php

namespace modules\notification\library;

use InvalidArgumentException;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;

class NotificationAdmin
{
    /**
     * 给单个管理员发送消息
     * @param int    $admin_id 管理员ID
     * @param string $content  消息内容
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function send(int $admin_id, string $content): void
    {
        if ($admin_id <= 0) {
            throw new InvalidArgumentException('管理员ID必须为正整数');
        }
        if (empty($content)) {
            throw new InvalidArgumentException('消息内容不能为空');
        }
        
        $data = [
            'admin_id'    => $admin_id,
            'msg'         => $content,
            'create_time' => time(),
        ];
        
        $result = Db::name('admin_notification')->insert($data);
        if ($result === false) {
            throw new \Exception('数据库插入失败');
        }
    }

    /**
     * 给所有管理员发送消息
     * @param string $content 消息内容
     * @return void
     */
    public static function sendAll(string $content): void
    {
        if (empty($content)) {
            throw new InvalidArgumentException('消息内容不能为空');
        }
        $admin_ids = Db::name('admin')->column('id');
        if (empty($admin_ids)) {
            throw new InvalidArgumentException('没有找到任何管理员');
        }
        
        $data = [];
        foreach ($admin_ids as $id) {
            $data[] = [
                'admin_id'    => $id,
                'msg'         => $content,
                'create_time' => time(),
            ];
        }
        
        // 使用事务处理批量插入
        Db::startTrans();
        try {
            Db::name('admin_notification')->insertAll($data);
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw new \Exception('发送消息失败：' . $e->getMessage());
        }
    }

    /**
     * 给指定分组的管理员发送消息
     * @param int    $group_id 分组ID
     * @param string $content  消息内容
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function sendByGroup(int $group_id, string $content): void
    {
        if ($group_id <= 0) {
            throw new InvalidArgumentException('分组ID必须为正整数');
        }
        if (empty($content)) {
            throw new InvalidArgumentException('消息内容不能为空');
        }
        $group = Db::name('admin_group')->where('id', $group_id)->find();
        if (empty($group)) {
            throw new InvalidArgumentException('该分组不存在');
        }
        $admin_ids = Db::name('admin')->alias('a')->join('admin_group_access b', 'a.id=b.uid')->where('b.group_id', $group_id)->column('a.id');
        if (empty($admin_ids)) {
            throw new InvalidArgumentException('该分组下没有管理员');
        }
        $admin_ids = array_unique($admin_ids);
        $data = [];
        foreach ($admin_ids as $id) {
            $data[] = [
                'admin_id'    => $id,
                'msg'         => $content,
                'create_time' => time(),
            ];
        }
        
        // 使用事务处理批量插入
        Db::startTrans();
        try {
            Db::name('admin_notification')->insertAll($data);
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw new \Exception('发送消息失败：' . $e->getMessage());
        }
    }
}