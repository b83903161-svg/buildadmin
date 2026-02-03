<?php

namespace app\common\model;

use think\Model;

/**
 * Plays
 */
class Plays extends Model
{
    // 表名
    protected $name = 'plays';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = false;

    protected static function onAfterInsert($model): void
    {
        if (is_null($model->weigh)) {
            $pk = $model->getPk();
            if (strlen($model[$pk]) >= 19) {
                $model->where($pk, $model[$pk])->update(['weigh' => $model->count()]);
            } else {
                $model->where($pk, $model[$pk])->update(['weigh' => $model[$pk]]);
            }
        }
    }

    public function getOddsAttr($value): ?float
    {
        return is_null($value) ? null : (float)$value;
    }

    public function getDescAttr($value): string
    {
        return !$value ? '' : htmlspecialchars_decode($value);
    }

    public function games(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(\app\common\model\Games::class, 'games_id', 'id');
    }
}