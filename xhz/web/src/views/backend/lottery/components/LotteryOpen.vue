<template>
    <el-card shadow="never" class="quick-actions-card">
        <template #header>
            <span>开奖操作</span>
        </template>
        <div class="quick-actions-content">
            <!-- 选择期号 -->
            <div class="action-item">
                <div class="action-label">选择期号</div>
                <el-select
                    v-model="openLotteryForm.lotteryId"
                    placeholder="选择期号（可开奖）"
                    style="width: 100%"
                    clearable
                    filterable
                    @change="onLotteryIdChange"
                >
                    <el-option
                        v-for="lottery in closedLotteries"
                        :key="lottery.id"
                        :label="`${lottery.issue} (${getStatusText(lottery.status)})`"
                        :value="lottery.id"
                    />
                </el-select>
            </div>
            
            <!-- 上传开奖图片 -->
            <div class="action-item lottery-image-upload" style="margin-top: 20px">
                <div class="action-label">开奖图片</div>
                <FormItem
                    type="image"
                    v-model="openLotteryForm.image"
                    style="width: 100%"
                    :input-attr="{
                        limit: 1,
                        accept: 'image/*'
                    }"
                />
            </div>
            
            <!-- 选择开奖码号 -->
            <div class="action-item" style="margin-top: 20px">
                <div class="action-label">选择开奖码号</div>
                <FormItem
                    type="remoteSelect"
                    v-model="openLotteryForm.codeId"
                    :input-attr="{
                        pk: 'id',
                        field: 'code',
                        remoteUrl: '/admin/Codes/index',
                        params: {
                            limit: 50
                        }
                    }"
                    style="width: 100%"
                    placeholder="选择开奖码号"
                />
            </div>
            
            <!-- 自动创建新期数和开奖按钮 -->
            <div class="action-item" style="margin-top: 20px">
                <el-checkbox
                    v-model="openLotteryForm.autoCreateNewIssue"
                >
                    自动创建新期数
                </el-checkbox>
                <el-button
                    type="success"
                    @click="handleOpenLottery"
                    :loading="openLotteryLoading"
                    :disabled="!openLotteryForm.lotteryId || !openLotteryForm.codeId"
                    style="margin-left: auto; display: block; width: 100%; margin-top: 10px"
                >
                    确认开奖
                </el-button>
            </div>
        </div>
    </el-card>
</template>

<script setup lang="ts">
import { ref, computed, watch, inject } from 'vue'
import { useI18n } from 'vue-i18n'
import { ElMessage, ElMessageBox } from 'element-plus'
import FormItem from '/@/components/formItem/index.vue'
import { baTableApi } from '/@/api/common'

defineOptions({
    name: 'LotteryOpen',
})

const { t } = useI18n()

// 注入 baTable（从父组件），优先使用 lotteryBaTable，如果没有则使用 baTable
const lotteryBaTable = inject<any>('lotteryBaTable')
const baTable = inject<any>('baTable')
// 使用 lotteryBaTable 或 baTable
const tableInstance = lotteryBaTable || baTable

const openLotteryForm = ref({
    lotteryId: null as number | null,
    codeId: null as number | string | null,
    code: '' as string, // 存储选中的 code 值
    image: '' as string, // 开奖图片
    autoCreateNewIssue: true as boolean, // 是否自动创建新期数，默认勾选
})

// 加载状态
const openLotteryLoading = ref(false)

// 获取可以开奖的期号列表（状态为1,2,3的期号，用于开奖）
const closedLotteries = computed(() => {
    if (!tableInstance || !tableInstance.table || !tableInstance.table.data) {
        return []
    }
    return tableInstance.table.data.filter((item: any) => {
        return ['1', '2', '3'].includes(item.status)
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

// 监听期号变化，加载已上传的图片
const onLotteryIdChange = () => {
    if (openLotteryForm.value.lotteryId && tableInstance && tableInstance.table && tableInstance.table.data) {
        const lottery = tableInstance.table.data.find((item: any) => item.id === openLotteryForm.value.lotteryId)
        if (lottery && lottery.image) {
            openLotteryForm.value.image = lottery.image
        } else {
            openLotteryForm.value.image = ''
        }
    } else {
        openLotteryForm.value.image = ''
    }
}

// 监听 codeId 变化，获取对应的 code
watch(() => openLotteryForm.value.codeId, async (newCodeId) => {
    if (newCodeId) {
        try {
            // 根据 codeId 查询 codes 表获取 code
            const codesApi = new baTableApi('/admin/Codes/')
            const res = await codesApi.edit({ id: newCodeId })
            if (res.data && res.data.row) {
                openLotteryForm.value.code = res.data.row.code || ''
            }
        } catch (error) {
            console.error('获取码号失败:', error)
        }
    } else {
        openLotteryForm.value.code = ''
    }
})

// 开奖
const handleOpenLottery = async () => {
    if (!openLotteryForm.value.lotteryId) {
        ElMessage.warning('请先选择期号')
        return
    }
    
    if (!openLotteryForm.value.codeId || !openLotteryForm.value.code) {
        ElMessage.warning('请先选择开奖码号')
        return
    }
    
    if (!tableInstance) {
        ElMessage.error('表格未初始化')
        return
    }
    
    const autoCreateText = openLotteryForm.value.autoCreateNewIssue ? '（将自动创建新期数）' : ''
    
    try {
        await ElMessageBox.confirm(`确定要开奖吗？开奖码号：${openLotteryForm.value.code}${autoCreateText}`, '提示', {
            confirmButtonText: '确定',
            cancelButtonText: '取消',
            type: 'warning',
        })
        
        openLotteryLoading.value = true
        
        // 调用后端接口，传递 code（如 "02"）、图片和是否自动创建新期数
        const res = await tableInstance.api.postData('openLottery', {
            id: openLotteryForm.value.lotteryId,
            code: openLotteryForm.value.code, // 传递 code 值（如 "02"）
            image: openLotteryForm.value.image || '', // 传递开奖图片
            auto_create_new_issue: openLotteryForm.value.autoCreateNewIssue, // 传递是否自动创建新期数
        })
        
        ElMessage.success(res.msg || '开奖成功')
        
        // 如果自动创建了新期数，显示提示信息
        if (openLotteryForm.value.autoCreateNewIssue && res.data && res.data.newLottery) {
            ElMessage.info(`已自动创建新期数：${res.data.newLottery.issue}`)
        }
        
        // 刷新表格
        await tableInstance.getData()
        
        // 清空表单
        openLotteryForm.value.lotteryId = null
        openLotteryForm.value.codeId = null
        openLotteryForm.value.code = ''
        openLotteryForm.value.image = ''
        openLotteryForm.value.autoCreateNewIssue = true // 重置单选框为默认勾选状态
    } catch (error: any) {
        if (error !== 'cancel') {
            ElMessage.error(error.msg || '开奖失败')
        }
    } finally {
        openLotteryLoading.value = false
    }
}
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
        
        .lottery-image-upload {
            :deep(.el-upload--picture-card) {
                --el-upload-picture-card-size: 100px;
                width: 100px;
                height: 100px;
            }
            
            :deep(.el-upload-list__item) {
                width: 100px;
                height: 100px;
            }
        }
    }
}
</style>

