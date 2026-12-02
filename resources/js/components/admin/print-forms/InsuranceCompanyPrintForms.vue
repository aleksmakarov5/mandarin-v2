<template>
    <section class="card border-0 shadow-sm mt-3">
        <div class="card-header bg-white">
            <div class="d-flex justify-content-between align-items-center gap-2">
                <div>
                    <strong>Печатные формы · {{ company.name }}</strong>

                    <div class="small text-muted">
                        Выберите формы, доступные для дел этой СК.
                    </div>
                </div>

                <button type="button" class="btn btn-light btn-sm border" :disabled="saving" @click="emit('close')">
                    Закрыть
                </button>
            </div>
        </div>

        <div class="card-body">
            <div v-if="loading" class="text-muted small" role="status">
                Загрузка настроек…
            </div>

            <div v-if="error" class="alert alert-danger py-2" role="alert">
                {{ error }}

                <button v-if="!loaded && !loading" type="button" class="btn btn-sm btn-outline-danger ms-2"
                    @click="load">
                    Повторить
                </button>
            </div>

            <div v-if="notice" class="alert alert-success py-2" role="status">
                {{ notice }}
            </div>

            <template v-if="loaded && !loading">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="saving"
                        @click="selectActive">
                        Выбрать все включённые
                    </button>

                    <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="saving"
                        @click="selectedIds = []">
                        Снять все
                    </button>

                    <span class="small text-muted align-self-center">
                        Выбрано: {{ selectedIds.length }}
                    </span>
                </div>

                <div class="company-forms-list">
                    <label v-for="form in forms" :key="form.id" class="company-form-row">
                        <input v-model="selectedIds" type="checkbox" :value="form.id" :disabled="saving" />

                        <span class="form-description">
                            <strong>{{ form.name }}</strong>

                            <small class="text-muted">
                                {{ form.code }}
                            </small>
                        </span>

                        <span v-if="!form.is_active" class="badge bg-secondary-subtle text-secondary">
                            Отключена
                        </span>

                        <span v-else-if="!form.has_template" class="badge bg-warning-subtle text-warning-emphasis">
                            Нет шаблона
                        </span>

                        <span v-else class="badge bg-success-subtle text-success">
                            Шаблон загружен
                        </span>
                    </label>
                </div>

                <p v-if="!forms.length" class="text-muted small">
                    Сначала добавьте формы на вкладке «Печатные формы».
                </p>

                <p class="small text-muted mt-3">
                    Отключённые формы и формы без текущего шаблона
                    недоступны для генерации независимо от отметки.
                    Сохранение пустого списка запрещает все формы для этой СК.
                </p>

                <button type="button" class="btn btn-primary btn-sm" :disabled="saving" @click="save">
                    {{ saving ? 'Сохранение…' : 'Сохранить доступность' }}
                </button>
            </template>
        </div>
    </section>
</template>

<script setup>
import {
    onBeforeUnmount,
    ref,
    watch,
} from 'vue';

import axios from 'axios';

const props = defineProps({
    company: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['close']);

const forms = ref([]);
const selectedIds = ref([]);

const loading = ref(false);
const saving = ref(false);
const loaded = ref(false);

const error = ref('');
const notice = ref('');

let generation = 0;
let controller = null;

function errorText(requestError) {
    const data = requestError.response?.data;
    const validation = data?.errors;

    return (
        validation
            ? Object.values(validation).flat().find(
                value => typeof value === 'string'
            )
            : null
    ) || data?.message || 'Не удалось выполнить запрос.';
}

async function load() {
    if (saving.value) return;

    controller?.abort();

    const currentGeneration = ++generation;
    const requestController = new AbortController();

    controller = requestController;

    loading.value = true;
    loaded.value = false;
    error.value = '';
    notice.value = '';

    forms.value = [];
    selectedIds.value = [];

    try {
        const response = await axios.get(
            `/api/admin/insurance-companies/${props.company.id}/print-forms`,
            {
                signal: requestController.signal,
                headers: { Accept: 'application/json' },
            }
        );

        if (currentGeneration !== generation) return;

        const data = response.data?.data;

        if (
            !Array.isArray(data?.forms)
            || !Array.isArray(data?.selected_ids)
        ) {
            throw new Error('Некорректный ответ сервера.');
        }

        forms.value = data.forms;
        selectedIds.value = data.selected_ids.map(Number);
        loaded.value = true;
    } catch (requestError) {
        if (
            currentGeneration !== generation
            || requestController.signal.aborted
        ) {
            return;
        }

        error.value = errorText(requestError);
    } finally {
        if (currentGeneration === generation) {
            loading.value = false;
            controller = null;
        }
    }
}

function selectActive() {
    selectedIds.value = forms.value
        .filter(form => form.is_active)
        .map(form => form.id);
}

async function save() {
    if (saving.value || loading.value || !loaded.value) return;

    const currentGeneration = generation;
    const companyId = props.company.id;
    const ids = [...selectedIds.value];

    saving.value = true;
    error.value = '';
    notice.value = '';

    try {
        await axios.put(
            `/api/admin/insurance-companies/${companyId}/print-forms`,
            { form_ids: ids }
        );

        if (currentGeneration !== generation) return;

        notice.value = 'Доступность печатных форм сохранена.';
    } catch (requestError) {
        if (currentGeneration !== generation) return;

        error.value = errorText(requestError);
    } finally {
        if (currentGeneration === generation) {
            saving.value = false;
        }
    }
}

watch(
    () => props.company.id,
    load,
    { immediate: true }
);

onBeforeUnmount(() => {
    generation += 1;
    controller?.abort();
});
</script>

<style scoped>
.company-forms-list {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.company-form-row {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0;
    padding: 10px;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    cursor: pointer;
}

.company-form-row>input {
    flex-shrink: 0;
    width: 17px;
    height: 17px;
    accent-color: #ea580c;
}

.form-description {
    display: flex;
    flex: 1;
    flex-direction: column;
    min-width: 0;
    gap: 3px;
    overflow-wrap: anywhere;
    font-size: 12px;
}

.form-description small {
    font-size: 10px;
}

@media (max-width: 575.98px) {
    .company-form-row {
        flex-wrap: wrap;
    }

    .company-form-row>.badge {
        margin-left: 27px;
    }
}
</style>