import createAxios from '/@/utils/axios'

export const url = '/admin/notification.Index/'

export function push() {
    return createAxios(
        {
            url: url + 'push',
            method: 'get',
        },
        {
            showErrorMessage: false,
            showCodeMessage: false,
        }
    )
}

export function read(id: number) {
    return createAxios(
        {
            url: url + 'read',
            method: 'post',
            data: { id: id },
        },
        {
            showErrorMessage: false,
            showCodeMessage: false,
        }
    )
}

export function readall() {
    return createAxios(
        {
            url: url + 'readall',
            method: 'post',
        },
        {
            showErrorMessage: false,
            showCodeMessage: false,
        }
    )
}

export function setup(sound: string) {
    return createAxios(
        {
            url: url + 'setup',
            method: 'post',
            data: { sound: sound },
        },
        {
            showErrorMessage: false,
            showCodeMessage: false,
        }
    )
}

export function getsetup() {
    return createAxios(
        {
            url: url + 'getsetup',
            method: 'get',
        },
        {
            showErrorMessage: false,
            showCodeMessage: false,
        }
    )
}
