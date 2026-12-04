<template>
    <div v-if="images.length" ref="container" class="chat-images">
        <button v-for="image in images" :key="image.id" type="button" class="chat-image" :title="image.name"
            @click="openImage(image)">
            <img v-if="thumbnails[image.id]" :src="thumbnails[image.id]" :alt="image.name" />

            <span v-else>
                <i class="bi bi-image" aria-hidden="true"></i>
                {{ failures[image.id] ? 'Повторить' : 'Загрузка…' }}
            </span>
        </button>
    </div>

    <p v-if="error" class="chat-image-error" role="alert">
        {{ error }}
    </p>

    <Teleport to="body">
        <div v-if="viewerOpen" ref="viewer" class="chat-image-viewer" role="dialog" aria-modal="true"
            aria-label="Просмотр изображения" tabindex="-1" @click.self="closeViewer"
            @keydown.esc.stop.prevent="closeViewer">
            <button type="button" class="chat-image-close" aria-label="Закрыть изображение" @click="closeViewer">
                ×
            </button>

            <span v-if="opening" class="chat-image-loading">
                Загрузка изображения…
            </span>

            <img v-else-if="fullImageUrl" :src="fullImageUrl" :alt="fullImageName" />

            <span v-else class="chat-image-loading">
                {{ error }}
            </span>
        </div>
    </Teleport>
</template>

<script setup>
import axios from 'axios';

import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';

const props = defineProps({
    attachments: {
        type: Array,
        default: () => [],
    },
});

const images = computed(() => props.attachments.filter(
    file => (
        file
        && [
            'image/jpeg',
            'image/png',
            'image/webp',
        ].includes(file.mime)
    )
));

const container = ref(null);
const thumbnails = reactive({});
const failures = reactive({});

const viewer = ref(null);
const viewerOpen = ref(false);
const fullImageUrl = ref('');
const fullImageName = ref('');
const opening = ref(false);
const error = ref('');

const controllers = new Set();
const thumbnailRequests = new Set();

let observer = null;
let active = false;
let disposed = false;
let viewRequest = 0;
let previousFocus = null;

async function fetchImage(url) {
    /*
     * Разрешаем только адрес своего API,
     * чтобы не передать Bearer-токен внешнему сайту.
     */
    const target = new URL(url, window.location.origin);

    if (
        target.origin !== window.location.origin
        || !target.pathname.startsWith('/api/case-chat/')
    ) {
        throw new Error('Недопустимый адрес изображения.');
    }

    const controller = new AbortController();
    controllers.add(controller);

    try {
        const response = await axios.get(
            target.pathname + target.search,
            {
                responseType: 'blob',
                signal: controller.signal,
                timeout: 30000,
            }
        );

        if (
            !response.data
            || !response.data.type.startsWith('image/')
        ) {
            throw new Error('Сервер не вернул изображение.');
        }

        return response.data;
    } finally {
        controllers.delete(controller);
    }
}

async function loadThumbnail(image) {
    if (
        disposed
        || thumbnails[image.id]
        || thumbnailRequests.has(image.id)
    ) {
        return;
    }

    thumbnailRequests.add(image.id);
    failures[image.id] = false;

    try {
        const blob = await fetchImage(
            image.thumbnail_url || image.url
        );

        if (!disposed) {
            thumbnails[image.id] = URL.createObjectURL(blob);
        }
    } catch (requestError) {
        if (!disposed) failures[image.id] = true;
    } finally {
        thumbnailRequests.delete(image.id);
    }
}

function loadThumbnails() {
    if (!active || disposed) return;

    images.value.forEach(loadThumbnail);
}

async function openImage(image) {
    if (failures[image.id]) {
        void loadThumbnail(image);
    }

    const request = ++viewRequest;

    previousFocus = document.activeElement;
    viewerOpen.value = true;
    opening.value = true;
    error.value = '';
    fullImageName.value = image.name;

    if (fullImageUrl.value) {
        URL.revokeObjectURL(fullImageUrl.value);
        fullImageUrl.value = '';
    }

    await nextTick();

    if (viewer.value) viewer.value.focus();

    try {
        const blob = await fetchImage(image.url);

        if (
            disposed
            || request !== viewRequest
            || !viewerOpen.value
        ) {
            return;
        }

        fullImageUrl.value = URL.createObjectURL(blob);
    } catch (requestError) {
        if (request === viewRequest && !disposed) {
            error.value = 'Не удалось открыть изображение.';
        }
    } finally {
        if (request === viewRequest) opening.value = false;
    }
}

function closeViewer() {
    viewRequest += 1;
    viewerOpen.value = false;
    opening.value = false;

    if (fullImageUrl.value) {
        URL.revokeObjectURL(fullImageUrl.value);
        fullImageUrl.value = '';
    }

    if (previousFocus && previousFocus.isConnected) {
        previousFocus.focus();
    }
}

watch(images, loadThumbnails);

onMounted(() => {
    if (!container.value) return;

    if (!('IntersectionObserver' in window)) {
        active = true;
        loadThumbnails();
        return;
    }

    observer = new IntersectionObserver(entries => {
        if (entries.some(entry => entry.isIntersecting)) {
            active = true;
            loadThumbnails();
            observer.disconnect();
        }
    });

    observer.observe(container.value);
});

onBeforeUnmount(() => {
    disposed = true;
    viewRequest += 1;

    if (observer) observer.disconnect();

    for (const controller of controllers) {
        controller.abort();
    }

    for (const url of Object.values(thumbnails)) {
        URL.revokeObjectURL(url);
    }

    if (fullImageUrl.value) {
        URL.revokeObjectURL(fullImageUrl.value);
    }
});
</script>

<style scoped>
.chat-images {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 6px;
    width: min(320px, 100%);
    margin-top: 9px;
}

.chat-image {
    display: grid;
    place-items: center;
    min-width: 100px;
    min-height: 110px;
    padding: 0;
    overflow: hidden;
    border: 1px solid rgb(148 163 184 / 20%);
    border-radius: 13px;
    background: #edf5fb;
    color: #64748b;
    cursor: pointer;
}

.chat-image:only-child {
    grid-column: 1 / -1;
}

.chat-image img {
    display: block;
    width: 100%;
    height: 145px;
    object-fit: cover;
}

.chat-image span {
    display: grid;
    gap: 6px;
    padding: 15px;
    text-align: center;
    font-size: 10px;
}

.chat-image-error {
    color: #b91c1c;
    font-size: 11px;
}

.chat-image-viewer {
    position: fixed;
    inset: 0;
    z-index: 18000;
    display: grid;
    place-items: center;
    padding: 55px 15px 20px;
    background: rgb(8 15 25 / 92%);
    outline: none;
}

.chat-image-viewer>img {
    max-width: 100%;
    max-height: calc(100dvh - 80px);
    object-fit: contain;
    border-radius: 8px;
}

.chat-image-close {
    position: absolute;
    top: 12px;
    right: 15px;
    width: 40px;
    height: 40px;
    border: 0;
    border-radius: 50%;
    background: rgb(255 255 255 / 12%);
    color: #fff;
    font-size: 28px;
    cursor: pointer;
}

.chat-image-loading {
    color: white;
    font-size: 13px;
}
</style>