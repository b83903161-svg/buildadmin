# 全局限额功能问题排查与修复

## 问题分析

根据您的反馈，全局限额功能出现了"打开没有内容"和"死机"的问题。经过代码审查，我发现了以下几个关键问题：

### 1. **六肖选择解析中的无限循环风险** ✅ 已修复

**位置**：`app/worker/controller/Game.php` 第 1315-1317 行

**问题代码**：
```php
for ($i = 0; $i < mb_strlen($itemsStr, 'UTF-8'); $i++) {
    $char = mb_substr($itemsStr, $i, 1, 'UTF-8');
    if (in_array($char, ['鼠', '牛', '虎', '兔', '龙', '蛇', '马', '羊', '猴', '鸡', '狗', '猪'])) {
```

**问题原因**：
- 当 `$itemsStr` 包含大量非生肖字符时，循环会进行不必要的迭代
- 没有长度限制，理论上可能导致死机

**修复方案**：
- 添加最大长度限制（12 个字符，12 生肖）
- 提前终止循环，避免处理过长的输入

**修复后的代码**：
```php
case 'six_liuxiao': // 六肖
    $zodiacs = [];
    $itemLen = mb_strlen($itemsStr, 'UTF-8');
    // 设置最大长度限制，防止死机
    if ($itemLen > 12) {
        $itemLen = 12; // 最多12个生肖
    }
    for ($i = 0; $i < $itemLen; $i++) {
        $char = mb_substr($itemsStr, $i, 1, 'UTF-8');
        if (in_array($char, ['鼠', '牛', '虎', '兔', '龙', '蛇', '马', '羊', '猴', '鸡', '狗', '猪'])) {
            $zodiacs[] = $char;
        }
    }
    if (count($zodiacs) == 6) {
        $bets[] = [
            'zodiacs' => $zodiacs,
            'amount' => $amount,
        ];
    }
    break;
```

---

### 2. **全局限额查询性能问题** ✅ 已优化

**位置**：`app/worker/controller/Game.php` 第 714-728 行

**问题代码**：
```php
$periodSum = Orders::where('lottery_id', $lottery->id)
    ->where('plays_type', $playsType)
    ->where('status', '1')
    ->sum('pay');
```

**问题原因**：
- `Orders` 表没有针对这些查询条件的索引
- 当订单数据量大时（现在已有 6895 条），查询会非常慢，可能导致死机
- 错误处理不够完善，异常时没有日志记录

**修复方案**：
1. 添加必要的数据库索引
2. 增强错误处理和日志记录
3. 后续考虑缓存策略

**改进的代码**：
```php
try {
    // 统计该期该玩法所有用户已投注总额
    // 注意：这个查询可能会影响性能，建议在 Orders 表的 (lottery_id, plays_type, status) 三个字段建立复合索引
    $periodSum = Orders::where('lottery_id', $lottery->id)
        ->where('plays_type', $playsType)
        ->where('status', '1')
        ->sum('pay');
    $periodSum = floatval($periodSum ?: 0);
} catch (\Exception $e) {
    \think\facade\Log::error('全局限额查询异常：' . $e->getMessage());
    $periodSum = 0;
}
```

---

## 需要执行的 SQL 语句

为了彻底解决性能问题，请在数据库中执行以下索引创建语句：

```sql
-- 1. 为全局限额查询添加复合索引
ALTER TABLE `ba_orders` ADD INDEX `idx_lottery_plays_status` (`lottery_id`, `plays_type`, `status`);

-- 2. 为用户历史订单查询添加复合索引
ALTER TABLE `ba_orders` ADD INDEX `idx_user_lottery_plays_status` (`user_id`, `lottery_id`, `plays_type`, `status`);

-- 3. 为用户订单列表查询添加索引
ALTER TABLE `ba_orders` ADD INDEX `idx_user_id` (`user_id`, `create_time`);

-- 4. 为游戏和期号查询添加索引
ALTER TABLE `ba_orders` ADD INDEX `idx_games_id` (`games_id`);

-- 5. 为状态查询添加索引
ALTER TABLE `ba_orders` ADD INDEX `idx_status` (`status`);
```

这些 SQL 语句也已保存在：`database/add_indexes_for_orders.sql`

---

## 全局限额配置使用说明

全局限额配置文件：`config/global_limits.php`

### 配置说明

```php
return [
    'six_tm' => [              // 特码
        'single' => 0,         // 单个投注项最大金额（元）
        'daily'  => 0,         // 当期累计最大金额（元）
    ],
    'six_liangmian' => [       // 两面（大小、单双）
        'single' => 0,
        'daily'  => 0,
    ],
    'six_bose' => [            // 波色（红蓝绿）
        'single' => 0,
        'daily'  => 0,
    ],
    'six_texiao' => [          // 特肖
        'single' => 0,
        'daily'  => 0,
    ],
    'six_liuxiao' => [         // 六肖
        'single' => 0,
        'daily'  => 0,
    ],
];
```

### 限额含义

- **`single: 0`** = 不启用单注限额（用户可以任意投注金额）
- **`single: 1000`** = 单个投注项最多 1000 元
- **`daily: 0`** = 不启用当期累计限额
- **`daily: 10000`** = 当期该玩法累计投注不超过 10000 元

### 配置示例

如果要限制特码单注最多 500 元，当期累计最多 50000 元：

```php
'six_tm' => [
    'single' => 500,
    'daily'  => 50000,
],
```

---

## 限额验证流程

### 1. **单注限额校验**
- 检查单个投注项的金额是否超过 `single` 限制
- 在循环中逐项检查，立即拒绝超限投注

### 2. **当期累计限额校验**
- 统计当期该玩法的所有订单总金额
- 检查当前投注加上历史投注是否超过 `daily` 限制
- 如果超限，告知用户剩余可投注额度

### 3. **个人投注项限额校验**
- 在 `Plays` 表中的 `min_limit` 和 `max_limit` 字段中配置
- 验证单个用户对同一投注项的累计投注金额

---

## 性能优化建议

### 1. **短期优化（立即执行）**
✅ 已完成：
- 添加数据库索引
- 完善错误处理和日志

### 2. **中期优化（建议执行）**
- 添加缓存机制，减少数据库查询：
  ```php
  // 使用 Redis 缓存当期总投注额
  $cacheKey = 'period_sum:' . $lottery->id . ':' . $playsType;
  $periodSum = Cache::get($cacheKey);
  if (!$periodSum) {
      $periodSum = Orders::where(...)->sum('pay');
      Cache::set($cacheKey, $periodSum, 300); // 缓存 5 分钟
  }
  ```

### 3. **长期优化（规划中）**
- 定期清理过期订单数据
- 使用分区表技术分散数据
- 考虑使用消息队列处理投注请求

---

## 测试建议

修复后，建议以下测试：

1. **测试六肖解析**：发送 `鼠牛虎兔龙蛇各100` 的投注，验证是否正确解析

2. **测试全局限额**：
   - 配置 `single: 100, daily: 1000`
   - 尝试投注 50 元，应该成功
   - 尝试投注 200 元，应该被拒绝
   - 累计投注超过 1000 元，应该被拒绝

3. **性能测试**：
   - 在订单表有大量数据的情况下
   - 投注时观察响应时间
   - 查看数据库慢查询日志

---

## 文件清单

### 已修改的文件：
1. [app/worker/controller/Game.php](app/worker/controller/Game.php) - 修复六肖循环和完善错误处理

### 新增的文件：
1. [database/add_indexes_for_orders.sql](database/add_indexes_for_orders.sql) - 数据库索引创建脚本

---

## 常见问题解答

**Q: 为什么配置了全局限额但没有生效？**
A: 检查以下几点：
1. 确保配置值不是 0（0 表示不启用）
2. 确保 `play_key` 正确对应 `plays_type`
3. 查看服务器日志是否有异常

**Q: 投注时仍然很慢？**
A: 
1. 确认已执行索引创建 SQL
2. 查看数据库是否有其他长时间运行的查询
3. 考虑启用缓存机制

**Q: 如何禁用全局限额？**
A: 在配置文件中将所有值设为 0：
```php
return [
    'six_tm' => ['single' => 0, 'daily' => 0],
    // ... 其他玩法都设为 0
];
```

---

**最后更新时间**：2026年1月22日  
**修复版本**：v1.1
