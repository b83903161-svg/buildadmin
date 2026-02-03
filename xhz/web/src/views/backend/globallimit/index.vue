<template>
    <div class="default-main ba-body">
        <el-card class="box-card">
            <template #header>
                <div class="card-header">
                    <span class="title">全局限额配置</span>
                    <div class="extra">
                        <el-button type="primary" @click="onSave" v-loading="loading">保存配置</el-button>
                        <el-button @click="onReset">恢复默认</el-button>
                    </div>
                </div>
            </template>

            <el-alert
                title="说明"
                type="info"
                description="单注限额：单次投注最大金额；每期限额：单期所有用户投注总额上限（0表示不限制）"
                :closable="false"
                style="margin-bottom: 20px"
            />

            <el-table :data="limits" border>
                <el-table-column prop="name" label="玩法名称" width="150" />
                <el-table-column prop="key" label="玩法键" width="150" show-overflow-tooltip />
                <el-table-column label="单注限额（元）" width="180">
                    <template #default="{ row }">
                        <el-input-number
                            v-model="row.single"
                            :min="0"
                            :step="10"
                            placeholder="0=不限制"
                        />
                    </template>
                </el-table-column>
                <el-table-column label="每期限额（元）" width="200">
                    <template #default="{ row }">
                        <el-input-number
                            v-model="row.period"
                            :min="0"
                            :step="100"
                            placeholder="0=不限制"
                        />
                    </template>
                </el-table-column>
                <el-table-column label="说明" show-overflow-tooltip>
                    <template #default="{ row }">
                        <span v-if="row.single === 0 && row.period === 0">未设置限制</span>
                        <span v-else-if="row.single > 0 && row.period === 0">单注最多 {{ row.single }} 元</span>
                        <span v-else-if="row.single === 0 && row.period > 0">每期累计最多 {{ row.period }} 元</span>
                        <span v-else>单注最多 {{ row.single }} 元，每期累计最多 {{ row.period }} 元</span>
                    </template>
                </el-table-column>
            </el-table>

            <div style="margin-top: 20px">
                <el-button type="primary" @click="onSave" v-loading="loading">保存配置</el-button>
                <el-button @click="onReset">恢复默认</el-button>
            </div>
        </el-card>
    </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
const loading = ref(false)

const limits = ref<any[]>([
    { key: 'six_tm', name: '特码', single: 0, period: 0 },
    { key: 'six_liangmian', name: '两面', single: 0, period: 0 },
    { key: 'six_bose', name: '波色', single: 0, period: 0 },
    { key: 'six_texiao', name: '特肖', single: 0, period: 0 },
    { key: 'six_liuxiao', name: '六肖', single: 0, period: 0 },
])

// 加载配置
const loadLimits = async () => {
    try {
        loading.value = true
        const response = await fetch('/admin/global_limit/index', {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
            },
        })
        const result = await response.json()
        if (result.code === 1 && result.data && result.data.limits) {
            limits.value = result.data.limits
        } else if (!result.data || !result.data.limits) {
            ElMessage.warning('配置数据为空，已加载默认值')
        }
    } catch (error) {
        ElMessage.error('加载配置失败：' + (error instanceof Error ? error.message : '网络错误'))
        console.error(error)
    } finally {
        loading.value = false
    }
}

// 保存配置
const onSave = async () => {
    try {
        ElMessageBox.confirm(
            '确认要保存全局限额配置吗？',
            '确认',
            {
                confirmButtonText: '确认',
                cancelButtonText: '取消',
                type: 'warning',
            }
        ).then(async () => {
            loading.value = true
            const response = await fetch('/admin/global_limit/save', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    limits: limits.value,
                }),
            })
            const result = await response.json()
            if (result.code === 1) {
                ElMessage.success('保存成功')
                await loadLimits()
            } else {
                ElMessage.error(result.msg || '保存失败')
            }
        }).catch(() => {
            // 用户取消
        }).finally(() => {
            loading.value = false
        })
    } catch (error) {
        ElMessage.error('保存失败')
        console.error(error)
    }
}

// 恢复默认
const onReset = async () => {
    try {
        ElMessageBox.confirm(
            '确认要恢复为默认值吗？默认值为不限制。',
            '确认',
            {
                confirmButtonText: '确认',
                cancelButtonText: '取消',
                type: 'warning',
            }
        ).then(async () => {
            loading.value = true
            const response = await fetch('/admin/global_limit/reset', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                },
            })
            const result = await response.json()
            if (result.code === 1) {
                ElMessage.success('已恢复默认值')
                await loadLimits()
            } else {
                ElMessage.error(result.msg || '恢复失败')
            }
        }).catch(() => {
            // 用户取消
        }).finally(() => {
            loading.value = false
        })
    } catch (error) {
        ElMessage.error('恢复失败')
        console.error(error)
    }
}

onMounted(() => {
    loadLimits()
})
</script>

<style scoped>
.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.title {
    font-size: 16px;
    font-weight: bold;
}

.extra {
    display: flex;
    gap: 10px;
}
</style>
