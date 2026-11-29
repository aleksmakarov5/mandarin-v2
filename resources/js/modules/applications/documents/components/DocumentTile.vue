<template>
    <article class="document-tile" :class="{ selected }" :data-id="item.id" role="button" tabindex="0"
        :aria-pressed="selected" :aria-label="item.title || 'Документ'" :title="touchMode
            ? 'Нажмите для открытия, удерживайте для выбора'
            : 'Клик — выделить, двойной клик — открыть'" @click="handleClick" @dblclick="handleDoubleClick"
        @pointerdown="startLongPress" @pointermove="moveLongPress" @pointerup="cancelLongPress"
        @pointercancel="cancelGesture" @pointerleave="cancelLongPress" @contextmenu="handleContextMenu"
        @keydown.space.prevent="selectFromKeyboard" @keydown.enter.prevent="open">
        <div class="file-symbol" :class="`kind-${kind}`" aria-hidden="true">
            <i :class="icon"></i>
            <span>{{ formatLabel }}</span>
        </div>

        <div class="tile-content">
            <strong class="tile-title">
                {{ item.title || 'Без названия' }}
            </strong>

            <div class="tile-meta">
                <span>{{ formattedSize }}</span>

                <span v-if="isGallery">
                    · {{ item.photos_count || 0 }} фото
                </span>

                <span v-if="formattedDate">
                    · {{ formattedDate }}
                </span>
            </div>

            <div v-if="item.processing_count || item.failed_count" class="tile-states">
                <span v-if="item.processing_count" class="processing">
                    Обработка: {{ item.processing_count }}
                </span>

                <span v-if="item.failed_count" class="failed">
                    Ошибок: {{ item.failed_count }}
                </span>
            </div>
        </div>

        <i v-if="selected" class="bi bi-check-circle-fill selection-mark" aria-hidden="true"></i>
    </article>
</template>

<script setup>
import {
    computed,
    onBeforeUnmount,
} from 'vue';

const props = defineProps({
    item: { type: Object, required: true },
    selected: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    touchMode: {
        type: Boolean,
        default: false,
    },

    selectionMode: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['select', 'open']);

let longPressTimer = null;
let pointerStart = null;
let suppressNextClick = false;

function cancelLongPress() {
    window.clearTimeout(longPressTimer);
    longPressTimer = null;
}

function cancelGesture() {
    cancelLongPress();

    pointerStart = null;
    suppressNextClick = true;
}

function startLongPress(event) {
    cancelLongPress();

    pointerStart = null;
    suppressNextClick = false;

    if (
        props.disabled
        || !props.touchMode
        || !event.isPrimary
        || event.button !== 0
    ) {
        return;
    }

    pointerStart = {
        x: event.clientX,
        y: event.clientY,
    };

    longPressTimer = window.setTimeout(() => {
        longPressTimer = null;

        if (props.disabled) return;

        suppressNextClick = true;

        emit('select', {
            item: props.item,
            additive: true,
            ensureSelected: true,
        });
    }, 500);
}

function moveLongPress(event) {
    if (!pointerStart) return;

    const distance = Math.hypot(
        event.clientX - pointerStart.x,
        event.clientY - pointerStart.y
    );

    if (distance > 10) {
        cancelLongPress();

        /*
         * Прокрутка не должна завершаться
         * случайным открытием документа.
         */
        suppressNextClick = true;
    }
}

function handleClick(event) {
    if (props.disabled) return;

    if (suppressNextClick) {
        suppressNextClick = false;
        return;
    }

    if (props.touchMode) {
        if (props.selectionMode) {
            emit('select', {
                item: props.item,
                additive: true,
            });
        } else {
            emit('open', props.item);
        }

        return;
    }

    emit('select', {
        item: props.item,
        additive: event.ctrlKey || event.metaKey,
    });
}

function handleDoubleClick() {
    if (!props.touchMode) {
        open();
    }
}

function selectFromKeyboard(event) {
    if (props.disabled) return;

    emit('select', {
        item: props.item,
        additive: event.ctrlKey
            || event.metaKey
            || props.selectionMode,
    });
}

function handleContextMenu(event) {
    if (props.touchMode) {
        event.preventDefault();
    }
}

function open() {
    if (!props.disabled) {
        emit('open', props.item);
    }
}

onBeforeUnmount(cancelLongPress);

const extension = computed(() => {
    return String(props.item.primary_file?.extension || '').toLowerCase();
});

const isGallery = computed(() => {
    return props.item.presentation === 'gallery'
        || Number(props.item.photos_count) > 0;
});

const kind = computed(() => {
    if (isGallery.value) return 'photo';

    const ext = extension.value;

    if (['zip', 'rar', '7z', 'tar', 'gz', 'tgz'].includes(ext)) return 'archive';
    if (ext === 'pdf') return 'pdf';
    if (['doc', 'docx', 'odt', 'rtf'].includes(ext)) return 'word';
    if (['xls', 'xlsx', 'csv', 'ods'].includes(ext)) return 'excel';

    if ([
        'jpg', 'jpeg', 'png', 'webp', 'heic',
        'heif', 'avif', 'tif', 'tiff', 'gif',
    ].includes(ext)) return 'image';

    return 'document';
});

const icon = computed(() => ({
    photo: 'bi bi-images',
    archive: 'bi bi-file-earmark-zip',
    pdf: 'bi bi-file-earmark-pdf',
    word: 'bi bi-file-earmark-word',
    excel: 'bi bi-file-earmark-excel',
    image: 'bi bi-file-earmark-image',
    document: 'bi bi-file-earmark-text',
}[kind.value]));

const formatLabel = computed(() => {
    return isGallery.value
        ? 'ФОТО'
        : extension.value.toUpperCase() || 'ФАЙЛ';
});

const formattedDate = computed(() => {
    const value = props.item.document_date || props.item.created_at || '';
    const match = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);

    return match ? `${match[3]}.${match[2]}.${match[1]}` : '';
});

const formattedSize = computed(() => {
    if (props.item.size_bytes === null || props.item.size_bytes === undefined) {
        return '—';
    }

    const bytes = Number(props.item.size_bytes);

    if (!Number.isFinite(bytes) || bytes < 0) return '—';
    if (bytes < 1024) return `${bytes} Б`;

    const units = ['КиБ', 'МиБ', 'ГиБ', 'ТиБ'];
    const index = Math.min(
        Math.floor(Math.log(bytes) / Math.log(1024)) - 1,
        units.length - 1
    );

    return `${(bytes / 1024 ** (index + 1)).toLocaleString('ru-RU', {
        maximumFractionDigits: 1,
    })} ${units[index]}`;
});
</script>

<style scoped>
.document-tile {
    position: relative;
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    padding: 7px 9px;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    background: #fff;
    cursor: pointer;
    user-select: none;
    transition: background .12s, border-color .12s;
}

.document-tile:hover {
    border-color: #94cce8;
    background: #f8fcff;
}

.document-tile.selected {
    border-color: #fb923c;
    background: #fff7ed;
    box-shadow: inset 0 0 0 1px #fdba74;
}

.document-tile:focus-visible {
    outline: 2px solid #0284c7;
    outline-offset: 2px;
}

.file-symbol {
    display: flex;
    flex: 0 0 30px;
    flex-direction: column;
    align-items: center;
    gap: 2px;
    color: #64748b;
}

.file-symbol i {
    font-size: 27px;
    line-height: 1;
}

.file-symbol span {
    font-size: 6px;
    font-weight: 800;
}

.kind-pdf {
    color: #dc3545;
}

.kind-word {
    color: #2563eb;
}

.kind-excel {
    color: #198754;
}

.kind-image {
    color: #0891b2;
}

.kind-photo {
    color: #7c3aed;
}

.kind-archive {
    color: #d99a08;
}

.tile-content {
    flex: 1;
    min-width: 0;
}

.tile-title {
    display: block;
    padding-right: 14px;
    color: #1e293b;
    font-size: 11px;
    line-height: 1.3;
    overflow-wrap: anywhere;
}

.tile-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 2px 4px;
    margin-top: 4px;
    color: #64748b;
    font-size: 9px;
}

.tile-states {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    margin-top: 3px;
    font-size: 9px;
}

.processing {
    color: #b45309;
}

.failed {
    color: #b91c1c;
}

.selection-mark {
    position: absolute;
    top: 6px;
    right: 6px;
    color: #ea580c;
    font-size: 12px;
}

@media (pointer: coarse) {
    .document-tile {
        min-height: 64px;
        padding: 9px 10px;
        gap: 10px;
        touch-action: pan-y;
        -webkit-touch-callout: none;
        -webkit-user-select: none;
        user-select: none;
    }

    .tile-title {
        font-size: 13px;
        line-height: 1.3;
    }

    .tile-meta {
        font-size: 11px;
        line-height: 1.3;
    }

    .selection-mark {
        top: 7px;
        right: 7px;
        font-size: 15px;
    }
}
</style>