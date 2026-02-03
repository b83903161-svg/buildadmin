<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'quickSearch']"
            :quick-search-placeholder="'搜索用户名/昵称'"
        >
            <el-button type="primary" @click="handleGenerateUser" :loading="generateLoading" class="table-header-operate">
                <Icon name="fa fa-user-plus" />
                <span class="table-header-operate-text">快速生成</span>
            </el-button>
        </TableHeader>

        <!-- 表格 -->
        <!-- 要使用`el-table`组件原有的属性，直接加在Table标签上即可 -->
        <Table />

        <!-- 表单 -->
        <PopupForm />

        <!-- 上分弹窗 -->
        <el-dialog v-model="upperDialogVisible" title="给用户上分" width="400px">
            <el-form :model="upperLowerForm" label-width="100px">
                <el-form-item label="用户">
                    <span>{{ currentUser?.nickname || currentUser?.username }} (ID:{{ currentUser?.id }})</span>
                </el-form-item>
                <el-form-item label="当前余额">
                    <span style="color: #67c23a; font-weight: bold;">{{ (currentUser?.money / 100).toFixed(2) }} 元</span>
                </el-form-item>
                <el-form-item label="上分金额" required>
                    <el-input-number v-model="upperLowerForm.money" :min="1" :max="9999999" :precision="2" style="width: 100%;" />
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="upperDialogVisible = false">取消</el-button>
                <el-button type="success" @click="doDirectUpper" :loading="upperLowerLoading">确认上分</el-button>
            </template>
        </el-dialog>

        <!-- 下分弹窗 -->
        <el-dialog v-model="lowerDialogVisible" title="给用户下分" width="400px">
            <el-form :model="upperLowerForm" label-width="100px">
                <el-form-item label="用户">
                    <span>{{ currentUser?.nickname || currentUser?.username }} (ID:{{ currentUser?.id }})</span>
                </el-form-item>
                <el-form-item label="当前余额">
                    <span style="color: #67c23a; font-weight: bold;">{{ (currentUser?.money / 100).toFixed(2) }} 元</span>
                </el-form-item>
                <el-form-item label="下分金额" required>
                    <el-input-number v-model="upperLowerForm.money" :min="1" :max="9999999" :precision="2" style="width: 100%;" />
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="lowerDialogVisible = false">取消</el-button>
                <el-button type="warning" @click="doDirectLower" :loading="upperLowerLoading">确认下分</el-button>
            </template>
        </el-dialog>

        <!-- 用户信息弹窗 -->
        <el-dialog v-model="userInfoDialogVisible" title="用户生成成功" width="500px" :close-on-click-modal="false">
            <div class="user-info-content">
                <div class="info-item">
                    <span class="info-label">用户名：</span>
                    <span class="info-value">{{ userInfo.username }}</span>
                    <el-button size="small" type="primary" text @click="copyToClipboard(`用户名:${userInfo.username}`)">
                        <Icon name="fa fa-copy" />
                        复制
                    </el-button>
                </div>
                <div class="info-item">
                    <span class="info-label">密码：</span>
                    <span class="info-value">{{ userInfo.password }}</span>
                    <el-button size="small" type="primary" text @click="copyToClipboard(`密码:${userInfo.password}`)">
                        <Icon name="fa fa-copy" />
                        复制
                    </el-button>
                </div>
                <div class="info-item">
                    <span class="info-label">链接：</span>
                    <span class="info-value link-text">{{ userInfo.link }}</span>
                    <el-button size="small" type="primary" text @click="copyToClipboard(`链接:${userInfo.link}`)">
                        <Icon name="fa fa-copy" />
                        复制
                    </el-button>
                </div>
            </div>
            <div class="user-info-all">
                <el-button type="primary" @click="copyAllInfo">一键复制全部信息</el-button>
            </div>
            <template #footer>
                <el-button @click="userInfoDialogVisible = false">关闭</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { provide, ref } from 'vue'
import baTableClass from '/@/utils/baTable'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import { ElMessage, ElMessageBox } from 'element-plus'
import type { OptButton } from '/@/components/table'

defineOptions({
    name: 'user/user',
})

const { t } = useI18n()
const generateLoading = ref(false)
const generateRobotLoading = ref(false)
const userApi = new baTableApi('/admin/user.User/')
const userInfoDialogVisible = ref(false)
const userInfo = ref({
    username: '',
    password: '',
    link: '',
})

// 上分/下分相关
const upperDialogVisible = ref(false)
const lowerDialogVisible = ref(false)
const currentUser = ref<any>(null)
const upperLowerForm = ref({ money: 100 })
const upperLowerLoading = ref(false)

// 复制到剪贴板
const copyToClipboard = async (text: string) => {
    try {
        await navigator.clipboard.writeText(text)
        ElMessage.success('复制成功')
    } catch (err) {
        // 降级方案：使用传统方法
        const textarea = document.createElement('textarea')
        textarea.value = text
        textarea.style.position = 'fixed'
        textarea.style.opacity = '0'
        document.body.appendChild(textarea)
        textarea.select()
        try {
            document.execCommand('copy')
            ElMessage.success('复制成功')
        } catch (e) {
            ElMessage.error('复制失败，请手动复制')
        }
        document.body.removeChild(textarea)
    }
}

// 复制链接按钮
const copyLinkButton: OptButton = {
    render: 'tipButton',
    name: 'copy-link',
    title: '复制链接',
    text: '',
    type: 'info',
    icon: 'fa fa-copy',
    class: 'table-row-copy-link',
    disabledTip: false,
    click: (row: TableRow) => {
        const link = row.link || ''
        if (!link) {
            ElMessage.warning('该用户没有链接')
            return
        }
        copyToClipboard(link)
    },
}

// 上分按钮
const upperButton: OptButton = {
    render: 'tipButton',
    name: 'upper',
    title: '上分',
    type: 'success',
    icon: 'fa fa-plus',
    click: (row: TableRow) => {
        currentUser.value = row
        upperLowerForm.value = { money: 100 }
        upperDialogVisible.value = true
    },
}

// 下分按钮
const lowerButton: OptButton = {
    render: 'tipButton',
    name: 'lower',
    title: '下分',
    type: 'warning',
    icon: 'fa fa-minus',
    click: (row: TableRow) => {
        currentUser.value = row
        upperLowerForm.value = { money: 100 }
        lowerDialogVisible.value = true
    },
}

// 定义操作按钮（简化版：只保留核心操作）
const optButtons: OptButton[] = [
    upperButton,
    lowerButton,
    ...defaultOptButtons(['edit', 'delete']),
]

const baTable = new baTableClass(
    new baTableApi('/admin/user.User/'),
    {
        column: [
            { type: 'selection', align: 'center', operator: false },
            { label: 'ID', prop: 'id', align: 'center', width: 70 },
            { label: '用户名', prop: 'username', align: 'center', operator: 'LIKE', operatorPlaceholder: '搜索用户名' },
            { label: '昵称', prop: 'nickname', align: 'center', operator: 'LIKE', operatorPlaceholder: '搜索昵称' },
            {
                label: '余额',
                prop: 'money',
                align: 'center',
                width: 120,
                render: 'tag',
                renderFormatter: (row: TableRow) => {
                    const money = parseFloat(row.money || 0) / 100;
                    return `¥${money.toFixed(2)}`;
                },
                custom: () => 'success',
            },
            {
                label: '代理',
                prop: 'admin.nickname',
                align: 'center',
                width: 120,
                render: 'tag',
                renderFormatter: (row: TableRow) => {
                    return row.admin?.nickname || row.admin?.username || '-';
                },
            },
            {
                label: '状态',
                prop: 'status',
                align: 'center',
                width: 100,
                render: 'tag',
                custom: { disable: 'danger', enable: 'success' },
                replaceValue: { disable: '禁用', enable: '正常' },
            },
            {
                label: '操作',
                align: 'center',
                width: '180',
                render: 'buttons',
                buttons: optButtons,
                operator: false,
            },
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: {
            gender: 0,
            money: '0',
            score: '0',
            status: 'enable',
        },
    }
)

baTable.mount()
baTable.getData()

provide('baTable', baTable)

// 直接上分
const doDirectUpper = async () => {
    if (!currentUser.value || upperLowerForm.value.money <= 0) {
        ElMessage.warning('请输入正确的金额')
        return
    }
    
    upperLowerLoading.value = true
    try {
        const res = await userApi.postData('directUpper', {
            user_id: currentUser.value.id,
            money: upperLowerForm.value.money,
        }, { url: '/admin/Upperlower/directUpper' })
        
        if (res.code === 1) {
            ElMessage.success(res.msg || '上分成功')
            upperDialogVisible.value = false
            baTable.getData()
        } else {
            ElMessage.error(res.msg || '上分失败')
        }
    } catch (e: any) {
        ElMessage.error(e.message || '请求失败')
    } finally {
        upperLowerLoading.value = false
    }
}

// 直接下分
const doDirectLower = async () => {
    if (!currentUser.value || upperLowerForm.value.money <= 0) {
        ElMessage.warning('请输入正确的金额')
        return
    }
    
    upperLowerLoading.value = true
    try {
        const res = await userApi.postData('directLower', {
            user_id: currentUser.value.id,
            money: upperLowerForm.value.money,
        }, { url: '/admin/Upperlower/directLower' })
        
        if (res.code === 1) {
            ElMessage.success(res.msg || '下分成功')
            lowerDialogVisible.value = false
            baTable.getData()
        } else {
            ElMessage.error(res.msg || '下分失败')
        }
    } catch (e: any) {
        ElMessage.error(e.message || '请求失败')
    } finally {
        upperLowerLoading.value = false
    }
}

// 生成随机用户
const handleGenerateUser = async () => {
    try {
        await ElMessageBox.confirm('确定要生成一个随机用户吗？', '提示', {
            confirmButtonText: '确定',
            cancelButtonText: '取消',
            type: 'info',
        })

        generateLoading.value = true
        const res = await userApi.postData('generate', {})

        if (res.code === 1) {
            // 保存用户信息
            userInfo.value = {
                username: res.data.username || '',
                password: res.data.password || '',
                link: res.data.link || '',
            }
            // 显示弹窗
            userInfoDialogVisible.value = true
            // 刷新表格数据
            baTable.getData()
        } else {
            ElMessage.error(res.msg || '生成用户失败')
        }
    } catch (error: any) {
        if (error !== 'cancel') {
            ElMessage.error(error.msg || '生成用户失败')
        }
    } finally {
        generateLoading.value = false
    }
}

// 复制全部信息
const copyAllInfo = () => {
    const allInfo = `用户名:${userInfo.value.username}\n密码:${userInfo.value.password}\n链接:${userInfo.value.link}`
    copyToClipboard(allInfo)
}

// 生成机器人
const handleGenerateRobot = async () => {
    try {
        await ElMessageBox.confirm('确定要生成一个机器人用户吗？', '提示', {
            confirmButtonText: '确定',
            cancelButtonText: '取消',
            type: 'info',
        })

        generateRobotLoading.value = true
        const res = await userApi.postData('generateRobot', {})

        if (res.code === 1) {
            // 保存用户信息
            userInfo.value = {
                username: res.data.username || '',
                password: res.data.password || '',
                link: res.data.link || '',
            }
            // 显示弹窗
            userInfoDialogVisible.value = true
            // 刷新表格数据
            baTable.getData()
        } else {
            ElMessage.error(res.msg || '生成机器人失败')
        }
    } catch (error: any) {
        if (error !== 'cancel') {
            ElMessage.error(error.msg || '生成机器人失败')
        }
    } finally {
        generateRobotLoading.value = false
    }
}
</script>

<style scoped lang="scss">
.user-info-content {
    .info-item {
        display: flex;
        align-items: center;
        margin-bottom: 16px;
        padding: 12px;
        background-color: #f5f7fa;
        border-radius: 4px;

        .info-label {
            font-weight: 600;
            min-width: 60px;
            color: #606266;
        }

        .info-value {
            flex: 1;
            margin: 0 12px;
            word-break: break-all;
            color: #303133;

            &.link-text {
                font-size: 12px;
                color: #409eff;
            }
        }

        .el-button {
            flex-shrink: 0;
        }
    }
}

.user-info-all {
    margin-top: 20px;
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

// 统一按钮样式
.table-header-operate {
    margin-left: 10px;
}
</style>
