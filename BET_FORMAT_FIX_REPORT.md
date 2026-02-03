# 投注格式问题分析和修复报告

## 问题描述

用户测试了三种特肖投注格式，遇到如下问题：

1. **鼠,龙,猴/100** → 出现红色感叹号 ❌
2. **鼠,龙,猴各100** → 没有任何回应，消息不被接受 ❌
3. **鼠,龙,猴100** → 出现红色感叹号 ❌

## 根本原因分析

### 问题所在文件
[xhz/app/common/library/BetParser.php](xhz/app/common/library/BetParser.php)

### 具体问题

#### 问题 1：`/` 斜杠分隔符未支持
- **第 188 行原代码**：`if (!preg_match('/[-,，]/u', $zodiacsStr))`
- **问题**：正则表达式只支持 `-`、`,`、`，` 三种分隔符，不支持 `/`
- **结果**：`鼠,龙,猴/100` 中的 `/` 被当作有效字符处理，导致解析失败

#### 问题 2：`array_filter()` 导致索引混乱
- **第 207-210 行原代码**（已修复）：
  ```php
  $zodiacs = array_filter($zodiacs, function($zodiac) {
      $zodiac = trim($zodiac);
      return !empty($zodiac) && isset(self::$zodiacMap[$zodiac]);
  });
  ```
- **问题**：`array_filter()` 保留原键值，导致索引数组变成关联数组，失去数字索引
- **表现**：`鼠,龙,猴各100` 被解析但后续处理失败，没有任何回应

## 修复方案

### 修复 1：支持 `/` 分隔符

**更改位置**：第 188 行
```php
// 修改前
if (!preg_match('/[-,，]/u', $zodiacsStr)) {

// 修改后
if (!preg_match('/[-,，\/]/u', $zodiacsStr)) {
```

**更改位置**：第 215 行
```php
// 修改前
$zodiacs = preg_split('/[-,，]+/u', $zodiacsStr);

// 修改后
$zodiacs = preg_split('/[-,，\/]+/u', $zodiacsStr);
```

### 修复 2：修复数组索引问题

**更改位置**：第 207-213 行
```php
// 修改前
$zodiacs = preg_split('/[-,，]+/u', $zodiacsStr);
$zodiacs = array_filter($zodiacs, function($zodiac) {
    $zodiac = trim($zodiac);
    return !empty($zodiac) && isset(self::$zodiacMap[$zodiac]);
});

// 修改后
$zodiacs = preg_split('/[-,，\/]+/u', $zodiacsStr);
// 先 trim，再过滤，确保有效生肖
$zodiacs = array_map('trim', $zodiacs);
$zodiacs = array_filter($zodiacs, function($zodiac) {
    return !empty($zodiac) && isset(self::$zodiacMap[$zodiac]);
});

// 去重并重新索引
$zodiacs = array_values(array_unique($zodiacs));
```

## 修复验证

测试所有格式后的结果：

| 输入格式 | 玩法类型 | 解析结果 | 状态 |
|---------|---------|---------|------|
| 鼠,龙,猴/100 | six_texiao | ✓ 正确识别3个投注项 | ✅ 修复 |
| 鼠,龙,猴各100 | six_texiao | ✓ 正确识别3个投注项 | ✅ 修复 |
| 鼠,龙,猴100 | six_texiao | ✓ 正确识别3个投注项 | ✅ 修复 |
| 鼠-龙-猴100 | six_texiao | ✓ 正确识别3个投注项 | ✅ 正常 |
| 鼠龙猴虎兔蛇100 | six_liuxiao | ✓ 正确识别六肖格式 | ✅ 正常 |
| 鼠100 | six_texiao | ✓ 正确识别单个生肖 | ✅ 正常 |

## 支持的特肖格式

修复后支持以下特肖投注格式：
- ✓ `鼠-龙-猴100`（短横线分隔符）
- ✓ `鼠,龙,猴100`（逗号分隔符）
- ✓ `鼠，龙，猴100`（中文逗号分隔符）
- ✓ `鼠/龙/猴100`（斜杠分隔符）
- ✓ `鼠,龙/猴100`（混合分隔符）
- ✓ `鼠,龙,猴各100`（带"各"字）
- ✓ `鼠100`（单个生肖）

## 文件修改清单

- [xhz/app/common/library/BetParser.php](xhz/app/common/library/BetParser.php)
  - 第 188 行：添加 `/` 到正则表达式
  - 第 215 行：添加 `/` 到正则分割表达式
  - 第 207-213 行：修复数组索引问题

