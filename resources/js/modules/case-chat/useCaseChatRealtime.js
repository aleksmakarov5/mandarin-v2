import {
    onBeforeUnmount,
    ref,
    watch,
} from 'vue';

import { echo } from '@laravel/echo-vue';

export function useCaseChatRealtime(userIdSource) {
    const subscribed = ref(false);
    const connectionError = ref('');

    let currentChannelName = null;
    let generation = 0;
    let disposed = false;

    function leaveCurrentChannel() {
        generation += 1;
        subscribed.value = false;

        if (currentChannelName) {
            echo().leave(currentChannelName);
            currentChannelName = null;
        }
    }

    const stopWatching = watch(
        () => Number(userIdSource()),

        userId => {
            leaveCurrentChannel();
            connectionError.value = '';

            if (
                disposed ||
                !Number.isSafeInteger(userId) ||
                userId <= 0
            ) {
                return;
            }

            const currentGeneration = generation;

            currentChannelName = 'case-chat.users.' + userId;

            const channel = echo().private(currentChannelName);

            channel.subscribed(() => {
                if (
                    disposed ||
                    currentGeneration !== generation
                ) {
                    return;
                }

                subscribed.value = true;
                connectionError.value = '';

                console.info(
                    '[CaseChat] Приватный канал подключён:',
                    'case-chat.users.' + userId
                );
            });

            channel.error(error => {
                if (
                    disposed ||
                    currentGeneration !== generation
                ) {
                    return;
                }

                subscribed.value = false;
                connectionError.value =
                    'Не удалось подключить приватный канал чата.';

                console.error(
                    '[CaseChat] Ошибка подписки:',
                    error
                );
            });

            channel.listen('.case-chat.ping', payload => {
                if (
                    disposed ||
                    currentGeneration !== generation
                ) {
                    return;
                }

                console.info(
                    '[CaseChat] Тестовое событие получено:',
                    payload
                );
            });

            channel.listen('.case-chat.changed', payload => {
                if (
                    disposed ||
                    currentGeneration !== generation
                ) {
                    return;
                }

                if (!payload ||
                    !['message.created', 'read-state.changed']
                    .includes(payload.kind)
                ) {
                    return;
                }

                console.info(
                    '[CaseChat] Изменение чата:',
                    payload
                );

                /*
                 * Здесь нет автоматической отметки прочитанности.
                 * Следующий патч подключит общий источник состояния
                 * и обработку события интерфейсом.
                 */
                window.dispatchEvent(
                    new CustomEvent(
                        'mandarin:case-chat-changed', {
                            detail: payload,
                        }
                    )
                );
            });
        },

        { immediate: true }
    );

    onBeforeUnmount(() => {
        disposed = true;
        stopWatching();
        leaveCurrentChannel();
    });

    return {
        subscribed,
        connectionError,
    };
}