<template>
    <!-- 对话框表单 -->
    <!-- 建议使用 Prettier 格式化代码 -->
    <!-- el-form 内可以混用 el-form-item、FormItem、ba-input 等输入组件 -->
    <el-dialog
        class="ba-operate-dialog"
        :close-on-click-modal="false"
        :model-value="['Add', 'Edit'].includes(baTable.form.operate!)"
        @close="baTable.toggleForm"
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
                    v-if="!baTable.form.loading"
                    ref="formRef"
                    @submit.prevent=""
                    @keyup.enter="baTable.onSubmit(formRef)"
                    :model="baTable.form.items"
                    :label-position="config.layout.shrink ? 'top' : 'right'"
                    :label-width="baTable.form.labelWidth + 'px'"
                    :rules="rules"
                >
                    <FormItem
                        :label="t('upperlower.user_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.user_id"
                        prop="user_id"
                        :input-attr="{ pk: 'user.id', field: 'username', remoteUrl: '/admin/user.User/index' }"
                        :placeholder="t('Please select field', { field: t('upperlower.user_id') })"
                    />
                    <FormItem
                        :label="t('upperlower.type')"
                        type="radio"
                        v-model="baTable.form.items!.type"
                        prop="type"
                        :input-attr="{ content: { '0': t('upperlower.type 0'), '1': t('upperlower.type 1'), '2': t('upperlower.type 2') } }"
                        :placeholder="t('Please select field', { field: t('upperlower.type') })"
                    />
                    <FormItem
                        :label="t('upperlower.money')"
                        type="number"
                        v-model="baTable.form.items!.money"
                        prop="money"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('upperlower.money') })"
                    />
                    <FormItem
                        :label="t('upperlower.status')"
                        type="radio"
                        v-model="baTable.form.items!.status"
                        prop="status"
                        :input-attr="{ content: { '0': t('upperlower.status 0'), '1': t('upperlower.status 1'), '2': t('upperlower.status 2') } }"
                        :placeholder="t('Please select field', { field: t('upperlower.status') })"
                    />
                    <FormItem
                        :label="t('upperlower.examine_time')"
                        type="number"
                        v-model="baTable.form.items!.examine_time"
                        prop="examine_time"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('upperlower.examine_time') })"
                    />
                    <FormItem
                        :label="t('upperlower.msg')"
                        type="string"
                        v-model="baTable.form.items!.msg"
                        prop="msg"
                        :placeholder="t('Please input field', { field: t('upperlower.msg') })"
                    />
                    <FormItem
                        :label="t('upperlower.adminid')"
                        type="number"
                        v-model="baTable.form.items!.adminid"
                        prop="adminid"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('upperlower.adminid') })"
                    />
                </el-form>
            </div>
        </el-scrollbar>
        <template #footer>
            <div :style="'width: calc(100% - ' + baTable.form.labelWidth! / 1.8 + 'px)'">
                <el-button @click="baTable.toggleForm()">{{ t('Cancel') }}</el-button>
                <el-button v-blur :loading="baTable.form.submitLoading" @click="baTable.onSubmit(formRef)" type="primary">
                    {{ baTable.form.operateIds && baTable.form.operateIds.length > 1 ? t('Save and edit next item') : t('Save') }}
                </el-button>
            </div>
        </template>
    </el-dialog>
</template>

<script setup lang="ts">
import type { FormItemRule } from 'element-plus'
import { inject, reactive, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import FormItem from '/@/components/formItem/index.vue'
import { useConfig } from '/@/stores/config'
import type baTableClass from '/@/utils/baTable'
import { buildValidatorData } from '/@/utils/validate'

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const { t } = useI18n()

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    money: [buildValidatorData({ name: 'number', title: t('upperlower.money') })],
    examine_time: [buildValidatorData({ name: 'number', title: t('upperlower.examine_time') })],
    create_time: [buildValidatorData({ name: 'date', title: t('upperlower.create_time') })],
    update_time: [buildValidatorData({ name: 'date', title: t('upperlower.update_time') })],
    adminid: [buildValidatorData({ name: 'number', title: t('upperlower.adminid') })],
})
</script>

<style scoped lang="scss"></style>
