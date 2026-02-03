-- 修复全局限额菜单配置
-- 删除旧的不正确的菜单项（如果存在）
DELETE FROM `ba_admin_rule` 
WHERE `name` IN ('globallimit', 'global_limit');

-- 添加正确的全局限额菜单项
INSERT INTO `ba_admin_rule` (
    `pid`, `type`, `title`, `name`, `path`, `icon`, `menu_type`, `url`, `component`, 
    `keepalive`, `extend`, `remark`, `weigh`, `status`, `create_time`, `update_time`
) VALUES (
    0,  -- 顶级菜单
    'menu',
    '全局限额',
    'globallimit',
    'global-limit/index',  -- 前端路由路径（使用连字符）
    'el-icon-Setting',
    'tab',
    '',
    '/src/views/backend/globallimit/index.vue',  -- 前端组件路径
    1,
    'none',
    '投注配置限额管理',
    75,
    1,
    UNIX_TIMESTAMP(),
    UNIX_TIMESTAMP()
);

-- 获取刚插入的菜单ID
SET @menu_id = LAST_INSERT_ID();

-- 添加权限按钮规则
INSERT INTO `ba_admin_rule` (
    `pid`, `type`, `name`, `title`, `remark`, `status`, `create_time`, `update_time`
) VALUES 
(@menu_id, 'button', 'global_limit/index', '查看全局限额配置', '获取全局限额配置的 API', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(@menu_id, 'button', 'global_limit/save', '保存全局限额配置', '保存全局限额配置的 API', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(@menu_id, 'button', 'global_limit/reset', '重置全局限额配置', '重置全局限额配置的 API', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

SELECT '全局限额菜单修复完成！菜单ID:' as status, @menu_id as menu_id;
