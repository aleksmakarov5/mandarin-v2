<template>
    <Teleport to="body">
        <Transition name="case-chat">
            <div v-if="opened" class="cc-overlay" @click.self="hide" @keydown.esc.stop.prevent="escape">
                <section ref="dialog" class="cc-panel" role="dialog" aria-modal="true" aria-label="Внутренний чат дела"
                    tabindex="-1" @keydown.tab="trapFocus">
                    <header class="cc-header">
                        <span class="cc-header-icon" aria-hidden="true">
                            <i class="bi bi-chat-dots-fill"></i>
                        </span>

                        <div class="cc-heading">
                            <strong>Чат по делу №{{ applicationId }}</strong>
                            <small>Внутренняя переписка</small>
                        </div>

                        <span v-if="unreadCount > 0" class="cc-unread">
                            {{ unreadCount > 99 ? '99+' : unreadCount }}
                        </span>

                        <button type="button" class="cc-icon" title="Обновить переписку" aria-label="Обновить переписку"
                            :disabled="loading" @click="refresh">
                            <i :class="loading
                                ? 'spinner-border spinner-border-sm'
                                : 'bi bi-arrow-clockwise'" aria-hidden="true"></i>
                        </button>

                        <button type="button" class="cc-icon" title="Скрыть чат" aria-label="Скрыть чат" @click="hide">
                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                        </button>
                    </header>

                    <div v-if="error || actionError" class="cc-error" role="alert">
                        <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
                        <span>{{ actionError || error }}</span>
                    </div>

                    <main ref="history" class="cc-history">
                        <div v-if="loading && !messages.length" class="cc-empty" role="status">
                            <span class="spinner-border spinner-border-sm"></span>
                            Загрузка переписки…
                        </div>

                        <div v-else-if="!messages.length" class="cc-empty">
                            <span class="cc-empty-icon">
                                <i class="bi bi-chat-square-heart" aria-hidden="true"></i>
                            </span>

                            <strong>Начните обсуждение</strong>

                            <p>
                                Оставьте заметку или выберите получателей
                                кнопкой @ в поле сообщения.
                            </p>
                        </div>

                        <article v-for="message in messages" :key="message.id" :data-chat-message-id="message.id"
                            class="cc-message" :class="{
                                'is-own': isOwn(message),
                                'is-unread': message.is_unread,
                                'is-highlighted': highlightedId === Number(message.id)
                            }">
                            <div class="cc-bubble">
                                <div class="cc-message-heading">
                                    <strong>{{ authorName(message) }}</strong>

                                    <span v-if="message.audience === 'note'" class="cc-note-label"
                                        title="Заметка без адресатов">
                                        <i class="bi bi-journal-text" aria-hidden="true"></i>
                                        Заметка
                                    </span>
                                </div>

                                <button v-if="message.reply" type="button" class="cc-quote"
                                    @click="scrollToMessage(message.reply.id)">
                                    <strong>{{ authorName(message.reply) }}</strong>
                                    <span>{{ message.reply.body }}</span>
                                </button>

                                <div v-else-if="message.reply_unavailable" class="cc-quote cc-quote-unavailable">
                                    Исходное сообщение недоступно
                                </div>

                                <div v-if="message.recipients && message.recipients.length" class="cc-addressed">
                                    <span v-for="recipient in message.recipients" :key="recipient.id">
                                        @{{ personName(recipient) }}
                                    </span>
                                </div>

                                <div class="cc-message-text">{{ message.body }}</div>

                                <div class="cc-message-bottom">
                                    <div class="cc-message-actions">
                                        <button type="button" class="cc-action" title="Ответить"
                                            aria-label="Ответить на сообщение" :disabled="sending"
                                            @click="replyTo(message)">
                                            <i class="bi bi-reply" aria-hidden="true"></i>
                                        </button>

                                        <button v-if="message.can_mark_unread && !isOwn(message)" type="button"
                                            class="cc-action cc-action-unread"
                                            :class="{ 'is-marked': message.is_unread }" :disabled="message.is_unread"
                                            :title="message.is_unread
                                                ? 'Сообщение отмечено непрочитанным'
                                                : 'Пометить непрочитанным'" :aria-label="message.is_unread
                                                    ? 'Сообщение отмечено непрочитанным'
                                                    : 'Пометить сообщение непрочитанным'" @click="markUnread(message)">
                                            <i :class="message.is_unread
                                                ? 'bi bi-envelope-fill'
                                                : 'bi bi-envelope'" aria-hidden="true"></i>
                                        </button>

                                        <button v-if="isOwn(message)" type="button" class="cc-action cc-action-delete"
                                            title="Удалить своё сообщение" aria-label="Удалить своё сообщение"
                                            :disabled="deletingId !== null" @click="deleteOwnMessage(message)">
                                            <i :class="deletingId === Number(message.id)
                                                ? 'spinner-border spinner-border-sm'
                                                : 'bi bi-trash3'" aria-hidden="true"></i>
                                        </button>
                                    </div>

                                    <time :datetime="message.created_at">
                                        {{ formatDate(message.created_at) }}
                                    </time>
                                </div>
                            </div>
                        </article>

                        <button v-if="newMessagesBelow" type="button" class="cc-new-messages" @click="scrollToBottom">
                            Новые сообщения
                            <i class="bi bi-arrow-down" aria-hidden="true"></i>
                        </button>
                    </main>

                    <footer class="cc-composer">
                        <div v-if="selectedReply" class="cc-replying">
                            <i class="bi bi-reply-fill" aria-hidden="true"></i>

                            <div>
                                <strong>{{ authorName(selectedReply) }}</strong>
                                <span>{{ selectedReply.body }}</span>
                            </div>

                            <button type="button" class="cc-icon" :disabled="sending" aria-label="Отменить ответ"
                                @click="clearReply">
                                <i class="bi bi-x" aria-hidden="true"></i>
                            </button>
                        </div>

                        <div class="cc-editor">
                            <div v-if="draft.audience === 'all' || selectedRecipients.length" class="cc-chips">
                                <button v-if="draft.audience === 'all'" type="button" class="cc-chip cc-chip-all"
                                    :disabled="sending" @click="clearRecipients">
                                    <i class="bi bi-people-fill" aria-hidden="true"></i>
                                    ВСЕМ
                                    <i class="bi bi-x" aria-hidden="true"></i>
                                </button>

                                <template v-else>
                                    <button v-for="person in selectedRecipients" :key="person.id" type="button"
                                        class="cc-chip" :disabled="sending" @click="toggleRecipient(person)">
                                        {{ personName(person) }}
                                        <i class="bi bi-x" aria-hidden="true"></i>
                                    </button>
                                </template>
                            </div>

                            <textarea ref="messageInput" v-model="draft.body" rows="3" maxlength="10000"
                                :disabled="sending" :placeholder="draft.audience === 'note'
                                    ? 'Оставить заметку в деле…'
                                    : 'Написать сообщение…'" aria-label="Текст сообщения"
                                @keydown.ctrl.enter.prevent="sendMessage"
                                @keydown.meta.enter.prevent="sendMessage"></textarea>

                            <div class="cc-editor-toolbar">
                                <div class="cc-recipient-control">
                                    <button ref="recipientButton" type="button" class="cc-address-button"
                                        :class="{ 'is-selected': recipientPickerOpen }" :disabled="sending"
                                        :aria-expanded="recipientPickerOpen" title="Выбрать получателей"
                                        aria-label="Выбрать получателей" @click="togglePicker">
                                        @
                                    </button>

                                    <span class="cc-delivery-hint">
                                        {{
                                            draft.audience === 'note'
                                                ? 'Без адресата · заметка'
                                                : draft.audience === 'all'
                                                    ? 'Всем участникам'
                                                    : `Получателей: ${selectedRecipients.length}`
                                        }}
                                    </span>

                                    <div v-if="recipientPickerOpen" class="cc-picker">
                                        <div class="cc-picker-heading">
                                            <strong>Получатели</strong>

                                            <button type="button" class="cc-icon"
                                                aria-label="Закрыть список получателей"
                                                @click="recipientPickerOpen = false">
                                                <i class="bi bi-x-lg" aria-hidden="true"></i>
                                            </button>
                                        </div>

                                        <label class="cc-search">
                                            <i class="bi bi-search" aria-hidden="true"></i>

                                            <input ref="recipientSearch" v-model="search" type="search"
                                                placeholder="Найти сотрудника по ФИО" aria-label="Поиск сотрудника" />
                                        </label>

                                        <div class="cc-people">
                                            <button type="button" class="cc-person cc-person-all"
                                                :class="{ 'is-checked': draft.audience === 'all' }"
                                                :aria-pressed="draft.audience === 'all'" @click="toggleAll">
                                                <span class="cc-person-avatar">
                                                    <i class="bi bi-people" aria-hidden="true"></i>
                                                </span>

                                                <span class="cc-person-name">
                                                    <strong>ВСЕМ</strong>
                                                    <small>Доступным участникам филиала дела</small>
                                                </span>

                                                <i :class="draft.audience === 'all'
                                                    ? 'bi bi-check-circle-fill'
                                                    : 'bi bi-circle'" aria-hidden="true"></i>
                                            </button>

                                            <button v-for="person in filteredRecipients" :key="person.id" type="button"
                                                class="cc-person" :class="{ 'is-checked': recipientSelected(person) }"
                                                :aria-pressed="recipientSelected(person)"
                                                @click="toggleRecipient(person)">
                                                <span class="cc-person-avatar">
                                                    {{ initials(person) }}
                                                </span>

                                                <span class="cc-person-name">
                                                    {{ personName(person) }}
                                                </span>

                                                <i :class="recipientSelected(person)
                                                    ? 'bi bi-check-circle-fill'
                                                    : 'bi bi-circle'" aria-hidden="true"></i>
                                            </button>

                                            <p v-if="!filteredRecipients.length" class="cc-no-people">
                                                Сотрудники не найдены.
                                            </p>
                                        </div>

                                        <div class="cc-picker-footer">
                                            <button type="button" @click="clearRecipients">
                                                Снять выбор
                                            </button>

                                            <button type="button" class="cc-picker-done" @click="finishPicking">
                                                Готово
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <button type="button" class="cc-send" :disabled="sending || !draft.body.trim()"
                                    title="Отправить · Ctrl+Enter" aria-label="Отправить сообщение"
                                    @click="sendMessage">
                                    <i :class="sending
                                        ? 'spinner-border spinner-border-sm'
                                        : 'bi bi-send-fill'" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <small class="cc-composer-hint">
                            {{
                                draft.audience === 'note'
                                    ? 'Заметка не создаёт уведомлений и непрочитанных.'
                                    : 'Получателям поступит системное уведомление.'
                            }}
                        </small>
                    </footer>
                </section>
            </div>
        </Transition>
    </Teleport>
</template>

<script setup>
import {
    computed,
    nextTick,
    onBeforeUnmount,
    ref,
    watch,
} from 'vue';

import axios from 'axios';
import { useCaseChat } from './useCaseChat';

const props = defineProps({
    applicationId: {
        type: [Number, String],
        required: true,
    },
});

const emit = defineEmits(['unread-change']);

const {
    applicationId,
    context,
    messages,
    draft,
    opened,
    loading,
    sending,
    error,
    visibleRecipients,
    selectedReply,
    unreadCount,
    openChat,
    closeChat,
    refresh,
    send,
    setReply,
    clearReply,
    markUnread,
} = useCaseChat(() => props.applicationId);

const dialog = ref(null);
const history = ref(null);
const messageInput = ref(null);
const recipientButton = ref(null);
const recipientSearch = ref(null);

const recipientPickerOpen = ref(false);
const search = ref('');
const deletingId = ref(null);
const actionError = ref('');
const highlightedId = ref(null);
const newMessagesBelow = ref(false);

let previousFocus = null;
let highlightTimer = null;

function personName(person) {
    if (!person) return 'Сотрудник';

    if (person.full_name) {
        return String(person.full_name).trim();
    }

    /*
     * name может уже содержать полное ФИО.
     * Тогда не добавляем фамилию повторно.
     */
    const name = String(person.name || '').trim();

    if (name.split(/\s+/).length >= 3) {
        return name;
    }

    const composed = [
        person.last_name,
        person.name,
        person.patronymic,
    ]
        .filter(Boolean)
        .map(value => String(value).trim())
        .join(' ');

    return composed || 'Сотрудник';
}

function authorName(message) {
    if (!message) return 'Сотрудник';

    if (message.author) return personName(message.author);

    return message.author_full_name
        || message.author_name
        || 'Сотрудник';
}

function initials(person) {
    return personName(person)
        .split(/\s+/)
        .slice(0, 2)
        .map(word => word.charAt(0))
        .join('')
        .toUpperCase();
}

function isOwn(message) {
    return Boolean(context.value)
        && Number(message.author_id) === Number(context.value.user_id);
}

const selectedRecipients = computed(() => {
    const ids = new Set(draft.value.recipientIds.map(Number));

    return visibleRecipients.value.filter(person => ids.has(Number(person.id)));
});

const filteredRecipients = computed(() => {
    const text = search.value.trim().toLocaleLowerCase('ru-RU');

    return [...visibleRecipients.value]
        .filter(person => !text || personName(person)
            .toLocaleLowerCase('ru-RU')
            .includes(text))
        .sort((a, b) => personName(a).localeCompare(personName(b), 'ru'));
});

function recipientSelected(person) {
    return draft.value.audience === 'all'
        || draft.value.recipientIds.map(Number).includes(Number(person.id));
}

function clearRecipients() {
    draft.value.audience = 'note';
    draft.value.recipientIds = [];
}

function toggleAll() {
    if (draft.value.audience === 'all') {
        clearRecipients();
    } else {
        draft.value.audience = 'all';
        draft.value.recipientIds = [];
    }
}

function toggleRecipient(person) {
    const id = Number(person.id);

    /*
     * Если был выбран режим ВСЕМ, нажатие на сотрудника
     * переходит к явному индивидуальному выбору.
     */
    const ids = new Set(
        draft.value.audience === 'all'
            ? []
            : draft.value.recipientIds.map(Number)
    );

    if (ids.has(id)) ids.delete(id);
    else ids.add(id);

    draft.value.recipientIds = [...ids];
    draft.value.audience = ids.size ? 'selected' : 'note';
}

async function togglePicker() {
    recipientPickerOpen.value = !recipientPickerOpen.value;

    if (recipientPickerOpen.value) {
        search.value = '';
        await nextTick();
        if (recipientSearch.value) recipientSearch.value.focus();
    }
}

async function finishPicking() {
    recipientPickerOpen.value = false;
    await nextTick();
    if (messageInput.value) messageInput.value.focus();
}

async function replyTo(message) {
    setReply(message);
    await nextTick();
    if (messageInput.value) messageInput.value.focus();
}

function formatDate(value) {
    if (!value) return '';

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '';

    return date.toLocaleString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    });
}

async function scrollToBottom() {
    await nextTick();

    if (history.value) {
        history.value.scrollTop = history.value.scrollHeight;
    }

    newMessagesBelow.value = false;
}

async function scrollToMessage(id) {
    await nextTick();

    if (!history.value) return;

    const element = history.value.querySelector(
        `[data-chat-message-id="${Number(id)}"]`
    );

    if (!element) {
        actionError.value =
            'Исходное сообщение не загружено в текущую историю.';
        return;
    }

    element.scrollIntoView({
        behavior: 'smooth',
        block: 'center',
    });

    highlightedId.value = Number(id);

    window.clearTimeout(highlightTimer);
    highlightTimer = window.setTimeout(() => {
        highlightedId.value = null;
    }, 1800);
}

async function sendMessage() {
    if (sending.value || !draft.value.body.trim()) return;

    actionError.value = '';
    recipientPickerOpen.value = false;

    await send();

    if (!draft.value.body) await scrollToBottom();
}

async function deleteOwnMessage(message) {
    if (!isOwn(message) || deletingId.value !== null) return;

    if (!window.confirm('Удалить своё сообщение?')) return;

    const id = Number(message.id);
    const caseId = Number(applicationId.value);

    deletingId.value = id;
    actionError.value = '';

    try {
        /*
         * Этот DELETE endpoint необходимо реализовать на сервере.
         * До успешного ответа ничего локально не удаляем.
         */
        await axios.delete(
            `/api/case-chat/applications/${caseId}/messages/${id}`,
            { headers: { Accept: 'application/json' } }
        );

        if (Number(applicationId.value) !== caseId) return;

        if (Number(draft.value.replyToId) === id) clearReply();

        await refresh();
    } catch (requestError) {
        const response = requestError.response;
        const data = response && response.data;

        actionError.value = response
            && [404, 405].includes(response.status)
            ? 'Удаление пока не подключено на сервере либо сообщение уже недоступно.'
            : data && data.message
                ? data.message
                : 'Не удалось удалить сообщение.';
    } finally {
        deletingId.value = null;
    }
}

function hide() {
    recipientPickerOpen.value = false;
    closeChat();
}

function escape() {
    if (recipientPickerOpen.value) {
        recipientPickerOpen.value = false;
        if (recipientButton.value) recipientButton.value.focus();
    } else {
        hide();
    }
}

function trapFocus(event) {
    if (!dialog.value) return;

    const elements = Array.from(dialog.value.querySelectorAll(
        'button, input, textarea, select, [tabindex="0"]'
    )).filter(element => (
        !element.matches(':disabled')
        && element.getClientRects().length > 0
    ));

    const first = elements[0];
    const last = elements[elements.length - 1];
    const focused = document.activeElement;

    if (!first) {
        event.preventDefault();
        dialog.value.focus();
    } else if (!elements.includes(focused)) {
        event.preventDefault();
        (event.shiftKey ? last : first).focus();
    } else if (event.shiftKey && focused === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && focused === last) {
        event.preventDefault();
        first.focus();
    }
}

watch(unreadCount, value => {
    emit('unread-change', Number(value || 0));
}, { immediate: true });

watch(opened, async value => {
    if (value) {
        previousFocus = document.activeElement;
        await nextTick();

        if (dialog.value) dialog.value.focus();
        await scrollToBottom();
    } else {
        recipientPickerOpen.value = false;

        if (previousFocus && previousFocus.isConnected) {
            previousFocus.focus();
        }
    }
});

watch(
    () => messages.value.length,
    async (count, previousCount) => {
        if (!opened.value) return;

        const container = history.value;
        const nearBottom = !container
            || container.scrollHeight
            - container.scrollTop
            - container.clientHeight < 110;

        if (nearBottom || previousCount === 0) {
            await scrollToBottom();
        } else if (count > previousCount) {
            newMessagesBelow.value = true;
        }
    },
    { flush: 'pre' }
);

watch(() => props.applicationId, () => {
    recipientPickerOpen.value = false;
    actionError.value = '';
    highlightedId.value = null;
    newMessagesBelow.value = false;
});

onBeforeUnmount(() => {
    window.clearTimeout(highlightTimer);
});

defineExpose({
    openChat,
    closeChat: hide,
    refresh,
});
</script>

<style scoped>
.cc-overlay {
    position: fixed;
    inset: 0;
    z-index: 15000;
    display: flex;
    justify-content: flex-start;
    background: rgb(15 23 42 / 20%);
    backdrop-filter: blur(3px);
    -webkit-backdrop-filter: blur(3px);
}

.cc-panel {
    display: flex;
    flex-direction: column;
    width: min(590px, 100%);
    height: 100dvh;
    min-height: 0;
    border-right: 1px solid #dbe7ef;
    background: #f1f7fb;
    box-shadow: 16px 0 65px rgb(15 23 42 / 18%);
    outline: none;
}

.cc-header {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
    padding: 15px 17px;
    border-bottom: 1px solid #dfebf3;
    background: rgb(255 255 255 / 96%);
}

.cc-header-icon,
.cc-empty-icon {
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    border-radius: 14px;
    background: #e0f2fe;
    color: #0284c7;
    font-size: 19px;
}

.cc-heading {
    flex: 1;
    min-width: 0;
}

.cc-heading strong,
.cc-heading small {
    display: block;
}

.cc-heading strong {
    color: #1e293b;
    font-size: 14px;
}

.cc-heading small {
    margin-top: 4px;
    color: #94a3b8;
    font-size: 10px;
}

.cc-icon {
    display: inline-grid;
    place-items: center;
    flex-shrink: 0;
    width: 33px;
    height: 33px;
    padding: 0;
    border: 0;
    border-radius: 10px;
    background: transparent;
    color: #64748b;
    cursor: pointer;
}

.cc-icon:hover {
    background: #edf4f9;
    color: #0284c7;
}

.cc-unread {
    display: grid;
    place-items: center;
    min-width: 21px;
    height: 21px;
    padding: 0 5px;
    border-radius: 20px;
    background: #16a34a;
    color: white;
    font-size: 10px;
    font-weight: 700;
}

.cc-error {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 10px 16px;
    border-bottom: 1px solid #fecaca;
    background: #fef2f2;
    color: #b91c1c;
    font-size: 12px;
}

.cc-history {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    padding: 23px 24px;
    scrollbar-width: thin;
    scrollbar-color: #bfcedb transparent;
    background:
        radial-gradient(ellipse at top left, #e5f2fb, transparent 65%),
        #f2f6fa;
}

.cc-empty {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: 12px;
    min-height: 220px;
    color: #64748b;
    text-align: center;
    font-size: 12px;
}

.cc-empty-icon {
    width: 58px;
    height: 58px;
    border-radius: 20px;
    font-size: 27px;
}

.cc-empty strong {
    color: #475569;
    font-size: 14px;
}

.cc-empty p {
    max-width: 290px;
    margin: 0;
    line-height: 1.7;
}

.cc-message {
    display: flex;
    justify-content: flex-start;
    margin-bottom: 17px;
    padding-right: 30px;
}

.cc-message.is-own {
    justify-content: flex-end;
    padding-right: 0;
    padding-left: 30px;
}

.cc-bubble {
    position: relative;
    isolation: isolate;
    max-width: 100%;
    min-width: 125px;
    padding: 12px 14px 8px;
    border: 1px solid #e1e9f0;
    border-radius: 20px 20px 20px 5px;
    background: #fff;
    box-shadow:
        0 5px 16px rgb(30 64 100 / 7%),
        0 1px 3px rgb(30 64 100 / 4%);
}

.cc-bubble::before {
    content: '';
    position: absolute;
    z-index: -1;
    bottom: -1px;
    left: -9px;
    width: 18px;
    height: 17px;
    border-bottom: 1px solid #e1e9f0;
    background: #fff;
    clip-path: polygon(100% 0, 100% 100%, 0 100%);
    border-bottom-left-radius: 3px;
}

.is-own .cc-bubble {
    border-color: #bfddf1;
    border-radius: 20px 20px 5px 20px;
    background: #dff1ff;
}

.is-own .cc-bubble::before {
    right: -9px;
    left: auto;
    border-color: #bfddf1;
    background: #dff1ff;
    clip-path: polygon(0 0, 100% 100%, 0 100%);
    border-bottom-left-radius: 0;
    border-bottom-right-radius: 3px;
}

.is-unread .cc-bubble {
    box-shadow:
        0 0 0 2px rgb(34 197 94 / 25%),
        0 5px 16px rgb(30 64 100 / 7%);
}

.is-highlighted .cc-bubble {
    outline: 2px solid #38bdf8;
    outline-offset: 3px;
}

.cc-message-heading {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 6px;
}

.cc-message-heading>strong {
    color: #0369a1;
    font-size: 11px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.cc-note-label {
    color: #94a3b8;
    font-size: 9px;
}

.cc-addressed {
    display: flex;
    flex-wrap: wrap;
    gap: 3px 7px;
    margin-bottom: 5px;
    color: #0284c7;
    font-size: 11px;
    font-weight: 600;
}

.cc-message-text {
    color: #24364b;
    font-size: 13px;
    line-height: 1.6;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.cc-message-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-top: 7px;
}

.cc-message-bottom time {
    margin-left: auto;
    color: #8194a6;
    font-size: 9px;
    white-space: nowrap;
}

.cc-message-actions {
    display: flex;
    gap: 2px;
}

.cc-action {
    display: inline-grid;
    place-items: center;
    width: 27px;
    height: 26px;
    padding: 0;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: #7b97ad;
    font-size: 15px;
    cursor: pointer;
}

.cc-action:hover {
    background: rgb(2 132 199 / 9%);
    color: #0284c7;
}

.cc-action-delete:hover {
    background: #ffe4e6;
    color: #be123c;
}

.cc-quote {
    display: block;
    width: 100%;
    margin: 0 0 8px;
    padding: 7px 9px;
    border: 0;
    border-left: 3px solid #38bdf8;
    border-radius: 5px 10px 10px 5px;
    background: rgb(2 132 199 / 6%);
    text-align: left;
    cursor: pointer;
}

.cc-quote strong,
.cc-quote span {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 10px;
}

.cc-quote strong {
    margin-bottom: 3px;
    color: #0369a1;
}

.cc-quote span,
.cc-quote-unavailable {
    color: #64748b;
}

.cc-quote-unavailable {
    font-size: 10px;
    cursor: default;
}

.cc-new-messages {
    position: sticky;
    bottom: 8px;
    display: block;
    margin: 0 auto;
    padding: 8px 13px;
    border: 1px solid #bae6fd;
    border-radius: 22px;
    background: #fff;
    color: #0284c7;
    box-shadow: 0 4px 18px rgb(15 23 42 / 12%);
    font-size: 11px;
}

.cc-composer {
    flex-shrink: 0;
    padding: 12px 15px calc(11px + env(safe-area-inset-bottom, 0px));
    border-top: 1px solid #e1ebf2;
    background: #f7fafc;
}

.cc-editor {
    position: relative;
    padding: 11px 12px 9px;
    border: 1px solid #dce8f1;
    border-radius: 20px;
    background: #fff;
    box-shadow:
        0 7px 24px rgb(35 77 117 / 9%),
        0 1px 4px rgb(35 77 117 / 4%);
}

.cc-editor:focus-within {
    border-color: #7dd3fc;
    box-shadow:
        0 0 0 3px rgb(56 189 248 / 9%),
        0 7px 24px rgb(35 77 117 / 9%);
}

.cc-editor textarea {
    display: block;
    width: 100%;
    min-height: 65px;
    max-height: 180px;
    box-sizing: border-box;
    padding: 4px;
    border: 0;
    outline: 0;
    background: transparent;
    color: #24364b;
    font: inherit;
    font-size: 13px;
    line-height: 1.6;
    resize: vertical;
}

.cc-editor textarea::placeholder {
    color: #a0afbd;
}

.cc-editor-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 5px;
}

.cc-recipient-control {
    position: relative;
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
}

.cc-address-button {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 35px;
    height: 35px;
    border: 0;
    border-radius: 12px;
    background: #edf7fd;
    color: #0284c7;
    font-size: 23px;
    font-weight: 600;
    cursor: pointer;
}

.cc-address-button:hover,
.cc-address-button.is-selected {
    background: #d9efff;
}

.cc-delivery-hint {
    color: #94a3b8;
    font-size: 10px;
}

.cc-send {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 43px;
    height: 43px;
    border: 0;
    border-radius: 15px;
    background: linear-gradient(140deg, #38bdf8, #0284c7);
    color: #fff;
    box-shadow: 0 5px 12px rgb(2 132 199 / 23%);
    font-size: 18px;
    cursor: pointer;
}

.cc-send:hover:not(:disabled) {
    background: #0284c7;
}

.cc-composer-hint {
    display: block;
    margin: 8px 5px 0;
    color: #94a3b8;
    font-size: 9px;
    line-height: 1.5;
}

.cc-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    margin-bottom: 7px;
}

.cc-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    max-width: 100%;
    padding: 4px 7px;
    border: 1px solid #cbe7f9;
    border-radius: 10px;
    background: #edf8ff;
    color: #0369a1;
    font-size: 10px;
    text-align: left;
    cursor: pointer;
}

.cc-chip-all {
    font-weight: 700;
}

.cc-replying {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 4px 9px;
    padding: 7px 9px;
    border-left: 3px solid #38bdf8;
    border-radius: 5px 10px 10px 5px;
    background: #e9f5fd;
    color: #0284c7;
}

.cc-replying>div {
    flex: 1;
    min-width: 0;
}

.cc-replying strong,
.cc-replying span {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 10px;
}

.cc-replying span {
    margin-top: 3px;
    color: #64748b;
}

.cc-picker {
    position: absolute;
    bottom: 48px;
    left: -3px;
    z-index: 5;
    width: min(390px, calc(100vw - 60px));
    overflow: hidden;
    border: 1px solid #d9e7f1;
    border-radius: 17px;
    background: #fff;
    box-shadow: 0 12px 45px rgb(15 45 75 / 20%);
}

.cc-picker-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 12px;
    color: #334155;
    font-size: 12px;
}

.cc-search {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 10px 8px;
    padding: 8px 10px;
    border: 1px solid #e2ebf2;
    border-radius: 10px;
    background: #f7fafc;
    color: #94a3b8;
}

.cc-search input {
    width: 100%;
    min-width: 0;
    border: 0;
    outline: 0;
    background: transparent;
    color: #334155;
    font-size: 11px;
}

.cc-people {
    max-height: min(280px, 35dvh);
    overflow-y: auto;
    padding: 0 6px 6px;
    scrollbar-width: thin;
}

.cc-person {
    display: flex;
    align-items: center;
    gap: 9px;
    width: 100%;
    padding: 9px 8px;
    border: 0;
    border-radius: 10px;
    background: transparent;
    color: #475569;
    text-align: left;
    cursor: pointer;
}

.cc-person:hover {
    background: #f1f7fb;
}

.cc-person.is-checked {
    background: #eaf6ff;
    color: #0284c7;
}

.cc-person-avatar {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 32px;
    height: 32px;
    border-radius: 11px;
    background: #eef3f8;
    color: #64819a;
    font-size: 11px;
    font-weight: 600;
}

.cc-person.is-checked .cc-person-avatar {
    background: #d6edff;
    color: #0284c7;
}

.cc-person-name {
    flex: 1;
    min-width: 0;
    font-size: 11px;
    overflow-wrap: anywhere;
}

.cc-person-name strong,
.cc-person-name small {
    display: block;
}

.cc-person-name small {
    margin-top: 3px;
    color: #94a3b8;
    font-size: 9px;
}

.cc-person>i {
    font-size: 16px;
}

.cc-picker-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 9px 11px;
    border-top: 1px solid #edf2f7;
}

.cc-picker-footer button {
    padding: 6px 9px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: #94a3b8;
    font-size: 11px;
    cursor: pointer;
}

.cc-picker-footer .cc-picker-done {
    background: #e0f2fe;
    color: #0284c7;
    font-weight: 600;
}

.cc-no-people {
    padding: 15px;
    color: #94a3b8;
    text-align: center;
    font-size: 11px;
}

.cc-panel button:disabled {
    opacity: .45;
    cursor: not-allowed;
}

.cc-panel button:focus-visible {
    outline: 2px solid #38bdf8;
    outline-offset: 2px;
}

.case-chat-enter-active,
.case-chat-leave-active {
    transition: opacity .2s ease;
}

.case-chat-enter-active .cc-panel,
.case-chat-leave-active .cc-panel {
    transition: transform .25s cubic-bezier(.2, .8, .2, 1);
}

.case-chat-enter-from,
.case-chat-leave-to {
    opacity: 0;
}

.case-chat-enter-from .cc-panel,
.case-chat-leave-to .cc-panel {
    transform: translateX(-100%);
}

@media (max-width: 640px) {
    .cc-panel {
        width: 100%;
        border-right: 0;
    }

    .cc-header {
        padding: 11px 12px;
        gap: 7px;
    }

    .cc-heading strong {
        font-size: 12px;
    }

    .cc-history {
        padding: 18px 17px;
    }

    .cc-message {
        padding-right: 17px;
    }

    .cc-message.is-own {
        padding-left: 17px;
    }

    .cc-composer {
        padding-right: 10px;
        padding-left: 10px;
    }

    .cc-action {
        width: 33px;
        height: 32px;
    }

    .cc-person {
        min-height: 46px;
    }

    .cc-editor textarea {
        font-size: 16px;
    }

    .cc-search input {
        font-size: 16px;
    }
}

@media (prefers-reduced-motion: reduce) {

    .case-chat-enter-active,
    .case-chat-leave-active,
    .case-chat-enter-active .cc-panel,
    .case-chat-leave-active .cc-panel {
        transition: none;
    }
}

/* Страница остаётся видна под чатом */
.cc-overlay {
    background: rgb(15 23 42 / 10%);
    backdrop-filter: blur(5px);
    -webkit-backdrop-filter: blur(5px);
}

/* Общей подложки больше нет */
.cc-panel {
    border: 0;
    background: transparent;
    box-shadow: none;
    padding: 12px;
    gap: 10px;
}

/* Шапка — отдельная плавающая карточка */
.cc-header {
    margin: 0;
    padding: 12px 14px;
    border: 1px solid rgb(255 255 255 / 80%);
    border-radius: 21px;
    background: rgb(255 255 255 / 88%);
    box-shadow:
        0 8px 28px rgb(15 23 42 / 10%),
        0 2px 6px rgb(15 23 42 / 4%);
}

/* Прозрачная область между сообщениями */
.cc-history {
    padding: 16px 15px 22px;
    background: transparent;
    scrollbar-color: rgb(100 116 139 / 35%) transparent;
}

/* Более выраженные тени парящих облаков */
.cc-bubble {
    border-color: #e1e9f0;
    background: #fff;
    box-shadow:
        0 10px 25px rgb(15 45 75 / 13%),
        0 3px 7px rgb(15 45 75 / 7%);
}

.cc-bubble::before {
    background: #fff;
}

.is-own .cc-bubble {
    border-color: #bfddf1;
    background: #dff1ff;
    box-shadow:
        0 10px 25px rgb(2 80 130 / 15%),
        0 3px 7px rgb(2 80 130 / 7%);
}

.is-own .cc-bubble::before {
    background: #dff1ff;
}

/* Непрочитанное сообщение выделяется зелёным */
.is-unread .cc-bubble {
    box-shadow:
        0 0 0 2px rgb(34 197 94 / 38%),
        0 10px 25px rgb(15 45 75 / 13%);
}

/* У редактора нет общей полосы фона */
.cc-composer {
    padding: 0 0 env(safe-area-inset-bottom, 0px);
    border: 0;
    background: transparent;
}

/* Само поле ввода — отдельная карточка */
.cc-editor {
    padding: 12px 14px 10px;
    border: 1px solid rgb(255 255 255 / 95%);
    border-radius: 24px;
    background: rgb(255 255 255 / 96%);
    box-shadow:
        0 12px 35px rgb(15 45 75 / 16%),
        0 3px 9px rgb(15 45 75 / 7%);
}

.cc-editor:focus-within {
    border-color: #7dd3fc;
    box-shadow:
        0 0 0 3px rgb(56 189 248 / 14%),
        0 12px 35px rgb(15 45 75 / 16%);
}

/* Цитата над редактором тоже парит отдельно */
.cc-replying {
    margin: 0 4px 9px;
    border-radius: 12px;
    background: #eef8ff;
    box-shadow: 0 5px 18px rgb(15 45 75 / 10%);
}

/* Подсказка остаётся читаемой на фоне страницы */
.cc-composer-hint {
    display: table;
    max-width: 100%;
    margin: 8px auto 0;
    padding: 5px 9px;
    border-radius: 10px;
    background: rgb(255 255 255 / 90%);
    color: #64748b;
    text-align: center;
    box-shadow: 0 2px 8px rgb(15 23 42 / 5%);
}

.cc-error {
    border: 1px solid #fecaca;
    border-radius: 14px;
    box-shadow: 0 5px 18px rgb(15 23 42 / 8%);
}

/* Пустое состояние без большого фонового блока */
.cc-empty-icon {
    background: #fff;
    box-shadow: 0 7px 22px rgb(15 45 75 / 12%);
}

.cc-empty>strong,
.cc-empty>p {
    padding: 7px 12px;
    border-radius: 12px;
    background: rgb(255 255 255 / 92%);
    box-shadow: 0 3px 12px rgb(15 45 75 / 6%);
}

/* Кнопка непрочитанного */
.cc-action-unread {
    color: #15803d;
}

.cc-action-unread:hover:not(:disabled) {
    background: #dcfce7;
    color: #166534;
}

.cc-action-unread.is-marked {
    background: #dcfce7;
    color: #15803d;
}

/* На телефоне тоже нет сплошной подложки */
@media (max-width: 640px) {
    .cc-panel {
        padding: 8px;
        gap: 8px;
    }

    .cc-header {
        padding: 10px;
        border-radius: 18px;
    }

    .cc-history {
        padding: 12px 12px 18px;
    }

    .cc-composer {
        padding: 0 0 env(safe-area-inset-bottom, 0px);
    }

    .cc-editor {
        border-radius: 20px;
    }
}
</style>