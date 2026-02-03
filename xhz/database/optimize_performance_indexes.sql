-- 性能优化索引脚本
-- 解决频繁查询导致的性能问题

-- 1. 为 ba_lottery 表添加复合索引
-- 查询：SELECT * FROM ba_lottery WHERE status = '1' AND status2_time = '...'
-- 这个查询在定时器中每秒执行，需要索引优化
ALTER TABLE `ba_lottery` ADD INDEX `idx_status_status2_time` (`status`, `status2_time`);

-- 2. 为 ba_config 表添加索引（如果 name 字段没有唯一索引）
-- 查询：SELECT * FROM ba_config WHERE name = 'robot_auto_bet' LIMIT 1
-- 检查是否已有索引，如果没有则添加
-- ALTER TABLE `ba_config` ADD INDEX `idx_name` (`name`);  -- 如果 name 字段不是主键或唯一键，取消注释此行

-- 3. 为 ba_chat_messages 表的 DELETE 操作优化
-- DELETE FROM ba_chat_messages WHERE create_time < '...'
-- 确保 create_time 字段有索引（从之前的表结构看应该已经有了）

-- 验证索引创建成功
SHOW INDEX FROM `ba_lottery`;
-- SHOW INDEX FROM `ba_config`;  -- 如果需要检查配置表索引，取消注释
