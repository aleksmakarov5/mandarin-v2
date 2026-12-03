<template>
    <article v-if="sheet" class="df-sheet" :aria-busy="busy || loading">
        <!-- Заголовок -->
        <header class="df-sheet-header">
            <div class="df-heading">
                <span class="df-heading-icon" aria-hidden="true">
                    <i class="bi bi-clipboard2-check"></i>
                </span>

                <div class="df-heading-text">
                    <h3>{{ sheet.title }}</h3>

                    <div class="df-subtitle">
                        <span>
                            <i class="bi bi-calendar3" aria-hidden="true"></i>
                            {{ formattedDate }}
                        </span>

                        <span>
                            <i class="bi bi-images" aria-hidden="true"></i>
                            {{ sheet.gallery.title }}
                        </span>
                    </div>
                </div>

                <span class="df-badge" :class="{ 'df-badge-warning': dirty }">
                    {{ dirty ? 'Не сохранено' : `Строк: ${sheet.rows.length}` }}
                </span>
            </div>

            <div class="df-toolbar">
                <div class="df-view-switch">
                    <button type="button" class="df-button is-active" @click="mode = 'table'">
                        <i class="bi bi-table" aria-hidden="true"></i>
                        Таблица
                    </button>

                    <button type="button" class="df-button" :disabled="!photos.length" @click="openGallery()">
                        <i class="bi bi-images" aria-hidden="true"></i>
                        Галерея
                    </button>
                </div>

                <button type="button" class="df-button" :disabled="busy || loading || refreshing"
                    @click="refreshPhotos">
                    <i :class="refreshing
                        ? 'spinner-border spinner-border-sm'
                        : 'bi bi-arrow-clockwise'" aria-hidden="true"></i>
                    Обновить номера фото
                </button>

                <button v-if="sheet.can_generate" type="button" class="df-button df-button-act"
                    :disabled="dirty || busy || loading || conflict" :title="dirty
                        ? 'Сначала сохраните таблицу'
                        : conflict
                            ? 'Сначала обновите таблицу'
                            : 'Сформировать акт по этой таблице'" @click="openAct">
                    <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                    Создать акт скрытых повреждений
                </button>
            </div>
        </header>

        <!-- Реквизиты -->
        <div class="df-meta">
            <label class="df-field df-title-field">
                <span>Название таблицы</span>

                <input v-model="sheet.title" type="text" maxlength="255" :disabled="!canEdit" @input="markDirty" />
            </label>

            <label class="df-field df-date-field">
                <span>Дата осмотра</span>

                <input v-model="sheet.inspection_date" type="date" :disabled="!canEdit" @input="markDirty" />
            </label>

            <div class="df-photo-count">
                <i class="bi bi-camera" aria-hidden="true"></i>

                <div>
                    <strong>{{ photos.length }}</strong>
                    <small>фотографий</small>
                </div>
            </div>
        </div>

        <!--
            Одна таблица используется и на вкладке,
            и в окне поверх галереи.
        -->
        <Teleport to="body" :disabled="!galleryTableOpen || !active">
            <div :class="{
                'df-table-overlay': galleryTableOpen && active
            }" @click.self="onTableBackdrop">
                <section ref="tableDialog" class="df-table-container" :class="{
                    'df-table-dialog': galleryTableOpen && active
                }" :role="galleryTableOpen ? 'dialog' : undefined" :aria-modal="galleryTableOpen ? true : undefined"
                    :aria-label="galleryTableOpen
                        ? 'Таблица повреждений'
                        : undefined" tabindex="-1" @keydown="tableKeyboard">
                    <header v-if="galleryTableOpen" class="df-table-dialog-heading">
                        <div>
                            <strong>{{ sheet.title }}</strong>

                            <small v-if="current">
                                Фото №{{ current.number }} · {{ current.name }}
                            </small>
                        </div>

                        <button type="button" class="df-button" @click="closeGalleryTable">
                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                            Вернуться к фото
                        </button>
                    </header>

                    <div v-if="error" class="df-message df-message-error" role="alert">
                        <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
                        <span>{{ error }}</span>
                    </div>

                    <div v-if="conflict" class="df-message df-message-warning" role="alert">
                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>

                        <span>
                            Таблица изменена другим пользователем.
                            Ваши правки сохранены в открытом редакторе.
                            Скопируйте нужный текст, затем нажмите
                            «Отменить изменения» для загрузки актуальной версии.
                        </span>
                    </div>

                    <div v-if="notice" class="df-message df-message-success" role="status">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i>
                        <span>{{ notice }}</span>
                    </div>

                    <div class="df-scroll">
                        <table class="df-table">
                            <thead>
                                <tr>
                                    <th class="df-number-column">№</th>
                                    <th>Наименование детали автомобиля</th>
                                    <th>Повреждение</th>
                                    <th>Требуемое ремонтное воздействие</th>
                                    <th class="df-photo-column">Фото</th>

                                    <th v-if="sheet.can_edit" class="df-actions-column">
                                        <span class="visually-hidden">
                                            Действия
                                        </span>
                                    </th>
                                </tr>
                            </thead>

                            <tbody>
                                <tr v-for="(row, index) in sheet.rows" :key="row.id || row._key"
                                    :data-local-key="row._key">
                                    <td class="df-row-number">
                                        {{ index + 1 }}
                                    </td>

                                    <td>
                                        <textarea v-model="row.part_name" rows="1" maxlength="4000" :disabled="!canEdit"
                                            :aria-label="`Деталь, строка ${index + 1}`"
                                            placeholder="Наименование детали" @input="markDirty"></textarea>
                                    </td>

                                    <td>
                                        <textarea v-model="row.damage" rows="1" maxlength="8000" :disabled="!canEdit"
                                            :aria-label="`Повреждение, строка ${index + 1}`"
                                            placeholder="Описание повреждения" @input="markDirty"></textarea>
                                    </td>

                                    <td>
                                        <textarea v-model="row.repair_action" rows="1" maxlength="8000"
                                            :disabled="!canEdit" :aria-label="`Воздействие, строка ${index + 1}`"
                                            placeholder="Замена, ремонт, окраска…" @input="markDirty"></textarea>
                                    </td>

                                    <td>
                                        <select v-model="row.photo_file_id" :disabled="!canEdit"
                                            :aria-label="`Фото, строка ${index + 1}`" @change="markDirty">
                                            <option :value="null">
                                                Без фото
                                            </option>

                                            <option v-if="row.photo_file_id
                                                && !numbers[row.photo_file_id]" :value="row.photo_file_id">
                                                Фото отсутствует
                                            </option>

                                            <option v-for="photo in photos" :key="photo.id" :value="photo.id">
                                                №{{ photo.number }} · {{ photo.name }}
                                            </option>
                                        </select>

                                        <button v-if="numbers[row.photo_file_id]" type="button" class="df-photo-link"
                                            @click="viewRowPhoto(row.photo_file_id)">
                                            <i class="bi bi-image" aria-hidden="true"></i>
                                            Открыть №{{ numbers[row.photo_file_id] }}
                                        </button>

                                        <small v-else-if="row.photo_file_id" class="df-missing-photo">
                                            Фотография недоступна
                                        </small>
                                    </td>

                                    <td v-if="sheet.can_edit">
                                        <div class="df-row-actions">
                                            <button type="button" class="df-icon-button"
                                                :disabled="!canEdit || index === 0" title="Переместить вверх"
                                                aria-label="Переместить строку вверх" @click="move(index, -1)">
                                                <i class="bi bi-arrow-up" aria-hidden="true"></i>
                                            </button>

                                            <button type="button" class="df-icon-button" :disabled="!canEdit
                                                || index === sheet.rows.length - 1" title="Переместить вниз"
                                                aria-label="Переместить строку вниз" @click="move(index, 1)">
                                                <i class="bi bi-arrow-down" aria-hidden="true"></i>
                                            </button>

                                            <button type="button" class="df-icon-button df-icon-danger"
                                                :disabled="!canEdit" title="Удалить строку" aria-label="Удалить строку"
                                                @click="remove(index)">
                                                <i class="bi bi-trash3" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="!sheet.rows.length">
                                    <td :colspan="sheet.can_edit ? 6 : 5" class="df-empty-cell">
                                        <i class="bi bi-list-check" aria-hidden="true"></i>

                                        <strong>
                                            Повреждения ещё не добавлены
                                        </strong>

                                        <span>
                                            Добавьте строку или откройте галерею,
                                            чтобы описать повреждение на фото.
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <footer v-if="sheet.can_edit" class="df-footer">
                        <button type="button" class="df-button df-add-button" :disabled="!canEdit" @click="add(null)">
                            <i class="bi bi-plus-lg" aria-hidden="true"></i>
                            Добавить строку
                        </button>

                        <button v-if="dirty || conflict" type="button" class="df-button" :disabled="busy || loading"
                            @click="discard">
                            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                            Отменить изменения
                        </button>

                        <button type="button" class="df-button df-button-primary"
                            :disabled="!dirty || busy || loading || conflict" @click="save">
                            <i :class="busy
                                ? 'spinner-border spinner-border-sm'
                                : 'bi bi-check2'" aria-hidden="true"></i>

                            {{ busy ? 'Сохранение…' : 'Сохранить таблицу' }}
                        </button>
                    </footer>
                </section>
            </div>
        </Teleport>

        <!-- Галерея без боковой панели -->
        <Teleport to="body">
            <section v-if="active && mode === 'gallery'" ref="galleryDialog" class="df-gallery"
                :inert="galleryTableOpen" role="dialog" aria-modal="true" :aria-label="`Галерея: ${sheet.title}`"
                tabindex="-1" @keydown="galleryKeyboard">
                <div class="df-photo-stage">
                    <img v-if="imageUrl" :src="imageUrl" :alt="current?.name || 'Фотография дефектовки'"
                        :class="{ 'is-zoomed': zoom !== 1 }" :style="zoom === 1
                            ? {}
                            : {
                                width: `${zoom * 100}%`,
                                maxWidth: 'none',
                                maxHeight: 'none'
                            }" />

                    <div v-else class="df-photo-placeholder" role="status">
                        <span v-if="current && !imageError" class="spinner-border" aria-hidden="true"></span>

                        <i v-else class="bi bi-image" aria-hidden="true"></i>

                        <p>
                            {{
                                !current
                                    ? 'Нет доступных фотографий'
                                    : imageError || 'Загрузка фотографии…'
                            }}
                        </p>
                    </div>
                </div>

                <header class="df-floating-info">
                    <strong>
                        {{ current?.name || sheet.gallery.title }}
                    </strong>

                    <small>
                        {{ current?.number ?? '—' }} / {{ photos.length }}

                        <span v-if="dirty">
                            · Есть несохранённые изменения
                        </span>
                    </small>

                    <div class="df-floating-actions">
                        <button type="button" class="df-glass-button" :disabled="busy" title="Исходный фотокомплект"
                            aria-label="Открыть исходный фотокомплект" @click="openOriginalGallery">
                            <i class="bi bi-folder2-open" aria-hidden="true"></i>
                        </button>

                        <button v-if="sheet.can_edit" ref="galleryAddButton" type="button"
                            class="df-glass-button df-glass-add" :disabled="!canEdit || !current"
                            title="Добавить повреждение и открыть таблицу" aria-label="Добавить повреждение"
                            @click="addFromGallery">
                            <i class="bi bi-plus-lg" aria-hidden="true"></i>
                        </button>

                        <button type="button" class="df-glass-button" title="Таблица повреждений"
                            aria-label="Открыть таблицу повреждений" @click="showGalleryTable">
                            <i class="bi bi-table" aria-hidden="true"></i>
                        </button>
                    </div>
                </header>

                <div class="df-floating-close">
                    <button type="button" class="df-glass-button" title="Закрыть галерею" aria-label="Закрыть галерею"
                        @click="closeGallery">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </div>

                <button type="button" class="df-glass-button df-side-arrow df-side-left" :disabled="photos.length < 2"
                    aria-label="Предыдущая фотография" @click="navigate(-1)">
                    <i class="bi bi-chevron-left" aria-hidden="true"></i>
                </button>

                <button type="button" class="df-glass-button df-side-arrow df-side-right" :disabled="photos.length < 2"
                    aria-label="Следующая фотография" @click="navigate(1)">
                    <i class="bi bi-chevron-right" aria-hidden="true"></i>
                </button>

                <div class="df-floating-zoom">
                    <button type="button" class="df-glass-button" :disabled="zoom <= 0.25" aria-label="Уменьшить"
                        @click="zoom = Math.max(0.25, zoom - 0.25)">
                        <i class="bi bi-dash-lg" aria-hidden="true"></i>
                    </button>

                    <button type="button" class="df-glass-button df-zoom-label" title="Вписать фотографию"
                        @click="zoom = 1">
                        {{ Math.round(zoom * 100) }}%
                    </button>

                    <button type="button" class="df-glass-button" :disabled="zoom >= 5" aria-label="Увеличить"
                        @click="zoom = Math.min(5, zoom + 0.25)">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    </button>
                </div>
            </section>
        </Teleport>

        <ActCreateModal v-if="active && act && sheet.can_generate" :application-id="applicationId" :sheet-id="sheet.id"
            :revision="sheet.revision" @close="act = false" @created="emit('documents-changed', $event)" />
    </article>

    <div v-else class="df-editor-placeholder">
        <template v-if="loading">
            <span class="spinner-border spinner-border-sm"></span>
            Загрузка таблицы…
        </template>

        <template v-else>
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <span>{{ error || 'Таблица недоступна.' }}</span>

            <button type="button" class="df-button" @click="load">
                Повторить
            </button>
        </template>
    </div>
</template>

<script setup>
import {
    computed,
    nextTick,
    onActivated,
    onBeforeUnmount,
    onDeactivated,
    onMounted,
    ref,
    watch,
} from 'vue';

import axios from 'axios';

import { base, key, message, photoBlob } from './api';
import ActCreateModal from './ActCreateModal.vue';

const props = defineProps({
    applicationId: {
        type: [Number, String],
        required: true,
    },
    sheetId: {
        type: [Number, String],
        required: true,
    },
});

const emit = defineEmits([
    'saved',
    'documents-changed',
    'open-gallery',
]);

const sheet = ref(null);
const dirty = ref(false);
const busy = ref(false);
const loading = ref(false);
const refreshing = ref(false);
const conflict = ref(false);

const error = ref('');
const notice = ref('');

const active = ref(true);
const mode = ref('table');
const act = ref(false);

const photoId = ref(null);
const imageUrl = ref('');
const imageError = ref('');
const zoom = ref(1);

const galleryDialog = ref(null);
const galleryAddButton = ref(null);
const galleryTableOpen = ref(false);
const tableDialog = ref(null);

let disposed = false;
let timer = null;
let readController = null;
let readSequence = 0;
let imageController = null;
let imageSequence = 0;
let previousGalleryFocus = null;
let previousTableFocus = null;

const mutationController = new AbortController();

const endpoint = () => (
    `${base(props.applicationId)}/sheets/${props.sheetId}`
);

const photos = computed(() => sheet.value?.gallery.photos ?? []);

const numbers = computed(() => Object.fromEntries(
    photos.value.map(photo => [photo.id, photo.number])
));

const current = computed(() => photos.value.find(
    photo => photo.id === photoId.value
));

const canEdit = computed(() => (
    active.value
    && sheet.value?.can_edit === true
    && !busy.value
    && !loading.value
));

const formattedDate = computed(() => {
    const match = String(sheet.value?.inspection_date ?? '')
        .match(/^(\d{4})-(\d{2})-(\d{2})$/);

    return match
        ? `${match[3]}.${match[2]}.${match[1]}`
        : 'Дата не указана';
});

function normalize(data) {
    if (
        !data
        || !data.gallery
        || !Array.isArray(data.gallery.photos)
        || !Array.isArray(data.rows)
    ) {
        throw new Error('Некорректный ответ таблицы дефектовки.');
    }

    return {
        ...data,
        id: Number(data.id),
        revision: Number(data.revision),
        title: String(data.title ?? ''),
        can_edit: data.can_edit === true,
        can_generate: data.can_generate === true,

        gallery: {
            ...data.gallery,
            id: Number(data.gallery.id),
            photos: data.gallery.photos.map(photo => ({
                ...photo,
                id: Number(photo.id),
                number: Number(photo.number),
            })),
        },

        rows: data.rows.map(row => ({
            ...row,
            id: row.id ? Number(row.id) : null,
            _key: row._key || key(),
            photo_file_id: row.photo_file_id == null
                ? null
                : Number(row.photo_file_id),
            part_name: row.part_name ?? '',
            damage: row.damage ?? '',
            repair_action: row.repair_action ?? '',
            expert_opinion: row.expert_opinion ?? '',
        })),
    };
}

function reconcileCurrentPhoto() {
    if (
        photoId.value !== null
        && !photos.value.some(photo => photo.id === photoId.value)
    ) {
        photoId.value = photos.value[0]?.id ?? null;
        zoom.value = 1;
    }
}

function clearReadRequest() {
    readSequence += 1;
    readController?.abort();
    readController = null;
    loading.value = false;
    refreshing.value = false;
}

function handleReadError(requestError) {
    error.value = message(requestError);

    if ([401, 403, 404].includes(requestError.response?.status)) {
        galleryTableOpen.value = false;
        mode.value = 'table';
        act.value = false;
        sheet.value = null;
    }
}

async function load() {
    if (disposed || !active.value || busy.value || loading.value) return;

    clearReadRequest();

    const sequence = ++readSequence;
    const controller = new AbortController();

    readController = controller;
    loading.value = true;
    error.value = '';

    try {
        const response = await axios.get(endpoint(), {
            signal: controller.signal,
            timeout: 30000,
        });

        if (disposed || sequence !== readSequence) return;

        sheet.value = normalize(response.data?.data);
        dirty.value = false;
        conflict.value = false;
        notice.value = '';

        reconcileCurrentPhoto();
    } catch (requestError) {
        if (
            !disposed
            && sequence === readSequence
            && !controller.signal.aborted
        ) {
            handleReadError(requestError);
        }
    } finally {
        if (!disposed && sequence === readSequence) {
            loading.value = false;
            readController = null;
        }
    }
}

async function refreshPhotos() {
    if (
        !sheet.value
        || disposed
        || !active.value
        || busy.value
        || loading.value
        || refreshing.value
    ) {
        return;
    }

    const sequence = ++readSequence;
    const controller = new AbortController();

    readController = controller;
    refreshing.value = true;

    try {
        const response = await axios.get(endpoint(), {
            signal: controller.signal,
            timeout: 30000,
        });

        if (disposed || sequence !== readSequence) return;

        const remote = normalize(response.data?.data);
        const revisionChanged = remote.revision !== sheet.value.revision;

        /*
         * Пока таблица открыта поверх фото, не заменяем её DOM
         * фоновым ответом даже при отсутствии локальных правок.
         */
        if (revisionChanged && !dirty.value && !galleryTableOpen.value) {
            sheet.value = remote;
            conflict.value = false;
            notice.value = '';
        } else {
            sheet.value.gallery = remote.gallery;
            sheet.value.can_edit = remote.can_edit;
            sheet.value.can_generate = remote.can_generate;

            if (revisionChanged) {
                conflict.value = true;
                notice.value = '';
            }
        }

        if (!sheet.value.can_generate) act.value = false;

        reconcileCurrentPhoto();
    } catch (requestError) {
        if (
            !disposed
            && sequence === readSequence
            && !controller.signal.aborted
        ) {
            handleReadError(requestError);
        }
    } finally {
        if (!disposed && sequence === readSequence) {
            refreshing.value = false;
            readController = null;
        }
    }
}

function markDirty() {
    dirty.value = true;
    notice.value = '';
}

function add(photo) {
    if (!canEdit.value) return null;

    const row = {
        _key: key(),
        part_name: '',
        damage: '',
        repair_action: '',
        expert_opinion: '',
        photo_file_id: photo == null ? null : Number(photo),
    };

    sheet.value.rows.push(row);
    markDirty();

    return row;
}

function remove(index) {
    if (
        !canEdit.value
        || index < 0
        || index >= sheet.value.rows.length
    ) {
        return;
    }

    if (window.confirm('Удалить строку повреждения?')) {
        sheet.value.rows.splice(index, 1);
        markDirty();
    }
}

function move(index, delta) {
    if (!canEdit.value) return;

    const rows = sheet.value.rows;
    const target = index + delta;

    if (
        index < 0
        || index >= rows.length
        || target < 0
        || target >= rows.length
    ) {
        return;
    }

    [rows[index], rows[target]] = [rows[target], rows[index]];
    markDirty();
}

async function save() {
    if (!canEdit.value || !dirty.value || conflict.value) return;

    if (!sheet.value.title.trim() || !sheet.value.inspection_date) {
        error.value = 'Укажите название таблицы и дату осмотра.';
        return;
    }

    clearReadRequest();

    busy.value = true;
    error.value = '';
    notice.value = '';

    const source = sheet.value;
    const payload = {
        revision: source.revision,
        title: source.title.trim(),
        inspection_date: source.inspection_date,
        rows: source.rows.map(row => ({
            id: row.id || null,
            photo_file_id: row.photo_file_id,
            part_name: row.part_name,
            damage: row.damage,
            repair_action: row.repair_action,
            expert_opinion: row.expert_opinion,
        })),
    };

    try {
        const response = await axios.put(endpoint(), payload, {
            signal: mutationController.signal,
            timeout: 30000,
        });

        if (disposed) return;

        sheet.value = normalize(response.data?.data);
        dirty.value = false;
        conflict.value = false;
        notice.value = 'Таблица сохранена.';

        reconcileCurrentPhoto();
        emit('saved');
    } catch (requestError) {
        if (disposed || mutationController.signal.aborted) return;

        error.value = message(requestError);

        if (requestError.response?.status === 409) {
            conflict.value = true;
        }
    } finally {
        if (!disposed) busy.value = false;
    }
}

async function discard() {
    if (busy.value || loading.value) return;

    if (window.confirm(
        'Загрузить сохранённую версию таблицы? '
        + 'Ваши несохранённые изменения будут потеряны.'
    )) {
        await load();
    }
}

async function openGallery(id = null) {
    if (!sheet.value || !photos.value.length) return;

    previousGalleryFocus = document.activeElement;
    galleryTableOpen.value = false;

    const requestedId = Number(id);

    photoId.value = photos.value.some(photo => photo.id === requestedId)
        ? requestedId
        : photos.value[0].id;

    zoom.value = 1;
    mode.value = 'gallery';

    await nextTick();

    if (!disposed && active.value) galleryDialog.value?.focus();
}

function closeGallery() {
    galleryTableOpen.value = false;
    mode.value = 'table';

    if (previousGalleryFocus?.isConnected) {
        previousGalleryFocus.focus();
    }
}

function navigate(delta) {
    if (!photos.value.length) return;

    const index = photos.value.findIndex(photo => photo.id === photoId.value);
    const target = index < 0
        ? 0
        : (index + delta + photos.value.length) % photos.value.length;

    photoId.value = photos.value[target].id;
    zoom.value = 1;
}

async function showGalleryTable() {
    previousTableFocus = document.activeElement;
    galleryTableOpen.value = true;

    await nextTick();

    if (!disposed && active.value) tableDialog.value?.focus();
}

async function addFromGallery() {
    if (!current.value || !canEdit.value) return;

    const row = add(current.value.id);
    if (!row) return;

    await showGalleryTable();

    if (disposed || !active.value) return;

    const element = Array.from(
        tableDialog.value?.querySelectorAll('[data-local-key]') || []
    ).find(item => item.dataset.localKey === row._key);

    element?.scrollIntoView({
        block: 'nearest',
        inline: 'nearest',
    });

    element?.querySelector('textarea')?.focus();
}

async function closeGalleryTable() {
    galleryTableOpen.value = false;

    await nextTick();

    if (disposed || !active.value || mode.value !== 'gallery') return;

    if (previousTableFocus?.isConnected) {
        previousTableFocus.focus();
    } else {
        galleryDialog.value?.focus();
    }
}

function onTableBackdrop() {
    if (galleryTableOpen.value) void closeGalleryTable();
}

async function viewRowPhoto(id) {
    if (mode.value === 'gallery' && galleryTableOpen.value) {
        photoId.value = Number(id);
        zoom.value = 1;
        galleryTableOpen.value = false;

        await nextTick();

        if (active.value) galleryDialog.value?.focus();
    } else {
        await openGallery(id);
    }
}

function openOriginalGallery() {
    if (!sheet.value || busy.value) return;

    const payload = {
        documentId: sheet.value.gallery.id,
        fileId: current.value?.id ?? null,
        sheetId: sheet.value.id,
    };

    closeGallery();
    emit('open-gallery', payload);
}

function openAct() {
    if (
        !sheet.value?.can_generate
        || dirty.value
        || busy.value
        || loading.value
        || conflict.value
    ) {
        return;
    }

    act.value = true;
}

function trapFocus(event, container) {
    const elements = Array.from(
        container?.querySelectorAll(
            'button, input, textarea, select, [tabindex="0"]'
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
        container?.focus();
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

function tableKeyboard(event) {
    if (!galleryTableOpen.value) return;

    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        void closeGalleryTable();
    } else if (event.key === 'Tab') {
        trapFocus(event, tableDialog.value);
    }
}

function galleryKeyboard(event) {
    if (
        !active.value
        || mode.value !== 'gallery'
        || galleryTableOpen.value
    ) {
        return;
    }

    if (event.key === 'Tab') {
        trapFocus(event, galleryDialog.value);
        return;
    }

    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        closeGallery();
        return;
    }

    if (
        ['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target?.tagName)
        || event.target?.isContentEditable
    ) {
        return;
    }

    if (event.key === 'ArrowLeft') {
        event.preventDefault();
        navigate(-1);
    } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        navigate(1);
    }
}

function clearImage() {
    if (imageUrl.value) {
        URL.revokeObjectURL(imageUrl.value);
        imageUrl.value = '';
    }
}

watch(
    () => active.value && mode.value === 'gallery'
        ? current.value?.url
        : null,
    async url => {
        const sequence = ++imageSequence;

        imageController?.abort();
        clearImage();
        imageError.value = '';

        if (!url || disposed) return;

        const controller = new AbortController();
        imageController = controller;

        try {
            const blobUrl = await photoBlob(url, controller.signal);

            if (disposed || sequence !== imageSequence) {
                URL.revokeObjectURL(blobUrl);
                return;
            }

            imageUrl.value = blobUrl;
        } catch (requestError) {
            if (
                !disposed
                && sequence === imageSequence
                && !controller.signal.aborted
            ) {
                imageError.value = message(requestError);
            }
        }
    }
);

function photosChanged(event) {
    if (
        active.value
        && Number(event.detail?.applicationId) === Number(props.applicationId)
        && Number(event.detail?.documentId) === Number(sheet.value?.gallery.id)
    ) {
        void refreshPhotos();
    }
}

function beforeUnload(event) {
    if (dirty.value || busy.value) {
        event.preventDefault();
        event.returnValue = '';
    }
}

function stopPolling() {
    window.clearTimeout(timer);
    timer = null;
}

function startPolling() {
    stopPolling();

    if (disposed || !active.value) return;

    timer = window.setTimeout(async () => {
        timer = null;

        if (!document.hidden && active.value) {
            await refreshPhotos();
        }

        if (!disposed && active.value) startPolling();
    }, 15000);
}

onMounted(() => {
    window.addEventListener('mandarin:gallery-changed', photosChanged);
    window.addEventListener('beforeunload', beforeUnload);

    void load();
    startPolling();
});

onActivated(() => {
    if (active.value) return;

    active.value = true;

    if (sheet.value) {
        void refreshPhotos();
    } else {
        void load();
    }

    startPolling();
});

onDeactivated(() => {
    active.value = false;
    galleryTableOpen.value = false;
    mode.value = 'table';
    act.value = false;

    stopPolling();
    clearReadRequest();

    imageSequence += 1;
    imageController?.abort();
    clearImage();
});

onBeforeUnmount(() => {
    disposed = true;

    stopPolling();
    clearReadRequest();
    mutationController.abort();

    imageSequence += 1;
    imageController?.abort();
    clearImage();

    window.removeEventListener('mandarin:gallery-changed', photosChanged);
    window.removeEventListener('beforeunload', beforeUnload);
});

defineExpose({
    hasUnsavedChanges: () => dirty.value,
});
</script>

<style scoped>
.df-sheet,
.df-gallery,
.df-table-container,
.df-editor-placeholder {
    box-sizing: border-box;
    font-family: inherit;
}

.df-sheet {
    margin: 10px 0 16px;
    overflow: hidden;
    border: 1px solid #dbe4ee;
    border-radius: 9px;
    background: #fff;
    color: #334155;
    box-shadow: 0 2px 5px rgb(15 23 42 / 3%);
}

.df-sheet-header {
    padding: 10px 12px 0;
    border-top: 3px solid #f97316;
    border-bottom: 1px solid #e2e8f0;
    background: #f8fafc;
}

.df-heading {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 9px;
}

.df-heading-icon {
    display: grid;
    place-items: center;
    flex: 0 0 30px;
    height: 30px;
    border: 1px solid #fed7aa;
    border-radius: 7px;
    background: #fff7ed;
    color: #ea580c;
    font-size: 16px;
}

.df-heading-text {
    flex: 1;
    min-width: 180px;
}

.df-heading h3 {
    margin: 0;
    color: #1e293b;
    font-size: 12px;
    font-weight: 700;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.df-subtitle {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 12px;
    margin-top: 4px;
    color: #64748b;
    font-size: 10px;
}

.df-subtitle span {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    overflow-wrap: anywhere;
}

.df-badge {
    padding: 3px 7px;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    background: #fff;
    color: #64748b;
    font-size: 10px;
    white-space: nowrap;
}

.df-badge-warning {
    border-color: #fed7aa;
    background: #fff7ed;
    color: #c2410c;
}

.df-toolbar {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
    padding: 8px 0;
}

.df-view-switch {
    display: inline-flex;
    gap: 3px;
    padding: 2px;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    background: #eaf0f6;
}

.df-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 31px;
    padding: 6px 9px;
    border: 1px solid #cbd5e1;
    border-radius: 5px;
    background: #fff;
    color: #475569;
    font: inherit;
    font-size: 11px;
    font-weight: 600;
    line-height: 1.3;
    cursor: pointer;
}

.df-button:hover:not(:disabled) {
    border-color: #94a3b8;
    background: #f1f5f9;
}

.df-view-switch .df-button {
    min-height: 26px;
    border-color: transparent;
    background: transparent;
}

.df-view-switch .is-active {
    border-color: #dbe4ee;
    background: #fff;
    color: #c2410c;
    box-shadow: 0 1px 3px rgb(15 23 42 / 7%);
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

.df-button-act {
    margin-left: auto;
    border-color: #fed7aa;
    background: #fff7ed;
    color: #c2410c;
}

.df-button-act:hover:not(:disabled) {
    border-color: #fdba74;
    background: #ffedd5;
}

.df-meta {
    display: flex;
    align-items: flex-end;
    flex-wrap: wrap;
    gap: 10px;
    padding: 9px 12px;
    border-bottom: 1px solid #e2e8f0;
}

.df-field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin: 0;
    color: #64748b;
    font-size: 10px;
    font-weight: 600;
}

.df-title-field {
    flex: 1 1 240px;
}

.df-date-field {
    flex: 0 1 160px;
}

.df-field input,
.df-table select,
.df-table textarea {
    box-sizing: border-box;
    width: 100%;
    border: 1px solid #dbe4ee;
    border-radius: 4px;
    background: #fff;
    color: #334155;
    font: inherit;
    font-size: 11px;
    font-weight: 400;
}

.df-field input {
    min-height: 30px;
    padding: 5px 8px;
}

.df-photo-count {
    display: flex;
    align-items: center;
    gap: 7px;
    min-height: 30px;
    color: #94a3b8;
}

.df-photo-count>i {
    font-size: 22px;
}

.df-photo-count strong,
.df-photo-count small {
    display: block;
}

.df-photo-count strong {
    color: #475569;
    font-size: 13px;
    line-height: 1.2;
}

.df-photo-count small {
    font-size: 9px;
}

.df-table-container {
    min-width: 0;
    background: #fff;
    color: #334155;
    outline: none;
}

.df-scroll {
    max-height: 65vh;
    overflow: auto;
    scrollbar-width: thin;
}

.df-table {
    width: 100%;
    min-width: 850px;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 11px;
}

.df-table th,
.df-table td {
    border-right: 1px solid #e2e8f0;
    border-bottom: 1px solid #e2e8f0;
    vertical-align: top;
}

.df-table th {
    position: sticky;
    top: 0;
    z-index: 1;
    padding: 8px 6px;
    background: #eff6ff;
    color: #475569;
    font-size: 10px;
    font-weight: 600;
    text-align: left;
}

.df-table td {
    padding: 4px 5px;
}

.df-table th:nth-child(2) {
    width: 23%;
}

.df-table th:nth-child(3) {
    width: 25%;
}

.df-table th:nth-child(4) {
    width: 25%;
}

.df-table .df-number-column {
    width: 34px;
    text-align: center;
}

.df-table .df-photo-column {
    min-width: 180px;
}

.df-table .df-actions-column {
    width: 91px;
}

.df-table .df-row-number {
    padding-top: 12px;
    color: #94a3b8;
    text-align: center;
    font-variant-numeric: tabular-nums;
}

.df-table tr> :last-child {
    border-right: 0;
}

.df-table tbody tr:last-child td {
    border-bottom: 0;
}

.df-table tbody tr:hover {
    background: #fafcff;
}

.df-table textarea {
    display: block;
    height: 34px;
    min-height: 34px;
    padding: 6px 7px;
    line-height: 1.4;
    resize: vertical;
}

.df-table textarea:focus {
    min-height: 62px;
}

.df-table select {
    min-height: 30px;
    max-width: 230px;
    padding: 4px 6px;
    font-size: 10px;
}

.df-photo-link {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin-top: 3px;
    padding: 2px 0;
    border: 0;
    background: transparent;
    color: #0284c7;
    font-size: 10px;
    cursor: pointer;
}

.df-missing-photo {
    display: block;
    margin-top: 4px;
    color: #b45309;
    font-size: 10px;
}

.df-row-actions {
    display: flex;
    flex-wrap: nowrap;
    gap: 3px;
    padding-top: 1px;
}

.df-icon-button {
    display: inline-grid;
    place-items: center;
    flex: 0 0 25px;
    width: 25px;
    height: 27px;
    padding: 0;
    border: 1px solid #e2e8f0;
    border-radius: 4px;
    background: #fff;
    color: #64748b;
    font-size: 11px;
    cursor: pointer;
}

.df-icon-button:hover:not(:disabled) {
    background: #f1f5f9;
}

.df-icon-danger {
    color: #be123c;
}

.df-icon-danger:hover:not(:disabled) {
    border-color: #fecaca;
    background: #fff1f2;
}

.df-table .df-empty-cell {
    padding: 26px 20px;
    color: #94a3b8;
    text-align: center;
}

.df-empty-cell>i,
.df-empty-cell strong,
.df-empty-cell span {
    display: block;
}

.df-empty-cell>i {
    margin-bottom: 8px;
    color: #cbd5e1;
    font-size: 26px;
}

.df-empty-cell strong {
    margin-bottom: 6px;
    color: #64748b;
    font-size: 12px;
    font-weight: 500;
}

.df-empty-cell span {
    font-size: 11px;
}

.df-footer {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 6px;
    padding: 8px 12px;
    border-top: 1px solid #e2e8f0;
    background: #f8fafc;
}

.df-add-button {
    margin-right: auto;
}

.df-message {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin: 0;
    padding: 9px 12px;
    border-bottom: 1px solid;
    font-size: 11px;
    line-height: 1.6;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.df-message-error {
    border-color: #fecaca;
    background: #fef2f2;
    color: #b91c1c;
}

.df-message-warning {
    border-color: #fed7aa;
    background: #fff7ed;
    color: #9a3412;
}

.df-message-success {
    border-color: #bbf7d0;
    background: #f0fdf4;
    color: #166534;
}

/* Таблица поверх фотографии */
.df-table-overlay {
    position: fixed;
    inset: 0;
    z-index: 10600;
    display: grid;
    place-items: center;
    padding: 24px;
    background: rgb(2 6 23 / 65%);
}

.df-table-dialog {
    width: min(1450px, 100%);
    max-height: calc(100dvh - 48px);
    overflow: auto;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    box-shadow: 0 20px 80px rgb(0 0 0 / 35%);
}

.df-table-dialog-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    padding: 11px 14px;
    border-bottom: 1px solid #e2e8f0;
    background: #f8fafc;
}

.df-table-dialog-heading strong,
.df-table-dialog-heading small {
    display: block;
    overflow-wrap: anywhere;
}

.df-table-dialog-heading strong {
    font-size: 12px;
}

.df-table-dialog-heading small {
    margin-top: 4px;
    color: #64748b;
    font-size: 10px;
}

.df-table-dialog .df-scroll {
    max-height: 60dvh;
}

.df-table-dialog .df-footer {
    position: sticky;
    bottom: 0;
    z-index: 2;
}

/* Полноэкранная галерея */
.df-gallery {
    position: fixed;
    inset: 0;
    z-index: 10500;
    overflow: hidden;
    background: rgb(12 19 29 / 96%);
    color: #e2e8f0;
    backdrop-filter: blur(8px);
    outline: none;
}

.df-photo-stage {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: flex-start;
    justify-content: flex-start;
    box-sizing: border-box;
    overflow: auto;
    padding: 18px 78px 82px;
}

.df-photo-stage img:not(.is-zoomed) {
    flex-shrink: 0;
    width: auto;
    height: auto;
    max-width: 100%;
    max-height: 100%;
    margin: auto;
    object-fit: contain;
    box-shadow: 0 10px 40px rgb(0 0 0 / 20%);
}

.df-photo-stage img.is-zoomed {
    flex-shrink: 0;
    height: auto;
    margin: auto;
    object-fit: contain;
}

.df-photo-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: 12px;
    width: 100%;
    height: 100%;
    min-height: 160px;
    margin: auto;
    color: #94a3b8;
    font-size: 12px;
    text-align: center;
}

.df-photo-placeholder>i {
    font-size: 35px;
}

.df-floating-info {
    position: absolute;
    top: 16px;
    left: 16px;
    z-index: 2;
    box-sizing: border-box;
    max-width: min(440px, calc(100% - 100px));
    padding: 12px 14px;
    border: 1px solid rgb(148 163 184 / 13%);
    border-radius: 10px;
    background: rgb(15 23 36 / 86%);
    box-shadow: 0 5px 24px rgb(0 0 0 / 15%);
}

.df-floating-info>strong {
    display: block;
    color: #f1f5f9;
    font-size: 15px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.df-floating-info>small {
    display: block;
    margin-top: 5px;
    color: #cbd5e1;
    font-size: 11px;
}

.df-floating-info>small span {
    color: #fdba74;
}

.df-floating-actions {
    display: flex;
    gap: 7px;
    margin-top: 10px;
}

.df-glass-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
    width: 36px;
    height: 36px;
    padding: 0;
    border: 1px solid rgb(148 163 184 / 25%);
    border-radius: 7px;
    background: rgb(30 41 59 / 88%);
    color: #f1f5f9;
    font: inherit;
    font-size: 17px;
    cursor: pointer;
    box-shadow: 0 3px 12px rgb(0 0 0 / 12%);
}

.df-glass-button:hover:not(:disabled) {
    border-color: #94a3b8;
    background: #334155;
}

.df-glass-add {
    border-color: rgb(251 146 60 / 55%);
    color: #fdba74;
}

.df-glass-add:hover:not(:disabled) {
    border-color: #fb923c;
    background: #7c2d12;
}

.df-floating-close {
    position: absolute;
    top: 16px;
    right: 16px;
    z-index: 2;
}

.df-side-arrow {
    position: absolute;
    top: 50%;
    z-index: 2;
    width: 43px;
    height: 60px;
    transform: translateY(-50%);
    font-size: 24px;
}

.df-side-left {
    left: 15px;
}

.df-side-right {
    right: 15px;
}

.df-floating-zoom {
    position: absolute;
    bottom: calc(18px + env(safe-area-inset-bottom, 0px));
    left: 50%;
    z-index: 2;
    display: flex;
    align-items: center;
    gap: 5px;
    padding: 6px;
    border: 1px solid rgb(148 163 184 / 16%);
    border-radius: 10px;
    background: rgb(15 23 36 / 90%);
    transform: translateX(-50%);
}

.df-zoom-label {
    width: 68px;
    font-size: 12px;
    font-variant-numeric: tabular-nums;
}

.df-editor-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
    gap: 10px;
    margin: 12px 0;
    padding: 28px 16px;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    background: #fff;
    color: #64748b;
    font-size: 12px;
}

.df-sheet button:disabled,
.df-table-container button:disabled,
.df-gallery button:disabled {
    opacity: .45;
    cursor: not-allowed;
}

.df-field input:focus,
.df-table textarea:focus,
.df-table select:focus {
    border-color: #fb923c;
    outline: none;
    box-shadow: 0 0 0 2px rgb(251 146 60 / 13%);
}

.df-field input:disabled,
.df-table textarea:disabled,
.df-table select:disabled {
    background: #f8fafc;
    color: #64748b;
}

.df-sheet button:focus-visible,
.df-table-container button:focus-visible,
.df-gallery button:focus-visible {
    outline: 2px solid #fb923c;
    outline-offset: 2px;
}

@media (max-width: 700px) {
    .df-heading-text {
        min-width: 150px;
    }

    .df-toolbar>.df-button,
    .df-view-switch {
        flex: 1 1 auto;
    }

    .df-view-switch .df-button {
        flex: 1;
    }

    .df-button-act {
        flex-basis: 100% !important;
        margin-left: 0;
    }

    .df-title-field {
        flex-basis: 100%;
    }

    .df-date-field {
        flex: 1 1 150px;
    }

    .df-footer {
        padding: 9px;
    }

    .df-add-button {
        flex-basis: 100%;
        margin-right: 0;
    }

    .df-footer>.df-button:not(.df-add-button) {
        flex: 1;
    }

    .df-table-overlay {
        padding: 8px;
    }

    .df-table-dialog {
        max-height: calc(100dvh - 16px);
        border-radius: 8px;
    }

    .df-table-dialog-heading {
        padding: 10px;
    }

    .df-table-dialog .df-scroll {
        max-height: 60dvh;
    }

    .df-photo-stage {
        padding: 125px 8px 85px;
    }

    .df-floating-info {
        top: 9px;
        left: 9px;
        max-width: calc(100% - 65px);
        padding: 9px 11px;
    }

    .df-floating-info>strong {
        font-size: 12px;
    }

    .df-floating-info>small {
        font-size: 10px;
    }

    .df-floating-actions {
        gap: 6px;
        margin-top: 8px;
    }

    .df-floating-close {
        top: 9px;
        right: 9px;
    }

    .df-side-arrow {
        width: 34px;
        height: 50px;
        font-size: 20px;
    }

    .df-side-left {
        left: 8px;
    }

    .df-side-right {
        right: 8px;
    }
}

@media (pointer: coarse) {
    .df-button {
        min-height: 38px;
    }

    .df-glass-button {
        min-width: 40px;
        min-height: 40px;
    }

    .df-icon-button {
        flex-basis: 30px;
        width: 30px;
        height: 33px;
    }

    .df-table textarea {
        min-height: 38px;
        height: 38px;
        font-size: 12px;
    }

    .df-table select {
        min-height: 36px;
    }
}
</style>