# 前端上下分自动处理和机器人回复实现说明

## 功能概述

用户在前端聊天页面点击"上分"或"下分"时，系统会：

1. **自动审核通过** - 用户的上下分申请立即被处理
2. **立即转账** - 用户余额实时更新（上分增加，下分扣除）
3. **机器人回复** - 由"机器人"管理员在聊天中回复上下分成功消息和当前余额
4. **全员广播** - 所有在线用户实时看到该用户的上下分通知

## 实现细节

### 工作流程

```
用户在聊天页面输入"上1000"或"下500"
        ↓
点击"发送"按钮
        ↓
调用 API: /api/Upperlower/create
        ↓
【后端处理】
├─ 验证用户登录和参数
├─ 创建上下分申请记录
├─ 自动审核通过（status = '1'）
├─ 立即执行金额转账
├─ 保存交易日志
├─ 由机器人发送聊天回复消息
└─ 广播给所有在线用户
        ↓
【前端显示】
├─ 用户余额立即更新
├─ 聊天中出现机器人回复消息
├─ 所有用户实时看到通知
└─ 可选播放提示音
```

### 后端实现 (app/api/controller/Upperlower.php)

#### 核心功能：

1. **参数验证**
```php
// 验证上下分类型和金额
type: '1' (上分) 或 '2' (下分)
money: 正数，表示操作金额
```

2. **数据库事务处理**
```php
Db::startTrans();
// 1. 创建申请记录
// 2. 更新用户余额
// 3. 保存交易日志
// 4. 更新申请状态为已通过
Db::commit();
```

3. **机器人回复消息**
```php
$robotMessage = [
    'message_id' => 'msg_' . time() . '_' . mt_rand(),
    'group_id' => $groupId,
    'sender_id' => 1, // 机器人ID
    'sender_data' => json_encode([
        'id' => 1,
        'username' => 'Robot',
        'nickname' => '机器人',
        'avatar' => '/storage/default/avatar/u__chat_img1.jpg'
    ]),
    'type' => 'text',
    'payload' => json_encode([
        'text' => "上分成功！当前余额：600元 ✓"
    ]),
    'timestamp' => time() * 1000,
    ...
];

ChatMessage::create($robotMessage);
```

4. **实时广播**
```php
$broadcastData = [
    'type' => 'upper-lower-notify',
    'data' => [
        'userId' => $userId,
        'username' => $user->username,
        'nickname' => $user->nickname,
        'operationType' => $type, // '1' 或 '2'
        'operationText' => '上分' 或 '下分',
        'amount' => $money,
        'beforeBalance' => 操作前余额,
        'afterBalance' => 操作后余额,
        'status' => 'success',
        'message' => "用户 张三 上分成功：1000元，当前余额：6000元",
        'timestamp' => time() * 1000,
    ]
];

Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
```

### API 返回格式

**请求**：
```
POST /api/Upperlower/create
Content-Type: application/json

{
    "type": "1",        // 1=上分, 2=下分
    "money": 1000,      // 金额
    "groupId": 1        // (可选) 聊天群组ID
}
```

**返回**：
```json
{
    "code": 1,
    "msg": "申请处理成功",
    "data": {
        "id": 123,                    // 上下分申请ID
        "balance": "6000.00",        // 新余额
        "message": "上分成功！当前余额：6000元 ✓"
    }
}
```

## 前端处理

### 聊天页面处理

前端已有机制来处理上下分消息：

1. **消息识别**
   - 识别文本模式：`上1000`、`下500`、`上分1000`等
   - 发送消息给后端API

2. **响应处理**
   - 接收API返回的成功信息
   - 更新本地用户余额
   - 显示机器人回复消息（通过广播接收）

3. **广播监听**
   - 监听 WebSocket 消息
   - 检测 `type === 'upper-lower-notify'`
   - 显示实时通知，播放提示音

## 用户体验示例

### 场景 1：用户A上分1000元

**用户A的视角**：
```
用户A输入: 上1000
用户A看到: 
  [自己的消息] 上1000
  [机器人回复] 上分成功！当前余额：6000元 ✓

余额显示从 5000 → 6000
```

**其他用户的视角**：
```
右下角通知:
  标题: 上分通知
  内容: 用户 A 上分成功：1000元，当前余额：6000元
  
聊天记录中也能看到 A 的上分消息和机器人回复
```

### 场景 2：用户B下分500元

**用户B的视角**：
```
用户B输入: 下500
用户B看到:
  [自己的消息] 下500
  [机器人回复] 下分成功！当前余额：4500元 ✓

余额显示从 5000 → 4500
```

**其他用户的视角**：
```
右下角通知:
  标题: 下分通知
  内容: 用户 B 下分成功：500元，当前余额：4500元
```

## 技术亮点

1. **原子性** - 使用数据库事务确保数据一致性
2. **实时性** - WebSocket 实时广播，无延迟
3. **容错性** - 广播失败不影响主业务
4. **用户友好** - 机器人即时回复，清晰显示余额
5. **全员可见** - 所有在线用户都能看到通知

## 配置说明

### 机器人用户ID

代码中硬编码了机器人用户ID为 `1`：

```php
'sender_id' => 1,  // 机器人用户ID
```

如需修改：
1. 在后台创建或查找机器人用户
2. 记下其ID
3. 修改上述代码中的 ID 值

### 默认群组ID

代码中默认群组ID为 `1`：

```php
$groupId = $params['groupId'] ?? 1;
```

如需修改：
1. 从前端传递 `groupId` 参数
2. 或在配置文件中指定默认群组

## 错误处理

### 余额不足
```
用户余额: 500元
用户尝试下分: 1000元
系统返回: "余额不足，无法下分"
```

### 无效参数
```
type 必须为 '1' 或 '2'
money 必须大于 0
否则返回相应错误信息
```

### 数据库错误
```
发生任何数据库错误时：
- 自动回滚所有修改
- 返回错误信息给客户端
- 记录错误到日志
```

## 数据库字段映射

### Upperlower 表
- `id` - 申请ID
- `user_id` - 申请用户ID
- `type` - 操作类型（1=上分，2=下分）
- `money` - 操作金额
- `status` - 申请状态（0=待审核，1=已通过，2=已拒绝）
- `examine_time` - 审核时间（毫秒时间戳）
- `adminid` - 审核管理员ID（自动设为1）

### UserMoneyLog 表
- `user_id` - 用户ID
- `money` - 金额变动（正数为增加，负数为扣除）
- `before` - 变动前余额（元）
- `after` - 变动后余额（元）
- `memo` - 备注说明
- `create_time` - 创建时间

### ChatMessage 表
- `message_id` - 消息ID
- `group_id` - 群组ID
- `sender_id` - 发送者ID（机器人为1）
- `sender_data` - 发送者信息（JSON）
- `type` - 消息类型（text）
- `payload` - 消息内容（JSON）
- `timestamp` - 时间戳（毫秒）
- `status` - 消息状态
- `is_hide` - 是否隐藏

## 修改的文件

- [app/api/controller/Upperlower.php](app/api/controller/Upperlower.php) - 前端API控制器，完整重写 create 方法

## 创建日期
2026-01-23
