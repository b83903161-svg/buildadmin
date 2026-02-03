import { ref } from 'vue'
import { push } from '/@/api/backend/notification'
import { ElNotification } from 'element-plus'
import { Bell } from '@element-plus/icons-vue'
import { getUrl } from '/@/utils/axios'
import router from '/@/router'
import { auth, isAdminApp } from '/@/utils/common'
import { useAdminInfo } from '/@/stores/adminInfo'

const timer: anyObj = ref(null)
export const notification = {
    admin: () => {
        if (isAdminApp()) {
            setInterval(() => {
                const adminInfo = useAdminInfo()
                if (adminInfo.id == 0 || !auth({ name: '/admin/notification/index' })) return
                push().then((res) => {
                    if (res.data != null && res.data != '') {
                        const audio = new Audio()
                        audio.src = getUrl() + '/static/sounds/' + res.data.sound + '.mp3'
                        audio.play().catch(() => {})
                        ElNotification({
                            message: res.data.msg,
                            position: 'bottom-right',
                            duration: 20000,
                            icon: Bell,
                            onClick: () => {
                                router.push({ path: '/admin/notification/index' })
                            },
                        })
                    }
                })
            }, 5000)
        }
    },
}
