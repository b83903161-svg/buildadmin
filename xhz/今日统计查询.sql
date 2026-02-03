-- 今日统计查询
-- 说明：
-- 1. 今日统计：从今天的 start_time 到明天的 end_time
-- 2. 默认配置：start_time = '06:00:00', end_time = '05:59:59'
-- 3. 排除机器人：robot = '0' 和 robot_order = '0'
-- 4. 订单时间：优先使用 timestamp（结算时间），如果为 NULL 则使用 create_time
-- 5. result 字段是 int(10)，存储的是分，需要除以100转换为元

-- 设置时间范围（请根据实际配置修改）
SET @start_time = '06:00:00';
SET @end_time = '05:59:59';

-- 计算今日开始时间戳（今天 @start_time）
SET @today_start = UNIX_TIMESTAMP(CONCAT(DATE(NOW()), ' ', @start_time));

-- 计算今日结束时间戳（明天 @end_time + 59秒）
SET @today_end = UNIX_TIMESTAMP(CONCAT(DATE(DATE_ADD(NOW(), INTERVAL 1 DAY)), ' ', @end_time)) + 59;

-- 查询所有代理的今日统计
SELECT 
    a.id AS admin_id,
    a.username AS admin_username,
    a.nickname AS admin_nickname,
    -- 新增用户数（在时间范围内注册的用户，排除机器人）
    COUNT(DISTINCT CASE 
        WHEN u.create_time >= @today_start AND u.create_time <= @today_end 
        THEN u.id 
    END) AS user_count,
    -- 订单数（排除机器人订单，使用 timestamp 或 create_time）
    COUNT(DISTINCT CASE 
        WHEN (
            (o.timestamp IS NOT NULL AND o.timestamp >= @today_start AND o.timestamp <= @today_end)
            OR 
            (o.timestamp IS NULL AND o.create_time >= @today_start AND o.create_time <= @today_end)
        )
        THEN o.id 
    END) AS order_count,
    -- 订单金额（使用 pay 字段，如果为0则使用 money）
    COALESCE(SUM(CASE 
        WHEN (
            (o.timestamp IS NOT NULL AND o.timestamp >= @today_start AND o.timestamp <= @today_end)
            OR 
            (o.timestamp IS NULL AND o.create_time >= @today_start AND o.create_time <= @today_end)
        )
        THEN CASE 
            WHEN o.pay > 0 THEN o.pay 
            ELSE o.money 
        END
        ELSE 0 
    END), 0) AS order_amount,
    -- 赢取金额（result > 0 的订单，result 是元）
    COALESCE(SUM(CASE 
        WHEN (
            (o.timestamp IS NOT NULL AND o.timestamp >= @today_start AND o.timestamp <= @today_end)
            OR 
            (o.timestamp IS NULL AND o.create_time >= @today_start AND o.create_time <= @today_end)
        )
        AND o.result > 0
        THEN o.result
        ELSE 0 
    END), 0) AS win_amount
FROM 
    ba_admin a
    INNER JOIN ba_admin_group_access aga ON a.id = aga.uid
    INNER JOIN ba_admin_group ag ON aga.group_id = ag.id
    LEFT JOIN ba_user u ON u.admin_id = a.id AND u.robot = '0'
    LEFT JOIN ba_orders o ON o.user_id = u.id AND o.robot_order = '0'
WHERE 
    ag.name IN ('一级代理', '二级代理', '三级代理')
    AND ag.status = 1
GROUP BY 
    a.id, a.username, a.nickname
ORDER BY 
    a.id;

-- 查询单个代理的今日统计（示例：代理ID = 2）
-- 请将 @admin_id 替换为实际的代理ID
SET @admin_id = 2;

SELECT 
    -- 新增用户数
    COUNT(DISTINCT CASE 
        WHEN u.create_time >= @today_start AND u.create_time <= @today_end 
        THEN u.id 
    END) AS user_count,
    -- 订单数
    COUNT(DISTINCT CASE 
        WHEN (
            (o.timestamp IS NOT NULL AND o.timestamp >= @today_start AND o.timestamp <= @today_end)
            OR 
            (o.timestamp IS NULL AND o.create_time >= @today_start AND o.create_time <= @today_end)
        )
        THEN o.id 
    END) AS order_count,
    -- 订单金额
    COALESCE(SUM(CASE 
        WHEN (
            (o.timestamp IS NOT NULL AND o.timestamp >= @today_start AND o.timestamp <= @today_end)
            OR 
            (o.timestamp IS NULL AND o.create_time >= @today_start AND o.create_time <= @today_end)
        )
        THEN CASE 
            WHEN o.pay > 0 THEN o.pay 
            ELSE o.money 
        END
        ELSE 0 
    END), 0) AS order_amount,
    -- 赢取金额
    COALESCE(SUM(CASE 
        WHEN (
            (o.timestamp IS NOT NULL AND o.timestamp >= @today_start AND o.timestamp <= @today_end)
            OR 
            (o.timestamp IS NULL AND o.create_time >= @today_start AND o.create_time <= @today_end)
        )
        AND o.result > 0
        THEN o.result / 100.0
        ELSE 0 
    END), 0) AS win_amount,
    -- 时间范围信息
    FROM_UNIXTIME(@today_start) AS time_range_start,
    FROM_UNIXTIME(@today_end) AS time_range_end
FROM 
    ba_user u
    LEFT JOIN ba_orders o ON o.user_id = u.id AND o.robot_order = '0'
WHERE 
    u.admin_id = @admin_id
    AND u.robot = '0';

-- 详细订单查询（用于调试，查看具体订单）
SELECT 
    o.id AS order_id,
    o.user_id,
    u.username,
    u.nickname,
    o.orderNo,
    o.content,
    o.money,
    o.pay,
    o.result,
    o.result AS result_yuan,
    o.status,
    o.type,
    FROM_UNIXTIME(o.create_time) AS create_time_str,
    FROM_UNIXTIME(o.timestamp) AS timestamp_str,
    CASE 
        WHEN o.timestamp IS NOT NULL THEN o.timestamp
        ELSE o.create_time
    END AS order_time,
    FROM_UNIXTIME(CASE 
        WHEN o.timestamp IS NOT NULL THEN o.timestamp
        ELSE o.create_time
    END) AS order_time_str
FROM 
    ba_orders o
    INNER JOIN ba_user u ON o.user_id = u.id
WHERE 
    u.admin_id = @admin_id
    AND u.robot = '0'
    AND o.robot_order = '0'
    AND (
        (o.timestamp IS NOT NULL AND o.timestamp >= @today_start AND o.timestamp <= @today_end)
        OR 
        (o.timestamp IS NULL AND o.create_time >= @today_start AND o.create_time <= @today_end)
    )
ORDER BY 
    order_time DESC;

