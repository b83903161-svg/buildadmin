<?php

namespace app\admin\controller;

use Throwable;
use app\common\controller\Backend;
use app\admin\model\AdminGroup;
use app\admin\model\Admin as AdminModel;
use app\admin\model\User;
use app\common\model\Orders;
use think\facade\Db;

/**
 * 代理管理
 */
class Agent extends Backend
{
    /**
     * 模型
     * @var object
     * @phpstan-var AdminModel
     */
    protected object $model;

    protected array|string $preExcludeFields = ['create_time', 'update_time', 'password', 'salt', 'login_failure', 'last_login_time', 'last_login_ip'];

    protected array|string $quickSearchField = ['username', 'nickname'];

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
        try {
            $this->model = new AdminModel();
            if (empty($this->model)) {
                \think\facade\Log::error('Agent::initialize() - 模型初始化失败');
            }
        } catch (Throwable $e) {
            \think\facade\Log::error('Agent::initialize() - 模型初始化异常：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
            // 不抛出异常，让 add() 方法自己处理模型为空的情况
            $this->model = null;
        }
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
     * 获取时间范围配置
     * @return array ['start_time' => '06:00:00', 'end_time' => '05:59:59']
     */
    protected function getTimeConfig(): array
    {
        $config = get_sys_config('start_time', '', false);
        $result = [
            'start_time' => '06:00:00',
            'end_time' => '05:59:59',
        ];
        
        if (is_array($config)) {
            foreach ($config as $item) {
                if (isset($item['key']) && isset($item['value'])) {
                    if ($item['key'] === 'start_time') {
                        $result['start_time'] = $item['value'];
                    } elseif ($item['key'] === 'end_time') {
                        $result['end_time'] = $item['value'];
                    }
                }
            }
        }
        
        return $result;
    }
    /**
     * 添加
     * @throws Throwable
     */
    public function add(): void
    {
        if ($this->request->isPost()) {
            $data = $this->request->post();
            if (!$data) {
                $this->error(__('Parameter %s can not be empty', ['']));
            }

            // 检查模型是否初始化
            if (empty($this->model)) {
                $this->error('模型未初始化');
            }

            $validationError = null;
            if ($this->modelValidate) {
                try {
                    $validate = str_replace("\\model\\", "\\validate\\", get_class($this->model));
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
            $data   = $this->excludeFields($data);
            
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
            
            $result = false;
            if (!empty($data['group_arr']) && is_array($data['group_arr'])) {
                $this->checkGroupAuth($data['group_arr']);
            }
            
            $this->model->startTrans();
            try {
                $result = $this->model->save($data);
                if ($result && !empty($data['group_arr']) && is_array($data['group_arr'])) {
                    $groupAccess = [];
                    foreach ($data['group_arr'] as $datum) {
                        $groupAccess[] = [
                            'uid'      => $this->model->id,
                            'group_id' => $datum,
                        ];
                    }
                    if (!empty($groupAccess)) {
                        Db::name('admin_group_access')->insertAll($groupAccess);
                    }
                }
                $this->model->commit();

                if (!empty($passwd)) {
                    $this->model->resetPassword($this->model->id, $passwd);
                }
            } catch (Throwable $e) {
                $this->model->rollback();
                \think\facade\Log::error('Agent::add() - 保存失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                $this->error($e->getMessage());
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
     * 根据时间配置和统计类型获取时间范围
     * @param string $type 统计类型：today(今日)、this_week(本周)、last_week(上周)、this_month(本月)、last_month(上月)
     * @return array ['start' => timestamp, 'end' => timestamp]
     */
    protected function getTimeRange(string $type): array
    {
        $timeConfig = $this->getTimeConfig();
        $startTimeStr = $timeConfig['start_time']; // 如 "06:00:00"
        $endTimeStr = $timeConfig['end_time']; // 如 "05:59:59"
        
        $now = time();
        $today = date('Y-m-d', $now);
        
        switch ($type) {
            case 'today':
                // 今日：从今天的 start_time 到明天的 end_time
                $start = strtotime($today . ' ' . $startTimeStr);
                $tomorrow = date('Y-m-d', strtotime('+1 day', $now));
                $end = strtotime($tomorrow . ' ' . $endTimeStr);
                if (strpos($endTimeStr, ':59:59') !== false) {
                    $end = $end + 59;
                }
                break;
                
            case 'this_week':
                // 本周：从本周一开始的 start_time 到明天结束的 end_time
                $weekStart = date('Y-m-d', strtotime('monday this week', $now));
                $start = strtotime($weekStart . ' ' . $startTimeStr);
                if (date('w', $now) == 1) {
                    $lastMonday = date('Y-m-d', strtotime('monday last week', $now));
                    $start = strtotime($lastMonday . ' ' . $startTimeStr);
                }
                $tomorrow = date('Y-m-d', strtotime('+1 day', $now));
                $end = strtotime($tomorrow . ' ' . $endTimeStr);
                if (strpos($endTimeStr, ':59:59') !== false) {
                    $end = $end + 59;
                }
                break;
                
            case 'last_week':
                // 上周：从上周一开始的 start_time 到上周日的次日05:59:59
                $lastMonday = date('Y-m-d', strtotime('monday last week', $now));
                $lastSunday = date('Y-m-d', strtotime('sunday last week', $now));
                $start = strtotime($lastMonday . ' ' . $startTimeStr);
                $lastSundayNextDay = date('Y-m-d', strtotime('+1 day', strtotime($lastSunday)));
                $end = strtotime($lastSundayNextDay . ' ' . $endTimeStr);
                if (strpos($endTimeStr, ':59:59') !== false) {
                    $end = $end + 59;
                }
                break;
                
            case 'this_month':
                // 本月：从本月1号的 start_time 到明天结束的 end_time
                $monthStart = date('Y-m-01', $now);
                $start = strtotime($monthStart . ' ' . $startTimeStr);
                if (date('d', $now) == 1) {
                    $lastMonthStart = date('Y-m-01', strtotime('-1 month', $now));
                    $start = strtotime($lastMonthStart . ' ' . $startTimeStr);
                }
                $tomorrow = date('Y-m-d', strtotime('+1 day', $now));
                $end = strtotime($tomorrow . ' ' . $endTimeStr);
                if (strpos($endTimeStr, ':59:59') !== false) {
                    $end = $end + 59;
                }
                break;
                
            case 'last_month':
                // 上月：从上月1号的 start_time 到上月最后一天的次日05:59:59
                $lastMonthStart = date('Y-m-01', strtotime('-1 month', $now));
                $lastMonthEnd = date('Y-m-t', strtotime('-1 month', $now));
                $start = strtotime($lastMonthStart . ' ' . $startTimeStr);
                $lastMonthEndNextDay = date('Y-m-d', strtotime('+1 day', strtotime($lastMonthEnd)));
                $end = strtotime($lastMonthEndNextDay . ' ' . $endTimeStr);
                if (strpos($endTimeStr, ':59:59') !== false) {
                    $end = $end + 59;
                }
                break;
                
            default:
                $start = strtotime($today . ' ' . $startTimeStr);
                $tomorrow = date('Y-m-d', strtotime('+1 day', $now));
                $end = strtotime($tomorrow . ' ' . $endTimeStr);
                if (strpos($endTimeStr, ':59:59') !== false) {
                    $end = $end + 59;
                }
                break;
        }
        
        return ['start' => $start, 'end' => $end];
    }

    /**
     * 统计代理旗下用户数据
     * @param int $adminId 管理员ID
     * @param string $type 统计类型
     * @return array
     */
    protected function getAgentStatistics(int $adminId, string $type): array
    {
        $timeRange = $this->getTimeRange($type);
        $start = $timeRange['start'];
        $end = $timeRange['end'];
        
        // 获取该代理旗下的用户ID（排除机器人）
        $userIds = User::where('admin_id', $adminId)
            ->where('robot', '0')
            ->column('id');
        
        if (empty($userIds)) {
            return [
                'user_count' => 0,
                'order_count' => 0,
                'order_amount' => '0.00',
                'win_amount' => '0.00',
            ];
        }
        
        // 统计用户数量（在时间范围内注册的用户，排除机器人）
        $userCount = User::where('admin_id', $adminId)
            ->where('robot', '0')
            ->where('create_time', '>=', $start)
            ->where('create_time', '<=', $end)
            ->count();
        
        // 统计订单：只使用 timestamp（结算时间），不使用 create_time
        // 统计所有订单（不限制结算状态），只排除机器人订单
        $orders = Orders::where('user_id', 'in', $userIds)
            ->where('robot_order', '0')
            ->whereNotNull('timestamp')
            ->where('timestamp', '>=', $start)
            ->where('timestamp', '<=', $end)
            ->select();
        
        $orderCount = $orders->count();
        $orderAmount = '0.00';
        $winAmount = '0.00';
        
        foreach ($orders as $order) {
            // 使用 pay 字段（订单总金额）统计订单金额
            $amount = (float)($order->pay ?? 0);
            if ($amount <= 0) {
                $amount = (float)($order->money ?? 0);
            }
            $orderAmount = bcadd($orderAmount, (string)$amount, 2);
            
            // result 字段是 int(10)，存储的是元（不是分）
            // 例如：result = 12000 表示赢取 12000 元
            $result = (float)($order->result ?? 0);
            if (bccomp((string)$result, '0', 2) > 0) {
                $winAmount = bcadd($winAmount, (string)$result, 2);
            }
        }
        
        return [
            'user_count' => $userCount,
            'order_count' => $orderCount,
            'order_amount' => $orderAmount,
            'win_amount' => $winAmount,
        ];
    }

    /**
     * 查看代理列表
     * @throws Throwable
     */
    public function index(): void
    {
        // halt(get_sys_config('open_send_data_img'));
        // 获取代理分组
        $agentGroups = AdminGroup::whereIn('name', ['一级代理', '二级代理', '三级代理'])
            ->where('status', 1)
            ->select();
        
        if ($agentGroups->isEmpty()) {
            $this->success('', [
                'list' => [],
                'total' => 0,
                'remark' => get_route_remark(),
            ]);
            return;
        }
        
        $groupIds = $agentGroups->column('id');
        $groupMap = [];
        foreach ($agentGroups as $group) {
            $groupMap[$group->id] = $group->name;
        }
        
        // 获取这些分组下的管理员
        $adminIds = Db::name('admin_group_access')
            ->whereIn('group_id', $groupIds)
            ->column('uid');
        
        if (empty($adminIds)) {
            $this->success('', [
                'list' => [],
                'total' => 0,
                'remark' => get_route_remark(),
            ]);
            return;
        }
        
        // 获取管理员信息
        $admins = Admin::whereIn('id', $adminIds)
            ->where('status', 'enable')
            ->select();
        
        $list = [];
        foreach ($admins as $admin) {
            // 获取管理员所在的分组名称
            $adminGroupIds = Db::name('admin_group_access')
                ->where('uid', $admin->id)
                ->column('group_id');
            
            $groupNames = [];
            foreach ($adminGroupIds as $gid) {
                if (isset($groupMap[$gid])) {
                    $groupNames[] = $groupMap[$gid];
                }
            }
            
            // 获取各种统计数据
            $todayStats = $this->getAgentStatistics($admin->id, 'today');
            $thisWeekStats = $this->getAgentStatistics($admin->id, 'this_week');
            $lastWeekStats = $this->getAgentStatistics($admin->id, 'last_week');
            $thisMonthStats = $this->getAgentStatistics($admin->id, 'this_month');
            $lastMonthStats = $this->getAgentStatistics($admin->id, 'last_month');
            
            // 获取旗下用户总数（排除机器人）
            $totalUserCount = User::where('admin_id', $admin->id)
                ->where('robot', '0')
                ->count();
            
            $list[] = [
                'id' => $admin->id,
                'username' => $admin->username,
                'nickname' => $admin->nickname,
                'group_names' => $groupNames,
                'total_user_count' => $totalUserCount,
                'today' => $todayStats,
                'this_week' => $thisWeekStats,
                'last_week' => $lastWeekStats,
                'this_month' => $thisMonthStats,
                'last_month' => $lastMonthStats,
            ];
        }
        
        // 调试：记录返回的数据
        if (!empty($list)) {
            \think\facade\Log::info("【代理统计】返回数据示例: " . json_encode($list[0], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
        
        $this->success('', [
            'list' => $list,
            'total' => count($list),
            'remark' => get_route_remark(),
        ]);
    }
}
