<?php

namespace app\common\model\chat;

use think\Model;

/**
 * Messages
 */
class Messages extends Model
{
    // 表名
    protected $name = 'chat_messages';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = true;

}