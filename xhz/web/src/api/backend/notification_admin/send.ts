import createAxios from '/@/utils/axios'

export const url = '/admin/notification_admin.Send/'

export function send(form: any) {
    return createAxios(
        {
            url: url + 'send',
            method: 'post',
            data: {
                send_type: form.send_type,
                content: form.content,
                group_id: form.group_id,
                admin_id: form.admin_id,
            },
        },
        {
            showErrorMessage: false,
            showCodeMessage: true,
            showSuccessMessage: true,
            loading: true,
        }
    )
}
