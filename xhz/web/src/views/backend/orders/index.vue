<template>
    <div class="default-main ba-table-box">
        <!-- 日期选择器和统计信息 -->
        <el-card shadow="never" class="filter-card">
            <el-row :gutter="20" align="middle">
                <el-col :span="6">
                    <el-date-picker
                        v-model="dateRange"
                        type="daterange"
                        range-separator="至"
                        start-placeholder="开始日期"
                        end-placeholder="结束日期"
                        value-format="YYYY-MM-DD"
                        @change="loadData"
                        style="width: 100%"
                    />
                </el-col>
                <el-col :span="18">
                    <div class="statistics-info">
                        <div class="stat-item">
                            <span class="label">代理上下分总额：</span>
                            <span class="value agent-total" :class="{ positive: agentStats.totalAmount > 0, negative: agentStats.totalAmount < 0 }">
                                ¥{{ agentStats.totalAmount.toFixed(2) }}
                            </span>
                        </div>
                        <div class="stat-item">
                            <span class="label">会员投注总额：</span>
                            <span class="value order-total">¥{{ orderStats.totalAmount.toFixed(2) }}</span>
                        </div>
                        <div class="stat-item">
                            <span class="label">会员中奖总额：</span>
                            <span class="value win-total">¥{{ orderStats.winAmount.toFixed(2) }}</span>
                        </div>
                        <div class="stat-item">
                            <span class="label">总余额：</span>
                            <span class="value balance-total">¥{{ totalBalance.toFixed(2) }}</span>
                        </div>
                    </div>
                </el-col>
            </el-row>
        </el-card>

        <!-- 代理上下分明细 -->
        <el-card shadow="never" class="table-card" style="margin-top: 15px;">
            <template #header>
                <div class="card-header">
                    <span class="card-title">代理上下分明细</span>
                    <el-button type="primary" size="small" @click="loadAgentBills">
                        <Icon name="el-icon-Refresh" />
                        刷新
                    </el-button>
                </div>
            </template>
            <el-table
                :data="agentBills"
                v-loading="agentLoading"
                stripe
                border
                style="width: 100%"
            >
                <el-table-column prop="id" label="ID" width="70" align="center" />
                <el-table-column prop="admin_name" label="代理" width="150" />
                <el-table-column prop="operator_name" label="操作人" width="150" />
                <el-table-column prop="type_text" label="类型" width="100" align="center">
                    <template #default="{ row }">
                        <el-tag :type="row.type == 1 ? 'success' : 'warning'" size="small">
                            {{ row.type_text }}
                        </el-tag>
                    </template>
                </el-table-column>
                <el-table-column prop="money" label="金额" width="120" align="right">
                    <template #default="{ row }">
                        <span :style="{ color: row.type == 1 ? '#67c23a' : '#f56c6c', fontWeight: 'bold' }">
                            {{ row.type == 1 ? '+' : '-' }}¥{{ row.money }}
                        </span>
                    </template>
                </el-table-column>
                <el-table-column prop="before" label="操作前余额" width="120" align="right" />
                <el-table-column prop="after" label="操作后余额" width="120" align="right" />
                <el-table-column prop="remark" label="备注" min-width="150" show-overflow-tooltip />
                <el-table-column prop="create_time_text" label="操作时间" width="160" />
            </el-table>
            <div class="table-pagination" v-if="agentTotal > 0">
                <el-pagination
                    v-model:current-page="agentPage"
                    v-model:page-size="agentPageSize"
                    :page-sizes="[10, 20, 50, 100]"
                    :total="agentTotal"
                    layout="total, sizes, prev, pager, next, jumper"
                    @size-change="loadAgentBills"
                    @current-change="loadAgentBills"
                />
        </div>
        </el-card>

        <!-- 会员投注明细 -->
        <el-card shadow="never" class="table-card" style="margin-top: 15px;">
            <template #header>
                <div class="card-header">
                    <span class="card-title">会员投注明细</span>
                    <el-button type="primary" size="small" @click="loadOrders">
                        <Icon name="el-icon-Refresh" />
                        刷新
                    </el-button>
                </div>
            </template>
            
            <!-- 投注统计卡片 -->
            <el-card shadow="never" class="stats-card" v-if="orderStats.detailStats && (orderStats.detailStats.today.total > 0 || orderStats.detailStats.currentIssue.total > 0)">
                <div class="stats-title">📊 投注统计</div>
                <el-row :gutter="20">
                    <!-- 今天统计 -->
                    <el-col :span="12">
                        <div class="stats-section">
                            <div class="stats-section-title">今天统计</div>
                            <div class="stats-grid">
                                <div class="stat-item">
                                    <div class="stat-label">特码</div>
                                    <div class="stat-value">¥{{ orderStats.detailStats.today.six_tm.toFixed(2) }}</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-label">特肖</div>
                                    <div class="stat-value">¥{{ orderStats.detailStats.today.six_texiao.toFixed(2) }}</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-label">六肖</div>
                                    <div class="stat-value">¥{{ orderStats.detailStats.today.six_liuxiao.toFixed(2) }}</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-label">双面（大小单双）</div>
                                    <div class="stat-value">¥{{ orderStats.detailStats.today.six_liangmian.toFixed(2) }}</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-label">波色</div>
                                    <div class="stat-value">¥{{ orderStats.detailStats.today.six_bose.toFixed(2) }}</div>
                                </div>
                                <div class="stat-item total">
                                    <div class="stat-label">今天总计</div>
                                    <div class="stat-value">¥{{ orderStats.detailStats.today.total.toFixed(2) }}</div>
                                </div>
                            </div>
                        </div>
                    </el-col>
                    
                    <!-- 本期统计 -->
                    <el-col :span="12">
                        <div class="stats-section">
                            <div class="stats-section-title">本期统计（{{ currentIssue || '--' }}）</div>
                            <div class="stats-grid">
                                <div class="stat-item">
                                    <div class="stat-label">特码</div>
                                    <div class="stat-value">¥{{ orderStats.detailStats.currentIssue.six_tm.toFixed(2) }}</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-label">特肖</div>
                                    <div class="stat-value">¥{{ orderStats.detailStats.currentIssue.six_texiao.toFixed(2) }}</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-label">六肖</div>
                                    <div class="stat-value">¥{{ orderStats.detailStats.currentIssue.six_liuxiao.toFixed(2) }}</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-label">双面（大小单双）</div>
                                    <div class="stat-value">¥{{ orderStats.detailStats.currentIssue.six_liangmian.toFixed(2) }}</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-label">波色</div>
                                    <div class="stat-value">¥{{ orderStats.detailStats.currentIssue.six_bose.toFixed(2) }}</div>
                                </div>
                                <div class="stat-item total">
                                    <div class="stat-label">本期总计</div>
                                    <div class="stat-value">¥{{ orderStats.detailStats.currentIssue.total.toFixed(2) }}</div>
                                </div>
                            </div>
                        </div>
                    </el-col>
                </el-row>
            </el-card>
            <el-table
                :data="orders"
                v-loading="orderLoading"
                stripe
                border
                style="width: 100%"
            >
                <el-table-column prop="id" label="ID" width="70" align="center" />
                <el-table-column prop="user.username" label="用户名" width="120" />
                <el-table-column prop="user.nickname" label="昵称" width="120" />
                <el-table-column prop="games.name" label="游戏" width="100" />
                <el-table-column prop="lottery.issue" label="期号" width="120" />
                <el-table-column prop="content" label="投注内容" min-width="150" show-overflow-tooltip />
                <el-table-column prop="pay" label="投注金额" width="120" align="right">
                    <template #default="{ row }">
                        <span style="color: #f56c6c; font-weight: bold;">¥{{ (parseFloat(row.pay || 0) / 100).toFixed(2) }}</span>
                    </template>
                </el-table-column>
                <el-table-column prop="odds" label="赔率" width="100" align="center" />
                <el-table-column prop="result" label="中奖金额" width="120" align="right">
                    <template #default="{ row }">
                        <span v-if="row.result > 0" style="color: #67c23a; font-weight: bold;">
                            +¥{{ (parseFloat(row.result || 0) / 100).toFixed(2) }}
                        </span>
                        <span v-else style="color: #909399;">-</span>
                    </template>
                </el-table-column>
                <el-table-column prop="status" label="状态" width="100" align="center">
                    <template #default="{ row }">
                        <el-tag :type="getStatusTagType(row.status)" size="small">
                            {{ getStatusText(row.status) }}
                        </el-tag>
                    </template>
                </el-table-column>
                <el-table-column prop="create_time" label="投注时间" width="160" align="center">
                    <template #default="{ row }">
                        {{ formatDateTime(row.create_time) }}
                    </template>
                </el-table-column>
            </el-table>
            <div class="table-pagination" v-if="orderTotal > 0">
                <el-pagination
                    v-model:current-page="orderPage"
                    v-model:page-size="orderPageSize"
                    :page-sizes="[10, 20, 50, 100]"
                    :total="orderTotal"
                    layout="total, sizes, prev, pager, next, jumper"
                    @size-change="loadOrders"
                    @current-change="loadOrders"
                />
            </div>
        </el-card>
    </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import createAxios from '/@/utils/axios'
import { useAdminInfo } from '/@/stores/adminInfo'
import Icon from '/@/components/icon/index.vue'

defineOptions({
    name: 'orders',
})

const adminInfo = useAdminInfo()

// 创建 axios 实例包装（createAxios 需要传入配置，所以创建一个包装对象）
const axiosInstance: any = {
    get: async (url: string, config?: any) => {
        return await createAxios({
            url,
            method: 'get',
            ...(config || {}),
        }, {
            showErrorMessage: true,
            showCodeMessage: true,
        })
    },
    post: async (url: string, data?: any, config?: any) => {
        return await createAxios({
            url,
            method: 'post',
            data,
            ...(config || {}),
        }, {
            showErrorMessage: true,
            showCodeMessage: true,
        })
    },
}

// 日期范围
const dateRange = ref<[string, string] | null>(null)

// 代理上下分相关
const agentBills = ref<any[]>([])
const agentLoading = ref(false)
const agentTotal = ref(0)
const agentPage = ref(1)
const agentPageSize = ref(20)
const agentStats = ref({
    totalAmount: 0, // 总额（收入-支出）
})

// 会员投注相关
const orders = ref<any[]>([])
const orderLoading = ref(false)
const orderTotal = ref(0)
const orderPage = ref(1)
const orderPageSize = ref(20)
const orderStats = ref({
    totalAmount: 0, // 投注总额
    winAmount: 0,   // 中奖总额
    detailStats: null as {
        today: {
            six_tm: number
            six_texiao: number
            six_liuxiao: number
            six_liangmian: number
            six_bose: number
            total: number
        }
        currentIssue: {
            six_tm: number
            six_texiao: number
            six_liuxiao: number
            six_liangmian: number
            six_bose: number
            total: number
        }
    } | null,
})

// 当前期号
const currentIssue = ref<string>('')

// 总余额（代理上下分净额 + 会员投注净额）
// 代理上下分净额 = 收入 - 支出
// 会员投注净额 = 中奖金额 - 投注金额
const totalBalance = computed(() => {
    const agentNet = agentStats.value.totalAmount // 代理上下分净额（已计算：收入-支出）
    const orderNet = orderStats.value.winAmount - orderStats.value.totalAmount // 会员投注净额（中奖-投注）
    return agentNet + orderNet
})

// 加载代理上下分明细
const loadAgentBills = async () => {
    agentLoading.value = true
    try {
        const params: any = {
            type: 'agent',
            page: agentPage.value,
            limit: agentPageSize.value,
        }
        
        // 添加日期筛选
        if (dateRange.value && dateRange.value[0] && dateRange.value[1]) {
            params.start_date = dateRange.value[0]
            params.end_date = dateRange.value[1]
        }
        
        const res = await axiosInstance.get('/admin/Upperlower/bills', { params })
        // createAxios 默认开启 reductDataFormat，返回的是 response.data
        if (res.code === 1) {
            agentBills.value = res.data.agent_bills || []
            agentTotal.value = res.data.agent_total || 0
            
            // 计算总额
            let total = 0
            agentBills.value.forEach((bill: any) => {
                const amount = parseFloat(bill.money || 0)
                if (bill.type == 1) {
                    total += amount // 收入
                } else {
                    total -= amount // 支出
                }
            })
            agentStats.value.totalAmount = total
        } else {
            ElMessage.error(res.msg || '加载失败')
        }
    } catch (e: any) {
        ElMessage.error(e.message || e.msg || '请求失败')
    } finally {
        agentLoading.value = false
    }
}

// 加载会员投注明细
const loadOrders = async () => {
    orderLoading.value = true
    try {
        const params: any = {
            page: orderPage.value,
            limit: orderPageSize.value,
        }
        
        // 添加日期筛选
        if (dateRange.value && dateRange.value[0] && dateRange.value[1]) {
            params['filter[create_time][0]'] = 'RANGE'
            params['filter[create_time][1]'] = `${dateRange.value[0]} 00:00:00,${dateRange.value[1]} 23:59:59`
        }
        
        const res = await axiosInstance.get('/admin/Orders/index', { params })
        // createAxios 默认开启 reductDataFormat，返回的是 response.data
        if (res.code === 1) {
            orders.value = res.data.list || []
            orderTotal.value = res.data.total || 0
            
            // 计算统计
            let totalAmount = 0
            let winAmount = 0
            
            // 初始化详细统计
            const todayStats = {
                six_tm: 0,
                six_texiao: 0,
                six_liuxiao: 0,
                six_liangmian: 0,
                six_bose: 0,
                total: 0,
            }
            
            const currentIssueStats = {
                six_tm: 0,
                six_texiao: 0,
                six_liuxiao: 0,
                six_liangmian: 0,
                six_bose: 0,
                total: 0,
            }
            
            // 获取今天的日期（YYYY-MM-DD）
            const today = new Date()
            const todayStr = today.toISOString().split('T')[0]
            
            // 获取当前期号（从订单中找最新的期号，或者从所有订单中找）
            // 先尝试从当前页订单中获取
            let latestIssue = ''
            if (orders.value.length > 0) {
                // 按期号排序，找最新的
                const sortedOrders = [...orders.value].sort((a: any, b: any) => {
                    const issueA = a.lottery?.issue || ''
                    const issueB = b.lottery?.issue || ''
                    return issueB.localeCompare(issueA)
                })
                latestIssue = sortedOrders[0]?.lottery?.issue || ''
            }
            currentIssue.value = latestIssue || '--'
            
            orders.value.forEach((order: any) => {
                const pay = parseFloat(order.pay || 0) / 100
                const result = parseFloat(order.result || 0) / 100
                totalAmount += pay
                if (result > 0) {
                    winAmount += result
                }
                
                // 获取玩法类型
                const playType = order.plays_type || ''
                
                // 判断是否是今天的订单
                const orderDate = order.create_time ? new Date(typeof order.create_time === 'string' ? parseInt(order.create_time) : order.create_time).toISOString().split('T')[0] : ''
                const isToday = orderDate === todayStr
                
                // 判断是否是当前期号
                const isCurrentIssue = order.lottery?.issue === latestIssue
                
                // 统计今天的数据
                if (isToday) {
                    switch (playType) {
                        case 'six_tm':
                            todayStats.six_tm += pay
                            break
                        case 'six_texiao':
                            todayStats.six_texiao += pay
                            break
                        case 'six_liuxiao':
                            todayStats.six_liuxiao += pay
                            break
                        case 'six_liangmian':
                            todayStats.six_liangmian += pay
                            break
                        case 'six_bose':
                            todayStats.six_bose += pay
                            break
                    }
                    todayStats.total += pay
                }
                
                // 统计当前期号的数据
                if (isCurrentIssue) {
                    switch (playType) {
                        case 'six_tm':
                            currentIssueStats.six_tm += pay
                            break
                        case 'six_texiao':
                            currentIssueStats.six_texiao += pay
                            break
                        case 'six_liuxiao':
                            currentIssueStats.six_liuxiao += pay
                            break
                        case 'six_liangmian':
                            currentIssueStats.six_liangmian += pay
                            break
                        case 'six_bose':
                            currentIssueStats.six_bose += pay
                            break
                    }
                    currentIssueStats.total += pay
                }
            })
            
            orderStats.value.totalAmount = totalAmount
            orderStats.value.winAmount = winAmount
            orderStats.value.detailStats = {
                today: todayStats,
                currentIssue: currentIssueStats,
            }
        } else {
            ElMessage.error(res.msg || '加载失败')
            // 初始化空统计
            orderStats.value.detailStats = {
                today: {
                    six_tm: 0,
                    six_texiao: 0,
                    six_liuxiao: 0,
                    six_liangmian: 0,
                    six_bose: 0,
                    total: 0,
                },
                currentIssue: {
                    six_tm: 0,
                    six_texiao: 0,
                    six_liuxiao: 0,
                    six_liangmian: 0,
                    six_bose: 0,
                    total: 0,
                },
            }
        }
    } catch (e: any) {
        ElMessage.error(e.message || e.msg || '请求失败')
        // 初始化空统计
        orderStats.value.detailStats = {
            today: {
                six_tm: 0,
                six_texiao: 0,
                six_liuxiao: 0,
                six_liangmian: 0,
                six_bose: 0,
                total: 0,
            },
            currentIssue: {
                six_tm: 0,
                six_texiao: 0,
                six_liuxiao: 0,
                six_liangmian: 0,
                six_bose: 0,
                total: 0,
            },
        }
    } finally {
        orderLoading.value = false
    }
}

// 加载所有数据
const loadData = () => {
    loadAgentBills()
    loadOrders()
}

// 格式化日期时间
const formatDateTime = (timestamp: any) => {
    if (!timestamp) return '-'
    const date = new Date(typeof timestamp === 'string' ? parseInt(timestamp) : timestamp)
    return date.toLocaleString('zh-CN', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    })
}

// 获取状态标签类型
const getStatusTagType = (status: string | number) => {
    const statusMap: Record<string | number, string> = {
        '1': 'info',     // 待开奖
        '2': 'success',  // 已中奖
        '3': 'danger',   // 未中奖
        '4': 'warning',  // 已撤销
        '5': 'info',     // 待结算
        '6': 'success',  // 已结算
    }
    return statusMap[status] || 'info'
}

// 获取状态文本
const getStatusText = (status: string | number) => {
    const statusMap: Record<string | number, string> = {
        '1': '待开奖',
        '2': '已中奖',
        '3': '未中奖',
        '4': '已撤销',
        '5': '待结算',
        '6': '已结算',
    }
    return statusMap[status] || '未知'
}

onMounted(() => {
    // 默认选择今天
    const today = new Date()
    const todayStr = today.toISOString().split('T')[0]
    dateRange.value = [todayStr, todayStr]
    loadData()
})
</script>

<style scoped lang="scss">
.filter-card {
    margin-bottom: 15px;
    
    .statistics-info {
        display: flex;
        gap: 30px;
        align-items: center;
        flex-wrap: wrap;
        
        .stat-item {
            display: flex;
            align-items: center;
            gap: 8px;
            
            .label {
                font-size: 14px;
                color: #606266;
            }
            
            .value {
                font-size: 16px;
                font-weight: bold;
                
                &.agent-total {
                    color: #409eff;
                    
                    &.positive {
                        color: #67c23a;
                    }
                    
                    &.negative {
                        color: #f56c6c;
                    }
                }
                
                &.order-total {
                    color: #f56c6c;
                }
                
                &.win-total {
                    color: #67c23a;
                }
                
                &.balance-total {
                    color: #409eff;
                    font-size: 18px;
                }
            }
        }
    }
}

.table-card {
    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        
        .card-title {
            font-size: 16px;
            font-weight: bold;
            color: #303133;
        }
    }
}

.table-pagination {
    margin-top: 20px;
    display: flex;
    justify-content: flex-end;
}

.stats-card {
    margin-bottom: 20px;
    background: linear-gradient(135deg, #f5f7fa 0%, #ffffff 100%);
    border: 1px solid #e4e7ed;
    
    .stats-title {
        font-size: 16px;
        font-weight: bold;
        color: #303133;
        margin-bottom: 15px;
        padding-bottom: 10px;
        border-bottom: 2px solid #409eff;
    }
    
    .stats-section {
        padding: 15px;
        background: #ffffff;
        border-radius: 8px;
        border: 1px solid #e4e7ed;
        
        .stats-section-title {
            font-size: 14px;
            font-weight: 600;
            color: #606266;
            margin-bottom: 15px;
            padding-bottom: 8px;
            border-bottom: 1px solid #e4e7ed;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            
            .stat-item {
                padding: 12px;
                background: #f5f7fa;
                border-radius: 6px;
                border-left: 3px solid #409eff;
                
                &.total {
                    grid-column: 1 / -1;
                    background: linear-gradient(135deg, #409eff 0%, #67c23a 100%);
                    color: white;
                    border-left: none;
                    
                    .stat-label,
                    .stat-value {
                        color: white;
                    }
                }
                
                .stat-label {
                    font-size: 12px;
                    color: #909399;
                    margin-bottom: 5px;
                }
                
                .stat-value {
                    font-size: 18px;
                    font-weight: bold;
                    color: #303133;
                }
            }
        }
    }
}
</style>
