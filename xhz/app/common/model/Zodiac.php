<?php

namespace app\common\model;

use think\Model;

/**
 * Zodiac
 */
class Zodiac extends Model
{
    // 表名
    protected $name = 'zodiac';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = true;


    public function games(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(\app\common\model\Games::class, 'games_id', 'id');
    }
}