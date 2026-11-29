<template>
    <Teleport to="body">
        <div v-if="opened" v-show="!minimized" class="upload-overlay" @click.self="minimize"
            @keydown.esc.stop.prevent="minimize">
            <section ref="dialog" class="upload-modal" role="dialog" aria-modal="true" aria-label="Загрузка файлов"
                tabindex="-1" @keydown.tab="trapFocus">
                <header class="upload-header">
                    <div>
                        <h3>Загрузка файлов</h3>
                        <div class="upload-subtitle">
                            {{ contextLabel }}
                        </div>
                    </div>

                    <div class="upload-window-actions">
                        <button type="button" class="window-action" title="Свернуть и продолжить работу"
                            aria-label="Свернуть окно загрузки" @click="minimize">
                            <i class="bi bi-dash-lg" aria-hidden="true"></i>
                        </button>

                        <button type="button" class="window-action window-action-close" title="Закрыть окно загрузки"
                            aria-label="Закрыть окно загрузки" @click="close">
                            ×
                        </button>
                    </div>
                </header>

                <div class="upload-body">
                    <template v-if="!prepared">
                        <template v-if="context.placement === 'typed'">
                            <label v-if="!context.documentId">
                                Тип документа *

                                <select v-model="context.documentTypeId" :disabled="!context.availableTypes.length">
                                    <option value="">
                                        {{
                                            context.availableTypes.length
                                                ? 'Выберите тип документа'
                                                : 'Нет доступных типов'
                                        }}
                                    </option>

                                    <option v-for="type in context.availableTypes" :key="type.id"
                                        :value="String(type.id)">
                                        {{ type.name }}
                                    </option>
                                </select>
                            </label>

                            <div v-if="!context.documentId && !context.availableTypes.length" class="upload-error"
                                role="alert">
                                Для этой категории нет типов, разрешённых для загрузки.
                                Проверьте справочник типов документов.
                            </div>
                            <label v-if="!context.documentId">
                                Название документа или комплекта

                                <input v-model="title" type="text" maxlength="255" placeholder="Необязательно" />
                            </label>

                            <label v-if="!context.documentId">
                                Дата документа

                                <input v-model="documentDate" type="date" />
                            </label>
                        </template>

                        <div class="file-selector">
                            <strong>Выберите файлы</strong>

                            <span>
                                Документы, фотографии или архивы.
                                Можно выбрать несколько файлов.
                            </span>

                            <input ref="fileInput" type="file" :multiple="isPhotoUpload" :accept="fileAccept"
                                :disabled="!hasValidUploadType || filesProcessing"
                                aria-label="Выберите файлы для загрузки" @change="selectFiles" />
                        </div>
                        <div v-if="filesProcessing" class="selection-info" role="status">
                            Подготовка фотографий:
                            {{ filesProcessedCount }} / {{ filesProcessingTotal }}.
                            Уменьшаем размер перед отправкой…
                        </div>

                        <div v-if="selectedFiles.length" class="selection-info">
                            Выбрано: {{ selectedFiles.length }} ·
                            {{ bytes(selectedBytes) }}
                        </div>

                        <p class="upload-note">
                            {{ placementNote }}
                        </p>
                    </template>

                    <template v-else>
                        <div class="overall-heading">
                            <strong>
                                Исходников принято:
                                {{ acceptedCount }} / {{ rows.length }}
                            </strong>

                            <span>{{ percent }}%</span>
                        </div>

                        <progress :value="sentBytes" :max="totalBytes || 1"
                            aria-label="Прогресс передачи файлов"></progress>

                        <div class="progress-note">
                            {{ bytes(sentBytes) }} / {{ bytes(totalBytes) }}
                            <span v-if="registering">
                                · Регистрация пакета…
                            </span>
                        </div>

                        <div class="file-list">
                            <div v-for="row in rows" :key="row.key" class="file-row">
                                <div class="file-info">
                                    <strong :title="row.name">
                                        {{ row.name }}
                                    </strong>

                                    <small>
                                        {{ bytes(row.size) }} ·
                                        {{ statusLabel(row.status) }}
                                    </small>

                                    <span v-if="row.error" class="file-error">
                                        {{ row.error }}
                                    </span>
                                </div>

                                <span class="file-percent" :class="{
                                    accepted: row.status === 'uploaded',
                                    failed: row.status === 'failed'
                                }">
                                    {{
                                        row.status === 'uploaded'
                                            ? '✓'
                                            : filePercent(row) + '%'
                                    }}
                                </span>
                            </div>
                        </div>

                        <section v-if="serverStatus" class="server-processing-status" :class="{
                            'server-processing-success':
                                serverStatus.final && !serverStatus.has_errors,
                            'server-processing-warning':
                                serverStatus.has_errors
                                || serverStatus.status === 'monitoring_error'
                        }" aria-live="polite" aria-atomic="true">
                            <strong>{{ serverHeading }}</strong>

                            <progress v-if="monitoring && !serverStatus.final"
                                aria-label="Выполняется серверная обработка"></progress>

                            <p>{{ serverStatus.message }}</p>

                            <div class="server-status-details">
                                <span v-if="serverStatus.total_count !== undefined">
                                    Опубликовано:
                                    {{ serverStatus.published_count ?? 0 }}
                                    / {{ serverStatus.total_count }}
                                </span>

                                <span v-if="serverStatus.archive_count">
                                    Архивов обработано:
                                    {{ serverStatus.archive_ready_count ?? 0 }}
                                    / {{ serverStatus.archive_count }}
                                </span>

                                <span v-if="
                                    serverStatus.upload_failed_count
                                    || serverStatus.archive_failed_count
                                ">
                                    Ошибок:
                                    {{
                                        (serverStatus.upload_failed_count || 0)
                                        + (serverStatus.archive_failed_count || 0)
                                    }}
                                </span>
                            </div>

                            <button v-if="serverStatus.status === 'monitoring_error'" type="button"
                                class="secondary-button server-retry" @click="monitorServerProcessing(batch.id)">
                                Проверить обработку
                            </button>
                        </section>

                        <p v-else class="upload-note">
                            100% передачи не означает готовность документа.
                            После передачи проверим результат серверной обработки.
                        </p>
                    </template>

                    <div v-if="localError || error" class="upload-error" role="alert">
                        {{ localError || error }}
                    </div>
                </div>

                <footer class="upload-footer">
                    <button v-if="prepared && !running && !awaitingServer" type="button" class="secondary-button"
                        @click="changeFiles">
                        {{ allAccepted ? 'Новая загрузка' : 'Изменить файлы' }}
                    </button>
                    <button type="button" class="secondary-button" @click="close">
                        {{ allAccepted ? 'Закрыть' : 'Закрыть окно' }}
                    </button>

                    <button v-if="running" type="button" class="secondary-button" @click="pause">
                        Остановить
                    </button>

                    <button v-else-if="!allAccepted && !awaitingServer" type="button" class="primary-button" :disabled="filesProcessing
                        || (!prepared
                            && (
                                !selectedFiles.length
                                || !hasValidUploadType
                            ))
                        " @click="startUpload">
                        {{
                            prepared
                                ? (failedCount ? 'Повторить ошибки' : 'Продолжить')
                                : 'Начать загрузку'
                        }}
                    </button>
                </footer>
            </section>
        </div>
        <aside v-if="opened && minimized" class="upload-dock" aria-label="Свёрнутая загрузка файлов">
            <button ref="dockRestoreButton" type="button" class="upload-dock-restore" title="Развернуть загрузчик"
                @click="restore">
                <div class="upload-dock-heading">
                    <span class="upload-dock-title">
                        <i class="bi bi-cloud-upload" aria-hidden="true"></i>

                        {{ dockHeading }}
                    </span>

                    <i class="bi bi-chevron-up" aria-hidden="true"></i>
                </div>

                <div class="upload-dock-context">
                    {{ contextLabel }}
                </div>

                <template v-if="prepared">
                    <progress :value="sentBytes" :max="totalBytes || 1"
                        aria-label="Прогресс передачи файлов"></progress>

                    <div class="upload-dock-meta">
                        <span>
                            Принято: {{ acceptedCount }} / {{ rows.length }}
                        </span>

                        <span>{{ percent }}%</span>
                    </div>
                    <div v-if="serverStatus" class="upload-dock-server-status" aria-live="polite">
                        {{ serverStatus.message }}
                    </div>

                </template>

                <div v-if="localError || error || failedCount" class="upload-dock-error">
                    Есть ошибки — откройте окно загрузки
                </div>
            </button>

            <button type="button" class="upload-dock-close" title="Закрыть окно загрузки"
                aria-label="Закрыть окно загрузки" @click="close">
                ×
            </button>
        </aside>
    </Teleport>
</template>

<script setup>
import {
    computed,
    nextTick,
    onBeforeUnmount,
    reactive,
    ref,
    watch,
} from 'vue';

import {
    getDocumentBatchStatus,
} from '../services/uploadDocumentFile';

import { useDocumentUpload } from '../composables/useDocumentUpload';
import { optimizeUploadPhoto }
    from '../services/optimizeUploadPhoto';

const emit = defineEmits([
    'sources-uploaded',
    'processing-finished',
]);

const opened = ref(false);
const minimized = ref(false);
const dockRestoreButton = ref(null);
const dialog = ref(null);

const selectedFiles = ref([]);
const title = ref('');
const documentDate = ref('');
const localError = ref('');
const filesProcessing = ref(false);
const filesProcessedCount = ref(0);
const filesProcessingTotal = ref(0);

const serverStatus = ref(null);
const monitoring = ref(false);

let monitorController = null;
let disposed = false;

/*
 * Пока сервер не подтвердил итог, не заменяем текущий
 * пакет новым. При ошибке связи разрешаем повторить опрос.
 */
const awaitingServer = computed(() => {
    return serverStatus.value !== null
        && serverStatus.value.final !== true;
});

const serverHeading = computed(() => {
    const status = serverStatus.value;

    if (!status) return '';

    if (status.status === 'monitoring_error') {
        return 'Не удалось проверить обработку';
    }

    if (status.final === true) {
        return status.has_errors
            ? 'Обработка завершена с ошибками'
            : 'Обработка завершена';
    }

    return 'Обработка на сервере';
});

const dockHeading = computed(() => {
    if (filesProcessing.value) {
        return 'Подготовка фотографий';
    }

    if (serverStatus.value) {
        return serverHeading.value;
    }

    if (running.value) return 'Загрузка файлов';
    if (allAccepted.value) return 'Исходники приняты';
    if (!prepared.value) return 'Выбор файлов';

    return 'Загрузка приостановлена';
});

let fileSelectionRevision = 0;
const hasValidUploadType = computed(() => {
    if (context.placement === 'unassigned') {
        return true;
    }

    /*
     * Добавление в существующий комплект.
     * Сервер обязан проверить принадлежность комплекта делу
     * и соответствие переданного типа.
     */
    if (context.documentId) {
        const id = Number(context.documentTypeId);

        return Number.isSafeInteger(id) && id > 0;
    }

    // Для нового документа тип выбирается из списка.
    return Boolean(selectedType.value);
});

const context = reactive({
    applicationId: null,
    placement: 'unassigned',

    documentTypeId: '',
    documentId: null,

    categoryLabel: '',
    typeLabel: '',
    isPhoto: false,

    availableTypes: [],
});

const selectedType = computed(() => {
    return context.availableTypes.find(type => {
        return String(type.id)
            === String(context.documentTypeId);
    }) || null;
});

function wait(milliseconds, signal) {
    return new Promise((resolve, reject) => {
        if (signal?.aborted) {
            reject(new DOMException('Отменено', 'AbortError'));
            return;
        }

        const timer = window.setTimeout(() => {
            signal?.removeEventListener('abort', onAbort);
            resolve();
        }, milliseconds);

        function onAbort() {
            window.clearTimeout(timer);
            signal?.removeEventListener('abort', onAbort);
            reject(new DOMException('Отменено', 'AbortError'));
        }

        signal?.addEventListener('abort', onAbort, {
            once: true,
        });
    });
}

function stopMonitoring() {
    monitorController?.abort();
    monitorController = null;
    monitoring.value = false;
}

async function monitorServerProcessing(batchId) {
    stopMonitoring();

    const applicationId = Number(context.applicationId);
    const currentBatchId = Number(batchId);

    if (
        !Number.isSafeInteger(applicationId)
        || applicationId <= 0
        || !Number.isSafeInteger(currentBatchId)
        || currentBatchId <= 0
    ) {
        localError.value = 'Не определён пакет обработки.';
        return;
    }

    const controller = new AbortController();

    monitorController = controller;
    monitoring.value = true;

    serverStatus.value = {
        status: 'processing',
        phase: 'publishing',
        message: 'Файлы переданы. Проверяем обработку на сервере.',
        final: false,
        has_errors: false,
    };

    let consecutiveErrors = 0;

    const isCurrent = () => {
        return !disposed
            && !controller.signal.aborted
            && monitorController === controller;
    };

    try {
        while (isCurrent()) {
            let status;

            try {
                status = await getDocumentBatchStatus({
                    applicationId,
                    batchId: currentBatchId,
                    signal: controller.signal,
                });

                if (!isCurrent()) return;

                if (
                    !status
                    || Number(status.batch_id) !== currentBatchId
                    || typeof status.final !== 'boolean'
                    || typeof status.has_errors !== 'boolean'
                ) {
                    throw new Error(
                        'Сервер вернул некорректное состояние пакета.'
                    );
                }

                consecutiveErrors = 0;
            } catch (requestError) {
                if (!isCurrent()) return;

                consecutiveErrors += 1;

                const httpStatus = requestError.response?.status;

                /*
                 * Кратковременный обрыв связи не прекращает
                 * мониторинг сразу. Ошибки доступа не повторяем.
                 */
                const canRetry = (
                    !httpStatus
                    || httpStatus === 429
                    || httpStatus >= 500
                ) && consecutiveErrors <= 3;

                if (canRetry) {
                    serverStatus.value = {
                        ...serverStatus.value,
                        status: 'processing',
                        final: false,
                        message:
                            'Связь с сервером прервана. '
                            + 'Повторяем проверку…',
                    };

                    await wait(
                        3000 * consecutiveErrors,
                        controller.signal
                    );

                    continue;
                }

                serverStatus.value = {
                    ...serverStatus.value,
                    status: 'monitoring_error',
                    final: false,
                    message: requestError.response?.data?.message
                        || 'Не удалось получить состояние обработки. '
                        + 'Серверная задача не отменена. '
                        + 'Нажмите «Проверить обработку».',
                };

                return;
            }

            serverStatus.value = status;

            if (status.final === true) {
                emit('processing-finished', {
                    applicationId,
                    batchId: currentBatchId,
                    status: status.status,
                    hasErrors: status.has_errors,
                });

                return;
            }

            await wait(
                status.phase === 'archive_import'
                    ? 2500
                    : 1500,
                controller.signal
            );
        }
    } catch (monitorError) {
        if (!isCurrent()) return;

        serverStatus.value = {
            ...serverStatus.value,
            status: 'monitoring_error',
            final: false,
            message:
                'Проверка состояния прервана. '
                + 'Нажмите «Проверить обработку».',
        };
    } finally {
        if (monitorController === controller) {
            monitorController = null;
            monitoring.value = false;
        }
    }
}

const isPhotoUpload = computed(() => {
    if (selectedType.value) {
        return [true, 1, '1'].includes(
            selectedType.value.is_photo
        );
    }

    return context.isPhoto === true;
});

let previousFocus = null;
let notifiedBatchId = null;

const {
    rows,
    batch,
    prepared,

    running,
    registering,
    error,

    totalBytes,
    sentBytes,
    percent,
    acceptedCount,
    failedCount,
    allAccepted,

    prepare,
    start,
    pause,
    reset,
} = useDocumentUpload();

const selectedBytes = computed(() => {
    return selectedFiles.value.reduce(
        (sum, file) => sum + file.size,
        0
    );
});

const fileInput = ref(null);

const photoExtensions = [
    'jpg',
    'jpeg',
    'png',
    'webp',
    'heic',
    'heif',
    'avif',
    'tif',
    'tiff',
];

const archiveExtensions = ['zip', 'rar', '7z', 'tar'];

const fileAccept = computed(() => {
    if (!isPhotoUpload.value) return '';

    /*
     * В существующую галерею — только фотографии.
     * Новый документ фотокатегории — изображения,
     * один PDF либо один архив.
     */
    const extensions = context.documentId
        ? photoExtensions
        : [
            ...photoExtensions,
            ...archiveExtensions,
            'pdf',
        ];

    return extensions
        .map(extension => `.${extension}`)
        .join(',');
});

const contextLabel = computed(() => {
    if (context.placement === 'unassigned') {
        return 'Нераспределённые документы';
    }

    return [
        context.categoryLabel,
        selectedType.value?.name || context.typeLabel,
    ].filter(Boolean).join(' · ');
});

const placementNote = computed(() => {
    if (context.placement === 'unassigned') {
        return (
            'Каждый исходный файл предназначен для отдельного '
            + 'нераспределённого документа.'
        );
    }

    if (isPhotoUpload.value) {
        return context.documentId
            ? 'Добавление фотографий в выбранный комплект.'
            : 'Выберите несколько изображений, один PDF или один архив. '
            + 'PDF сохранится обычным документом, архив откроется как каталог.';
    }

    return 'Один файл — один документ. Название можно изменить.';
});
function clearSelection() {
    stopMonitoring();
    serverStatus.value = null;
    fileSelectionRevision += 1;

    filesProcessing.value = false;
    filesProcessedCount.value = 0;
    filesProcessingTotal.value = 0;
    reset();

    selectedFiles.value = [];
    localError.value = '';
    notifiedBatchId = null;

    if (fileInput.value) {
        fileInput.value.value = '';
    }
}

async function changeFiles() {
    if (
        running.value
        || filesProcessing.value
        || awaitingServer.value
    ) {
        return;
    }

    /*
     * При ошибке регистрации batch может быть ещё null.
     * Если запрос завершился сетевой ошибкой, сервер мог
     * успеть создать пакет — сброс не удаляет его автоматически.
     */
    if (
        prepared.value
        && !allAccepted.value
        && !window.confirm(
            'Сбросить текущий выбор и выбрать другие файлы? '
            + 'Уже принятые сервером части не будут удалены. '
            + 'Для продолжения прежней загрузки нажмите «Отмена».'
        )
    ) {
        return;
    }

    clearSelection();

    await nextTick();

    focusUploadField();
}

async function selectFiles(event) {
    const selectionRevision = ++fileSelectionRevision;
    const files = Array.from(event.target.files || []);

    selectedFiles.value = [];
    localError.value = '';

    function reject(message) {
        localError.value = message;
        event.target.value = '';
    }

    if (!isPhotoUpload.value && files.length > 1) {
        reject('Документы загружаются по одному файлу.');
        return;
    }

    if (isPhotoUpload.value) {
        const extensionOf = file => {
            return file.name
                .split('.')
                .pop()
                ?.toLowerCase() || '';
        };

        const standaloneExtensions = [
            ...archiveExtensions,
            'pdf',
        ];

        const allowed = context.documentId
            ? photoExtensions
            : [
                ...photoExtensions,
                ...standaloneExtensions,
            ];

        const invalid = files.find(file => {
            return !allowed.includes(extensionOf(file));
        });

        if (invalid) {
            reject(
                (
                    context.documentId
                        ? 'В существующую галерею добавляются только изображения. '
                        : 'Выберите изображения, один PDF или один архив. '
                )
                + `Не подходит: ${invalid.name}`
            );

            return;
        }

        const hasStandaloneFile = files.some(file => {
            return standaloneExtensions.includes(
                extensionOf(file)
            );
        });

        if (hasStandaloneFile && files.length !== 1) {
            reject(
                'PDF и архив загружаются по одному, '
                + 'отдельно от фотографий.'
            );

            return;
        }
    }

    filesProcessing.value = true;
    filesProcessedCount.value = 0;
    filesProcessingTotal.value = files.length;

    const optimizedFiles = [];

    try {
        for (const file of files) {
            if (selectionRevision !== fileSelectionRevision) return;

            const optimized = await optimizeUploadPhoto(file);

            if (selectionRevision !== fileSelectionRevision) return;

            optimizedFiles.push(optimized);
            filesProcessedCount.value += 1;

            /*
             * Даём браузеру обновить интерфейс
             * между обработкой фотографий.
             */
            await new Promise(resolve => {
                window.setTimeout(resolve, 0);
            });
        }

        selectedFiles.value = optimizedFiles;
    } finally {
        if (selectionRevision === fileSelectionRevision) {
            filesProcessing.value = false;
        }
    }
}

async function open(parameters) {
    /*
     * Не переключаем контекст во время активной отправки.
     */
    if (
        running.value
        || filesProcessing.value
        || awaitingServer.value
    ) {
        opened.value = true;
        minimized.value = false;

        await nextTick();
        dialog.value?.focus({ preventScroll: true });

        return;
    }

    if (
        prepared.value
        && !allAccepted.value
        && !window.confirm(
            'Есть незавершённая загрузка. '
            + 'Начать новую вместо неё? '
            + 'Уже принятые части останутся на сервере. '
            + '«Отмена» — вернуться к прежней загрузке.'
        )
    ) {
        opened.value = true;
        minimized.value = false;
        await nextTick();
        dialog.value?.focus();

        return;
    }

    clearSelection();

    title.value = parameters.title || '';
    documentDate.value = parameters.documentDate || todayLocal();

    Object.assign(context, {
        applicationId: parameters.applicationId,
        placement: parameters.placement || 'unassigned',

        documentTypeId: parameters.documentTypeId
            ? String(parameters.documentTypeId)
            : '',

        documentId: parameters.documentId || null,

        categoryLabel: parameters.categoryLabel || '',
        typeLabel: parameters.typeLabel || '',
        isPhoto: parameters.isPhoto === true,

        availableTypes: Array.isArray(parameters.availableTypes)
            ? parameters.availableTypes
            : [],
    });

    previousFocus = document.activeElement;
    opened.value = true;
    minimized.value = false;
    await nextTick();

    if (
        context.placement === 'typed'
        && !title.value.trim()
    ) {
        title.value = suggestedTitle.value;
    }

    focusUploadField();
}

async function startUpload() {
    if (
        running.value
        || filesProcessing.value
        || awaitingServer.value
    ) {
        return;
    }

    localError.value = '';

    try {
        if (!prepared.value) {
            if (!hasValidUploadType.value) {
                localError.value = context.documentId
                    ? 'Не определён тип выбранного комплекта.'
                    : 'Выберите тип документа.';

                return;
            }

            if (!selectedFiles.value.length) {
                localError.value = 'Выберите файлы для загрузки.';
                return;
            }

            prepare(selectedFiles.value, {
                ...context,

                documentTypeId: context.documentId
                    ? Number(context.documentTypeId)
                    : selectedType.value?.id,

                title: title.value,
                documentDate: documentDate.value,
            });
        }

        const selectionRevision = fileSelectionRevision;
        const applicationId = Number(context.applicationId);

        await start();

        if (
            disposed
            || selectionRevision !== fileSelectionRevision
            || !allAccepted.value
            || !batch.value?.id
        ) {
            return;
        }

        const batchId = Number(batch.value.id);

        if (notifiedBatchId !== batchId) {
            notifiedBatchId = batchId;

            emit('sources-uploaded', {
                batchId,
                applicationId,
            });
        }

        /*
         * Передача закончилась, но сервер ещё может
         * публиковать документы и импортировать архивы.
         */
        void monitorServerProcessing(batchId);
    } catch (uploadError) {
        if (disposed) return;

        localError.value = uploadError.message
            || 'Не удалось начать загрузку.';
    }
}

function close() {
    if (awaitingServer.value) {
        void minimize();
        return;
    }
    if (
        running.value
        && !window.confirm(
            'Остановить передачу и закрыть окно? '
            + 'Принятые части останутся на сервере.'
        )
    ) {
        return;
    }

    pause();
    opened.value = false;
    minimized.value = false;
    if (
        previousFocus instanceof HTMLElement
        && previousFocus.isConnected
    ) {
        previousFocus.focus();
    }
}

function bytes(value) {
    const amount = Number(value) || 0;

    if (amount < 1024) return `${amount} Б`;

    const units = ['КиБ', 'МиБ', 'ГиБ', 'ТиБ'];
    const index = Math.min(
        Math.floor(Math.log(amount) / Math.log(1024)) - 1,
        units.length - 1
    );

    return (
        (amount / 1024 ** (index + 1)).toLocaleString('ru-RU', {
            maximumFractionDigits: 1,
        })
        + ' '
        + units[index]
    );
}

function filePercent(row) {
    return row.size > 0
        ? Math.min(
            100,
            Math.floor(row.sentBytes / row.size * 100)
        )
        : 0;
}

function statusLabel(status) {
    return {
        pending: 'В очереди',
        uploading: 'Передача',
        assembling: 'Сборка на сервере',
        uploaded: 'Исходник принят',
        paused: 'Остановлено',
        failed: 'Ошибка',
    }[status] || status;
}

function trapFocus(event) {
    const elements = Array.from(
        dialog.value?.querySelectorAll(
            'button:not(:disabled), input:not(:disabled), select:not(:disabled)'
        ) || []
    ).filter(element => element.getClientRects().length > 0);

    if (!elements.length) {
        event.preventDefault();
        dialog.value?.focus();
        return;
    }

    const first = elements[0];
    const last = elements[elements.length - 1];
    const active = document.activeElement;

    if (
        active === dialog.value
        || !dialog.value?.contains(active)
    ) {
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

onBeforeUnmount(() => {
    disposed = true;
    fileSelectionRevision += 1;

    stopMonitoring();

    if (
        opened.value
        && previousFocus instanceof HTMLElement
        && previousFocus.isConnected
    ) {
        previousFocus.focus();
    }
});

function focusUploadField() {
    if (
        context.placement === 'typed'
        && !context.documentId
        && !selectedType.value
    ) {
        dialog.value?.querySelector('select')?.focus();
    } else {
        fileInput.value?.focus();
    }
}

watch(
    () => context.documentTypeId,
    () => {
        if (prepared.value) return;

        fileSelectionRevision += 1;

        filesProcessing.value = false;
        filesProcessedCount.value = 0;
        filesProcessingTotal.value = 0;

        selectedFiles.value = [];
        localError.value = '';

        if (fileInput.value) {
            fileInput.value.value = '';
        }
    }
);
function todayLocal() {
    const date = new Date();

    return [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0'),
    ].join('-');
}

const suggestedTitle = computed(() => {
    const name = selectedType.value?.name || context.typeLabel;

    if (!name) return '';

    const date = documentDate.value || todayLocal();
    const match = date.match(/^(\d{4})-(\d{2})-(\d{2})$/);

    return match
        ? `${name} · ${match[3]}.${match[2]}.${match[1]}`
        : name;
});

watch(suggestedTitle, (next, previous) => {
    if (
        prepared.value
        || context.documentId
        || context.placement !== 'typed'
    ) {
        return;
    }

    if (!title.value.trim() || title.value === previous) {
        title.value = next;
    }
});

async function minimize() {
    if (!opened.value) return;

    /*
     * Не вызываем pause() и не отменяем запросы.
     * Только скрываем большое окно.
     */
    minimized.value = true;

    await nextTick();

    dockRestoreButton.value?.focus({
        preventScroll: true,
    });
}

async function restore() {
    if (!opened.value) return;

    minimized.value = false;

    await nextTick();

    dialog.value?.focus({
        preventScroll: true,
    });
}
defineExpose({ open });
</script>

<style scoped>
.upload-overlay {
    position: fixed;
    inset: 0;
    z-index: 12000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 14px;
    background: rgb(15 23 42 / 48%);
}

.upload-modal {
    display: flex;
    flex-direction: column;
    width: 660px;
    max-width: 100%;
    max-height: calc(100dvh - 28px);
    overflow: hidden;
    border-radius: 10px;
    background: #ffffff;
    box-shadow: 0 20px 60px rgb(15 23 42 / 25%);
    outline: none;
}

.upload-header,
.upload-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 16px;
    background: #f8fafc;
}

.upload-header {
    border-bottom: 1px solid #e2e8f0;
}

.upload-header h3 {
    margin: 0;
    color: #0f172a;
    font-size: 15px;
}

.upload-subtitle {
    margin-top: 3px;
    color: #64748b;
    font-size: 12px;
}

.close-button {
    border: 0;
    background: transparent;
    color: #64748b;
    font-size: 25px;
    cursor: pointer;
}

.upload-body {
    padding: 16px;
    overflow-y: auto;
}

.upload-body label {
    display: flex;
    flex-direction: column;
    gap: 5px;
    margin-bottom: 12px;
    color: #475569;
    font-size: 12px;
}

.upload-body input[type="text"],
.upload-body input[type="date"] {
    padding: 8px 10px;
    border: 1px solid #cbd5e1;
    border-radius: 5px;
    font: inherit;
}

.file-selector {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 20px;
    border: 1px dashed #7dd3fc;
    border-radius: 7px;
    background: #f0f9ff;
    font-size: 13px;
}

.file-selector span,
.selection-info,
.progress-note {
    color: #64748b;
    font-size: 12px;
}

.file-selector input {
    max-width: 100%;
}

.selection-info {
    margin-top: 10px;
}

.upload-note {
    margin: 12px 0 0;
    color: #64748b;
    font-size: 12px;
    line-height: 1.5;
}

.overall-heading {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 9px;
    font-size: 13px;
}

progress {
    display: block;
    width: 100%;
    height: 10px;
    accent-color: #0284c7;
}

.progress-note {
    margin-top: 6px;
}

.file-list {
    max-height: 340px;
    margin-top: 14px;
    overflow-y: auto;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
}

.file-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 9px 11px;
    border-bottom: 1px solid #e2e8f0;
}

.file-row:last-child {
    border-bottom: 0;
}

.file-info {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}

.file-info strong {
    overflow: hidden;
    color: #334155;
    font-size: 12px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.file-info small {
    color: #64748b;
    font-size: 11px;
}

.file-percent {
    flex-shrink: 0;
    color: #0284c7;
    font-size: 12px;
    font-variant-numeric: tabular-nums;
}

.accepted {
    color: #15803d;
}

.failed,
.file-error {
    color: #b91c1c;
}

.file-error {
    font-size: 11px;
    overflow-wrap: anywhere;
}

.upload-success,
.upload-error {
    margin-top: 12px;
    padding: 10px 12px;
    border-radius: 6px;
    font-size: 12px;
    line-height: 1.5;
}

.upload-success {
    background: #f0fdf4;
    color: #166534;
}

.upload-error {
    background: #fef2f2;
    color: #b91c1c;
}

.upload-footer {
    justify-content: flex-end;
    flex-wrap: wrap;
    border-top: 1px solid #e2e8f0;
}

.upload-footer button {
    min-height: 36px;
    padding: 7px 12px;
    border-radius: 5px;
    font-size: 12px;
    cursor: pointer;
}

.primary-button {
    border: 1px solid #0284c7;
    background: #0284c7;
    color: #ffffff;
}

.secondary-button {
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #475569;
}

button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

button:focus-visible,
input:focus-visible {
    outline: 2px solid #38bdf8;
    outline-offset: 2px;
}

@media (max-width: 575px) {

    .upload-header,
    .upload-body,
    .upload-footer {
        padding: 12px;
    }

    .file-selector {
        padding: 14px;
    }

    .upload-footer button {
        min-height: 42px;
    }
}

.upload-body select {
    width: 100%;
    min-height: 38px;
    padding: 8px 10px;
    border: 1px solid #cbd5e1;
    border-radius: 5px;
    background: #ffffff;
    color: #334155;
    font: inherit;
}

.upload-body select:focus-visible {
    outline: 2px solid #38bdf8;
    outline-offset: 2px;
}

.upload-body select:disabled {
    background: #f8fafc;
    color: #94a3b8;
}

.upload-window-actions {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    gap: 4px;
}

.window-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;

    width: 32px;
    height: 32px;
    padding: 0;

    border: 1px solid #cbd5e1;
    border-radius: 5px;
    background: #ffffff;
    color: #475569;
    font-size: 16px;
    cursor: pointer;
}

.window-action:hover {
    background: #eff6ff;
    color: #0284c7;
}

.window-action-close {
    font-size: 24px;
}

.window-action-close:hover {
    background: #fef2f2;
    color: #dc2626;
}

/*
 * Панель загрузки находится выше панели
 * свёрнутого просмотрщика документов.
 */
.upload-dock {
    position: fixed;
    right: 12px;

    bottom: calc(var(--document-viewer-bottom-offset, 0px) + env(safe-area-inset-bottom, 0px) + 84px);

    z-index: 11910;

    display: flex;
    align-items: stretch;

    width: 340px;
    max-width: calc(100vw - 24px);

    overflow: hidden;
    border: 1px solid #bae6fd;
    border-top: 3px solid #0284c7;
    border-radius: 8px;

    background: #ffffff;
    box-shadow: 0 6px 24px rgb(15 23 42 / 20%);
}

.upload-dock-restore {
    display: block;
    flex: 1;
    min-width: 0;
    padding: 9px 11px;

    border: 0;
    background: transparent;
    color: #334155;
    text-align: left;
    cursor: pointer;
}

.upload-dock-restore:hover {
    background: #f0f9ff;
}

.upload-dock-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    font-size: 12px;
}

.upload-dock-title {
    display: flex;
    align-items: center;
    gap: 7px;
    font-weight: 700;
}

.upload-dock-title>i {
    color: #0284c7;
    font-size: 18px;
}

.upload-dock-context {
    margin-top: 4px;
    overflow: hidden;
    color: #64748b;
    font-size: 10px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.upload-dock progress {
    width: 100%;
    height: 7px;
    margin-top: 8px;
    accent-color: #0284c7;
}

.upload-dock-meta {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    margin-top: 4px;
    color: #64748b;
    font-size: 10px;
    font-variant-numeric: tabular-nums;
}

.upload-dock-error {
    margin-top: 5px;
    color: #b91c1c;
    font-size: 10px;
}

.upload-dock-close {
    flex: 0 0 36px;
    padding: 0;

    border: 0;
    border-left: 1px solid #e2e8f0;
    background: #ffffff;
    color: #64748b;
    font-size: 24px;
    cursor: pointer;
}

.upload-dock-close:hover {
    background: #fef2f2;
    color: #dc2626;
}

.upload-dock button:focus-visible,
.window-action:focus-visible {
    outline: 2px solid #0284c7;
    outline-offset: -3px;
}

@media (pointer: coarse) {
    .window-action {
        width: 40px;
        height: 40px;
    }

    .upload-dock-close {
        flex-basis: 44px;
    }
}

/* Загрузчик всегда выше просмотрщика и галереи. */
.upload-overlay {
    z-index: 12200;
}

.server-processing-status {
    margin-top: 12px;
    padding: 11px 12px;
    border: 1px solid #bae6fd;
    border-radius: 7px;
    background: #f0f9ff;
    color: #075985;
    font-size: 12px;
}

.server-processing-status>progress {
    margin-top: 9px;
}

.server-processing-status>p {
    margin: 7px 0 0;
    font-size: 11px;
    line-height: 1.5;
}

.server-processing-success {
    border-color: #bbf7d0;
    background: #f0fdf4;
    color: #166534;
}

.server-processing-warning {
    border-color: #fed7aa;
    background: #fff7ed;
    color: #9a3412;
}

.server-status-details {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 12px;
    margin-top: 7px;
    font-size: 10px;
}

.server-retry {
    margin-top: 10px;
    padding: 6px 9px;
    border-radius: 5px;
    font-size: 11px;
}

.upload-dock-server-status {
    margin-top: 6px;
    color: #0369a1;
    font-size: 10px;
    line-height: 1.4;
}
</style>