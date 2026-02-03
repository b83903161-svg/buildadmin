<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <!-- 自定义按钮请使用插槽，甚至公共搜索也可以使用具名插槽渲染，参见文档 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: t('chat.messages.quick Search Fields') })"
        ></TableHeader>

        <!-- 表格 -->
        <!-- 表格列有多种自定义渲染方式，比如自定义组件、具名插槽等，参见文档 -->
        <!-- 要使用 el-table 组件原有的属性，直接加在 Table 标签上即可 -->
        <Table ref="tableRef"></Table>

        <!-- 表单 -->
        <PopupForm />
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import PopupForm from './popupForm.vue'
import { baTableApi } from '/@/api/common'
import { defaultOptButtons } from '/@/components/table'
import TableHeader from '/@/components/table/header/index.vue'
import Table from '/@/components/table/index.vue'
import baTableClass from '/@/utils/baTable'

defineOptions({
    name: 'chat/messages',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')
const optButtons: OptButton[] = defaultOptButtons(['edit', 'delete'])

/**
 * baTable 内包含了表格的所有数据且数据具备响应性，然后通过 provide 注入给了后代组件
 */
const baTable = new baTableClass(
    new baTableApi('/admin/chat.Messages/'),
    {
        pk: 'id',
        column: [
            { type: 'selection', align: 'center', operator: false },
            { label: t('chat.messages.id'), prop: 'id', align: 'center', width: 70, operator: 'RANGE', sortable: 'custom' },
            { label: t('chat.messages.message_id'), prop: 'message_id', align: 'center', operatorPlaceholder: t('Fuzzy query'), operator: 'LIKE' },
            { label: t('chat.messages.group_id'), prop: 'group_id', align: 'center', operatorPlaceholder: t('Fuzzy query'), operator: 'LIKE' },
            { label: t('chat.messages.sender_id'), prop: 'sender_id', align: 'center', operatorPlaceholder: t('Fuzzy query'), operator: 'LIKE' },
            {
                label: t('chat.messages.sender_type'),
                prop: 'sender_type',
                align: 'center',
                render: 'tag',
                operator: 'eq',
                sortable: false,
                replaceValue: {
                    user: t('chat.messages.sender_type user'),
                    admin: t('chat.messages.sender_type admin'),
                    system: t('chat.messages.sender_type system'),
                },
            },
            {
                label: t('chat.messages.type'),
                prop: 'type',
                align: 'center',
                operatorPlaceholder: t('Fuzzy query'),
                operator: 'LIKE',
                sortable: false,
                replaceValue: {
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
            },
            {
                label: t('chat.messages.sender_data'),
                prop: 'sender_data',
                align: 'center',
                render: 'tag',
                operator: 'eq',
                sortable: false,
                replaceValue: {},
            },
            { label: t('chat.messages.lottery_id'), prop: 'lottery_id', align: 'center', operatorPlaceholder: t('Fuzzy query'), operator: 'LIKE' },
            { label: t('chat.messages.order_id'), prop: 'order_id', align: 'center', operatorPlaceholder: t('Fuzzy query'), operator: 'LIKE' },
            {
                label: t('chat.messages.related_message_id'),
                prop: 'related_message_id',
                align: 'center',
                operatorPlaceholder: t('Fuzzy query'),
                operator: 'LIKE',
            },
            { label: t('chat.messages.games_id'), prop: 'games_id', align: 'center', operatorPlaceholder: t('Fuzzy query'), operator: 'LIKE' },
            {
                label: t('chat.messages.status'),
                prop: 'status',
                align: 'center',
                render: 'tag',
                operator: 'eq',
                sortable: false,
                replaceValue: {
                    sending: t('chat.messages.status sending'),
                    success: t('chat.messages.status success'),
                    failed: t('chat.messages.status failed'),
                },
            },
            {
                label: t('chat.messages.recalled'),
                prop: 'recalled',
                align: 'center',
                render: 'tag',
                operator: 'eq',
                sortable: false,
                replaceValue: { '0': t('chat.messages.recalled 0'), '1': t('chat.messages.recalled 1') },
            },
            { label: t('chat.messages.recall_time'), prop: 'recall_time', align: 'center', operator: 'RANGE', sortable: false },
            {
                label: t('chat.messages.is_hide'),
                prop: 'is_hide',
                align: 'center',
                render: 'tag',
                operator: 'eq',
                sortable: false,
                replaceValue: { '0': t('chat.messages.is_hide 0'), '1': t('chat.messages.is_hide 1') },
            },
            { label: t('chat.messages.timestamp'), prop: 'timestamp', align: 'center', operator: 'RANGE', sortable: false },
            {
                label: t('chat.messages.create_time'),
                prop: 'create_time',
                align: 'center',
                render: 'datetime',
                operator: 'RANGE',
                sortable: 'custom',
                width: 160,
                timeFormat: 'yyyy-mm-dd hh:MM:ss',
            },
            {
                label: t('chat.messages.update_time'),
                prop: 'update_time',
                align: 'center',
                render: 'datetime',
                operator: 'RANGE',
                sortable: 'custom',
                width: 160,
                timeFormat: 'yyyy-mm-dd hh:MM:ss',
            },
            {
                label: t('chat.messages.extra_data'),
                prop: 'extra_data',
                align: 'center',
                render: 'tag',
                operator: 'eq',
                sortable: false,
                replaceValue: {},
            },
            { label: t('Operate'), align: 'center', width: 100, render: 'buttons', buttons: optButtons, operator: false },
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: { sender_type: 'user', type: 'text', status: 'success', recalled: '0', is_hide: '0' },
    }
)

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()?.then(() => {
        baTable.initSort()
        baTable.dragSort()
    })
})
</script>

<style scoped lang="scss"></style>
