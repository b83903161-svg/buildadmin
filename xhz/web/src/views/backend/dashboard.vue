<template>
    <div class="casino-dashboard">
        <!-- 顶部霓虹招牌 -->
        <div class="neon-header">
            <div class="neon-text">🎰 控制台 🎰</div>
            <div class="issue-display">
                <span class="label">当前期</span>
                <span class="number">{{ stats.current_issue }}</span>
                <span class="divider">|</span>
                <span class="label">上期开奖</span>
                <span class="result">{{ stats.last_result || '---' }}</span>
            </div>
        </div>

        <!-- 核心数据 - 赌桌风格 -->
        <div class="casino-table">
            <div class="table-felt">
                <div class="data-chip profit" :class="profitClass">
                    <div class="chip-label">今日输赢</div>
                    <div class="chip-value">{{ stats.today_profit }}</div>
                    <div class="chip-unit">元</div>
                </div>
                <div class="data-chip bet">
                    <div class="chip-label">当期投注</div>
                    <div class="chip-value">{{ stats.current_issue_bet }}</div>
                    <div class="chip-unit">元 / {{ stats.current_issue_count }}笔</div>
                </div>
                <div class="data-chip last">
                    <div class="chip-label">上期盈亏</div>
                    <div class="chip-value" :class="lastProfitClass">{{ stats.last_issue_profit }}</div>
                    <div class="chip-unit">元</div>
                </div>
            </div>
        </div>

        <!-- 代理账单 - 可展开 -->
        <div class="account-panel">
            <div class="panel-header" @click="toggleAgentPanel">
                <span class="icon">👔</span>
                <span class="title">代理账单</span>
                <span class="count">{{ agentList.length }} 个代理</span>
                <span class="arrow" :class="{ expanded: agentExpanded }">▼</span>
            </div>
            <div class="panel-body" v-show="agentExpanded">
                <div class="account-list">
                    <div v-for="agent in agentList" :key="agent.id" class="account-item">
                        <div class="name">{{ agent.nickname || agent.username }}</div>
                        <div class="level">{{ agent.level_text }}</div>
                        <div class="balance" :class="agent.money > 0 ? 'positive' : ''">
                            {{ formatMoney(agent.money) }} 元
                        </div>
                    </div>
                    <div v-if="agentList.length === 0" class="empty">暂无代理</div>
                </div>
                <div class="panel-footer">
                    <span>总余额：<strong>{{ agentTotalMoney }}</strong> 元</span>
                </div>
            </div>
        </div>

        <!-- 会员账单 - 可展开 -->
        <div class="account-panel member">
            <div class="panel-header" @click="toggleMemberPanel">
                <span class="icon">👤</span>
                <span class="title">会员账单</span>
                <span class="count">{{ memberList.length }} 个会员</span>
                <span class="arrow" :class="{ expanded: memberExpanded }">▼</span>
            </div>
            <div class="panel-body" v-show="memberExpanded">
                <div class="account-list">
                    <div v-for="member in memberList" :key="member.id" class="account-item">
                        <div class="name">{{ member.nickname || member.username }}</div>
                        <div class="level">ID:{{ member.id }}</div>
                        <div class="balance" :class="member.money > 0 ? 'positive' : ''">
                            {{ formatMoney(member.money) }} 元
                        </div>
                    </div>
                    <div v-if="memberList.length === 0" class="empty">暂无会员</div>
                </div>
                <div class="panel-footer">
                    <span>总余额：<strong>{{ memberTotalMoney }}</strong> 元</span>
                </div>
            </div>
        </div>

        <!-- 我的信息（代理登录时显示） -->
        <div v-if="myInfo" class="my-info-panel">
            <div class="my-balance">
                <span class="label">💰 我的余额</span>
                <span class="value">{{ myInfo.balance }} 元</span>
            </div>
        </div>

        <!-- 刷新按钮 -->
        <div class="refresh-btn" @click="loadAllData">
            🔄 刷新数据
        </div>
    </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted, computed } from 'vue'
import createAxios from '/@/utils/axios'

const axiosInstance = createAxios()

// 状态
const stats = reactive({
    current_issue: '---',
    last_result: '---',
    today_profit: '0.00',
    current_issue_bet: '0.00',
    current_issue_count: 0,
    last_issue_profit: '0.00',
})

const agentList = ref<any[]>([])
const memberList = ref<any[]>([])
const agentExpanded = ref(false)
const memberExpanded = ref(false)
const myInfo = ref<any>(null)

// 计算属性
const profitClass = computed(() => {
    const v = parseFloat(stats.today_profit.replace(/,/g, ''))
    return v >= 0 ? 'win' : 'lose'
})

const lastProfitClass = computed(() => {
    const v = parseFloat(stats.last_issue_profit.replace(/,/g, ''))
    return v >= 0 ? 'win' : 'lose'
})

const agentTotalMoney = computed(() => {
    const total = agentList.value.reduce((sum, a) => sum + parseFloat(a.money || 0), 0)
    return formatMoney(total)
})

const memberTotalMoney = computed(() => {
    const total = memberList.value.reduce((sum, m) => sum + parseFloat(m.money || 0), 0)
    return formatMoney(total)
})

// 方法
const formatMoney = (val: any) => {
    const num = parseFloat(val) || 0
    return num.toLocaleString('zh-CN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

const toggleAgentPanel = () => {
    agentExpanded.value = !agentExpanded.value
    if (agentExpanded.value && agentList.value.length === 0) {
        loadAgents()
    }
}

const toggleMemberPanel = () => {
    memberExpanded.value = !memberExpanded.value
    if (memberExpanded.value && memberList.value.length === 0) {
        loadMembers()
    }
}

const loadStats = async () => {
    try {
        const res = await axiosInstance.get('/admin/Dashboard/stats')
        if (res.data.code === 1) {
            const d = res.data.data
            stats.current_issue = d.current_issue || '---'
            stats.last_result = d.last_result || '---'
            stats.today_profit = d.today_profit || '0.00'
            stats.current_issue_bet = d.current_issue_bet || '0.00'
            stats.current_issue_count = d.current_issue_count || 0
            stats.last_issue_profit = d.last_issue_profit || '0.00'
            myInfo.value = d.agent_stats
        }
    } catch (e) {
        console.error(e)
    }
}

const loadAgents = async () => {
    try {
        const res = await axiosInstance.get('/admin/AgentMoney/index', { params: { limit: 100 } })
        if (res.data.code === 1) {
            agentList.value = res.data.data.list || []
        }
    } catch (e) {
        console.error(e)
    }
}

const loadMembers = async () => {
    try {
        const res = await axiosInstance.get('/admin/user.User/index', { params: { limit: 100 } })
        if (res.data.code === 1) {
            memberList.value = (res.data.data.list || []).map((m: any) => ({
                ...m,
                money: m.money / 100 // 分转元
            }))
        }
    } catch (e) {
        console.error(e)
    }
}

const loadAllData = () => {
    loadStats()
    if (agentExpanded.value) loadAgents()
    if (memberExpanded.value) loadMembers()
}

onMounted(() => {
    loadStats()
})
</script>

<style scoped lang="scss">
.casino-dashboard {
    min-height: 100vh;
    background: linear-gradient(180deg, #1a1a2e 0%, #16213e 50%, #0f3460 100%);
    padding: 15px;
    color: #fff;
}

/* 霓虹招牌 */
.neon-header {
    text-align: center;
    padding: 20px 0;
    
    .neon-text {
        font-size: 24px;
        font-weight: bold;
        color: #ffd700;
        text-shadow: 
            0 0 5px #ffd700,
            0 0 10px #ffd700,
            0 0 20px #ff6b00,
            0 0 40px #ff6b00;
        letter-spacing: 4px;
    }
    
    .issue-display {
        margin-top: 15px;
        font-size: 14px;
        
        .label {
            color: #aaa;
            margin-right: 5px;
        }
        
        .number {
            color: #4fc3f7;
            font-weight: bold;
            font-size: 18px;
        }
        
        .divider {
            margin: 0 15px;
            color: #444;
        }
        
        .result {
            color: #ffd700;
            font-weight: bold;
            font-size: 24px;
            text-shadow: 0 0 10px #ffd700;
        }
    }
}

/* 赌桌 */
.casino-table {
    margin: 20px 0;
    
    .table-felt {
        background: linear-gradient(145deg, #0d4d0d 0%, #1a5c1a 50%, #0d4d0d 100%);
        border: 8px solid #8b4513;
        border-radius: 20px;
        padding: 20px;
        display: flex;
        justify-content: space-around;
        flex-wrap: wrap;
        gap: 15px;
        box-shadow: 
            inset 0 0 30px rgba(0,0,0,0.5),
            0 10px 30px rgba(0,0,0,0.5);
    }
}

.data-chip {
    background: radial-gradient(circle at 30% 30%, #333 0%, #111 100%);
    border: 3px solid #ffd700;
    border-radius: 50%;
    width: 100px;
    height: 100px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    box-shadow: 
        0 0 10px rgba(255,215,0,0.5),
        inset 0 0 20px rgba(0,0,0,0.5);
    
    .chip-label {
        font-size: 10px;
        color: #aaa;
        margin-bottom: 2px;
    }
    
    .chip-value {
        font-size: 16px;
        font-weight: bold;
        color: #fff;
        
        &.win { color: #4caf50; }
        &.lose { color: #f44336; }
    }
    
    .chip-unit {
        font-size: 9px;
        color: #888;
    }
    
    &.profit {
        border-color: #4caf50;
        
        &.win .chip-value { color: #4caf50; text-shadow: 0 0 10px #4caf50; }
        &.lose { border-color: #f44336; }
        &.lose .chip-value { color: #f44336; text-shadow: 0 0 10px #f44336; }
    }
}

/* 账单面板 */
.account-panel {
    background: rgba(255,255,255,0.05);
    border: 1px solid rgba(255,215,0,0.3);
    border-radius: 12px;
    margin-bottom: 15px;
    overflow: hidden;
    
    .panel-header {
        display: flex;
        align-items: center;
        padding: 15px;
        cursor: pointer;
        background: rgba(255,215,0,0.1);
        transition: background 0.2s;
        
        &:hover {
            background: rgba(255,215,0,0.2);
        }
        
        .icon {
            font-size: 20px;
            margin-right: 10px;
        }
        
        .title {
            font-size: 16px;
            font-weight: bold;
            color: #ffd700;
        }
        
        .count {
            margin-left: auto;
            font-size: 12px;
            color: #888;
            margin-right: 10px;
        }
        
        .arrow {
            color: #ffd700;
            transition: transform 0.3s;
            
            &.expanded {
                transform: rotate(180deg);
            }
        }
    }
    
    .panel-body {
        border-top: 1px solid rgba(255,255,255,0.1);
    }
    
    .account-list {
        max-height: 300px;
        overflow-y: auto;
        
        .account-item {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            border-bottom: 1px solid rgba(255,255,255,0.05);
            
            &:last-child {
                border-bottom: none;
            }
            
            .name {
                flex: 1;
                color: #fff;
                font-weight: 500;
            }
            
            .level {
                width: 80px;
                font-size: 11px;
                color: #888;
                text-align: center;
            }
            
            .balance {
                width: 100px;
                text-align: right;
                font-weight: bold;
                color: #aaa;
                
                &.positive {
                    color: #4caf50;
                }
            }
        }
        
        .empty {
            text-align: center;
            padding: 30px;
            color: #666;
        }
    }
    
    .panel-footer {
        padding: 12px 15px;
        background: rgba(0,0,0,0.2);
        font-size: 13px;
        color: #888;
        
        strong {
            color: #ffd700;
            font-size: 16px;
        }
    }
    
    &.member {
        .panel-header .title {
            color: #4fc3f7;
        }
        
        .panel-header .arrow {
            color: #4fc3f7;
        }
        
        border-color: rgba(79,195,247,0.3);
        
        .panel-header {
            background: rgba(79,195,247,0.1);
            
            &:hover {
                background: rgba(79,195,247,0.2);
            }
        }
    }
}

/* 我的信息 */
.my-info-panel {
    background: linear-gradient(135deg, #ff6b6b 0%, #ee5a24 100%);
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 15px;
    text-align: center;
    
    .my-balance {
        .label {
            display: block;
            font-size: 14px;
            opacity: 0.9;
            margin-bottom: 8px;
        }
        
        .value {
            font-size: 28px;
            font-weight: bold;
            text-shadow: 0 2px 4px rgba(0,0,0,0.3);
        }
    }
}

/* 刷新按钮 */
.refresh-btn {
    text-align: center;
    padding: 15px;
    background: rgba(255,215,0,0.2);
    border: 1px solid rgba(255,215,0,0.5);
    border-radius: 8px;
    color: #ffd700;
    cursor: pointer;
    font-size: 14px;
    transition: all 0.2s;
    
    &:hover {
        background: rgba(255,215,0,0.3);
    }
    
    &:active {
        transform: scale(0.98);
    }
}

/* 手机适配 */
@media screen and (max-width: 500px) {
    .data-chip {
        width: 85px;
        height: 85px;
        
        .chip-value {
            font-size: 14px;
        }
    }
    
    .neon-text {
        font-size: 20px !important;
    }
}
</style>
