<template>
    <button ref="trigger" type="button" class="cn-trigger" :aria-expanded="opened" aria-label="Уведомления чата"
        title="Уведомления чата" @click="showNotifications">
        <i class="bi bi-bell" aria-hidden="true"></i>

        <span v-if="state.notificationCount > 0" class="cn-count">
            {{ label(state.notificationCount) }}
        </span>
    </button>

    <Teleport to="body">
        <div v-if="opened" class="cn-overlay" @click.self="closeNotifications"
            @keydown.esc.stop.prevent="closeNotifications">
            <section ref="panel" class="cn-panel" role="dialog" aria-modal="true" aria-label="Уведомления чата"
                tabindex="-1" @keydown.tab="trapFocus">
                <header>
                    <div>
                        <strong>Сообщения по делам</strong>
                        <small>Непрочитанные адресованные сообщения</small>
                    </div>

                    <button type="button" aria-label="Закрыть уведомления" @click="closeNotifications">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </header>

                <p v-if="state.error" class="cn-error" role="alert">
                    {{ state.error }}
                </p>

                <div class="cn-list">
                    <button v-for="item in state.notifications" :key="item.id" type="button" class="cn-item"
                        @click="goToMessage(item)">
                        <span class="cn-item-icon">
                            <i class="bi bi-chat-dots" aria-hidden="true"></i>
                        </span>

                        <span class="cn-content">
                            <strong class="cn-author">
                                {{ item.author_name || 'Сотрудник' }}
                            </strong>

                            <span class="cn-message-preview">
                                {{ item.body || 'Сообщение с изображением' }}
                            </span>

                            <span class="cn-message-meta">
                                <span>Дело №{{ item.application_id }}</span>

                                <time>{{ dateLabel(item.created_at) }}</time>
                            </span>
                        </span>

                        <time>{{ dateLabel(item.created_at) }}</time>
                    </button>

                    <p v-if="!state.notifications.length" class="cn-empty">
                        {{
                            state.loading
                                ? 'Обновление уведомлений…'
                                : 'Непрочитанных уведомлений нет'
                        }}
                    </p>
                </div>

                <footer>
                    <span v-if="state.notificationCount > state.notifications.length">
                        Показаны последние {{ state.notifications.length }}
                    </span>

                    <button type="button" :disabled="state.loading" @click="invalidateCaseChatState">
                        Обновить
                    </button>
                </footer>
            </section>
        </div>

        <div class="cn-toasts" aria-live="polite">
            <TransitionGroup name="cn-toast">
                <article v-for="toast in state.toasts" :key="toast.id" class="cn-toast">
                    <button type="button" class="cn-toast-link" @click="goToMessage(toast)">
                        <span class="cn-item-icon">
                            <i class="bi bi-chat-dots-fill" aria-hidden="true"></i>
                        </span>

                        <span class="cn-content">
                            <strong class="cn-author">
                                {{ toast.author_name || 'Сотрудник' }}
                            </strong>

                            <span class="cn-message-preview cn-toast-preview">
                                {{ toast.body || 'Сообщение с изображением' }}
                            </span>

                            <span class="cn-message-meta">
                                <span>Дело №{{ toast.application_id }}</span>

                                <time>{{ dateLabel(toast.created_at) }}</time>
                            </span>
                        </span>
                    </button>

                    <button type="button" class="cn-toast-close" aria-label="Скрыть уведомление"
                        @click="dismissChatToast(toast.id)">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </article>
            </TransitionGroup>
        </div>
    </Teleport>
</template>

<script setup>
import { nextTick, ref } from 'vue';
import { useRouter } from 'vue-router';

import {
    caseChatState as state,
    dismissChatToast,
    invalidateCaseChatState,
} from './caseChatState';

const router = useRouter();
const opened = ref(false);
const panel = ref(null);
const trigger = ref(null);

function label(value) {
    return value > 99 ? '99+' : value;
}

function dateLabel(value) {
    if (!value) return '';
    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? ''
        : date.toLocaleString('ru-RU', {
            day: '2-digit',
            month: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
        });
}

async function showNotifications() {
    opened.value = true;
    invalidateCaseChatState();

    await nextTick();

    if (panel.value) panel.value.focus();
}

function closeNotifications() {
    opened.value = false;

    if (trigger.value) trigger.value.focus();
}

function trapFocus(event) {
    if (!panel.value) return;

    const elements = Array.from(
        panel.value.querySelectorAll('button:not(:disabled)')
    ).filter(element => element.getClientRects().length);

    const first = elements[0];
    const last = elements[elements.length - 1];
    const focused = document.activeElement;

    if (!first) {
        event.preventDefault();
        panel.value.focus();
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

function goToMessage(item) {
    const applicationId = Number(item.application_id);
    const messageId = Number(item.message_id);

    if (
        !Number.isSafeInteger(applicationId)
        || applicationId <= 0
        || !Number.isSafeInteger(messageId)
        || messageId <= 0
    ) {
        return;
    }

    const target = router.resolve({
        path: `/applications/${applicationId}`,
        query: {
            case_chat: '1',
            chat_message: String(messageId),
        },
    });

    /*
     * Открываем непосредственно при клике:
     * до этого вызова не должно быть await,
     * иначе браузер может заблокировать открытие.
     */
    window.open(
        target.href,
        '_blank',
        'noopener,noreferrer'
    );

    opened.value = false;

    if (
        item.id
        && String(item.id).startsWith('message:')
    ) {
        dismissChatToast(item.id);
    }
}
</script>

<style scoped>
.cn-trigger {
    position: relative;
    display: inline-grid;
    place-items: center;
    width: 35px;
    height: 35px;
    flex-shrink: 0;
    border: 1px solid #dbe4ee;
    border-radius: 11px;
    background: #f8fafc;
    color: #475569;
    font-size: 18px;
    cursor: pointer;
}

.cn-count {
    position: absolute;
    top: -5px;
    right: -6px;
    display: grid;
    place-items: center;
    min-width: 19px;
    height: 19px;
    padding: 0 4px;
    border: 2px solid #fff;
    border-radius: 20px;
    background: #16a34a;
    color: #fff;
    font-size: 9px;
    font-weight: 700;
}

.cn-overlay {
    position: fixed;
    inset: 0;
    z-index: 14000;
    background: rgb(15 23 42 / 8%);
}

.cn-panel {
    position: absolute;
    top: 60px;
    right: 15px;
    display: flex;
    flex-direction: column;
    width: min(410px, calc(100vw - 24px));
    max-height: calc(100dvh - 80px);
    overflow: hidden;
    border: 1px solid #dbe7ef;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 16px 65px rgb(15 23 42 / 20%);
    outline: none;
}

.cn-panel header,
.cn-panel footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 13px 15px;
    background: #f8fafc;
}

.cn-panel header {
    border-bottom: 1px solid #e2e8f0;
}

.cn-panel strong,
.cn-panel small,
.cn-toast strong,
.cn-toast small {
    display: block;
}

.cn-panel header strong {
    color: #334155;
    font-size: 13px;
}

.cn-panel header small {
    margin-top: 4px;
    color: #94a3b8;
    font-size: 10px;
}

.cn-panel header button,
.cn-toast-close {
    width: 30px;
    height: 30px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: #64748b;
    cursor: pointer;
}

.cn-list {
    min-height: 0;
    overflow-y: auto;
}

.cn-item {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 13px 15px;
    border: 0;
    border-bottom: 1px solid #edf2f7;
    background: #fff;
    text-align: left;
    cursor: pointer;
}

.cn-item:hover {
    background: #f0f9ff;
}

.cn-item-icon {
    display: grid;
    place-items: center;
    width: 35px;
    height: 35px;
    flex-shrink: 0;
    border-radius: 12px;
    background: #e0f2fe;
    color: #0284c7;
}

.cn-item strong,
.cn-toast strong {
    color: #334155;
    font-size: 12px;
}

.cn-item small,
.cn-toast small {
    margin-top: 4px;
    color: #94a3b8;
    font-size: 10px;
}

.cn-item time {
    margin-left: auto;
    color: #94a3b8;
    font-size: 9px;
    white-space: nowrap;
}

.cn-panel footer {
    border-top: 1px solid #e2e8f0;
    color: #94a3b8;
    font-size: 10px;
}

.cn-panel footer button {
    margin-left: auto;
    padding: 6px 9px;
    border: 0;
    border-radius: 8px;
    background: #e0f2fe;
    color: #0369a1;
    font-size: 11px;
    cursor: pointer;
}

.cn-empty,
.cn-error {
    padding: 20px 15px;
    margin: 0;
    color: #64748b;
    text-align: center;
    font-size: 12px;
}

.cn-error {
    padding: 10px 15px;
    background: #fef2f2;
    color: #b91c1c;
}

.cn-toasts {
    position: fixed;
    top: 67px;
    right: 15px;
    z-index: 16000;
    display: flex;
    flex-direction: column;
    gap: 9px;
    width: min(340px, calc(100vw - 24px));
    pointer-events: none;
}

.cn-toast {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px;
    border: 1px solid #cbe7f9;
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 8px 35px rgb(15 45 75 / 18%);
    pointer-events: auto;
}

.cn-toast-link {
    display: flex;
    align-items: center;
    flex: 1;
    gap: 10px;
    padding: 0;
    border: 0;
    background: transparent;
    text-align: left;
    cursor: pointer;
}

.cn-toast-enter-active,
.cn-toast-leave-active {
    transition: opacity .2s ease, transform .2s ease;
}

.cn-toast-enter-from,
.cn-toast-leave-to {
    opacity: 0;
    transform: translateX(25px);
}

@media (max-width: 767.98px) {
    .cn-trigger {
        border-color: #475569;
        background: #334155;
        color: #fff;
    }

    .cn-panel {
        right: 12px;
    }

    .cn-item {
        min-height: 64px;
    }
}

@media (prefers-reduced-motion: reduce) {

    .cn-toast-enter-active,
    .cn-toast-leave-active {
        transition: none;
    }
}

.cn-item,
.cn-toast {
    align-items: flex-start;
}

.cn-content {
    display: block;
    flex: 1;
    min-width: 0;
    text-align: left;
}

.cn-author {
    display: block;
    color: #1e293b;
    font-size: 12px;
    font-weight: 700;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.cn-message-preview {
    display: -webkit-box;
    margin-top: 5px;
    overflow: hidden;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 3;
    color: #475569;
    font-size: 12px;
    line-height: 1.55;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.cn-toast-preview {
    -webkit-line-clamp: 2;
}

.cn-message-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 4px 12px;
    margin-top: 8px;
    color: #94a3b8;
    font-size: 10px;
}

.cn-message-meta time {
    margin: 0;
    color: inherit;
    font-size: inherit;
    white-space: nowrap;
}

.cn-toast-link {
    align-items: flex-start;
    min-width: 0;
}

.cn-item-icon {
    margin-top: 2px;
}

.cn-toast-close {
    flex-shrink: 0;
}
</style>