<template>
    <Teleport to="body">
        <div class="print-create-overlay" @click.self="close" @keydown.esc.stop.prevent="close">
            <section ref="dialog" class="print-create-modal" role="dialog" aria-modal="true"
                aria-label="Создание печатных форм" tabindex="-1" @keydown.tab="trapFocus">
                <header>
                    <div>
                        <h3>Создать документы</h3>
                        <small>
                            {{ category === 'closing'
                                ? 'Закрывающие документы'
                                : category === 'movement'
                                    ? 'Движение автомобиля'
                                    : 'Документы клиента' }}
                        </small>
                    </div>

                    <button type="button" class="close-button" aria-label="Закрыть" :disabled="busy" @click="close">
                        ×
                    </button>
                </header>

                <div class="print-create-body">
                    <template v-if="!snapshot">
                        <label>
                            Дата документов *

                            <input v-model="documentDate" type="date" :disabled="busy" required />
                        </label>

                        <label v-if="selectableDocuments.length > 1">
                            {{ category === 'closing'
                                ? 'Закрывающая форма *'
                                : 'Форма *'
                            }}

                            <select v-model="selectedFormCode" :disabled="busy || optionsLoading" required>
                                <option v-for="item in selectableDocuments" :key="item.code" :value="item.code">
                                    {{ item.title }}
                                </option>
                            </select>
                        </label>

                        <p v-if="optionsReady && !logoAvailable" class="hint">
                            Логотип не загружен или недоступен.
                            Можно создать документы без него.
                        </p>

                        <label class="check-row">
                            <input v-model="withFacsimile" type="checkbox" :disabled="busy" />

                            <span>Добавить факсимиле печати и подписи</span>
                        </label>

                        <p class="hint">
                            Используется юридическое лицо филиала дела.
                            Факсимиле добавляется существующим обработчиком.
                        </p>

                        <div v-if="optionsLoading" class="status-panel" role="status">
                            Подготовка списка документов…
                        </div>

                        <div v-else-if="
                            optionsReady
                            && selectedFormCode
                            && plannedDocuments.length
                        " class="documents-panel">
                            <strong>Будут созданы</strong>

                            <ul>
                                <li v-for="item in plannedDocuments" :key="item.code">
                                    {{ item.title }}
                                </li>
                            </ul>

                            <p v-if="category === 'closing'" class="hint">
                                «Создать весь пакет» формирует счёт, заказ-наряд,
                                акт выполненных работ и УПД ремонта.
                                Документы дефектовки включаются при наличии
                                согласованной суммы. ПЗН не включается.
                            </p>

                            <small v-if="selectedFormCode === 'sch'">
                                Счёт создаётся вместе с заказ-нарядом
                                и счётом дефектовки при наличии согласованной дефектовки.
                            </small>

                            <small v-else>
                                Будет создан выбранный документ.
                            </small>
                        </div>
                    </template>

                    <div v-if="snapshot" class="status-panel" role="status">
                        {{ statusText }}

                        <small v-if="generationId">
                            Операция № {{ generationId }}
                        </small>
                    </div>

                    <div v-if="error" class="error-panel" role="alert">
                        {{ error }}

                        <button v-if="!snapshot && !optionsLoading" type="button" @click="loadOptions">
                            Повторить проверку
                        </button>
                    </div>

                    <div v-if="status === 'completed'" class="success-panel" role="status">
                        Документы созданы. DOCX доступны для скачивания.
                        PDF для просмотра подготавливаются отдельно.
                    </div>

                    <p v-if="snapshot && status !== 'completed'" class="hint">
                        Закрытие окна не отменяет серверную операцию.
                        Повтор запроса не создаёт новый комплект.
                    </p>
                </div>

                <footer>
                    <button type="button" :disabled="busy" @click="close">
                        {{ status === 'completed' ? 'Закрыть' : 'Отмена' }}
                    </button>
                    <button v-if="
                        category === 'closing'
                        && !snapshot
                    " type="button" class="primary" :disabled="busy
                        || optionsLoading
                        || !optionsReady
                        || !selectableDocuments.some(item => item.code === 'sch')
                        " title="Счёт, заказ-наряд, акт и УПД. Без ПЗН." @click="start('closing_package')">
                        Создать весь пакет
                    </button>
                    <button v-if="status === 'failed'" type="button" class="primary" :disabled="busy"
                        @click="newAttempt">
                        Новая попытка
                    </button>

                    <button v-else-if="status !== 'completed'" type="button" class="primary" :disabled="busy
                        || (
                            !snapshot
                            && (
                                !optionsReady
                                || optionsLoading
                                || !documents.length
                                || (
                                    category !== 'closing'
                                    && !selectedFormCode
                                )
                            )
                        )
                        " @click="start()">
                        {{
                            busy
                                ? 'Выполняется…'
                                : snapshot
                                    ? 'Проверить / повторить запрос'
                                    : 'Создать выбранный'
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
    watch,
} from 'vue';

import axios from 'axios';

import { documentRequestKey }
    from '../services/documentRequestKey';

const props = defineProps({
    applicationId: {
        type: [Number, String],
        required: true,
    },
    category: {
        type: String,
        default: 'closing',
    },
});

const emit = defineEmits(['close', 'created']);

function today() {
    const date = new Date();

    return [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0'),
    ].join('-');
}

const dialog = ref(null);
const documentDate = ref(today());
const withLogo = ref(false);
const withFacsimile = ref(false);
const selectedFormCode = ref('');

const selectableDocuments = computed(() => {
    /*
     * zn и sch_def не являются самостоятельными формами
     * для выбора пользователя. Они создаются вместе со sch.
     */
    return documents.value.filter(item => {
        return !['zn', 'sch_def'].includes(item.code);
    });
});

const plannedDocuments = computed(() => {
    if (!selectedFormCode.value) {
        return [];
    }

    /*
     * sch создаётся комплектом.
     */
    if (selectedFormCode.value === 'sch') {
        return documents.value.filter(item => {
            return ['sch', 'zn', 'sch_def'].includes(item.code);
        });
    }

    /*
     * Остальные формы создаются по одной.
     */
    return documents.value.filter(item => {
        return item.code === selectedFormCode.value;
    });
});

const selectedDocument = computed(() => {
    return selectableDocuments.value.find(item => {
        return item.code === selectedFormCode.value;
    }) || null;
});

const documents = ref([]);
const logoAvailable = ref(false);
const optionsLoading = ref(false);
const optionsReady = ref(false);

const snapshot = ref(null);
const generationId = ref(null);
const status = ref('');
const busy = ref(false);
const error = ref('');

const storageKey =
    `print-form-request:${props.applicationId}:${props.category}`;

const legacyStorageKey =
    `print-form-request:${props.applicationId}`;

let disposed = false;
let optionsController = null;
let runController = null;
let optionsSequence = 0;
let waitTimer = null;
let resolveWait = null;
let previousFocus = null;

const statusText = computed(() => {
    return {
        pending: 'Запрос принят. Ожидаем очередь…',
        processing: 'Формирование документов…',
        completed: 'Комплект опубликован.',
        failed: 'Создание комплекта завершилось ошибкой.',
    }[status.value] || 'Проверяем состояние запроса…';
});

function message(err) {
    const data = err.response?.data;

    return (
        data?.errors
            ? Object.values(data.errors).flat()[0]
            : null
    ) || data?.message
        || err.message
        || 'Не удалось выполнить запрос.';
}

watch(
    () => props.category,
    () => {
        selectedFormCode.value = '';
        documents.value = [];
        optionsReady.value = false;
        snapshot.value = null;
        generationId.value = null;
        status.value = '';
        error.value = '';
    }
);

function remember() {
    try {
        sessionStorage.setItem(storageKey, JSON.stringify({
            request: snapshot.value,
            generationId: generationId.value,
        }));
    } catch {
        // При недоступном sessionStorage окно продолжает работать.
    }
}

function forget() {
    try {
        sessionStorage.removeItem(storageKey);

        if (props.category === 'closing') {
            sessionStorage.removeItem(legacyStorageKey);
        }
    } catch {
        // При недоступном sessionStorage окно продолжает работать.
    }
}

function restore() {
    try {
        const storedValue = sessionStorage.getItem(storageKey)
            || (
                props.category === 'closing'
                    ? sessionStorage.getItem(legacyStorageKey)
                    : null
            );

        const saved = JSON.parse(storedValue || 'null');
        const request = saved?.request;

        if (
            !request
            || typeof request.request_key !== 'string'
            || !/^[a-f0-9-]{36}$/i.test(request.request_key)
            || !/^\d{4}-\d{2}-\d{2}$/.test(request.document_date)
            || typeof request.with_logo !== 'boolean'
            || typeof request.with_facsimile !== 'boolean'
        ) {
            return false;
        }

        const savedCategory = request.category || 'closing';

        if (savedCategory !== props.category) {
            return false;
        }

        const savedFormCode = request.form_code ?? null;

        if (
            props.category !== 'closing'
            && (
                typeof savedFormCode !== 'string'
                || savedFormCode === ''
            )
        ) {
            return false;
        }

        selectedFormCode.value = savedFormCode
            || (
                savedCategory === 'closing'
                    ? 'sch'
                    : ''
            );

        if (
            !selectedFormCode.value
            || !selectableDocuments.value.some(item => {
                return item.code === selectedFormCode.value;
            })
        ) {
            error.value = 'Выберите печатную форму.';
            return;
        }

        snapshot.value = {
            request_key: documentRequestKey(),
            document_date: documentDate.value,
            category: props.category,
            form_code: selectedFormCode.value,
            with_logo: withLogo.value,
            with_facsimile: withFacsimile.value,
        };

        const id = Number(saved.generationId);

        generationId.value = Number.isSafeInteger(id) && id > 0
            ? id
            : null;

        return true;
    } catch {
        return false;
    }
}

async function loadOptions() {
    if (snapshot.value || disposed) return;

    optionsController?.abort();

    const sequence = ++optionsSequence;
    const controller = new AbortController();

    optionsController = controller;
    optionsReady.value = false;
    optionsLoading.value = true;
    error.value = '';

    try {
        const response = await axios.get(
            `/api/applications/${props.applicationId}/print-form-options`,
            {
                params: {
                    document_date: documentDate.value,
                    category: props.category,
                },
                signal: controller.signal,
            }
        );

        if (disposed || sequence !== optionsSequence) return;

        const data = response.data?.data;

        if (!Array.isArray(data?.documents)) {
            throw new Error('Некорректный ответ параметров печати.');
        }

        documents.value = Array.isArray(data.documents)
            ? data.documents
            : [];

        const availableCodes = new Set(
            selectableDocuments.value.map(item => item.code)
        );

        if (!availableCodes.has(selectedFormCode.value)) {
            /*
             * Для closing по умолчанию выбираем основной комплект sch.
             */
            if (
                props.category === 'closing'
                && availableCodes.has('sch')
            ) {
                selectedFormCode.value = 'sch';
            } else {
                selectedFormCode.value =
                    selectableDocuments.value[0]?.code || '';
            }
        }
        logoAvailable.value = data.logo_available === true;

        if (!logoAvailable.value) {
            withLogo.value = false;
        }

        optionsReady.value = true;
    } catch (err) {
        if (
            disposed
            || sequence !== optionsSequence
            || controller.signal.aborted
        ) {
            return;
        }

        error.value = message(err);
    } finally {
        if (!disposed && sequence === optionsSequence) {
            optionsLoading.value = false;
        }
    }
}

function pause() {
    return new Promise(resolve => {
        resolveWait = resolve;

        waitTimer = window.setTimeout(() => {
            waitTimer = null;
            resolveWait = null;
            resolve();
        }, 1500);
    });
}

function applyOperation(data) {
    if (
        !data
        || !Number.isSafeInteger(Number(data.id))
        || !['pending', 'processing', 'completed', 'failed']
            .includes(data.status)
    ) {
        throw new Error('Некорректный ответ операции.');
    }

    generationId.value = Number(data.id);
    status.value = data.status;

    remember();

    if (data.status === 'completed') {
        forget();

        emit('created', {
            applicationId: Number(props.applicationId),
            generationId: Number(data.id),
        });

        return true;
    }

    if (data.status === 'failed') {
        error.value = data.error || 'Не удалось создать документы.';
        forget();

        return true;
    }

    return false;
}

async function start(requestedCode = null) {
    if (busy.value || disposed) {
        return;
    }

    if (!snapshot.value) {
        if (
            !optionsReady.value
            || optionsLoading.value
            || !selectableDocuments.value.length
        ) {
            return;
        }

        const code = typeof requestedCode === 'string'
            ? requestedCode
            : selectedFormCode.value;

        const isPackage = code === 'closing_package';

        if (isPackage) {
            if (
                props.category !== 'closing'
                || !selectableDocuments.value.some(item => {
                    return item.code === 'sch';
                })
            ) {
                error.value =
                    'Полный пакет недоступен для этого дела.';
                return;
            }

            if (!window.confirm(
                'Создать весь пакет закрывающих документов '
                + 'без ПЗН? Документы дефектовки будут включены '
                + 'при наличии согласованной суммы.'
            )) {
                return;
            }
        } else if (
            !code
            || !selectableDocuments.value.some(item => {
                return item.code === code;
            })
        ) {
            error.value = 'Выберите печатную форму.';
            return;
        }

        snapshot.value = {
            request_key: documentRequestKey(),
            document_date: documentDate.value,
            category: props.category,
            form_code: code,
            with_logo: withLogo.value,
            with_facsimile: withFacsimile.value,
        };

        generationId.value = null;
        status.value = 'pending';

        remember();
    }


    busy.value = true;
    error.value = '';

    const controller = new AbortController();

    runController = controller;

    try {
        if (!generationId.value) {
            const response = await axios.post(
                `/api/applications/${props.applicationId}`
                + `/print-form-generations`,
                snapshot.value,
                {
                    signal: controller.signal,
                }
            );

            if (disposed) {
                return;
            }

            if (applyOperation(response.data?.data)) {
                return;
            }
        }

        /*
         * Последовательный опрос одной и той же операции.
         */
        for (let attempt = 0; attempt < 600; attempt += 1) {
            if (disposed) {
                return;
            }

            const response = await axios.get(
                `/api/applications/${props.applicationId}`
                + `/print-form-generations/${generationId.value}`,
                {
                    signal: controller.signal,
                }
            );

            if (disposed) {
                return;
            }

            if (applyOperation(response.data?.data)) {
                return;
            }

            await pause();
        }

        error.value =
            'Ожидание занимает больше времени. '
            + 'Проверьте состояние операции позднее. '
            + 'Новый комплект создан не будет.';
    } catch (requestError) {
        if (
            disposed
            || controller.signal.aborted
        ) {
            return;
        }

        error.value = message(requestError);
    } finally {
        if (!disposed) {
            busy.value = false;
        }

        if (runController === controller) {
            runController = null;
        }
    }
}

async function newAttempt() {
    if (busy.value || status.value !== 'failed') return;

    snapshot.value = null;
    generationId.value = null;
    status.value = '';
    error.value = '';

    forget();
    await loadOptions();
}

function close() {
    if (busy.value) return;

    emit('close');
}

function trapFocus(event) {
    const elements = Array.from(
        dialog.value?.querySelectorAll(
            [
                'button:not(:disabled)',
                'input:not(:disabled)',
                'select:not(:disabled)',
            ].join(', ')
        ) || []
    );

    const first = elements[0];
    const last = elements[elements.length - 1];
    const active = window.document.activeElement;

    if (!first) {
        event.preventDefault();
        dialog.value?.focus();
        return;
    }

    if (active === dialog.value) {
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

watch(documentDate, loadOptions);

onMounted(async () => {
    previousFocus = window.document.activeElement;

    await nextTick();

    if (disposed) return;

    dialog.value?.focus();

    if (restore()) {
        await start();
    } else {
        await loadOptions();
    }
});

onBeforeUnmount(() => {
    disposed = true;
    optionsSequence += 1;

    optionsController?.abort();
    runController?.abort();

    window.clearTimeout(waitTimer);
    resolveWait?.();

    if (previousFocus?.isConnected) {
        previousFocus.focus();
    }
});
</script>

<style scoped>
.print-create-overlay {
    position: fixed;
    inset: 0;
    z-index: 12000;
    display: grid;
    place-items: center;
    padding: 14px;
    background: rgb(15 23 42 / 50%);
}

.print-create-modal {
    display: flex;
    flex-direction: column;
    width: 560px;
    max-width: 100%;
    max-height: calc(100dvh - 28px);
    overflow: hidden;
    border-radius: 10px;
    background: #fff;
    box-shadow: 0 20px 60px rgb(15 23 42 / 25%);
    outline: none;
}

header,
footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 16px;
    background: #f8fafc;
}

header {
    border-bottom: 1px solid #e2e8f0;
}

h3 {
    margin: 0;
    color: #0f172a;
    font-size: 15px;
}

header small {
    color: #64748b;
    font-size: 11px;
}

.print-create-body {
    min-height: 0;
    overflow-y: auto;
    padding: 16px;
}

label {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin-bottom: 14px;
    color: #475569;
    font-size: 12px;
}

input[type="date"] {
    min-height: 38px;
    padding: 7px 10px;
    border: 1px solid #cbd5e1;
    border-radius: 5px;
    background: #fff;
    font: inherit;
}

.check-row {
    flex-direction: row;
    align-items: center;
    gap: 8px;
}

.check-row input {
    width: 17px;
    height: 17px;
    flex-shrink: 0;
    accent-color: #ea580c;
}

.hint {
    color: #64748b;
    font-size: 11px;
    line-height: 1.5;
}

.documents-panel,
.status-panel,
.error-panel,
.success-panel {
    margin-top: 12px;
    padding: 12px;
    border-radius: 6px;
    font-size: 12px;
    line-height: 1.5;
}

.documents-panel,
.status-panel {
    background: #f1f5f9;
    color: #334155;
}

.documents-panel ul {
    padding-left: 20px;
    margin: 8px 0;
}

.documents-panel li {
    overflow-wrap: anywhere;
}

.documents-panel small {
    color: #64748b;
}

.status-panel small {
    display: block;
    margin-top: 4px;
}

.error-panel {
    background: #fef2f2;
    color: #b91c1c;
}

.success-panel {
    background: #f0fdf4;
    color: #166534;
}

footer {
    justify-content: flex-end;
    flex-wrap: wrap;
    border-top: 1px solid #e2e8f0;
}

button {
    min-height: 36px;
    padding: 7px 11px;
    border: 1px solid #cbd5e1;
    border-radius: 5px;
    background: #fff;
    color: #334155;
    font: inherit;
    font-size: 12px;
    cursor: pointer;
}

.primary {
    border-color: #0284c7;
    background: #0284c7;
    color: #fff;
}

.close-button {
    border: 0;
    background: transparent;
    font-size: 25px;
}

button:disabled {
    opacity: .5;
    cursor: not-allowed;
}

button:focus-visible,
input:focus-visible {
    outline: 2px solid #38bdf8;
    outline-offset: 2px;
}

@media (max-width: 575px) {

    header,
    footer,
    .print-create-body {
        padding: 12px;
    }

    footer button {
        min-height: 42px;
    }
}

select {
    min-height: 38px;
    padding: 7px 10px;
    border: 1px solid #cbd5e1;
    border-radius: 5px;
    background: #ffffff;
    color: #334155;
    font: inherit;
}

select:disabled {
    background: #f8fafc;
    color: #94a3b8;
}

.selected-document {
    color: #0369a1;
    font-weight: 700;
}

select {
    min-height: 38px;
    padding: 7px 10px;
    border: 1px solid #cbd5e1;
    border-radius: 5px;
    background: #ffffff;
    color: #334155;
    font: inherit;
}

select:disabled {
    background: #f8fafc;
    color: #94a3b8;
}
</style>