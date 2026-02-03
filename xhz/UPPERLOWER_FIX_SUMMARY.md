# 上下分通知功能修改总结

## 问题分析

**原问题：**
- 现有实现在管理员通过/拒绝申请时发送通知（错误的时机）
- 应该在用户发送 WebSocket 消息申请上下分时立即发送通知（正确的时机）

## 解决方案

### 核心改动：两个文件，三个关键改动

#### 文件 1：`app/admin/controller/Upperlower.php`
**改动：删除后台审核通知逻辑**

1. ❌ 删除 `sendNotification()` 私有方法（原 41-68 行）
2. ❌ 删除 `approve()` 中的通知调用（原 220 行）
3. ❌ 删除 `reject()` 中的通知调用（原 269 行）
4. ❌ 删除导入：`use modules\notification\library\NotificationAdmin;`

**结果：** 管理员审核通过或拒绝时不再发送通知

---

#### 文件 2：`app/worker/controller/Game.php`
**改动：在 WebSocket 消息处理中添加通知逻辑**

##### 改动 1：调用通知方法（1859 行左右）
```php
// 创建上下分申请记录后立即添加：
$this->sendUpperlowerNotification($userId, $type, $money, $upperlower->id);
```

##### 改动 2：新增 sendUpperlowerNotification() 方法
在文件末尾添加完整的通知处理方法（约 60 行代码）

**核心逻辑：**
```
1. 检查缓存（防重复）
   ├─ 如果已通知过 → 返回
   └─ 继续处理

2. 获取用户信息
   └─ 读取 user.admin_id（上级管理员ID）

3. 确定通知接收人
   ├─ 用户有上级？→ 添加上级ID
   └─ 总是添加超管ID（id=1）
   └─ 去重（避免重复通知）

4. 发送通知
   └─ 为每个接收人调用 NotificationAdmin::send()

5. 标记已通知
   └─ 缓存 upperlower_notification_{id} = true（24小时）
```

## 通知约束条件实现详解

### 约束 1：通知接收人（不改表）
```
当用户申请上下分时：
  └─ 获取 user.admin_id
     ├─ 如果 > 0 → 通知给上级
     └─ 总是通知给超管（id=1）
  └─ 避免重复（if !in_array(1, $adminIds)）
```

### 约束 2：防重复通知（使用缓存）
```
缓存键：   "upperlower_notification_{upperlower_id}"
缓存值：   true
过期时间： 86400 秒（24小时）

流程：
  1. 发送前检查：Cache::has($cacheKey)
  2. 如果存在 → 跳过（日志记录）
  3. 发送成功 → 设置缓存：Cache::set($cacheKey, true, 86400)
```

**为什么使用缓存而不改数据库？**
- ✅ 不改动表结构，风险低
- ✅ Redis 性能好，查询快
- ✅ 24 小时防重复足够（正常用户不会24小时内重连同一个上下分申请）
- ✅ 代码简洁，易维护

## 文件修改对比

### app/admin/controller/Upperlower.php
```
删除行数：
  - 第 1-10 行附近：删除 NotificationAdmin 导入
  - 第 40-68 行：删除 sendNotification() 方法
  - 第 220 行：删除 $this->sendNotification($user, 'approve', ...) 调用
  - 第 269 行：删除 $this->sendNotification($user, 'reject', ...) 调用

保留内容：
  ✓ index() 方法 - 列表查询
  ✓ select() 方法 - 选择器
  ✓ approve() 方法 - 审核通过（不发通知）
  ✓ reject() 方法  - 审核拒绝（不发通知）
```

### app/worker/controller/Game.php
```
新增行数：
  - 第 1859 行：添加 sendUpperlowerNotification() 调用
  - 第 2010-2069 行：新增 sendUpperlowerNotification() 完整方法

保留内容：
  ✓ handleUpperlowerRequest() 方法逻辑完全保留
  ✓ 只在创建申请后添加了通知调用
```

## 代码示例

### 用户端（WebSocket）
```javascript
// 用户发送上下分消息
ws.send(JSON.stringify({
    pathInfo: 'worker/Game/message',
    message: '上分100'  // 或 '下分50'
}));

// 后端接收后立即执行通知逻辑
// 1. 创建 Upperlower 申请记录
// 2. 调用 sendUpperlowerNotification()
// 3. 通知已发送给用户的上级和超管
```

### 通知内容格式
```
"用户 zhangsan(ID:123) 申请上分，金额：100元"
"用户 lisi(ID:456) 申请下分，金额：50元"
```

### 通知去向
```
假设用户 zhangsan 的信息：
  - id: 123
  - admin_id: 5（上级是ID为5的管理员）

则通知会发送给：
  ✓ admin_id=5 的管理员（上级）
  ✓ admin_id=1 的管理员（超管）
  （如果上级就是超管，则只发一条）
```

## 日志验证

启动后可以查看日志确认功能运行：

### 成功场景
```
[日期 时间] 上下分通知已发送，管理员ID：5，上下分ID：1234
[日期 时间] 上下分通知已发送，管理员ID：1，上下分ID：1234
```

### 重复请求场景
```
[日期 时间] 上下分通知已发送过，ID：1234，跳过重复发送
```

### 异常场景
```
[日期 时间] 发送上下分通知失败，管理员ID：5，错误：xxx
[日期 时间] 发送上下分通知失败：用户不存在，ID：123
```

日志路径：`runtime/log/YYYY-MM-DD.log`

## 测试检查清单

- [ ] 用户发送 WebSocket 上下分消息
  - [ ] 检查 admin_notification 表生成了通知
  - [ ] 检查日志 "已发送" 信息
  - [ ] 确认通知发送给了正确的管理员

- [ ] 重复发送相同上下分申请
  - [ ] 检查日志 "跳过重复发送"
  - [ ] 确认数据库中没有重复通知

- [ ] 用户无上级（admin_id=0）
  - [ ] 确认只通知了超管（id=1）
  - [ ] 检查日志中只有一条发送记录

- [ ] 管理员审核（通过/拒绝）
  - [ ] 确认不产生新通知
  - [ ] 检查日志中没有新的 "已发送" 记录

- [ ] 管理员后台手动发送通知
  - [ ] 确认 /admin/notification_admin/send 功能正常
  - [ ] 确认可以给指定管理员发送通知

## 完整的修改文件列表

| 文件 | 操作 | 行数变化 |
|-----|------|--------|
| app/admin/controller/Upperlower.php | 删除通知代码 | -70 行 |
| app/worker/controller/Game.php | 添加通知逻辑 | +65 行 |

**总体改动：** -5 行代码（删除比添加多）

## 相关文档

- 发送通知示例：[admin/notification_admin/send](app/admin/controller/notification_admin/Send.php)
- 用户模型：[app/admin/model/User.php](app/admin/model/User.php)（包含 admin_id 字段）
- 通知模块：[modules/notification/library/NotificationAdmin.php](modules/notification/library/NotificationAdmin.php)
- 上下分模型：[app/common/model/Upperlower.php](app/common/model/Upperlower.php)

## 回滚步骤（如需）

如果需要回滚此改动：

1. 恢复 Upperlower.php：重新添加 sendNotification() 方法和调用
2. 恢复 Game.php：删除 sendUpperlowerNotification() 调用和方法
3. 重启 PHP 和 WebSocket 服务

## 常见问题

**Q: 为什么用缓存而不改数据库？**
A: 缓存足够防重复，避免表结构变更风险，代码简洁。

**Q: 24小时缓存是否足够？**
A: 足够。正常用户不会因为 24 小时后重连就重新发送同一个申请。

**Q: 如果 Redis 不可用会怎样？**
A: 缓存检查失败会记录日志，通知仍会发送，可能会重复，但系统不会崩溃。

**Q: 如何修改缓存时间？**
A: 修改 Game.php 第 2062 行的 `86400` 为需要的秒数。

**Q: 可以同时通知多个上级吗？**
A: 当前只通知直接上级 + 超管。如需通知多级，需要修改 sendUpperlowerNotification() 方法的逻辑。
