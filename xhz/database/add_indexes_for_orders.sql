-- 为 Orders 表添加性能优化索引
-- 这些索引用于加快全局限额查询、历史订单查询等操作

-- 1. 为全局限额查询添加复合索引
-- 查询：Orders::where('lottery_id', $lottery->id)->where('plays_type', $playsType)->where('status', '1')->sum('pay')
ALTER TABLE `ba_orders` ADD INDEX `idx_lottery_plays_status` (`lottery_id`, `plays_type`, `status`);

-- 2. 为用户历史订单查询添加复合索引
-- 查询：Orders::where('user_id', $userAuth->id)->where('lottery_id', $lottery->id)->where('plays_type', $playsType)->where('status', '1')
ALTER TABLE `ba_orders` ADD INDEX `idx_user_lottery_plays_status` (`user_id`, `lottery_id`, `plays_type`, `status`);

-- 3. 为用户订单列表查询添加索引
-- 查询：Orders::where('user_id', $userAuth->id)
ALTER TABLE `ba_orders` ADD INDEX `idx_user_id` (`user_id`, `create_time`);

-- 4. 为游戏和期号查询添加索引
-- 查询：Orders::where('games_id', $gamesId) 等
ALTER TABLE `ba_orders` ADD INDEX `idx_games_id` (`games_id`);

-- 5. 为状态查询添加索引
-- 查询：Orders::where('status', '1')
ALTER TABLE `ba_orders` ADD INDEX `idx_status` (`status`);

-- 验证索引创建成功
SHOW INDEX FROM `ba_orders`;
