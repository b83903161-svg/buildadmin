# 上下分通知修改 - 快速参考

## 🎯 改动概述

**原问题：** 通过/拒绝时发送通知（错误的时机）  
**解决方案：** 用户发送 WebSocket 消息时发送通知（正确的时机）

## 📝 改动清单

### 修改文件 1: `app/admin/controller/Upperlower.php`

#### 删除内容
```php
// 删除这个方法（约 41 行）
private function sendNotification(User $user, string $type, string $money, string $msg = ''): void
{
    // ... 代码 ...
}

// 删除这行（approve 方法中）
$this->sendNotification($user, 'approve', $upperlower->money);

// 删除这行（reject 方法中）
$this->sendNotification($user, 'reject', $upperlower->money, $msg);

// 删除这行导入（第 10 行）
use modules\notification\library\NotificationAdmin;
```

### 修改文件 2: `app/worker/controller/Game.php`

#### 添加内容 1：调用通知方法
```php
// 在 handleUpperlowerRequest 方法中，创建 $upperlower 后添加
$this->sendUpperlowerNotification($userId, $type, $money, $upperlower->id);
```

#### 添加内容 2：新方法（在类末尾）
```php
protected function sendUpperlowerNotification(int $userId, string $type, float $money, int $upperlowerId): void
{
    // 完整代码见下方
}
```

## 🔧 sendUpperlowerNotification 方法完整代码

```php
/**
 * 发送上下分通知给用户的上级和超管
 * @param int $userId 用户ID
 * @param string $type 上下分类型（1=上分，2=下分）
 * @param float $money 金额
 * @param int $upperlowerId 上下分申请ID
 * @return void
 */
protected function sendUpperlowerNotification(int $userId, string $type, float $money, int $upperlowerId): void
{
    try {
        // 检查是否已发送过通知（使用缓存）
        $cacheKey = "upperlower_notification_{$upperlowerId}";
        if (Cache::has($cacheKey)) {
            \think\facade\Log::info("上下分通知已发送过，ID：{$upperlowerId}，跳过重复发送");
            return;
        }

        // 获取用户信息
        $user = \app\admin\model\User::find($userId);
        if (!$user) {
            \think\facade\Log::warning("发送上下分通知失败：用户不存在，ID：{$userId}");
            return;
        }

        $typeText = $type === '1' ? '上分' : '下分';
        $content = "用户 {$user->username}(ID:{$user->id}) 申请{$typeText}，金额：{$money}元";

        // 获取需要发送通知的管理员ID列表
        $adminIds = [];

        // 如果有上级，添加上级ID
        if (!empty($user->admin_id) && $user->admin_id > 0) {
            $adminIds[] = (int)$user->admin_id;
        }

        // 添加超管ID（id=1），避免重复
        if (!in_array(1, $adminIds)) {
            $adminIds[] = 1;
        }

        // 发送通知给指定的管理员
        foreach ($adminIds as $adminId) {
            try {
                \modules\notification\library\NotificationAdmin::send($adminId, $content);
                \think\facade\Log::info("上下分通知已发送，管理员ID：{$adminId}，上下分ID：{$upperlowerId}");
            } catch (\Exception $e) {
                \think\facade\Log::error("发送上下分通知失败，管理员ID：{$adminId}，错误：" . $e->getMessage());
            }
        }

        // 标记通知已发送（缓存24小时）
        Cache::set($cacheKey, true, 86400);

    } catch (\Exception $e) {
        \think\facade\Log::error("处理上下分通知异常：" . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
    }
}
```

## 🧪 测试验证

### 测试 1：基本功能
```
1. H5 用户发送消息：上分100
2. 查看 admin_notification 表
3. 确认：
   - 如果用户 admin_id > 0，有一条通知给上级
   - 总是有一条通知给超管（id=1）
   - 如果上级就是超管，只有一条通知
```

### 测试 2：防重复
```
1. 同一个用户的同一个上下分申请（再次尝试）
2. 检查日志，应该看到"跳过重复发送"
3. 数据库中不应该有重复通知
```

### 测试 3：审核不发通知
```
1. 用户提交上下分申请（产生通知）
2. 管理员审核通过或拒绝
3. 检查数据库和日志
4. 不应该产生新通知（只有用户提交时的通知）
```

## 📊 通知流程图

```
用户发送上下分 WebSocket 消息 (上分 100)
          ↓
   handleUpperlowerRequest()
          ↓
   创建 Upperlower 申请记录 (status=0)
          ↓
   sendUpperlowerNotification()
          ↓
┌─────────┴─────────┐
│                   │
检查缓存            获取用户信息
  ↓                  ↓
未发送过        读取 admin_id
  ↓                  ↓
继续             ┌────┴────┐
  ↓              │          │
获取接收人      > 0         = 0
  ↓              │          │
┌──┬──┐         添加上级  跳过
│  │  │         ID        │
上级 超管                  │
  ↓   ↓                  ↓
┌──┴──┐                 超管
│     │                  │
去重 避免                 │
│两条同  │                 │
│     │                 │
└──┬──┘                 │
   │                   │
   └────────┬──────────┘
            ↓
      发送通知给列表中的每个管理员
            ↓
      设置缓存标记（24小时）
            ↓
      记录日志
            ↓
         完成
```

## 🔍 日志位置

查看日志：`runtime/log/YYYY-MM-DD.log`

### 日志示例
```
2024-01-21 10:30:45 上下分通知已发送，管理员ID：5，上下分ID：1234
2024-01-21 10:30:45 上下分通知已发送，管理员ID：1，上下分ID：1234
```

## ⚙️ 配置修改

### 修改缓存时间
编辑 `app/worker/controller/Game.php`，找到这行：
```php
Cache::set($cacheKey, true, 86400);  // 86400 = 24小时
```

改为需要的秒数，例如：
```php
Cache::set($cacheKey, true, 3600);   // 3600 = 1小时
Cache::set($cacheKey, true, 604800); // 604800 = 7天
```

## 🐛 故障排除

### 问题 1：没有看到通知
```
检查项：
1. 日志中有"已发送"消息吗？
2. 用户的 admin_id 是否正确设置？
3. admin_notification 表是否有数据？
4. 管理员是否有权限看到通知？
```

### 问题 2：收到重复通知
```
检查项：
1. Redis/Cache 是否正常工作？
2. 日志中有"跳过重复发送"消息吗？
3. 是否在 24 小时内多次提交同一申请？
```

### 问题 3：通知发送失败
```
检查项：
1. 数据库连接是否正常？
2. admin_notification 表是否存在？
3. NotificationAdmin::send() 是否抛出异常？
4. 查看日志中的错误信息
```

## 📌 重要提示

- ✅ 不改变任何数据库表结构
- ✅ 只删除了过时的审核通知逻辑
- ✅ 新增了用户申请时的通知逻辑
- ⚠️ 需要 Redis/Cache 正常工作
- ⚠️ 需要 NotificationAdmin 模块可用
- 🔄 WebSocket 服务需要重启生效

## 🚀 部署步骤

```bash
# 1. 备份原文件（可选）
cp app/admin/controller/Upperlower.php app/admin/controller/Upperlower.php.bak
cp app/worker/controller/Game.php app/worker/controller/Game.php.bak

# 2. 应用代码改动（已完成）

# 3. 清理缓存（可选）
php think cache:clear

# 4. 重启 WebSocket 服务
php think worker ws restart

# 5. 验证
# - 查看日志
# - 手动测试上下分功能
# - 检查管理员后台的通知
```

## 📚 参考文档

- 通知模块：`modules/notification/library/NotificationAdmin.php`
- 用户模型：`app/admin/model/User.php`
- 上下分模型：`app/common/model/Upperlower.php`
- 完整说明：`UPPERLOWER_FIX_SUMMARY.md`
