-- 直接在数据库中添加全局限额菜单和权限规则

-- 1. 先删除已存在的菜单（如果有）
DELETE FROM `ba_admin_rule` WHERE `name` IN ('globallimit', 'global_limit/index', 'global_limit/save', 'global_limit/reset');

-- 2. 添加菜单项（注意：component 必须以 / 开头）
INSERT INTO `ba_admin_rule` (
    `pid`, `name`, `title`, `icon`, `path`, `type`, `menu_type`, `component`, 
    `keepalive`, `extend`, `remark`, `weigh`, `status`, `create_time`, `update_time`
) VALUES (
    0, 
    'globallimit', 
    '全局限额',
    'el-icon-Setting',
    'global_limit/index',  -- 重要：path 指向后端路由
    'menu',
    'tab',
    '/src/views/backend/globallimit/index.vue',  -- 前端组件路径
    1,
    'none',
    '投注配置限额管理',
    75,
    1,
    UNIX_TIMESTAMP(),
    UNIX_TIMESTAMP()
);

-- 3. 获取菜单ID，用于后续权限规则
SET @menu_id = LAST_INSERT_ID();

-- 4. 添加权限规则
INSERT INTO `ba_admin_rule` (
    `pid`, `name`, `title`, `type`, `remark`, `status`, `create_time`, `update_time`
) VALUES 
(
    @menu_id,
    'global_limit/index',
    '查看全局限额配置',
    'button',
    '获取全局限额配置的 API',
    1,
    UNIX_TIMESTAMP(),
    UNIX_TIMESTAMP()
),
(
    @menu_id,
    'global_limit/save',
    '保存全局限额配置',
    'button',
    '保存全局限额配置的 API',
    1,
    UNIX_TIMESTAMP(),
    UNIX_TIMESTAMP()
),
(
    @menu_id,
    'global_limit/reset',
    '重置全局限额配置',
    'button',
    '重置全局限额配置的 API',
    1,
    UNIX_TIMESTAMP(),
    UNIX_TIMESTAMP()
);

-- 5. 验证添加的菜单
SELECT `id`, `pid`, `name`, `title`, `path`, `type`, `component` 
FROM `ba_admin_rule` 
WHERE `name` IN ('globallimit', 'global_limit/index', 'global_limit/save', 'global_limit/reset')
ORDER BY `id`;
