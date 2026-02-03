# 上下分实时广播通知功能说明

## 功能概述

当管理员在后台审核通过用户的上分或下分申请时，系统会通过WebSocket实时广播通知所有在线用户，显示以下信息：

- **用户昵称** - 执行上下分操作的用户名
- **操作类型** - 上分或下分
- **操作金额** - 上分/下分的金额
- **操作前余额** - 操作前的用户余额
- **操作后余额** - 操作后的用户当前余额
- **操作时间** - 操作完成的时间戳

## 实现细节

### 后端实现 (app/admin/controller/Upperlower.php)

#### 1. 导入Gateway类
```php
use GatewayWorker\Lib\Gateway;
```

#### 2. approve()方法中的广播逻辑
在交易成功提交后（Db::commit()之后），构建广播数据并发送给所有在线用户：

```php
// 构建广播数据
$broadcastData = [
    'type' => 'upper-lower-notify',
    'data' => [
        'userId' => $upperlower->user_id,
        'username' => $user?->username ?? '未知用户',
        'nickname' => $user?->nickname ?? '未知用户',
        'operationType' => $upperlower->type, // 1=上分, 2=下分
        'operationText' => $typeText,
        'amount' => (float)$upperlower->money,
        'beforeBalance' => (float)bcdiv($userData['money'] ?? 0, 100, 2),
        'afterBalance' => $finalBalance,
        'status' => 'success',
        'message' => "用户 {$user?->nickname} {$typeText}成功：{$upperlower->money}元，当前余额：{$finalBalance}元",
        'timestamp' => time() * 1000,
    ],
    'path' => 'admin/Upperlower/approve',
    'time' => time(),
];

// 发送广播给所有连接的用户
Gateway::sendToAll(json_encode($broadcastData, JSON_UNESCAPED_UNICODE));
```

### 前端实现 (web/src/views/backend/upperlower/index.vue)

#### 1. WebSocket监听设置
添加 `setupWebSocketListener()` 函数来监听系统的EventSource连接（WebSocket）：

```typescript
const setupWebSocketListener = () => {
    if (window.eventSource && window.eventSource instanceof EventSource) {
        const originalOnMessage = window.eventSource.onmessage
        
        window.eventSource.onmessage = (event: MessageEvent) => {
            // 先执行原有的消息处理
            if (typeof originalOnMessage === 'function') {
                originalOnMessage.call(window.eventSource, event)
            }
            
            // 再处理上下分广播
            handleBroadcastMessage(event)
        }
    }
}
```

#### 2. 广播消息处理
`handleBroadcastMessage()` 函数处理接收到的广播消息：

```typescript
const handleBroadcastMessage = (event: MessageEvent) => {
    try {
        const message = JSON.parse(event.data)
        
        if (message.type === 'upper-lower-notify' && message.data) {
            const data = message.data
            
            // 显示通知
            ElNotification({
                title: `${data.operationText}通知`,
                message: data.message,
                type: data.status === 'success' ? 'success' : 'warning',
                duration: 4000,
                position: 'bottom-right',
            })
            
            // 播放提示音
            playSound()
            
            // 自动刷新表格数据
            baTable.onTableHeaderAction('refresh')
        }
    } catch (error) {
        console.log('处理广播消息失败:', error)
    }
}
```

#### 3. 组件挂载时初始化
在 `onMounted()` 中调用 `setupWebSocketListener()` 来启动监听。

## 用户体验流程

### 后台管理员操作
1. 打开上下分审核页面
2. 点击"通过"按钮审核用户的上分/下分申请
3. 系统处理交易并发送广播

### 在线用户体验
1. **实时通知** - 右下角弹出成功通知，显示用户名、金额和新余额
2. **声音提示** - 自动播放提示音（可选）
3. **自动刷新** - 页面自动刷新数据以显示最新的上下分记录

## 技术细节

### WebSocket广播数据结构

```json
{
  "type": "upper-lower-notify",
  "data": {
    "userId": 123,
    "username": "testuser",
    "nickname": "Test User",
    "operationType": "1",
    "operationText": "上分",
    "amount": 100,
    "beforeBalance": 500,
    "afterBalance": 600,
    "status": "success",
    "message": "用户 Test User 上分成功：100元，当前余额：600元",
    "timestamp": 1674385200000
  },
  "path": "admin/Upperlower/approve",
  "time": 1674385200
}
```

### 广播范围
- **sendToAll()** - 发送给所有在线连接的用户，包括管理后台和用户前台

### 错误处理
- 广播失败不会影响主业务，失败信息会记录到日志
- 前端消息处理中的错误也会被catch捕获并记录

## 配置相关

- **通知位置** - 右下角 (`position: 'bottom-right'`)
- **通知时长** - 4秒后自动关闭 (`duration: 4000`)
- **通知类型** - 成功时显示绿色，失败时显示黄色

## 注意事项

1. **EventSource连接** - 前端必须已经建立了EventSource/WebSocket连接，才能接收广播消息
2. **权限验证** - 后端在approve()方法中已验证操作权限，只有授权的管理员才能执行
3. **交易原子性** - 使用数据库事务确保金额更新和记录保存的一致性
4. **重复通知** - 如果同一操作被多次确认，会导致多条通知，前端应处理重复数据

## 相关修改文件

- [Upperlower.php](app/admin/controller/Upperlower.php) - 后端控制器，添加了广播逻辑
- [index.vue](web/src/views/backend/upperlower/index.vue) - 前端页面，添加了消息监听和显示

## 测试方法

1. 打开两个浏览器窗口，分别登录后台和用户账户
2. 在后台的上下分管理页面点击"通过"按钮
3. 观察：
   - 后台页面自动刷新，显示新的操作记录
   - 用户端实时收到通知，显示上下分消息
   - 提示音播放（如浏览器允许）

## 修复日期
2026-01-23
