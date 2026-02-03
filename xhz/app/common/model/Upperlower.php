<?php

namespace app\common\model;

use think\Model;

/**
 * Upperlower
 */
class Upperlower extends Model
{
    // 表名
    protected $name = 'upperlower';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = true;


    public function getMoneyAttr($value): ?float
    {
        return is_null($value) ? null : (float)$value;
    }

    public function user(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(\app\admin\model\User::class, 'user_id', 'id');
    }
}