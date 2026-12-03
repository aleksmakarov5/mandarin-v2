<template>
    <section class="defectation-module">
        <header class="defectation-header">
            <div class="defectation-heading">
                <span class="defectation-heading-icon" aria-hidden="true">
                    <i class="bi bi-wrench-adjustable"></i>
                </span>

                <div>
                    <h2>Дефектовка</h2>

                    <p>
                        Таблицы повреждений, фотографии и акты
                        скрытых повреждений
                    </p>
                </div>
            </div>

            <div class="defectation-header-actions">
                <button type="button" class="df-button" :disabled="loading || openingCreate || busy" @click="load">
                    <i :class="loading
                        ? 'spinner-border spinner-border-sm'
                        : 'bi bi-arrow-clockwise'" aria-hidden="true"></i>

                    <span>Обновить</span>
                </button>

                <button v-if="permissions.edit === true" type="button" class="df-button df-button-primary"
                    :disabled="loading || openingCreate || busy" @click="openCreate">
                    <i :class="openingCreate
                        ? 'spinner-border spinner-border-sm'
                        : 'bi bi-plus-lg'" aria-hidden="true"></i>

                    <span>Создать таблицу</span>
                </button>
            </div>
        </header>

        <div v-if="error" class="df-alert" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <span>{{ error }}</span>
        </div>

        <div v-if="loading && !loaded" class="df-loading" role="status">
            <span class="spinner-border spinner-border-sm"></span>
            Загрузка таблиц дефектовки…
        </div>

        <template v-else-if="loaded">
            <div v-if="sheets.length" class="df-list-caption">
                <span>
                    Таблицы дефектовки
                    <b>{{ sheets.length }}</b>
                </span>

                <small>
                    У каждой таблицы свой фотокомплект
                </small>
            </div>

            <div v-else class="df-empty">
                <div class="df-empty-symbol" aria-hidden="true">
                    <i class="bi bi-clipboard2-plus"></i>
                    <span><i class="bi bi-images"></i></span>
                </div>

                <h3>Пока нет таблиц дефектовки</h3>

                <p>
                    Создайте таблицу и выберите фотокомплект.
                    Повреждения можно описывать в таблице
                    или непосредственно при просмотре фотографий.
                </p>

                <button v-if="permissions.edit === true" type="button" class="df-button df-button-primary"
                    :disabled="openingCreate || busy" @click="openCreate">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    Создать первую таблицу
                </button>

                <small v-else>
                    У вас доступ только к просмотру.
                </small>

                <div class="df-empty-steps" aria-hidden="true">
                    <span>
                        <i class="bi bi-images"></i>
                        Выберите фотографии
                    </span>

                    <i class="bi bi-chevron-right"></i>

                    <span>
                        <i class="bi bi-list-check"></i>
                        Опишите повреждения
                    </span>

                    <i class="bi bi-chevron-right"></i>

                    <span>
                        <i class="bi bi-file-earmark-text"></i>
                        Сформируйте акт
                    </span>
                </div>
            </div>

            <SheetEditor v-for="sheet in sheets" :key="`${applicationId}:${sheet.id}`" :application-id="applicationId"
                :sheet-id="sheet.id" @saved="load" @documents-changed="emit('documents-changed', $event)"
                @open-gallery="openSourceGallery" />
        </template>

        <Teleport to="body">
            <div v-if="creating && active" class="df-create-overlay" @click.self="closeCreate"
                @keydown.esc.stop.prevent="closeCreate">
                <section ref="createDialog" class="df-create-dialog" role="dialog" aria-modal="true"
                    aria-labelledby="defectation-create-title" tabindex="-1" @keydown.tab="trapCreateFocus">
                    <header class="df-create-header">
                        <span class="df-create-icon" aria-hidden="true">
                            <i class="bi bi-clipboard2-plus"></i>
                        </span>

                        <div>
                            <h3 id="defectation-create-title">
                                Новая таблица дефектовки
                            </h3>

                            <p>Отдельный осмотр и его фотографии</p>
                        </div>

                        <button type="button" class="df-icon-button" aria-label="Закрыть" :disabled="busy"
                            @click="closeCreate">
                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                        </button>
                    </header>

                    <form @submit.prevent="create">
                        <div class="df-create-body">
                            <div v-if="createError" class="df-alert" role="alert">
                                <i class="bi bi-exclamation-circle" aria-hidden="true"></i>

                                <span>{{ createError }}</span>
                            </div>

                            <fieldset :disabled="busy || Boolean(snapshot)">
                                <label class="df-field">
                                    <span>Название таблицы</span>

                                    <input v-model="title" type="text" required maxlength="255"
                                        placeholder="Например: дополнительный осмотр" />
                                </label>

                                <label class="df-field">
                                    <span>Дата осмотра</span>

                                    <input v-model="date" type="date" required />
                                </label>

                                <label class="df-field">
                                    <span>Фотокомплект</span>

                                    <select v-model="galleryId" required>
                                        <option :value="null" disabled>
                                            Выберите готовый фотокомплект
                                        </option>

                                        <option v-for="gallery in galleries" :key="gallery.id"
                                            :value="Number(gallery.id)">
                                            {{ gallery.title }}
                                            {{
                                                gallery.photos_count != null
                                                    ? ` · фото: ${gallery.photos_count}`
                                                    : ''
                                            }}
                                        </option>
                                    </select>
                                </label>
                            </fieldset>

                            <div class="df-create-note">
                                <i class="bi bi-info-circle" aria-hidden="true"></i>

                                <p v-if="galleries.length">
                                    Можно выбрать фотокомплект, созданный из
                                    архива. Номера фотографий обновляются
                                    по актуальному порядку в галерее.
                                </p>

                                <p v-else>
                                    Готовых фотокомплектов пока нет.
                                    Загрузите фотографии во вкладке
                                    «Документы» или дождитесь завершения
                                    импорта архива.
                                </p>
                            </div>

                            <p v-if="snapshot" class="df-request-note">
                                Параметры отправленного запроса зафиксированы.
                                Повтор выполняется с тем же идентификатором.
                            </p>
                        </div>

                        <footer class="df-create-footer">
                            <button type="button" class="df-button" :disabled="busy" @click="closeCreate">
                                Закрыть
                            </button>

                            <button type="submit" class="df-button df-button-primary" :disabled="busy
                                || (
                                    !snapshot
                                    && (
                                        !galleryId
                                        || !title.trim()
                                        || !date
                                    )
                                )
                                ">
                                <i :class="busy
                                    ? 'spinner-border spinner-border-sm'
                                    : 'bi bi-plus-lg'" aria-hidden="true"></i>

                                {{
                                    busy
                                        ? 'Создание…'
                                        : snapshot
                                            ? 'Повторить запрос'
                                            : 'Создать таблицу'
                                }}
                            </button>
                        </footer>
                    </form>
                </section>
            </div>
        </Teleport>
    </section>
</template>

<script setup>
import {
    nextTick,
    onActivated,
    onBeforeUnmount,
    onDeactivated,
    ref,
} from 'vue';

import axios from 'axios';

import SheetEditor from './SheetEditor.vue';
import { base, key, today, message } from './api';

import { useDocumentViewer }
    from '../documents/composables/useDocumentViewer';

const props = defineProps({
    applicationId: {
        type: [Number, String],
        required: true,
    },
});

const emit = defineEmits([
    'documents-changed',
    'open-gallery',
]);

const { open: openDocumentViewer } = useDocumentViewer();

const sheets = ref([]);
const permissions = ref({});
const loading = ref(false);
const loaded = ref(false);
const error = ref('');

const creating = ref(false);
const openingCreate = ref(false);
const createDialog = ref(null);

const galleries = ref([]);
const galleryId = ref(null);
const title = ref('');
const date = ref(today());

const busy = ref(false);
const createError = ref('');
const snapshot = ref(null);
const active = ref(true);

let disposed = false;
let listSequence = 0;
let listController = null;
let previousFocus = null;

const lifetimeController = new AbortController();

async function load() {
    if (disposed || !active.value) return;

    listController?.abort();

    const sequence = ++listSequence;
    const controller = new AbortController();

    listController = controller;
    loading.value = true;

    try {
        const response = await axios.get(
            `${base(props.applicationId)}/sheets`,
            { signal: controller.signal }
        );

        if (disposed || sequence !== listSequence) return;

        if (!Array.isArray(response.data?.data)) {
            throw new Error('Некорректный список таблиц дефектовки.');
        }

        sheets.value = response.data.data;
        permissions.value = response.data.permissions ?? {};

        loaded.value = true;
        error.value = '';
    } catch (requestError) {
        if (
            disposed
            || sequence !== listSequence
            || controller.signal.aborted
        ) {
            return;
        }

        error.value = message(requestError);
    } finally {
        if (!disposed && sequence === listSequence) {
            loading.value = false;
            listController = null;
        }
    }
}

async function openCreate() {
    if (
        permissions.value.edit !== true
        || busy.value
        || openingCreate.value
        || disposed
    ) {
        return;
    }

    previousFocus = document.activeElement;

    /*
     * После ошибки связи не создаём новый UUID:
     * предыдущий POST мог быть принят сервером.
     */
    if (snapshot.value) {
        creating.value = true;

        await nextTick();
        createDialog.value?.focus();

        return;
    }

    openingCreate.value = true;
    createError.value = '';
    error.value = '';

    try {
        const response = await axios.get(
            `${base(props.applicationId)}/galleries`,
            { signal: lifetimeController.signal }
        );

        if (disposed) return;

        if (!Array.isArray(response.data?.data)) {
            throw new Error('Некорректный список фотокомплектов.');
        }

        galleries.value = response.data.data;
        galleryId.value = null;
        date.value = today();

        title.value = 'Дефектовка · '
            + date.value.split('-').reverse().join('.');

        creating.value = true;

        await nextTick();

        if (active.value) createDialog.value?.focus();
    } catch (requestError) {
        if (!disposed && !lifetimeController.signal.aborted) {
            error.value = message(requestError);
        }
    } finally {
        if (!disposed) openingCreate.value = false;
    }
}

function closeCreate() {
    if (busy.value) return;

    creating.value = false;

    if (previousFocus?.isConnected) {
        previousFocus.focus();
    }
}

async function create() {
    if (busy.value || permissions.value.edit !== true) return;

    if (!snapshot.value) {
        if (!galleryId.value || !title.value.trim() || !date.value) {
            return;
        }

        snapshot.value = {
            request_key: key(),
            title: title.value.trim(),
            inspection_date: date.value,
            gallery_document_id: Number(galleryId.value),
        };
    }

    busy.value = true;
    createError.value = '';

    try {
        await axios.post(
            `${base(props.applicationId)}/sheets`,
            snapshot.value,
            {
                signal: lifetimeController.signal,
                timeout: 30000,
            }
        );

        if (disposed) return;

        snapshot.value = null;
        creating.value = false;

        await load();
    } catch (requestError) {
        if (disposed || lifetimeController.signal.aborted) return;

        createError.value = message(requestError);

        /*
         * При явной ошибке валидации разрешаем исправление.
         * При timeout и 5xx сохраняем исходный запрос.
         */
        if (requestError.response?.status === 422) {
            snapshot.value = null;
        }
    } finally {
        if (!disposed) busy.value = false;
    }
}

function openSourceGallery(payload) {
    const documentId = Number(payload?.documentId);

    const source = sheets.value.find(
        item => Number(item.gallery_document_id) === documentId
    );

    if (!source || !Number.isSafeInteger(documentId)) return;

    openDocumentViewer({
        id: documentId,
        title: source.gallery_title || 'Фотокомплект дефектовки',
        presentation: 'gallery',
    });
}

function trapCreateFocus(event) {
    const elements = Array.from(
        createDialog.value?.querySelectorAll(
            'button, input, select'
        ) || []
    ).filter(element => (
        !element.matches(':disabled')
        && element.getClientRects().length > 0
    ));

    const first = elements[0];
    const last = elements[elements.length - 1];
    const focused = document.activeElement;

    if (!first) {
        event.preventDefault();
        createDialog.value?.focus();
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

/*
 * Вкладка находится внутри KeepAlive.
 * При возврате обновляем список, но не заменяем
 * содержимое уже открытых SheetEditor.
 */
onActivated(() => {
    active.value = true;
    void load();
});

onDeactivated(() => {
    active.value = false;

    listSequence += 1;
    listController?.abort();
    loading.value = false;
});

onBeforeUnmount(() => {
    disposed = true;
    listSequence += 1;

    listController?.abort();
    lifetimeController.abort();
});
</script>

<style scoped>
.defectation-module {
    --df-orange: #ea580c;
    --df-orange-dark: #c2410c;
    color: #334155;
    min-width: 0;
}

.defectation-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 16px;
    padding: 17px 19px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
}

.defectation-heading {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.defectation-heading-icon,
.df-create-icon {
    display: grid;
    place-items: center;
    flex: 0 0 42px;
    height: 42px;
    border: 1px solid #fed7aa;
    border-radius: 11px;
    background: #fff7ed;
    color: var(--df-orange, #ea580c);
    font-size: 21px;
}

.defectation-heading h2 {
    margin: 0;
    color: #1e293b;
    font-size: 18px;
    font-weight: 700;
    line-height: 1.3;
}

.defectation-heading p {
    margin: 5px 0 0;
    color: #64748b;
    font-size: 12px;
}

.defectation-header-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.df-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 36px;
    padding: 8px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    background: #fff;
    color: #475569;
    font: inherit;
    font-size: 12px;
    font-weight: 600;
    line-height: 1.2;
    cursor: pointer;
    transition: background .15s, border-color .15s;
}

.df-button:hover:not(:disabled) {
    border-color: #94a3b8;
    background: #f8fafc;
}

.df-button-primary {
    border-color: #ea580c;
    background: #ea580c;
    color: #fff;
}

.df-button-primary:hover:not(:disabled) {
    border-color: #c2410c;
    background: #c2410c;
}

.df-button:disabled,
.df-icon-button:disabled {
    opacity: .5;
    cursor: not-allowed;
}

.df-button:focus-visible,
.df-icon-button:focus-visible {
    outline: 2px solid #fb923c;
    outline-offset: 3px;
}

.df-alert {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    margin-bottom: 14px;
    padding: 12px 14px;
    border: 1px solid #fecaca;
    border-radius: 7px;
    background: #fef2f2;
    color: #b91c1c;
    font-size: 12px;
    white-space: pre-wrap;
}

.df-loading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 60px 20px;
    color: #64748b;
    font-size: 13px;
}

.df-list-caption {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    padding: 0 3px;
    margin: 18px 0 10px;
    font-size: 12px;
    font-weight: 600;
}

.df-list-caption b {
    margin-left: 5px;
    padding: 2px 7px;
    border-radius: 10px;
    background: #e2e8f0;
    color: #475569;
    font-size: 10px;
}

.df-list-caption small {
    color: #94a3b8;
    font-size: 11px;
    font-weight: 400;
}

.df-empty {
    display: flex;
    align-items: center;
    flex-direction: column;
    padding: 48px 24px 26px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
    text-align: center;
}

.df-empty-symbol {
    position: relative;
    display: grid;
    place-items: center;
    width: 76px;
    height: 76px;
    margin-bottom: 20px;
    border: 1px solid #ffedd5;
    border-radius: 23px;
    background: #fff7ed;
    color: #f97316;
    font-size: 35px;
}

.df-empty-symbol span {
    position: absolute;
    right: -7px;
    bottom: -4px;
    display: grid;
    place-items: center;
    width: 31px;
    height: 31px;
    border: 3px solid #fff;
    border-radius: 10px;
    background: #eff6ff;
    color: #0284c7;
    font-size: 15px;
}

.df-empty h3 {
    margin: 0;
    color: #334155;
    font-size: 17px;
    font-weight: 600;
}

.df-empty>p {
    max-width: 470px;
    margin: 10px 0 20px;
    color: #64748b;
    font-size: 12px;
    line-height: 1.8;
}

.df-empty>small {
    color: #94a3b8;
    font-size: 12px;
}

.df-empty-steps {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
    gap: 13px;
    width: 100%;
    margin-top: 32px;
    padding-top: 21px;
    border-top: 1px solid #f1f5f9;
    color: #94a3b8;
    font-size: 11px;
}

.df-empty-steps span {
    display: inline-flex;
    align-items: center;
    gap: 7px;
}

.df-empty-steps span i {
    color: #64748b;
    font-size: 15px;
}

.df-create-overlay {
    position: fixed;
    inset: 0;
    z-index: 12200;
    display: grid;
    place-items: center;
    padding: 14px;
    background: rgb(15 23 42 / 48%);
}

.df-create-dialog {
    width: min(540px, 100%);
    max-height: calc(100dvh - 28px);
    overflow: auto;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    background: #fff;
    color: #334155;
    box-shadow: 0 24px 70px rgb(15 23 42 / 25%);
    outline: none;
}

.df-create-header {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 17px 20px;
    border-bottom: 1px solid #e2e8f0;
    background: #f8fafc;
}

.df-create-header>div {
    flex: 1;
    min-width: 0;
}

.df-create-header h3 {
    margin: 0;
    font-size: 14px;
    font-weight: 700;
}

.df-create-header p {
    margin: 5px 0 0;
    color: #64748b;
    font-size: 11px;
}

.df-icon-button {
    display: grid;
    place-items: center;
    flex: 0 0 32px;
    height: 32px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: #64748b;
    cursor: pointer;
}

.df-icon-button:hover {
    background: #e2e8f0;
}

.df-create-body {
    padding: 20px;
}

.df-create-body fieldset {
    min-width: 0;
    padding: 0;
    border: 0;
    margin: 0;
}

.df-field {
    display: flex;
    flex-direction: column;
    gap: 7px;
    margin-bottom: 16px;
    font-size: 12px;
    font-weight: 600;
}

.df-field input,
.df-field select {
    width: 100%;
    min-height: 39px;
    box-sizing: border-box;
    padding: 9px 11px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    background: #fff;
    color: #334155;
    font: inherit;
    font-weight: 400;
}

.df-field input:focus,
.df-field select:focus {
    border-color: #fb923c;
    outline: 0;
    box-shadow: 0 0 0 3px rgb(251 146 60 / 13%);
}

fieldset:disabled input,
fieldset:disabled select {
    background: #f8fafc;
    color: #64748b;
}

.df-create-note {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    padding: 12px;
    border: 1px solid #dbeafe;
    border-radius: 7px;
    background: #eff6ff;
    color: #0369a1;
}

.df-create-note p {
    margin: 0;
    font-size: 11px;
    line-height: 1.7;
}

.df-request-note {
    margin: 12px 0 0;
    color: #64748b;
    font-size: 11px;
    line-height: 1.6;
}

.df-create-footer {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 8px;
    padding: 13px 20px;
    border-top: 1px solid #e2e8f0;
    background: #f8fafc;
}

@media (max-width: 600px) {
    .defectation-header {
        gap: 14px;
        padding: 14px;
    }

    .defectation-heading h2 {
        font-size: 16px;
    }

    .defectation-heading p {
        max-width: 250px;
        font-size: 11px;
        line-height: 1.5;
    }

    .defectation-header-actions {
        width: 100%;
    }

    .defectation-header-actions .df-button {
        flex: 1;
        min-height: 40px;
    }

    .df-empty {
        padding: 35px 17px 22px;
    }

    .df-empty-steps {
        gap: 10px;
        font-size: 10px;
    }

    .df-empty-steps>i {
        display: none;
    }

    .df-create-header,
    .df-create-body {
        padding: 15px;
    }

    .df-create-footer .df-button {
        min-height: 42px;
    }
}
</style>