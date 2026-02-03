<template>
    <!-- 对话框表单 -->
    <!-- 建议使用 Prettier 格式化代码 -->
    <!-- el-form 内可以混用 el-form-item、FormItem、ba-input 等输入组件 -->
    <el-dialog
        class="ba-operate-dialog"
        :close-on-click-modal="false"
        :model-value="['Add', 'Edit'].includes(baTable.form.operate!)"
        @close="baTable.toggleForm"
        width="70%"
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
                        :label="t('plays.games_id')"
                        type="remoteSelect"
                        v-model="baTable.form.items!.games_id"
                        prop="games_id"
                        :input-attr="{ pk: 'games.id', field: 'name', remoteUrl: '/admin/Games/index' }"
                        :placeholder="t('Please select field', { field: t('plays.games_id') })"
                    />
                    <FormItem
                        :label="t('plays.name')"
                        type="string"
                        v-model="baTable.form.items!.name"
                        prop="name"
                        :placeholder="t('Please input field', { field: t('plays.name') })"
                    />
                    <FormItem
                        :label="t('plays.name_key')"
                        type="string"
                        v-model="baTable.form.items!.name_key"
                        prop="name_key"
                        :placeholder="t('Please input field', { field: t('plays.name_key') })"
                    />
                    <FormItem
                        :label="t('plays.switch')"
                        type="switch"
                        v-model="baTable.form.items!.switch"
                        prop="switch"
                        :input-attr="{ content: { '0': t('plays.switch 0'), '1': t('plays.switch 1') } }"
                    />
                    <FormItem
                        :label="t('plays.weigh')"
                        type="number"
                        v-model="baTable.form.items!.weigh"
                        prop="weigh"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('plays.weigh') })"
                    />
                    <FormItem
                        :label="t('plays.min_limit')"
                        type="number"
                        v-model="baTable.form.items!.min_limit"
                        prop="min_limit"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('plays.min_limit') })"
                    />
                    <FormItem
                        :label="t('plays.max_limit')"
                        type="number"
                        v-model="baTable.form.items!.max_limit"
                        prop="max_limit"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('plays.max_limit') })"
                    />
                    <FormItem
                        :label="t('plays.min_number')"
                        type="number"
                        v-model="baTable.form.items!.min_number"
                        prop="min_number"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('plays.min_number') })"
                    />
                    <FormItem
                        :label="t('plays.max_number')"
                        type="number"
                        v-model="baTable.form.items!.max_number"
                        prop="max_number"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('plays.max_number') })"
                    />
                    <FormItem
                        :label="t('plays.odds')"
                        type="number"
                        v-model="baTable.form.items!.odds"
                        prop="odds"
                        :input-attr="{ step: 1 }"
                        :placeholder="t('Please input field', { field: t('plays.odds') })"
                    />
                    <FormItem
                        :label="t('plays.text')"
                        type="textarea"
                        v-model="baTable.form.items!.text"
                        prop="text"
                        :input-attr="{ rows: 3 }"
                        @keyup.enter.stop=""
                        @keyup.ctrl.enter="baTable.onSubmit(formRef)"
                        :placeholder="t('Please input field', { field: t('plays.text') })"
                    />
                    <FormItem
                        :label="t('plays.desc')"
                        type="editor"
                        v-model="baTable.form.items!.desc"
                        prop="desc"
                        @keyup.enter.stop=""
                        @keyup.ctrl.enter="baTable.onSubmit(formRef)"
                        :placeholder="t('Please input field', { field: t('plays.desc') })"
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
    max_number: [buildValidatorData({ name: 'number', title: t('plays.max_number') })],
})
</script>

<style scoped lang="scss"></style>
