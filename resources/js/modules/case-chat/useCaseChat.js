import {
    computed,
    onActivated,
    onBeforeUnmount,
    onDeactivated,
    onMounted,
    reactive,
    ref,
    unref,
    watch,
} from 'vue';

import {
    getChatContext,
    getChatMessage,
    getChatMessages,
    markChatMessageUnread,
    readChatMessages,
    sendChatMessage,
} from './caseChatApi';

import {
    caseChatState,
    invalidateCaseChatState,
} from './caseChatState';

/*
 * Черновики живут вне экземпляра компонента.
 * Ключ: пользователь + дело.
 *
 * Поэтому скрытие чата и переключение вкладок
 * не удаляют текст, адресатов и выбранные изображения.
 *
 * После перезагрузки страницы выбранные File не сохраняются.
 */
const drafts = new Map();

const imageIdentities = new WeakMap();

function newDraft() {
    return reactive({
        body: '',
        audience: 'note',
        recipientIds: [],
        replyToId: null,
        images: [],

        _signature: null,
        _token: null,
    });
}

function resetDraft(target) {
    Object.assign(target, {
        body: '',
        audience: 'note',
        recipientIds: [],
        replyToId: null,
        images: [],

        _signature: null,
        _token: null,
    });
}

function uuid() {
    const api = window.crypto;

    if (
        api &&
        typeof api.randomUUID === 'function'
    ) {
        return api.randomUUID();
    }

    if (!api ||
        typeof api.getRandomValues !== 'function'
    ) {
        throw new Error(
            'Браузер не поддерживает безопасную генерацию UUID.'
        );
    }

    const bytes = new Uint8Array(16);

    api.getRandomValues(bytes);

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

function normalizeId(value) {
    const id = Number(value);

    return Number.isSafeInteger(id) && id > 0 ?
        id :
        null;
}

function errorText(requestError) {
    const response = requestError && requestError.response;
    const data = response && response.data;

    if (data && data.errors) {
        const first = Object.values(data.errors)
            .flat()
            .find(item => typeof item === 'string');

        if (first) {
            return first;
        }
    }

    if (data && typeof data.message === 'string') {
        return data.message;
    }

    if (
        requestError &&
        typeof requestError.message === 'string' &&
        !response
    ) {
        return requestError.message;
    }

    return 'Не удалось выполнить запрос чата.';
}

function messageFields(sourceDraft) {
    const recipientIds = Array.isArray(
            sourceDraft.recipientIds
        ) ?
        sourceDraft.recipientIds :
        [];

    const images = Array.isArray(sourceDraft.images) ?
        sourceDraft.images :
        [];

    return {
        body: String(sourceDraft.body || '').trim(),

        audience: sourceDraft.audience || 'note',

        recipient_ids: sourceDraft.audience === 'selected' ?
            [...new Set(
                recipientIds
                .map(Number)
                .filter(id => (
                    Number.isSafeInteger(id) &&
                    id > 0
                ))
            )].sort((a, b) => a - b) :
            [],

        reply_to_id: normalizeId(
            sourceDraft.replyToId
        ),

        images: [...images],
    };
}

function messageSignature(fields) {
    const images = Array.isArray(fields.images) ?
        fields.images :
        [];

    return JSON.stringify({
        body: fields.body,
        audience: fields.audience,
        recipient_ids: fields.recipient_ids,
        reply_to_id: fields.reply_to_id,

        /*
         * Для File используем стабильный ID объекта,
         * а не JSON.stringify(File), который возвращает {}.
         */
        images: images.map(file => {
            if (!(file instanceof File)) {
                throw new Error(
                    'Во вложениях найден некорректный файл. ' +
                    'Выберите изображения повторно.'
                );
            }

            if (!imageIdentities.has(file)) {
                imageIdentities.set(file, uuid());
            }

            return imageIdentities.get(file);
        }),
    });
}

function validateImages(images) {
    if (images.length > 8) {
        throw new Error(
            'Можно приложить не более восьми изображений.'
        );
    }

    const allowed = new Set([
        'image/jpeg',
        'image/png',
        'image/webp',
    ]);

    for (const file of images) {
        if (!(file instanceof File)) {
            throw new Error(
                'Выберите изображения повторно.'
            );
        }

        if (!allowed.has(file.type)) {
            throw new Error(
                'Разрешены изображения JPEG, PNG и WebP.'
            );
        }

        if (file.size > 10 * 1024 * 1024) {
            throw new Error(
                'Каждое изображение должно быть не больше 10 МиБ.'
            );
        }

        if (file.size === 0) {
            throw new Error(
                'Нельзя отправить пустой файл.'
            );
        }
    }
}

export function useCaseChat(applicationIdSource) {
    const applicationId = computed(() => {
        const value = typeof applicationIdSource === 'function' ?
            applicationIdSource() :
            unref(applicationIdSource);

        return normalizeId(value);
    });

    const context = ref(null);
    const messages = ref([]);

    const opened = ref(false);
    const loading = ref(false);
    const loadingOlder = ref(false);
    const sending = ref(false);

    const error = ref('');
    const hasMore = ref(false);

    const fallbackDraft = newDraft();

    const draft = computed(() => {
        const caseId = applicationId.value;
        const userId = normalizeId(caseChatState.userId);

        if (!caseId || !userId) {
            return fallbackDraft;
        }

        const key = `${userId}:${caseId}`;

        if (!drafts.has(key)) {
            drafts.set(key, newDraft());
        }

        return drafts.get(key);
    });

    const summary = computed(
        () => caseChatState.summary
    );

    const unreadCount = computed(() => {
        const value = summary.value;
        const byCase = value && value.by_case ?
            value.by_case :
            {};

        return Number(
            byCase[String(applicationId.value)] || 0
        );
    });

    const visibleRecipients = computed(() => {
        const data = context.value;

        if (!data || !Array.isArray(data.recipients)) {
            return [];
        }

        return data.recipients.filter(
            user => Number(user.id) !== Number(data.user_id)
        );
    });

    const selectedReply = computed(() => {
        const id = normalizeId(draft.value.replyToId);

        if (!id) {
            return null;
        }

        return messages.value.find(
            message => Number(message.id) === id
        ) || null;
    });

    /*
     * После ручной отметки «Непрочитанное»
     * автоматическое прочтение блокируется
     * до следующего открытия чата.
     */
    const heldUnread = new Set();

    const pendingUnread = new Set();

    let scope = null;
    let disposed = false;
    let active = true;

    let listTask = null;
    let readTask = null;
    let refreshAgain = false;

    let dataVersion = 0;
    let polling = null;

    /*
     * Курсоры истории не вычисляются из messages:
     * ensureMessage() может отдельно загрузить
     * очень старое сообщение по ссылке из ответа.
     */
    let historyInitialized = false;
    let oldestCursor = null;
    let newestCursor = 0;

    function current(requestScope) {
        return Boolean(!disposed &&
            requestScope &&
            scope === requestScope &&
            !requestScope.controller.signal.aborted
        );
    }

    function merge(rows) {
        if (!Array.isArray(rows)) {
            return;
        }

        const combined = new Map(
            messages.value.map(item => [
                Number(item.id),
                item,
            ])
        );

        for (const item of rows) {
            const id = normalizeId(item && item.id);

            if (id) {
                combined.set(id, item);
            }
        }

        messages.value = [...combined.values()].sort(
            (a, b) => Number(a.id) - Number(b.id)
        );
    }

    function handleError(
        requestError,
        requestScope,
        applicationRequest = false
    ) {
        if (!current(requestScope)) {
            return;
        }

        error.value = errorText(requestError);

        const response = requestError &&
            requestError.response;

        const status = response ?
            response.status :
            null;

        if (
            status === 401 ||
            status === 403 ||
            (applicationRequest && status === 404)
        ) {
            messages.value = [];
            context.value = null;
            opened.value = false;

            historyInitialized = false;
            oldestCursor = null;
            newestCursor = 0;
            hasMore.value = false;
        }
    }

    async function refresh() {
        const requestScope = scope;

        if (!current(requestScope) || !active) {
            return;
        }

        if (listTask) {
            refreshAgain = true;
            return listTask;
        }

        const revision = dataVersion;

        loading.value = true;
        error.value = '';

        const task = (async() => {
            try {
                const signal = requestScope.controller.signal;

                const remoteContext = await getChatContext(
                    requestScope.id,
                    signal
                );

                if (!current(requestScope)) {
                    return;
                }

                if (!remoteContext ||
                    !Array.isArray(remoteContext.recipients)
                ) {
                    throw new Error(
                        'Сервер вернул некорректный контекст чата.'
                    );
                }

                const roleChanged = Boolean(
                    context.value &&
                    context.value.role !== remoteContext.role
                );

                const initial = !historyInitialized ||
                    roleChanged;

                const collected = [];

                let initialPage = null;
                let cursor = newestCursor;
                let moreForward = false;

                if (initial) {
                    initialPage = await getChatMessages(
                        requestScope.id, {},
                        signal
                    );

                    if (!Array.isArray(initialPage.messages)) {
                        throw new Error(
                            'Сервер вернул некорректную историю чата.'
                        );
                    }

                    collected.push(...initialPage.messages);

                    cursor = Number(
                        initialPage.newest_id || 0
                    );
                } else {
                    /*
                     * Догружаем новые сообщения по курсору.
                     * Это восстанавливает пропущенные события
                     * после временного разрыва WebSocket.
                     *
                     * За один проход — максимум 10 страниц.
                     */
                    for (let page = 0; page < 10; page++) {
                        const data = await getChatMessages(
                            requestScope.id, { after: cursor },
                            signal
                        );

                        if (!Array.isArray(data.messages)) {
                            throw new Error(
                                'Сервер вернул некорректную историю чата.'
                            );
                        }

                        collected.push(...data.messages);

                        const nextCursor = Number(
                            data.newest_id || cursor
                        );

                        moreForward = data.has_more === true;

                        if (!moreForward ||
                            nextCursor <= cursor
                        ) {
                            cursor = nextCursor;
                            moreForward = false;
                            break;
                        }

                        cursor = nextCursor;
                    }
                }

                if (!current(requestScope)) {
                    return;
                }

                /*
                 * Пока выполнялся запрос, могли измениться
                 * прочитанность или локально добавиться
                 * отправленное сообщение.
                 *
                 * Устаревший ответ не применяем.
                 */
                if (revision !== dataVersion) {
                    refreshAgain = true;
                    return;
                }

                if (roleChanged) {
                    messages.value = [];
                    heldUnread.clear();
                }

                context.value = remoteContext;
                merge(collected);

                newestCursor = Math.max(
                    newestCursor,
                    cursor
                );

                if (initial) {
                    historyInitialized = true;

                    oldestCursor = normalizeId(
                        initialPage.oldest_id
                    );

                    newestCursor = cursor;
                    hasMore.value =
                        initialPage.has_more === true;
                }

                if (moreForward) {
                    refreshAgain = true;
                }
            } catch (requestError) {
                handleError(
                    requestError,
                    requestScope,
                    true
                );
            }
        })();

        listTask = task;

        try {
            await task;
        } finally {
            if (listTask === task) {
                listTask = null;

                if (current(requestScope)) {
                    loading.value = false;

                    if (refreshAgain && active) {
                        refreshAgain = false;
                        void refresh();
                    }
                }
            }
        }
    }

    async function loadOlder() {
        const requestScope = scope;

        if (!current(requestScope) ||
            !active ||
            loadingOlder.value ||
            loading.value ||
            !hasMore.value ||
            !oldestCursor
        ) {
            return;
        }

        const revision = dataVersion;

        loadingOlder.value = true;
        error.value = '';

        try {
            const data = await getChatMessages(
                requestScope.id, { before: oldestCursor },
                requestScope.controller.signal
            );

            if (!current(requestScope) ||
                revision !== dataVersion
            ) {
                return;
            }

            if (!Array.isArray(data.messages)) {
                throw new Error(
                    'Сервер вернул некорректную историю чата.'
                );
            }

            merge(data.messages);

            const previousCursor = normalizeId(
                data.oldest_id
            );

            if (previousCursor) {
                oldestCursor = previousCursor;
            }

            hasMore.value = data.has_more === true &&
                data.messages.length > 0;
        } catch (requestError) {
            handleError(
                requestError,
                requestScope
            );
        } finally {
            if (current(requestScope)) {
                loadingOlder.value = false;
            }
        }
    }

    async function ensureMessage(messageId) {
        const requestScope = scope;
        const id = normalizeId(messageId);

        if (!current(requestScope) || !id) {
            return null;
        }

        const existing = messages.value.find(
            item => Number(item.id) === id
        );

        if (existing) {
            return existing;
        }

        /*
         * При параллельном изменении прочитанности
         * повторяем загрузку, а не применяем старую версию.
         */
        for (let attempt = 0; attempt < 3; attempt++) {
            const revision = dataVersion;

            try {
                const data = await getChatMessage(
                    requestScope.id,
                    id,
                    requestScope.controller.signal
                );

                if (!current(requestScope)) {
                    return null;
                }

                if (revision !== dataVersion) {
                    continue;
                }

                if (!data || !data.message) {
                    throw new Error(
                        'Сервер не вернул сообщение.'
                    );
                }

                merge([data.message]);

                return messages.value.find(
                    item => Number(item.id) === id
                ) || null;
            } catch (requestError) {
                handleError(
                    requestError,
                    requestScope
                );

                return null;
            }
        }

        if (current(requestScope)) {
            void refresh();
        }

        return null;
    }

    async function openChat() {
        if (!opened.value) {
            heldUnread.clear();
        }

        opened.value = true;

        await refresh();

        /*
         * Открытие чата НЕ помечает историю прочитанной.
         * Это делает useChatVisibility через readMessages().
         */
        invalidateCaseChatState();
    }

    function closeChat() {
        opened.value = false;
    }

    function setReply(message) {
        draft.value.replyToId = normalizeId(
            message && message.id
        );
    }

    function clearReply() {
        draft.value.replyToId = null;
    }

    async function send() {
        const requestScope = scope;

        if (!current(requestScope) ||
            sending.value
        ) {
            return;
        }

        const sourceDraft = draft.value;

        sending.value = true;
        error.value = '';

        try {
            const fields = messageFields(sourceDraft);

            if (!fields.body &&
                fields.images.length === 0
            ) {
                throw new Error(
                    'Напишите сообщение или приложите изображение.'
                );
            }

            if (fields.body.length > 10000) {
                throw new Error(
                    'Сообщение не должно превышать 10 000 символов.'
                );
            }

            if (!['note', 'selected', 'all']
                .includes(fields.audience)
            ) {
                throw new Error(
                    'Выбран некорректный режим отправки.'
                );
            }

            /*
             * Для ответа получатель может быть добавлен
             * сервером автоматически — автор исходного
             * сообщения.
             */
            if (
                fields.audience === 'selected' &&
                fields.recipient_ids.length === 0 &&
                !fields.reply_to_id
            ) {
                throw new Error(
                    'Выберите получателей.'
                );
            }

            validateImages(fields.images);

            const signature = messageSignature(fields);

            /*
             * После сетевой ошибки повтор неизменённого
             * сообщения использует прежний client_token.
             */
            if (
                sourceDraft._signature !== signature ||
                !sourceDraft._token
            ) {
                sourceDraft._signature = signature;
                sourceDraft._token = uuid();
            }

            const data = await sendChatMessage(
                requestScope.id, {
                    ...fields,
                    client_token: sourceDraft._token,
                },
                requestScope.controller.signal
            );

            if (!current(requestScope)) {
                return;
            }

            if (!data ||
                !data.message ||
                !normalizeId(data.message.id)
            ) {
                throw new Error(
                    'Сервер вернул некорректный ответ отправки.'
                );
            }

            dataVersion += 1;

            merge([data.message]);

            /*
             * Не стираем черновик, если его изменили
             * во время выполнения запроса.
             */
            if (
                messageSignature(
                    messageFields(sourceDraft)
                ) === signature
            ) {
                resetDraft(sourceDraft);
            }

            invalidateCaseChatState();
        } catch (requestError) {
            /*
             * Текст, изображения и токен остаются
             * в черновике для повторной отправки.
             */
            handleError(
                requestError,
                requestScope
            );
        } finally {
            if (current(requestScope)) {
                sending.value = false;
            }
        }
    }

    async function readMessages(messageIds) {
        const requestScope = scope;

        if (!current(requestScope) ||
            !active ||
            !opened.value ||
            document.hidden ||
            !document.hasFocus() ||
            readTask ||
            !Array.isArray(messageIds)
        ) {
            return;
        }

        const requested = new Set(
            messageIds.map(Number)
        );

        const ids = messages.value
            .filter(item => {
                const id = Number(item.id);

                return requested.has(id) &&
                    item.is_unread === true &&
                    item.can_mark_unread === true &&
                    !heldUnread.has(id) &&
                    !pendingUnread.has(id);
            })
            .slice(0, 100)
            .map(item => Number(item.id));

        if (!ids.length) {
            return;
        }

        dataVersion += 1;

        const task = (async() => {
            try {
                const data = await readChatMessages(
                    requestScope.id,
                    ids,
                    requestScope.controller.signal
                );

                if (!current(requestScope)) {
                    return;
                }

                const confirmed = new Set(
                    (
                        data &&
                        Array.isArray(data.read_ids) ?
                        data.read_ids :
                        []
                    ).map(Number)
                );

                for (const item of messages.value) {
                    const id = Number(item.id);

                    if (
                        confirmed.has(id) &&
                        !heldUnread.has(id) &&
                        !pendingUnread.has(id)
                    ) {
                        item.is_unread = false;
                    }
                }

                invalidateCaseChatState();
            } catch (requestError) {
                handleError(
                    requestError,
                    requestScope
                );
            } finally {
                if (current(requestScope)) {
                    dataVersion += 1;
                }
            }
        })();

        readTask = task;

        try {
            await task;
        } finally {
            if (readTask === task) {
                readTask = null;
            }
        }
    }

    async function markUnread(message) {
        const requestScope = scope;
        const id = normalizeId(message && message.id);

        if (!current(requestScope) ||
            !id ||
            message.can_mark_unread !== true ||
            pendingUnread.has(id)
        ) {
            return;
        }

        heldUnread.add(id);
        pendingUnread.add(id);

        error.value = '';

        /*
         * Уже отправленное автоматическое прочтение
         * должно закончиться раньше ручного unread.
         */
        const pendingRead = readTask;

        if (pendingRead) {
            await pendingRead;
        }

        if (!current(requestScope)) {
            return;
        }

        dataVersion += 1;

        try {
            await markChatMessageUnread(
                requestScope.id,
                id,
                requestScope.controller.signal
            );

            if (!current(requestScope)) {
                return;
            }

            const item = messages.value.find(
                row => Number(row.id) === id
            );

            if (item) {
                item.is_unread = true;
            }

            invalidateCaseChatState();
        } catch (requestError) {
            handleError(
                requestError,
                requestScope
            );
        } finally {
            if (current(requestScope)) {
                pendingUnread.delete(id);
                dataVersion += 1;
            }
        }
    }

    function realtimeUpdate(event) {
        const payload = event && event.detail;

        if (!payload ||
            !scope ||
            Number(payload.application_id) !== scope.id
        ) {
            return;
        }

        if (!['message.created', 'read-state.changed']
            .includes(payload.kind)
        ) {
            return;
        }

        dataVersion += 1;

        if (payload.kind === 'read-state.changed') {
            const ids = new Set(
                (
                    Array.isArray(payload.message_ids) ?
                    payload.message_ids :
                    []
                ).map(Number)
            );

            if (
                payload.is_unread === true &&
                opened.value
            ) {
                ids.forEach(id => heldUnread.add(id));
            }

            for (const item of messages.value) {
                if (ids.has(Number(item.id))) {
                    item.is_unread =
                        payload.is_unread === true;
                }
            }
        }

        if (
            payload.kind === 'message.created' &&
            opened.value &&
            active
        ) {
            /*
             * Через WebSocket приходит только ID.
             * Текст и изображения получаем через API
             * с проверкой доступа.
             */
            void ensureMessage(payload.message_id);
        }
    }

    watch(
        [
            applicationId,
            () => normalizeId(caseChatState.userId),
        ],
        ([id, userId], previous) => {
            if (scope) {
                scope.controller.abort();
            }

            /*
             * Не переносим черновики между разными
             * авторизованными пользователями.
             */
            if (
                previous &&
                previous[1] !== userId
            ) {
                drafts.clear();
                resetDraft(fallbackDraft);
            }

            scope = id && userId ?
                {
                    id,
                    userId,
                    controller: new AbortController(),
                } :
                null;

            dataVersion += 1;

            listTask = null;
            readTask = null;
            refreshAgain = false;

            historyInitialized = false;
            oldestCursor = null;
            newestCursor = 0;

            heldUnread.clear();
            pendingUnread.clear();

            context.value = null;
            messages.value = [];

            opened.value = false;
            loading.value = false;
            loadingOlder.value = false;
            sending.value = false;

            hasMore.value = false;
            error.value = '';

            if (scope && active) {
                void refresh();
            }
        }, { immediate: true }
    );

    onMounted(() => {
        window.addEventListener(
            'mandarin:case-chat-update',
            realtimeUpdate
        );

        /*
         * Резервное восстановление истории.
         * Глобальные счётчики обновляет caseChatState.
         */
        polling = window.setInterval(() => {
            if (
                active &&
                opened.value &&
                !document.hidden
            ) {
                void refresh();
            }
        }, 30000);
    });

    onActivated(() => {
        active = true;
    });

    onDeactivated(() => {
        active = false;
        closeChat();

        /*
         * Черновик не сбрасываем.
         * Начатую отправку не отменяем:
         * сервер мог уже сохранить сообщение.
         */
    });

    onBeforeUnmount(() => {
        disposed = true;

        if (scope) {
            scope.controller.abort();
        }

        window.clearInterval(polling);

        window.removeEventListener(
            'mandarin:case-chat-update',
            realtimeUpdate
        );
    });

    return {
        applicationId,
        context,
        messages,
        summary,
        draft,

        opened,
        loading,
        loadingOlder,
        sending,
        error,

        hasMore,
        unreadCount,
        visibleRecipients,
        selectedReply,

        openChat,
        closeChat,
        refresh,
        loadOlder,
        ensureMessage,
        readMessages,
        send,
        setReply,
        clearReply,
        markUnread,
    };
}