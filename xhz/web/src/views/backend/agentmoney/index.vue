<template>
    <div class="default-main ba-table-box">
        <el-alert type="info" show-icon :closable="false" class="ba-table-alert">
            <template #title>
                <div class="alert-content">
                    <span>您的当前余额：<strong style="color: #f56c6c; font-size: 18px;">{{ state.myBalance }}</strong> 元</span>
                    <span style="margin-left: 20px; color: #909399;">
                        （{{ state.levelText }}{{ state.isSuper ? '，可给一级代理上分' : '，可给下级代理上分' }}）
                    </span>
                </div>
            </template>
        </el-alert>

        <el-card class="ba-table-card" shadow="never">
            <div class="m-b-10 flex align-center justify-between">
                <span class="table-title">下级代理管理</span>
                <el-button type="primary" size="small" @click="loadData">
                    <Icon name="el-icon-Refresh" />
                    <span class="m-l-5">刷新</span>
                </el-button>
            </div>

            <el-table 
                :data="state.list" 
                v-loading="state.loading" 
                stripe 
                border
                row-key="id"
                @expand-change="onExpandChange"
            >
                <el-table-column type="expand" width="50">
                    <template #default="{ row }">
                        <div class="expand-content" v-loading="row.loading">
                            <div v-if="row.children && row.children.length > 0">
                                <div class="expand-title">下级代理列表（{{ row.children.length }}个）</div>
                                <el-table :data="row.children" size="small" border>
                                    <el-table-column prop="id" label="ID" width="80" align="center" />
                                    <el-table-column prop="username" label="用户名" width="150" />
                                    <el-table-column prop="nickname" label="昵称" width="150" />
                                    <el-table-column prop="level_text" label="代理级别" width="120" align="center">
                                        <template #default="{ row: childRow }">
                                            <el-tag :type="getLevelTagType(childRow.level)" size="small">{{ childRow.level_text }}</el-tag>
                                        </template>
                                    </el-table-column>
                                    <el-table-column prop="money" label="余额（元）" width="150" align="right">
                                        <template #default="{ row: childRow }">
                                            <span style="color: #f56c6c; font-weight: bold;">{{ childRow.money }}</span>
                                        </template>
                                    </el-table-column>
                                    <el-table-column prop="status" label="状态" width="100" align="center">
                                        <template #default="{ row: childRow }">
                                            <el-tag :type="childRow.status === 'enable' ? 'success' : 'danger'" size="small">
                                                {{ childRow.status === 'enable' ? '正常' : '禁用' }}
                                            </el-tag>
                                        </template>
                                    </el-table-column>
                                    <el-table-column label="操作" width="200" align="center">
                                        <template #default="{ row: childRow }">
                                            <el-button type="success" size="small" @click.stop="openAddMoney(childRow)">
                                                <Icon name="el-icon-Plus" />
                                                上分
                                            </el-button>
                                            <el-button type="warning" size="small" @click.stop="openSubMoney(childRow)">
                                                <Icon name="el-icon-Minus" />
                                                下分
                                            </el-button>
                                        </template>
                                    </el-table-column>
                                </el-table>
                            </div>
                            <div v-else-if="row.loading === false" class="empty-children">
                                <el-empty description="该代理暂无下级代理" :image-size="80" />
                            </div>
                        </div>
                    </template>
                </el-table-column>
                <el-table-column prop="id" label="ID" width="80" align="center" />
                <el-table-column prop="username" label="用户名" width="150" />
                <el-table-column prop="nickname" label="昵称" width="150" />
                <el-table-column prop="level_text" label="代理级别" width="120" align="center">
                    <template #default="{ row }">
                        <el-tag :type="getLevelTagType(row.level)">{{ row.level_text }}</el-tag>
                    </template>
                </el-table-column>
                <el-table-column prop="money" label="余额（元）" width="150" align="right">
                    <template #default="{ row }">
                        <span style="color: #f56c6c; font-weight: bold;">{{ row.money }}</span>
                    </template>
                </el-table-column>
                <el-table-column prop="status" label="状态" width="100" align="center">
                    <template #default="{ row }">
                        <el-tag :type="row.status === 'enable' ? 'success' : 'danger'">
                            {{ row.status === 'enable' ? '正常' : '禁用' }}
                        </el-tag>
                    </template>
                </el-table-column>
                <el-table-column label="操作" width="200" align="center" fixed="right">
                    <template #default="{ row }">
                        <el-button type="success" size="small" @click="openAddMoney(row)">
                            <Icon name="el-icon-Plus" />
                            上分
                        </el-button>
                        <el-button type="warning" size="small" @click="openSubMoney(row)">
                            <Icon name="el-icon-Minus" />
                            下分
                        </el-button>
                    </template>
                </el-table-column>
            </el-table>

            <div class="table-pagination">
                <el-pagination
                    v-model:current-page="state.page"
                    v-model:page-size="state.pageSize"
                    :page-sizes="[10, 20, 50, 100]"
                    :total="state.total"
                    layout="total, sizes, prev, pager, next, jumper"
                    @size-change="loadData"
                    @current-change="loadData"
                />
            </div>
        </el-card>

        <!-- 上分弹窗 -->
        <el-dialog v-model="state.addMoneyDialog" title="给代理上分" width="400px">
            <el-form :model="state.moneyForm" label-width="100px">
                <el-form-item label="代理">
                    <span>{{ state.currentAgent?.nickname || state.currentAgent?.username }}</span>
                </el-form-item>
                <el-form-item label="当前余额">
                    <span style="color: #67c23a;">{{ state.currentAgent?.money }} 元</span>
                </el-form-item>
                <el-form-item label="上分金额" required>
                    <el-input-number v-model="state.moneyForm.money" :min="1" :max="9999999" :precision="2" style="width: 100%;" />
                </el-form-item>
                <el-form-item label="备注">
                    <el-input v-model="state.moneyForm.remark" placeholder="可选" />
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="state.addMoneyDialog = false">取消</el-button>
                <el-button type="primary" @click="doAddMoney" :loading="state.submitting">确认上分</el-button>
            </template>
        </el-dialog>

        <!-- 下分弹窗 -->
        <el-dialog v-model="state.subMoneyDialog" title="给代理下分" width="400px">
            <el-form :model="state.moneyForm" label-width="100px">
                <el-form-item label="代理">
                    <span>{{ state.currentAgent?.nickname || state.currentAgent?.username }}</span>
                </el-form-item>
                <el-form-item label="当前余额">
                    <span style="color: #67c23a;">{{ state.currentAgent?.money }} 元</span>
                </el-form-item>
                <el-form-item label="下分金额" required>
                    <el-input-number v-model="state.moneyForm.money" :min="1" :max="9999999" :precision="2" style="width: 100%;" />
                </el-form-item>
                <el-form-item label="备注">
                    <el-input v-model="state.moneyForm.remark" placeholder="可选" />
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="state.subMoneyDialog = false">取消</el-button>
                <el-button type="warning" @click="doSubMoney" :loading="state.submitting">确认下分</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { reactive, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import createAxios from '/@/utils/axios'

const axiosInstance = createAxios()

interface AgentInfo {
    id: number
    username: string
    nickname: string
    money: string
    level: number
    level_text: string
    status: string
    has_children?: boolean
    children?: AgentInfo[]
    loading?: boolean
}

const state = reactive({
    loading: false,
    submitting: false,
    list: [] as AgentInfo[],
    total: 0,
    page: 1,
    pageSize: 20,
    myBalance: '0.00',
    isSuper: false,
    levelText: '',
    addMoneyDialog: false,
    subMoneyDialog: false,
    currentAgent: null as AgentInfo | null,
    moneyForm: {
        money: 100,
        remark: '',
    },
})

const getLevelTagType = (level: number) => {
    const types: Record<number, string> = {
        1: 'danger',
        2: 'warning',
        3: 'info',
    }
    return types[level] || 'info'
}

const loadMyBalance = async () => {
    try {
        const res = await axiosInstance.get('/admin/AgentMoney/myBalance')
        if (res.data.code === 1) {
            state.myBalance = res.data.data.balance
            state.isSuper = res.data.data.is_super
            state.levelText = res.data.data.level_text || ''
        }
    } catch (e) {
        console.error('获取余额失败', e)
    }
}

const loadData = async () => {
    state.loading = true
    try {
        const res = await axiosInstance.get('/admin/AgentMoney/index', {
            params: {
                page: state.page,
                limit: state.pageSize,
            },
        })
        if (res.data.code === 1) {
            const list = res.data.data.list || []
            // 初始化每个代理的children和loading状态
            state.list = list.map((item: AgentInfo) => ({
                ...item,
                children: [],
                loading: false,
            }))
            state.total = res.data.data.total || 0
        } else {
            ElMessage.error(res.data.msg || '加载失败')
        }
    } catch (e: any) {
        ElMessage.error(e.message || '请求失败')
    } finally {
        state.loading = false
    }
}

// 加载下级代理
const loadChildren = async (row: AgentInfo) => {
    if (row.loading) return
    
    row.loading = true
    try {
        const res = await axiosInstance.get('/admin/AgentMoney/index', {
            params: {
                parent_id: row.id,
                page: 1,
                limit: 1000, // 加载所有下级
            },
        })
        if (res.data.code === 1) {
            const children = res.data.data.list || []
            row.children = children.map((item: AgentInfo) => ({
                ...item,
                children: [],
                loading: false,
            }))
        } else {
            ElMessage.error(res.data.msg || '加载失败')
        }
    } catch (e: any) {
        ElMessage.error(e.message || '请求失败')
    } finally {
        row.loading = false
    }
}

// 展开行变化事件
const onExpandChange = (row: AgentInfo, expanded: boolean) => {
    if (expanded) {
        // 如果还没有加载过下级代理，且该代理有下级，则加载
        if ((!row.children || row.children.length === 0) && row.has_children) {
            loadChildren(row)
        } else if (!row.has_children) {
            // 如果没有下级，直接设置为空数组，避免显示loading
            row.children = []
            row.loading = false
        }
    }
}

const openAddMoney = (row: AgentInfo) => {
    state.currentAgent = row
    state.moneyForm = { money: 100, remark: '' }
    state.addMoneyDialog = true
}

const openSubMoney = (row: AgentInfo) => {
    state.currentAgent = row
    state.moneyForm = { money: 100, remark: '' }
    state.subMoneyDialog = true
}

const doAddMoney = async () => {
    if (!state.currentAgent) return
    if (state.moneyForm.money <= 0) {
        ElMessage.warning('请输入正确的金额')
        return
    }
    
    state.submitting = true
    try {
        const res = await axiosInstance.post('/admin/AgentMoney/addMoney', {
            admin_id: state.currentAgent.id,
            money: state.moneyForm.money,
            remark: state.moneyForm.remark,
        })
        if (res.data.code === 1) {
            ElMessage.success(res.data.msg || '上分成功')
            state.addMoneyDialog = false
            // 刷新数据
            await loadData()
            await loadMyBalance()
        } else {
            ElMessage.error(res.data.msg || '上分失败')
        }
    } catch (e: any) {
        ElMessage.error(e.message || '请求失败')
    } finally {
        state.submitting = false
    }
}

const doSubMoney = async () => {
    if (!state.currentAgent) return
    if (state.moneyForm.money <= 0) {
        ElMessage.warning('请输入正确的金额')
        return
    }
    
    state.submitting = true
    try {
        const res = await axiosInstance.post('/admin/AgentMoney/subMoney', {
            admin_id: state.currentAgent.id,
            money: state.moneyForm.money,
            remark: state.moneyForm.remark,
        })
        if (res.data.code === 1) {
            ElMessage.success(res.data.msg || '下分成功')
            state.subMoneyDialog = false
            // 刷新数据
            await loadData()
            await loadMyBalance()
        } else {
            ElMessage.error(res.data.msg || '下分失败')
        }
    } catch (e: any) {
        ElMessage.error(e.message || '请求失败')
    } finally {
        state.submitting = false
    }
}

onMounted(() => {
    loadMyBalance()
    loadData()
})
</script>

<style scoped lang="scss">
.ba-table-alert {
    margin-bottom: 15px;
}
.alert-content {
    font-size: 14px;
}
.table-title {
    font-size: 16px;
    font-weight: bold;
    color: #303133;
}
.table-pagination {
    margin-top: 15px;
    display: flex;
    justify-content: flex-end;
}
.m-b-10 {
    margin-bottom: 10px;
}
.m-l-5 {
    margin-left: 5px;
}
.flex {
    display: flex;
}
.align-center {
    align-items: center;
}
.justify-between {
    justify-content: space-between;
}
.expand-content {
    padding: 15px;
    background-color: #fafafa;
    border-radius: 4px;
}
.expand-title {
    font-size: 14px;
    font-weight: bold;
    color: #606266;
    margin-bottom: 10px;
}
.empty-children {
    padding: 20px;
    text-align: center;
}

// 统一表格样式
:deep(.el-table) {
    .el-table__header {
        th {
            background-color: #f5f7fa;
            font-weight: 600;
        }
    }
}

// 统一卡片样式
.ba-table-card {
    border-radius: 8px;
    box-shadow: 0 2px 12px 0 rgba(0, 0, 0, 0.1);
}
</style>
