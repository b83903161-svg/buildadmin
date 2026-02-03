<?php

namespace app\admin\controller\auth;

use Throwable;
use think\facade\Db;
use think\exception\HttpResponseException;
use app\common\controller\Backend;
use app\admin\model\Admin as AdminModel;

class Admin extends Backend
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
     * 开启数据限制
     */
    protected string|int|bool $dataLimit = 'allAuthAndOthers';

    protected string $dataLimitField = 'id';

    protected array $withJoinTable = [];

    /**
     * 无需权限验证的方法
     * select方法用于下拉选择，所有代理都应该能访问
     * @var array
     */
    protected array $noNeedPermission = ['select'];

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
                \think\facade\Log::error('Admin::addlize() - 模型初始化失败');
            }
        } catch (Throwable $e) {
            \think\facade\Log::error('Admin::initadd() - 模型初始化异常：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
            \think\facade\Log::error('Admin::initadd() - 异常堆栈：' . substr($e->getTraceAsString(), 0, 1000));
            // 不抛出异常，让 select() 方法自己处add为空的情况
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
            \think\facade\Log::warning('getAdminLevel() - auth对象不存在');
            return 0;
        }
        if ($this->auth->isSuperAdmin()) {
            return 0;
        }
        try {
            $admin = Db::name('admin')->where('id', $this->auth->id)->find();
            if (!$admin) {
                \think\facade\Log::warning('getAdminLevel() - 未找到管理员记录，ID：' . ($this->auth->id ?? '未知'));
                return 0;
            }
            $level = (int)($admin['level'] ?? 0);
            \think\facade\Log::info('getAdminLevel() - 管理员ID：' . ($this->auth->id ?? '未知') . '，级别：' . $level);
            return $level;
        } catch (Throwable $e) {
            \think\facade\Log::error('获取管理员级别失败: ' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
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
            return false; // 三级代理不能创建下级add
        }
        return $currentLevel + 1; // 一级创建二级add创建三级
    }

    /**
     * 获取当前管理员的直接下级代理ID（只返回直接下级，不包括下级的下级）
     * @return array
     */
    protected function getSubordinateAdminIds(): array
    {
        if ($this->auth->isSuperAdmin()) {
            return []; // 超管返回空，表示可以看全部
        }
        
        try {
            // 只返回直接下级（父子关系，不包括孙子）
            $currentAdminId = $this->auth->id;
            \think\facade\Log::info('getSubordinateAdminIds() - 开始查询，当前代理ID：' . $currentAdminId);
            
            // 先使用 select() 查询完整数据，验证是否能查到
            $testQuery = Db::name('admin')
                ->where('parent_id', $currentAdminId)
                ->where('level', '>', 0)
                ->field('id,username,nickname,level,parent_id')
                ->select();
            \think\facade\Log::info('getSubordinateAdminIds() - 测试查询结果：找到 ' . count($testQuery) . ' 条记录，数据：' . json_encode($testQuery));
            
            // 然后使用 column('id') 获取ID列表
            $directChildren = Db::name('admin')
                ->where('parent_id', $currentAdminId)
                ->where('level', '>', 0) // 只返回代理
                ->column('id');
            
            // 确保返回数组类型
            if (!is_array($directChildren)) {
                \think\facade\Log::warning('getSubordinateAdminIds() - 返回结果不是数组，当前代理ID：' . $currentAdminId . '，返回类型：' . gettype($directChildren) . '，值：' . var_export($directChildren, true));
                return [];
            }
            
            // 记录查询结果
            \think\facade\Log::info('getSubordinateAdminIds() - column("id")查询结果：数量=' . count($directChildren) . '，ID列表：' . json_encode($directChildren));
            
            // 如果返回空数组，记录详细信息以便调试
            if (empty($directChildren)) {
                // 检查是否有任何 parent_id = 当前代理ID 的记录（不限制level）
                $allChildren = Db::name('admin')
                    ->where('parent_id', $currentAdminId)
                    ->field('id,level,username')
                    ->select();
                \think\facade\Log::info('getSubordinateAdminIds() - 所有 parent_id=' . $currentAdminId . ' 的记录（不限制level）：' . json_encode($allChildren));
                
                // 检查是否有 level > 0 的记录（不限制parent_id）
                $allAgents = Db::name('admin')
                    ->where('level', '>', 0)
                    ->field('id,level,parent_id,username')
                    ->select();
                \think\facade\Log::info('getSubordinateAdminIds() - 所有 level>0 的代理记录（前10条）：' . json_encode(array_slice($allAgents, 0, 10)));
            }
            
            return $directChildren;
        } catch (Throwable $e) {
            // 记录错误但返回空数组，避免500错误
            \think\facade\Log::error('获取下级代理ID失败: ' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
            return [];
        }
    }

    /**
     * 重写 select 方法，用于远程选择（如下拉框）
     * @throws Throwable
     */
    public function select(): void
    {
        try {
            \think\facade\Log::info('Admin::select() - 开始执行，管理员ID：' . ($this->auth->id ?? '未知'));
            
            // 检查模型是否初始化
            if (empty($this->model)) {
                \think\facade\Log::error('Admin::select() - 模型未初始化');
                try {
                    $remark = get_route_remark();
                } catch (Throwable $e) {
                    $remark = '';
                }
                $this->success('', [
                    'list'   => [],
                    'total'  => 0,
                    'remark' => $remark,
                ]);
                return;
            }
            
            // 获取查询构建器结果
            try {
                $queryResult = $this->queryBuilder();
                if (empty($queryResult) || !is_array($queryResult) || count($queryResult) < 4) {
                    \think\facade\Log::error('Admin::select() - queryBuilder返回结果无效：' . json_encode($queryResult));
                    // 返回空结果而不是错误
                    try {
                        $remark = get_route_remark();
                    } catch (Throwable $e) {
                        $remark = '';
                    }
                    $emptyResult = [
                        'list'   => [],
                        'total'  => 0,
                        'remark' => $remark,
                    ];
                    return;
                }
                list($where, $alias, $limit, $order) = $queryResult;
            } catch (Throwable $e) {
                \think\facade\Log::error('Admin::select() - queryBuilder执行失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                \think\facade\Log::error('Admin::select() - queryBuilder异常堆栈：' . substr($e->getTraceAsString(), 0, 1000));
                // 返回空结果而不是错误
                try {
                    $remark = get_route_remark();
                } catch (Throwable $remarkException) {
                    \think\facade\Log::warning('Admin::select() - get_route_remark()失败：' . $remarkException->getMessage());
                    $remark = '';
                }
                $this->success('', [
                    'list'   => [],
                    'total'  => 0,
                    'remark' => $remark,
                ]);
                return;
            }
            
            // 检查是否只返回代理（通过 params.agent_only 或 get 参数）
            $agentOnly = $this->request->get('agent_only', 0);
            if (!$agentOnly) {
                // 尝试从 params 中获取
                $params = $this->request->get('params/a', []);
                $agentOnly = $params['agent_only'] ?? 0;
            }
            
            \think\facade\Log::info('Admin::select() - agent_only=' . $agentOnly . '，isSuperAdmin=' . ($this->auth->isSuperAdmin() ? 'true' : 'false'));
            
            // 如果是代理筛选，只返回代理管理员
            if ($agentOnly) {
                // 非超管只能看到自己的直接下级代理
                if (!$this->auth->isSuperAdmin()) {
                    // 移除 queryBuilder() 添加的数据权限限制（基于分组权限），改用基于代理层级关系的限制
                    $modelTable = strtolower($this->model->getTable());
                    $mainTableAlias = ($alias[$modelTable] ?? 'admin') . '.';
                    
                    // 移除数据权限限制添加的 id in (...) 条件
                    $whereBeforeFilter = $where;
                    $where = array_values(array_filter($where, function($condition) use ($mainTableAlias) {
                        if (is_array($condition) && count($condition) >= 3) {
                            $field = is_string($condition[0]) ? $condition[0] : '';
                            $operator = strtoupper($condition[1] ?? '');
                            // 移除 id in (...) 的条件（这是数据权限限制添加的）
                            if ($operator === 'IN' && 
                                (str_ends_with($field, '.id') || $field === 'id')) {
                                \think\facade\Log::info('Admin::select() - 移除数据权限限制条件：' . json_encode($condition));
                                return false;
                            }
                        }
                        return true;
                    }));
                    \think\facade\Log::info('Admin::select() - 移除前条件数量：' . count($whereBeforeFilter) . '，移除后条件数量：' . count($where));
                    
                    try {
                        // 使用 getSubordinateAdminIds() 获取直接下级代理（而不是 getAllSubordinateAdminIds()）
                        $subordinateIds = $this->getSubordinateAdminIds();
                        \think\facade\Log::info('Admin::select() - 获取到的直接下级代理ID：' . json_encode($subordinateIds) . '，数量：' . count($subordinateIds));
                        
                        // 确保是数组且不为空
                        if (is_array($subordinateIds) && !empty($subordinateIds)) {
                            $where[] = ['id', 'in', $subordinateIds];
                            \think\facade\Log::info('Admin::select() - 添加查询条件：id in (' . implode(',', $subordinateIds) . ')');
                        } else {
                            // 没有下级，返回空结果
                            \think\facade\Log::info('Admin::select() - 没有下级代理，返回空结果');
                            $where[] = ['id', '=', 0];
                        }
                    } catch (Throwable $e) {
                        \think\facade\Log::error('Admin::select() - 获取下级代理ID失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                        $where[] = ['id', '=', 0];
                    }
                } else {
                    // 超管：获取所有代理分组ID
                    try {
                        $agentGroupIds = Db::name('admin_group')
                            ->whereIn('name', ['一级代理', '二级代理', '三级代理'])
                            ->where('status', 1)
                            ->column('id');
                        
                        // 确保是数组
                        if (!is_array($agentGroupIds)) {
                            $agentGroupIds = [];
                        }
                        
                        \think\facade\Log::info('Admin::select() - 获取到的代理分组ID：' . json_encode($agentGroupIds));
                        
                        if (!empty($agentGroupIds)) {
                            // 获取这些分组下的管理员ID
                            $agentAdminIds = Db::name('admin_group_access')
                                ->whereIn('group_id', $agentGroupIds)
                                ->column('uid');
                            
                            // 确保是数组
                            if (!is_array($agentAdminIds)) {
                                $agentAdminIds = [];
                            }
                            
                            \think\facade\Log::info('Admin::select() - 获取到的代理管理员ID：' . json_encode(array_slice($agentAdminIds, 0, 20)));
                            
                            if (!empty($agentAdminIds)) {
                                $where[] = ['id', 'in', $agentAdminIds];
                            } else {
                                // 如果没有代理，返回空结果
                                \think\facade\Log::info('Admin::select() - 没有代理管理员，返回空结果');
                                $where[] = ['id', '=', 0];
                            }
                        } else {
                            // 如果没有代理分组，返回空结果
                            \think\facade\Log::info('Admin::select() - 没有代理分组，返回空结果');
                            $where[] = ['id', '=', 0];
                        }
                    } catch (Throwable $e) {
                        // 记录错误但返回空结果，避免500错误
                        \think\facade\Log::error('Admin::select() - 获取代理分组失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                        $where[] = ['id', '=', 0];
                    }
                }
            } else {
                // 非代理筛选时，非超管也只能看到自己的直接下级
                if (!$this->auth->isSuperAdmin()) {
                    try {
                        $subordinateIds = $this->getAllSubordinateAdminIds();
                        // 确保是数组且不为空
                        if (is_array($subordinateIds) && !empty($subordinateIds)) {
                            $where[] = ['id', 'in', $subordinateIds];
                        } else {
                            // 没有下级，返回空结果
                            $where[] = ['id', '=', 0];
                        }
                    } catch (Throwable $e) {
                        \think\facade\Log::error('Admin::select() - 获取下级代理ID失败：' . $e->getMessage());
                        $where[] = ['id', '=', 0];
                    }
                }
            }
            
            \think\facade\Log::info('Admin::select() - 查询条件：' . json_encode($where));
            
            // 优化：只查询必要字段，提高性能
            try {
                // 确保 $where 是数组
                if (!is_array($where)) {
                    \think\facade\Log::warning('Admin::select() - where条件不是数组，重置为空数组');
                    $where = [];
                }
                
                // 确保 $order 是字符串或数组
                if (empty($order)) {
                    $order = 'id desc';
                }
                
                // 确保 $limit 是有效的数字
                if (empty($limit) || !is_numeric($limit)) {
                    $limit = 100;
                }
                
                \think\facade\Log::info('Admin::select() - 准备查询，where条件数量：' . count($where) . '，limit：' . $limit . '，order：' . (is_string($order) ? $order : json_encode($order)));
                
                $res = $this->model
                    ->field('id,username,nickname,money,level,parent_id')
                    ->withoutField('login_failure,password,salt')
                    ->where($where)
                    ->order($order)
                    ->paginate($limit);

                foreach ($res as $re) {
                    $re->nickname_text = ($re->nickname ?: $re->username) . '(ID:' . $re->id . ')';
                }

                $items = $res->items();
                \think\facade\Log::info('Admin::select() - 查询成功，返回' . count($items) . '条记录');
                
                try {
                    $remark = get_route_remark();
                } catch (Throwable $e) {
                    $remark = '';
                }
                $successResult = [
                    'list'   => $items,
                    'total'  => $res->total(),
                    'remark' => $remark,
                ];
            } catch (Throwable $e) {
                $errorMsg = $e->getMessage();
                $errorFile = $e->getFile();
                $errorLine = $e->getLine();
                $errorClass = get_class($e);
                
                // 如果错误消息为空，尝试从其他来源获取
                if (empty($errorMsg)) {
                    $errorMsg = '数据库查询失败（错误类型：' . $errorClass . '）';
                    // 尝试从异常的其他属性获取信息
                    if (method_exists($e, 'getError')) {
                        $errorMsg = $e->getError() ?: $errorMsg;
                    }
                    if (method_exists($e, 'getCode')) {
                        $errorCode = $e->getCode();
                        if ($errorCode) {
                            $errorMsg .= '，错误代码：' . $errorCode;
                        }
                    }
                }
                
                \think\facade\Log::error('Admin::select() - 查询失败');
                \think\facade\Log::error('Admin::select() - 错误消息：' . ($errorMsg ?: '（空）'));
                \think\facade\Log::error('Admin::select() - 错误类型：' . $errorClass);
                \think\facade\Log::error('Admin::select() - 错误文件：' . $errorFile);
                \think\facade\Log::error('Admin::select() - 错误行号：' . $errorLine);
                \think\facade\Log::error('Admin::select() - 堆栈跟踪：' . substr($e->getTraceAsString(), 0, 2000));
                \think\facade\Log::error('Admin::select() - where条件：' . json_encode($where));
                \think\facade\Log::error('Admin::select() - order：' . (is_string($order) ? $order : json_encode($order)));
                \think\facade\Log::error('Admin::select() - limit：' . $limit);
                
                // 返回空结果而不是错误，避免前端显示错误
                \think\facade\Log::warning('Admin::select() - 查询失败，返回空结果');
                try {
                    $remark = get_route_remark();
                } catch (Throwable $remarkException) {
                    \think\facade\Log::warning('Admin::select() - get_route_remark()失败：' . $remarkException->getMessage());
                    $remark = '';
                }
                $emptyResult = [
                    'list'   => [],
                    'total'  => 0,
                    'remark' => $remark,
                ];
            }
            
            if (isset($emptyResult)) {
                $this->success('', $emptyResult);
                return;
            }
            
            if (isset($successResult)) {
                $this->success('', $successResult);
                return;
            }
        } catch (HttpResponseException $e) {
            // HttpResponseException 是 $this->success() 或 $this->error() 抛出的正常异常，需要重新抛出
            \think\facade\Log::info('Admin::select() - HttpResponseException（正常流程）');
            throw $e;
        } catch (Throwable $e) {
            $errorMsg = $e->getMessage();
            $errorClass = get_class($e);
            $errorFile = $e->getFile();
            $errorLine = $e->getLine();
            
            // 如果错误消息为空，尝试从其他来源获取
            if (empty($errorMsg)) {
                $errorMsg = '未知错误（异常类型：' . $errorClass . '）';
                if (method_exists($e, 'getCode')) {
                    $errorCode = $e->getCode();
                    if ($errorCode) {
                        $errorMsg .= '，错误代码：' . $errorCode;
                    }
                }
            }
            
            \think\facade\Log::error('Admin::select() - 方法执行失败（最外层catch）');
            \think\facade\Log::error('Admin::select() - 错误消息：' . ($errorMsg ?: '（空）'));
            \think\facade\Log::error('Admin::select() - 错误类型：' . $errorClass);
            \think\facade\Log::error('Admin::select() - 错误文件：' . $errorFile);
            \think\facade\Log::error('Admin::select() - 错误行号：' . $errorLine);
            \think\facade\Log::error('Admin::select() - 堆栈跟踪：' . substr($e->getTraceAsString(), 0, 2000));
            
            // 安全获取 remark，避免再次抛出异常
            try {
                $remark = get_route_remark();
            } catch (Throwable $remarkException) {
                \think\facade\Log::warning('Admin::select() - get_route_remark()失败：' . $remarkException->getMessage());
                $remark = '';
            }
            
            // 返回空结果而不是错误，避免前端显示错误
            // 注意：这里必须使用 success，不能使用 error，否则会抛出 HttpResponseException
            $emptyResult = [
                'list'   => [],
                'total'  => 0,
                'remark' => $remark,
            ];
        }
        
        if (isset($emptyResult)) {
            $this->success('', $emptyResult);
        }
    }

    /**
     * 查看
     * @throws Throwable
     */
    public function index(): void
    {
        \think\facade\Log::info('Admin::index() - 开始执行，select参数：' . ($this->request->param('select') ?: '无') . '，管理员ID：' . ($this->auth->id ?? '未知'));
        
        if ($this->request->param('select')) {
            try {
                \think\facade\Log::info('Admin::index() - 调用select()方法');
                $this->select();
                return;
            } catch (HttpResponseException $e) {
                // HttpResponseException 是 $this->success() 或 $this->error() 抛出的正常异常，需要重新抛出
                \think\facade\Log::info('Admin::index() - select()返回HttpResponseException（正常）');
                throw $e;
            } catch (Throwable $e) {
                \think\facade\Log::error('Admin::index() - select()调用失败');
                \think\facade\Log::error('Admin::index() - 错误消息：' . ($e->getMessage() ?: '（空）'));
                \think\facade\Log::error('Admin::index() - 错误类型：' . get_class($e));
                \think\facade\Log::error('Admin::index() - 错误文件：' . $e->getFile());
                \think\facade\Log::error('Admin::index() - 错误行号：' . $e->getLine());
                \think\facade\Log::error('Admin::index() - 堆栈跟踪：' . substr($e->getTraceAsString(), 0, 2000));
                // 如果select失败，返回空结果
                try {
                    $remark = get_route_remark();
                } catch (Throwable $remarkException) {
                    \think\facade\Log::warning('Admin::index() - get_route_remark()失败：' . $remarkException->getMessage());
                    $remark = '';
                }
                $emptyResult = [
                    'list'   => [],
                    'total'  => 0,
                    'remark' => $remark,
                ];
            }
            
            if (isset($emptyResult)) {
                $this->success('', $emptyResult);
                return;
            }
        }

        list($where, $alias, $limit, $order) = $this->queryBuilder();
        
        // 非超管只能看到自己的直接下级代理
        if (!$this->auth->isSuperAdmin()) {
            try {
                $currentLevel = $this->getAdminLevel();
                \think\facade\Log::info('Admin::index() - 当前代理级别：' . $currentLevel . '，代理ID：' . ($this->auth->id ?? '未知'));
                
                if ($currentLevel > 0) {
                    // 移除 queryBuilder() 添加的数据权限限制（基于分组权限），改用基于代理层级关系的限制
                    // 因为 dataLimitField = 'id'，所以需要移除 id in (dataLimitAdminIds) 的条件
                    $modelTable = strtolower($this->model->getTable());
                    $mainTableAlias = ($alias[$modelTable] ?? 'admin') . '.';
                    
                    // 移除数据权限限制添加的 id in (...) 条件
                    // queryBuilder() 添加的条件格式是：[$mainTableAlias . 'id', 'in', $dataLimitAdminIds]
                    $whereBeforeFilter = $where;
                    $where = array_values(array_filter($where, function($condition) use ($mainTableAlias) {
                        if (is_array($condition) && count($condition) >= 3) {
                            $field = is_string($condition[0]) ? $condition[0] : '';
                            $operator = strtoupper($condition[1] ?? '');
                            // 移除 id in (...) 的条件（这是数据权限限制添加的）
                            // 检查字段名是否匹配 id 或 admin.id 或 表别名.id
                            if ($operator === 'IN' && 
                                (str_ends_with($field, '.id') || $field === 'id')) {
                                \think\facade\Log::info('Admin::index() - 移除数据权限限制条件：' . json_encode($condition));
                                return false;
                            }
                        }
                        return true;
                    }));
                    \think\facade\Log::info('Admin::index() - 移除前条件数量：' . count($whereBeforeFilter) . '，移除后条件数量：' . count($where));
                    
                    // 代理只能看到自己的直接下级代理
                    $subordinateIds = $this->getSubordinateAdminIds();
                    // 确保是数组
                    if (!is_array($subordinateIds)) {
                        \think\facade\Log::warning('Admin::index() - getSubordinateAdminIds()返回结果不是数组');
                        $subordinateIds = [];
                    }
                    
                    \think\facade\Log::info('Admin::index() - 获取到的直接下级代理ID：' . json_encode($subordinateIds) . '，数量：' . count($subordinateIds));
                    
                    // 如果返回空数组，先检查数据库中是否真的有数据
                    if (empty($subordinateIds)) {
                        // 直接查询数据库验证
                        $testResult = Db::name('admin')
                            ->where('parent_id', $this->auth->id)
                            ->where('level', '>', 0)
                            ->field('id,username,nickname,level,parent_id')
                            ->select();
                        \think\facade\Log::info('Admin::index() - 直接查询测试结果：找到 ' . count($testResult) . ' 条记录，数据：' . json_encode($testResult));
                        
                        // 如果没有下级，返回空结果
                        \think\facade\Log::info('Admin::index() - 当前代理没有直接下级代理，返回空结果');
                        try {
                            $remark = get_route_remark();
                        } catch (Throwable $e) {
                            $remark = '';
                        }
                        $this->success('', [
                            'list'   => [],
                            'total'  => 0,
                            'remark' => $remark,
                        ]);
                        return;
                    }
                    
                    // 添加基于代理层级关系的查询条件
                    $where[] = [$mainTableAlias . 'id', 'in', $subordinateIds];
                    \think\facade\Log::info('Admin::index() - 添加查询条件：' . $mainTableAlias . 'id in (' . implode(',', $subordinateIds) . ')');
                    \think\facade\Log::info('Admin::index() - 最终查询条件数量：' . count($where) . '，条件：' . json_encode($where));
                    
                    // 直接测试查询，验证是否能查到数据
                    try {
                        $testQuery = Db::name('admin')
                            ->where('parent_id', $this->auth->id)
                            ->where('level', '>', 0)
                            ->select();
                        \think\facade\Log::info('Admin::index() - 直接查询测试，parent_id=' . $this->auth->id . '，找到记录数：' . count($testQuery) . '，记录：' . json_encode($testQuery));
                    } catch (Throwable $testE) {
                        \think\facade\Log::error('Admin::index() - 直接查询测试失败：' . $testE->getMessage());
                    }
                } else {
                    \think\facade\Log::warning('Admin::index() - 当前管理员级别为0或无效，无法查询下级代理');
                }
            } catch (Throwable $e) {
                // 记录错误但返回空结果，避免500错误
                \think\facade\Log::error('获取代理列表失败: ' . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine() . ' | 堆栈：' . substr($e->getTraceAsString(), 0, 500));
                try {
                    $remark = get_route_remark();
                } catch (Throwable $remarkException) {
                    $remark = '';
                }
                $this->success('', [
                    'list'   => [],
                    'total'  => 0,
                    'remark' => $remark,
                ]);
                return;
            }
        }
        
        \think\facade\Log::info('Admin::index() - 准备执行查询，where条件：' . json_encode($where) . '，alias：' . json_encode($alias) . '，limit：' . $limit);
        
        $res = $this->model
            ->withoutField('login_failure,password,salt')
            ->alias($alias)
            ->where($where)
            ->order($order)
            ->paginate($limit);
        
        \think\facade\Log::info('Admin::index() - 查询完成，返回记录数：' . $res->total() . '，当前页记录数：' . count($res->items()));
// print_r($res);
        try {
            $remark = get_route_remark();
        } catch (Throwable $e) {
            $remark = '';
        }
        $this->success('', [
            'list'   => $res->items(),
            'total'  => $res->total(),
            'remark' => $remark,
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

            if ($this->modelValidate) {
                try {
                    $validate = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                    $validate = new $validate();
                    $validate->scene('add')->check($data);
                } catch (Throwable $e) {
                    $this->error($e->getMessage());
                }
            }

            $passwd = $data['password']; // 密码将被排除不直接入库
            $data   = $this->excludeFields($data);
            
            // 获取当前管理员能创建的代理级别
            $canCreateLevel = $this->getCanCreateLevel();
            
            // 检查是否选择了代理角色组
            $isCreatingAgent = false;
            $targetLevel = 0;
            if (!empty($data['group_arr'])) {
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
            if ($data['group_arr']) $this->checkGroupAuth($data['group_arr']);
            $this->model->startTrans();
            try {
                $result = $this->model->save($data);
                if ($data['group_arr']) {
                    $groupAccess = [];
                    foreach ($data['group_arr'] as $datum) {
                        $groupAccess[] = [
                            'uid'      => $this->model->id,
                            'group_id' => $datum,
                        ];
                    }
                    Db::name('admin_group_access')->insertAll($groupAccess);
                }
                $this->model->commit();

                if (!empty($passwd)) {
                    $this->model->resetPassword($this->model->id, $passwd);
                }
            } catch (Throwable $e) {
                $this->model->rollback();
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

        $dataLimitAdminIds = $this->getDataLimitAdminIds();
        if ($dataLimitAdminIds && !in_array($row[$this->dataLimitField], $dataLimitAdminIds)) {
            $this->error(__('You have no permission'));
        }

        if ($this->request->isPost()) {
            $data = $this->request->post();
            if (!$data) {
                $this->error(__('Parameter %s can not be empty', ['']));
            }

            if ($this->modelValidate) {
                try {
                    $validate = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                    $validate = new $validate();
                    $validate->scene('edit')->check($data);
                } catch (Throwable $e) {
                    $this->error($e->getMessage());
                }
            }

            if ($this->auth->id == $data['id'] && $data['status'] == 'disable') {
                $this->error(__('Please use another administrator account to disable the current account!'));
            }

            if (!empty($data['password'])) {
                $this->model->resetPassword($row->id, $data['password']);
            }

            $groupAccess = [];
            if ($data['group_arr']) {
                $checkGroups = [];
                foreach ($data['group_arr'] as $datum) {
                    if (!in_array($datum, $row->group_arr)) {
                        $checkGroups[] = $datum;
                    }
                    $groupAccess[] = [
                        'uid'      => $id,
                        'group_id' => $datum,
                    ];
                }
                $this->checkGroupAuth($checkGroups);
            }

            Db::name('admin_group_access')
                ->where('uid', $id)
                ->delete();

            // 非超级管理员不允许修改 parent_id
            if (!$this->auth->isSuperAdmin() && isset($data['parent_id'])) {
                unset($data['parent_id']);
            }

            $data   = $this->excludeFields($data);
            $result = false;
            $this->model->startTrans();
            try {
                $result = $row->save($data);
                if ($groupAccess) Db::name('admin_group_access')->insertAll($groupAccess);
                $this->model->commit();
            } catch (Throwable $e) {
                $this->model->rollback();
                $this->error($e->getMessage());
            }
            if ($result !== false) {
                $this->success(__('Update successful'));
            } else {
                $this->error(__('No rows updated'));
            }
        }

        unset($row['salt'], $row['login_failure']);
        $row['password'] = '';
        $this->success('', [
            'row' => $row
        ]);
    }

    /**
     * 删除
     * @throws Throwable
     */
    public function del(): void
    {
        $where             = [];
        $dataLimitAdminIds = $this->getDataLimitAdminIds();
        if ($dataLimitAdminIds) {
            $where[] = [$this->dataLimitField, 'in', $dataLimitAdminIds];
        }

        $ids     = $this->request->param('ids/a', []);
        $where[] = [$this->model->getPk(), 'in', $ids];
        $data    = $this->model->where($where)->select();

        $count = 0;
        $this->model->startTrans();
        try {
            foreach ($data as $v) {
                if ($v->id != $this->auth->id) {
                    $count += $v->delete();
                    Db::name('admin_group_access')
                        ->where('uid', $v['id'])
                        ->delete();
                }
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

    /**
     * 检查分组权限
     * @throws Throwable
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
     * 获取管理员统计信息
     * @return void
     */
    public function getStatistics(): void
    {
        try {
            $totalCount = Db::name('admin')->count();
            $activeCount = Db::name('admin')->where('status', 'normal')->count();
            $level1Count = Db::name('admin')->where('level', 1)->count();
            $level2Count = Db::name('admin')->where('level', 2)->count();
            $level3Count = Db::name('admin')->where('level', 3)->count();

            $statistics = [
                'total' => $totalCount,
                'active' => $activeCount,
                'level1' => $level1Count,
                'level2' => $level2Count,
                'level3' => $level3Count,
            ];

            $this->success('获取统计信息成功', $statistics);
        } catch (Throwable $e) {
            \think\facade\Log::error('Admin::getStatistics() - 获取统计信息失败：' . $e->getMessage());
            $this->error('获取统计信息失败：' . $e->getMessage());
        }
    }
}