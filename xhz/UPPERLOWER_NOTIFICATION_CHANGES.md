# 上下分通知功能修改说明

## 修改概述
修改了上下分（上分/下分）通知的发送逻辑，使通知在用户发送 WebSocket 消息申请上下分时生成，而不是在管理员通过/拒绝申请时生成。

## 修改内容

### 1. 移除后台审核通知（Upperlower 控制器）
**文件：** [app/admin/controller/Upperlower.php](app/admin/controller/Upperlower.php)

**删除内容：**
- 删除 `sendNotification()` 私有方法（约 40 行代码）
- 删除 `approve()` 方法中的 `$this->sendNotification($user, 'approve', $upperlower->money);` 调用
- 删除 `reject()` 方法中的 `$this->sendNotification($user, 'reject', $upperlower->money, $msg);` 调用
- 删除 `use modules\notification\library\NotificationAdmin;` 导入

**原理：**
- 通过和拒绝时的通知被完全移除
- 通知逻辑转移到 WebSocket 消息处理中

### 2. 添加 WebSocket 消息处理通知（Game 控制器）
**文件：** [app/worker/controller/Game.php](app/worker/controller/Game.php)

#### 修改 `handleUpperlowerRequest()` 方法
在创建上下分申请记录后立即调用新的通知方法：

```php
// 创建上下分申请记录
$upperlower = new Upperlower();
$upperlower->user_id = $userId;
$upperlower->type = $type;
$upperlower->money = $money;
$upperlower->status = '0'; // 审核中
$upperlower->save();

// 发送上下分通知给上级和超管
$this->sendUpperlowerNotification($userId, $type, $money, $upperlower->id);
```

#### 新增 `sendUpperlowerNotification()` 方法
这是核心逻辑，在用户发送上下分 WebSocket 消息时立即执行：

```php
protected function sendUpperlowerNotification(int $userId, string $type, float $money, int $upperlowerId): void
```

**功能特性：**

1. **缓存机制防重复**
   - 使用缓存键 `upperlower_notification_{$upperlowerId}` 记录已发送的通知
   - 缓存有效期：24 小时
   - 防止因网络重试等原因导致的重复通知

2. **获取用户信息**
   - 从数据库查询用户的 `admin_id` 字段（上级管理员ID）
   - 如果用户不存在则日志记录警告并返回

3. **确定通知接收人**
   - 如果用户有上级（`admin_id > 0`），通知上级
   - 总是通知超级管理员（ID=1）
   - 避免重复通知（如果上级就是超管）

4. **发送通知**
   - 调用 `NotificationAdmin::send()` 为每个接收人创建通知
   - 通知内容格式：`"用户 {username}(ID:{id}) 申请{上分/下分}，金额：{money}元"`
   - 每条通知都有详细的日志记录（成功/失败）

5. **错误处理**
   - 所有操作都被 try-catch 包装
   - 单个通知失败不影响其他通知的发送
   - 所有异常都被记录到日志中

## 通知流程

### 旧流程（已删除）
```
用户发送上下分消息
    ↓
创建申请记录（status=0）
    ↓
用户等待管理员审核
    ↓
管理员点击"通过"或"拒绝"
    ↓
[此时] 发送通知给上级和超管 ❌ 错误的时机
```

### 新流程（现在）
```
用户发送上下分 WebSocket 消息
    ↓
创建申请记录（status=0）
    ↓
[此时] 发送通知给上级和超管 ✓ 正确的时机
    ↓
系统回复："上分/下分申请已提交，等待审核"
    ↓
用户等待管理员审核
    ↓
管理员点击"通过"或"拒绝"
    ↓
更新申请状态（不发送通知）
```

## 约束条件实现

### 1. 通知接收人约束
- **上级管理员**：获取用户 `user.admin_id` 字段
- **超级管理员**：始终为 ID=1 的管理员
- **不重复通知**：检查上级是否等于超管，避免重复

### 2. 防重复通知约束
- **实现方式**：使用 Redis 缓存（不改数据库）
- **缓存键**：`upperlower_notification_{upperlower_id}`
- **缓存值**：`true`
- **有效期**：86400 秒（24 小时）
- **检查逻辑**：通知前检查缓存，如果已存在则跳过

### 3. 未使用数据库标记原因
- 避免数据库设计变更
- 利用现有的 Redis/Cache 系统
- 缓存 24 小时足以防止重复（WebSocket 不会因 24 小时后重连就重新发送）
- 如果需要永久记录，可以在其他业务表中记录

## 日志记录

所有操作都会写入日志，便于调试和监控：

```
时间: 通知已发送，管理员ID：{id}，上下分ID：{upperlowerId}
时间: 上下分通知已发送过，ID：{upperlowerId}，跳过重复发送
时间: 发送上下分通知失败，管理员ID：{id}，错误：{error}
时间: 发送上下分通知失败：用户不存在，ID：{userId}
时间: 处理上下分通知异常：{error}
```

日志位置：`runtime/log/`

## 测试步骤

### 测试场景 1：正常上下分申请通知
1. H5 用户发送 WebSocket 消息：`上分100` 或 `下分50`
2. 应该立即看到通知发送日志
3. 检查后台 admin_notification 表中是否生成了通知
4. 通知应该发送给用户的上级（如果 admin_id > 0）和超管（id=1）

### 测试场景 2：防重复通知
1. 同一个上下分申请（upperlower_id）再次尝试发送通知
2. 检查日志中是否出现 "跳过重复发送" 消息
3. 检查数据库中不应该有重复的通知记录

### 测试场景 3：用户无上级
1. 创建一个 admin_id=0（无上级）的用户
2. 该用户发送上下分申请
3. 应该只给超管（id=1）发送通知
4. 检查日志和数据库确认只有一条通知

### 测试场景 4：管理员审核不发送通知
1. 用户发送上下分申请（产生通知）
2. 管理员审核通过或拒绝
3. 检查数据库，不应该产生新的通知

## 相关代码参考

### NotificationAdmin 类
**位置：** [modules/notification/library/NotificationAdmin.php](modules/notification/library/NotificationAdmin.php)

**核心方法：**
```php
public static function send(int $admin_id, string $content): void
```

### User 模型
**位置：** [app/admin/model/User.php](app/admin/model/User.php)

**字段：**
- `admin_id` (int)：用户的上级管理员 ID，默认为 0

### Upperlower 模型
**位置：** [app/common/model/Upperlower.php](app/common/model/Upperlower.php)

**字段：**
- `id` (int)：上下分申请 ID
- `user_id` (int)：用户 ID
- `type` (string)：1=上分，2=下分
- `money` (float)：金额
- `status` (string)：0=待审核，1=已通过，2=已拒绝

## 总结

这次修改完整实现了需求的所有约束条件：
- ✅ 用户发送 WebSocket 消息上下分时生成通知
- ✅ 通知只发送给用户的上级和超管
- ✅ 使用缓存机制防止重复通知
- ✅ 不改动数据库表结构
- ✅ 审核通过/拒绝时不再发送通知
