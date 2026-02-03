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
                        :label="t('chat.messages.message_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.message_id"
                        prop="message_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '' }"
                        :placeholder="t('Please select field', { field: t('chat.messages.message_id') })"
                    />
                    <FormItem
                        :label="t('chat.messages.group_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.group_id"
                        prop="group_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '' }"
                        :placeholder="t('Please select field', { field: t('chat.messages.group_id') })"
                    />
                    <FormItem
                        :label="t('chat.messages.sender_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.sender_id"
                        prop="sender_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '' }"
                        :placeholder="t('Please select field', { field: t('chat.messages.sender_id') })"
                    />
                    <FormItem
                        :label="t('chat.messages.sender_type')"
                        type="radio"
                        v-model="baTable.form.items!.sender_type"
                        prop="sender_type"
                        :input-attr="{
                            content: {
                                user: t('chat.messages.sender_type user'),
                                admin: t('chat.messages.sender_type admin'),
                                system: t('chat.messages.sender_type system'),
                            },
                        }"
                        :placeholder="t('Please select field', { field: t('chat.messages.sender_type') })"
                    />
                    <FormItem
                        :label="t('chat.messages.type')"
                        type="string"
                        v-model="baTable.form.items!.type"
                        prop="type"
                        :input-attr="{
                            content: {
                                text: t('chat.messages.type text'),
                                text_quote: t('chat.messages.type text_quote'),
                                image: t('chat.messages.type image'),
                                audio: t('chat.messages.type audio'),
                                red_envelope: t('chat.messages.type red_envelope'),
                                'lottery-status': t('chat.messages.type lottery-status'),
                                'lottery-result': t('chat.messages.type lottery-result'),
                                bet: t('chat.messages.type bet'),
                                group_notice: t('chat.messages.type group_notice'),
                                update_group_name: t('chat.messages.type update_group_name'),
                            },
                        }"
                        :placeholder="t('Please input field', { field: t('chat.messages.type') })"
                    />
                    <FormItem
                        :label="t('chat.messages.payload')"
                        type="textarea"
                        v-model="baTable.form.items!.payload"
                        prop="payload"
                        :input-attr="{ rows: 3 }"
                        @keyup.enter.stop=""
                        @keyup.ctrl.enter="baTable.onSubmit(formRef)"
                        :placeholder="t('Please input field', { field: t('chat.messages.payload') })"
                    />
                    <FormItem
                        :label="t('chat.messages.sender_data')"
                        type="select"
                        v-model="baTable.form.items!.sender_data"
                        prop="sender_data"
                        :input-attr="{ content: {} }"
                        :placeholder="t('Please select field', { field: t('chat.messages.sender_data') })"
                    />
                    <FormItem
                        :label="t('chat.messages.lottery_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.lottery_id"
                        prop="lottery_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '' }"
                        :placeholder="t('Please select field', { field: t('chat.messages.lottery_id') })"
                    />
                    <FormItem
                        :label="t('chat.messages.order_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.order_id"
                        prop="order_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '' }"
                        :placeholder="t('Please select field', { field: t('chat.messages.order_id') })"
                    />
                    <FormItem
                        :label="t('chat.messages.related_message_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.related_message_id"
                        prop="related_message_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '' }"
                        :placeholder="t('Please select field', { field: t('chat.messages.related_message_id') })"
                    />
                    <FormItem
                        :label="t('chat.messages.games_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.games_id"
                        prop="games_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '' }"
                        :placeholder="t('Please select field', { field: t('chat.messages.games_id') })"
                    />
                    <FormItem
                        :label="t('chat.messages.status')"
                        type="radio"
                        v-model="baTable.form.items!.status"
                        prop="status"
                        :input-attr="{
                            content: {
                                sending: t('chat.messages.status sending'),
                                success: t('chat.messages.status success'),
                                failed: t('chat.messages.status failed'),
                            },
                        }"
                        :placeholder="t('Please select field', { field: t('chat.messages.status') })"
                    />
                    <FormItem
                        :label="t('chat.messages.recalled')"
                        type="radio"
                        v-model="baTable.form.items!.recalled"
                        prop="recalled"
                        :input-attr="{ content: { '0': t('chat.messages.recalled 0'), '1': t('chat.messages.recalled 1') } }"
                        :placeholder="t('Please select field', { field: t('chat.messages.recalled') })"
                    />
                    <FormItem
                        :label="t('chat.messages.recall_time')"
                        type="number"
                        v-model="baTable.form.items!.recall_time"
                        prop="recall_time"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('chat.messages.recall_time') })"
                    />
                    <FormItem
                        :label="t('chat.messages.is_hide')"
                        type="radio"
                        v-model="baTable.form.items!.is_hide"
                        prop="is_hide"
                        :input-attr="{ content: { '0': t('chat.messages.is_hide 0'), '1': t('chat.messages.is_hide 1') } }"
                        :placeholder="t('Please select field', { field: t('chat.messages.is_hide') })"
                    />
                    <FormItem
                        :label="t('chat.messages.timestamp')"
                        type="number"
                        v-model="baTable.form.items!.timestamp"
                        prop="timestamp"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('chat.messages.timestamp') })"
                    />
                    <FormItem
                        :label="t('chat.messages.extra_data')"
                        type="select"
                        v-model="baTable.form.items!.extra_data"
                        prop="extra_data"
                        :input-attr="{ content: {} }"
                        :placeholder="t('Please select field', { field: t('chat.messages.extra_data') })"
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
    recall_time: [buildValidatorData({ name: 'number', title: t('chat.messages.recall_time') })],
    timestamp: [buildValidatorData({ name: 'number', title: t('chat.messages.timestamp') })],
    create_time: [buildValidatorData({ name: 'date', title: t('chat.messages.create_time') })],
    update_time: [buildValidatorData({ name: 'date', title: t('chat.messages.update_time') })],
})
</script>

<style scoped lang="scss"></style>
