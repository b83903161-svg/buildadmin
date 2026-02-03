<?php

namespace app\common\model;

use think\Model;

/**
 * Games
 */
class Games extends Model
{
    // 表名
    protected $name = 'games';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = true;


    public function getMsgAttr($value): string
    {
        return !$value ? '' : htmlspecialchars_decode($value);
    }
}