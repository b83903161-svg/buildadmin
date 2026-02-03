<?php

namespace app\admin\controller\user;

use Throwable;
use think\exception\HttpResponseException;
use app\common\controller\Backend;
use app\admin\model\User as UserModel;
use think\facade\Db;
use app\common\library\Auth;
use app\common\model\UserMoneyLog;
use \GatewayWorker\Lib\Gateway;

class User extends Backend
{
    /**
     * @var object
     * @phpstan-var UserModel
     */
    protected object $model;

    protected array $withJoinTable = ['userGroup', 'admin'];

    // 排除字段
    protected string|array $preExcludeFields = ['last_login_time', 'login_failure', 'password', 'salt'];

    protected string|array $quickSearchField = ['username', 'nickname', 'id'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new UserModel();
    }

    /**
     * 查看
     * @throws Throwable
     */
    public function index(): void
    {
        if ($this->request->param('select')) {
            $this->select();
        }
        

        list($where, $alias, $limit, $order) = $this->queryBuilder();
        
        // 代理只能看到旗下用户
        $agentUserIds = $this->getAgentUserIds();
        if (!$agentUserIds['all']) {
            // 获取主表别名
            $modelTable = strtolower($this->model->getTable());
            $mainTableAlias = $alias[$modelTable] . '.';
            
            if (empty($agentUserIds['user_ids'])) {
                // 如果没有旗下用户，返回空结果
                $where[] = [$mainTableAlias . 'id', '=', 0]; // 永远不匹配的条件
            } else {
                $where[] = [$mainTableAlias . 'id', 'in', $agentUserIds['user_ids']];
            }
        }
        
        $res = $this->model
            ->withoutField('password,salt')
            ->withJoin($this->withJoinTable, $this->withJoinType)
            ->alias($alias)
            ->where($where)
            ->order($order)
            ->paginate($limit);
// halt(get_sys_config("robot_auto_bet_type"));
        try {
            foreach ($res as $item) {
                $token = Db::name('token')->where('user_id', $item->id)->value('ba_user_token');
                if (!$token){
                    $auth = Auth::instance();
                    $auth->direct($item->id);
                    $token = Db::name('token')->where('user_id', $item->id)->value('ba_user_token');
                }
                $item->link = env('H5_URL') . "/#/pagesGoEasy/chat_page/index?token=" . $token;
                
                // Gateway::isUidOnline() 可能会失败，需要保证即使失败也能返回数据
                try {
                    $item->online = Gateway::isUidOnline($item->id. '|game');
                } catch (Throwable $e) {
                    $item->online = false;
                    \think\facade\Log::error("获取用户在线状态失败 - 用户ID: {$item->id}, 错误: " . $e->getMessage());
                }
            }
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (Throwable $e) {
            $indexError = $e->getMessage();
        }
        
        if (isset($indexError)) {
            $this->error($indexError);
        }

        $this->success('', [
            'list'   => $res->items(),
            'total'  => $res->total(),
            'remark' => get_route_remark(),
        ]);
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

            $result = false;
            $passwd = $data['password']; // 密码将被排除不直接入库
            $data   = $this->excludeFields($data);
            // 非超管创建用户时，强制将该用户分配给当前管理员（代理）
            if (!$this->auth->isSuperAdmin()) {
                $data['admin_id'] = $this->auth->id;
            } else {
                $data['admin_id'] = isset($data['admin_id']) ? (int)$data['admin_id'] : 0;
            }
            $this->model->startTrans();
            try {
                // 模型验证
                if ($this->modelValidate) {
                    $validate = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                    if (class_exists($validate)) {
                        $validate = new $validate();
                        if ($this->modelSceneValidate) $validate->scene('add');
                        $validate->check($data);
                    }
                }
                $result = $this->model->save($data);
                $this->model->commit();

                if (!empty($passwd)) {
                    $this->model->resetPassword($this->model->id, $passwd);
                }
            } catch (HttpResponseException $e) {
                $this->model->rollback();
                throw $e;
            } catch (Throwable $e) {
                $this->model->rollback();
                $addError = $e->getMessage();
            }
            
            if (isset($addError)) {
                $this->error($addError);
            } elseif ($result !== false) {
                $this->success(__('Added successfully'));
            } else {
                $this->error(__('No rows were added'));
            }
        }

        $this->error(__('Parameter error'));
    }

    /**
     * 编辑
     * @throws Throwable
     */
    public function edit(): void
    {
        $pk  = $this->model->getPk();
        $id  = $this->request->param($pk);
        $row = $this->model->find($id);
        if (!$row) {
            $this->error(__('Record not found'));
        }

        if ($this->request->isPost()) {
            $password = $this->request->post('password', '');
            if ($password) {
                $this->model->resetPassword($id, $password);
            }
            parent::edit();
        }

        unset($row->salt);
        $row->password = '';
        $this->success('', [
            'row' => $row
        ]);
    }

    /**
     * 重写select（优化性能，去掉不必要的关联查询）
     * @throws Throwable
     */
    public function select(): void
    {
        list($where, $alias, $limit, $order) = $this->queryBuilder();
        
        // 代理只能看到旗下用户
        $agentUserIds = $this->getAgentUserIds();
        if (!$agentUserIds['all']) {
            // 获取主表别名
            $modelTable = strtolower($this->model->getTable());
            $mainTableAlias = $alias[$modelTable] . '.';
            
            if (empty($agentUserIds['user_ids'])) {
                // 如果没有旗下用户，返回空结果
                $where[] = [$mainTableAlias . 'id', '=', 0]; // 永远不匹配的条件
            } else {
                $where[] = [$mainTableAlias . 'id', 'in', $agentUserIds['user_ids']];
            }
        }
        
        // 优化：只查询必要字段，不使用关联查询，提高性能
        $res = $this->model
            ->field('id,username,nickname,money,status')
            ->withoutField('password,salt')
            ->alias($alias)
            ->where($where)
            ->order($order)
            ->paginate($limit);

        foreach ($res as $re) {
            $re->nickname_text = $re->username . '(ID:' . $re->id . ')';
        }

        $this->success('', [
            'list'   => $res->items(),
            'total'  => $res->total(),
            'remark' => get_route_remark(),
        ]);
    }

    /**
     * 获取用户登录链接
     * @throws Throwable
     */
    public function getUserLink(): void
    {
        $userId = $this->request->param('user_id/d', 0);
        if (!$userId) {
            $this->error('用户ID不能为空');
        }
        
        // 权限检查：代理可以获取自己及所有下级代理创建的会员链接
        if (!$this->auth->isSuperAdmin()) {
            // 获取所有下级代理ID（包括自己）
            $subordinateIds = $this->getAllSubordinateAdminIds();
            $subordinateIds[] = $this->auth->id; // 包含自己
            
            // 查询这些代理创建的所有会员ID
            $allowedUserIds = Db::name('user')
                ->whereIn('admin_id', $subordinateIds)
                ->where('robot', 0)
                ->column('id');
            
            if (empty($allowedUserIds) || !in_array($userId, $allowedUserIds)) {
                $this->error('您没有权限获取该用户的链接');
            }
        }
        
        $link = $this->linkAndMoney($userId);
        $this->success('获取链接成功', ['link' => $link]);
    }

    public function linkAndMoney(int $user_id): string
    {
        //生成用户后自动登录并获取用户token，生成链接返还到前端
        try {
            $auth = Auth::instance();
            $auth->direct($user_id);
            $token = Db::name('token')->where('user_id', $user_id)->value('ba_user_token');
            if (!$token) {
                throw new \Exception("Failed to get token for user {$user_id}");
            }
            $link = env('H5_URL') . "/#/pagesGoEasy/chat_page/index?token=" . $token;
        } catch (Throwable $e) {
            \think\facade\Log::error("linkAndMoney() - 获取登录链接失败，用户ID: {$user_id}，错误: " . $e->getMessage());
            // 即使出错，也返回一个基础链接，防止整个方法失败
            $link = env('H5_URL') . "/#/pagesGoEasy/chat_page/index";
            return $link;
        }
        
        // 自动加钱（如果配置了）
        $auto_add_money = get_sys_config('auto_add_money');
        if ($auto_add_money > 0) {
            try {
                $user = UserModel::find($user_id);
                if ($user) {
                    // 获取用户当前余额（分）
                    $userData = $user->getData();
                    $beforeMoney = $userData['money'] ?? 0; // 数据库存储的是分
                    
                    // 计算加钱后的余额
                    $addMoneyInCents = bcmul($auto_add_money, 100, 0); // 转换为分
                    $afterMoneyInCents = bcadd($beforeMoney, $addMoneyInCents, 0); // 计算加钱后的余额（分）
                    $afterMoneyInYuan = bcdiv($afterMoneyInCents, 100, 2); // 转换为元（用于显示）
                    
                    // 保存余额变动记录
                    $moneyLog = new UserMoneyLog();
                    $moneyLog->user_id = $user_id;
                    $moneyLog->money = $auto_add_money; // 正数表示增加（元）
                    $moneyLog->before = bcdiv($beforeMoney, 100, 2); // 加钱前余额（元）
                    $moneyLog->after = $afterMoneyInYuan; // 加钱后余额（元）
                    $moneyLog->memo = "新用户注册自动加钱：{$auto_add_money}元";
                    $moneyLog->save();
                    
                    // 更新用户余额（User 模型的 setMoneyAttr 会自动将元转换为分）
                    $user->money = $afterMoneyInYuan;
                    $user->save();
                }
            } catch (\Exception $e) {
                \think\facade\Log::error("新用户自动加钱失败：用户ID {$user_id}，错误：" . $e->getMessage());
            }
        }
        
        return $link;
    }


    public function get_avatar(){
        $def = "/storage/default/avatar/u__chat_img";
        $rand = mt_rand(1,40);
        $avatar = $def . $rand . ".jpg";
        return $avatar;
    }

    /**
     * 生成随机用户
     * @throws Throwable
     */
    public function generate(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }

        // 使用 Faker 生成随机数据
        $faker = \Faker\Factory::create('zh_CN');
        
        // 生成用户名（只使用英文和数字，确保唯一）
        $maxAttempts = 10;
        $attempts = 0;
        do {
            // 生成随机用户名：3-8位，只包含英文和数字
            $usernameLength = $faker->numberBetween(3, 8);
            $username = '';
            $usernameChars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
            // 确保第一个字符是字母
            $username .= $usernameChars[rand(0, 51)]; // 0-51 是字母范围
            // 其余字符可以是字母或数字
            for ($i = 1; $i < $usernameLength; $i++) {
                $username .= $usernameChars[rand(0, strlen($usernameChars) - 1)];
            }
            $attempts++;
        } while ($this->model->where('username', $username)->count() > 0 && $attempts < $maxAttempts);
        
        // 生成随机密码（只使用英文和数字，6-8位）
        $passwordLength = $faker->numberBetween(6, 8);
        $plainPassword = '';
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        for ($i = 0; $i < $passwordLength; $i++) {
            $plainPassword .= $chars[rand(0, strlen($chars) - 1)];
        }
        
        $admin = $this->auth->getInfo();
        // 构建用户数据
        $userData = [
            'username' => $username,
            'nickname' => $faker->name(),
            'admin_id' => $admin['id'],
            'mobile' => $faker->phoneNumber(),
            'email' => $faker->email(),
            'avatar' => $this->get_avatar(), // 可以后续添加随机头像
            'gender' => $faker->randomElement([0, 1, 2]), // 0=未知, 1=男, 2=女
            'money' => '0', // 余额，使用字符串格式
            'score' => '0', // 积分
            'status' => 'enable', // 启用状态
            'group_id' => 1, // 默认用户组ID
            'robot' => 0, // 正常用户
            'auto_bet' => 0, // 正常用户不自动投注
        ];
        
        // 排除不需要的字段（注意：pass 字段不在排除列表中，会保留）
        $userData = $this->excludeFields($userData);
        
        // 在排除字段后，单独添加 pass 字段（确保不被排除）
        $userData['pass'] = $plainPassword;
        
        $this->model->startTrans();
        try {
            // 模型验证
            if ($this->modelValidate) {
                $validate = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                if (class_exists($validate)) {
                    $validate = new $validate();
                    if ($this->modelSceneValidate) $validate->scene('add');
                    $validate->check($userData);
                }
            }
            
            // 保存用户
            $result = $this->model->save($userData);
            
            // 设置密码（使用系统的密码加密方法）
            if (!empty($plainPassword)) {
                $this->model->resetPassword($this->model->id, $plainPassword);
            }
            
            $this->model->commit();
        } catch (HttpResponseException $e) {
            $this->model->rollback();
            throw $e;
        } catch (Throwable $e) {
            $this->model->rollback();
            $generateError = $e->getMessage();
        }
        
        if (isset($generateError)) {
            $this->error($generateError);
            return;
        }
        
        if ($result === false) {
            $this->error(__('No rows were added'));
            return;
        }
        $link = $this->linkAndMoney($this->model->id);
        $this->success(__('Added successfully'), [
            'id' => $this->model->id,
            'username' => $username,
            'password' => $plainPassword, // 返回明文密码供查看
            'link' => $link,
        ]);
    }

    /**
     * 生成机器人用户
     * @throws Throwable
     */
    public function generateRobot(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }

        // 使用 Faker 生成随机数据
        $faker = \Faker\Factory::create('zh_CN');
        
        // 生成用户名（只使用英文和数字，确保唯一）
        $maxAttempts = 10;
        $attempts = 0;
        do {
            // 生成随机用户名：3-8位，只包含英文和数字
            $usernameLength = $faker->numberBetween(3, 8);
            $username = '';
            $usernameChars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
            // 确保第一个字符是字母
            $username .= $usernameChars[rand(0, 51)]; // 0-51 是字母范围
            // 其余字符可以是字母或数字
            for ($i = 1; $i < $usernameLength; $i++) {
                $username .= $usernameChars[rand(0, strlen($usernameChars) - 1)];
            }
            $attempts++;
        } while ($this->model->where('username', $username)->count() > 0 && $attempts < $maxAttempts);
        
        // 生成随机密码（只使用英文和数字，6-8位）
        $passwordLength = $faker->numberBetween(6, 8);
        $plainPassword = '';
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        for ($i = 0; $i < $passwordLength; $i++) {
            $plainPassword .= $chars[rand(0, strlen($chars) - 1)];
        }
        $admin = $this->auth->getInfo();
        // 构建用户数据（机器人）
        $userData = [
            'username' => $username,
            'nickname' => $faker->name(),
            'admin_id' => $admin['id'],
            'mobile' => $faker->phoneNumber(),
            'email' => $faker->email(),
            'avatar' => $this->get_avatar(), // 可以后续添加随机头像
            'gender' => $faker->randomElement([0, 1, 2]), // 0=未知, 1=男, 2=女
            'money' => '0', // 余额，使用字符串格式
            'score' => '0', // 积分
            'status' => 'enable', // 启用状态
            'group_id' => 1, // 默认用户组ID
            'robot' => 1, // 机器人标识
            'auto_bet' => $faker->randomElement([0, 1]), // 随机设置是否自动投注
        ];
        
        // 排除不需要的字段（注意：pass 字段不在排除列表中，会保留）
        $userData = $this->excludeFields($userData);
        
        // 在排除字段后，单独添加 pass 字段（确保不被排除）
        $userData['pass'] = $plainPassword;
        
        $this->model->startTrans();
        try {
            // 模型验证
            if ($this->modelValidate) {
                $validate = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                if (class_exists($validate)) {
                    $validate = new $validate();
                    if ($this->modelSceneValidate) $validate->scene('add');
                    $validate->check($userData);
                }
            }
            
            // 保存用户
            $result = $this->model->save($userData);
            
            // 设置密码（使用系统的密码加密方法）
            if (!empty($plainPassword)) {
                $this->model->resetPassword($this->model->id, $plainPassword);
            }
            
            $this->model->commit();
        } catch (HttpResponseException $e) {
            $this->model->rollback();
            throw $e;
        } catch (Throwable $e) {
            $this->model->rollback();
            $generateRobotError = $e->getMessage();
        }
        
        if (isset($generateRobotError)) {
            $this->error($generateRobotError);
            return;
        }
        
        if ($result === false) {
            $this->error(__('No rows were added'));
            return;
        }
        //生成用户后自动登录并获取用户token，生成链接返还到前端
        $link = $this->linkAndMoney($this->model->id);
        $this->success(__('Added successfully'), [
            'id' => $this->model->id,
            'username' => $username,
            'password' => $plainPassword, // 返回明文密码供查看
            'link' => $link,
        ]);
    }
}