<template>
    <div class="lottery-number-render">
        <span 
            v-if="openNumber" 
            class="lottery-number-circle"
            :class="getColorClass(color)"
        >
            {{ openNumber }}
        </span>
        <span v-else>--</span>
    </div>
</template>

<script setup lang="ts">
import { TableColumnCtx } from 'element-plus'
import { computed } from 'vue'
import { getCellValue } from '/@/components/table/index'

interface Props {
    row: TableRow
    field: TableColumn
    column: TableColumnCtx<TableRow>
    index: number
}

const props = defineProps<Props>()

// 获取开奖号
const openNumber = computed(() => {
    return getCellValue(props.row, props.field, props.column, props.index) || ''
})

// 从 open_arr 中获取 color
const color = computed(() => {
    const openArr = (props.row as any).open_arr
    if (!openArr || !Array.isArray(openArr)) {
        return ''
    }
    
    // 查找 color 项
    const colorItem = openArr.find((item: any) => item && item.key === 'color')
    if (colorItem && colorItem.value) {
        return colorItem.value
    }
    
    return ''
})

// 根据颜色值获取 CSS 类名
const getColorClass = (colorValue: string): string => {
    if (!colorValue) {
        return 'color-default'
    }
    
    const colorLower = colorValue.toLowerCase()
    
    // 处理英文颜色
    if (colorLower === 'red') {
        return 'color-red'
    } else if (colorLower === 'blue') {
        return 'color-blue'
    } else if (colorLower === 'green') {
        return 'color-green'
    }
    
    // 处理中文颜色
    if (colorValue === '红') {
        return 'color-red'
    } else if (colorValue === '蓝') {
        return 'color-blue'
    } else if (colorValue === '绿') {
        return 'color-green'
    }
    
    return 'color-default'
}
</script>

<style scoped lang="scss">
.lottery-number-render {
    display: flex;
    align-items: center;
    justify-content: center;
}

.lottery-number-circle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    font-weight: bold;
    font-size: 14px;
    color: #fff;
    
    &.color-red {
        background-color: #f56c6c;
    }
    
    &.color-blue {
        background-color: #409eff;
    }
    
    &.color-green {
        background-color: #67c23a;
    }
    
    &.color-default {
        background-color: #909399;
    }
}
</style>

