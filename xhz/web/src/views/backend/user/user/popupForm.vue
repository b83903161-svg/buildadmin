<template>
    <!-- 编辑对话框表单 -->
    <el-dialog
        v-if="baTable.form.operate === 'Edit'"
        class="ba-operate-dialog"
        :close-on-click-modal="false"
        :destroy-on-close="true"
        :model-value="true"
        @close="baTable.toggleForm"
    >
        <template #header>
            <div class="title" v-drag="['.ba-operate-dialog', '.el-dialog__header']" v-zoom="'.ba-operate-dialog'">
                {{ t('Edit') }}
            </div>
        </template>
        <el-scrollbar v-loading="baTable.form.loading" class="ba-table-form-scrollbar">
            <div
                class="ba-operate-form"
                :class="'ba-' + baTable.form.operate + '-form'"
                :style="config.layout.shrink ? '' : 'width: calc(100% - ' + baTable.form.labelWidth! / 2 + 'px)'"
            >
                <el-form
                    ref="formRef"
                    @keyup.enter="baTable.onSubmit(formRef)"
                    :model="baTable.form.items"
                    :label-position="config.layout.shrink ? 'top' : 'right'"
                    :label-width="baTable.form.labelWidth + 'px'"
                    :rules="rules"
                    v-if="!baTable.form.loading"
                >
                    <el-form-item prop="username" :label="t('user.user.User name')">
                        <el-input
                            v-model="baTable.form.items!.username"
                            type="string"
                            :placeholder="t('Please input field', { field: t('user.user.User name') + '(' + t('user.user.Login account') + ')' })"
                        ></el-input>
                    </el-form-item>
                    <el-form-item prop="nickname" :label="t('user.user.nickname')">
                        <el-input
                            v-model="baTable.form.items!.nickname"
                            type="string"
                            :placeholder="t('Please input field', { field: t('user.user.nickname') })"
                        ></el-input>
                    </el-form-item>
                    <FormItem
                        type="remoteSelect"
                        :label="t('user.user.group')"
                        v-model="baTable.form.items!.group_id"
                        prop="group_id"
                        :placeholder="t('user.user.group')"
                        :input-attr="{
                            params: { isTree: true, search: [{ field: 'status', val: '1', operator: 'eq' }] },
                            field: 'name',
                            remoteUrl: '/admin/user.Group/index',
                        }"
                    />
                    <FormItem :label="t('user.user.avatar')" type="image" v-model="baTable.form.items!.avatar" />
                    <el-form-item prop="email" :label="t('user.user.email')">
                        <el-input
                            v-model="baTable.form.items!.email"
                            type="string"
                            :placeholder="t('Please input field', { field: t('user.user.email') })"
                        ></el-input>
                    </el-form-item>
                    <el-form-item prop="mobile" :label="t('user.user.mobile')">
                        <el-input
                            v-model="baTable.form.items!.mobile"
                            type="string"
                            :placeholder="t('Please input field', { field: t('user.user.mobile') })"
                        ></el-input>
                    </el-form-item>
                    <FormItem
                        :label="t('user.user.Gender')"
                        v-model="baTable.form.items!.gender"
                        type="radio"
                        :input-attr="{
                            border: true,
                            content: { 0: t('Unknown'), 1: t('user.user.male'), 2: t('user.user.female') },
                        }"
                    />
                    <el-form-item :label="t('user.user.birthday')">
                        <el-date-picker
                            class="w100"
                            value-format="YYYY-MM-DD"
                            v-model="baTable.form.items!.birthday"
                            type="date"
                            :placeholder="t('Please select field', { field: t('user.user.birthday') })"
                        />
                    </el-form-item>
                    <el-form-item v-if="baTable.form.operate == 'Edit'" :label="t('user.user.balance')">
                        <el-input v-model="baTable.form.items!.money" readonly>
                            <template #append>
                                <el-button @click="changeAccount('money')">{{ t('user.user.Adjustment balance') }}</el-button>
                            </template>
                        </el-input>
                    </el-form-item>
                    <el-form-item v-if="baTable.form.operate == 'Edit'" :label="t('user.user.integral')">
                        <el-input v-model="baTable.form.items!.score" readonly>
                            <template #append>
                                <el-button @click="changeAccount('score')">{{ t('user.user.Adjust integral') }}</el-button>
                            </template>
                        </el-input>
                    </el-form-item>
                    <el-form-item prop="password" :label="t('user.user.password')">
                        <el-input
                            v-model="baTable.form.items!.password"
                            type="password"
                            autocomplete="new-password"
                            :placeholder="
                                baTable.form.operate == 'Add'
                                    ? t('Please input field', { field: t('user.user.password') })
                                    : t('user.user.Please leave blank if not modified')
                            "
                        ></el-input>
                    </el-form-item>
                    <el-form-item prop="motto" :label="t('user.user.Personal signature')">
                        <el-input
                            @keyup.enter.stop=""
                            @keyup.ctrl.enter="baTable.onSubmit(formRef)"
                            v-model="baTable.form.items!.motto"
                            type="textarea"
                            :placeholder="t('Please input field', { field: t('user.user.Personal signature') })"
                        ></el-input>
                    </el-form-item>
                    <FormItem
                        :label="t('State')"
                        v-model="baTable.form.items!.status"
                        type="radio"
                        :input-attr="{
                            border: true,
                            content: { disable: t('Disable'), enable: t('Enable') },
                        }"
                    />
                </el-form>
            </div>
        </el-scrollbar>
        <template #footer>
            <div :style="'width: calc(100% - ' + baTable.form.labelWidth! / 1.8 + 'px)'">
                <el-button @click="baTable.toggleForm('')">{{ t('Cancel') }}</el-button>
                <el-button v-blur :loading="baTable.form.submitLoading" @click="baTable.onSubmit(formRef)" type="primary">
                    {{ baTable.form.operateIds && baTable.form.operateIds.length > 1 ? t('Save and edit next item') : t('Save') }}
                </el-button>
            </div>
        </template>
    </el-dialog>

    <!-- 新增对话框表单（左右分栏：左边用户，右边代理） -->
    <el-dialog
        v-else-if="baTable.form.operate === 'Add'"
        class="ba-operate-dialog add-form-dialog"
        :close-on-click-modal="false"
        :destroy-on-close="true"
        :model-value="true"
        @close="baTable.toggleForm"
        width="1200px"
    >
        <template #header>
            <div class="title" v-drag="['.ba-operate-dialog', '.el-dialog__header']" v-zoom="'.ba-operate-dialog'">
                {{ t('Add') }} - 新增用户/代理
            </div>
        </template>
        <el-scrollbar v-loading="baTable.form.loading" class="ba-table-form-scrollbar">
            <div class="add-form-container">
                <!-- 左边：新增用户 -->
                <div class="form-section form-section-user">
                    <div class="section-header">
                        <el-icon><User /></el-icon>
                        <span class="section-title">新增用户（会员）</span>
                    </div>
                    <el-form
                        ref="userFormRef"
                        @keyup.enter="onSubmitUser"
                        :model="userForm"
                        :label-position="config.layout.shrink ? 'top' : 'right'"
                        :label-width="baTable.form.labelWidth + 'px'"
                        :rules="userRules"
                        v-if="!baTable.form.loading"
                    >
                        <el-form-item prop="username" :label="t('user.user.User name')">
                            <el-input
                                v-model="userForm.username"
                                type="string"
                                :placeholder="t('Please input field', { field: t('user.user.User name') + '(' + t('user.user.Login account') + ')' })"
                            ></el-input>
                        </el-form-item>
                        <el-form-item prop="nickname" :label="t('user.user.nickname')">
                            <el-input
                                v-model="userForm.nickname"
                                type="string"
                                :placeholder="t('Please input field', { field: t('user.user.nickname') })"
                            ></el-input>
                        </el-form-item>
                        <FormItem
                            type="remoteSelect"
                            :label="t('user.user.group')"
                            v-model="userForm.group_id"
                            prop="group_id"
                            :placeholder="t('user.user.group')"
                            :input-attr="{
                                params: { isTree: true, search: [{ field: 'status', val: '1', operator: 'eq' }] },
                                field: 'name',
                                remoteUrl: '/admin/user.Group/index',
                            }"
                        />
                        <FormItem :label="t('user.user.avatar')" type="image" v-model="userForm.avatar" />
                        <el-form-item prop="email" :label="t('user.user.email')">
                            <el-input
                                v-model="userForm.email"
                                type="string"
                                :placeholder="t('Please input field', { field: t('user.user.email') })"
                            ></el-input>
                        </el-form-item>
                        <el-form-item prop="mobile" :label="t('user.user.mobile')">
                            <el-input
                                v-model="userForm.mobile"
                                type="string"
                                :placeholder="t('Please input field', { field: t('user.user.mobile') })"
                            ></el-input>
                        </el-form-item>
                        <FormItem
                            :label="t('user.user.Gender')"
                            v-model="userForm.gender"
                            type="radio"
                            :input-attr="{
                                border: true,
                                content: { 0: t('Unknown'), 1: t('user.user.male'), 2: t('user.user.female') },
                            }"
                        />
                        <el-form-item prop="password" :label="t('user.user.password')">
                            <el-input
                                v-model="userForm.password"
                                type="password"
                                autocomplete="new-password"
                                :placeholder="t('Please input field', { field: t('user.user.password') })"
                            ></el-input>
                        </el-form-item>
                        <el-form-item prop="motto" :label="t('user.user.Personal signature')">
                            <el-input
                                @keyup.enter.stop=""
                                @keyup.ctrl.enter="onSubmitUser"
                                v-model="userForm.motto"
                                type="textarea"
                                :placeholder="t('Please input field', { field: t('user.user.Personal signature') })"
                            ></el-input>
                        </el-form-item>
                        <FormItem
                            :label="t('State')"
                            v-model="userForm.status"
                            type="radio"
                            :input-attr="{
                                border: true,
                                content: { disable: t('Disable'), enable: t('Enable') },
                            }"
                        />
                    </el-form>
                    <div class="section-footer">
                        <el-button @click="baTable.toggleForm('')">{{ t('Cancel') }}</el-button>
                        <el-button v-blur :loading="userSubmitting" @click="onSubmitUser" type="primary">
                            {{ t('Save') }}用户
                        </el-button>
                    </div>
                </div>

                <!-- 右边：新增代理 -->
                <div class="form-section form-section-agent">
                    <div class="section-header">
                        <el-icon><UserFilled /></el-icon>
                        <span class="section-title">新增代理</span>
                    </div>
                    <el-alert
                        v-if="canCreateAgentLevel"
                        type="info"
                        :closable="false"
                        style="margin-bottom: 15px;"
                    >
                        <template #title>
                            <span>提示：您当前可以创建<strong>{{ agentLevelText }}</strong>，请选择对应的角色组</span>
                        </template>
                    </el-alert>
                    <el-alert
                        v-else-if="currentAdminLevel !== null && currentAdminLevel >= 3"
                        type="warning"
                        :closable="false"
                        style="margin-bottom: 15px;"
                    >
                        <template #title>
                            <span>三级代理不能创建下级代理</span>
                        </template>
                    </el-alert>
                    <el-form
                        ref="agentFormRef"
                        @keyup.enter="onSubmitAgent"
                        :model="agentForm"
                        :label-position="config.layout.shrink ? 'top' : 'right'"
                        :label-width="baTable.form.labelWidth + 'px'"
                        :rules="agentRules"
                        v-if="!baTable.form.loading"
                    >
                        <FormItem
                            :label="t('auth.admin.username')"
                            v-model="agentForm.username"
                            type="string"
                            prop="username"
                            :placeholder="t('auth.admin.Administrator login')"
                        />
                        <FormItem
                            :label="t('auth.admin.nickname')"
                            v-model="agentForm.nickname"
                            type="string"
                            prop="nickname"
                            :placeholder="t('Please input field', { field: t('auth.admin.nickname') })"
                        />
                        <FormItem
                            :label="t('auth.admin.group')"
                            v-model="agentForm.group_arr"
                            prop="group_arr"
                            type="remoteSelect"
                            :key="'agent-group-' + agentFormKey"
                            :input-attr="{
                                multiple: true,
                                params: { 
                                    isTree: true, 
                                    absoluteAuth: 1,
                                    filterAgentLevel: true
                                },
                                field: 'name',
                                remoteUrl: '/admin/auth.Group/index',
                                placeholder: t('Click select'),
                            }"
                        />
                        <FormItem :label="t('auth.admin.avatar')" type="image" v-model="agentForm.avatar" />
                        <FormItem
                            :label="t('auth.admin.email')"
                            prop="email"
                            v-model="agentForm.email"
                            type="string"
                            :placeholder="t('Please input field', { field: t('auth.admin.email') })"
                        />
                        <FormItem
                            :label="t('auth.admin.mobile')"
                            prop="mobile"
                            v-model="agentForm.mobile"
                            type="string"
                            :placeholder="t('Please input field', { field: t('auth.admin.mobile') })"
                        />
                        <FormItem
                            :label="t('auth.admin.Password')"
                            prop="password"
                            v-model="agentForm.password"
                            type="password"
                            :input-attr="{ autocomplete: 'new-password' }"
                            :placeholder="t('Please input field', { field: t('auth.admin.Password') })"
                        />
                        <el-form-item prop="motto" :label="t('auth.admin.Personal signature')">
                            <el-input
                                @keyup.enter.stop=""
                                @keyup.ctrl.enter="onSubmitAgent"
                                v-model="agentForm.motto"
                                type="textarea"
                                :placeholder="t('Please input field', { field: t('auth.admin.Personal signature') })"
                            ></el-input>
                        </el-form-item>
                        <FormItem
                            :label="t('State')"
                            v-model="agentForm.status"
                            type="radio"
                            :input-attr="{
                                border: true,
                                content: { disable: t('Disable'), enable: t('Enable') },
                            }"
                        />
                    </el-form>
                    <div class="section-footer">
                        <el-button @click="baTable.toggleForm('')">{{ t('Cancel') }}</el-button>
                        <el-button v-blur :loading="agentSubmitting" @click="onSubmitAgent" type="primary" :disabled="!canCreateAgentLevel">
                            {{ t('Save') }}代理
                        </el-button>
                    </div>
                </div>
            </div>
        </el-scrollbar>
    </el-dialog>
</template>

<script setup lang="ts">
import { reactive, inject, watch, useTemplateRef, computed, ref, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import type baTableClass from '/@/utils/baTable'
import { regularPassword } from '/@/utils/validate'
import type { FormItemRule } from 'element-plus'
import FormItem from '/@/components/formItem/index.vue'
import router from '/@/router/index'
import { buildValidatorData } from '/@/utils/validate'
import { useConfig } from '/@/stores/config'
import { User, UserFilled } from '@element-plus/icons-vue'
import createAxios from '/@/utils/axios'
import { baTableApi } from '/@/api/common'

const config = useConfig()
const formRef = useTemplateRef('formRef')
const userFormRef = useTemplateRef('userFormRef')
const agentFormRef = useTemplateRef('agentFormRef')
const baTable = inject('baTable') as baTableClass
const axiosInstance = createAxios()
const adminApi = new baTableApi('/admin/auth.Admin/')

const { t } = useI18n()

// 代理级别相关
const agentGroupMap: Record<number, number> = {
    1: 5,  // 一级代理 -> group_id=5
    2: 6,  // 二级代理 -> group_id=6
    3: 7,  // 三级代理 -> group_id=7
}

const currentAdminLevel = ref<number | null>(null)
const canCreateAgentLevel = computed(() => {
    if (currentAdminLevel.value === null) return null
    if (currentAdminLevel.value === 0) return 1 // 超管可以创建一级代理
    if (currentAdminLevel.value >= 3) return null // 三级代理不能创建下级
    return currentAdminLevel.value + 1 // 一级创建二级，二级创建三级
})

const agentLevelText = computed(() => {
    const level = canCreateAgentLevel.value
    if (level === null) return ''
    const levelNames: Record<number, string> = {
        1: '一级代理',
        2: '二级代理',
        3: '三级代理',
    }
    return levelNames[level] || ''
})

// 用户表单
const userForm = reactive({
    username: '',
    nickname: '',
    group_id: '',
    avatar: '',
    email: '',
    mobile: '',
    gender: 0,
    password: '',
    motto: '',
    status: 'enable',
})

// 代理表单
const agentForm = reactive({
    username: '',
    nickname: '',
    group_arr: [] as number[],
    avatar: '',
    email: '',
    mobile: '',
    password: '',
    motto: '',
    status: 'enable',
})

const agentFormKey = ref(0) // 用于强制刷新代理角色组选择器

// 提交状态
const userSubmitting = ref(false)
const agentSubmitting = ref(false)

// 用户表单验证规则
const userRules: Partial<Record<string, FormItemRule[]>> = reactive({
    username: [buildValidatorData({ name: 'required', title: t('user.user.User name') }), buildValidatorData({ name: 'account' })],
    nickname: [buildValidatorData({ name: 'required', title: t('user.user.nickname') })],
    group_id: [buildValidatorData({ name: 'required', message: t('Please select field', { field: t('user.user.group') }) })],
    email: [buildValidatorData({ name: 'email', title: t('user.user.email') })],
    mobile: [buildValidatorData({ name: 'mobile' })],
    password: [
        {
            validator: (rule: any, val: string, callback: Function) => {
                if (!val) {
                    return callback(new Error(t('Please input field', { field: t('user.user.password') })))
                }
                if (!regularPassword(val)) {
                    return callback(new Error(t('validate.Please enter the correct password')))
                }
                return callback()
            },
            trigger: 'blur',
        },
    ],
})

// 代理表单验证规则
const agentRules: Partial<Record<string, FormItemRule[]>> = reactive({
    username: [buildValidatorData({ name: 'required', title: t('auth.admin.username') }), buildValidatorData({ name: 'account' })],
    nickname: [buildValidatorData({ name: 'required', title: t('auth.admin.nickname') })],
    group_arr: [buildValidatorData({ name: 'required', message: t('Please select field', { field: t('auth.admin.group') }) })],
    email: [buildValidatorData({ name: 'email', message: t('Please enter the correct field', { field: t('auth.admin.email') }) })],
    mobile: [buildValidatorData({ name: 'mobile', message: t('Please enter the correct field', { field: t('auth.admin.mobile') }) })],
    password: [
        {
            validator: (rule: any, val: string, callback: Function) => {
                if (!val) {
                    return callback(new Error(t('Please input field', { field: t('auth.admin.Password') })))
                }
                if (!regularPassword(val)) {
                    return callback(new Error(t('validate.Please enter the correct password')))
                }
                return callback()
            },
            trigger: 'blur',
        },
    ],
})

// 编辑表单验证规则（保持原有逻辑）
const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    username: [buildValidatorData({ name: 'required', title: t('user.user.User name') }), buildValidatorData({ name: 'account' })],
    nickname: [buildValidatorData({ name: 'required', title: t('user.user.nickname') })],
    group_id: [buildValidatorData({ name: 'required', message: t('Please select field', { field: t('user.user.group') }) })],
    email: [buildValidatorData({ name: 'email', title: t('user.user.email') })],
    mobile: [buildValidatorData({ name: 'mobile' })],
    password: [
        {
            validator: (rule: any, val: string, callback: Function) => {
                if (baTable.form.operate == 'Add') {
                    if (!val) {
                        return callback(new Error(t('Please input field', { field: t('user.user.password') })))
                    }
                } else {
                    if (!val) {
                        return callback()
                    }
                }
                if (!regularPassword(val)) {
                    return callback(new Error(t('validate.Please enter the correct password')))
                }
                return callback()
            },
            trigger: 'blur',
        },
    ],
})

const changeAccount = (type: string) => {
    baTable.toggleForm()
    router.push({
        name: type == 'money' ? 'user/moneyLog' : 'user/scoreLog',
        query: {
            user_id: baTable.form.items!.id,
        },
    })
}

// 获取当前管理员级别
const loadAdminLevel = async () => {
    try {
        const res = await axiosInstance.get('/admin/AgentMoney/myBalance')
        if (res.data.code === 1) {
            currentAdminLevel.value = res.data.data.level ?? (res.data.data.is_super ? 0 : null)
        }
    } catch (e) {
        console.error('获取管理员级别失败', e)
    }
}

// 提交用户表单
const onSubmitUser = async () => {
    if (!userFormRef.value) return
    
    userFormRef.value.validate(async (valid: boolean) => {
        if (valid) {
            userSubmitting.value = true
            try {
                const res = await baTable.api.postData('add', userForm)
                if (res.code === 1) {
                    // 重置表单
                    Object.assign(userForm, {
                        username: '',
                        nickname: '',
                        group_id: '',
                        avatar: '',
                        email: '',
                        mobile: '',
                        gender: 0,
                        password: '',
                        motto: '',
                        status: 'enable',
                    })
                    baTable.getData()
                    // 不关闭弹窗，方便继续添加
                }
            } catch (e: any) {
                console.error('创建用户失败', e)
            } finally {
                userSubmitting.value = false
            }
        }
    })
}

// 提交代理表单
const onSubmitAgent = async () => {
    if (!agentFormRef.value || !canCreateAgentLevel.value) return
    
    agentFormRef.value.validate(async (valid: boolean) => {
        if (valid) {
            agentSubmitting.value = true
            try {
                const res = await adminApi.postData('add', agentForm)
                if (res.code === 1) {
                    // 重置表单
                    Object.assign(agentForm, {
                        username: '',
                        nickname: '',
                        group_arr: [],
                        avatar: '',
                        email: '',
                        mobile: '',
                        password: '',
                        motto: '',
                        status: 'enable',
                    })
                    agentFormKey.value++ // 刷新角色组选择器
                    baTable.getData()
                    // 不关闭弹窗，方便继续添加
                }
            } catch (e: any) {
                console.error('创建代理失败', e)
            } finally {
                agentSubmitting.value = false
            }
        }
    })
}

watch(
    () => baTable.form.operate,
    (newVal) => {
        if (newVal === 'Add') {
            // 重置表单
            Object.assign(userForm, {
                username: '',
                nickname: '',
                group_id: '',
                avatar: '',
                email: '',
                mobile: '',
                gender: 0,
                password: '',
                motto: '',
                status: 'enable',
            })
            Object.assign(agentForm, {
                username: '',
                nickname: '',
                group_arr: [],
                avatar: '',
                email: '',
                mobile: '',
                password: '',
                motto: '',
                status: 'enable',
            })
            agentFormKey.value++
            loadAdminLevel()
        } else {
            rules.password![0].required = newVal == 'Add'
        }
    }
)

onMounted(() => {
    loadAdminLevel()
})
</script>

<style scoped lang="scss">
.avatar-uploader {
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    border-radius: var(--el-border-radius-small);
    box-shadow: var(--el-box-shadow-light);
    border: 1px dashed var(--el-border-color);
    cursor: pointer;
    overflow: hidden;
    width: 110px;
    height: 110px;
}
.avatar-uploader:hover {
    border-color: var(--el-color-primary);
}
.avatar {
    width: 110px;
    height: 110px;
    display: block;
}
.image-slot {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 100%;
}

// 新增表单容器（左右分栏）
.add-form-container {
    display: flex;
    gap: 20px;
    padding: 20px;
    min-height: 500px;
}

.form-section {
    flex: 1;
    padding: 20px;
    border: 1px solid #e4e7ed;
    border-radius: 8px;
    background-color: #fafafa;
    
    &.form-section-user {
        border-left: 4px solid #409eff;
    }
    
    &.form-section-agent {
        border-left: 4px solid #67c23a;
    }
}

.section-header {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 20px;
    padding-bottom: 15px;
    border-bottom: 2px solid #e4e7ed;
    
    .el-icon {
        font-size: 20px;
        color: #409eff;
    }
    
    .section-title {
        font-size: 18px;
        font-weight: bold;
        color: #303133;
    }
}

.form-section-agent .section-header .el-icon {
    color: #67c23a;
}

.section-footer {
    margin-top: 20px;
    padding-top: 15px;
    border-top: 1px solid #e4e7ed;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
}

// 响应式布局
@media (max-width: 1200px) {
    .add-form-container {
        flex-direction: column;
    }
    
    .form-section {
        width: 100%;
    }
}
</style>
