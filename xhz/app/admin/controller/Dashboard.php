<?php

namespace app\admin\controller;

use think\facade\Db;
use app\common\controller\Backend;

/**
 * 控制台数据接口
 */
class Dashboard extends Backend
{
    /**
     * 控制台首页 - 直接调用 stats
     */
    public function index(): void
    {
        $this->stats();
    }

    /**
     * 获取控制台统计数据
     */
    public function stats(): void
    {
        try {
            $today = strtotime(date('Y-m-d 00:00:00'));
            $todayEnd = strtotime(date('Y-m-d 23:59:59'));
            
            // 获取当前期号
            $currentLottery = Db::name('lottery')
                ->order('id', 'desc')
                ->find();
            
            $currentIssue = $currentLottery['issue'] ?? '---';
            
            // 1. 用户统计
            $totalUsers = Db::name('user')->where('robot', 0)->count();
            $todayNewUsers = Db::name('user')
                ->where('robot', 0)
                ->whereBetween('create_time', [$today, $todayEnd])
                ->count();
            
            // 2. 今日投注统计
            $todayBetTotal = Db::name('orders')
                ->whereBetween('create_time', [$today, $todayEnd])
                ->sum('money');
            
            $todayBetCount = Db::name('orders')
                ->whereBetween('create_time', [$today, $todayEnd])
                ->count();
            
            // 3. 今日上下分统计
            $todayUpperTotal = Db::name('upperlower')
                ->where('type', 1)  // 上分
                ->where('status', 1) // 已通过
                ->whereBetween('create_time', [$today * 1000, $todayEnd * 1000]) // 毫秒时间戳
                ->sum('money');
            
            $todayLowerTotal = Db::name('upperlower')
                ->where('type', 2)  // 下分
                ->where('status', 1) // 已通过
                ->whereBetween('create_time', [$today * 1000, $todayEnd * 1000])
                ->sum('money');
            
            // 4. 今日输赢（平台盈亏）= 投注总额 - 中奖派彩
            $todayPayout = Db::name('orders')
                ->whereBetween('create_time', [$today, $todayEnd])
                ->where('status', '2') // 已中奖 (status=2)
                ->sum('result');
            
            $todayProfit = $todayBetTotal - $todayPayout;
            
            // 5. 当期投注
            $currentIssueBet = 0;
            $currentIssueCount = 0;
            if ($currentLottery) {
                $currentIssueBet = Db::name('orders')
                    ->where('order_issue', (string)$currentLottery['issue'])
                    ->sum('money');
                $currentIssueCount = Db::name('orders')
                    ->where('order_issue', (string)$currentLottery['issue'])
                    ->count();
            }
            
            // 6. 上期开奖结果
            $lastLottery = Db::name('lottery')
                ->where('status', 1) // 已开奖
                ->order('id', 'desc')
                ->find();
            
            $lastIssue = $lastLottery['issue'] ?? '---';
            $lastResult = $lastLottery['result'] ?? '---';
            
            // 上期输赢
            $lastIssuePayout = 0;
            $lastIssueBet = 0;
            if ($lastLottery) {
                $lastIssuePayout = Db::name('orders')
                    ->where('order_issue', (string)$lastLottery['issue'])
                    ->where('status', '2') // 已中奖
                    ->sum('result');
                $lastIssueBet = Db::name('orders')
                    ->where('order_issue', (string)$lastLottery['issue'])
                    ->sum('money');
            }
            $lastIssueProfit = $lastIssueBet - $lastIssuePayout;
            
            // 7. 代理统计（如果是代理登录）
            $agentStats = null;
            if (!$this->auth->isSuperAdmin()) {
                $adminId = $this->auth->id;
                $adminMoney = Db::name('admin')->where('id', $adminId)->value('money');
                
                // 代理下的用户数
                $agentUserCount = Db::name('user')->where('admin_id', $adminId)->count();
                
                // 代理今日给用户上分
                $agentTodayUpper = Db::name('admin_money_log')
                    ->where('operator_id', $adminId)
                    ->where('type', 2) // 给用户上分时，代理是扣款
                    ->whereBetween('create_time', [$today, $todayEnd])
                    ->sum('money');
                
                $agentStats = [
                    'balance' => number_format($adminMoney, 2),
                    'user_count' => $agentUserCount,
                    'today_upper' => number_format($agentTodayUpper, 2),
                ];
            }
            
            // 8. 最近10条余额变动
            $recentMoneyLogs = Db::name('user_money_log')
                ->alias('l')
                ->leftJoin('user u', 'l.user_id = u.id')
                ->field('l.*, u.nickname, u.username')
                ->order('l.id', 'desc')
                ->limit(10)
                ->select()
                ->toArray();
            
            foreach ($recentMoneyLogs as &$log) {
                $log['user_name'] = $log['nickname'] ?: $log['username'];
                $log['money_text'] = ($log['money'] >= 0 ? '+' : '') . number_format($log['money'], 2);
                $log['time_text'] = date('H:i:s', $log['create_time']);
            }
            
            $this->success('', [
                // 概览
                'current_issue' => $currentIssue,
                'total_users' => $totalUsers,
                'today_new_users' => $todayNewUsers,
                
                // 今日数据
                'today_bet_total' => number_format($todayBetTotal, 2),
                'today_bet_count' => $todayBetCount,
                'today_upper' => number_format($todayUpperTotal, 2),
                'today_lower' => number_format($todayLowerTotal, 2),
                'today_profit' => number_format($todayProfit, 2),
                'today_profit_color' => $todayProfit >= 0 ? 'green' : 'red',
                
                // 当期数据
                'current_issue_bet' => number_format($currentIssueBet, 2),
                'current_issue_count' => $currentIssueCount,
                
                // 上期数据
                'last_issue' => $lastIssue,
                'last_result' => $lastResult,
                'last_issue_bet' => number_format($lastIssueBet, 2),
                'last_issue_payout' => number_format($lastIssuePayout, 2),
                'last_issue_profit' => number_format($lastIssueProfit, 2),
                'last_issue_profit_color' => $lastIssueProfit >= 0 ? 'green' : 'red',
                
                // 代理数据
                'agent_stats' => $agentStats,
                
                // 最近变动
                'recent_logs' => $recentMoneyLogs,
            ]);
            
        } catch (\Exception $e) {
            $this->error('获取数据失败：' . $e->getMessage());
        }
    }
}
