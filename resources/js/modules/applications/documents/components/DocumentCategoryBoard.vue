<template>
    <div class="category-board">
        <section v-for="section in sections" :key="section.code" class="category-section" :class="[
            `category-${section.color || 'slate'}`,
            { unassigned: section.code === 'unassigned' },
        ]">
            <header class="category-heading">
                <div class="category-title">
                    <i :class="`bi ${section.icon}`" aria-hidden="true"></i>
                    <strong>{{ section.title }}</strong>
                    <span>{{ counts[section.code] || 0 }}</span>
                </div>

                <div v-if="selectionCategory === section.code && selectedItems.length"
                    class="category-actions category-selection-actions">
                    <span class="selection-counter">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i>
                        {{ selectedItems.length }}
                    </span>

                    <template v-if="selectedItems.length === 1">
                        <button v-if="manage" type="button" class="category-button category-button-rename"
                            :disabled="busy || loading" title="Переименовать документ"
                            @click="emit('rename', selectedItems[0])">
                            <i class="bi bi-pencil" aria-hidden="true"></i>
                            <span>Переименовать</span>
                        </button>
                        <button v-if="manage" type="button" class="category-button category-button-move"
                            :disabled="busy || loading" title="Изменить категорию и тип"
                            @click="emit('change-category', selectedItems[0])">
                            <i class="bi bi-folder-symlink" aria-hidden="true"></i>
                            <span>Изменить категорию</span>
                        </button>

                        <button type="button" class="category-button category-button-download"
                            :disabled="busy || loading" title="Скачать документ или фотоархив"
                            @click="emit('download', selectedItems[0])">
                            <i class="bi bi-download" aria-hidden="true"></i>
                            <span>Скачать</span>
                        </button>
                    </template>

                    <button v-if="manage" type="button" class="category-button category-button-delete"
                        :disabled="busy || loading" title="Удалить выбранные документы"
                        @click="emit('delete-selected', [...selectedItems])">
                        <i class="bi bi-trash3" aria-hidden="true"></i>
                        <span>Удалить</span>
                    </button>
                </div>

                <div v-else class="category-actions">

                    <button v-if="manage && section.code !== 'unassigned'" type="button"
                        class="category-button category-button-upload" :disabled="busy || loading"
                        @click="emit('upload', section)">
                        <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                        <span>Загрузить</span>
                    </button>

                    <button v-if="
                        manage
                        && createCategories.includes(section.code)
                    " type="button" class="category-button category-button-create" :disabled="busy || loading"
                        title="Создать печатный документ" @click="emit('create', section)">
                        <i class="bi bi-file-earmark-plus" aria-hidden="true"></i>
                        <span>Создать</span>
                    </button>
                </div>
            </header>

            <div :ref="element => setZone(section.code, element)" class="category-dropzone"
                :data-category="section.code" :data-empty="itemsFor(section.code).length === 0">
                <DocumentTile v-for="item in itemsFor(section.code)" :key="item.id" :item="item" :selected="selectionCategory === section.code
                    && selectedIds.has(Number(item.id))
                    " :disabled="busy || loading" :touch-mode="coarsePointer"
                    :selection-mode="selectedItems.length > 0" @select="selectItem(section.code, $event)"
                    @open="emit('open', $event)" />
            </div>

            <footer v-if="metaFor(section.code).last_page > 1" class="category-pagination">
                <button type="button" :disabled="busy || loading
                    || metaFor(section.code).current_page <= 1
                    " @click="changePage(
                        section.code,
                        metaFor(section.code).current_page - 1
                    )">
                    Назад
                </button>

                <span>
                    {{ metaFor(section.code).current_page }}
                    / {{ metaFor(section.code).last_page }}
                </span>

                <button type="button" :disabled="busy || loading
                    || metaFor(section.code).current_page
                    >= metaFor(section.code).last_page
                    " @click="changePage(
                        section.code,
                        metaFor(section.code).current_page + 1
                    )">
                    Далее
                </button>
            </footer>
        </section>
    </div>
    <Teleport to="body">
        <Transition name="document-selection">
            <aside v-if="coarsePointer && selectedItems.length" class="mobile-document-selection"
                aria-label="Действия с выбранными документами">
                <header class="mobile-selection-heading">
                    <strong>
                        <i class="bi bi-check2-circle" aria-hidden="true"></i>

                        Выбрано: {{ selectedItems.length }}
                    </strong>

                    <button type="button" class="mobile-selection-close" :disabled="busy || loading"
                        title="Снять выделение" aria-label="Снять выделение" @click="clearSelection">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </header>

                <div class="mobile-selection-actions">
                    <template v-if="selectedItems.length === 1">
                        <button v-if="manage" type="button" :disabled="busy || loading"
                            @click="emit('rename', selectedItems[0])">
                            <i class="bi bi-pencil" aria-hidden="true"></i>
                            <span>Название</span>
                        </button>

                        <button v-if="manage" type="button" :disabled="busy || loading"
                            @click="emit('change-category', selectedItems[0])">
                            <i class="bi bi-folder-symlink" aria-hidden="true"></i>
                            <span>Категория</span>
                        </button>

                        <button type="button" :disabled="busy || loading" @click="emit('download', selectedItems[0])">
                            <i class="bi bi-download" aria-hidden="true"></i>
                            <span>Скачать</span>
                        </button>
                    </template>

                    <button v-if="manage" type="button" class="mobile-selection-delete" :disabled="busy || loading"
                        @click="emit('delete-selected', [...selectedItems])">
                        <i class="bi bi-trash3" aria-hidden="true"></i>
                        <span>Удалить</span>
                    </button>
                </div>

                <small v-if="selectedItems.length === 1">
                    Нажимайте другие документы этой категории,
                    чтобы выбрать несколько.
                </small>
            </aside>
        </Transition>
    </Teleport>
</template>

<script setup>
import {
    computed,
    getCurrentInstance,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';

import Sortable from 'sortablejs';
import DocumentTile from './DocumentTile.vue';

const props = defineProps({
    sections: { type: Array, required: true },
    itemsByCategory: { type: Object, required: true },
    metaByCategory: { type: Object, required: true },
    counts: { type: Object, required: true },
    manage: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    createCategories: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits([
    'open',
    'upload',
    'download',
    'change-category',
    'delete-selected',
    'move-category',
    'page',
    'rename',
    'create',
]);

const selectedIds = ref(new Set());
const selectionCategory = ref(null);

const zones = new Map();
const sortables = new Map();

const groupName = `documents-board-${getCurrentInstance().uid}`;

let dragState = null;
let disposed = false;
let draggingInitSequence = 0;

function itemsFor(code) {
    return props.itemsByCategory[code] || [];
}

function metaFor(code) {
    return props.metaByCategory[code] || {
        current_page: 1,
        last_page: 1,
    };
}

const selectedItems = computed(() => {
    return itemsFor(selectionCategory.value).filter(item => {
        return selectedIds.value.has(Number(item.id));
    });
});

const coarsePointer = ref(false);

let pointerMedia = null;

function updatePointerMode() {
    coarsePointer.value = pointerMedia?.matches === true;
}
function clearSelection() {
    selectedIds.value = new Set();
    selectionCategory.value = null;
}

function selectItem(code, {
    item,
    additive = false,
    ensureSelected = false,
}) {
    if (props.busy || props.loading) return;

    const id = Number(item.id);
    const sameCategory = selectionCategory.value === code;

    /*
     * Удержание всегда выделяет плитку,
     * но не снимает уже установленное выделение.
     */
    if (ensureSelected) {
        const next = sameCategory
            ? new Set(selectedIds.value)
            : new Set();

        next.add(id);

        selectionCategory.value = code;
        selectedIds.value = next;

        return;
    }

    if (!additive || !sameCategory) {
        const wasOnlySelected = sameCategory
            && selectedIds.value.size === 1
            && selectedIds.value.has(id);

        selectionCategory.value = code;

        selectedIds.value = wasOnlySelected
            ? new Set()
            : new Set([id]);

        return;
    }

    const next = new Set(selectedIds.value);

    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }

    selectedIds.value = next;
}

function changePage(code, page) {
    clearSelection();
    emit('page', { code, page });
}

function destroySortables() {
    for (const sortable of sortables.values()) sortable.destroy();
    sortables.clear();
}

function setZone(code, element) {
    if (element) zones.set(code, element);
    else zones.delete(code);
}

onMounted(() => {
    pointerMedia = window.matchMedia('(pointer: coarse)');

    updatePointerMode();

    if (pointerMedia.addEventListener) {
        pointerMedia.addEventListener(
            'change',
            updatePointerMode
        );
    } else {
        pointerMedia.addListener(updatePointerMode);
    }
});

onBeforeUnmount(() => {
    if (!pointerMedia) return;

    if (pointerMedia.removeEventListener) {
        pointerMedia.removeEventListener(
            'change',
            updatePointerMode
        );
    } else {
        pointerMedia.removeListener(updatePointerMode);
    }
});

async function initializeDragging() {
    const sequence = ++draggingInitSequence;
    destroySortables();

    await nextTick();

    if (
        disposed
        || sequence !== draggingInitSequence
        || coarsePointer.value
        || !props.manage
        || props.loading
        || props.busy
    ) {
        return;
    }

    for (const [code, element] of zones) {
        const sortable = Sortable.create(element, {
            group: groupName,
            draggable: '.document-tile',
            sort: false,
            animation: 140,

            delay: 220,
            delayOnTouchOnly: true,
            touchStartThreshold: 6,

            ghostClass: 'document-drag-ghost',
            chosenClass: 'document-drag-chosen',
            emptyInsertThreshold: 25,

            onStart(event) {
                const id = Number(event.item.dataset.id);
                const item = itemsFor(code).find(row => Number(row.id) === id);

                dragState = {
                    item,
                    source: event.from,
                    nextSibling: event.item.nextSibling,
                    sourceCategory: code,
                };

                selectionCategory.value = code;
                selectedIds.value = new Set([id]);
            },

            onEnd(event) {
                const state = dragState;
                dragState = null;

                if (!state) return;

                const targetCategory = event.to.dataset.category;

                /*
                 * Sortable изменяет DOM самостоятельно.
                 * Сначала возвращаем узел на прежнее место:
                 * дальнейшее перемещение отобразится через Vue
                 * после успешного ответа сервера.
                 */
                const anchor = state.nextSibling?.parentNode === state.source
                    ? state.nextSibling
                    : null;

                state.source.insertBefore(event.item, anchor);

                if (
                    !state.item
                    || targetCategory === state.sourceCategory
                ) {
                    return;
                }

                emit('move-category', {
                    item: state.item,
                    category: targetCategory,
                });
            },
        });

        sortables.set(code, sortable);
    }
}

watch(
    [
        () => props.manage,
        () => props.loading,
        () => props.busy,
        () => coarsePointer.value,
    ],
    initializeDragging,
    { flush: 'post' }
);

watch(
    () => props.itemsByCategory,
    () => {
        const visible = new Set(
            itemsFor(selectionCategory.value).map(item => Number(item.id))
        );

        selectedIds.value = new Set(
            [...selectedIds.value].filter(id => visible.has(id))
        );
    }
);

onMounted(initializeDragging);

onBeforeUnmount(() => {
    disposed = true;
    dragState = null;
    destroySortables();
});

defineExpose({ clearSelection });
</script>

<style scoped>
.category-board {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: start;
    gap: 9px;
}

.category-section {
    min-width: 0;
    overflow: hidden;
    border: 1px solid #dbe4ec;
    border-radius: 8px;
    background: #fff;
}

.category-section.unassigned {
    grid-column: 1 / -1;
}

.category-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    min-height: 44px;
    padding: 8px 10px;
    border-bottom: 1px solid #e2e8f0;
    background: #f8fafc;
}

.category-title,
.category-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
}

.category-title {
    font-size: 12px;
    color: #334155;
}

.category-title>i {
    font-size: 16px;
}

.category-title>span {
    padding: 1px 6px;
    border-radius: 9px;
    background: #fff;
    color: #64748b;
    font-size: 10px;
}

.category-actions small {
    color: #64748b;
    font-size: 10px;
}

.category-actions button,
.category-pagination button {
    padding: 5px 8px;
    border: 1px solid #cbd5e1;
    border-radius: 4px;
    background: #fff;
    color: #334155;
    font-size: 10px;
    cursor: pointer;
}

.category-actions .danger-button {
    border-color: #fecaca;
    color: #b91c1c;
}

button:disabled {
    opacity: .5;
    cursor: not-allowed;
}

.category-dropzone {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 240px), 1fr));
    align-content: start;
    align-items: start;
    gap: 5px;
    min-height: 74px;
    padding: 7px;
}

.category-dropzone[data-empty="true"]::after {
    content: "Нет документов. Можно перетащить сюда";
    grid-column: 1 / -1;
    align-self: center;
    padding: 14px 5px;
    color: #94a3b8;
    font-size: 11px;
    text-align: center;
    pointer-events: none;
}

.category-pagination {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 7px;
    font-size: 10px;
}

.category-blue .category-heading {
    background: #eff6ff;
}

.category-indigo .category-heading {
    background: #eef2ff;
}

.category-orange .category-heading {
    background: #fff7ed;
}

.category-violet .category-heading {
    background: #f5f3ff;
}

.category-green .category-heading {
    background: #ecfdf5;
}

:deep(.document-drag-ghost) {
    opacity: .3;
}

:deep(.document-drag-chosen) {
    border-color: #fb923c;
}

@media (max-width: 900px) {
    .category-board {
        grid-template-columns: 1fr;
    }

    .category-section.unassigned {
        grid-column: auto;
    }
}

@media (pointer: coarse) {

    .category-actions button,
    .category-pagination button {
        min-height: 36px;
    }
}

.category-actions {
    gap: 5px;
}

.selection-counter {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    min-height: 30px;
    padding: 0 8px;
    border: 1px solid #fed7aa;
    border-radius: 7px;
    background: #fff7ed;
    color: #c2410c;
    font-size: 11px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.category-actions .category-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 30px;
    padding: 5px 9px;
    border: 1px solid transparent;
    border-radius: 7px;
    font-family: inherit;
    font-size: 10px;
    font-weight: 650;
    line-height: 1.2;
    white-space: nowrap;
    box-shadow: 0 1px 2px rgb(15 23 42 / 5%);
    transition:
        background-color 150ms ease,
        border-color 150ms ease,
        box-shadow 150ms ease;
}

.category-button>i {
    font-size: 14px;
    line-height: 1;
}

.category-actions .category-button-move {
    border-color: #ddd6fe;
    background: #f5f3ff;
    color: #6d28d9;
}

.category-actions .category-button-download {
    border-color: #bae6fd;
    background: #f0f9ff;
    color: #0369a1;
}

.category-actions .category-button-delete {
    border-color: #fecaca;
    background: #fff1f2;
    color: #be123c;
}

.category-actions .category-button-upload {
    border-color: #0284c7;
    background: #0284c7;
    color: #ffffff;
}

.category-actions .category-button-create {
    border-color: #cbd5e1;
    background: #ffffff;
    color: #475569;
}

.category-actions .category-button:hover:not(:disabled) {
    box-shadow: 0 2px 5px rgb(15 23 42 / 12%);
    filter: brightness(0.96);
}

.category-actions .category-button:focus-visible {
    outline: 2px solid #0284c7;
    outline-offset: 2px;
}

.category-actions .category-button:disabled {
    opacity: 0.45;
    cursor: not-allowed;
    box-shadow: none;
}

@media (pointer: coarse) {
    .category-actions .category-button {
        min-height: 40px;
        padding: 7px 10px;
        font-size: 11px;
    }

    .category-button>i {
        font-size: 16px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .category-actions .category-button {
        transition: none;
    }
}

.category-actions .category-button-rename {
    border-color: #fde68a;
    background: #fffbeb;
    color: #92400e;
}

.mobile-document-selection {
    position: fixed;
    right: 8px;
    left: 8px;

    bottom: calc(var(--document-viewer-bottom-offset, 0px) + env(safe-area-inset-bottom, 0px) + 8px);

    z-index: 1100;
    max-width: 560px;
    margin-inline: auto;
    padding: 9px 10px;

    border: 1px solid #fed7aa;
    border-top: 3px solid #f97316;
    border-radius: 12px;

    background: #ffffff;
    box-shadow: 0 6px 28px rgb(15 23 42 / 22%);
}

.mobile-selection-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    color: #334155;
    font-size: 13px;
}

.mobile-selection-heading strong {
    display: flex;
    align-items: center;
    gap: 7px;
}

.mobile-selection-heading strong>i {
    color: #ea580c;
}

.mobile-selection-close {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: #f1f5f9;
    color: #475569;
}

.mobile-selection-actions {
    display: flex;
    gap: 5px;
    margin-top: 5px;
}

.mobile-selection-actions button {
    display: flex;
    flex: 1 1 0;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 5px;

    min-width: 0;
    min-height: 56px;
    padding: 7px 3px;

    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
    color: #334155;
    font-size: 10px;
}

.mobile-selection-actions button>i {
    font-size: 19px;
}

.mobile-selection-actions .mobile-selection-delete {
    border-color: #fecaca;
    background: #fff1f2;
    color: #be123c;
}

.mobile-document-selection>small {
    display: block;
    margin-top: 7px;
    color: #64748b;
    font-size: 10px;
    line-height: 1.4;
}

.mobile-document-selection button:disabled {
    opacity: .5;
}

.mobile-document-selection button:focus-visible {
    outline: 2px solid #0284c7;
    outline-offset: 2px;
}

.document-selection-enter-active,
.document-selection-leave-active {
    transition:
        opacity 160ms ease,
        transform 160ms ease;
}

.document-selection-enter-from,
.document-selection-leave-to {
    opacity: 0;
    transform: translateY(15px);
}

@media (pointer: coarse) {
    .category-selection-actions {
        display: none;
    }

    /* Запас для прокрутки последних плиток над панелью. */
    .category-board {
        padding-bottom: 165px;
    }

    .category-dropzone {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (prefers-reduced-motion: reduce) {

    .document-selection-enter-active,
    .document-selection-leave-active {
        transition: none;
    }
}
</style>