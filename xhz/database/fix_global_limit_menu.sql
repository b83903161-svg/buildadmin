-- 修复全局限额菜单的 path 字段
-- 如果菜单已经存在于数据库中，运行此脚本更新 path 值

-- 更新菜单的 path 字段，从 'globallimit' 改为 'global_limit/index'
UPDATE `ba_admin_rule` 
SET `path` = 'global_limit/index'
WHERE `name` = 'globallimit' AND `type` = 'menu';

-- 验证更新是否成功
SELECT `id`, `name`, `title`, `path`, `type` FROM `ba_admin_rule` WHERE `name` = 'globallimit';
