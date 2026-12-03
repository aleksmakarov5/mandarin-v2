import {
    onBeforeUnmount,
    ref,
    unref,
    watch,
} from 'vue';

import axios from 'axios';

function noAccess() {
    return {
        read: false,
        edit: false,
        generate: false,
    };
}

export function useDefectationPermissions(applicationIdSource) {
    const permissions = ref(noAccess());
    const loading = ref(false);
    const error = ref('');

    let controller = null;
    let sequence = 0;
    let disposed = false;

    function applicationId() {
        const value = typeof applicationIdSource === 'function'
            ? applicationIdSource()
            : unref(applicationIdSource);

        return Number(value);
    }

    async function refresh() {
        controller?.abort();

        const currentSequence = ++sequence;
        const id = applicationId();

        error.value = '';

        if (
            !Number.isSafeInteger(id)
            || id <= 0
        ) {
            permissions.value = noAccess();
            loading.value = false;
            controller = null;
            return;
        }

        const requestController = new AbortController();

        controller = requestController;
        loading.value = true;

        try {
            const response = await axios.get(
                `/api/applications/${id}/defectation/permissions`,
                {
                    signal: requestController.signal,
                    timeout: 15000,
                    headers: {
                        Accept: 'application/json',
                    },
                }
            );

            if (
                disposed
                || currentSequence !== sequence
                || id !== applicationId()
            ) {
                return;
            }

            const data = response.data?.data;

            if (
                !data
                || typeof data.read !== 'boolean'
                || typeof data.edit !== 'boolean'
                || typeof data.generate !== 'boolean'
            ) {
                throw new Error(
                    'Некорректный ответ прав дефектовки.'
                );
            }

            /*
             * Не разрешаем действие без права чтения,
             * даже при некорректном сочетании полей ответа.
             */
            permissions.value = {
                read: data.read,
                edit: data.read && data.edit,
                generate:
                    data.read
                    && data.edit
                    && data.generate,
            };
        } catch (requestError) {
            if (
                disposed
                || currentSequence !== sequence
                || requestController.signal.aborted
            ) {
                return;
            }

            permissions.value = noAccess();

            error.value = requestError.response?.data?.message
                || requestError.message
                || 'Не удалось проверить доступ к дефектовке.';
        } finally {
            if (
                !disposed
                && currentSequence === sequence
            ) {
                loading.value = false;
                controller = null;
            }
        }
    }

    watch(
        applicationId,
        () => {
            /*
             * При смене дела не переносим разрешения
             * предыдущего дела на новое.
             */
            permissions.value = noAccess();

            void refresh();
        },
        { immediate: true }
    );

    onBeforeUnmount(() => {
        disposed = true;
        sequence += 1;
        controller?.abort();
    });

    return {
        permissions,
        loading,
        error,
        refresh,
    };
}