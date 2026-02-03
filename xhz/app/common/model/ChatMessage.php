<?php

namespace app\common\model;

use think\Model;

/**
 * 聊天消息模型
 */
class ChatMessage extends Model
{
    // 表名
    protected $name = 'chat_messages';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = true;

    // 字段类型转换
    protected $type = [
        'timestamp' => 'integer',
        'recall_time' => 'integer',
        'create_time' => 'integer',
        'update_time' => 'integer',
    ];

    /**
     * 保存聊天消息
     * 
     * @param array $data 消息数据
     * @return ChatMessage|false
     */
    public static function saveMessage(array $data)
    {
        try {
            // 生成消息ID（如果未提供）
            if (empty($data['message_id'])) {
                $data['message_id'] = self::generateMessageId();
            }

            // 确保时间戳存在
            if (empty($data['timestamp'])) {
                $data['timestamp'] = (int)(microtime(true) * 1000); // 毫秒级时间戳
            }

            // 确保创建时间存在
            if (empty($data['create_time'])) {
                $data['create_time'] = time();
            }

            // 将数组字段转换为JSON
            // 注意：只处理数组类型，如果已经是字符串（JSON），则保持不变
            if (isset($data['payload'])) {
                if (is_array($data['payload'])) {
                    $data['payload'] = json_encode($data['payload'], JSON_UNESCAPED_UNICODE);
                } elseif (!is_string($data['payload'])) {
                    // 如果不是数组也不是字符串，转换为字符串
                    $data['payload'] = json_encode($data['payload'], JSON_UNESCAPED_UNICODE);
                }
            }
            if (isset($data['sender_data'])) {
                if (is_array($data['sender_data'])) {
                    $data['sender_data'] = json_encode($data['sender_data'], JSON_UNESCAPED_UNICODE);
                } elseif (!is_string($data['sender_data'])) {
                    // 如果不是数组也不是字符串，转换为字符串
                    $data['sender_data'] = json_encode($data['sender_data'], JSON_UNESCAPED_UNICODE);
                }
            }
            if (isset($data['extra_data'])) {
                if (is_array($data['extra_data'])) {
                    $data['extra_data'] = json_encode($data['extra_data'], JSON_UNESCAPED_UNICODE);
                } elseif (!is_string($data['extra_data'])) {
                    // 如果不是数组也不是字符串，转换为字符串
                    $data['extra_data'] = json_encode($data['extra_data'], JSON_UNESCAPED_UNICODE);
                }
            }

            $message = new self();
            $message->save($data);
            
            return $message;
        } catch (\Exception $e) {
            \think\facade\Log::error('保存聊天消息失败：' . $e->getMessage() . '，数据：' . json_encode($data, JSON_UNESCAPED_UNICODE));
            return false;
        }
    }

    /**
     * 生成消息ID
     * 格式：时间戳_随机字符串
     * 
     * @return string
     */
    public static function generateMessageId(): string
    {
        return (string)(microtime(true) * 10000) . '_' . substr(md5(uniqid(rand(), true)), 0, 9);
    }
}

