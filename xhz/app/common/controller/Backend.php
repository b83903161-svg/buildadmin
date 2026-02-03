<?php

namespace app\common\controller;

use Throwable;
use think\Model;
use think\facade\Event;
use think\facade\Db;
use think\exception\HttpResponseException;
use app\admin\library\Auth;
use app\admin\model\AdminGroup;
use app\common\library\token\TokenExpirationException;
use app\common\model\User;

class Backend extends Api
{
    /**
     * 无需登录的方法，访问本控制器的此方法，无需管理员登录
     * @var array
     */
    protected array $noNeedLogin = [];

    /**
     * 无需鉴权的方法
     * @var array
     */
    protected array $noNeedPermission = [];

    /**
     * 新增/编辑时，对前端发送的字段进行排除（忽略不入库）
     * @var array|string
     */
    protected array|string $preExcludeFields = [];

    /**
     * 权限类实例
     * @var Auth
     */
    protected Auth $auth;

    /**
     * 模型类实例
     * @var object
     * @phpstan-var Model
     */
    protected object $model;

    /**
     * 权重字段
     * @var string
     */
    protected string $weighField = 'weigh';

    /**
     * 默认排序
     * @var string|array id,desc 或 ['id' => 'desc']
     */
    protected string|array $defaultSortField = [];

    /**
     * 有序保证
     * 查询数据时总是需要指定 ORDER BY 子句，否则 MySQL 不保证排序，即先查到哪行就输出哪行且不保证多次查询中的输出顺序
     * 将以下配置作为数据有序保证（用于无排序字段时、默认排序字段相同时继续保持数据有序），不设置将自动使用 pk 字段
     * @var string|array id,desc 或 ['id' => 'desc']（有更方便的格式，此处为了保持和 $defaultSortField 属性的配置格式一致）
     */
    protected string|array $orderGuarantee = [];

    /**
     * 快速搜索字段
     * @var string|array
     */
    protected string|array $quickSearchField = 'id';

    /**
     * 是否开启模型验证
     * @var bool
     */
    protected bool $modelValidate = true;

    /**
     * 是否开启模型场景验证
     * @var bool
     */
    protected bool $modelSceneValidate = false;

    /**
     * 关联查询方法名，方法应定义在模型中
     * @var array
     */
    protected array $withJoinTable = [];

    /**
     * 关联查询JOIN方式
     * @var string
     */
    protected string $withJoinType = 'LEFT';

    /**
     * 开启数据限制
     * false=关闭
     * personal=仅限个人
     * allAuth=拥有某管理员所有的权限时
     * allAuthAndOthers=拥有某管理员所有的权限并且还有其他权限时
     * parent=上级分组中的管理员可查
     * 指定分组中的管理员可查，比如 $dataLimit = 2;
     * 启用请确保数据表内存在 admin_id 字段，可以查询/编辑数据的管理员为admin_id对应的管理员+数据限制所表示的管理员们
     * @var bool|string|int
     */
    protected bool|string|int $dataLimit = false;

    /**
     * 数据限制字段
     * @var string
     */
    protected string $dataLimitField = 'admin_id';

    /**
     * 数据限制开启时自动填充字段值为当前管理员id
     * @var bool
     */
    protected bool $dataLimitFieldAutoFill = true;

    /**
     * 查看请求返回的主表字段控制
     * @var string|array
     */
    protected string|array $indexField = ['*'];

    /**
     * 引入traits
     * traits内实现了index、add、edit等方法
     */
    use \app\admin\library\traits\Backend;

    //管理员基本信息
    public array $aghentInfo = [];

    /**
     * 初始化
     * @throws Throwable
     */
    public function initialize(): void
    {
        parent::initialize();

        $needLogin = !action_in_arr($this->noNeedLogin);

        try {

            // 初始化管理员鉴权实例
            $this->auth = Auth::instance();
            $token      = get_auth_token();
            if ($token) $this->auth->init($token);

        } catch (TokenExpirationException) {
            if ($needLogin) {
                $this->error(__('Token expiration'), [], 409);
            }
        }

        if ($needLogin) {
            $permissionError = null;
            try {
                if (!$this->auth || !$this->auth->isLogin()) {
                    $loginResponseCode = $this->auth ? $this->auth::LOGIN_RESPONSE_CODE : 401;
                    $loginType = $this->auth ? $this->auth::NEED_LOGIN : 'need_login';
                    $this->error(__('Please login first'), [
                        'type' => $loginType
                    ], $loginResponseCode);
                }
                if (!action_in_arr($this->noNeedPermission)) {
                    $routePath = ($this->app->request->controllerPath ?? '') . '/' . $this->request->action(true);
                    if (!$this->auth->check($routePath)) {
                        $this->error(__('You have no permission'), [], 401);
                    }
                }
            } catch (HttpResponseException $e) {
                throw $e;
            } catch (Throwable $e) {
                \think\facade\Log::error('Backend::initialize() - 权限检查失败：' . $e->getMessage() . '，文件：' . $e->getFile() . '，行号：' . $e->getLine());
                $permissionError = __('You have no permission');
            }
            
            if ($permissionError !== null) {
                $this->error($permissionError, [], 401);
            }
        }

        // $admin = $this->auth->getInfo();
        // $isSuperAdmin = $this->auth->isSuperAdmin();
        // $getAdmin = $this->auth->getAdmin()->toArray();
        // $this->aghentInfo = [
        //     'adminInfo' => $getAdmin,
        //     'admin' => $admin,
        //     'isSuperAdmin' => $isSuperAdmin,
        // ];

        // 管理员验权和登录标签位
        try {
            Event::trigger('backendInit', $this->auth);
        } catch (Throwable $e) {
            \think\facade\Log::error('Backend::initialize() - backendInit事件触发失败：' . $e->getMessage());
            // 不抛出异常，继续执行
        }
    }

    //获取管理人员旗下用户id
    public function getAdminUserId(): array
    {
        $data = [
            'all'=> false,
            'user_ids' => [],
        ];
        if ($this->aghentInfo['isSuperAdmin']){
            $data['all'] = true;
            return $data;
        }
        $User = new User();
        $user_ids = $User->where('admin_id', $this->aghentInfo['adminInfo']['id'])->column('id');
        $data['user_ids'] = $user_ids;
        return $data;
    }

    /**
     * 判断当前管理员是否是代理（一级代理、二级代理、三级代理）
     * @return bool
     */
    protected function isAgent(): bool
    {
        if (!$this->auth->isLogin()) {
            return false;
        }
        
        if ($this->auth->isSuperAdmin()) {
            return false; // 超级管理员不是代理
        }
        
        // 获取管理员所在分组
        $groupIds = Db::name('admin_group_access')
            ->where('uid', $this->auth->id)
            ->column('group_id');
        
        if (empty($groupIds)) {
            return false;
        }
        
        // 查询分组信息
        $groups = AdminGroup::whereIn('id', $groupIds)->select();
        
        // 检查是否有分组名称包含"代理"
        foreach ($groups as $group) {
            if (strpos($group->name, '代理') !== false) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * 获取代理旗下的用户ID数组（只返回直接创建的会员，不包括下级代理的会员）
     * 父子孙关系：一级代理只能看到自己创建的二级代理和会员，不能看到二级代理创建的会员
     * @return array ['all' => bool, 'user_ids' => array]
     */
    protected function getAgentUserIds(): array
    {
        $data = [
            'all' => false,
            'user_ids' => [],
        ];
        
        // 超级管理员或非代理，返回全部
        if ($this->auth->isSuperAdmin() || !$this->isAgent()) {
            $data['all'] = true;
            return $data;
        }
        
        // 只查询自己直接创建的会员（admin_id = 当前代理ID）
        // 不包括下级代理创建的会员
        $userIds = Db::name('user')
            ->where('admin_id', $this->auth->id)
            ->column('id');
        
        $data['user_ids'] = $userIds;
        return $data;
    }

    /**
     * 获取所有下级代理ID（递归获取所有层级）
     * @return array
     */
    protected function getAllSubordinateAdminIds(): array
    {
        if (!$this->auth || !$this->auth->id) {
            return [];
        }
        
        $result = [];
        $queue = [$this->auth->id];
        $visited = []; // 防止循环引用
        
        while (!empty($queue)) {
            $parentId = array_shift($queue);
            
            // 防止循环引用
            if (in_array($parentId, $visited)) {
                continue;
            }
            $visited[] = $parentId;
            
            try {
                $children = Db::name('admin')
                    ->where('parent_id', $parentId)
                    ->where('level', '>', 0) // 只返回代理
                    ->column('id');
                
                // 确保返回数组类型
                if (!is_array($children)) {
                    $children = [];
                }
                
                foreach ($children as $childId) {
                    if (!in_array($childId, $result)) {
                        $result[] = $childId;
                        $queue[] = $childId;
                    }
                }
            } catch (\Exception $e) {
                \think\facade\Log::error('查询下级代理失败，父ID：' . $parentId . '，错误：' . $e->getMessage());
                // 继续处理其他代理
                continue;
            }
        }
        
        return $result;
    }

    /**
     * 查询参数构建器
     * @throws Throwable
     */
    public function queryBuilder(): array
    {
        if (empty($this->model)) {
            \think\facade\Log::warning('Backend::queryBuilder() - 模型为空，返回空数组');
            return [];
        }
        $pk           = $this->model->getPk();
        $quickSearch  = $this->request->get("quickSearch/s", '');
        $limit        = $this->request->get("limit/d", 10);
        $search       = $this->request->get("search/a", []);
        $initKey      = $this->request->get("initKey/s", $pk);
        $initValue    = $this->request->get("initValue", '');
        $initOperator = $this->request->get("initOperator/s", 'in');

        $where              = [];
        $modelTable         = strtolower($this->model->getTable());
        $alias[$modelTable] = parse_name(basename(str_replace('\\', '/', get_class($this->model))));
        $mainTableAlias     = $alias[$modelTable] . '.';

        // 快速搜索
        if ($quickSearch) {
            $quickSearchArr = is_array($this->quickSearchField) ? $this->quickSearchField : explode(',', $this->quickSearchField);
            foreach ($quickSearchArr as $k => $v) {
                $quickSearchArr[$k] = str_contains($v, '.') ? $v : $mainTableAlias . $v;
            }
            $where[] = [implode("|", $quickSearchArr), "LIKE", '%' . str_replace('%', '\%', $quickSearch) . '%'];
        }
        if ($initValue) {
            $where[] = [$initKey, $initOperator, $initValue];
            $limit   = 999999;
        }

        // 通用搜索组装
        foreach ($search as $field) {
            if (!is_array($field) || !isset($field['operator']) || !isset($field['field']) || !isset($field['val'])) {
                continue;
            }

            $field['operator'] = $this->getOperatorByAlias($field['operator']);

            // 查询关联表字段，转换表别名（驼峰转小写下划线）
            if (str_contains($field['field'], '.')) {
                $fieldNameParts        = explode('.', $field['field']);
                $fieldNamePartsLastKey = array_key_last($fieldNameParts);

                // 忽略最后一个元素（字段名）
                foreach ($fieldNameParts as $fieldNamePartsKey => $fieldNamePart) {
                    if ($fieldNamePartsKey !== $fieldNamePartsLastKey) {
                        $fieldNameParts[$fieldNamePartsKey] = parse_name($fieldNamePart);
                    }
                }

                $fieldName = implode('.', $fieldNameParts);
            } else {
                $fieldName = $mainTableAlias . $field['field'];
            }

            // 日期时间
            if (isset($field['render']) && $field['render'] == 'datetime') {
                if ($field['operator'] == 'RANGE') {
                    $datetimeArr = explode(',', $field['val']);
                    if (!isset($datetimeArr[1])) {
                        continue;
                    }
                    $datetimeArr = array_filter(array_map("strtotime", $datetimeArr));
                    $where[]     = [$fieldName, str_replace('RANGE', 'BETWEEN', $field['operator']), $datetimeArr];
                    continue;
                }
                $where[] = [$fieldName, '=', strtotime($field['val'])];
                continue;
            }

            // 范围查询
            if ($field['operator'] == 'RANGE' || $field['operator'] == 'NOT RANGE') {
                $arr = explode(',', $field['val']);
                // 重新确定操作符
                if (!isset($arr[0]) || $arr[0] === '') {
                    $operator = $field['operator'] == 'RANGE' ? '<=' : '>';
                    $arr      = $arr[1];
                } elseif (!isset($arr[1]) || $arr[1] === '') {
                    $operator = $field['operator'] == 'RANGE' ? '>=' : '<';
                    $arr      = $arr[0];
                } else {
                    $operator = str_replace('RANGE', 'BETWEEN', $field['operator']);
                }
                $where[] = [$fieldName, $operator, $arr];
                continue;
            }

            switch ($field['operator']) {
                case '=':
                case '<>':
                    $where[] = [$fieldName, $field['operator'], (string)$field['val']];
                    break;
                case 'LIKE':
                case 'NOT LIKE':
                    $where[] = [$fieldName, $field['operator'], '%' . str_replace('%', '\%', $field['val']) . '%'];
                    break;
                case '>':
                case '>=':
                case '<':
                case '<=':
                    $where[] = [$fieldName, $field['operator'], intval($field['val'])];
                    break;
                case 'FIND_IN_SET':
                    if (is_array($field['val'])) {
                        foreach ($field['val'] as $val) {
                            $where[] = [$fieldName, 'find in set', $val];
                        }
                    } else {
                        $where[] = [$fieldName, 'find in set', $field['val']];
                    }
                    break;
                case 'IN':
                case 'NOT IN':
                    $where[] = [$fieldName, $field['operator'], is_array($field['val']) ? $field['val'] : explode(',', $field['val'])];
                    break;
                case 'NULL':
                case 'NOT NULL':
                    $where[] = [$fieldName, strtolower($field['operator']), ''];
                    break;
            }
        }

        // 数据权限
        $dataLimitAdminIds = $this->getDataLimitAdminIds();
        if ($dataLimitAdminIds) {
            $where[] = [$mainTableAlias . $this->dataLimitField, 'in', $dataLimitAdminIds];
        }

        return [$where, $alias, $limit, $this->queryOrderBuilder()];
    }

    /**
     * 查询的排序参数构建器
     */
    public function queryOrderBuilder()
    {
        $pk    = $this->model->getPk();
        $order = $this->request->get("order/s") ?: $this->defaultSortField;

        if ($order && is_string($order)) {
            $order = explode(',', $order);
            $order = [$order[0] => $order[1] ?? 'asc'];
        }
        if (!$this->orderGuarantee) {
            $this->orderGuarantee = [$pk => 'desc'];
        } elseif (is_string($this->orderGuarantee)) {
            $this->orderGuarantee = explode(',', $this->orderGuarantee);
            $this->orderGuarantee = [$this->orderGuarantee[0] => $this->orderGuarantee[1] ?? 'asc'];
        }
        $orderGuaranteeKey = array_key_first($this->orderGuarantee);
        if (!array_key_exists($orderGuaranteeKey, $order)) {
            $order[$orderGuaranteeKey] = $this->orderGuarantee[$orderGuaranteeKey];
        }

        return $order;
    }

    /**
     * 数据权限控制-获取有权限访问的管理员Ids
     * @throws Throwable
     */
    protected function getDataLimitAdminIds(): array
    {
        if (!$this->dataLimit || $this->auth->isSuperAdmin()) {
            return [];
        }
        $adminIds = [];
        if ($this->dataLimit == 'parent') {
            // 取得当前管理员的下级分组们
            $parentGroups = $this->auth->getAdminChildGroups();
            if ($parentGroups) {
                // 取得分组内的所有管理员
                $adminIds = $this->auth->getGroupAdmins($parentGroups);
            }
        } elseif (is_numeric($this->dataLimit) && $this->dataLimit > 0) {
            // 在组内，可查看所有，不在组内，可查看自己的
            $adminIds = $this->auth->getGroupAdmins([$this->dataLimit]);
            return in_array($this->auth->id, $adminIds) ? [] : [$this->auth->id];
        } elseif ($this->dataLimit == 'allAuth' || $this->dataLimit == 'allAuthAndOthers') {
            // 取得拥有他所有权限的分组
            $allAuthGroups = $this->auth->getAllAuthGroups($this->dataLimit);
            // 取得分组内的所有管理员
            $adminIds = $this->auth->getGroupAdmins($allAuthGroups);
        }
        $adminIds[] = $this->auth->id;
        return array_unique($adminIds);
    }

    /**
     * 从别名获取原始的逻辑运算符
     * @param string $operator 逻辑运算符别名
     * @return string 原始的逻辑运算符，无别名则原样返回
     */
    protected function getOperatorByAlias(string $operator): string
    {
        $alias = [
            'ne'  => '<>',
            'eq'  => '=',
            'gt'  => '>',
            'egt' => '>=',
            'lt'  => '<',
            'elt' => '<=',
        ];

        return $alias[$operator] ?? $operator;
    }
}