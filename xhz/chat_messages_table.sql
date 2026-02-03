-- ============================================
-- 聊天消息表设计（FastAdmin规范）
-- 用于存储所有类型的聊天消息：普通聊天、管理员消息、用户投注消息、开奖消息等
-- ============================================

DROP TABLE IF EXISTS `ba_chat_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ba_chat_messages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  
  -- ========== 基础消息字段 ==========
  `message_id` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '消息唯一ID（前端生成，格式：时间戳_随机字符串）',
  `group_id` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '群组ID（对应前端 groupId）',
  `sender_id` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '发送者ID（用户ID或管理员ID，格式：user_123 或 admin_1）',
  `sender_type` enum('user','admin','system') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'user' COMMENT '发送者类型:user=用户,admin=管理员,system=系统',
  `type` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'text' COMMENT '消息类型:text=文本,text_quote=引用文本,image=图片,audio=语音,red_envelope=红包,lottery-status=期号状态,lottery-result=开奖结果,bet=投注,group_notice=群公告,update_group_name=修改群名',
  
  -- ========== 消息内容 ==========
  `payload` text COLLATE utf8mb4_unicode_ci COMMENT '消息内容（JSON格式），存储不同类型消息的具体内容',
  `sender_data` text COLLATE utf8mb4_unicode_ci COMMENT '发送者信息快照（JSON格式），包含name/avatar/member_id等，避免关联查询',
  
  -- ========== 关联字段 ==========
  `lottery_id` int(10) unsigned DEFAULT NULL COMMENT '关联期号ID（用于投注消息、开奖消息）',
  `order_id` int(10) unsigned DEFAULT NULL COMMENT '关联订单ID（用于投注消息）',
  `related_message_id` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '关联的消息ID（用于引用消息）',
  `games_id` int(10) unsigned DEFAULT NULL COMMENT '关联游戏ID（用于投注和开奖消息）',
  
  -- ========== 消息状态 ==========
  `status` enum('sending','success','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'success' COMMENT '消息状态:sending=发送中,success=成功,failed=失败',
  `recalled` enum('0','1') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0' COMMENT '是否撤回:0=否,1=是',
  `recall_time` bigint(16) unsigned DEFAULT NULL COMMENT '撤回时间（时间戳）',
  `is_hide` enum('0','1') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0' COMMENT '是否隐藏:0=否,1=是',
  
  -- ========== 时间字段 ==========
  `timestamp` bigint(16) unsigned NOT NULL COMMENT '消息时间戳（毫秒级，对应前端 timestamp）',
  `create_time` bigint(16) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` bigint(16) unsigned DEFAULT NULL COMMENT '修改时间',
  
  -- ========== 扩展字段 ==========
  `extra_data` text COLLATE utf8mb4_unicode_ci COMMENT '扩展数据（JSON格式），用于存储其他自定义数据',
  
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_message_id` (`message_id`),
  KEY `idx_group_timestamp` (`group_id`,`timestamp`),
  KEY `idx_sender_timestamp` (`sender_id`,`timestamp`),
  KEY `idx_lottery_id` (`lottery_id`),
  KEY `idx_order_id` (`order_id`),
  KEY `idx_type` (`type`),
  KEY `idx_timestamp` (`timestamp`),
  KEY `idx_create_time` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='聊天消息表';
/*!40101 SET character_set_client = @saved_cs_client */;

-- ============================================
-- 字段说明和示例数据
-- ============================================

/*
消息类型（type）说明：
1. 普通聊天消息：
   - text: 文本消息
   - text_quote: 引用文本消息
   - image: 图片消息
   - image_transmit: 转发图片
   - audio: 语音消息
   - red_envelope: 红包消息
   - emoji_pack: 表情包
   - article: 文章
   - share_SBCF: 分享
   - share_mall: 商城分享
   - map: 地图
   - functional_module: 功能模块

2. 系统/管理员消息：
   - lottery-status: 期号状态变化（封盘、开启新期等）
   - lottery-result: 开奖结果
   - group_notice: 群公告
   - update_group_name: 修改群名

3. 用户投注消息：
   - bet: 投注消息

payload 字段示例（JSON格式）：

1. 文本消息：
{
  "text": "恭喜 @明天会更好 获得本月最佳干饭奖！"
}

2. 图片消息：
{
  "contentType": "image/jpg",
  "name": "lottery-image.jpg",
  "size": 102400,
  "url": "https://example.com/image.jpg",
  "width": 800,
  "height": 600,
  "thumbnail": "https://example.com/thumb.jpg"
}

3. 语音消息：
{
  "contentType": "audio/mp3",
  "name": "voice.mp3",
  "size": 51200,
  "url": "https://example.com/voice.mp3",
  "duration": 10
}

4. 红包消息：
{
  "account_type_text": "普通红包",
  "amount": 100,
  "count": 10,
  "message": "恭喜发财"
}

5. 开奖结果消息（lottery-result）：
{
  "text": "第202511120001期开奖结果：12，龙，红，大，单"
}

6. 期号状态消息（lottery-status）：
{
  "text": "第202511120001期已封盘",
  "action": "封盘",
  "lottery": {
    "id": 1,
    "issue": "202511120001",
    "status": "2"
  }
}

7. 投注消息（bet）：
{
  "text": "1-12-13各100",
  "bet_content": "1-12-13各100",
  "play_key": "special_code",
  "play_name": "特码",
  "total_amount": 300,
  "orders": [
    {
      "id": 1,
      "orderNo": "ORD202511121234567890",
      "content": "1",
      "amount": 100
    }
  ]
}

sender_data 字段示例（JSON格式）：

用户：
{
  "name": "荷塘月色",
  "avatar": "https://example.com/avatar.jpg",
  "member_id": 105974,
  "group_id": 22,
  "type": "user"
}

管理员：
{
  "name": "管理员",
  "avatar": "https://example.com/admin.jpg",
  "id": 1,
  "username": "admin",
  "nickname": "系统管理员",
  "type": "admin"
}

系统：
{
  "name": "系统",
  "avatar": "",
  "type": "system"
}

extra_data 字段示例（JSON格式，用于存储扩展信息）：
{
  "ip": "127.0.0.1",
  "device": "iPhone 12",
  "platform": "iOS"
}
*/
