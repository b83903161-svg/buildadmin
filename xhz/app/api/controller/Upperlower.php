<?php

namespace app\api\controller;

use Throwable;
use think\facade\Db;
use app\admin\model\User;
use app\admin\model\UserMoneyLog;
use app\common\model\Upperlower;
use app\common\model\ChatMessage;
use app\common\controller\Frontend;
use GatewayWorker\Lib\Gateway;

class Upperlower extends Frontend
{
    protected array $noNeedLogin = [];
    protected array $noNeedPermission = ['create'];

    public function initialize(): void
    {
        parent::initialize();
    }

    /**
     * 创建上下分申请并自动审核
     * @throws Throwable
     */
    public function create(): void
    {
        if (!$this->auth->isLogin()) {
            $this->error('请先登录');
        }

        $params = $this->request->post();
        
        // 验证参数
        if (empty($params['type']) || !in_array($params['type'], ['1', '2'])) {
            $this->error('类型参数错误，1=上分，2=下分');
        }

        if (empty($params['money']) || !is_numeric($params['money']) || $params['money'] <= 0) {
            $this->error('金额必须大于0');
        }

        $userId = $this->auth->id;
        $money = floatval($params['money']);
        $type = $params['type']; // 1=上分，2=下分
        
        Db::startTrans();
        try {
            // 创建申请记录
            $upperlower = new Upperlower();
            $upperlower->user_id = $userId;
            $upperlower->type = $type;
            $upperlower->money = $money;
            $upperlower->status = '0'; // 先设为待审核
            $upperlower->save();

            // 获取当前用户信息
            $user = User::find($userId);
            if (!$user) {
                $this->error('用户不存在');
            }

            // 处理上下分
            if ($type == '1') {
                // 上分：给用户加钱
                $userData = $user->getData();
                $beforeMoney = $userData['money'] ?? 0;
                
                $addMoneyInCents = bcmul($money, 100, 0);
                $afterMoneyInCents = bcadd($beforeMoney, $addMoneyInCents, 0);
                $afterMoneyInYuan = bcdiv($afterMoneyInCents, 100, 2);
                
                // 保存余额变动记录
                $moneyLog = new UserMoneyLog();
                $moneyLog->user_id = $userId;
                $moneyLog->money = $money;
                $moneyLog->before = bcdiv($beforeMoney, 100, 2);
                $moneyLog->after = $afterMoneyInYuan;
                $moneyLog->memo = "用户申请上分：{$money}元";
                $moneyLog->save();
                
                // 更新用户余额
                $user->money = $afterMoneyInYuan;
                $user->save();
            } elseif ($type == '2') {
                // 下分：扣除用户余额
                $userData = $user->getData();
                $beforeMoney = $userData['money'] ?? 0;
                $currentMoney = bcdiv($beforeMoney, 100, 2);
                
                if ($currentMoney < $money) {
                    $this->error('余额不足，无法下分');
                }
                
                $subMoneyInCents = bcmul($money, 100, 0);
                $afterMoneyInCents = bcsub($beforeMoney, $subMoneyInCents, 0);
                $afterMoneyInYuan = bcdiv($afterMoneyInCents, 100, 2);
                
                // 保存余额变动记录
                $moneyLog = new UserMoneyLog();
                $moneyLog->user_id = $userId;
                $moneyLog->money = -$money;
                $moneyLog->before = bcdiv($beforeMoney, 100, 2);
                $moneyLog->after = $afterMoneyInYuan;
                $moneyLog->memo = "用户申请下分：{$money}元";
                $moneyLog->save();
                
                // 更新用户余额
                $user->money = $afterMoneyInYuan;
                $user->save();
            }

            // 更新上下分申请状态为已通过
            $upperlower->status = '1';
            $upperlower->examine_time = time() * 1000;
            // adminid 设为1，假设系统管理员ID为1，或者使用超级管理员ID
            $upperlower->adminid = 1;
            $upperlower->save();

            Db::commit();

            // 获取最新的用户余额
            $user = User::find($userId);
            $finalBalance = $user ? bcdiv($user->money, 100, 2) : 0;

            // 构建机器人回复消息
            $typeText = $type == '1' ? '上分' : '下分';
            $replyText = "✓ {$typeText}成功！当前余额：{$finalBalance}元";

            // 获取聊天群组ID（从参数获取或默认为1）
            $groupId = intval($params['groupId'] ?? 1);

            // 创建机器人回复消息
            $robotMessageData = [
                'message_id' => 'msg_' . time() . '_' . mt_rand(10000, 99999),
                'group_id' => $groupId,
                'sender_id' => 1, // 机器人用户ID（假设为1）
                'sender_data' => json_encode([
                    'id' => 1,
                    'username' => 'Robot',
                    'nickname' => '机器人',
                    'avatar' => '/storage/default/avatar/u__chat_img1.jpg'
                ], JSON_UNESCAPED_UNICODE),
                'type' => 'text',
                'payload' => json_encode([
                    'text' => $replyText
                ], JSON_UNESCAPED_UNICODE),
                'timestamp' => time() * 1000,
                'recall_time' => 0,
                'recalled' => 0,
                'is_hide' => 0,
                'status' => 'success',
            ];

            // 保存机器人回复消息到数据库
            try {
                ChatMessage::create($robotMessageData);
                \think\facade\Log::info("机器人回复消息已保存: " . $replyText);
            } catch (Throwable $e) {
                \think\facade\Log::warning("保存机器人回复消息失败: " . $e->getMessage());
            }

            // 构建广播数据
            $broadcastData = [
                'type' => 'upper-lower-notify',
                'data' => [
                    'userId' => $userId,
                    'username' => $user->username,
                    'nickname' => $user->nickname,
                    'operationType' => $type,
                    'operationText' => $typeText,
                    'amount' => (float)$money,
                    'beforeBalance' => (float)bcdiv($userData['money'] ?? 0, 100, 2),
                    'afterBalance' => $finalBalance,
                    'status' => 'success',
                    'message' => "用户 {$user->nickname} {$typeText}成功：{$money}元，当前余额：{$finalBalance}元",
                    'timestamp' => time() * 1000,
                ],
                'path' => 'api/Upperlower/create',
                'time' => time(),
            ];

            // 发送广播给所有在线用户
            try {
                Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
            } catch (Throwable $broadcastError) {
                \think\facade\Log::warning("上下分广播失败: " . $broadcastError->getMessage());
            }

            // 返回成功
            $this->success('申请处理成功', [
                'id' => $upperlower->id,
                'balance' => $finalBalance,
                'message' => $replyText
            ]);

        } catch (Throwable $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }
    }
}

