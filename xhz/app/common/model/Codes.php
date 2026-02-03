<?php

namespace app\common\model;

use think\Model;

/**
 * Codes
 */
class Codes extends Model
{
    // 表名
    protected $name = 'codes';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = true;


    public function getOddsAttr($value): ?float
    {
        return is_null($value) ? null : (float)$value;
    }

    public function zodiac(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(\app\common\model\Zodiac::class, 'zodiac_id', 'id');
    }
}