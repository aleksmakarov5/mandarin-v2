<template>
    <section class="border rounded bg-light p-3">
        <div class="fw-bold mb-1">
            <i class="bi bi-pen me-2 text-primary"></i>
            Логотип, печать и подпись
        </div>

        <p class="small text-muted mb-3">
            PNG или JPEG до 3 МиБ. Для прозрачного фона используйте PNG.
            Загрузка и удаление применяются сразу,
            отдельно от кнопки «Сохранить».
        </p>

        <div v-if="error" class="alert alert-danger py-2 small" role="alert">
            {{ error }}
        </div>

        <div v-if="notice" class="alert alert-success py-2 small" role="status">
            {{ notice }}
        </div>

        <div v-if="loading" class="small text-muted" role="status">
            Загрузка изображений…
        </div>

        <div v-else class="row g-3">
            <div v-for="item in kinds" :key="item.code" class="col-12 col-md-4">
                <div class="asset-card">
                    <strong class="small">{{ item.title }}</strong>

                    <div class="asset-preview">
                        <img v-if="urls[item.code]" :src="urls[item.code]" :alt="item.title" />

                        <span v-else class="small text-muted">
                            {{ present[item.code]
                                ? 'Предпросмотр недоступен'
                                : 'Не загружено' }}
                        </span>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <label class="btn btn-outline-primary btn-sm mb-0">
                            {{ present[item.code] ? 'Заменить' : 'Загрузить' }}

                            <input type="file" class="visually-hidden" accept="image/png,image/jpeg" :disabled="busy"
                                @change="upload(item.code, $event)" />
                        </label>

                        <button v-if="present[item.code]" type="button" class="btn btn-outline-danger btn-sm"
                            :disabled="busy" @click="remove(item.code)">
                            Удалить
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <button v-if="error && !busy" type="button" class="btn btn-light border btn-sm mt-2" @click="reload">
            Обновить изображения
        </button>

        <div v-if="mutating" class="small text-primary mt-2" role="status">
            Сохранение…
        </div>
    </section>
</template>

<script setup>
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';

import axios from 'axios';

const props = defineProps({
    entityId: {
        type: [Number, String],
        required: true,
    },
});

const emit = defineEmits(['busy-change']);

const kinds = [
    { code: 'logo', title: 'Логотип организации' },
    { code: 'stamp', title: 'Печать' },
    { code: 'signature', title: 'Подпись руководителя' },
];

const present = reactive({
    logo: false,
    stamp: false,
    signature: false,
});

const urls = reactive({
    logo: '',
    stamp: '',
    signature: '',
});

const loading = ref(false);
const mutating = ref(false);
const error = ref('');
const notice = ref('');

const busy = computed(() => loading.value || mutating.value);

let disposed = false;
const controller = new AbortController();

watch(
    busy,
    value => emit('busy-change', value),
    { flush: 'sync' }
);

function endpoint(kind = '') {
    const base = `/api/admin/legal-entities/${props.entityId}/facsimile`;

    return kind ? `${base}/${kind}` : base;
}

function clearUrls() {
    for (const item of kinds) {
        if (urls[item.code]) {
            URL.revokeObjectURL(urls[item.code]);
            urls[item.code] = '';
        }
    }
}

async function errorText(requestError) {
    let data = requestError.response?.data;

    if (data instanceof Blob) {
        try {
            data = JSON.parse(await data.text());
        } catch {
            data = null;
        }
    }

    const validation = data?.errors;

    return (
        validation
            ? Object.values(validation).flat().find(
                value => typeof value === 'string'
            )
            : null
    ) || data?.message || 'Не удалось выполнить запрос.';
}

async function readAssets() {
    clearUrls();

    for (const item of kinds) {
        present[item.code] = false;
    }

    const response = await axios.get(endpoint(), {
        signal: controller.signal,
        headers: { Accept: 'application/json' },
    });

    if (disposed) return;
    for (const item of kinds) {
        present[item.code] = response.data?.data?.[item.code] === true;
    }

    /*
     * Загружаем через Axios, поэтому работают и cookie,
     * и Bearer-токен из текущей конфигурации приложения.
     */
    for (const item of kinds) {
        if (!present[item.code]) continue;

        const image = await axios.get(endpoint(item.code), {
            signal: controller.signal,
            responseType: 'blob',
        });

        if (disposed) return;

        urls[item.code] = URL.createObjectURL(image.data);
    }
}

async function reload() {
    if (busy.value) return;

    loading.value = true;
    error.value = '';

    try {
        await readAssets();
    } catch (requestError) {
        if (!disposed) {
            error.value = await errorText(requestError);
        }
    } finally {
        if (!disposed) loading.value = false;
    }
}

async function upload(kind, event) {
    const input = event.target;
    const file = input.files?.[0];

    input.value = '';

    if (!file || busy.value) return;

    error.value = '';
    notice.value = '';

    if (
        !['image/png', 'image/jpeg'].includes(file.type)
        || file.size > 3 * 1024 * 1024
    ) {
        error.value = 'Выберите PNG или JPEG размером до 3 МиБ.';
        return;
    }

    mutating.value = true;

    try {
        const body = new FormData();
        body.append('file', file);

        await axios.post(endpoint(kind), body, {
            signal: controller.signal,
            headers: { Accept: 'application/json' },
        });

        if (disposed) return;

        notice.value = 'Изображение сохранено.';

        await readAssets();
    } catch (requestError) {
        if (!disposed) {
            error.value = await errorText(requestError);
        }
    } finally {
        if (!disposed) mutating.value = false;
    }
}

async function remove(kind) {
    if (busy.value) return;

    const title = {
        logo: 'логотип',
        stamp: 'печать',
        signature: 'подпись',
    }[kind] || 'изображение';

    if (!window.confirm(`Удалить ${title} этого юридического лица?`)) {
        return;
    }

    mutating.value = true;
    error.value = '';
    notice.value = '';

    try {
        await axios.delete(endpoint(kind), {
            signal: controller.signal,
            headers: { Accept: 'application/json' },
        });

        if (disposed) return;

        notice.value = 'Изображение удалено.';

        await readAssets();
    } catch (requestError) {
        if (!disposed) {
            error.value = await errorText(requestError);
        }
    } finally {
        if (!disposed) mutating.value = false;
    }
}

onMounted(reload);

onBeforeUnmount(() => {
    disposed = true;
    controller.abort();
    clearUrls();
    emit('busy-change', false);
});
</script>

<style scoped>
.asset-card {
    height: 100%;
    padding: 12px;
    border: 1px solid #dbe4ee;
    border-radius: 6px;
    background: #ffffff;
}

.asset-preview {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 135px;
    margin: 10px 0;
    padding: 10px;
    overflow: hidden;
    border: 1px dashed #cbd5e1;
    border-radius: 5px;
    background: #f8fafc;
}

.asset-preview img {
    display: block;
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
}
</style>