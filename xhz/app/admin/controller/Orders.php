<?php

namespace app\admin\controller;

use Throwable;
use app\common\controller\Backend;
use think\facade\Db;
use app\common\library\Auth;
/**
 * 订单管理
 */
class Orders extends Backend
{
    /**
     * Orders模型对象
     * @var object
     * @phpstan-var \app\common\model\Orders
     */
    protected object $model;

    protected array|string $preExcludeFields = ['id', 'create_time', 'update_time'];

    protected array $withJoinTable = ['games', 'lottery', 'user'];

    protected string|array $quickSearchField = ['id'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new \app\common\model\Orders();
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
        
        // 代理只能看到旗下用户的订单
        $agentUserIds = $this->getAgentUserIds();
        if (!$agentUserIds['all']) {
            if (empty($agentUserIds['user_ids'])) {
                // 如果没有旗下用户，返回空结果
                $where[] = ['user_id', '=', 0]; // 永远不匹配的条件
            } else {
                // 使用订单表的user_id字段过滤
                $where[] = ['user_id', 'in', $agentUserIds['user_ids']];
            }
        }
        
        $res = $this->model
            ->withJoin($this->withJoinTable, $this->withJoinType)
            ->visible(['games' => ['name'], 'lottery' => ['issue'], 'user' => ['username', 'nickname']])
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
     * 获取用户 WebSocket Token 和 URL（用于后台 WebSocket 连接）
     * @throws Throwable
     */
    public function getAdminWsToken(): void
    {
        try {
            // 从系统配置获取用户ID，不存在则使用固定值1
            $adminUserConfig = get_sys_config('admin_user');
            if (empty($adminUserConfig)){
                $adminUserConfig = '1';
            }
            
            $token = Db::name('token')->where('user_id', $adminUserConfig)->value('ba_user_token');
            if (!$token){
                $auth = Auth::instance();
                $auth->direct($adminUserConfig);
                $token = Db::name('token')->where('user_id', $adminUserConfig)->value('ba_user_token');
            }
            
            // 从系统配置获取 WebSocket URL
            $wsUrlConfig = get_sys_config('ws_url');
            $wsUrl = '';
            
            if (is_array($wsUrlConfig)) {
                foreach ($wsUrlConfig as $item) {
                    if (isset($item['key']) && isset($item['value']) && $item['key'] === 'ws_url') {
                        $wsUrl = $item['value'];
                        break;
                    }
                }
            } elseif (is_string($wsUrlConfig) && !empty($wsUrlConfig)) {
                $wsUrl = $wsUrlConfig;
            }
            
            // 如果配置不存在，使用默认值（基于当前请求）
            if (empty($wsUrl)) {
                $protocol = $this->request->isSsl() ? 'wss:' : 'ws:';
                $host = $this->request->host();
                // 使用 /wss 路径（与 Nginx 反向代理配置一致）
                $wsUrl = $protocol . '//' . $host . '/wss';
            }
            
        } catch (\Exception $e) {
            $token = '';
            // 出错时使用默认值
            $protocol = $this->request->isSsl() ? 'wss:' : 'ws:';
            $host = $this->request->host();
            // 使用 /wss 路径（与 Nginx 反向代理配置一致）
            $wsUrl = $protocol . '//' . $host . '/wss';
        }
        
        if (empty($token)){
            $this->error('获取 Token 失败');
        }
        
        $this->success('', [
            'token' => $token,
            'ws_url' => $wsUrl,
        ]);
    }

    /**
     * 获取本期订单统计
     * @throws Throwable
     */
    public function getCurrentIssueStats(): void
    {
        $lotteryId = $this->request->param('lottery_id', 0, 'intval');
        
        if (!$lotteryId) {
            $this->error('期号ID不能为空');
        }
        
        // 代理只能看到旗下用户的订单
        $agentUserIds = $this->getAgentUserIds();
        
        // 构建查询条件
        $where = [
            ['lottery_id', '=', $lotteryId],
            ['robot_order', '!=', '1'], // 排除机器人订单（robot_order=1 是机器人订单）
        ];
        
        if (!$agentUserIds['all']) {
            if (empty($agentUserIds['user_ids'])) {
                // 如果没有旗下用户，返回空统计
                $this->success('', [
                    'order_count' => 0,
                    'order_amount' => '0.00',
                    'win_amount' => '0.00',
                    'lose_amount' => '0.00',
                ]);
                return;
            } else {
                $where[] = ['user_id', 'in', $agentUserIds['user_ids']];
            }
        }
        
        // 查询本期订单
        $orders = $this->model
            ->where($where)
            ->select();
        
        $orderCount = count($orders);
        $orderAmount = '0.00';
        $winAmount = '0.00';
        $loseAmount = '0.00';
        
        foreach ($orders as $order) {
            // 订单金额
            $amount = (float)($order->pay ?? 0);
            if ($amount <= 0) {
                $amount = (float)($order->money ?? 0);
            }
            $orderAmount = bcadd($orderAmount, (string)$amount, 2);
            
            // 赢取金额（result > 0 的订单）
            $result = (float)($order->result ?? 0);
            if (bccomp((string)$result, '0', 2) > 0) {
                $winAmount = bcadd($winAmount, (string)$result, 2);
            } elseif (bccomp((string)$result, '0', 2) < 0) {
                // 亏损金额（result < 0 的订单，取绝对值）
                $loseAmount = bcadd($loseAmount, (string)abs($result), 2);
            }
        }
        
        $this->success('', [
            'order_count' => $orderCount,
            'order_amount' => $orderAmount,
            'win_amount' => $winAmount,
            'lose_amount' => $loseAmount,
        ]);
    }

    /**
     * 若需重写查看、编辑、删除等方法，请复制 @see \app\admin\library\traits\Backend 中对应的方法至此进行重写
     */
}