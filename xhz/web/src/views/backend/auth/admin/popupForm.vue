<template>
    <!-- 对话框表单 -->
    <el-dialog
        class="ba-operate-dialog"
        :close-on-click-modal="false"
        :model-value="['Add', 'Edit'].includes(baTable.form.operate!)"
        @close="baTable.toggleForm"
        :destroy-on-close="true"
    >
        <template #header>
            <div class="title" v-drag="['.ba-operate-dialog', '.el-dialog__header']" v-zoom="'.ba-operate-dialog'">
                {{ baTable.form.operate ? t(baTable.form.operate) : '' }}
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
                    <FormItem
                        :label="t('auth.admin.username')"
                        v-model="baTable.form.items!.username"
                        type="string"
                        prop="username"
                        :placeholder="t('auth.admin.Administrator login')"
                    />
                    <FormItem
                        :label="t('auth.admin.nickname')"
                        v-model="baTable.form.items!.nickname"
                        type="string"
                        prop="nickname"
                        :placeholder="t('Please input field', { field: t('auth.admin.nickname') })"
                    />
                    <FormItem
                        :label="t('auth.admin.group')"
                        v-model="baTable.form.items!.group_arr"
                        prop="group_arr"
                        type="remoteSelect"
                        :key="'group-' + baTable.form.items!.id + '-' + baTable.form.operate"
                        :input-attr="{
                            multiple: true,
                            params: { 
                                isTree: true, 
                                absoluteAuth: adminInfo.id == baTable.form.items!.id ? 0 : 1,
                                // 创建代理时，根据当前代理级别过滤可选的角色组
                                ...(baTable.form.operate === 'Add' ? { filterAgentLevel: true } : {})
                            },
                            field: 'name',
                            remoteUrl: '/admin/auth.Group/index',
                            placeholder: t('Click select'),
                        }"
                    />
                    <!-- 创建代理时的提示 -->
                    <el-alert
                        v-if="baTable.form.operate === 'Add' && canCreateAgentLevel"
                        type="info"
                        :closable="false"
                        style="margin-bottom: 15px;"
                    >
                        <template #title>
                            <span>提示：您当前可以创建<strong>{{ agentLevelText }}</strong>，请选择对应的角色组</span>
                        </template>
                    </el-alert>
                    <FormItem :label="t('auth.admin.avatar')" type="image" v-model="baTable.form.items!.avatar" />
                    <FormItem
                        :label="t('auth.admin.email')"
                        prop="email"
                        v-model="baTable.form.items!.email"
                        type="string"
                        :placeholder="t('Please input field', { field: t('auth.admin.email') })"
                    />
                    <FormItem
                        :label="t('auth.admin.mobile')"
                        prop="mobile"
                        v-model="baTable.form.items!.mobile"
                        type="string"
                        :placeholder="t('Please input field', { field: t('auth.admin.mobile') })"
                    />
                    <FormItem
                        :label="t('auth.admin.Password')"
                        prop="password"
                        v-model="baTable.form.items!.password"
                        type="password"
                        :input-attr="{ autocomplete: 'new-password' }"
                        :placeholder="
                            baTable.form.operate == 'Add'
                                ? t('Please input field', { field: t('auth.admin.Password') })
                                : t('auth.admin.Please leave blank if not modified')
                        "
                    />
                    <el-form-item prop="motto" :label="t('auth.admin.Personal signature')">
                        <el-input
                            @keyup.enter.stop=""
                            @keyup.ctrl.enter="baTable.onSubmit(formRef)"
                            v-model="baTable.form.items!.motto"
                            type="textarea"
                            :placeholder="t('Please input field', { field: t('auth.admin.Personal signature') })"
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
</template>

<script setup lang="ts">
import { reactive, inject, watch, useTemplateRef, computed, ref, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import type baTableClass from '/@/utils/baTable'
import { regularPassword, buildValidatorData } from '/@/utils/validate'
import type { FormItemRule } from 'element-plus'
import FormItem from '/@/components/formItem/index.vue'
import { useAdminInfo } from '/@/stores/adminInfo'
import { useConfig } from '/@/stores/config'
import createAxios from '/@/utils/axios'

const config = useConfig()
const adminInfo = useAdminInfo()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass
const axiosInstance = createAxios()

const { t } = useI18n()

// 代理级别映射
const agentGroupMap: Record<number, number> = {
    1: 5,  // 一级代理 -> group_id=5
    2: 6,  // 二级代理 -> group_id=6
    3: 7,  // 三级代理 -> group_id=7
}

// 当前管理员级别和可创建的代理级别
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

// 获取当前管理员级别
const loadAdminLevel = async () => {
    try {
        const res = await axiosInstance.get('/admin/AgentMoney/myBalance')
        if (res.data.code === 1) {
            // 从level字段获取级别，如果没有则从is_super判断
            currentAdminLevel.value = res.data.data.level ?? (res.data.data.is_super ? 0 : null)
        }
    } catch (e) {
        console.error('获取管理员级别失败', e)
    }
}

onMounted(() => {
    loadAdminLevel()
})

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    username: [buildValidatorData({ name: 'required', title: t('auth.admin.username') }), buildValidatorData({ name: 'account' })],
    nickname: [buildValidatorData({ name: 'required', title: t('auth.admin.nickname') })],
    group_arr: [buildValidatorData({ name: 'required', message: t('Please select field', { field: t('auth.admin.group') }) })],
    email: [buildValidatorData({ name: 'email', message: t('Please enter the correct field', { field: t('auth.admin.email') }) })],
    mobile: [buildValidatorData({ name: 'mobile', message: t('Please enter the correct field', { field: t('auth.admin.mobile') }) })],
    password: [
        {
            validator: (rule: any, val: string, callback: Function) => {
                if (baTable.form.operate == 'Add') {
                    if (!val) {
                        return callback(new Error(t('Please input field', { field: t('auth.admin.Password') })))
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

watch(
    () => baTable.form.operate,
    (newVal) => {
        rules.password![0].required = newVal == 'Add'
    }
)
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
</style>
