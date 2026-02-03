<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 快捷操作区域 -->
        <div class="lottery-quick-actions">
            <el-row :gutter="20">
                <!-- 左侧：期号管理 -->
                <el-col :span="12">
                    <LotteryManagement />
                </el-col>

                <!-- 右侧：开奖操作 -->
                <el-col :span="12">
                    <LotteryOpen />
                </el-col>
            </el-row>
        </div>

        <!-- 表格顶部菜单 -->
        <!-- 自定义按钮请使用插槽，甚至公共搜索也可以使用具名插槽渲染，参见文档 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: t('lottery.quick Search Fields') })"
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
import LotteryManagement from './components/LotteryManagement.vue'
import LotteryOpen from './components/LotteryOpen.vue'
import { defaultOptButtons } from '/@/components/table'
import TableHeader from '/@/components/table/header/index.vue'
import Table from '/@/components/table/index.vue'
import baTableClass from '/@/utils/baTable'
import { baTableApi } from '/@/api/common'

defineOptions({
    name: 'lottery',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')
const optButtons: OptButton[] = defaultOptButtons(['edit', 'delete'])

/**
 * baTable 内包含了表格的所有数据且数据具备响应性，然后通过 provide 注入给了后代组件
 */
const baTable = new baTableClass(
    new baTableApi('/admin/Lottery/'),
    {
        pk: 'id',
        column: [
            // { type: 'selection', align: 'center', operator: false },
            { label: t('lottery.id'), prop: 'id', align: 'center', width: 70, operator: 'RANGE', sortable: 'custom' },
            {
                label: t('lottery.games__name'),
                prop: 'games.name',
                align: 'center',
                operatorPlaceholder: t('Fuzzy query'),
                render: 'tags',
                operator: 'LIKE',
            },
            { label: t('lottery.issue'), prop: 'issue', align: 'center', operator: 'RANGE', sortable: false },
            {
                label: t('lottery.status'),
                prop: 'status',
                align: 'center',
                render: 'tag',
                operator: 'eq',
                sortable: false,
                replaceValue: {
                    '0': t('lottery.status 0'),
                    '1': t('lottery.status 1'),
                    '2': t('lottery.status 2'),
                    '3': t('lottery.status 3'),
                    '4': t('lottery.status 4'),
                    '5': t('lottery.status 5'),
                },
            },
            // {
            //     label: t('lottery.open_params'),
            //     prop: 'open_params',
            //     align: 'center',
            //     operatorPlaceholder: t('Fuzzy query'),
            //     operator: 'LIKE',
            //     sortable: false,
            // },
            {
                label: t('lottery.open_number'),
                prop: 'open_number',
                align: 'center',
                operatorPlaceholder: t('Fuzzy query'),
                operator: 'LIKE',
                sortable: false,
                render: 'lotteryNumber',
            },
            { label: t('lottery.image'), prop: 'image', align: 'center', render: 'image', operator: false },
            {
                label: t('lottery.status1_time'),
                prop: 'status1_time',
                align: 'center',
                operatorPlaceholder: t('Fuzzy query'),
                operator: 'LIKE',
                sortable: false,
            },
            {
                label: t('lottery.status2_time'),
                prop: 'status2_time',
                align: 'center',
                operatorPlaceholder: t('Fuzzy query'),
                operator: 'LIKE',
                sortable: false,
            },
            // {
            //     label: t('lottery.status3_time'),
            //     prop: 'status3_time',
            //     align: 'center',
            //     operatorPlaceholder: t('Fuzzy query'),
            //     operator: 'LIKE',
            //     sortable: false,
            // },
            {
                label: t('lottery.open_time'),
                prop: 'open_time',
                align: 'center',
                render: 'datetime',
                operator: 'RANGE',
                sortable: 'custom',
                width: 160,
                timeFormat: 'yyyy-mm-dd hh:MM:ss',
            },
            // {
            //     label: t('lottery.openend_time'),
            //     prop: 'openend_time',
            //     align: 'center',
            //     operatorPlaceholder: t('Fuzzy query'),
            //     operator: 'LIKE',
            //     sortable: false,
            // },
            {
                label: t('lottery.create_time'),
                prop: 'create_time',
                align: 'center',
                render: 'datetime',
                operator: 'RANGE',
                sortable: 'custom',
                width: 160,
                timeFormat: 'yyyy-mm-dd hh:MM:ss',
            },
            {
                label: t('lottery.update_time'),
                prop: 'update_time',
                align: 'center',
                render: 'datetime',
                operator: 'RANGE',
                sortable: 'custom',
                width: 160,
                timeFormat: 'yyyy-mm-dd hh:MM:ss',
            },
            { label: t('Operate'), align: 'center', width: 100, render: 'buttons', buttons: optButtons, operator: false },
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: { status: '0', open_arr: [] },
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

<style scoped lang="scss">
.lottery-quick-actions {
    margin-bottom: 15px;
}
</style>
