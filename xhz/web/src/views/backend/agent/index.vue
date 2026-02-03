<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: '用户名/昵称' })"
        ></TableHeader>

        <!-- 表格 -->
        <Table ref="tableRef"></Table>
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { baTableApi } from '/@/api/common'
import TableHeader from '/@/components/table/header/index.vue'
import Table from '/@/components/table/index.vue'
import baTableClass from '/@/utils/baTable'

defineOptions({
    name: 'agent',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')


/**
 * baTable 内包含了表格的所有数据且数据具备响应性，然后通过 provide 注入给了后代组件
 */
const baTable = new baTableClass(
    new baTableApi('/admin/Agent/'),
    {
        pk: 'id',
        column: [
            // { type: 'selection', align: 'center', operator: false },
            { label: 'ID', prop: 'id', align: 'center', width: 70, operator: 'RANGE', sortable: false },
            { label: '用户名', prop: 'username', align: 'center', operatorPlaceholder: '模糊查询', operator: 'LIKE', sortable: false },
            // { label: '昵称', prop: 'nickname', align: 'center', operatorPlaceholder: '模糊查询', operator: 'LIKE', sortable: false },
            {
                label: '代理类型',
                prop: 'group_names',
                align: 'center',
                operator: false,
                sortable: false,
                render: 'tags',
            },
            {
                label: '用户总数',
                prop: 'total_user_count',
                align: 'center',
                operator: false,
                sortable: false,
            },
            {
                label: '今日统计',
                align: 'center',
                operator: false,
                sortable: false,
                labelClassName: 'stat-today-header',
                children: [
                    {
                        label: '新用户',
                        prop: 'today.user_count',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-today-cell',
                    },
                    {
                        label: '订单数',
                        prop: 'today.order_count',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-today-cell',
                    },
                    {
                        label: '订单金额',
                        prop: 'today.order_amount',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-today-cell',
                    },
                    {
                        label: '赢取金额',
                        prop: 'today.win_amount',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-today-cell',
                    },
                ],
            },
            {
                label: '本周统计',
                align: 'center',
                operator: false,
                sortable: false,
                labelClassName: 'stat-this-week-header',
                children: [
                    {
                        label: '新用户',
                        prop: 'this_week.user_count',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-this-week-cell',
                    },
            {
                        label: '订单数',
                        prop: 'this_week.order_count',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-this-week-cell',
                    },
                    {
                        label: '订单金额',
                        prop: 'this_week.order_amount',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-this-week-cell',
                    },
                    {
                        label: '赢取金额',
                        prop: 'this_week.win_amount',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-this-week-cell',
                    },
                ],
            },
            {
                label: '上周统计',
                align: 'center',
                operator: false,
                sortable: false,
                labelClassName: 'stat-last-week-header',
                children: [
                    {
                        label: '新用户',
                        prop: 'last_week.user_count',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-last-week-cell',
                    },
                    {
                        label: '订单数',
                        prop: 'last_week.order_count',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-last-week-cell',
                    },
                    {
                        label: '订单金额',
                        prop: 'last_week.order_amount',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-last-week-cell',
                    },
                    {
                        label: '赢取金额',
                        prop: 'last_week.win_amount',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-last-week-cell',
                    },
                ],
            },
            {
                label: '本月统计',
                align: 'center',
                operator: false,
                sortable: false,
                labelClassName: 'stat-this-month-header',
                children: [
                    {
                        label: '新用户',
                        prop: 'this_month.user_count',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-this-month-cell',
                    },
                    {
                        label: '订单数',
                        prop: 'this_month.order_count',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-this-month-cell',
            },
            {
                        label: '订单金额',
                        prop: 'this_month.order_amount',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-this-month-cell',
                    },
                    {
                        label: '赢取金额',
                        prop: 'this_month.win_amount',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-this-month-cell',
                    },
                ],
            },
            {
                label: '上月统计',
                align: 'center',
                operator: false,
                sortable: false,
                labelClassName: 'stat-last-month-header',
                children: [
                    {
                        label: '新用户',
                        prop: 'last_month.user_count',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-last-month-cell',
                    },
                    {
                        label: '订单数',
                        prop: 'last_month.order_count',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-last-month-cell',
            },
                    {
                        label: '订单金额',
                        prop: 'last_month.order_amount',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-last-month-cell',
                    },
                    {
                        label: '赢取金额',
                        prop: 'last_month.win_amount',
                        align: 'center',
                        operator: false,
                        sortable: false,
                        className: 'stat-last-month-cell',
                    },
                ],
            },
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: {},
    }
)

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
})
</script>

<style scoped lang="scss">
// 今日统计 - 浅蓝色
:deep(.stat-today-header) {
    background-color: #e3f2fd !important;
}
:deep(.stat-today-cell) {
    background-color: #e3f2fd !important;
}

// 本周统计 - 浅绿色
:deep(.stat-this-week-header) {
    background-color: #e8f5e9 !important;
}
:deep(.stat-this-week-cell) {
    background-color: #e8f5e9 !important;
}

// 上周统计 - 浅黄色
:deep(.stat-last-week-header) {
    background-color: #fff9e6 !important;
}
:deep(.stat-last-week-cell) {
    background-color: #fff9e6 !important;
}

// 本月统计 - 浅紫色
:deep(.stat-this-month-header) {
    background-color: #f3e5f5 !important;
}
:deep(.stat-this-month-cell) {
    background-color: #f3e5f5 !important;
}

// 上月统计 - 浅橙色
:deep(.stat-last-month-header) {
    background-color: #fff3e0 !important;
}
:deep(.stat-last-month-cell) {
    background-color: #fff3e0 !important;
}
</style>
