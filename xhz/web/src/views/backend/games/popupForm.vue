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
                        :label="t('games.name')"
                        type="string"
                        v-model="baTable.form.items!.name"
                        prop="name"
                        :placeholder="t('Please input field', { field: t('games.name') })"
                    />
                    <FormItem
                        :label="t('games.game_key')"
                        type="string"
                        v-model="baTable.form.items!.game_key"
                        prop="game_key"
                        :placeholder="t('Please input field', { field: t('games.game_key') })"
                    />
                    <FormItem :label="t('games.image')" type="image" v-model="baTable.form.items!.image" prop="image" />
                    <FormItem
                        :label="t('games.switch')"
                        type="switch"
                        v-model="baTable.form.items!.switch"
                        prop="switch"
                        :input-attr="{ content: { '0': t('games.switch 0'), '1': t('games.switch 1') } }"
                    />
                    <FormItem
                        :label="t('games.select')"
                        type="select"
                        v-model="baTable.form.items!.select"
                        prop="select"
                        :input-attr="{ content: { '0': t('games.select 0'), '1': t('games.select 1') } }"
                        :placeholder="t('Please select field', { field: t('games.select') })"
                    />
                    <FormItem
                        :label="t('games.desc')"
                        type="textarea"
                        v-model="baTable.form.items!.desc"
                        prop="desc"
                        :input-attr="{ rows: 3 }"
                        @keyup.enter.stop=""
                        @keyup.ctrl.enter="baTable.onSubmit(formRef)"
                        :placeholder="t('Please input field', { field: t('games.desc') })"
                    />
                    <FormItem
                        :label="t('games.msg')"
                        type="editor"
                        v-model="baTable.form.items!.msg"
                        prop="msg"
                        @keyup.enter.stop=""
                        @keyup.ctrl.enter="baTable.onSubmit(formRef)"
                        :placeholder="t('Please input field', { field: t('games.msg') })"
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
    msg: [buildValidatorData({ name: 'editorRequired', title: t('games.msg') })],
    create_time: [buildValidatorData({ name: 'date', title: t('games.create_time') })],
    update_time: [buildValidatorData({ name: 'date', title: t('games.update_time') })],
})
</script>

<style scoped lang="scss"></style>
