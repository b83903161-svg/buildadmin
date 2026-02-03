<?php

use think\migration\Migrator;
use think\migration\db\Column;

/**
 * 将 lottery 表的 issue 字段从 int(10) 改为 varchar(20)
 * 原因：期号格式为 202511120001，超过了 int(10) 的最大值 2147483647
 */
class ModifyLotteryIssueToVarchar extends Migrator
{
    public function change(): void
    {
        $table = $this->table('lottery');
        
        if ($table->hasColumn('issue')) {
            // 修改字段类型为 varchar(20)
            $table->changeColumn('issue', 'string', [
                'limit' => 20,
                'comment' => '期数',
                'null' => true,
            ])->update();
        }
    }
}

