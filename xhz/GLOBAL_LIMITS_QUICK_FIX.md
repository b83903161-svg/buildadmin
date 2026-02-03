# 全局限额功能 - 快速修复总结

## 🔧 本次修复内容

### 修复1️⃣：六肖解析循环优化（已完成）
- **文件**：`app/worker/controller/Game.php` 第 1310-1327 行
- **问题**：无限制的字符循环可能导致死机
- **解决**：添加最大长度限制 (12 个字符)

### 修复2️⃣：数据库索引优化（需要执行）
- **文件**：`database/add_indexes_for_orders.sql`
- **问题**：Orders 表没有针对查询条件的索引，大数据量时查询极慢
- **解决**：创建 5 个复合索引加速查询

### 改进3️⃣：错误处理完善（已完成）
- **文件**：`app/worker/controller/Game.php` 第 721-726 行
- **改进**：添加详细的错误日志记录

---

## ⚡ 立即执行的步骤

### 步骤 1：执行数据库索引创建语句
```bash
# 在 MySQL 中执行
mysql -u [username] -p [database_name] < database/add_indexes_for_orders.sql
```

或直接在 MySQL 客户端中执行：
```sql
ALTER TABLE `ba_orders` ADD INDEX `idx_lottery_plays_status` (`lottery_id`, `plays_type`, `status`);
ALTER TABLE `ba_orders` ADD INDEX `idx_user_lottery_plays_status` (`user_id`, `lottery_id`, `plays_type`, `status`);
ALTER TABLE `ba_orders` ADD INDEX `idx_user_id` (`user_id`, `create_time`);
ALTER TABLE `ba_orders` ADD INDEX `idx_games_id` (`games_id`);
ALTER TABLE `ba_orders` ADD INDEX `idx_status` (`status`);
```

### 步骤 2：测试验证
1. 重启 WebSocket 服务
2. 配置测试的限额值（如 single: 100, daily: 1000）
3. 测试投注功能是否正常

---

## 📋 配置文件说明

### 全局限额配置位置
`config/global_limits.php`

### 配置模板
```php
return [
    'six_tm' => [              // 特码（1-49）
        'single' => 1000,      // 单注最多 1000 元
        'daily'  => 50000,     // 当期最多 50000 元
    ],
    'six_liangmian' => [       // 两面（大小、单双）
        'single' => 500,
        'daily'  => 30000,
    ],
    'six_bose' => [            // 波色（红蓝绿）
        'single' => 500,
        'daily'  => 30000,
    ],
    'six_texiao' => [          // 特肖（12 生肖）
        'single' => 200,
        'daily'  => 20000,
    ],
    'six_liuxiao' => [         // 六肖（组合）
        'single' => 100,
        'daily'  => 10000,
    ],
];
```

> **提示**：设为 0 表示不启用该限额

---

## 📊 验证检查清单

- [ ] 已执行数据库索引创建 SQL
- [ ] 已重启 WebSocket 服务（think worker:start）
- [ ] 测试单注限额（超限时被拒）
- [ ] 测试当期累计限额（超限时提示剩余额度）
- [ ] 观察投注响应速度（应该较快）
- [ ] 检查日志文件中没有异常信息

---

## 🐛 如果仍有问题

### 问题：投注仍然很慢
1. 确认已执行所有索引创建 SQL
2. 在数据库中验证索引：
   ```sql
   SHOW INDEX FROM `ba_orders`;
   ```
3. 检查是否有其他长时间运行的查询

### 问题：投注仍然被拒
1. 检查配置值是否正确（不能为 0）
2. 查看日志：`runtime/log/` 目录
3. 检查 play_key 是否与数据库中的 plays_type 匹配

### 问题：数据库执行 SQL 报错
1. 检查表名是否正确（是 `ba_orders` 还是其他）
2. 确保用户有 ALTER TABLE 权限
3. 查看错误信息中的具体原因

---

## 📝 相关文档

- [详细分析报告](./GLOBAL_LIMITS_FIX_REPORT.md)
- [Orders 表结构](./MySQL_b_cc_20251118194410.sql)
- [配置文件](./config/global_limits.php)

---

**最后更新**：2026年1月22日
