<template>
    <div class="default-main ba-table-box">
        <el-card shadow="never" class="ba-table-card">
            <template #header>
                <div class="card-header">
                    <span class="card-title">账单查询</span>
                    <div class="header-actions">
                        <el-radio-group v-model="queryType" @change="loadData" size="small">
                            <el-radio-button label="all">全部</el-radio-button>
                            <el-radio-button label="agent">代理账单</el-radio-button>
                            <el-radio-button label="user">会员账单</el-radio-button>
                        </el-radio-group>
                        <el-button type="primary" size="small" @click="loadData" style="margin-left: 10px;">
                            <Icon name="el-icon-Refresh" />
                            刷新
                        </el-button>
                    </div>
                </div>
            </template>

            <!-- 代理账单表格 -->
            <el-table
                v-if="queryType === 'all' || queryType === 'agent'"
                :data="agentBills"
                v-loading="loading"
                stripe
                border
                style="margin-bottom: 20px;"
            >
                <template #header>
                    <div class="table-header-info">
                        <span class="table-title">代理账单（共 {{ agentTotal }} 条）</span>
                    </div>
                </template>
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
                        <span :style="{ color: row.type == 1 ? '#67c23a' : '#f56c6c' }">
                            {{ row.type == 1 ? '+' : '-' }}¥{{ row.money }}
                        </span>
                    </template>
                </el-table-column>
                <el-table-column prop="before" label="操作前余额" width="120" align="right" />
                <el-table-column prop="after" label="操作后余额" width="120" align="right" />
                <el-table-column prop="remark" label="备注" min-width="150" />
                <el-table-column prop="create_time_text" label="操作时间" width="160" />
            </el-table>

            <!-- 会员账单表格 -->
            <el-table
                v-if="queryType === 'all' || queryType === 'user'"
                :data="userBills"
                v-loading="loading"
                stripe
                border
            >
                <template #header>
                    <div class="table-header-info">
                        <span class="table-title">会员账单（共 {{ userTotal }} 条）</span>
                    </div>
                </template>
                <el-table-column prop="id" label="ID" width="70" align="center" />
                <el-table-column prop="user_name" label="会员" width="150" />
                <el-table-column prop="type_text" label="类型" width="100" align="center">
                    <template #default="{ row }">
                        <el-tag :type="row.type == 1 ? 'success' : 'warning'" size="small">
                            {{ row.type_text }}
                        </el-tag>
                    </template>
                </el-table-column>
                <el-table-column prop="money" label="金额" width="120" align="right">
                    <template #default="{ row }">
                        <span :style="{ color: row.type == 1 ? '#67c23a' : '#f56c6c' }">
                            {{ row.type == 1 ? '+' : '-' }}¥{{ row.money }}
                        </span>
                    </template>
                </el-table-column>
                <el-table-column prop="before" label="操作前余额" width="120" align="right" />
                <el-table-column prop="after" label="操作后余额" width="120" align="right" />
                <el-table-column prop="remark" label="备注" min-width="150" />
                <el-table-column prop="create_time_text" label="操作时间" width="160" />
            </el-table>

            <!-- 分页 -->
            <div class="table-pagination" v-if="total > 0">
                <el-pagination
                    v-model:current-page="page"
                    v-model:page-size="pageSize"
                    :page-sizes="[10, 20, 50, 100]"
                    :total="total"
                    layout="total, sizes, prev, pager, next, jumper"
                    @size-change="loadData"
                    @current-change="loadData"
                />
            </div>
        </el-card>
    </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import createAxios from '/@/utils/axios'

const axiosInstance = createAxios()

const queryType = ref<'all' | 'agent' | 'user'>('all')
const loading = ref(false)
const agentBills = ref<any[]>([])
const userBills = ref<any[]>([])
const agentTotal = ref(0)
const userTotal = ref(0)
const total = ref(0)
const page = ref(1)
const pageSize = ref(20)

const loadData = async () => {
    loading.value = true
    try {
        const res = await axiosInstance.get('/admin/Upperlower/bills', {
            params: {
                type: queryType.value,
                page: page.value,
                limit: pageSize.value,
            },
        })
        if (res.data.code === 1) {
            agentBills.value = res.data.data.agent_bills || []
            userBills.value = res.data.data.user_bills || []
            agentTotal.value = res.data.data.agent_total || 0
            userTotal.value = res.data.data.user_total || 0
            total.value = res.data.data.total || 0
        } else {
            ElMessage.error(res.data.msg || '加载失败')
        }
    } catch (e: any) {
        ElMessage.error(e.message || '请求失败')
    } finally {
        loading.value = false
    }
}

onMounted(() => {
    loadData()
})
</script>

<style scoped lang="scss">
.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    
    .card-title {
        font-size: 16px;
        font-weight: bold;
    }
    
    .header-actions {
        display: flex;
        align-items: center;
    }
}

.table-header-info {
    padding: 10px 0;
    
    .table-title {
        font-size: 14px;
        font-weight: 600;
        color: #606266;
    }
}

.table-pagination {
    margin-top: 20px;
    display: flex;
    justify-content: flex-end;
}
</style>
