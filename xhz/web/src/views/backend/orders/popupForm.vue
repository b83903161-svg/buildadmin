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
                        :label="t('orders.games_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.games_id"
                        prop="games_id"
                        :input-attr="{ pk: 'games.id', field: 'name', remoteUrl: '/admin/Games/index' }"
                        :placeholder="t('Please select field', { field: t('orders.games_id') })"
                    />
                    <FormItem
                        :label="t('orders.lottery_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.lottery_id"
                        prop="lottery_id"
                        :input-attr="{ pk: 'lottery.id', field: 'issue', remoteUrl: '/admin/Lottery/index' }"
                        :placeholder="t('Please select field', { field: t('orders.lottery_id') })"
                    />
                    <FormItem
                        :label="t('orders.user_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.user_id"
                        prop="user_id"
                        :input-attr="{ pk: 'user.id', field: 'username', remoteUrl: '/admin/user.User/index' }"
                        :placeholder="t('Please select field', { field: t('orders.user_id') })"
                    />
                    <FormItem
                        :label="t('orders.robot_order')"
                        type="select"
                        v-model="baTable.form.items!.robot_order"
                        prop="robot_order"
                        :input-attr="{ content: { '0': t('orders.robot_order 0'), '1': t('orders.robot_order 1') } }"
                        :placeholder="t('Please select field', { field: t('orders.robot_order') })"
                    />
                    <FormItem
                        :label="t('orders.order_issue')"
                        type="string"
                        v-model="baTable.form.items!.order_issue"
                        prop="order_issue"
                        :placeholder="t('Please input field', { field: t('orders.order_issue') })"
                    />
                    <FormItem
                        :label="t('orders.orderNo')"
                        type="string"
                        v-model="baTable.form.items!.orderNo"
                        prop="orderNo"
                        :placeholder="t('Please input field', { field: t('orders.orderNo') })"
                    />
                    <FormItem
                        :label="t('orders.content')"
                        type="string"
                        v-model="baTable.form.items!.content"
                        prop="content"
                        :placeholder="t('Please input field', { field: t('orders.content') })"
                    />
                    <FormItem
                        :label="t('orders.plays_type')"
                        type="select"
                        v-model="baTable.form.items!.plays_type"
                        prop="plays_type"
                        :input-attr="{
                            content: {
                                six_tm: t('orders.plays_type six_tm'),
                                six_liangmian: t('orders.plays_type six_liangmian'),
                                six_texiao: t('orders.plays_type six_texiao'),
                                six_liuxiao: t('orders.plays_type six_liuxiao'),
                                six_bose: t('orders.plays_type six_bose'),
                            },
                        }"
                        :placeholder="t('Please select field', { field: t('orders.plays_type') })"
                    />
                    <FormItem
                        :label="t('orders.status')"
                        type="select"
                        v-model="baTable.form.items!.status"
                        prop="status"
                        :input-attr="{
                            content: {
                                '1': t('orders.status 1'),
                                '2': t('orders.status 2'),
                                '3': t('orders.status 3'),
                                '4': t('orders.status 4'),
                                '5': t('orders.status 5'),
                                '6': t('orders.status 6'),
                            },
                        }"
                        :placeholder="t('Please select field', { field: t('orders.status') })"
                    />
                    <FormItem
                        :label="t('orders.type')"
                        type="radio"
                        v-model="baTable.form.items!.type"
                        prop="type"
                        :input-attr="{ content: { '1': t('orders.type 1'), '2': t('orders.type 2') } }"
                        :placeholder="t('Please select field', { field: t('orders.type') })"
                    />
                    <FormItem
                        :label="t('orders.result')"
                        type="number"
                        v-model="baTable.form.items!.result"
                        prop="result"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('orders.result') })"
                    />
                    <FormItem
                        :label="t('orders.msg')"
                        type="textarea"
                        v-model="baTable.form.items!.msg"
                        prop="msg"
                        :input-attr="{ rows: 3 }"
                        @keyup.enter.stop=""
                        @keyup.ctrl.enter="baTable.onSubmit(formRef)"
                        :placeholder="t('Please input field', { field: t('orders.msg') })"
                    />
                    <FormItem
                        :label="t('orders.timestamp')"
                        type="datetime"
                        v-model="baTable.form.items!.timestamp"
                        prop="timestamp"
                        :placeholder="t('Please select field', { field: t('orders.timestamp') })"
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
    create_time: [buildValidatorData({ name: 'date', title: t('orders.create_time') })],
    update_time: [buildValidatorData({ name: 'date', title: t('orders.update_time') })],
    timestamp: [buildValidatorData({ name: 'date', title: t('orders.timestamp') })],
})
</script>

<style scoped lang="scss"></style>
