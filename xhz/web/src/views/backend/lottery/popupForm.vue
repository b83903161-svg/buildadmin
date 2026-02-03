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
                        :label="t('lottery.games_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.games_id"
                        prop="games_id"
                        :input-attr="{ pk: 'games.id', field: 'name', remoteUrl: '/admin/Games/index' }"
                        :placeholder="t('Please select field', { field: t('lottery.games_id') })"
                    />
                    <FormItem
                        :label="t('lottery.issue')"
                        type="number"
                        v-model="baTable.form.items!.issue"
                        prop="issue"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('lottery.issue') })"
                    />
                    <FormItem
                        :label="t('lottery.status')"
                        type="select"
                        v-model="baTable.form.items!.status"
                        prop="status"
                        :input-attr="{
                            content: {
                                '0': t('lottery.status 0'),
                                '1': t('lottery.status 1'),
                                '2': t('lottery.status 2'),
                                '3': t('lottery.status 3'),
                                '4': t('lottery.status 4'),
                                '5': t('lottery.status 5'),
                            },
                        }"
                        :placeholder="t('Please select field', { field: t('lottery.status') })"
                    />
                    <FormItem
                        :label="t('lottery.open_params')"
                        type="string"
                        v-model="baTable.form.items!.open_params"
                        prop="open_params"
                        :placeholder="t('Please input field', { field: t('lottery.open_params') })"
                    />
                    <FormItem
                        :label="t('lottery.open_number')"
                        type="string"
                        v-model="baTable.form.items!.open_number"
                        prop="open_number"
                        :placeholder="t('Please input field', { field: t('lottery.open_number') })"
                    />
                    <FormItem 
                        :label="t('lottery.image')" 
                        type="image" 
                        v-model="baTable.form.items!.image" 
                        prop="image"
                        class="lottery-image-upload-form"
                    />
                    <FormItem
                        :label="t('lottery.open_arr')"
                        type="array"
                        v-model="baTable.form.items!.open_arr"
                        prop="open_arr"
                        :placeholder="t('Please input field', { field: t('lottery.open_arr') })"
                    />
                    <FormItem
                        :label="t('lottery.status1_time')"
                        type="string"
                        v-model="baTable.form.items!.status1_time"
                        prop="status1_time"
                        :placeholder="t('Please input field', { field: t('lottery.status1_time') })"
                    />
                    <FormItem
                        :label="t('lottery.status2_time')"
                        type="string"
                        v-model="baTable.form.items!.status2_time"
                        prop="status2_time"
                        :placeholder="t('Please input field', { field: t('lottery.status2_time') })"
                    />
                    <FormItem
                        :label="t('lottery.status3_time')"
                        type="string"
                        v-model="baTable.form.items!.status3_time"
                        prop="status3_time"
                        :placeholder="t('Please input field', { field: t('lottery.status3_time') })"
                    />
                    <FormItem
                        :label="t('lottery.open_time')"
                        type="datetime"
                        v-model="baTable.form.items!.open_time"
                        prop="open_time"
                        :placeholder="t('Please select field', { field: t('lottery.open_time') })"
                    />
                    <FormItem
                        :label="t('lottery.openend_time')"
                        type="string"
                        v-model="baTable.form.items!.openend_time"
                        prop="openend_time"
                        :placeholder="t('Please input field', { field: t('lottery.openend_time') })"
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
    open_time: [buildValidatorData({ name: 'date', title: t('lottery.open_time') })],
    create_time: [buildValidatorData({ name: 'date', title: t('lottery.create_time') })],
    update_time: [buildValidatorData({ name: 'date', title: t('lottery.update_time') })],
})
</script>

<style scoped lang="scss">
:deep(.lottery-image-upload-form) {
    .el-upload--picture-card {
        --el-upload-picture-card-size: 100px;
        width: 100px;
        height: 100px;
    }
    
    .el-upload-list__item {
        width: 100px;
        height: 100px;
    }
}
</style>
