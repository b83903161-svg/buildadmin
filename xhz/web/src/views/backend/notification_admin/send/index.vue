<template>
    <el-card class="box-card">
        <el-form :model="form" label-width="120px">
            <el-form-item label="选择管理员" :required="true">
                <el-select v-model="form.send_type" placeholder="请选择">
                    <el-option label="全体" value="all" />
                    <el-option label="指定分组" value="group" />
                    <el-option label="指定管理员" value="admin" />
                </el-select>
            </el-form-item>
            <FormItem
                v-show="form.send_type === 'group'"
                :required="form.send_type === 'group'"
                label="选择分组"
                type="remoteSelect"
                v-model="form.group_id"
                :input-attr="{
                    pk: 'id',
                    field: 'name',
                    remoteUrl: '/admin/notification_admin.Send/groupList',
                }"
                placeholder="请选择"
            />
            <FormItem
                v-show="form.send_type === 'admin'"
                :required="form.send_type === 'admin'"
                label="选择管理员"
                type="remoteSelect"
                v-model="form.admin_id"
                :input-attr="{
                    pk: 'id',
                    field: 'username',
                    remoteUrl: '/admin/notification_admin.Send/adminList',
                }"
                placeholder="请选择"
            />

            <el-form-item label="消息内容" :required="true">
                <el-input type="textarea" rows="10" v-model="form.content" placeholder="请输入要发送的消息内容..." />
            </el-form-item>

            <el-form-item>
                <el-button type="primary" @click="send_notification(form)">发送</el-button>
            </el-form-item>
        </el-form>
    </el-card>
</template>

<script setup lang="ts">
import { reactive } from 'vue'
import { send } from '/@/api/backend/notification_admin/send'
import FormItem from '/@/components/formItem/index.vue'

defineOptions({
    name: 'notification_admin/send',
})

const form = reactive({
    send_type: '',
    content: '',
    group_id: '',
    admin_id: '',
})

const send_notification = (form: any) => {
    send(form).then((res: any) => {
        //form变量初始化
        form.send_type = ''
        form.content = ''
        form.group_id = ''
        form.admin_id = ''
    })
}
</script>
<style scoped lang="scss">
.el-card {
    margin: 15px;
}

.el-alert {
    margin-top: 5px;
    padding: 0 0 0 5px;
}
</style>
