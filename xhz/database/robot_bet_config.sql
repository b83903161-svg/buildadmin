-- 机器人自动投注配置
-- 1. robot_auto_bet: 机器人自动投注开关
INSERT INTO `ba_config` (`name`, `group`, `title`, `tip`, `type`, `value`, `content`, `rule`, `extend`, `allow_del`, `weigh`) 
VALUES ('robot_auto_bet', 'game_settinng', '机器人自动投注', '是否启用机器人自动投注功能', 'switch', '1', NULL, '', '', 1, 0)
ON DUPLICATE KEY UPDATE `title` = '机器人自动投注', `tip` = '是否启用机器人自动投注功能', `type` = 'switch', `value` = '1';

-- 2. robot_auto_bet_type: 机器人投注类型配置（4个档位）
INSERT INTO `ba_config` (`name`, `group`, `title`, `tip`, `type`, `value`, `content`, `rule`, `extend`, `allow_del`, `weigh`) 
VALUES ('robot_auto_bet_type', 'game_settinng', '机器人投注类型', '机器人投注档位配置：key1=松散(30秒), key2=普通(15秒), key3=紧凑(8秒), key4=狂暴(3秒)', 'array', '{"key1":{},"key2":{},"key3":{},"key4":{}}', '[{"key":"key1","value":"松散"},{"key":"key2","value":"普通"},{"key":"key3","value":"紧凑"},{"key":"key4","value":"狂暴"}]', '', '', 1, 0)
ON DUPLICATE KEY UPDATE `title` = '机器人投注类型', `tip` = '机器人投注档位配置：key1=松散(30秒), key2=普通(15秒), key3=紧凑(8秒), key4=狂暴(3秒)', `type` = 'array', `value` = '{"key1":{},"key2":{},"key3":{},"key4":{}}', `content` = '[{"key":"key1","value":"松散"},{"key":"key2","value":"普通"},{"key":"key3","value":"紧凑"},{"key":"key4","value":"狂暴"}]';

