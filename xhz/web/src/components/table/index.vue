<template>
    <div>
        <slot name="neck"></slot>
        
        <!-- 移动端卡片式布局 -->
        <div v-if="isMobile && baTable.table.data && baTable.table.data.length > 0" class="mobile-table-cards">
            <div
                v-for="(row, index) in baTable.table.data"
                :key="row[baTable.table.pk!] || index"
                class="mobile-table-card"
                :class="{ 'selected': isRowSelected(row) }"
                @click="handleCardClick(row)"
            >
                <div class="card-header">
                    <div class="card-title">
                        <slot name="mobileCardTitle" :row="row" :index="index">
                            {{ getCardTitle(row) }}
                        </slot>
                    </div>
                    <div class="card-actions">
                        <slot name="mobileCardActions" :row="row" :index="index"></slot>
                    </div>
                </div>
                <div class="card-content">
                    <template v-for="(item, key) in visibleColumns" :key="key">
                        <div v-if="item.show !== false && !item.children && item.prop" class="card-field">
                            <div class="field-label">{{ item.label }}</div>
                            <div class="field-value">
                                <template v-if="item.render == 'slot'">
                                    <slot :name="item.slotName" :row="row" :index="index"></slot>
                                </template>
                                <component
                                    v-else-if="item.render"
                                    :row="row"
                                    :field="item"
                                    :index="index"
                                    :is="fieldRenderer[item.render] ?? fieldRenderer['default']"
                                />
                                <span v-else>{{ formatFieldValue(row, item) }}</span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
        
        <!-- 桌面端表格布局 -->
        <el-table
            v-else
            ref="tableRef"
            class="ba-data-table w100"
            header-cell-class-name="table-header-cell"
            :default-expand-all="baTable.table.expandAll"
            :data="baTable.table.data"
            :row-key="baTable.table.pk"
            :border="true"
            v-loading="baTable.table.loading"
            stripe
            @select-all="onSelectAll"
            @select="onSelect"
            @selection-change="onSelectionChange"
            @sort-change="onSortChange"
            @row-dblclick="baTable.onTableDblclick"
            v-bind="$attrs"
        >
            <slot name="columnPrepend"></slot>
            <template v-for="(item, key) in baTable.table.column" :key="key">
                <template v-if="item.show !== false">
                    <!-- 渲染为 slot -->
                    <slot v-if="item.render == 'slot'" :name="item.slotName"></slot>

                    <el-table-column
                        v-else
                        :key="key + '-column'"
                        :label="item.label"
                        :prop="item.children && item.children.length > 0 ? undefined : item.prop"
                        :width="item.width"
                        :min-width="item.minWidth"
                        :fixed="item.fixed"
                        :sortable="item.sortable"
                        :align="item.align"
                        :header-align="item.headerAlign"
                        :class-name="item.className"
                        :label-class-name="item.labelClassName"
                        :show-overflow-tooltip="item.showOverflowTooltip"
                        :column-key="(item['columnKey'] ? item['columnKey'] : `table-column-${item.prop || key}`) || shortUuid()"
                    >
                        <!-- 嵌套列 -->
                        <template v-if="item.children && item.children.length > 0">
                            <el-table-column
                                v-for="(child, childKey) in item.children"
                                :key="childKey + '-child-column'"
                                :label="child.label"
                                :prop="child.prop"
                                :width="child.width"
                                :min-width="child.minWidth"
                                :align="child.align"
                                :header-align="child.headerAlign"
                                :class-name="child.className"
                                :label-class-name="child.labelClassName"
                                :show-overflow-tooltip="child.showOverflowTooltip"
                                :formatter="child.formatter"
                                :column-key="(child['columnKey'] ? child['columnKey'] : `table-column-${child.prop || childKey}-${childKey}`) || shortUuid()"
                            >
                                <!-- 子列的渲染器 -->
                                <template v-if="child.render" #default="scope">
                                    <component
                                        :row="scope.row"
                                        :field="child"
                                        :column="scope.column"
                                        :index="scope.$index"
                                        :is="fieldRenderer[child.render] ?? fieldRenderer['default']"
                                        :key="getRenderKey(childKey, child, scope)"
                                    />
                                </template>
                            </el-table-column>
                        </template>
                        <!-- ./fieldRender/ 文件夹内的每个组件为一种字段渲染器，组件名称为渲染器名称 -->
                        <template v-if="!(item.children && item.children.length > 0) && item.render" #default="scope">
                            <component
                                :row="scope.row"
                                :field="item"
                                :column="scope.column"
                                :index="scope.$index"
                                :is="fieldRenderer[item.render] ?? fieldRenderer['default']"
                                :key="getRenderKey(key, item, scope)"
                            />
                        </template>
                    </el-table-column>
                </template>
            </template>
            <slot name="columnAppend"></slot>
        </el-table>
        <div v-if="props.pagination" class="table-pagination">
            <el-pagination
                :currentPage="baTable.table.filter!.page"
                :page-size="baTable.table.filter!.limit"
                :page-sizes="pageSizes"
                background
                :layout="isMobile ? 'prev, pager, next' : (config.layout.shrink ? 'prev, next, jumper' : 'sizes,total, ->, prev, pager, next, jumper')"
                :total="baTable.table.total"
                @size-change="onTableSizeChange"
                @current-change="onTableCurrentChange"
            ></el-pagination>
        </div>
        <slot name="footer"></slot>
    </div>
</template>

<script setup lang="ts">
import type { ElTable } from 'element-plus'
import type { Component } from 'vue'
import { computed, inject, nextTick, useTemplateRef, ref, onMounted, onUnmounted } from 'vue'
import { useConfig } from '/@/stores/config'
import type baTableClass from '/@/utils/baTable'
import { shortUuid } from '/@/utils/random'

const config = useConfig()
const tableRef = useTemplateRef('tableRef')
const baTable = inject('baTable') as baTableClass
type ElTableProps = Partial<InstanceType<typeof ElTable>['$props']>

const isMobile = ref(false)

const checkDevice = () => {
    isMobile.value = window.innerWidth < 768
}

onMounted(() => {
    checkDevice()
    window.addEventListener('resize', checkDevice)
})

onUnmounted(() => {
    window.removeEventListener('resize', checkDevice)
})

// 获取可见的列（排除操作列和选择列）
const visibleColumns = computed(() => {
    return baTable.table.column.filter((col: any) => {
        return col.show !== false && 
               col.prop !== 'operate' && 
               col.prop !== 'selection' &&
               !col.children
    }).slice(0, 5) // 移动端最多显示5个字段
})

// 获取卡片标题
const getCardTitle = (row: TableRow) => {
    const titleColumn = baTable.table.column.find((col: any) => 
        col.prop && (col.prop.includes('name') || col.prop.includes('title') || col.prop.includes('username'))
    )
    if (titleColumn && titleColumn.prop) {
        return row[titleColumn.prop] || `ID: ${row[baTable.table.pk!]}`
    }
    return `ID: ${row[baTable.table.pk!]}`
}

// 获取字段值
const getFieldValue = (row: TableRow, prop?: string) => {
    if (!prop) return '-'
    const value = row[prop]
    if (value === null || value === undefined) return '-'
    return value
}

// 格式化字段值（支持字典替换）
const formatFieldValue = (row: TableRow, item: TableColumn) => {
    if (!item.prop) return '-'
    let value = getFieldValue(row, item.prop)
    
    // 如果有字典替换，使用字典值
    if (item.replaceValue && typeof value !== 'undefined' && value !== null) {
        const replaceVal = item.replaceValue[value]
        if (replaceVal !== undefined) {
            return replaceVal
        }
    }
    
    return value
}

// 检查行是否被选中
const isRowSelected = (row: TableRow) => {
    const selection = baTable.table.selection || []
    return selection.some((item: TableRow) => 
        item[baTable.table.pk!] === row[baTable.table.pk!]
    )
}

// 处理卡片点击
const handleCardClick = (row: TableRow) => {
    if (tableRef.value) {
        tableRef.value.toggleRowSelection(row)
    }
}

interface Props extends /* @vue-ignore */ ElTableProps {
    pagination?: boolean
}
const props = withDefaults(defineProps<Props>(), {
    pagination: true,
})

const fieldRenderer: Record<string, Component> = {}
const fieldRendererComponents: Record<string, any> = import.meta.glob('./fieldRender/**.vue', { eager: true })
for (const key in fieldRendererComponents) {
    const fileName = key.replace('./fieldRender/', '').replace('.vue', '')
    fieldRenderer[fileName] = fieldRendererComponents[key].default
}

const getRenderKey = (key: number, item: TableColumn, scope: any) => {
    if (item.getRenderKey && typeof item.getRenderKey == 'function') {
        return item.getRenderKey(scope.row, item, scope.column, scope.$index)
    }
    if (item.render == 'switch') {
        return item.render + item.prop
    }
    return key + scope.$index + '-' + item.render + '-' + (item.prop ? '-' + item.prop + '-' + scope.row[item.prop] : '')
}

const onTableSizeChange = (val: number) => {
    baTable.onTableAction('page-size-change', { size: val })
}

const onTableCurrentChange = (val: number) => {
    baTable.onTableAction('current-page-change', { page: val })
}

const onSortChange = ({ order, prop }: { order: string; prop: string }) => {
    baTable.onTableAction('sort-change', { prop: prop, order: order ? (order == 'ascending' ? 'asc' : 'desc') : '' })
}

const pageSizes = computed(() => {
    let defaultSizes = [10, 20, 50, 100]
    if (baTable.table.filter!.limit) {
        if (!defaultSizes.includes(baTable.table.filter!.limit)) {
            defaultSizes.push(baTable.table.filter!.limit)
        }
    }
    return defaultSizes
})

/*
 * 全选和取消全选
 * 实现子级同时选择和取消选中
 */
const onSelectAll = (selection: TableRow[]) => {
    if (isSelectAll(selection.map((row: TableRow) => row[baTable.table.pk!].toString()))) {
        selection.map((row: TableRow) => {
            if (row.children) {
                selectChildren(row.children, true)
            }
        })
    } else {
        tableRef.value?.clearSelection()
    }
}

/*
 * 是否是全选操作
 * 只检查第一个元素是否被选择
 * 全选时：selectIds为所有元素的id
 * 取消全选时：selectIds为所有子元素的id
 */
const isSelectAll = (selectIds: string[]) => {
    let data = baTable.table.data as TableRow[]
    for (const key in data) {
        return selectIds.includes(data[key][baTable.table.pk!].toString())
    }
    return false
}

/*
 * 选择子项-递归
 */
const selectChildren = (children: TableRow[], type: boolean) => {
    children.map((j: TableRow) => {
        toggleSelection(j, type)
        if (j.children) {
            selectChildren(j.children, type)
        }
    })
}

/*
 * 执行选择操作
 */
const toggleSelection = (row: TableRow, type: boolean) => {
    if (row) {
        nextTick(() => {
            tableRef.value?.toggleRowSelection(row, type)
        })
    }
}

/*
 * 手动选择时，同时选择子级
 */
const onSelect = (selection: TableRow[], row: TableRow) => {
    if (
        selection.some((item: TableRow) => {
            return row[baTable.table.pk!] === item[baTable.table.pk!]
        })
    ) {
        if (row.children) {
            selectChildren(row.children, true)
        }
    } else {
        if (row.children) {
            selectChildren(row.children, false)
        }
    }
}

/*
 * 记录选择的项
 */
const onSelectionChange = (selection: TableRow[]) => {
    baTable.onTableAction('selection-change', selection)
}

/*
 * 设置折叠所有-递归
 */
const setUnFoldAll = (children: TableRow[], unfold: boolean) => {
    for (const key in children) {
        tableRef.value?.toggleRowExpansion(children[key], unfold)
        if (children[key].children) {
            setUnFoldAll(children[key].children!, unfold)
        }
    }
}

/*
 * 折叠所有
 */
const unFoldAll = (unfold: boolean) => {
    setUnFoldAll(baTable.table.data!, unfold)
}

const getRef = () => {
    return tableRef.value
}

defineExpose({
    unFoldAll,
    getRef,
})
</script>

<style scoped lang="scss">
.ba-data-table :deep(.el-button + .el-button) {
    margin-left: 6px;
}
.ba-data-table :deep(.table-header-cell) .cell {
    color: var(--el-text-color-primary);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.table-pagination {
    box-sizing: border-box;
    width: 100%;
    max-width: 100%;
    background-color: var(--ba-bg-color-overlay);
    padding: 13px 15px;
    
    @media screen and (max-width: 768px) {
        padding: 10px 12px;
        
        :deep(.el-pagination) {
            justify-content: center;
            flex-wrap: wrap;
            
            .el-pagination__sizes,
            .el-pagination__total,
            .el-pagination__jump {
                display: none;
            }
            
            .btn-prev,
            .btn-next {
                padding: 0 8px;
            }
            
            .el-pager li {
                min-width: 32px;
                height: 32px;
                line-height: 32px;
                font-size: 13px;
            }
        }
    }
}

// 移动端卡片式表格
.mobile-table-cards {
    display: none;
    
    @media screen and (max-width: 768px) {
        display: block;
        padding: 10px 0;
    }
}

.mobile-table-card {
    background: var(--ba-bg-color-overlay);
    border: 1px solid var(--el-border-color-light);
    border-radius: 8px;
    margin-bottom: 12px;
    padding: 15px;
    transition: all 0.3s;
    cursor: pointer;
    
    &:active {
        background: var(--el-color-primary-light-9);
        transform: scale(0.98);
    }
    
    &.selected {
        border-color: var(--el-color-primary);
        background: var(--el-color-primary-light-9);
    }
    
    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 12px;
        padding-bottom: 10px;
        border-bottom: 1px solid var(--el-border-color-lighter);
        
        .card-title {
            font-size: 16px;
            font-weight: 600;
            color: var(--el-text-color-primary);
            flex: 1;
        }
        
        .card-actions {
            display: flex;
            gap: 8px;
        }
    }
    
    .card-content {
        .card-field {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding: 8px 0;
            border-bottom: 1px solid var(--el-border-color-extra-light);
            
            &:last-child {
                border-bottom: none;
            }
            
            .field-label {
                font-size: 13px;
                color: var(--el-text-color-secondary);
                min-width: 80px;
                flex-shrink: 0;
            }
            
            .field-value {
                font-size: 14px;
                color: var(--el-text-color-primary);
                text-align: right;
                flex: 1;
                word-break: break-word;
                
                :deep(.el-button) {
                    padding: 4px 8px;
                    font-size: 12px;
                }
            }
        }
    }
}

// 移动端隐藏桌面表格
@media screen and (max-width: 768px) {
    .ba-data-table {
        display: none;
    }
}

// 桌面端隐藏移动卡片
@media screen and (min-width: 769px) {
    .mobile-table-cards {
        display: none !important;
    }
}
</style>
