<template>
    <Teleport to="body">
        <div class="asp-overlay" @click.self="close" @keydown.esc.stop.prevent="close">
            <section ref="dialog" class="asp-modal" role="dialog" aria-modal="true"
                aria-label="Создание акта скрытых повреждений" tabindex="-1" @keydown.tab="trapFocus">
                <header>
                    <h3>Акт скрытых повреждений</h3>

                    <button type="button" aria-label="Закрыть" :disabled="busy" @click="close">
                        ×
                    </button>
                </header>

                <div class="asp-body">
                    <p v-if="loading" role="status">
                        Загрузка таблиц дефектовки…
                    </p>

                    <template v-else-if="!snapshot">
                        <label v-if="!sheetId && sheets.length > 1">
                            Таблица дефектовки

                            <select v-model="selectedSheetId" :disabled="busy">
                                <option :value="null" disabled>
                                    Выберите таблицу
                                </option>

                                <option v-for="item in sheets" :key="item.id" :value="Number(item.id)">
                                    {{ item.title }}
                                    · {{ item.inspection_date }}
                                </option>
                            </select>
                        </label>

                        <p v-else-if="!sheetId && selectedSheet">
                            Таблица: <strong>{{ selectedSheet.title }}</strong>
                        </p>

                        <p v-if="!sheetId && !sheets.length">
                            Доступных таблиц дефектовки нет.
                            Сначала создайте и заполните таблицу.
                        </p>

                        <label>
                            Дата акта

                            <input v-model="documentDate" type="date" :disabled="busy" />
                        </label>

                        <label class="asp-check">
                            <input v-model="withLogo" type="checkbox" :disabled="busy" />
                            Добавить логотип
                        </label>

                        <label class="asp-check">
                            <input v-model="withFacsimile" type="checkbox" :disabled="busy" />
                            Добавить печать и подпись
                        </label>

                        <p class="asp-hint">
                            Используются сохранённые строки выбранной таблицы.
                            Несохранённые изменения в акт не попадут.
                        </p>
                    </template>

                    <div v-if="snapshot" class="asp-status" role="status">
                        {{ statusText }}

                        <small v-if="runId">
                            Операция № {{ runId }}
                        </small>
                    </div>

                    <p v-if="error" class="asp-error" role="alert">
                        {{ error }}
                    </p>

                    <p v-if="status === 'completed'" class="asp-success">
                        Акт сформирован. Проверьте раздел
                        Закрывающие документы».
                    </p>

                    <p v-if="snapshot && !terminal" class="asp-hint">
                        Закрытие окна не отменяет серверную операцию.
                        При повторном открытии состояние будет восстановлено.
                    </p>
                </div>

                <footer>
                    <button type="button" :disabled="busy" @click="close">
                        Закрыть
                    </button>

                    <button v-if="status === 'failed'" type="button" :disabled="busy" @click="reset">
                        Новая попытка
                    </button>

                    <button v-else-if="status !== 'completed'" type="button" class="asp-primary" :disabled="!canSubmit"
                        @click="submit">
                        {{
                            busy
                                ? 'Выполняется…'
                                : snapshot
                                    ? 'Проверить состояние / повторить запрос'
                                    : 'Создать акт'
                        }}
                    </button>
                </footer>
            </section>
        </div>
    </Teleport>
</template>

<script setup>
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
} from 'vue';

import axios from 'axios';

import { base, key, today, message } from './api';

const props = defineProps({
    applicationId: {
        type: [Number, String],
        required: true,
    },

    sheetId: {
        type: [Number, String],
        default: null,
    },

    revision: {
        type: [Number, String],
        default: null,
    },
});

const emit = defineEmits(['close', 'created']);

const dialog = ref(null);
const sheets = ref([]);
const selectedSheetId = ref(
    props.sheetId ? Number(props.sheetId) : null
);

const documentDate = ref(today());
const withLogo = ref(false);
const withFacsimile = ref(false);

const loading = ref(false);
const busy = ref(false);
const error = ref('');

const snapshot = ref(null);
const runId = ref(null);
const status = ref('');

const controller = new AbortController();

let disposed = false;
let previousFocus = null;
let notified = false;

const storageKey =
    `mandarin:defectation-act:${props.applicationId}`
    + `:${props.sheetId || 'choose'}`;

const selectedSheet = computed(() => sheets.value.find(
    item => Number(item.id) === Number(selectedSheetId.value)
));

const terminal = computed(() => (
    status.value === 'completed'
    || status.value === 'failed'
));

const canSubmit = computed(() => {
    if (busy.value || loading.value || terminal.value) return false;

    // Повторяем прежний запрос даже при недоступности списка таблиц.
    if (snapshot.value) return true;

    return Number.isSafeInteger(Number(selectedSheetId.value))
        && Number(selectedSheetId.value) > 0
        && /^\d{4}-\d{2}-\d{2}$/.test(documentDate.value)
        && (
            Boolean(props.sheetId)
            || Boolean(selectedSheet.value)
        );
});

const statusText = computed(() => ({
    pending: 'Запрос принят. Акт ожидает обработки.',
    queued: 'Запрос принят. Акт ожидает обработки.',
    processing: 'Акт формируется.',
    completed: 'Акт сформирован.',
    failed: 'Не удалось сформировать акт.',
}[status.value] || (
        runId.value
            ? 'Операция зарегистрирована. Обновите её состояние.'
            : 'Проверяем результат запроса.'
    )));

function remember() {
    try {
        sessionStorage.setItem(storageKey, JSON.stringify({
            request: snapshot.value,
            runId: runId.value,
        }));
    } catch {
        // Основной сценарий работает и без sessionStorage.
    }
}

function forget() {
    try {
        sessionStorage.removeItem(storageKey);
    } catch {
        // Никакое другое хранилище не используем.
    }
}

function restore() {
    try {
        const saved = JSON.parse(
            sessionStorage.getItem(storageKey) || 'null'
        );

        const request = saved?.request;
        const id = Number(request?.sheet_id);

        if (
            !request
            || typeof request.request_key !== 'string'
            || !/^[a-f0-9-]{36}$/i.test(request.request_key)
            || !Number.isSafeInteger(id)
            || id <= 0
            || !/^\d{4}-\d{2}-\d{2}$/.test(request.document_date)
            || typeof request.with_logo !== 'boolean'
            || typeof request.with_facsimile !== 'boolean'
            || (
                props.sheetId
                && id !== Number(props.sheetId)
            )
        ) {
            return false;
        }

        snapshot.value = request;
        selectedSheetId.value = id;

        const savedRunId = Number(saved.runId);

        runId.value = Number.isSafeInteger(savedRunId)
            && savedRunId > 0
            ? savedRunId
            : null;

        return true;
    } catch {
        return false;
    }
}

async function loadSheets() {
    loading.value = true;

    try {
        const response = await axios.get(
            `${base(props.applicationId)}/sheets`,
            { signal: controller.signal }
        );

        if (disposed) return;

        if (!Array.isArray(response.data?.data)) {
            throw new Error('Некорректный список таблиц.');
        }

        sheets.value = response.data.data;

        if (sheets.value.length === 1) {
            selectedSheetId.value = Number(sheets.value[0].id);
        }
    } catch (requestError) {
        if (!disposed && !controller.signal.aborted) {
            error.value = message(requestError);
        }
    } finally {
        if (!disposed) loading.value = false;
    }
}

function applyRun(data) {
    const id = Number(data?.id);

    if (!Number.isSafeInteger(id) || id <= 0) {
        throw new Error(
            'Сервер не вернул ID операции. '
            + 'Повторите прежний запрос, не создавая новый.'
        );
    }

    runId.value = id;
    status.value = typeof data.status === 'string'
        ? data.status
        : '';

    remember();

    if (status.value === 'completed') {
        forget();

        if (!notified) {
            notified = true;

            emit('created', {
                applicationId: Number(props.applicationId),
                sheetId: Number(snapshot.value.sheet_id),
                runId: id,
            });
        }
    } else if (status.value === 'failed') {
        error.value = typeof data.error === 'string'
            ? data.error
            : 'Сервер сообщил об ошибке формирования акта.';

        forget();
    }
}

async function submit() {
    if (!canSubmit.value || disposed) return;

    busy.value = true;
    error.value = '';

    try {
        if (!snapshot.value) {
            const revision = Number(
                props.sheetId
                    ? props.revision
                    : selectedSheet.value?.revision
            );

            snapshot.value = {
                request_key: key(),
                sheet_id: Number(selectedSheetId.value),
                document_date: documentDate.value,
                with_logo: withLogo.value,
                with_facsimile: withFacsimile.value,

                ...(Number.isSafeInteger(revision) && revision > 0
                    ? { revision }
                    : {}),
            };

            remember();
        }

        /*
         * Пока ID неизвестен, повторяем тот же POST с тем же UUID.
         * После получения ID выполняем только GET.
         */
        const response = runId.value
            ? await axios.get(
                `${base(props.applicationId)}/acts/${runId.value}`,
                {
                    signal: controller.signal,
                    timeout: 30000,
                }
            )
            : await axios.post(
                `${base(props.applicationId)}/acts`,
                snapshot.value,
                {
                    signal: controller.signal,
                    timeout: 30000,
                }
            );

        if (!disposed) applyRun(response.data?.data);
    } catch (requestError) {
        if (disposed || controller.signal.aborted) return;

        error.value = message(requestError);

        /*
         * Явный отказ валидации до регистрации операции:
         * разрешаем исправить параметры.
         *
         * При timeout, 5xx, 403 или 409 UUID не меняем:
         * исход операции может быть не определён клиентом.
         */
        if (
            !runId.value
            && requestError.response?.status === 422
        ) {
            snapshot.value = null;
            forget();
        }
    } finally {
        if (!disposed) busy.value = false;
    }
}

async function reset() {
    if (busy.value || status.value !== 'failed') return;

    forget();

    snapshot.value = null;
    runId.value = null;
    status.value = '';
    error.value = '';
    notified = false;

    if (!props.sheetId) await loadSheets();
}

function close() {
    if (!busy.value) emit('close');
}

function trapFocus(event) {
    const elements = Array.from(
        dialog.value?.querySelectorAll(
            'button:not(:disabled), input:not(:disabled), select:not(:disabled)'
        ) || []
    ).filter(element => element.getClientRects().length > 0);

    const first = elements[0];
    const last = elements[elements.length - 1];
    const active = document.activeElement;

    if (!first) {
        event.preventDefault();
        dialog.value?.focus();
    } else if (!elements.includes(active)) {
        event.preventDefault();
        (event.shiftKey ? last : first).focus();
    } else if (event.shiftKey && active === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && active === last) {
        event.preventDefault();
        first.focus();
    }
}

onMounted(async () => {
    previousFocus = document.activeElement;

    await nextTick();

    if (disposed) return;

    dialog.value?.focus();

    if (restore()) {
        await submit();
    } else if (!props.sheetId) {
        await loadSheets();
    }
});

onBeforeUnmount(() => {
    disposed = true;
    controller.abort();

    if (previousFocus?.isConnected) {
        previousFocus.focus();
    }
});
</script>

<style scoped>
.asp-overlay {
    position: fixed;
    inset: 0;
    z-index: 12100;
    display: grid;
    place-items: center;
    padding: 14px;
    background: rgb(15 23 42 / 55%);
}

.asp-modal {
    display: flex;
    flex-direction: column;
    width: min(560px, 100%);
    max-height: calc(100dvh - 28px);
    overflow: hidden;
    border-radius: 10px;
    background: #fff;
    color: #1e293b;
    box-shadow: 0 20px 60px rgb(15 23 42 / 25%);
}

.asp-modal header,
.asp-modal footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    padding: 12px 16px;
    background: #f8fafc;
}

.asp-modal h3 {
    margin: 0;
    font-size: 15px;
}

.asp-body {
    padding: 16px;
    min-height: 0;
    overflow: auto;
}

.asp-body label {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin-bottom: 14px;
    font-size: 12px;
}

.asp-body input,
.asp-body select {
    padding: 8px;
    border: 1px solid #cbd5e1;
    border-radius: 5px;
    font: inherit;
}

.asp-body .asp-check {
    flex-direction: row;
    align-items: center;
}

.asp-hint {
    font-size: 11px;
    color: #64748b;
}

.asp-status {
    padding: 12px;
    background: #f1f5f9;
    border-radius: 6px;
}

.asp-status small {
    display: block;
    margin-top: 5px;
}

.asp-error {
    color: #b91c1c;
    white-space: pre-wrap;
}

.asp-success {
    color: #166534;
}

.asp-modal footer {
    justify-content: flex-end;
}

.asp-modal button {
    min-height: 36px;
    padding: 7px 10px;
    border: 1px solid #cbd5e1;
    border-radius: 5px;
    background: #fff;
    color: #334155;
    cursor: pointer;
}

.asp-modal .asp-primary {
    border-color: #0284c7;
    background: #0284c7;
    color: #fff;
}

.asp-modal button:disabled {
    opacity: .5;
    cursor: not-allowed;
}
</style>