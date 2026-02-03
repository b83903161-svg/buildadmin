<template>
    <div class="default-main">
        <TableHeader :buttons="['refresh', 'delete', 'comSearch']">
            <el-popconfirm title="确认将所有通知标为已读吗?" @confirm="setReadAll">
                <template #reference>
                    <el-button class="table-header-operate" type="info">
                        <Icon color="#ffffff" name="el-icon-View" />
                        <span class="table-header-operate-text">全部标为已读</span>
                    </el-button>
                </template>
            </el-popconfirm>
            <el-button class="table-header-operate" type="warning" @click="dialog = true">
                <Icon color="#ffffff" name="el-icon-Setting" />
                <span class="table-header-operate-text">通知设置</span>
            </el-button>
        </TableHeader>
        <Table @row-click="setRead">
            <template #read_status_slot>
                <el-table-column prop="read_status" label="内容">
                    <template #default="scope">
                        <el-tag :type="scope.row.read_status == '1' ? 'info' : 'warning'"
                            >{{ scope.row.read_status == '1' ? '已读' : '未读' }}
                        </el-tag>
                        <span class="ml6" :class="scope.row.read_status == '1' ? '' : 'strong'" v-text="scope.row.msg"></span>
                    </template>
                </el-table-column>
            </template>
        </Table>
        <el-drawer ref="drawerRef" v-model="dialog" title="更改您的通知设置" direction="rtl" class="demo-drawer">
            <el-form-item label="选择提示音">
                <el-select v-model="sound" @change="playSound">
                    <el-option label="静音" value="silence" />
                    <el-option label="alarm" value="alarm" />
                    <el-option label="anticipate" value="anticipate" />
                    <el-option label="bell" value="bell" />
                    <el-option label="birdsong" value="birdsong" />
                    <el-option label="bloom" value="bloom" />
                    <el-option label="calypso" value="calypso" />
                    <el-option label="chime" value="chime" />
                    <el-option label="choo" value="choo" />
                    <el-option label="descent" value="descent" />
                    <el-option label="fanfare" value="fanfare" />
                    <el-option label="glass" value="glass" />
                    <el-option label="gotosleep" value="gotosleep" />
                    <el-option label="healthnotification" value="healthnotification" />
                    <el-option label="horn" value="horn" />
                    <el-option label="ladder" value="ladder" />
                    <el-option label="mailsent" value="mailsent" />
                    <el-option label="minuet" value="minuet" />
                    <el-option label="multiwayinvitation" value="multiwayinvitation" />
                    <el-option label="newmail" value="newmail" />
                    <el-option label="newsflash" value="newsflash" />
                    <el-option label="noir" value="noir" />
                    <el-option label="paymentsuccess" value="paymentsuccess" />
                    <el-option label="shake" value="shake" />
                    <el-option label="sherwoodforest" value="sherwoodforest" />
                    <el-option label="spell" value="spell" />
                    <el-option label="suspense" value="suspense" />
                    <el-option label="telegraph" value="telegraph" />
                    <el-option label="tiptoes" value="tiptoes" />
                    <el-option label="typewriters" value="typewriters" />
                    <el-option label="update" value="update" />
                </el-select>
            </el-form-item>
            <div class="demo-drawer__footer">
                <el-button type="primary" @click="btnSetupSubmit">确认修改</el-button>
            </div>
        </el-drawer>
    </div>
</template>

<script setup lang="ts">
import { ref, provide, onMounted } from 'vue'
import baTableClass from '/@/utils/baTable'
import { baTableApi } from '/@/api/common'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import Icon from '/@/components/icon/index.vue'
import { read, readall, setup, getsetup } from '/@/api/backend/notification'
import { getUrl } from '/@/utils/axios'

defineOptions({
    name: 'notification/index',
})

const dialog = ref(false)
const sound = ref()

const tableRef = ref()
const baTable = new baTableClass(new baTableApi('/admin/notification.Index/'), {
    pk: 'id',
    column: [
        { type: 'selection', align: 'center', operator: false },
        { label: 'ID', prop: 'id', show: false, operator: false },
        { label: '状态', render: 'slot', slotName: 'read_status_slot', operator: false },
        { label: '内容', prop: 'msg', show: false, operator: 'LIKE' },
        {
            label: '接收时间',
            prop: 'create_time',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            width: 160,
            timeFormat: 'yyyy-mm-dd hh:MM:ss',
        },
    ],
    dblClickNotEditColumn: ['all'],
})
const setRead = (row: anyObj) => {
    if (row.read_status == 1) return
    row.read_status = 1
    read(row.id)
}

const setReadAll = () => {
    readall().then(() => {
        baTable.getIndex()
    })
}

const playSound = () => {
    const audio = new Audio()
    audio.src = getUrl() + '/static/sounds/' + sound.value + '.mp3'
    audio.play().catch(() => {})
}

const btnSetupSubmit = () => {
    setup(sound.value).then(() => {
        dialog.value = false
    })
}

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getIndex()
    getsetup().then((res) => {
        sound.value = res.data.sound
    })
})
</script>

<style scoped lang="scss">
.table-header-operate {
    margin-left: 12px;
}

.strong {
    font-weight: bold;
}

.ml6 {
    margin-left: 6px;
}
</style>
