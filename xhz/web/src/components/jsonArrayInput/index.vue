<template>
    <el-row class="json_item" v-if="state.value.length === 0 && props.placeholder">
        <div class="placeholder">{{ props.placeholder }}</div>
    </el-row>
    <el-row class="json_item" v-for="(item, idx) in state.value" :gutter="10" :key="idx">
        <el-col :span="22">
            <div class="el-row child_item" v-for="(config, index) in props.jsonItemsConfig" :key="index">
                <div class="el-form-item__label" :style="{ width: props.jsonItemLabelWidth + 'px' }">
                    {{ config.label ?? config.keyName }}
                </div>
                <div class="el-form-item__content">
                    <baInput v-model="item[config.keyName]" :type="config.type" :attr="config.attr" :data="config.data" />
                </div>
            </div>
        </el-col>
        <el-col :span="2">
            <el-button @click="onDelItem(idx)" size="small" icon="el-icon-Delete" circle />
        </el-col>
    </el-row>
    <el-button @click="onAddItem" icon="el-icon-Plus">{{ props.addButtonName ?? t('Add') }}</el-button>
</template>

<script setup lang="ts">
import { reactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import baInput from '/@/components/baInput/index.vue'
import type { InputAttr, InputData } from '/@/components/baInput'
const { t } = useI18n()
const emits = defineEmits<{
    (e: 'update:modelValue', value: any): void
}>()
interface jsonItemsConfigProps {
    keyName: string //keyName是实际的json键名
    defaultValue?: any //defaultValue是默认值
    //其他的和baInput一样
    label?: string
    type: string
    attr?: InputAttr
    data?: InputData
}

interface Props {
    modelValue: any[]
    jsonItemsConfig: jsonItemsConfigProps[]
    jsonItemLabelWidth?: number
    placeholder?: string
    addButtonName?: string
}
const props = withDefaults(defineProps<Props>(), {
    modelValue: () => [],
    jsonItemsConfig: () => [],
    jsonItemLabelWidth: 160,
})

const state = reactive({
    value: props.modelValue,
})

const onAddItem = () => {
    let obj: { [key: string]: any } = {}
    for (let config of props.jsonItemsConfig) {
        if (config.type === 'array' && !Array.isArray(config.defaultValue)) {
            obj[config.keyName] = []
        } else {
            obj[config.keyName] = config.defaultValue
        }
    }
    state.value.push(obj)
}

const onDelItem = (idx: number) => {
    state.value.splice(idx, 1)
}

watch(
    () => props.modelValue,
    (newVal) => {
        state.value = newVal
    }
)
watch(state.value, (newVal) => {
    emits('update:modelValue', newVal)
})
</script>

<style scoped lang="scss">
.placeholder {
    margin-left: 10px;
    color: var(--el-text-color-placeholder);
}
.json_item {
    border: 2px dashed var(--el-border-color);
    border-radius: 10px;
    width: 100%;
    margin-bottom: 10px;
}
.child_item {
    margin-top: 6px;
    margin-bottom: 6px;
}
</style>
