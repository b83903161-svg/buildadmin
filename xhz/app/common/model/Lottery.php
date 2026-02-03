<?php

namespace app\common\model;

use think\Model;

/**
 * Lottery
 */
class Lottery extends Model
{
    // 表名
    protected $name = 'lottery';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = true;

    // 字段类型转换
    protected $type = [
        'open_arr'  => 'json',
        // open_time 使用访问器处理，不在这里定义类型转换
    ];

    /**
     * 获取 open_arr 属性
     * 注意：由于 open_arr 定义为 json 类型，ThinkPHP 会自动解码
     * 访问器只在类型转换失败时作为备用处理
     * @param mixed $value 可能是数组（已解码）或字符串（未解码）
     * @param array $data 完整数据
     * @return array
     */
    public function getOpenArrAttr($value, $data = []): array
    {
        // 如果已经是数组，直接返回（即使为空数组也返回，因为可能是有效的空数组）
        if (is_array($value)) {
            return $value;
        }
        
        // 如果 value 是字符串，尝试 JSON 解码
        if (is_string($value) && !empty($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        
        // 如果值为 null 或空，尝试从原始数据获取（不经过类型转换）
        if (empty($value) && isset($data['open_arr'])) {
            $rawValue = $data['open_arr'];
            // 如果原始数据是字符串，尝试 JSON 解码
            if (is_string($rawValue) && !empty($rawValue)) {
                $decoded = json_decode($rawValue, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            } elseif (is_array($rawValue)) {
                return $rawValue;
            }
        }
        
        // 其他情况返回空数组
        return [];
    }

    /**
     * 获取 open_time 属性（处理 0 或 null 的情况）
     * @param mixed $value
     * @return string|null
     */
    public function getOpenTimeAttr($value)
    {
        // 如果值为 0、null 或空，返回 null
        if (empty($value) || $value == 0 || $value == '0') {
            return null;
        }
        // 如果是时间戳，转换为日期字符串
        if (is_numeric($value)) {
            return date('Y-m-d H:i:s', $value);
        }
        // 如果已经是字符串，直接返回
        return $value;
    }

    public function games(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(\app\common\model\Games::class, 'games_id', 'id');
    }
}