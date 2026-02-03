# 代理级别上下分系统改造说明

## 改造概述

将原有的"用户申请上下分，后端审核"模式改为"基于代理级别的直接上下分"模式。

## 四级关系结构

```
总后端（level=0）
  └─ 一级代理（level=1）
      ├─ 二级代理（level=2）
      │   ├─ 三级代理（level=3）
      │   │   └─ 会员
      │   └─ 会员
      └─ 会员
```

## 权限规则

### 总后端（level=0）
- ✅ 只能给一级代理（level=1）上下分
- ❌ 不能直接给会员上下分
- ✅ 可以查看所有代理和会员的账单

### 一级代理（level=1）
- ✅ 能给二级代理（level=2）上下分
- ✅ 能给会员上下分
- ✅ 可以开会员账号
- ✅ 可以开二级代理账号
- ❌ 只能从总后端拿分（不能从其他代理拿分）
- ✅ 可以查看下级代理和会员的账单

### 二级代理（level=2）
- ✅ 能给三级代理（level=3）上下分
- ✅ 能给会员上下分
- ✅ 可以开三级代理账号
- ✅ 可以开会员账号
- ✅ 可以查看下级代理和会员的账单

### 三级代理（level=3）
- ❌ 不能给代理上下分
- ✅ 只能给会员上下分
- ❌ 不能开代理账号
- ✅ 可以开会员账号
- ✅ 可以查看会员的账单

## 修改内容

### 1. 后端控制器修改

#### `app/admin/controller/Upperlower.php`

**新增方法：**
- `getCurrentAdminLevel()`: 获取当前管理员的代理级别
- `getAllSubordinateAdminIds()`: 获取所有下级代理ID（递归）
- `bills()`: 查询账单（包括下级代理和会员的账单）

**修改方法：**
- `directUpper()`: 增加代理级别权限检查，支持给代理或会员上分
  - 参数 `target_type`: 'user'=会员, 'agent'=代理
- `directLower()`: 增加代理级别权限检查，支持给代理或会员下分
  - 参数 `target_type`: 'user'=会员, 'agent'=代理

**权限检查逻辑：**
```php
// 给代理上分
if ($currentLevel === 0) {
    // 总后端只能给一级代理上分
    if ($targetAdmin['level'] != 1) {
        $this->error('您只能给一级代理上分');
    }
} else if ($currentLevel >= 1 && $currentLevel <= 2) {
    // 一级代理能给二级代理上分，二级代理能给三级代理上分
    if ($targetAdmin['parent_id'] != $this->auth->id || $targetLevel != ($currentLevel + 1)) {
        $this->error('您只能给自己的直接下级代理上分');
    }
} else {
    // 三级代理不能给代理上分
    $this->error('三级代理不能给代理上分');
}
```

#### `app/admin/controller/AgentMoney.php`

**修改方法：**
- `addMoney()`: 增加代理级别权限检查
- `subMoney()`: 增加代理级别权限检查

**权限检查逻辑：**
- 总后端只能给一级代理上下分
- 一级代理只能给二级代理上下分
- 二级代理只能给三级代理上下分
- 三级代理不能给代理上下分

### 2. WebSocket处理修改

#### `app/worker/controller/Game.php`

**修改内容：**
- 移除了用户申请上下分的处理逻辑
- 用户发送上下分指令时，返回提示信息："上下分功能已改为由代理直接操作，请联系您的代理进行上下分"

**修改位置：**
- `bet()` 方法中的上下分检查逻辑

### 3. 账单查询功能

**API接口：** `admin/Upperlower/bills`

**参数：**
- `type`: 'all'=全部, 'agent'=代理账单, 'user'=会员账单
- `target_id`: 指定代理或用户ID（可选）
- `page`: 页码
- `limit`: 每页数量

**返回数据：**
```json
{
    "code": 1,
    "data": {
        "agent_bills": [
            {
                "id": 1,
                "admin_id": 2,
                "admin_name": "一级代理",
                "operator_id": 1,
                "operator_name": "总后端",
                "type": 1,
                "type_text": "收入",
                "money": "1000.00",
                "before": "5000.00",
                "after": "6000.00",
                "remark": "上级代理上分",
                "create_time": 1234567890,
                "create_time_text": "2026-01-28 10:00:00"
            }
        ],
        "user_bills": [
            {
                "id": 1,
                "user_id": 10,
                "user_name": "会员A",
                "money": "500.00",
                "before": "1000.00",
                "after": "1500.00",
                "memo": "管理员直接上分：500元",
                "create_time": 1234567890,
                "create_time_text": "2026-01-28 10:00:00"
            }
        ],
        "agent_total": 10,
        "user_total": 20,
        "total": 30
    }
}
```

## 使用说明

### 1. 代理给会员上下分

**上分：**
```javascript
// 前端调用
POST /admin/Upperlower/directUpper
{
    "user_id": 10,
    "money": 1000,
    "target_type": "user"
}
```

**下分：**
```javascript
// 前端调用
POST /admin/Upperlower/directLower
{
    "user_id": 10,
    "money": 500,
    "target_type": "user"
}
```

### 2. 代理给下级代理上下分

**上分：**
```javascript
// 前端调用
POST /admin/Upperlower/directUpper
{
    "user_id": 2,  // 代理ID
    "money": 5000,
    "target_type": "agent"
}
```

**下分：**
```javascript
// 前端调用
POST /admin/Upperlower/directLower
{
    "user_id": 2,  // 代理ID
    "money": 2000,
    "target_type": "agent"
}
```

### 3. 查询账单

**查询所有账单：**
```javascript
GET /admin/Upperlower/bills?type=all&page=1&limit=20
```

**查询指定代理的账单：**
```javascript
GET /admin/Upperlower/bills?type=agent&target_id=2&page=1&limit=20
```

**查询指定会员的账单：**
```javascript
GET /admin/Upperlower/bills?type=user&target_id=10&page=1&limit=20
```

### 4. 代理余额管理

**给代理上分：**
```javascript
POST /admin/AgentMoney/addMoney
{
    "admin_id": 2,
    "money": 5000,
    "remark": "给一级代理上分"
}
```

**给代理下分：**
```javascript
POST /admin/AgentMoney/subMoney
{
    "admin_id": 2,
    "money": 2000,
    "remark": "从一级代理收回"
}
```

## 前端改造建议

### 1. 移除用户申请上下分功能

- 移除前端聊天页面中的"上分"、"下分"按钮
- 移除用户发送"上分1000"、"下分500"等消息的处理逻辑

### 2. 代理后台增加上下分功能

**建议在以下位置添加：**

1. **用户管理页面** (`web/src/views/backend/user/user/index.vue`)
   - 在用户列表的操作列添加"上分"、"下分"按钮
   - 点击后弹出金额输入框

2. **代理管理页面** (`web/src/views/backend/agentmoney/index.vue`)
   - 在代理列表的操作列添加"上分"、"下分"按钮
   - 点击后弹出金额输入框

3. **账单查询页面** (新建 `web/src/views/backend/upperlower/bills.vue`)
   - 显示代理账单和会员账单
   - 支持按类型筛选（全部/代理/会员）
   - 支持查看指定代理或会员的账单

### 3. 前端API调用示例

```typescript
// 给会员上分
import { directUpper } from '/@/api/backend/upperlower'

const handleUserUpper = async (userId: number, amount: number) => {
    try {
        const res = await directUpper({
            user_id: userId,
            money: amount,
            target_type: 'user'
        })
        if (res.code === 1) {
            ElMessage.success('上分成功')
            // 刷新用户列表
        }
    } catch (error) {
        ElMessage.error('上分失败：' + error.message)
    }
}

// 给代理上分
const handleAgentUpper = async (agentId: number, amount: number) => {
    try {
        const res = await directUpper({
            user_id: agentId,
            money: amount,
            target_type: 'agent'
        })
        if (res.code === 1) {
            ElMessage.success('上分成功')
            // 刷新代理列表
        }
    } catch (error) {
        ElMessage.error('上分失败：' + error.message)
    }
}

// 查询账单
import { getBills } from '/@/api/backend/upperlower'

const loadBills = async (type: string = 'all', targetId?: number) => {
    try {
        const res = await getBills({
            type,
            target_id: targetId,
            page: 1,
            limit: 20
        })
        if (res.code === 1) {
            // 显示账单列表
        }
    } catch (error) {
        ElMessage.error('查询失败：' + error.message)
    }
}
```

## 注意事项

1. **一级代理只能从总后端拿分**
   - 系统已通过权限检查确保一级代理只能从总后端（level=0）拿分
   - 一级代理不能从其他一级代理或二级代理拿分

2. **余额检查**
   - 给会员或代理上分时，系统会检查操作者的余额是否足够
   - 余额不足时会返回错误提示

3. **权限验证**
   - 所有上下分操作都会验证权限
   - 只能给自己的直接下级代理或自己旗下的会员上下分

4. **账单记录**
   - 所有上下分操作都会记录到 `admin_money_log`（代理）或 `user_money_log`（会员）表
   - 可以通过账单查询接口查看历史记录

5. **用户申请功能已移除**
   - 用户不能再通过聊天发送"上分"、"下分"指令
   - 所有上下分操作必须由代理在后台执行

## 数据库表结构

### admin_money_log（代理余额变动记录）
- `admin_id`: 代理ID
- `operator_id`: 操作者ID
- `type`: 1=收入, 2=支出
- `money`: 金额
- `before`: 操作前余额
- `after`: 操作后余额
- `remark`: 备注
- `create_time`: 创建时间

### user_money_log（会员余额变动记录）
- `user_id`: 用户ID
- `money`: 金额（正数=增加，负数=扣除）
- `before`: 操作前余额
- `after`: 操作后余额
- `memo`: 备注
- `create_time`: 创建时间

## 测试建议

1. **测试总后端给一级代理上下分**
   - 验证只能给一级代理操作
   - 验证不能给二级、三级代理操作

2. **测试一级代理给二级代理和会员上下分**
   - 验证能给二级代理操作
   - 验证能给会员操作
   - 验证不能给三级代理操作

3. **测试二级代理给三级代理和会员上下分**
   - 验证能给三级代理操作
   - 验证能给会员操作

4. **测试三级代理给会员上下分**
   - 验证能给会员操作
   - 验证不能给代理操作

5. **测试账单查询**
   - 验证能查询下级代理账单
   - 验证能查询会员账单
   - 验证权限控制正确

## 后续优化建议

1. **前端界面优化**
   - 添加批量上下分功能
   - 添加上下分记录导出功能
   - 优化账单查询界面

2. **功能增强**
   - 添加上下分限额设置
   - 添加上下分审批流程（可选）
   - 添加上下分统计报表

3. **性能优化**
   - 账单查询添加缓存
   - 优化递归查询下级代理的性能
