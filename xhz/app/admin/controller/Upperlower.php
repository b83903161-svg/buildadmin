<?php

namespace app\admin\controller;

use Throwable;
use think\facade\Db;
use app\admin\model\User;
use app\admin\model\UserMoneyLog;
use app\admin\model\Admin as AdminModel;
use app\common\model\ChatMessage;
use app\common\controller\Backend;
use GatewayWorker\Lib\Gateway;
use think\exception\HttpResponseException;

/**
 * 上下分审核
 */
class Upperlower extends Backend
{
    /**
     * Upperlower模型对象
     * @var object
     * @phpstan-var \app\common\model\Upperlower
     */
    protected object $model;

    protected array|string $preExcludeFields = ['id', 'create_time', 'update_time'];

    protected array $withJoinTable = ['user'];

    protected string|array $quickSearchField = ['id'];

    /**
     * 无需权限验证的方法
     * 所有代理都需要这些功能：给下级代理上下分、给会员上下分、查账单、添加代理
     * @var array
     */
    protected array $noNeedPermission = ['stats', 'directUpper', 'directLower', 'bills', 'addagent'];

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
        $this->model = new \app\common\model\Upperlower();
    }

    /**
     * 获取当前管理员的代理级别
     * @return int 0=超管, 1=一级代理, 2=二级代理, 3=三级代理
     */
    protected function getAdminLevel(): int
    {
        if (!$this->auth) {
            return 0;
        }
        if ($this->auth->isSuperAdmin()) {
            return 0;
        }
        try {
            $admin = Db::name('admin')->where('id', $this->auth->id)->find();
            if (!$admin) {
                return 0;
            }
            return (int)($admin['level'] ?? 0);
        } catch (Throwable $e) {
            \think\facade\Log::error('获取管理员级别失败: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * 获取当前代理能创建的下级代理级别
     * @return int|false 返回false表示不能创建
     */
    protected function getCanCreateLevel(): int|false
    {
        $currentLevel = $this->getAdminLevel();
        if ($currentLevel === 0) {
            return 1; // 超管只能创建一级代理
        }
        if ($currentLevel >= 3) {
            return false; // 三级代理不能创建下级
        }
        return $currentLevel + 1; // 一级创建二级，二级创建三级
    }

    /**
     * 检查分组权限
     * @param array $groups
     * @return void
     */
    private function checkGroupAuth(array $groups): void
    {
        if ($this->auth->isSuperAdmin()) {
            return;
        }
        $authGroups = $this->auth->getAllAuthGroups('allAuthAndOthers');
        foreach ($groups as $group) {
            if (!in_array($group, $authGroups)) {
                $this->error(__('You have no permission to add an administrator to this group!'));
            }
        }
    }

    /**
     * 添加代理
     * @throws Throwable
     */
    public function addagent(): void
    {
        if ($this->request->isPost()) {
            $data = $this->request->post();
            if (!$data) {
                $this->error(__('Parameter %s can not be empty', ['']));
            }

            // 使用 Admin 模型
            $adminModel = new AdminModel();
// 
            // 模型验证
            $validationError = null;
            if ($this->modelValidate) {
                try {
                    $validate = str_replace("\\model\\", "\\validate\\", get_class($adminModel));
                    if (class_exists($validate)) {
                        $validate = new $validate();
                        $validate->scene('add')->check($data);
                    }
                } catch (HttpResponseException $e) {
                    throw $e;
                } catch (Throwable $e) {
                    $validationError = $e->getMessage();
                }
            }
            
            if ($validationError !== null) {
                $this->error($validationError);
            }

            $passwd = $data['password'] ?? ''; // 密码将被排除不直接入库
            
            // 排除字段
            $excludeFields = ['create_time', 'update_time', 'password', 'salt', 'login_failure', 'last_login_time', 'last_login_ip'];
            foreach ($excludeFields as $field) {
                unset($data[$field]);
            }
            
            // 获取当前管理员能创建的代理级别
            $canCreateLevel = $this->getCanCreateLevel();
            
            // 检查是否选择了代理角色组
            $isCreatingAgent = false;
            $targetLevel = 0;
            if (!empty($data['group_arr']) && is_array($data['group_arr'])) {
                foreach ($data['group_arr'] as $groupId) {
                    $level = array_search($groupId, $this->agentGroupMap);
                    if ($level !== false) {
                        $isCreatingAgent = true;
                        $targetLevel = $level;
                        break;
                    }
                }
            }
            
            // 如果是创建代理，检查权限
            if ($isCreatingAgent) {
                if ($canCreateLevel === false) {
                    $this->error('您没有权限创建代理账号');
                }
                if ($targetLevel != $canCreateLevel) {
                    $levelNames = [1 => '一级代理', 2 => '二级代理', 3 => '三级代理'];
                    $this->error('您只能创建' . ($levelNames[$canCreateLevel] ?? '下级代理'));
                }
                // 设置代理级别
                $data['level'] = $targetLevel;
            }
            
            // 设置 parent_id
            if (!$this->auth->isSuperAdmin()) {
                $data['parent_id'] = $this->auth->id;
            } else {
                $data['parent_id'] = isset($data['parent_id']) ? (int)$data['parent_id'] : 0;
            }
            
            // 初始化代理余额为0
            $data['money'] = 0;
            // print_r($data);
            $result = false;
            // if (!empty($data['group_arr']) && is_array($data['group_arr'])) {
            //     $this->checkGroupAuth($data['group_arr']);
            // }
            
            $adminModel->startTrans();
            try {
                $result = $adminModel->save($data);
                if ($result && !empty($data['group_arr']) && is_array($data['group_arr'])) {
                    $groupAccess = [];
                    foreach ($data['group_arr'] as $datum) {
                        $groupAccess[] = [
                            'uid'      => $adminModel->id,
                            'group_id' => $datum,
                        ];
                    }
                    if (!empty($groupAccess)) {
                        Db::name('admin_group_access')->insertAll($groupAccess);
                    }
                }
                $adminModel->commit();

                if (!empty($passwd)) {
                    $adminModel->resetPassword($adminModel->id, $passwd);
                }
            } catch (HttpResponseException $e) {
                $adminModel->rollback();
                throw $e;
            } catch (Throwable $e) {
                $adminModel->rollback();
                \think\facade\Log::error('Upperlower::addagent() - 保存失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                $errorMsg = $e->getMessage();
            }
            
            if (isset($errorMsg)) {
                $this->error($errorMsg);
            }
            
            if ($result !== false) {
                $this->success(__('Added successfully'));
            } else {
                $this->error(__('No rows were added'));
            }
        }

        $this->error(__('Parameter error'));
    }



    /**
     * 查看
     * @throws Throwable
     */
    public function index(): void
    {
        // 如果是 select 则转发到 select 方法，若未重写该方法，其实还是继续执行 index
        if ($this->request->param('select')) {
            $this->select();
        }

        /**
         * 1. withJoin 不可使用 alias 方法设置表别名，别名将自动使用关联模型名称（小写下划线命名规则）
         * 2. 以下的别名设置了主表别名，同时便于拼接查询参数等
         * 3. paginate 数据集可使用链式操作 each(function($item, $key) {}) 遍历处理
         */
        list($where, $alias, $limit, $order) = $this->queryBuilder();
        
        // 代理只能看到旗下用户的上下分记录
        $agentUserIds = $this->getAgentUserIds();
        if (!$agentUserIds['all']) {
            // 获取主表别名
            $modelTable = strtolower($this->model->getTable());
            $mainTableAlias = $alias[$modelTable] . '.';
            
            if (empty($agentUserIds['user_ids'])) {
                // 如果没有旗下用户，返回空结果
                $where[] = [$mainTableAlias . 'id', '=', 0];
            } else {
                $where[] = [$mainTableAlias . 'user_id', 'in', $agentUserIds['user_ids']];
            }
        }
        
        $res = $this->model
            ->withJoin($this->withJoinTable, $this->withJoinType)
            ->visible(['user' => ['id', 'username', 'nickname']])
            ->alias($alias)
            ->where($where)
            ->order($order)
            ->paginate($limit);

        $this->success('', [
            'list'   => $res->items(),
            'total'  => $res->total(),
            'remark' => get_route_remark(),
        ]);
    }

    /**
     * 重写select
     * @throws Throwable
     */
    public function select(): void
    {
        list($where, $alias, $limit, $order) = $this->queryBuilder();
        
        // 代理只能看到旗下用户的上下分记录
        $agentUserIds = $this->getAgentUserIds();
        if (!$agentUserIds['all']) {
            // 获取主表别名
            $modelTable = strtolower($this->model->getTable());
            $mainTableAlias = $alias[$modelTable] . '.';
            
            if (empty($agentUserIds['user_ids'])) {
                // 如果没有旗下用户，返回空结果
                $where[] = [$mainTableAlias . 'id', '=', 0];
            } else {
                $where[] = [$mainTableAlias . 'user_id', 'in', $agentUserIds['user_ids']];
            }
        }
        
        $res = $this->model
            ->withJoin($this->withJoinTable, $this->withJoinType)
            ->visible(['user' => ['id', 'username', 'nickname']])
            ->alias($alias)
            ->where($where)
            ->order($order)
            ->paginate($limit);

        $this->success('', [
            'list'   => $res->items(),
            'total'  => $res->total(),
            'remark' => get_route_remark(),
        ]);
    }

    /**
     * 通过申请
     * @throws Throwable
     */
    public function approve(): void
    {
        $id = $this->request->post('id/d', 0);
        if (!$id) {
            $this->error('参数错误');
        }
        $res = 0;
        Db::startTrans();
        $approveError = null;
        try {
            $upperlower = $this->model->find($id);
            if (!$upperlower) {
                $approveError = '申请不存在';
            } elseif ($upperlower->status != '0') {
                $approveError = '该申请已处理';
            }

            if ($approveError === null) {
                // 获取用户
                $user = User::where('id', $upperlower->user_id)->lock(true)->find();
                if (!$user) {
                    $approveError = '用户不存在';
                } elseif (!$this->auth->isSuperAdmin()) {
                    // 权限检查：非超管只能处理自己旗下的用户
                    $agentUserIds = $this->getAgentUserIds();
                    if (!$agentUserIds['all'] && !in_array($user->id, $agentUserIds['user_ids'])) {
                        $approveError = '您没有权限处理该用户的上下分申请';
                    }
                }
            }

            // 如果是上分，给用户加钱
            if ($approveError === null && $upperlower->type == '1') {
                // 非超管代理需要检查自己的余额
                if (!$this->auth->isSuperAdmin()) {
                    $adminMoney = Db::name('admin')->where('id', $this->auth->id)->value('money');
                    if ($adminMoney < $upperlower->money) {
                        Db::rollback();
                        $approveError = '您的余额不足，当前余额：' . number_format($adminMoney, 2) . '元，无法给用户上分';
                    }
                    
                    // 扣减代理余额
                    Db::name('admin')
                        ->where('id', $this->auth->id)
                        ->dec('money', $upperlower->money)
                        ->update();
                    
                    // 记录代理扣款日志
                    Db::name('admin_money_log')->insert([
                        'admin_id' => $this->auth->id,
                        'operator_id' => $this->auth->id,
                        'type' => 2, // 2=下分（扣减）
                        'money' => $upperlower->money,
                        'before' => $adminMoney,
                        'after' => $adminMoney - $upperlower->money,
                        'remark' => "给用户[{$user->nickname}]上分",
                        'create_time' => time(),
                    ]);
                }
                
                if ($approveError === null) {
                    // 获取用户当前余额（分）
                    $userData = $user->getData();
                    $beforeMoney = $userData['money'] ?? 0; // 数据库存储的是分
                    
                    // 计算加钱后的余额
                    $addMoneyInCents = bcmul($upperlower->money, 100, 0); // 转换为分
                    $afterMoneyInCents = bcadd($beforeMoney, $addMoneyInCents, 0); // 计算加钱后的余额（分）
                    $afterMoneyInYuan = bcdiv($afterMoneyInCents, 100, 2); // 转换为元（用于显示）
                    
                    // 保存余额变动记录
                    $moneyLog = new UserMoneyLog();
                    $moneyLog->user_id = $upperlower->user_id;
                    $moneyLog->money = $upperlower->money; // 正数表示增加（元）
                    $moneyLog->before = bcdiv($beforeMoney, 100, 2); // 加钱前余额（元）
                    $moneyLog->after = $afterMoneyInYuan; // 加钱后余额（元）
                    $moneyLog->memo = "上分审核通过：{$upperlower->money}元";
                    $moneyLog->save();
                    
                    // 更新用户余额（User 模型的 setMoneyAttr 会自动将元转换为分）
                    $user->money = $afterMoneyInYuan;
                    $user->save();
                }
            } elseif ($approveError === null && $upperlower->type == '2') {
                // 下分：检查余额是否足够
                $userData = $user->getData();
                $currentMoney = isset($userData['money']) ? bcdiv($userData['money'], 100, 2) : 0;
                
                if ($currentMoney < $upperlower->money) {
                    Db::rollback();
                    $approveError = '用户余额不足，无法下分';
                } else {
                    // 扣除用户余额
                    $beforeMoney = $userData['money'] ?? 0; // 数据库存储的是分
                    $subMoneyInCents = bcmul($upperlower->money, 100, 0); // 转换为分
                    $afterMoneyInCents = bcsub($beforeMoney, $subMoneyInCents, 0); // 计算扣除后的余额（分）
                    $afterMoneyInYuan = bcdiv($afterMoneyInCents, 100, 2); // 转换为元（用于显示）
                    
                    // 保存余额变动记录
                    $moneyLog = new UserMoneyLog();
                    $moneyLog->user_id = $upperlower->user_id;
                    $moneyLog->money = -$upperlower->money; // 负数表示扣除（元）
                    $moneyLog->before = bcdiv($beforeMoney, 100, 2); // 扣除前余额（元）
                    $moneyLog->after = $afterMoneyInYuan; // 扣除后余额（元）
                    $moneyLog->memo = "下分审核通过：{$upperlower->money}元";
                    $moneyLog->save();
                    
                    // 更新用户余额
                    $user->money = $afterMoneyInYuan;
                    $user->save();
                    
                    // 非超管代理：用户下分的钱回到代理账户
                    if (!$this->auth->isSuperAdmin()) {
                        $adminMoney = Db::name('admin')->where('id', $this->auth->id)->value('money');
                        
                        Db::name('admin')
                            ->where('id', $this->auth->id)
                            ->inc('money', $upperlower->money)
                            ->update();
                        
                        // 记录代理收款日志
                        Db::name('admin_money_log')->insert([
                            'admin_id' => $this->auth->id,
                            'operator_id' => $this->auth->id,
                            'type' => 1, // 1=上分（增加）
                            'money' => $upperlower->money,
                            'before' => $adminMoney,
                            'after' => $adminMoney + $upperlower->money,
                            'remark' => "用户[{$user->nickname}]下分回收",
                            'create_time' => time(),
                        ]);
                    }
                }
            }

            if ($approveError === null) {
                // 更新申请状态
                $upperlower->status = '1'; // 通过
                $upperlower->examine_time = time() * 1000; // 毫秒时间戳
                $upperlower->adminid = $this->auth->id;
                $upperlower->save();

                Db::commit();
                
                // 获取最终的用户余额（注意：User模型的money字段会自动通过getMoneyAttr转换为元）
                $user = User::find($upperlower->user_id);
                $finalBalance = $user ? floatval($user->money) : 0;
                
                // 构建广播数据
                $typeText = $upperlower->type == '1' ? '上分' : '下分';
                
                // 获取群组ID（默认22为h5聊天群）
                $groupId = '22';
                
                // 获取机器人管理员信息
                $robotAdminUser = User::find(1);
                $adminSenderData = [
                    'id' => 1,
                    'username' => $robotAdminUser->username ?? 'admin',
                    'nickname' => $robotAdminUser->nickname ?? '机器人',
                    'avatar' => $robotAdminUser->avatar ?? '',
                    'name' => $robotAdminUser->nickname ?? '机器人',
                    'member_id' => 1,
                    'group_id' => $groupId,
                ];
                
                // 构建机器人成功回复消息
                $replyText = "{$typeText}{$upperlower->money}成功当前余额：" . number_format($finalBalance, 2);
                
                $replyMessageData = [
                    'message_id' => ChatMessage::generateMessageId(),
                    'group_id' => $groupId,
                    'sender_id' => 'admin_1',
                    'sender_type' => 'admin',
                    'type' => 'text',
                    'payload' => [
                        'text' => $replyText,
                    ],
                    'sender_data' => $adminSenderData,
                    'status' => 'success',
                    'recalled' => '0',
                    'is_hide' => '0',
                    'timestamp' => (int)(microtime(true) * 1000),
                    'extra_data' => [
                        'upperlower_reply' => true,
                        'upperlower_id' => $upperlower->id,
                        'status' => 'approved',
                        'type' => $upperlower->type,
                        'money' => $upperlower->money,
                        'current_balance' => $finalBalance,
                        'user_id' => $upperlower->user_id,
                    ]
                ];
                
                // 保存机器人回复消息到数据库
                try {
                    ChatMessage::saveMessage($replyMessageData);
                } catch (Throwable $messageError) {
                    \think\facade\Log::warning("保存聊天消息失败: " . $messageError->getMessage());
                }
                
                // 广播机器人回复消息到所有在线用户
                $replyBroadcastData = [
                    'type' => 'upperlower-approved',
                    'data' => [
                        'messageId' => $replyMessageData['message_id'],
                        'groupId' => $groupId,
                        'senderId' => $replyMessageData['sender_id'],
                        'senderData' => $adminSenderData,
                        'type' => 'text',
                        'payload' => $replyMessageData['payload'],
                        'timestamp' => $replyMessageData['timestamp'],
                        'recalled' => false,
                        'status' => 'success',
                        'isHide' => 0,
                        'userId' => $upperlower->user_id,
                        'operationType' => $typeText,
                        'amount' => (float)$upperlower->money,
                        'currentBalance' => $finalBalance,
                    ],
                    'path' => 'admin/Upperlower/approve',
                    'time' => time(),
                ];
                
                try {
                    Gateway::sendToAll(json_encode($replyBroadcastData, JSON_UNESCAPED_UNICODE));
                } catch (Throwable $broadcastError) {
                    \think\facade\Log::warning("广播机器人回复消息失败: " . $broadcastError->getMessage());
                }
                
                $broadcastData = [
                    'type' => 'upper-lower-notify',
                    'data' => [
                        'userId' => $upperlower->user_id,
                        'username' => $user?->username ?? '未知用户',
                        'nickname' => $user?->nickname ?? '未知用户',
                        'operationType' => $upperlower->type, // 1=上分, 2=下分
                        'operationText' => $typeText,
                        'amount' => (float)$upperlower->money,
                        'beforeBalance' => (float)bcdiv($userData['money'] ?? 0, 100, 2),
                        'afterBalance' => $finalBalance,
                        'status' => 'success',
                        'message' => "用户 {$user?->nickname} {$typeText}成功：{$upperlower->money}元，当前余额：{$finalBalance}元",
                        'timestamp' => time() * 1000,
                    ],
                    'path' => 'admin/Upperlower/approve',
                    'time' => time(),
                ];
                
                // 发送广播给所有连接的用户
                try {
                    Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
                } catch (Throwable $broadcastError) {
                    // 广播失败不影响主业务
                    \think\facade\Log::warning("上下分广播失败: " . $broadcastError->getMessage());
                }
                
                $res = 1;
            }

        } catch (HttpResponseException $e) {
            Db::rollback();
            throw $e;
        } catch (Throwable $e) {
            Db::rollback();
            $approveError = $e->getMessage();
        }
        
        if (isset($approveError)) {
            $this->error($approveError);
        } elseif ($res) {
            $this->success('操作成功');
        }else{
            $this->error('操作失败：' . $e->getMessage());
        }
    }

    /**
     * 代理直接给会员上分（不需要用户申请）
     * 权限规则：
     * - 总后端（level=0）只能给一级代理（level=1）上分
     * - 一级代理（level=1）能给二级代理（level=2）和会员上分
     * - 二级代理（level=2）能给三级代理（level=3）和会员上分
     * - 三级代理（level=3）只能给会员上分
     * @throws Throwable
     */
    public function directUpper(): void
    {
        $userId = $this->request->post('user_id/d', 0);
        $money = $this->request->post('money/f', 0);
        $targetType = $this->request->post('target_type/s', 'user'); // 'user'=会员, 'agent'=代理
        
        if (!$userId || $money <= 0) {
            $this->error('参数错误');
        }
        
        // 获取当前代理级别
        $currentLevel = $this->getCurrentAdminLevel();
        
        // 根据目标类型处理
        if ($targetType === 'agent') {
            // 给代理上分
            // 先检查代理是否存在（事务外）
            $targetAdmin = Db::name('admin')->where('id', $userId)->find();
            if (!$targetAdmin) {
                $this->error('代理不存在');
            }
            
            // 权限检查：只能给自己的直接下级代理上分
            if ($currentLevel === 0) {
                // 总后端只能给一级代理上分，总后端可以无限上分（不检查余额）
                if ($targetAdmin['level'] != 1) {
                    $this->error('您只能给一级代理上分');
                }
            } else if ($currentLevel >= 1 && $currentLevel <= 2) {
                // 一级代理能给二级代理上分，二级代理能给三级代理上分
                $targetLevel = $targetAdmin['level'];
                if ($targetAdmin['parent_id'] != $this->auth->id || $targetLevel != ($currentLevel + 1)) {
                    $this->error('您只能给自己的直接下级代理上分');
                }
                
                // 非总后端需要检查余额（事务外预检查）
                $adminMoney = Db::name('admin')->where('id', $this->auth->id)->value('money');
                if ($adminMoney === null) {
                    $adminMoney = 0;
                }
                if ($adminMoney < $money) {
                    $this->error("代理余额不足，无法给下级代理上分。当前余额：" . number_format($adminMoney, 2) . '元，需要：' . number_format($money, 2) . '元');
                }
            } else {
                // 三级代理不能给代理上分
                $this->error('三级代理不能给代理上分');
            }
            
            // 给代理上分
            Db::startTrans();
            try {
                // 在事务内使用锁重新获取目标代理数据，确保一致性
                try {
                    $targetAdminLocked = Db::name('admin')->where('id', $userId)->lock(true)->find();
                } catch (\Exception $lockException) {
                    // 如果锁失败，使用普通查询
                    \think\facade\Log::warning('使用行锁失败，改用普通查询：' . $lockException->getMessage());
                    $targetAdminLocked = Db::name('admin')->where('id', $userId)->find();
                }
                
                if (!$targetAdminLocked) {
                    throw new \Exception('无法找到目标代理信息，代理ID：' . $userId);
                }
                
                $beforeMoney = (float)($targetAdminLocked['money'] ?? 0);
                $afterMoney = $beforeMoney + $money;
                
                // 给目标代理加钱
                $updateResult1 = Db::name('admin')
                    ->where('id', $userId)
                    ->update(['money' => $afterMoney]);
                if ($updateResult1 === false) {
                    throw new \Exception('更新目标代理余额失败，目标代理ID：' . $userId . '，金额：' . $afterMoney);
                }
                
                // 记录目标代理的收款日志
                $logData1 = [
                    'admin_id' => $userId,
                    'operator_id' => $this->auth->id,
                    'type' => 1, // 1=上分（收入）
                    'money' => $money,
                    'before' => $beforeMoney,
                    'after' => $afterMoney,
                    'remark' => '上级代理上分',
                    'create_time' => time(),
                ];
                try {
                    $logResult1 = Db::name('admin_money_log')->insert($logData1);
                    if ($logResult1 === false || $logResult1 === 0) {
                        throw new \Exception('记录目标代理日志失败，返回结果：' . var_export($logResult1, true) . '，数据：' . json_encode($logData1, JSON_UNESCAPED_UNICODE));
                    }
                } catch (\Exception $insertException) {
                    throw new \Exception('记录目标代理日志异常：' . $insertException->getMessage() . '，数据：' . json_encode($logData1, JSON_UNESCAPED_UNICODE));
                }
                
                // 如果是非总后端，需要扣减自己的余额并记录日志
                if ($currentLevel > 0) {
                    // 在事务内使用锁重新获取自己的数据
                    try {
                        $myAdmin = Db::name('admin')->where('id', $this->auth->id)->lock(true)->find();
                    } catch (\Exception $lockException) {
                        \think\facade\Log::warning('使用行锁失败，改用普通查询：' . $lockException->getMessage());
                        $myAdmin = Db::name('admin')->where('id', $this->auth->id)->find();
                    }
                    
                    if (!$myAdmin) {
                        throw new \Exception('无法找到当前管理员信息，管理员ID：' . $this->auth->id);
                    }
                    
                    $myBeforeMoney = (float)($myAdmin['money'] ?? 0);
                    if ($myBeforeMoney < $money) {
                        throw new \Exception("余额不足，当前余额：" . number_format($myBeforeMoney, 2) . '元，需要：' . number_format($money, 2) . '元');
                    }
                    
                    // 扣减自己的余额
                    $myAfterMoney = $myBeforeMoney - $money;
                    $updateResult2 = Db::name('admin')
                        ->where('id', $this->auth->id)
                        ->update(['money' => $myAfterMoney]);
                    if ($updateResult2 === false) {
                        throw new \Exception('更新自己的余额失败，管理员ID：' . $this->auth->id . '，金额：' . $myAfterMoney);
                    }
                    
                    // 记录自己的扣款日志
                    $logData2 = [
                        'admin_id' => $this->auth->id,
                        'operator_id' => $this->auth->id,
                        'type' => 2, // 2=下分（支出）
                        'money' => $money,
                        'before' => $myBeforeMoney,
                        'after' => $myAfterMoney,
                        'remark' => '给下级代理[' . ($targetAdmin['nickname'] ?: $targetAdmin['username']) . ']上分',
                        'create_time' => time(),
                    ];
                    try {
                        $logResult2 = Db::name('admin_money_log')->insert($logData2);
                        if ($logResult2 === false || $logResult2 === 0) {
                            throw new \Exception('记录自己的日志失败，返回结果：' . var_export($logResult2, true) . '，数据：' . json_encode($logData2, JSON_UNESCAPED_UNICODE));
                        }
                    } catch (\Exception $insertException) {
                        throw new \Exception('记录自己的日志异常：' . $insertException->getMessage() . '，数据：' . json_encode($logData2, JSON_UNESCAPED_UNICODE));
                    }
                    
                    Db::commit();
                    $this->success('上分成功！下级代理余额：' . number_format($afterMoney, 2) . '元，您的余额：' . number_format($myAfterMoney, 2) . '元');
                } else {
                    // 总后端上分成功，不显示余额信息
                    Db::commit();
                    $this->success('上分成功！下级代理余额：' . number_format($afterMoney, 2) . '元');
                }
                
            } catch (HttpResponseException $e) {
                // HttpResponseException 是 $this->success() 抛出的正常异常，需要重新抛出
                throw $e;
            } catch (Throwable $e) {
                Db::rollback();
                $errorMsg = $e->getMessage();
                $errorType = get_class($e);
                $errorFile = $e->getFile();
                $errorLine = $e->getLine();
                $errorTrace = $e->getTraceAsString();
                
                // 如果异常消息为空，尝试从堆栈中提取信息
                if (empty($errorMsg)) {
                    $errorMsg = '数据库操作失败，请检查数据库连接和表结构';
                    // 尝试从堆栈跟踪中提取更多信息
                    if (!empty($errorTrace)) {
                        $lines = explode("\n", $errorTrace);
                        if (count($lines) > 0) {
                            $errorMsg .= ' | 堆栈：' . substr($lines[0], 0, 200);
                        }
                    }
                }
                
                // 记录详细错误信息
                $logMsg = sprintf(
                    '代理上分失败：%s | 异常类型：%s | 文件：%s | 行号：%d | 堆栈：%s | 参数：userId=%d, money=%f, currentLevel=%d',
                    $errorMsg,
                    $errorType,
                    $errorFile,
                    $errorLine,
                    substr($errorTrace, 0, 1000),
                    $userId,
                    $money,
                    $currentLevel
                );
                \think\facade\Log::error($logMsg);
                
                $errorMessage = '上分失败：' . $errorMsg;
            }
            
            if (isset($successMessage)) {
                $this->success($successMessage);
            } elseif (isset($errorMessage)) {
                $this->error($errorMessage);
            }
            return;
        }
        
        // 给会员上分
        $user = User::where('id', $userId)->lock(true)->find();
        if (!$user) {
            $this->error('用户不存在');
        }
        
        // 权限检查：只能给自己旗下的会员上分
        if ($currentLevel === 0) {
            // 总后端不能直接给会员上分，只能给一级代理上分
            $this->error('总后端只能给一级代理上分，不能直接给会员上分');
        } else {
            // 代理只能给自己旗下的会员上分
            $agentUserIds = $this->getAgentUserIds();
            if (!$agentUserIds['all'] && !in_array($user->id, $agentUserIds['user_ids'])) {
                $this->error('您没有权限给该用户上分');
            }
            
            // 检查代理余额（事务外预检查）
            $adminMoney = Db::name('admin')->where('id', $this->auth->id)->value('money');
            if ($adminMoney === null) {
                $adminMoney = 0;
            }
            if ($adminMoney < $money) {
                $this->error("代理余额不足，无法给会员上分。当前余额：" . number_format($adminMoney, 2) . '元，需要：' . number_format($money, 2) . '元');
            }
        }
        
        Db::startTrans();
        try {
            // 扣减代理余额（非超管）
            if ($currentLevel > 0) {
                // 在事务内使用锁重新检查余额，确保一致性
                $myAdmin = Db::name('admin')->where('id', $this->auth->id)->lock(true)->find();
                if (!$myAdmin) {
                    throw new \Exception('无法找到当前管理员信息');
                }
                $adminMoney = (float)($myAdmin['money'] ?? 0);
                if ($adminMoney < $money) {
                    throw new \Exception("余额不足，当前余额：" . number_format($adminMoney, 2) . '元，需要：' . number_format($money, 2) . '元');
                }
                
                $myBeforeMoney = $adminMoney;
                $myAfterMoney = $adminMoney - $money;
                
                $updateResult = Db::name('admin')
                    ->where('id', $this->auth->id)
                    ->update(['money' => $myAfterMoney]);
                if ($updateResult === false) {
                    throw new \Exception('更新代理余额失败');
                }
                
                // 记录代理扣款日志
                $logResult = Db::name('admin_money_log')->insert([
                    'admin_id' => $this->auth->id,
                    'operator_id' => $this->auth->id,
                    'type' => 2,
                    'money' => $money,
                    'before' => $myBeforeMoney,
                    'after' => $myAfterMoney,
                    'remark' => "直接给用户[{$user->nickname}]上分",
                    'create_time' => time(),
                ]);
                if (!$logResult) {
                    throw new \Exception('记录代理扣款日志失败');
                }
            }
            
            // 给用户加钱（UserMoneyLog 的 onBeforeInsert 会自动更新用户余额）
            // 保存余额变动记录
            $moneyLog = new UserMoneyLog();
            $moneyLog->user_id = $userId;
            $moneyLog->money = $money; // 正数表示增加（元），setMoneyAttr 会自动转换为分
            $moneyLog->memo = "管理员直接上分：{$money}元";
            // before 和 after 会在 onBeforeInsert 中自动设置
            $moneyLog->save();
            
            // 重新获取用户以获取更新后的余额
            $user->refresh();
            $afterMoneyInYuan = floatval($user->money);
            
            Db::commit();
            
            $this->success('上分成功，用户当前余额：' . $afterMoneyInYuan . '元');
            
        } catch (HttpResponseException $e) {
            // HttpResponseException 是 $this->success() 抛出的正常异常，需要重新抛出
            throw $e;
        } catch (Throwable $e) {
            Db::rollback();
            $errorMsg = $e->getMessage();
            if (empty($errorMsg)) {
                $errorMsg = '数据库操作失败，请检查数据库连接和表结构';
            }
            \think\facade\Log::error('会员上分失败：' . $errorMsg . ' | 异常类型：' . get_class($e) . ' | 文件：' . $e->getFile() . ' | 行号：' . $e->getLine() . ' | 堆栈：' . $e->getTraceAsString());
            $this->error('上分失败：' . $errorMsg);
        }
    }

    /**
     * 代理直接给会员下分（不需要用户申请）
     * 权限规则：
     * - 总后端（level=0）只能给一级代理（level=1）下分
     * - 一级代理（level=1）能给二级代理（level=2）和会员下分
     * - 二级代理（level=2）能给三级代理（level=3）和会员下分
     * - 三级代理（level=3）只能给会员下分
     * @throws Throwable
     */
    public function directLower(): void
    {
        $userId = $this->request->post('user_id/d', 0);
        $money = $this->request->post('money/f', 0);
        $targetType = $this->request->post('target_type/s', 'user'); // 'user'=会员, 'agent'=代理
        
        if (!$userId || $money <= 0) {
            $this->error('参数错误');
        }
        
        // 获取当前代理级别
        $currentLevel = $this->getCurrentAdminLevel();
        
        // 根据目标类型处理
        if ($targetType === 'agent') {
            // 给代理下分
            $targetAdmin = Db::name('admin')->where('id', $userId)->lock(true)->find();
            if (!$targetAdmin) {
                $this->error('代理不存在');
            }
            
            // 权限检查：只能给自己的直接下级代理下分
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
            
            // 检查下级代理余额是否足够
            if ($targetAdmin['money'] < $money) {
                $this->error('下级代理余额不足，当前余额：' . number_format($targetAdmin['money'], 2) . '元');
            }
            
            // 给代理下分
            Db::startTrans();
            try {
                $beforeMoney = (float)$targetAdmin['money'];
                $afterMoney = $beforeMoney - $money;
                
                // 扣减下级代理余额
                Db::name('admin')
                    ->where('id', $userId)
                    ->update(['money' => $afterMoney]);
                
                // 钱回到自己账户
                $myMoney = (float)Db::name('admin')->where('id', $this->auth->id)->value('money');
                $myBeforeMoney = $myMoney;
                $myAfterMoney = $myMoney + $money;
                Db::name('admin')
                    ->where('id', $this->auth->id)
                    ->update(['money' => $myAfterMoney]);
                
                // 记录下级代理的扣款日志
                Db::name('admin_money_log')->insert([
                    'admin_id' => $userId,
                    'operator_id' => $this->auth->id,
                    'type' => 2, // 2=下分（支出）
                    'money' => $money,
                    'before' => $beforeMoney,
                    'after' => $afterMoney,
                    'remark' => '上级代理下分',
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
                    'remark' => '从下级代理[' . ($targetAdmin['nickname'] ?: $targetAdmin['username']) . ']收回',
                    'create_time' => time(),
                ]);
                
                Db::commit();
                $this->success('下分成功！下级代理余额：' . number_format($afterMoney, 2) . '元，您的余额：' . number_format($myAfterMoney, 2) . '元');
                
            } catch (HttpResponseException $e) {
                // HttpResponseException 是 $this->success() 抛出的正常异常，需要重新抛出
                throw $e;
            } catch (Throwable $e) {
                Db::rollback();
                $errorMsg = $e->getMessage();
                if (empty($errorMsg)) {
                    $errorMsg = '数据库操作失败，请检查数据库连接和表结构';
                }
                \think\facade\Log::error('代理下分失败：' . $errorMsg . ' | 异常类型：' . get_class($e) . ' | 文件：' . $e->getFile() . ' | 行号：' . $e->getLine() . ' | 堆栈：' . $e->getTraceAsString());
                $this->error('下分失败：' . $errorMsg);
            }
            return;
        }
        
        // 给会员下分
        $user = User::where('id', $userId)->lock(true)->find();
        if (!$user) {
            $this->error('用户不存在');
        }
        
        // 权限检查
        if ($currentLevel === 0) {
            // 总后端不能直接给会员下分
            $this->error('总后端只能给一级代理下分，不能直接给会员下分');
        } else {
            $agentUserIds = $this->getAgentUserIds();
            if (!$agentUserIds['all'] && !in_array($user->id, $agentUserIds['user_ids'])) {
                $this->error('您没有权限给该用户下分');
            }
        }
        
        // 检查用户余额
        $userData = $user->getData();
        $currentMoney = isset($userData['money']) ? bcdiv($userData['money'], 100, 2) : 0;
        if ($currentMoney < $money) {
            $this->error('用户余额不足，当前余额：' . number_format($currentMoney, 2) . '元');
        }
        
        Db::startTrans();
        try {
            // 扣除用户余额（UserMoneyLog 的 onBeforeInsert 会自动更新用户余额）
            // 保存余额变动记录
            $moneyLog = new UserMoneyLog();
            $moneyLog->user_id = $userId;
            $moneyLog->money = -$money; // 负数表示扣除（元），setMoneyAttr 会自动转换为分
            $moneyLog->memo = "管理员直接下分：{$money}元";
            // before 和 after 会在 onBeforeInsert 中自动设置
            $moneyLog->save();
            
            // 重新获取用户以获取更新后的余额
            $user->refresh();
            $afterMoneyInYuan = floatval($user->money);
            
            // 钱回到代理账户（非超管）
            if ($currentLevel > 0) {
                $adminMoney = Db::name('admin')->where('id', $this->auth->id)->value('money');
                if ($adminMoney === null) {
                    $adminMoney = 0;
                }
                
                $updateResult = Db::name('admin')
                    ->where('id', $this->auth->id)
                    ->update(['money' => $adminMoney + $money]);
                if ($updateResult === false) {
                    throw new \Exception('更新代理余额失败');
                }
                
                // 记录代理收款日志
                $logResult = Db::name('admin_money_log')->insert([
                    'admin_id' => $this->auth->id,
                    'operator_id' => $this->auth->id,
                    'type' => 1,
                    'money' => $money,
                    'before' => $adminMoney,
                    'after' => $adminMoney + $money,
                    'remark' => "用户[{$user->nickname}]下分回收",
                    'create_time' => time(),
                ]);
                if (!$logResult) {
                    throw new \Exception('记录代理收款日志失败');
                }
            }
            
            Db::commit();
            
            $this->success('下分成功，用户当前余额：' . $afterMoneyInYuan . '元');
            
        } catch (HttpResponseException $e) {
            // HttpResponseException 是 $this->success() 抛出的正常异常，需要重新抛出
            throw $e;
        } catch (Throwable $e) {
            Db::rollback();
            $errorMsg = $e->getMessage();
            if (empty($errorMsg)) {
                $errorMsg = '数据库操作失败，请检查数据库连接和表结构';
            }
            \think\facade\Log::error('会员下分失败：' . $errorMsg . ' | 异常类型：' . get_class($e) . ' | 文件：' . $e->getFile() . ' | 行号：' . $e->getLine() . ' | 堆栈：' . $e->getTraceAsString());
            $this->error('下分失败：' . $errorMsg);
        }
    }

    /**
     * 拒绝申请
     * @throws Throwable
     */
    public function reject(): void
    {
        $id = $this->request->post('id/d', 0);
        $msg = $this->request->post('msg/s', '');
        
        if (!$id) {
            $this->error('参数错误');
        }

        $upperlower = $this->model->find($id);
        if (!$upperlower) {
            $this->error('申请不存在');
        }

        if ($upperlower->status != '0') {
            $this->error('该申请已处理');
        }

        // 获取用户
        $user = User::where('id', $upperlower->user_id)->find();
        if (!$user) {
            $this->error('用户不存在');
        }

        // 权限检查：非超管只能处理自己旗下的用户
        if (!$this->auth->isSuperAdmin()) {
            $agentUserIds = $this->getAgentUserIds();
            if (!$agentUserIds['all'] && !in_array($user->id, $agentUserIds['user_ids'])) {
                $this->error('您没有权限处理该用户的上下分申请');
            }
        }

        // 更新申请状态
        $upperlower->status = '2'; // 拒绝
        $upperlower->examine_time = time() * 1000; // 毫秒时间戳
        $upperlower->msg = $msg;
        $upperlower->adminid = $this->auth->id;
        $upperlower->save();

        $this->success('操作成功');
    }
    
    /**
     * 获取当前管理员的代理级别
     * @return int 0=超管, 1=一级代理, 2=二级代理, 3=三级代理
     */
    protected function getCurrentAdminLevel(): int
    {
        try {
            if (!$this->auth) {
                \think\facade\Log::error('getCurrentAdminLevel() - auth对象不存在');
                throw new \Exception('未登录或登录已过期');
            }
            
            if (!$this->auth->id) {
                \think\facade\Log::error('getCurrentAdminLevel() - auth->id不存在');
                throw new \Exception('未登录或登录已过期');
            }
            
            $adminId = $this->auth->id;
            
            if ($this->auth->isSuperAdmin()) {
                \think\facade\Log::info('getCurrentAdminLevel() - 当前用户是超管，ID：' . $adminId);
                return 0;
            }
            
            try {
                $admin = Db::name('admin')->where('id', $adminId)->find();
                if (!$admin) {
                    \think\facade\Log::error('getCurrentAdminLevel() - 管理员信息不存在，ID：' . $adminId);
                    throw new \Exception('管理员信息不存在');
                }
                
                $level = (int)($admin['level'] ?? 0);
                \think\facade\Log::info('getCurrentAdminLevel() - 当前管理员ID：' . $adminId . '，级别：' . $level);
                
                return $level;
            } catch (\Exception $e) {
                \think\facade\Log::error('getCurrentAdminLevel() - 查询管理员信息失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                throw $e;
            }
        } catch (\Throwable $e) {
            \think\facade\Log::error('getCurrentAdminLevel() - 方法执行失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
            throw $e;
        }
    }
    
    /**
     * 查询账单（包括下级代理和会员的账单）
     * @throws Throwable
     */
    public function bills(): void
    {
        $type = $this->request->get('type/s', 'all'); // 'all'=全部, 'agent'=代理账单, 'user'=会员账单, 'my'=自己的账单
        $targetId = $this->request->get('target_id/d', 0); // 指定代理或用户ID
        $page = $this->request->get('page/d', 1);
        $limit = $this->request->get('limit/d', 20);
        $startDate = $this->request->get('start_date/s', ''); // 开始日期
        $endDate = $this->request->get('end_date/s', ''); // 结束日期
        
        $currentLevel = $this->getCurrentAdminLevel();
        $result = [
            'agent_bills' => [],
            'user_bills' => [],
            'my_bills' => [], // 自己从上级上下分的账单
            'total' => 0,
        ];
        
        // 查询自己的账单（从上级上下分的记录）
        if ($type === 'my' || ($type === 'all' && $currentLevel > 0)) {
            $myBillQuery = Db::name('admin_money_log')
                ->where('admin_id', $this->auth->id); // 查询自己的账单
            
            // 添加日期筛选
            if (!empty($startDate) && !empty($endDate)) {
                $startTimestamp = strtotime($startDate . ' 00:00:00');
                $endTimestamp = strtotime($endDate . ' 23:59:59');
                $myBillQuery->where('create_time', '>=', $startTimestamp)
                           ->where('create_time', '<=', $endTimestamp);
            }
            
            $myBillTotal = $myBillQuery->count();
            $myBills = $myBillQuery->order('id', 'desc')
                ->page($page, $limit)
                ->select()
                ->toArray();
            
            // 补充操作者信息（上级代理信息）
            foreach ($myBills as &$bill) {
                $operator = Db::name('admin')->where('id', $bill['operator_id'])->find();
                $bill['operator_name'] = $operator ? ($operator['nickname'] ?: $operator['username']) : '未知';
                $bill['type_text'] = $bill['type'] == 1 ? '收入（上分）' : '支出（下分）';
                $bill['money'] = number_format($bill['money'], 2);
                $bill['before'] = number_format($bill['before'], 2);
                $bill['after'] = number_format($bill['after'], 2);
                $bill['create_time_text'] = date('Y-m-d H:i:s', $bill['create_time']);
            }
            
            $result['my_bills'] = $myBills;
            $result['my_total'] = $myBillTotal;
        }
        
        // 查询代理账单（下级代理的账单）
        if ($type === 'all' || $type === 'agent') {
            $agentQuery = Db::name('admin_money_log');
            
            // 添加日期筛选
            if (!empty($startDate) && !empty($endDate)) {
                $startTimestamp = strtotime($startDate . ' 00:00:00');
                $endTimestamp = strtotime($endDate . ' 23:59:59');
                $agentQuery->where('create_time', '>=', $startTimestamp)
                           ->where('create_time', '<=', $endTimestamp);
            }
            
            if ($targetId > 0) {
                // 查询指定代理的账单
                if ($currentLevel === 0) {
                    // 超管可以查看所有代理
                } else {
                    // 验证权限：只能查看下级代理（包括下级的下级）
                    $subordinateIds = $this->getAllSubordinateAdminIds();
                    if (!in_array($targetId, $subordinateIds)) {
                        $this->error('您没有权限查看该代理的账单');
                    }
                }
                $agentQuery->where('admin_id', $targetId);
            } else {
                // 查询所有下级代理的账单（可以查看所有下级代理的账单，包括下级的下级）
                if ($currentLevel === 0) {
                    // 超管看所有代理账单
                } else {
                    // 获取所有下级代理ID（递归，包括下级的下级）
                    $subordinateIds = $this->getAllSubordinateAdminIds();
                    if (!empty($subordinateIds)) {
                        $agentQuery->whereIn('admin_id', $subordinateIds);
                    } else {
                        // 没有下级，返回空结果
                        $agentQuery->where('id', '=', 0);
                    }
                }
            }
            
            $agentTotal = $agentQuery->count();
            $agentBills = $agentQuery->order('id', 'desc')
                ->page($page, $limit)
                ->select()
                ->toArray();
            
            // 补充代理信息
            foreach ($agentBills as &$bill) {
                $admin = Db::name('admin')->where('id', $bill['admin_id'])->find();
                $operator = Db::name('admin')->where('id', $bill['operator_id'])->find();
                $bill['admin_name'] = $admin ? ($admin['nickname'] ?: $admin['username']) : '未知';
                $bill['operator_name'] = $operator ? ($operator['nickname'] ?: $operator['username']) : '未知';
                $bill['type_text'] = $bill['type'] == 1 ? '收入' : '支出';
                $bill['money'] = number_format($bill['money'], 2);
                $bill['before'] = number_format($bill['before'], 2);
                $bill['after'] = number_format($bill['after'], 2);
                $bill['create_time_text'] = date('Y-m-d H:i:s', $bill['create_time']);
            }
            
            $result['agent_bills'] = $agentBills;
            $result['agent_total'] = $agentTotal;
        }
        
        // 查询会员账单（下级代理和会员的账单）
        if ($type === 'all' || $type === 'user') {
            $userQuery = Db::name('user_money_log');
            
            if ($targetId > 0) {
                // 查询指定用户的账单
                if ($currentLevel === 0) {
                    // 超管可以查看所有用户
                } else {
                    // 验证权限：可以查看自己或下级代理创建的会员
                    $subordinateIds = $this->getAllSubordinateAdminIds();
                    $subordinateIds[] = $this->auth->id; // 包含自己
                    
                    $user = Db::name('user')->where('id', $targetId)->find();
                    if (!$user || !in_array($user['admin_id'], $subordinateIds)) {
                        $this->error('您没有权限查看该用户的账单');
                    }
                }
                $userQuery->where('user_id', $targetId);
            } else {
                // 查询所有旗下用户的账单（包括下级代理创建的会员账单）
                if ($currentLevel === 0) {
                    // 超管看所有用户账单
                } else {
                    // 获取所有下级代理ID（递归）
                    $subordinateIds = $this->getAllSubordinateAdminIds();
                    $subordinateIds[] = $this->auth->id; // 包含自己
                    
                    // 查询这些代理创建的所有会员
                    $userIds = Db::name('user')
                        ->whereIn('admin_id', $subordinateIds)
                        ->column('id');
                    
                    if (!empty($userIds)) {
                        $userQuery->whereIn('user_id', $userIds);
                    } else {
                        // 没有会员，返回空结果
                        $userQuery->where('id', '=', 0);
                    }
                }
            }
            
            $userTotal = $userQuery->count();
            $userBills = $userQuery->order('id', 'desc')
                ->page($page, $limit)
                ->select()
                ->toArray();
            
            // 补充用户信息
            foreach ($userBills as &$bill) {
                $user = User::find($bill['user_id']);
                $bill['user_name'] = $user ? ($user->nickname ?: $user->username) : '未知';
                $bill['money'] = number_format($bill['money'], 2);
                $bill['before'] = number_format($bill['before'], 2);
                $bill['after'] = number_format($bill['after'], 2);
                $bill['create_time_text'] = date('Y-m-d H:i:s', $bill['create_time']);
            }
            
            $result['user_bills'] = $userBills;
            $result['user_total'] = $userTotal;
        }
        
        // 计算总数
        $result['total'] = ($result['agent_total'] ?? 0) + ($result['user_total'] ?? 0) + ($result['my_total'] ?? 0);
        
        $this->success('', $result);
    }
    
    /**
     * 获取统计数据
     * 会员：今日输赢金额、总积分余额
     * 代理：今日上下分落差、总余额
     */
    public function stats(): void
    {
        try {
            // 检查认证
            if (!$this->auth || !$this->auth->id) {
                \think\facade\Log::error('stats() - 未登录或登录已过期');
                $this->error('未登录或登录已过期');
            }
            
            $adminId = $this->auth->id;
            \think\facade\Log::info('stats() - 开始查询，管理员ID：' . $adminId);
            
            $today = strtotime(date('Y-m-d 00:00:00'));
            $todayEnd = strtotime(date('Y-m-d 23:59:59'));
            
            // 获取当前管理员级别，添加错误处理
            $currentLevel = 0;
            try {
                $currentLevel = $this->getCurrentAdminLevel();
                \think\facade\Log::info('stats() - 当前管理员级别：' . $currentLevel);
            } catch (\Exception $e) {
                \think\facade\Log::error('stats() - 获取管理员级别失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                $this->error('获取管理员级别失败：' . $e->getMessage());
            }
            
            $result = [
                'user_stats' => [
                    'today_win_lose' => '0.00',      // 今日输赢金额（正数为赢，负数为输）
                    'total_balance' => '0.00',        // 总积分余额
                    'last_issue_win_lose' => '0.00',  // 上局输赢结果
                    'current_issue_unsettled' => '0.00', // 当局未结算金额
                ],
                'agent_stats' => [
                    'today_upper' => '0.00',     // 今日上分总额
                    'today_lower' => '0.00',     // 今日下分总额
                    'today_diff' => '0.00',      // 今日上下分落差（上分-下分）
                    'total_balance' => '0.00',   // 总余额
                ],
            ];
            
            // 获取权限范围内的用户ID和代理ID
            $userIds = [];
            $adminIds = [];
            
            if ($currentLevel === 0) {
                // 超管：查看所有
                try {
                    $userIds = Db::name('user')->where('robot', 0)->column('id');
                    $adminIds = Db::name('admin')->where('level', '>', 0)->column('id');
                    // 确保返回数组
                    if (!is_array($userIds)) {
                        $userIds = [];
                    }
                    if (!is_array($adminIds)) {
                        $adminIds = [];
                    }
                    \think\facade\Log::info('stats() - 超管模式，用户ID数量：' . count($userIds) . '，代理ID数量：' . count($adminIds));
                } catch (\Exception $e) {
                    \think\facade\Log::error('stats() - 超管查询失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                    $userIds = [];
                    $adminIds = [];
                }
            } else {
                // 代理：查看自己及所有下级代理创建的会员
                try {
                    \think\facade\Log::info('stats() - 代理模式，开始获取下级代理ID，当前代理ID：' . $adminId);
                    $subordinateIds = $this->getAllSubordinateAdminIds();
                    \think\facade\Log::info('stats() - 获取到的下级代理ID：' . json_encode($subordinateIds));
                    
                    if (!is_array($subordinateIds)) {
                        \think\facade\Log::warning('stats() - 下级代理ID不是数组，重置为空数组');
                        $subordinateIds = [];
                    }
                    $subordinateIds[] = $adminId; // 包含自己
                    $adminIds = array_unique($subordinateIds); // 去重
                    \think\facade\Log::info('stats() - 最终代理ID列表（包含自己）：' . json_encode($adminIds));
                    
                    // 查询这些代理创建的所有会员（包括下级代理的会员）
                    if (!empty($adminIds) && is_array($adminIds) && count($adminIds) > 0) {
                        try {
                            $userIds = Db::name('user')
                                ->whereIn('admin_id', $adminIds)
                                ->where('robot', 0)
                                ->column('id');
                            if (!is_array($userIds)) {
                                $userIds = [];
                            }
                            \think\facade\Log::info('stats() - 查询到的会员ID数量：' . count($userIds));
                        } catch (\Exception $e) {
                            \think\facade\Log::error('stats() - 查询会员ID失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                            $userIds = [];
                        }
                    } else {
                        \think\facade\Log::warning('stats() - 代理ID列表为空，无法查询会员');
                        $userIds = [];
                    }
                } catch (\Exception $e) {
                    \think\facade\Log::error('stats() - 获取下级代理ID失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
                    // 如果获取失败，至少返回自己的数据
                    $adminIds = [$adminId];
                    try {
                        $userIds = Db::name('user')
                            ->where('admin_id', $adminId)
                            ->where('robot', 0)
                            ->column('id');
                        if (!is_array($userIds)) {
                            $userIds = [];
                        }
                    } catch (\Exception $e2) {
                        \think\facade\Log::error('stats() - 查询自己的会员失败：' . $e2->getMessage());
                        $userIds = [];
                    }
                }
            }
            
            // 调试日志
            \think\facade\Log::info('stats() - 统计数据查询 - 当前级别：' . $currentLevel . '，用户ID数量：' . count($userIds) . '，代理ID数量：' . count($adminIds));
            if (count($userIds) > 0) {
                \think\facade\Log::info('stats() - 用户ID列表（前20个）：' . json_encode(array_slice($userIds, 0, 20)));
            }
            if (count($adminIds) > 0) {
                \think\facade\Log::info('stats() - 代理ID列表（前20个）：' . json_encode(array_slice($adminIds, 0, 20)));
            }
            
            // 1. 会员统计：今日输赢金额、上局输赢结果、当局未结算金额
            if (!empty($userIds) && is_array($userIds) && count($userIds) > 0) {
                try {
                    // 查询今日订单的输赢金额（result字段：正数为赢，负数为输）
                    $todayWinLose = Db::name('orders')
                        ->whereIn('user_id', $userIds)
                        ->where('robot_order', '!=', 1)
                        ->where(function($query) use ($today, $todayEnd) {
                            $query->where(function($q) use ($today, $todayEnd) {
                                $q->where('timestamp', '>=', $today)
                                  ->where('timestamp', '<=', $todayEnd);
                            })->whereOr(function($q) use ($today, $todayEnd) {
                                $q->whereNull('timestamp')
                                  ->where('create_time', '>=', $today)
                                  ->where('create_time', '<=', $todayEnd);
                            });
                        })
                        ->sum('result');
                    
                    // result字段单位是元
                    $result['user_stats']['today_win_lose'] = number_format($todayWinLose ?: 0, 2);
                } catch (\Exception $e) {
                    \think\facade\Log::error('stats() - 查询今日输赢金额失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                    $result['user_stats']['today_win_lose'] = '0.00';
                }
                
                try {
                    // 会员总积分余额
                    // 注意：使用Db::name()直接查询不会经过User模型的访问器，money字段存储的是分
                    $totalBalance = Db::name('user')
                        ->whereIn('id', $userIds)
                        ->where('robot', 0)
                        ->sum('money');
                    
                    // 调试日志：输出更详细的信息
                    \think\facade\Log::info('stats() - 会员总余额查询 - 用户ID数量：' . count($userIds) . '，总余额（分）：' . var_export($totalBalance, true) . '，类型：' . gettype($totalBalance));
                    
                    // 处理 NULL 和空值：sum() 在没有匹配行或所有值为 NULL 时返回 NULL
                    if ($totalBalance === null || $totalBalance === false) {
                        $totalBalance = 0;
                    }
                    
                    // money字段存储的是分，需要转换为元
                    $totalBalanceInYuan = floatval($totalBalance) / 100;
                    $result['user_stats']['total_balance'] = number_format($totalBalanceInYuan, 2);
                } catch (\Exception $e) {
                    \think\facade\Log::error('stats() - 查询会员总余额失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                    $result['user_stats']['total_balance'] = '0.00';
                }
                
                try {
                    // 获取当前期号（status in ['1', '2', '3']：等待开奖、封盘中、开奖中）
                    $currentLottery = Db::name('lottery')
                        ->whereIn('status', ['1', '2', '3'])
                        ->order('id', 'desc')
                        ->find();
                    
                    // 获取上一期号（status = '4'：已开奖）
                    $lastLottery = Db::name('lottery')
                        ->where('status', '4')
                        ->order('id', 'desc')
                        ->find();
                    
                    // 上局输赢结果：上一期已开奖期号的所有订单的result字段汇总
                    if ($lastLottery && !empty($lastLottery['issue']) && !empty($userIds)) {
                        try {
                            $lastIssueWinLose = Db::name('orders')
                                ->whereIn('user_id', $userIds)
                                ->where('robot_order', '!=', 1)
                                ->where('order_issue', (string)$lastLottery['issue'])
                                ->sum('result');
                            
                            $result['user_stats']['last_issue_win_lose'] = number_format($lastIssueWinLose ?: 0, 2);
                        } catch (\Exception $e) {
                            \think\facade\Log::error('stats() - 查询上局输赢结果失败：' . $e->getMessage());
                            $result['user_stats']['last_issue_win_lose'] = '0.00';
                        }
                    }
                    
                    // 当局未结算金额：当前期号的所有订单的投注金额汇总（status=1：未结算）
                    if ($currentLottery && !empty($currentLottery['issue']) && !empty($userIds)) {
                        try {
                            // 使用原生SQL查询，优先使用pay字段，如果为0则使用money字段
                            $userIdsStr = implode(',', array_map('intval', $userIds));
                            if (empty($userIdsStr)) {
                                $currentIssueUnsettled = 0;
                            } else {
                                $sql = "SELECT SUM(CASE WHEN pay > 0 THEN pay ELSE money END) as total
                                        FROM ba_orders
                                        WHERE user_id IN ({$userIdsStr})
                                        AND robot_order != 1
                                        AND order_issue = ?
                                        AND status = '1'";
                                
                                $unsettledResult = Db::query($sql, [(string)$currentLottery['issue']]);
                                $currentIssueUnsettled = $unsettledResult[0]['total'] ?? 0;
                            }
                            
                            // 金额单位是分，需要转换为元
                            $result['user_stats']['current_issue_unsettled'] = number_format(($currentIssueUnsettled ?: 0) / 100, 2);
                        } catch (\Exception $e) {
                            \think\facade\Log::error('stats() - 查询当局未结算金额失败：' . $e->getMessage());
                            $result['user_stats']['current_issue_unsettled'] = '0.00';
                        }
                    }
                } catch (\Exception $e) {
                    \think\facade\Log::error('stats() - 查询期号信息失败：' . $e->getMessage());
                }
            }
            
            // 2. 代理统计：今日上下分
            if (!empty($adminIds) && is_array($adminIds) && count($adminIds) > 0) {
                try {
                    // 今日上分总额（type=1表示上分/收入）
                    $todayUpper = Db::name('admin_money_log')
                        ->whereIn('admin_id', $adminIds)
                        ->where('type', 1)
                        ->whereBetween('create_time', [$today, $todayEnd])
                        ->sum('money');
                    
                    // 今日下分总额（type=2表示下分/支出）
                    $todayLower = Db::name('admin_money_log')
                        ->whereIn('admin_id', $adminIds)
                        ->where('type', 2)
                        ->whereBetween('create_time', [$today, $todayEnd])
                        ->sum('money');
                    
                    // 分别返回上分和下分金额
                    $result['agent_stats']['today_upper'] = number_format($todayUpper ?: 0, 2);
                    $result['agent_stats']['today_lower'] = number_format($todayLower ?: 0, 2);
                    
                    // 今日上下分落差 = 上分 - 下分（正数表示净上分，负数表示净下分）
                    $todayDiff = ($todayUpper ?: 0) - ($todayLower ?: 0);
                    $result['agent_stats']['today_diff'] = number_format($todayDiff, 2);
                } catch (\Exception $e) {
                    \think\facade\Log::error('stats() - 查询代理今日上下分失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                    $result['agent_stats']['today_upper'] = '0.00';
                    $result['agent_stats']['today_lower'] = '0.00';
                    $result['agent_stats']['today_diff'] = '0.00';
                }
                
                try {
                    // 代理总余额
                    // 注意：admin表的money字段存储的是元（不是分），不需要除以100
                    $totalBalance = Db::name('admin')
                        ->whereIn('id', $adminIds)
                        ->where('level', '>', 0)
                        ->sum('money');
                    
                    // 调试日志：输出更详细的信息
                    \think\facade\Log::info('stats() - 代理总余额查询 - 代理ID数量：' . count($adminIds) . '，总余额（元）：' . var_export($totalBalance, true) . '，类型：' . gettype($totalBalance));
                    
                    // 处理 NULL 和空值：sum() 在没有匹配行或所有值为 NULL 时返回 NULL
                    if ($totalBalance === null || $totalBalance === false) {
                        $totalBalance = 0;
                    }
                    
                    // admin表的money字段存储的是元，不需要除以100
                    $result['agent_stats']['total_balance'] = number_format(floatval($totalBalance), 2);
                } catch (\Exception $e) {
                    \think\facade\Log::error('stats() - 查询代理总余额失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                    $result['agent_stats']['total_balance'] = '0.00';
                }
            }
            
            // 调试：在响应中添加原始查询值（仅用于调试）
            $result['_debug'] = [
                'user_ids_count' => count($userIds),
                'admin_ids_count' => count($adminIds),
                'user_ids_sample' => array_slice($userIds, 0, 10),
                'admin_ids_sample' => array_slice($adminIds, 0, 10),
                'current_level' => $currentLevel,
                'admin_id' => $adminId,
            ];
            
            \think\facade\Log::info('stats() - 查询完成，返回结果');
            $this->success('', $result);
            
        } catch (HttpResponseException $e) {
            // HttpResponseException 是 $this->success() 或 $this->error() 抛出的正常异常，需要重新抛出
            throw $e;
        } catch (\Throwable $e) {
            $errorMsg = $e->getMessage() ?: '未知错误';
            $errorTrace = $e->getTraceAsString();
            $errorFile = $e->getFile();
            $errorLine = $e->getLine();
            
            // 记录完整错误信息
            \think\facade\Log::error('stats() - 获取统计数据失败');
            \think\facade\Log::error('stats() - 错误消息：' . $errorMsg);
            \think\facade\Log::error('stats() - 错误文件：' . $errorFile);
            \think\facade\Log::error('stats() - 错误行号：' . $errorLine);
            \think\facade\Log::error('stats() - 异常类型：' . get_class($e));
            \think\facade\Log::error('stats() - 堆栈跟踪（前2000字符）：' . substr($errorTrace, 0, 2000));
            
            // 返回错误信息，而不是抛出异常，这样前端可以看到具体错误
            $this->error('获取统计数据失败：' . $errorMsg . '（文件：' . basename($errorFile) . '，行号：' . $errorLine . '）');
        }
    }
    
    /**
     * 获取所有下级代理ID（递归获取所有层级）
     * @return array
     */
    protected function getAllSubordinateAdminIds(): array
    {
        try {
            // 检查认证
            if (!$this->auth || !$this->auth->id) {
                \think\facade\Log::warning('getAllSubordinateAdminIds() - 未登录或登录已过期');
                return [];
            }
            
            $currentAdminId = $this->auth->id;
            $result = [];
            $queue = [$currentAdminId];
            $visited = []; // 防止循环引用
            $maxDepth = 10; // 防止无限循环，最多查询10层
            $currentDepth = 0;
            
            while (!empty($queue) && $currentDepth < $maxDepth) {
                $parentId = array_shift($queue);
                
                // 防止循环引用
                if (in_array($parentId, $visited)) {
                    continue;
                }
                $visited[] = $parentId;
                $currentDepth++;
                
                try {
                    $children = Db::name('admin')
                        ->where('parent_id', $parentId)
                        ->where('level', '>', 0)
                        ->column('id');
                    
                    // 确保返回数组类型
                    if (!is_array($children)) {
                        $children = [];
                    }
                    
                    foreach ($children as $childId) {
                        // 确保childId是有效的整数
                        $childId = (int)$childId;
                        if ($childId > 0 && !in_array($childId, $result)) {
                            $result[] = $childId;
                            $queue[] = $childId;
                        }
                    }
                } catch (\Exception $e) {
                    \think\facade\Log::error('getAllSubordinateAdminIds() - 查询下级代理失败，父ID：' . $parentId . '，错误：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                    // 继续处理其他代理
                    continue;
                }
            }
            
            \think\facade\Log::info('getAllSubordinateAdminIds() - 查询完成，当前代理ID：' . $currentAdminId . '，找到下级代理数量：' . count($result));
            
            return $result;
        } catch (\Throwable $e) {
            \think\facade\Log::error('getAllSubordinateAdminIds() - 方法执行失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
            return [];
        }
    }
}