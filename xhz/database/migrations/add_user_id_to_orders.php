<?php

use think\migration\Migrator;
use think\migration\db\Column;

/**
 * 为orders表添加user_id字段
 */
class AddUserIdToOrders extends Migrator
{
    public function change(): void
    {
        $table = $this->table('orders');
        
        if (!$table->hasColumn('user_id')) {
            $table->addColumn('user_id', 'integer', [
                'comment' => '用户ID',
                'default' => 0,
                'null' => false,
                'after' => 'id',
            ])->addIndex('user_id')
              ->update();
        }
    }
}

