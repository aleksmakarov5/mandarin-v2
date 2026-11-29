import axios from 'axios';

function abortError() {
    return new DOMException('Отменено', 'AbortError');
}

function pause(milliseconds, signal) {
    return new Promise((resolve, reject) => {
        if (signal?.aborted) {
            reject(abortError());
            return;
        }

        let timer = null;

        const onAbort = () => {
            if (timer !== null) {
                window.clearTimeout(timer);
            }

            signal?.removeEventListener('abort', onAbort);
            reject(abortError());
        };

        timer = window.setTimeout(() => {
            signal?.removeEventListener('abort', onAbort);
            resolve();
        }, milliseconds);

        signal?.addEventListener('abort', onAbort, {
            once: true,
        });
    });
}

function responseMessage(error) {
    const validationErrors = error.response?.data?.errors;

    const validationMessage = validationErrors
        ? Object.values(validationErrors)
            .flat()
            .find(message => typeof message === 'string')
        : null;

    return validationMessage
        || error.response?.data?.message
        || error.message
        || 'Не удалось скачать документ.';
}

export async function downloadDocument({
    applicationId,
    documentId,
    signal,
    onPreparing,
}) {
    if (!applicationId || !documentId) {
        throw new Error('Не определён документ для скачивания.');
    }

    /*
     * Максимальное ожидание в браузере:
     * 10 минут при интервале 3 секунды.
     */
    const maxAttempts = 200;

    /*
     * Первый запрос может восстановить failed/building.
     * Последующие запросы только проверяют состояние.
     */
    let allowRetry = true;

    for (let attempt = 0; attempt < maxAttempts; attempt += 1) {
        if (signal?.aborted) {
            throw abortError();
        }

        let response;

        try {
            response = await axios.post(
                `/api/applications/${applicationId}`
                + `/documents/${documentId}/download`,
                {
                    retry: allowRetry,
                },
                {
                    signal,
                    headers: {
                        Accept: 'application/json',
                    },
                }
            );
        } catch (error) {
            if (
                signal?.aborted
                || error.code === 'ERR_CANCELED'
                || error.name === 'AbortError'
            ) {
                throw abortError();
            }

            throw new Error(responseMessage(error));
        }

        allowRetry = false;

        const payload = response.data;
        const data = payload?.data;

        if (data?.status === 'ready' && data.url) {
            const url = new URL(
                data.url,
                window.location.origin
            );

            if (url.origin !== window.location.origin) {
                throw new Error(
                    'Сервер вернул недопустимый адрес скачивания.'
                );
            }

            const link = window.document.createElement('a');

            link.href = url.href;
            link.referrerPolicy = 'no-referrer';
            link.hidden = true;
            link.rel = 'noopener';

            window.document.body.appendChild(link);
            link.click();
            link.remove();

            return;
        }

        /*
         * Поддерживаем все промежуточные состояния,
         * которые может вернуть сервер.
         */
        if (
            data?.status === 'processing'
            || data?.status === 'pending'
            || data?.status === 'building'
            || response.status === 202
        ) {
            onPreparing?.({
                attempt: attempt + 1,
                maxAttempts,
                status: data?.status || 'processing',
            });

            await pause(3000, signal);
            continue;
        }

        throw new Error(
            payload?.message
            || 'Сервер вернул неизвестное состояние скачивания.'
        );
    }

    throw new Error(
        'Архив ещё формируется. '
        + 'Откройте документ позже и повторите скачивание.'
    );
}