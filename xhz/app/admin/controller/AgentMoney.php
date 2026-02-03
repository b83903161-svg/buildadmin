<?php

namespace app\admin\controller;

use Throwable;
use think\facade\Db;
use app\common\controller\Backend;
use app\admin\model\Admin as AdminModel;

/**
 * 代理余额管理
 * 超管给一级代理上分，代理给下级代理上分
 */
class AgentMoney extends Backend
{
    protected object $model;

    /**
     * 代理级别对应的角色组ID
     */
    protected array $agentGroupMap = [
        1 => 5,  // 一级代理 -> group_id=5
        2 => 6,  // 二级代理 -> group_id=6
        3 => 7,  // 三级代理 -> group_id=7
    ];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new AdminModel();
    }

    /**
     * 获取当前管理员的代理级别
     */
    protected function getAdminLevel(int $adminId = 0): int
    {
        if ($adminId === 0) {
            $adminId = $this->auth->id;
        }
        if ($adminId == 1) {
            return 0; // ID=1 是超管
        }
        $admin = Db::name('admin')->where('id', $adminId)->find();
        return (int)($admin['level'] ?? 0);
    }

    /**
     * 获取代理列表（显示直接下级代理，上级可以展开查看下级的下级）
     */
    public function index(): void
    {
        list($where, $alias, $limit, $order) = $this->queryBuilder();
        $parentId = $this->request->get('parent_id/d', 0);
        
        // 构建查询条件
        $query = Db::name('admin')
            ->field('id, username, nickname, money, level, parent_id, status, create_time');
        
        if ($parentId > 0) {
            // 查看指定代理的下级
            // 验证权限：只能查看自己或下级的下级
            if (!$this->auth->isSuperAdmin()) {
                $subordinateIds = $this->getAllSubordinateIds($this->auth->id);
                $subordinateIds[] = $this->auth->id;
                if (!in_array($parentId, $subordinateIds)) {
                    $this->error('您没有权限查看');
                }
            }
            $query->where('parent_id', $parentId);
        } else if ($this->auth->isSuperAdmin()) {
            // 超管默认看一级代理
            $query->where('level', 1);
        } else {
            // 代理默认看自己的直接下级
            $query->where('parent_id', $this->auth->id);
        }
        
        // 只显示代理（level > 0）
        $query->where('level', '>', 0);
        
        $list = $query->order('id', 'desc')->paginate($limit);
        
        // 格式化数据
        $items = [];
        $levelNames = [1 => '一级代理', 2 => '二级代理', 3 => '三级代理'];
        foreach ($list->items() as $item) {
            $item['level_text'] = $levelNames[$item['level']] ?? '未知';
            $item['money_raw'] = (float)$item['money'];
            $item['money'] = number_format($item['money'], 2);
            // 检查是否有下级
            $item['has_children'] = Db::name('admin')->where('parent_id', $item['id'])->where('level', '>', 0)->count() > 0;
            // 获取上级信息
            if ($item['parent_id'] > 0) {
                $parent = Db::name('admin')->where('id', $item['parent_id'])->find();
                $item['parent_name'] = $parent ? ($parent['nickname'] ?: $parent['username']) : '未知';
            } else {
                $item['parent_name'] = '-';
            }
            $items[] = $item;
        }
        
        // 获取我的余额
        $myMoney = (float)Db::name('admin')->where('id', $this->auth->id)->value('money');
        
        $this->success('', [
            'list'   => $items,
            'total'  => $list->total(),
            'my_balance' => number_format($myMoney, 2),
            'my_balance_raw' => $myMoney,
            'remark' => '代理余额管理：上级给下级上分，上级余额减少，下级余额增加',
        ]);
    }

    /**
     * 给代理上分（上级给下级上分，上级余额减少，下级余额增加）
     */
    public function addMoney(): void
    {
        $adminId = $this->request->post('admin_id/d', 0);
        $money = $this->request->post('money/f', 0);
        $remark = $this->request->post('remark/s', '');
        
        if (!$adminId || $money <= 0) {
            $this->error('参数错误');
        }
        
        // 获取目标代理信息
        $targetAdmin = Db::name('admin')->where('id', $adminId)->find();
        if (!$targetAdmin) {
            $this->error('代理不存在');
        }
        
        // 验证权限：只能给自己的直接下级上分
        $currentLevel = $this->getAdminLevel();
        
        if ($currentLevel === 0) {
            // 总后端只能给一级代理上分
            if ($targetAdmin['level'] != 1) {
                $this->error('您只能给一级代理上分');
            }
        } else if ($currentLevel >= 1 && $currentLevel <= 2) {
            // 一级代理能给二级代理上分，二级代理能给三级代理上分
            $targetLevel = $targetAdmin['level'];
            if ($targetAdmin['parent_id'] != $this->auth->id || $targetLevel != ($currentLevel + 1)) {
                $this->error('您只能给自己的直接下级代理上分');
            }
        } else {
            // 三级代理不能给代理上分
            $this->error('三级代理不能给代理上分');
        }
        
        // 检查自己的余额是否足够（包括超管）
        $myMoney = (float)Db::name('admin')->where('id', $this->auth->id)->value('money');
        if ($myMoney < $money) {
            $this->error('您的余额不足，当前余额：' . number_format($myMoney, 2) . '元');
        }
        
        Db::startTrans();
        try {
            $beforeMoney = (float)$targetAdmin['money'];
            $afterMoney = $beforeMoney + $money;
            
            // 给目标代理加钱
            Db::name('admin')
                ->where('id', $adminId)
                ->update(['money' => $afterMoney]);
            
            // 扣减自己的余额（所有人都要扣，包括超管）
            $myBeforeMoney = $myMoney;
            $myAfterMoney = $myMoney - $money;
            Db::name('admin')
                ->where('id', $this->auth->id)
                ->update(['money' => $myAfterMoney]);
            
            // 记录下级的收款日志
            Db::name('admin_money_log')->insert([
                'admin_id' => $adminId,
                'operator_id' => $this->auth->id,
                'type' => 1, // 1=上分（收入）
                'money' => $money,
                'before' => $beforeMoney,
                'after' => $afterMoney,
                'remark' => $remark ?: '上级拨款',
                'create_time' => time(),
            ]);
            
            // 记录自己的扣款日志
            Db::name('admin_money_log')->insert([
                'admin_id' => $this->auth->id,
                'operator_id' => $this->auth->id,
                'type' => 2, // 2=下分（支出）
                'money' => $money,
                'before' => $myBeforeMoney,
                'after' => $myAfterMoney,
                'remark' => '给下级[' . ($targetAdmin['nickname'] ?: $targetAdmin['username']) . ']上分',
                'create_time' => time(),
            ]);
            
            Db::commit();
            
            $this->success('上分成功！下级余额：' . number_format($afterMoney, 2) . '元，您的余额：' . number_format($myAfterMoney, 2) . '元');
            
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('上分失败：' . $e->getMessage());
        }
    }

    /**
     * 给代理下分（从下级收回余额，下级余额减少，上级余额增加）
     */
    public function subMoney(): void
    {
        $adminId = $this->request->post('admin_id/d', 0);
        $money = $this->request->post('money/f', 0);
        $remark = $this->request->post('remark/s', '');
        
        if (!$adminId || $money <= 0) {
            $this->error('参数错误');
        }
        
        // 获取目标代理信息
        $targetAdmin = Db::name('admin')->where('id', $adminId)->find();
        if (!$targetAdmin) {
            $this->error('代理不存在');
        }
        
        // 验证权限：只能给自己的直接下级下分
        $currentLevel = $this->getAdminLevel();
        
        if ($currentLevel === 0) {
            // 总后端只能给一级代理下分
            if ($targetAdmin['level'] != 1) {
                $this->error('您只能给一级代理下分');
            }
        } else if ($currentLevel >= 1 && $currentLevel <= 2) {
            // 一级代理能给二级代理下分，二级代理能给三级代理下分
            $targetLevel = $targetAdmin['level'];
            if ($targetAdmin['parent_id'] != $this->auth->id || $targetLevel != ($currentLevel + 1)) {
                $this->error('您只能给自己的直接下级代理下分');
            }
        } else {
            // 三级代理不能给代理下分
            $this->error('三级代理不能给代理下分');
        }
        
        // 检查下级余额是否足够
        if ($targetAdmin['money'] < $money) {
            $this->error('下级余额不足，当前余额：' . number_format($targetAdmin['money'], 2) . '元');
        }
        
        Db::startTrans();
        try {
            $beforeMoney = (float)$targetAdmin['money'];
            $afterMoney = $beforeMoney - $money;
            
            // 扣减下级余额
            Db::name('admin')
                ->where('id', $adminId)
                ->update(['money' => $afterMoney]);
            
            // 钱回到自己账户（包括超管）
            $myMoney = (float)Db::name('admin')->where('id', $this->auth->id)->value('money');
            $myBeforeMoney = $myMoney;
            $myAfterMoney = $myMoney + $money;
            Db::name('admin')
                ->where('id', $this->auth->id)
                ->update(['money' => $myAfterMoney]);
            
            // 记录下级的扣款日志
            Db::name('admin_money_log')->insert([
                'admin_id' => $adminId,
                'operator_id' => $this->auth->id,
                'type' => 2, // 2=下分（支出）
                'money' => $money,
                'before' => $beforeMoney,
                'after' => $afterMoney,
                'remark' => $remark ?: '上级收回',
                'create_time' => time(),
            ]);
            
            // 记录自己的收款日志
            Db::name('admin_money_log')->insert([
                'admin_id' => $this->auth->id,
                'operator_id' => $this->auth->id,
                'type' => 1, // 1=上分（收入）
                'money' => $money,
                'before' => $myBeforeMoney,
                'after' => $myAfterMoney,
                'remark' => '从下级[' . ($targetAdmin['nickname'] ?: $targetAdmin['username']) . ']收回',
                'create_time' => time(),
            ]);
            
            Db::commit();
            
            $this->success('下分成功！下级余额：' . number_format($afterMoney, 2) . '元，您的余额：' . number_format($myAfterMoney, 2) . '元');
            
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('下分失败：' . $e->getMessage());
        }
    }

    /**
     * 获取我的余额
     */
    public function myBalance(): void
    {
        $money = (float)Db::name('admin')->where('id', $this->auth->id)->value('money');
        $levelNames = [0 => '超级管理员', 1 => '一级代理', 2 => '二级代理', 3 => '三级代理'];
        $myLevel = $this->getAdminLevel();
        
        $this->success('', [
            'balance' => number_format($money, 2),
            'balance_raw' => $money,
            'level' => $myLevel,
            'level_text' => $levelNames[$myLevel] ?? '未知',
            'is_super' => $this->auth->isSuperAdmin(),
        ]);
    }

    /**
     * 获取代理上下分记录（上级可以看到所有下级的账单）
     */
    public function logs(): void
    {
        $adminId = $this->request->get('admin_id/d', 0);
        $page = $this->request->get('page/d', 1);
        $limit = $this->request->get('limit/d', 20);
        
        $query = Db::name('admin_money_log');
        
        if ($adminId) {
            // 查看指定代理的记录，需要验证权限
            if (!$this->auth->isSuperAdmin()) {
                // 检查是否是自己或下级
                $subordinateIds = $this->getAllSubordinateIds($this->auth->id);
                $subordinateIds[] = $this->auth->id;
                if (!in_array($adminId, $subordinateIds)) {
                    $this->error('您没有权限查看该账单');
                }
            }
            $query->where('admin_id', $adminId);
        } else {
            // 查看自己和所有下级的记录
            if ($this->auth->isSuperAdmin()) {
                // 超管看所有
            } else {
                // 获取自己和所有下级的ID
                $subordinateIds = $this->getAllSubordinateIds($this->auth->id);
                $subordinateIds[] = $this->auth->id;
                $query->whereIn('admin_id', $subordinateIds);
            }
        }
        
        // 重新创建查询以获取正确的count
        $countQuery = clone $query;
        $total = $countQuery->count();
        
        $list = $query->order('id', 'desc')
            ->page($page, $limit)
            ->select()
            ->toArray();
        
        // 补充操作人和被操作人信息
        foreach ($list as &$item) {
            $admin = Db::name('admin')->where('id', $item['admin_id'])->find();
            $operator = Db::name('admin')->where('id', $item['operator_id'])->find();
            $item['admin_name'] = $admin['nickname'] ?? $admin['username'] ?? '未知';
            $item['operator_name'] = $operator['nickname'] ?? $operator['username'] ?? '未知';
            $item['type_text'] = $item['type'] == 1 ? '收入' : '支出';
            $item['money'] = number_format($item['money'], 2);
            $item['before'] = number_format($item['before'], 2);
            $item['after'] = number_format($item['after'], 2);
            $item['create_time_text'] = date('Y-m-d H:i:s', $item['create_time']);
        }
        
        $this->success('', [
            'list' => $list,
            'total' => $total,
        ]);
    }
    
    /**
     * 递归获取所有下级代理ID
     */
    protected function getAllSubordinateIds(int $adminId): array
    {
        $ids = [];
        $children = Db::name('admin')->where('parent_id', $adminId)->column('id');
        foreach ($children as $childId) {
            $ids[] = $childId;
            $grandChildren = $this->getAllSubordinateIds($childId);
            $ids = array_merge($ids, $grandChildren);
        }
        return $ids;
    }
}
