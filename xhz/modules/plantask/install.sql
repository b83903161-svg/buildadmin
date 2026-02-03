
CREATE TABLE IF NOT EXISTS  `__PREFIX__plantask` (
    `task_id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
    `task_name` varchar(50) NOT NULL DEFAULT '' COMMENT '任务名称',
    `type` enum('method', 'url', 'sql') NOT NULL COMMENT '任务类型:method=执行类方法,url=访问url,sql=执行sql',
    `goal` text NOT NULL COMMENT '执行的类方法(\\namespace\\class@method)|访问的URL|执行的SQL语句',
    `params` text COMMENT '参数',
    `repeat_times` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '重复执行次数,0=一直执行',
    `rule` varchar(100) NOT NULL DEFAULT '' COMMENT '任务规则: 定时器风格，间隔(s) | crontab规则',
    `run_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '执行时间',
    `status` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '0=待执行,1=添加到任务,2=执行中,3=停止执行,4=错误,10=等待恢复',
    `remark` varchar(50) NOT NULL DEFAULT '' COMMENT '任务备注',
    `add_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '添加时间',
    `times` bigint(20) unsigned NOT NULL DEFAULT '0' COMMENT '执行次数',
    `last_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '上次执行时间',
    `start_id` smallint(5) NOT NULL DEFAULT '0' COMMENT '启动ID',
    `weigh` int(11) NOT NULL DEFAULT '0' COMMENT '排序（降序）',
    PRIMARY KEY (`task_id`) USING BTREE
) ENGINE = InnoDB DEFAULT CHARSET = utf8 ROW_FORMAT = DYNAMIC COMMENT = '计划任务表';

CREATE TABLE IF NOT EXISTS `__PREFIX__plantask_log` (
    `log_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '日志ID',
    `task_id` int(11) NOT NULL DEFAULT '0' COMMENT '任务ID',
    `start_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '开始执行时间(s)',
    `end_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '结束执行时间(s)',
    `expend_time` bigint(10) unsigned NOT NULL DEFAULT '0' COMMENT '执行耗时(μs)',
    `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '执行状态:0=失败,1=成功',
    `response` longtext COMMENT '响应',
    `unread_err` tinyint(1) NOT NULL DEFAULT '0' COMMENT '执行失败未读',
    PRIMARY KEY (`log_id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8 COMMENT = '计划任务日志';