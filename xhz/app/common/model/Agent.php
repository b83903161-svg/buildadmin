<?php

namespace app\common\model;

use think\Model;

/**
 * Agent
 */
class Agent extends Model
{
    // 表名
    protected $name = 'agent';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = true;

}