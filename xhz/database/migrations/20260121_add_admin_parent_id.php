<?php

use think\migration\Migrator;
use Phinx\Db\Adapter\MysqlAdapter;

class AddAdminParentId extends Migrator
{
    public function change(): void
    {
        if ($this->hasTable('admin')) {
            // 使用原始 SQL 添加字段以确保兼容性
            $this->execute("ALTER TABLE `admin` ADD COLUMN IF NOT EXISTS `parent_id` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '上级管理员ID，0=无'");
        }
    }
}
