import {
    onBeforeUnmount,
    reactive,
    readonly,
    watch,
} from 'vue';

import {
    getChatNotifications,
    getChatSummary,
} from './caseChatApi';

const state = reactive({
    userId: 0,
    summary: {
        by_case: {},
        by_tab: {},

        total: 0,
    },
    notifications: [],
    notificationCount: 0,
    loading: false,
    error: '',
    toasts: [],
});

export const caseChatState = readonly(state);

let ownerActive = false;
let session = 0;
let version = 0;

let controller = null;
let scheduled = null;

const seenEvents = new Set();
const pendingToasts = new Map();
const toastTimers = new Map();

function errorText(error) {
    const response = error && error.response;
    const data = response && response.data;

    return data && data.message ?
        data.message :
        'Не удалось обновить уведомления чата.';
}

export function dismissChatToast(id) {
    const timer = toastTimers.get(id);

    if (timer) window.clearTimeout(timer);

    toastTimers.delete(id);
    state.toasts = state.toasts.filter(item => item.id !== id);
}

function addToast(notification) {
    const id = `message:${Number(notification.message_id)}`;

    if (state.toasts.some(item => item.id === id)) return;

    while (state.toasts.length >= 3) {
        dismissChatToast(state.toasts[0].id);
    }

    state.toasts.push({
        id,
        application_id: Number(notification.application_id),
        message_id: Number(notification.message_id),

        author_name: String(
            notification.author_name || 'Сотрудник'
        ),

        body: String(notification.body || ''),

        created_at: notification.created_at || null,
    });

    toastTimers.set(
        id,
        window.setTimeout(() => dismissChatToast(id), 8000)
    );
}

function scheduleSync(delay = 120) {
    if (!ownerActive || !state.userId) return;

    window.clearTimeout(scheduled);
    scheduled = window.setTimeout(syncState, delay);
}

export function invalidateCaseChatState() {
    version += 1;
    scheduleSync();
}

async function syncState() {
    if (!ownerActive || !state.userId || controller) return;

    const requestController = new AbortController();
    const requestSession = session;
    const requestVersion = version;

    controller = requestController;
    state.loading = true;

    try {
        const [summary, notifications] = await Promise.all([
            getChatSummary(requestController.signal),
            getChatNotifications(requestController.signal),
        ]);

        if (
            requestController.signal.aborted ||
            requestSession !== session ||
            requestVersion !== version
        ) {
            return;
        }

        const rawByTab = summary.by_tab || {};

        const byTab = {};

        for (const tab of[
                'requests',
                'applications',
                'acceptance',
                'archive',
                'trash',
            ]) {
            const value = Number(rawByTab[tab]);

            byTab[tab] = Number.isSafeInteger(value) && value > 0 ?
                value :
                0;
        }

        state.summary = {
            by_case: summary.by_case || {},
            by_tab: byTab,
            total: Number(summary.total || 0),
        };

        state.notifications = Array.isArray(
                notifications.notifications
            ) ?
            notifications.notifications : [];

        state.notificationCount = Number(
            notifications.unread_count || 0
        );

        state.error = '';

        /*
         * Всплывающий баннер показываем только после
         * подтверждения через API, что уведомление
         * действительно принадлежит текущему пользователю.
         */
        for (const [messageId] of pendingToasts) {
            const notification = state.notifications.find(
                item => Number(item.message_id) === messageId
            );

            if (notification) addToast(notification);

            pendingToasts.delete(messageId);
        }
    } catch (error) {
        if (!requestController.signal.aborted &&
            requestSession === session
        ) {
            state.error = errorText(error);
        }
    } finally {
        if (controller === requestController) {
            controller = null;
            state.loading = false;

            if (
                requestSession === session &&
                requestVersion !== version
            ) {
                scheduleSync(0);
            }
        }
    }
}

function acceptRealtimeEvent(event) {
    if (!state.userId) return;

    const payload = event.detail;

    if (!payload ||
        !payload.event_id ||
        !['message.created', 'read-state.changed']
        .includes(payload.kind)
    ) {
        return;
    }

    const eventId = String(payload.event_id);

    if (seenEvents.has(eventId)) return;

    seenEvents.add(eventId);

    // Ограничиваем размер памяти дедупликации.
    if (seenEvents.size > 3000) {
        seenEvents.delete(seenEvents.values().next().value);
    }

    if (
        payload.kind === 'message.created' &&
        payload.is_recipient === true
    ) {
        pendingToasts.set(
            Number(payload.message_id),
            Number(payload.application_id)
        );
    }

    /*
     * Внутреннее событие для открытого чата.
     * Оно уже прошло общую дедупликацию.
     */
    window.dispatchEvent(
        new CustomEvent('mandarin:case-chat-update', {
            detail: payload,
        })
    );

    invalidateCaseChatState();
}

function resetState(userId) {
    session += 1;
    version += 1;

    if (controller) controller.abort();

    controller = null;

    window.clearTimeout(scheduled);

    for (const timer of toastTimers.values()) {
        window.clearTimeout(timer);
    }

    toastTimers.clear();
    seenEvents.clear();
    pendingToasts.clear();

    state.userId = userId;
    state.summary = {
        by_case: {},
        by_tab: {},
        total: 0
    };
    state.notifications = [];
    state.notificationCount = 0;
    state.toasts = [];
    state.error = '';
    state.loading = false;
}

/*
 * Вызывается только один раз — из MainLayout.
 */
export function useCaseChatStateOwner(userIdSource) {
    if (ownerActive) {
        throw new Error(
            'Источник состояния CaseChat уже подключён.'
        );
    }

    ownerActive = true;

    window.addEventListener(
        'mandarin:case-chat-changed',
        acceptRealtimeEvent
    );

    function resync() {
        if (!document.hidden && state.userId) {
            invalidateCaseChatState();
        }
    }

    window.addEventListener('focus', resync);
    window.addEventListener('online', resync);
    document.addEventListener('visibilitychange', resync);

    const stopWatch = watch(
        userIdSource,
        value => {
            const id = Number(value);
            const normalized = Number.isSafeInteger(id) && id > 0 ?
                id :
                0;

            resetState(normalized);

            if (normalized) scheduleSync(0);
        }, { immediate: true }
    );

    /*
     * Резервная синхронизация после пропущенных событий.
     * Запросов на каждую строку реестра нет.
     */
    const polling = window.setInterval(resync, 60000);

    onBeforeUnmount(() => {
        stopWatch();
        window.clearInterval(polling);

        window.removeEventListener(
            'mandarin:case-chat-changed',
            acceptRealtimeEvent
        );

        window.removeEventListener('focus', resync);
        window.removeEventListener('online', resync);
        document.removeEventListener(
            'visibilitychange',
            resync
        );

        resetState(0);
        ownerActive = false;
    });
}