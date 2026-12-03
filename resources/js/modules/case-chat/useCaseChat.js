import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    unref,
    watch,
} from 'vue';

import {
    getChatContext,
    getChatMessages,
    getChatSummary,
    markChatMessageUnread,
    readChatMessages,
    sendChatMessage,
} from './caseChatApi';

const drafts = new Map();

function abortRequest(controller) {
    if (controller) {
        controller.abort();
    }
}

function getProperty(object, key, fallback = null) {
    if (
        object === null ||
        object === undefined
    ) {
        return fallback;
    }

    return object[key] === undefined ?
        fallback :
        object[key];
}

function getResponseData(error) {
    const response = error && error.response;

    return response && response.data ?
        response.data :
        null;
}

function randomUuid() {
    const cryptoApi = window.crypto;

    if (
        cryptoApi &&
        typeof cryptoApi.randomUUID === 'function'
    ) {
        return cryptoApi.randomUUID();
    }

    if (!cryptoApi ||
        typeof cryptoApi.getRandomValues !== 'function'
    ) {
        throw new Error(
            'Браузер не поддерживает генерацию UUID.'
        );
    }

    const bytes = new Uint8Array(16);

    cryptoApi.getRandomValues(bytes);

    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    const hex = Array.from(
        bytes,
        value => value.toString(16).padStart(2, '0')
    ).join('');

    return [
        hex.slice(0, 8),
        hex.slice(8, 12),
        hex.slice(12, 16),
        hex.slice(16, 20),
        hex.slice(20),
    ].join('-');
}

function emptyDraft() {
    return {
        body: '',
        audience: 'note',
        recipientIds: [],
        replyToId: null,
    };
}

function createDraft(applicationId) {
    const key = String(applicationId);

    if (!drafts.has(key)) {
        drafts.set(key, reactive(emptyDraft()));
    }

    return drafts.get(key);
}

function normalizeId(source) {
    const value = typeof source === 'function' ?
        source() :
        unref(source);

    const id = Number(value);

    return Number.isSafeInteger(id) && id > 0 ?
        id :
        null;
}

export function useCaseChat(applicationIdSource) {
    const applicationId = computed(() => {
        return normalizeId(applicationIdSource);
    });

    const context = ref(null);
    const messages = ref([]);
    const summary = ref({
        by_case: {},
        total: 0,
    });

    const loading = ref(false);
    const sending = ref(false);
    const error = ref('');
    const opened = ref(false);
    const hasMore = ref(false);

    const draft = computed(() => {
        const id = applicationId.value;

        return id === null ?
            reactive(emptyDraft()) :
            createDraft(id);
    });

    let disposed = false;
    let controller = null;
    let pollingTimer = null;

    const unreadCount = computed(() => {
        const id = applicationId.value;

        if (id === null) {
            return 0;
        }

        return Number(
            (
                summary.value.by_case &&
                summary.value.by_case[String(id)]
            ) || 0
        );
    });

    const visibleRecipients = computed(() => {
        const currentUserId = Number(
            getProperty(context.value, 'user_id', 0) || 0
        );

        return (getProperty(context.value, 'recipients', []) || [])
            .filter(user => Number(user.id) !== currentUserId);
    });

    const selectedReply = computed(() => {
        const id = Number(draft.value.replyToId);

        return messages.value.find(
            message => Number(message.id) === id
        ) || null;
    });

    function clearError() {
        error.value = '';
    }

    function errorMessage(requestError) {
        const data = getResponseData(requestError);

        if (data && data.errors) {
            const first = Object.values(data.errors)
                .flat()
                .find(value => typeof value === 'string');

            if (first) {
                return first;
            }
        }

        return data && data.message ||
            requestError.message ||
            'РќРµ СѓРґР°Р»РѕСЃСЊ РІС‹РїРѕР»РЅРёС‚СЊ Р·Р°РїСЂРѕСЃ.';
    }

    function sortMessages() {
        messages.value.sort((left, right) => {
            return Number(left.id) - Number(right.id);
        });
    }

    async function loadSummary(signal) {
        const data = await getChatSummary(signal);

        if (disposed) {
            return;
        }

        summary.value = {
            by_case: getProperty(data, 'by_case', {}) || {},
            total: Number(getProperty(data, 'total', 0) || 0),
        };
    }

    async function loadContext(signal) {
        const id = applicationId.value;

        if (id === null) {
            context.value = null;
            return;
        }

        context.value = await getChatContext(id, signal);

        if (getProperty(context.value, 'user_id', 0)) {
            const currentUserId = Number(
                context.value.user_id
            );

            draft.value.recipientIds =
                draft.value.recipientIds.filter(
                    recipientId =>
                    Number(recipientId) !== currentUserId
                );
        }
    }

    async function loadMessages(signal) {
        const id = applicationId.value;

        if (id === null) {
            messages.value = [];
            return;
        }

        const data = await getChatMessages(id, {}, signal);

        if (disposed) {
            return;
        }

        messages.value = Array.isArray(data && data.messages) ?
            data.messages : [];

        hasMore.value = getProperty(
            data,
            'has_more',
            false
        ) === true;

        sortMessages();
    }

    async function markVisibleAsRead(signal) {
        const id = applicationId.value;

        if (id === null) {
            return;
        }

        const ids = messages.value
            .filter(message => (
                message.is_unread === true &&
                message.can_mark_unread === true
            ))
            .map(message => Number(message.id))
            .filter(Number.isSafeInteger);

        if (!ids.length) {
            return;
        }

        await readChatMessages(id, ids, signal);

        for (const message of messages.value) {
            if (ids.includes(Number(message.id))) {
                message.is_unread = false;
            }
        }

        await loadSummary(signal);
    }

    async function refresh() {
        abortRequest(controller);

        const requestController = new AbortController();

        controller = requestController;
        loading.value = true;
        clearError();

        try {
            await Promise.all([
                loadContext(requestController.signal),
                loadMessages(requestController.signal),
                loadSummary(requestController.signal),
            ]);

            if (opened.value) {
                await markVisibleAsRead(
                    requestController.signal
                );
            }
        } catch (requestError) {
            if (
                requestController.signal.aborted ||
                disposed
            ) {
                return;
            }

            error.value = errorMessage(requestError);
        } finally {
            if (controller === requestController) {
                controller = null;
            }

            if (!disposed) {
                loading.value = false;
            }
        }
    }

    async function openChat() {
        opened.value = true;

        if (!context.value || !messages.value.length) {
            await refresh();
        } else {
            try {
                await markVisibleAsRead();
                await loadSummary();
            } catch (requestError) {
                error.value = errorMessage(requestError);
            }
        }
    }

    function closeChat() {
        opened.value = false;
    }

    function setReply(message) {
        draft.value.replyToId = Number(message.id);
    }

    function clearReply() {
        draft.value.replyToId = null;
    }

    function resetMessageFields() {
        draft.value.body = '';
        draft.value.audience = 'note';
        draft.value.recipientIds = [];
        draft.value.replyToId = null;
    }

    async function send() {
        if (sending.value) {
            return;
        }

        const id = applicationId.value;

        if (id === null) {
            return;
        }

        const body = String(
            draft.value.body || ''
        ).trim();

        if (!body &&
            draft.value.audience !== 'selected'
        ) {
            error.value = 'РќР°РїРёС€РёС‚Рµ СЃРѕРѕР±С‰РµРЅРёРµ.';
            return;
        }

        if (
            draft.value.audience === 'selected' &&
            !draft.value.recipientIds.length
        ) {
            error.value = 'Р’С‹Р±РµСЂРёС‚Рµ РїРѕР»СѓС‡Р°С‚РµР»РµР№.';
            return;
        }

        sending.value = true;
        clearError();

        const requestController = new AbortController();

        try {
            const payload = {
                client_token: randomUuid(),
                body: body || null,
                audience: draft.value.audience,
                recipient_ids: draft.value.audience === 'selected' ?
                    draft.value.recipientIds.map(Number) : [],
                reply_to_id: draft.value.replyToId ?
                    Number(draft.value.replyToId) : null,
            };

            const data = await sendChatMessage(
                id,
                payload,
                requestController.signal
            );

            const created = data && data.message;

            if (!created || !created.id) {
                throw new Error(
                    'РЎРµСЂРІРµСЂ РІРµСЂРЅСѓР» РЅРµРєРѕСЂСЂРµРєС‚РЅРѕРµ СЃРѕРѕР±С‰РµРЅРёРµ.'
                );
            }

            const exists = messages.value.some(
                message => Number(message.id) ===
                Number(created.id)
            );

            if (!exists) {
                messages.value.push(created);
                sortMessages();
            }

            resetMessageFields();

            await loadSummary(
                requestController.signal
            );
        } catch (requestError) {
            if (!requestController.signal.aborted) {
                error.value = errorMessage(requestError);
            }
        } finally {
            sending.value = false;
        }
    }

    async function markUnread(message) {
        const id = applicationId.value;

        if (
            id === null ||
            message.can_mark_unread !== true
        ) {
            return;
        }

        clearError();

        try {
            await markChatMessageUnread(
                id,
                Number(message.id)
            );

            message.is_unread = true;

            await loadSummary();
        } catch (requestError) {
            error.value = errorMessage(requestError);
        }
    }

    function startPolling() {
        window.clearInterval(pollingTimer);

        pollingTimer = window.setInterval(async() => {
            if (disposed || !applicationId.value) {
                return;
            }

            try {
                await loadSummary();

                if (opened.value && !loading.value) {
                    await loadMessages();
                }
            } catch (requestError) {
                if (!disposed) {
                    error.value = errorMessage(requestError);
                }
            }
        }, 15000);
    }

    function stopPolling() {
        window.clearInterval(pollingTimer);
        pollingTimer = null;
    }

    watch(
        applicationId,
        async() => {
            context.value = null;
            messages.value = [];
            summary.value = {
                by_case: {},
                total: 0,
            };

            if (applicationId.value) {
                await refresh();
            }
        }, { immediate: true }
    );

    onMounted(() => {
        startPolling();
    });

    onBeforeUnmount(() => {
        disposed = true;
        abortRequest(controller);
        stopPolling();
    });

    return {
        applicationId,
        context,
        messages,
        summary,
        draft,
        opened,
        loading,
        sending,
        error,
        hasMore,
        unreadCount,
        visibleRecipients,
        selectedReply,

        openChat,
        closeChat,
        refresh,
        send,
        setReply,
        clearReply,
        markUnread,
    };
}