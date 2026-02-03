<template>
    <el-card shadow="never" class="quick-actions-card">
        <template #header>
            <span>期号管理</span>
        </template>
        <div class="quick-actions-content">
            <!-- 建立新期号 -->
            <div class="action-item">
                <div class="action-label">建立新期号</div>
                <el-select
                    v-model="quickActionForm.gamesId"
                    placeholder="选择游戏"
                    style="width: 200px"
                    clearable
                    filterable
                    @change="onGamesIdChange"
                >
                    <el-option
                        v-for="game in gamesList"
                        :key="game.id"
                        :label="game.name"
                        :value="game.id"
                    />
                </el-select>
                <el-input
                    v-model="quickActionForm.issue"
                    placeholder="期号（自动生成）"
                    style="width: 200px; margin-left: 10px"
                    readonly
                    :disabled="!quickActionForm.gamesId"
                >
                    <template #prepend>
                        <span style="font-size: 12px; color: #999">预计期号</span>
                    </template>
                </el-input>
                <el-button
                    type="primary"
                    @click="handleOpenNewIssue"
                    :loading="openNewIssueLoading"
                    :disabled="!quickActionForm.gamesId"
                    style="margin-left: 10px"
                >
                    建立新期号
                </el-button>
            </div>

            <!-- 封盘操作 -->
            <div class="action-item" style="margin-top: 20px">
                <div class="action-label">封盘操作</div>
                <el-select
                    v-model="closeBettingForm.lotteryId"
                    placeholder="选择期号"
                    style="width: 200px"
                    clearable
                    filterable
                    @change="onLotteryIdChange"
                >
                    <el-option
                        v-for="lottery in activeLotteries"
                        :key="lottery.id"
                        :label="`${lottery.issue} (${getStatusText(lottery.status)})`"
                        :value="lottery.id"
                    />
                </el-select>
                <el-input-number
                    v-model="closeBettingForm.delay"
                    :min="0"
                    :max="3600"
                    placeholder="延迟秒数"
                    style="width: 150px; margin-left: 10px"
                />
                <span style="margin-left: 5px; color: #666">秒后封盘（0=立即封盘）</span>
                <el-button
                    type="warning"
                    @click="handleCloseBetting"
                    :loading="closeBettingLoading"
                    :disabled="!closeBettingForm.lotteryId"
                    style="margin-left: 10px"
                >
                    封盘
                </el-button>
            </div>

            <!-- 本期订单统计 -->
            <div class="action-item" style="margin-top: 20px" v-if="currentLotteryId">
                <div class="action-label">本期订单统计</div>
                <div class="order-stats-container">
                    <div class="stat-header">
                        <span class="stat-issue-label">期号：</span>
                        <span class="stat-issue-value">{{ currentLotteryIssue }}</span>
                    </div>
                    <div class="stat-items">
                        <div class="stat-item">
                            <span class="stat-label">订单数：</span>
                            <span class="stat-value">{{ orderStats.order_count }}</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">订单金额：</span>
                            <span class="stat-value amount">¥{{ orderStats.order_amount }}</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">赢取金额：</span>
                            <span class="stat-value win">¥{{ orderStats.win_amount }}</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">亏损金额：</span>
                            <span class="stat-value lose">¥{{ orderStats.lose_amount }}</span>
                        </div>
                        <el-button
                            type="primary"
                            size="small"
                            @click="refreshOrderStats"
                            :loading="statsLoading"
                            style="margin-left: 10px"
                        >
                            刷新
                        </el-button>
                    </div>
                    <!-- WebSocket 连接状态提示 -->
                    <div v-if="currentLotteryId" style="margin-top: 10px; padding-top: 10px; border-top: 1px solid #eee">
                        <el-tag v-if="wsConnected" type="success" size="small">
                            <el-icon style="margin-right: 4px"><Check /></el-icon>
                            WebSocket 已连接
                        </el-tag>
                        <el-tag v-else type="warning" size="small" style="margin-right: 10px">
                            <el-icon style="margin-right: 4px"><Warning /></el-icon>
                            WebSocket 未连接
                        </el-tag>
                        <el-button
                            v-if="!wsConnected"
                            type="primary"
                            size="small"
                            @click="handleReconnectWebSocket"
                            :loading="wsConnecting"
                        >
                            重新连接
                        </el-button>
                    </div>
                </div>
            </div>
        </div>
    </el-card>
</template>

<script setup lang="ts">
import { ref, computed, watch, inject, onUnmounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Check, Warning } from '@element-plus/icons-vue'
import { baTableApi } from '/@/api/common'
import createAxios from '/@/utils/axios'
import { useBaAccount } from '/@/stores/baAccount'

defineOptions({
    name: 'LotteryManagement',
})

const { t } = useI18n()

// 注入 baTable（从父组件），优先使用 lotteryBaTable，如果没有则使用 baTable
const lotteryBaTable = inject<any>('lotteryBaTable')
const baTable = inject<any>('baTable')
// 使用 lotteryBaTable 或 baTable
const tableInstance = lotteryBaTable || baTable

// 订单统计相关
const currentLotteryId = ref<number | null>(null)
const currentLotteryIssue = ref<string>('')
const orderStats = ref({
    order_count: 0,
    order_amount: '0.00',
    win_amount: '0.00',
    lose_amount: '0.00',
})
const statsLoading = ref(false)
const ordersApi = new baTableApi('/admin/Orders/')

// WebSocket 相关
let wsConnection: WebSocket | null = null
let wsToken: string | null = null
let wsUrl: string | null = null
const wsConnected = ref(false) // WebSocket 连接状态
const wsConnecting = ref(false) // WebSocket 连接中状态

// 快捷操作表单
const quickActionForm = ref({
    gamesId: null as number | null,
    issue: '' as string,
})

const closeBettingForm = ref({
    lotteryId: null as number | null,
    delay: 0 as number,
})

// 加载状态
const openNewIssueLoading = ref(false)
const closeBettingLoading = ref(false)

// 游戏列表
const gamesList = ref<any[]>([])
const gamesApi = new baTableApi('/admin/Games/')

// 获取游戏列表
const fetchGamesList = async () => {
    try {
        const res = await gamesApi.index({})
        gamesList.value = res.data.list || []

        // 默认选择第一个游戏
        if (gamesList.value.length > 0 && !quickActionForm.value.gamesId) {
            quickActionForm.value.gamesId = gamesList.value[0].id
            // 自动生成期号
            onGamesIdChange()
        }
    } catch (error) {
        console.error('获取游戏列表失败:', error)
    }
}

// 获取当前活跃的期号列表（状态为0,1,2的期号）
const activeLotteries = computed(() => {
    if (!tableInstance || !tableInstance.table || !tableInstance.table.data) {
        return []
    }
    return tableInstance.table.data.filter((item: any) => {
        return ['0', '1', '2'].includes(item.status)
    })
})

// 获取状态文本
const getStatusText = (status: string) => {
    const statusMap: Record<string, string> = {
        '0': t('lottery.status 0'),
        '1': t('lottery.status 1'),
        '2': t('lottery.status 2'),
        '3': t('lottery.status 3'),
        '4': t('lottery.status 4'),
        '5': t('lottery.status 5'),
    }
    return statusMap[status] || status
}

// 生成默认期号
const generateDefaultIssue = (gamesId: number | null) => {
    if (!gamesId || !tableInstance || !tableInstance.table || !tableInstance.table.data) {
        return ''
    }

    // 获取今天的日期，格式：YYYYMMDD
    const today = new Date()
    const year = today.getFullYear()
    const month = String(today.getMonth() + 1).padStart(2, '0')
    const day = String(today.getDate()).padStart(2, '0')
    const dateStr = `${year}${month}${day}`

    // 查找今天该游戏的最后一期
    const todayLotteries = tableInstance.table.data.filter((item: any) => {
        if (item.games_id !== gamesId) return false
        const issueStr = String(item.issue || '')
        return issueStr.startsWith(dateStr)
    })

    if (todayLotteries.length === 0) {
        // 今天没有期号，返回第一期
        return `${dateStr}0001`
    } else {
        // 找到今天最后一期，递增
        const lastIssue = todayLotteries.reduce((max: any, item: any) => {
            return item.issue > max.issue ? item : max
        }, todayLotteries[0])

        const lastIssueStr = String(lastIssue.issue)
        const sequence = parseInt(lastIssueStr.slice(-4)) || 0
        const nextSequence = sequence + 1

        return `${dateStr}${String(nextSequence).padStart(4, '0')}`
    }
}

// 监听游戏选择变化，自动生成期号
const onGamesIdChange = () => {
    if (quickActionForm.value.gamesId) {
        quickActionForm.value.issue = generateDefaultIssue(quickActionForm.value.gamesId)
    } else {
        quickActionForm.value.issue = ''
    }
}

// 建立新期号
const handleOpenNewIssue = async () => {
    if (!quickActionForm.value.gamesId) {
        ElMessage.warning('请先选择游戏')
        return
    }

    if (!tableInstance) {
        ElMessage.error('表格未初始化')
        return
    }

    try {
        openNewIssueLoading.value = true

        // 调用后端接口
        const res = await tableInstance.api.postData('openNewIssue', {
            games_id: quickActionForm.value.gamesId,
        })

        ElMessage.success(res.msg || '建立新期号成功')

        // 刷新表格
        await tableInstance.getData()

        // 更新期号显示（后端会自动生成，这里只是更新预览）
        quickActionForm.value.issue = generateDefaultIssue(quickActionForm.value.gamesId)
    } catch (error: any) {
        ElMessage.error(error.msg || '建立新期号失败')
    } finally {
        openNewIssueLoading.value = false
    }
}

// 封盘
const handleCloseBetting = async () => {
    if (!closeBettingForm.value.lotteryId) {
        ElMessage.warning('请先选择期号')
        return
    }

    if (!tableInstance) {
        ElMessage.error('表格未初始化')
        return
    }

    const delay = closeBettingForm.value.delay || 0
    const delayText = delay === 0 ? '立即封盘' : `${delay}秒后封盘`

    try {
        await ElMessageBox.confirm(`确定要${delayText}吗？`, '提示', {
            confirmButtonText: '确定',
            cancelButtonText: '取消',
            type: 'warning',
        })

        closeBettingLoading.value = true

        // 统一调用接口，传入延迟秒数，后端会计算封盘时间并立即更新数据库和广播
        const res = await tableInstance.api.postData('closeBetting', {
            id: closeBettingForm.value.lotteryId,
            delay: delay, // 传入延迟秒数
        })

        if (delay === 0) {
            ElMessage.success(res.msg || '封盘成功')
        } else {
            ElMessage.success(`封盘指令已发送，将在${delay}秒后封盘`)
        }

        // 刷新表格
        await tableInstance.getData()

        // 清空表单
        closeBettingForm.value.lotteryId = null
        closeBettingForm.value.delay = 0
    } catch (error: any) {
        if (error !== 'cancel') {
            ElMessage.error(error.msg || '封盘失败')
        }
    } finally {
        closeBettingLoading.value = false
    }
}

// 期号选择变化时，更新订单统计
const onLotteryIdChange = () => {
    if (closeBettingForm.value.lotteryId) {
        currentLotteryId.value = closeBettingForm.value.lotteryId

        // 获取期号信息
        const selectedLottery = activeLotteries.value.find((item: any) => item.id === closeBettingForm.value.lotteryId)
        if (selectedLottery) {
            currentLotteryIssue.value = selectedLottery.issue || ''
        } else {
            currentLotteryIssue.value = ''
        }

        refreshOrderStats()
        connectWebSocket()
    } else {
        currentLotteryId.value = null
        currentLotteryIssue.value = ''
        disconnectWebSocket()
    }
}

// 刷新订单统计
const refreshOrderStats = async () => {
    if (!currentLotteryId.value) {
        return
    }

    try {
        statsLoading.value = true
        const res = await ordersApi.postData('getCurrentIssueStats', {
            lottery_id: currentLotteryId.value,
        })

        if (res.code === 1 && res.data) {
            orderStats.value = {
                order_count: res.data.order_count || 0,
                order_amount: res.data.order_amount || '0.00',
                win_amount: res.data.win_amount || '0.00',
                lose_amount: res.data.lose_amount || '0.00',
            }
        }
    } catch (error: any) {
        console.error('获取订单统计失败:', error)
    } finally {
        statsLoading.value = false
    }
}

// 获取管理员 WebSocket Token 和 URL（静默获取，不弹窗）
const getAdminWsToken = async (): Promise<{ token: string | null; wsUrl: string | null }> => {
    try {
        // 直接使用 createAxios 静默请求，避免弹窗
        const baAccount = useBaAccount()

        const res = await createAxios(
            {
                url: '/admin/Orders/getAdminWsToken',
                method: 'post',
                data: {},
            },
            {
                anotherToken: baAccount.getToken('auth'),
                showSuccessMessage: false, // 不显示成功消息
                showErrorMessage: false,  // 不显示错误消息
            }
        )

        if (res.code === 1 && res.data) {
            return {
                token: res.data.token || null,
                wsUrl: res.data.ws_url || null,
            }
        }
        return { token: null, wsUrl: null }
    } catch (error) {
        console.error('获取管理员 Token 和 WebSocket URL 失败:', error)
        return { token: null, wsUrl: null }
    }
}

// 连接 WebSocket 实现实时更新
const connectWebSocket = async () => {
    if (!currentLotteryId.value) {
        return
    }

    // 如果已经连接，先断开
    disconnectWebSocket()

    wsConnecting.value = true
    wsConnected.value = false

    try {
        // 获取 token 和 WebSocket URL
        if (!wsToken || !wsUrl) {
            const result = await getAdminWsToken()
            if (!result.token || !result.wsUrl) {
                console.warn('无法获取管理员 Token 或 WebSocket URL')
                wsConnecting.value = false
                return
            }
            wsToken = result.token
            wsUrl = result.wsUrl
        }

        // 在 URL 中携带 token
        const finalWsUrl = wsUrl.includes('?')
            ? `${wsUrl}&ba_user_token=${wsToken}`
            : `${wsUrl}?ba_user_token=${wsToken}`

        wsConnection = new WebSocket(finalWsUrl)

        wsConnection.onopen = () => {
            console.log('WebSocket 连接已建立，开始监听订单统计更新')
            wsConnected.value = true
            wsConnecting.value = false

            // 连接成功后，发送认证消息
            if (wsToken) {
                try {
                    const authMessage = JSON.stringify({
                        pathInfo: 'worker/Game/auth',
                        token: wsToken,
                    })
                    wsConnection?.send(authMessage)
                } catch (error) {
                    console.error('发送认证消息失败:', error)
                }
            }
        }

        wsConnection.onmessage = (event) => {
            try {
                const data = JSON.parse(event.data)

                // 处理认证响应
                if (data.type === 'auth-success' || data.type === 'auth-error') {
                    console.log('WebSocket 认证结果:', data.type)
                }

                // 处理订单统计更新消息
                if (data.type === 'order-stats-update' && data.data?.lottery_id === currentLotteryId.value) {
                    orderStats.value = {
                        order_count: data.data.order_count || 0,
                        order_amount: data.data.order_amount || '0.00',
                        win_amount: data.data.win_amount || '0.00',
                        lose_amount: data.data.lose_amount || '0.00',
                    }
                }
            } catch (error) {
                console.error('解析 WebSocket 消息失败:', error)
            }
        }

        wsConnection.onerror = (error) => {
            console.error('WebSocket 连接错误:', error)
            wsConnected.value = false
            wsConnecting.value = false
            // 连接错误时，清除 token，让用户手动重连
            wsToken = null
        }

        wsConnection.onclose = (event) => {
            console.log('WebSocket 连接已关闭', event.code, event.reason)
            wsConnected.value = false
            wsConnecting.value = false
            // 不再自动重连，让用户手动点击刷新按钮
        }
    } catch (error) {
        console.error('WebSocket 连接失败:', error)
        wsConnected.value = false
        wsConnecting.value = false
    }
}

// 手动重新连接 WebSocket
const handleReconnectWebSocket = async () => {
    if (!currentLotteryId.value) {
        return
    }

    // 清除旧的 token，重新获取
    wsToken = null
    wsUrl = null

    // 重新连接
    await connectWebSocket()
}

// 断开 WebSocket 连接
const disconnectWebSocket = () => {
    if (wsConnection) {
        try {
            wsConnection.close(1000, '正常关闭')
        } catch (error) {
            // 忽略关闭错误
        }
        wsConnection = null
    }
    wsConnected.value = false
    wsConnecting.value = false
}

// 监听游戏ID变化
watch(() => quickActionForm.value.gamesId, onGamesIdChange)

// 监听期号列表变化，自动选择第一个活跃期号并显示统计
watch(
    () => activeLotteries.value,
    (newList) => {
        if (newList.length > 0 && !closeBettingForm.value.lotteryId) {
            // 自动选择第一个活跃期号
            closeBettingForm.value.lotteryId = newList[0].id
            onLotteryIdChange()
        } else if (newList.length === 0) {
            // 没有活跃期号时，清空统计
            currentLotteryId.value = null
            disconnectWebSocket()
        }
    },
    { immediate: true }
)

// 组件挂载时获取游戏列表
fetchGamesList()

// 组件卸载时清理
onUnmounted(() => {
    disconnectWebSocket()
})
</script>

<style scoped lang="scss">
.quick-actions-card {
    border: 1px solid var(--el-border-color);

    :deep(.el-card__header) {
        background-color: var(--el-bg-color-page);
        border-bottom: 1px solid var(--el-border-color);
        font-weight: 600;
    }

    .quick-actions-content {
        .action-item {
            .action-label {
                font-size: 14px;
                font-weight: 500;
                color: var(--el-text-color-primary);
                margin-bottom: 8px;
            }
        }
    }
}

.order-stats-container {
    padding: 15px;
    background-color: var(--el-bg-color-page);
    border-radius: 4px;
    border: 1px solid var(--el-border-color-lighter);

    .stat-header {
        display: flex;
        align-items: center;
        margin-bottom: 12px;
        padding-bottom: 12px;
        border-bottom: 1px solid var(--el-border-color-lighter);

        .stat-issue-label {
            font-size: 14px;
            font-weight: 500;
            color: var(--el-text-color-regular);
            margin-right: 8px;
        }

        .stat-issue-value {
            font-size: 16px;
            font-weight: 600;
            color: var(--el-color-primary);
        }
    }

    .stat-items {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
    }

    .stat-item {
        display: flex;
        align-items: center;
        gap: 5px;

        .stat-label {
            font-size: 13px;
            color: var(--el-text-color-regular);
        }

        .stat-value {
            font-size: 14px;
            font-weight: 600;
            color: var(--el-text-color-primary);

            &.amount {
                color: var(--el-color-primary);
            }

            &.win {
                color: var(--el-color-success);
            }

            &.lose {
                color: var(--el-color-danger);
            }
        }
    }
}
</style>


