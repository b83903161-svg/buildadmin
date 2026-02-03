CREATE TABLE IF NOT EXISTS `__PREFIX__admin_notification`
(
    `id`          int(11) unsigned    NOT NULL AUTO_INCREMENT COMMENT 'ID',
    `admin_id`    int(11) unsigned    NOT NULL DEFAULT '1' COMMENT '管理员ID',
    `msg`         varchar(255)        NOT NULL DEFAULT '' COMMENT '消息',
    `send_status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '提醒状态:0=未提醒,1=已提醒',
    `read_status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '阅读状态:0=未读,1=已读',
    `create_time`  int(10) unsigned             DEFAULT NULL COMMENT '创建时间',
    PRIMARY KEY (`id`)
) ENGINE = InnoDB
  AUTO_INCREMENT = 2
  DEFAULT CHARSET = utf8mb4 COMMENT ='管理端通知表';

BEGIN;
INSERT INTO `__PREFIX__admin_notification`
VALUES (1, 1, '来自2050年的问候: 未来一切安好, 无论你身处怎样的逆境, 都不要放弃希望.', 0, 0, '2528457194');
COMMIT;

CREATE TABLE IF NOT EXISTS `__PREFIX__admin_notification_config`
(
    `id`            int(11) unsigned    NOT NULL AUTO_INCREMENT COMMENT 'ID',
    `admin_id`      int(11) unsigned    NOT NULL DEFAULT '1' COMMENT '管理员ID',
    `remind_status` tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '弹窗提醒状态:0=禁用,1=启用',
    `sound`         varchar(50)         NOT NULL DEFAULT '' COMMENT '提醒音效',
    PRIMARY KEY (`id`)
) ENGINE = InnoDB
  AUTO_INCREMENT = 2
  DEFAULT CHARSET = utf8mb4 COMMENT ='管理端通知配置表';

BEGIN;
INSERT INTO `__PREFIX__admin_notification_config`
VALUES (1, 1, 1, 'alarm');
COMMIT;