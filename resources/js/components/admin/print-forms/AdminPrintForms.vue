<template>
    <section class="print-forms-admin">
        <div class="forms-toolbar">
            <div>
                <h5>Печатные формы</h5>
                <p>Общие шаблоны для всех страховых компаний.</p>
            </div>

            <button type="button" class="btn btn-primary btn-sm" :disabled="busy" @click="newForm">
                + Добавить форму
            </button>
        </div>

        <div v-if="error" class="alert alert-danger py-2" role="alert">
            {{ error }}
        </div>

        <div v-if="notice" class="alert alert-success py-2" role="status">
            {{ notice }}
        </div>

        <div class="forms-layout">
            <aside class="forms-list">
                <div v-if="loading" class="p-3 text-muted">
                    Загрузка…
                </div>

                <button v-for="item in forms" :key="item.id" type="button" class="form-list-item"
                    :class="{ selected: editingId === item.id }" :disabled="busy" @click="editForm(item)">
                    <strong>{{ item.name }}</strong>

                    <span>
                        {{ item.code }}
                        · {{ item.is_active ? 'Включена' : 'Отключена' }}
                    </span>

                    <small>
                        {{
                            currentTemplate(item)
                                ? `Шаблон v${currentTemplate(item).version}`
                                : 'Шаблон не загружен'
                        }}
                    </small>
                </button>

                <div v-if="!loading && !forms.length" class="p-3 text-muted">
                    Форм пока нет.
                </div>
            </aside>

            <div class="form-editor">
                <form @submit.prevent="saveForm">
                    <h6>
                        {{ editingId ? 'Настройки формы' : 'Новая форма' }}
                    </h6>

                    <div class="row g-3">
                        <label class="col-md-6">
                            <span>Системный код</span>

                            <input v-model="draft.code" class="form-control form-control-sm" maxlength="64" required
                                pattern="[a-z][a-z0-9_]*" :disabled="busy || Boolean(editingId)"
                                placeholder="repair_contract" />
                        </label>

                        <label class="col-md-6">
                            <span>Название</span>

                            <input v-model="draft.name" class="form-control form-control-sm" maxlength="255" required
                                :disabled="busy" />
                        </label>

                        <label class="col-md-6">
                            <span>Группа формы</span>

                            <select v-model="draft.category" class="form-select form-select-sm" :disabled="busy">
                                <option value="general">Общие</option>
                                <option value="client">Документы клиента</option>
                                <option value="movement">Движение автомобиля</option>
                                <option value="closing">Закрывающие документы</option>

                                <option v-if="!knownCategories.includes(draft.category)" :value="draft.category">
                                    {{ draft.category }}
                                </option>
                            </select>
                        </label>

                        <label class="col-md-6">
                            <span>Порядок</span>

                            <input v-model.number="draft.sort_order" type="number" min="0" max="100000"
                                class="form-control form-control-sm" :disabled="busy" />
                        </label>
                    </div>

                    <div class="form-flags">
                        <label>
                            <input v-model="draft.is_active" type="checkbox" :disabled="busy" />
                            Форма включена
                        </label>

                        <label>
                            <input v-model="draft.supports_facsimile" type="checkbox" :disabled="busy" />
                            Поддерживает факсимиле
                        </label>

                        <label>
                            <input v-model="draft.has_parts_table" type="checkbox" :disabled="busy" />
                            Таблица запчастей
                        </label>

                        <label>
                            <input v-model="draft.has_works_table" type="checkbox" :disabled="busy" />
                            Таблица работ
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">
                        {{ saving ? 'Сохранение…' : 'Сохранить настройки' }}
                    </button>
                </form>

                <section v-if="editingId" class="templates-section">
                    <div class="template-heading">
                        <h6>Версии шаблона</h6>

                        <label class="btn btn-outline-primary btn-sm mb-0">
                            {{ uploading ? 'Проверка и загрузка…' : 'Загрузить DOCX' }}

                            <input type="file" accept=".docx" class="visually-hidden" :disabled="busy"
                                @change="uploadTemplate" />
                        </label>
                    </div>

                    <p class="text-muted small">
                        Новая версия становится текущей.
                        Предыдущие файлы сохраняются.
                        Уже созданные документы не изменяются.
                    </p>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>Версия</th>
                                    <th>Файл</th>
                                    <th>Состояние</th>
                                    <th></th>
                                </tr>
                            </thead>

                            <tbody>
                                <tr v-for="template in selectedForm?.templates || []" :key="template.id">
                                    <td>v{{ template.version }}</td>
                                    <td class="template-name">
                                        {{ template.file_name }}
                                    </td>
                                    <td>
                                        {{ template.is_active ? 'Текущая' : 'Предыдущая' }}
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-light btn-sm" :disabled="busy"
                                            @click="downloadTemplate(template)">
                                            Скачать
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="variables !== null" class="variables-panel">
                        <strong>Найденные переменные</strong>

                        <p class="small text-muted mb-2">
                            Это список маркеров файла, а не подтверждение
                            наличия всех источников данных.
                        </p>

                        <div class="variable-tags">
                            <code v-for="variable in variables" :key="variable">
                                {{ '${' + variable + '}' }}
                            </code>
                        </div>

                        <span v-if="!variables.length" class="small text-muted">
                            Переменные не найдены.
                        </span>
                    </div>
                </section>
            </div>
        </div>
    </section>
</template>

<script setup>
import {
    computed,
    onMounted,
    reactive,
    ref,
} from 'vue';

import axios from 'axios';

const forms = ref([]);
const editingId = ref(null);

const loading = ref(false);
const saving = ref(false);
const uploading = ref(false);
const downloading = ref(false);

const error = ref('');
const notice = ref('');
const variables = ref(null);

const knownCategories = [
    'general',
    'client',
    'movement',
    'closing',
];

const busy = computed(() => {
    return loading.value
        || saving.value
        || uploading.value
        || downloading.value;
});

const selectedForm = computed(() => {
    return forms.value.find(item => item.id === editingId.value) || null;
});

function defaults() {
    return {
        code: '',
        name: '',
        category: 'general',
        supports_facsimile: false,
        has_parts_table: false,
        has_works_table: false,
        is_active: true,
        sort_order: 0,
    };
}

const draft = reactive(defaults());

function currentTemplate(item) {
    return item.templates?.find(template => template.is_active) || null;
}

function editForm(item) {
    editingId.value = item.id;
    variables.value = null;

    Object.assign(draft, {
        code: item.code,
        name: item.name,
        category: item.category,
        supports_facsimile: item.supports_facsimile,
        has_parts_table: item.has_parts_table,
        has_works_table: item.has_works_table,
        is_active: item.is_active,
        sort_order: item.sort_order,
    });
}

function newForm() {
    editingId.value = null;
    variables.value = null;
    error.value = '';
    notice.value = '';

    Object.assign(draft, defaults());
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
                item => typeof item === 'string'
            )
            : null
    ) || data?.message || 'Не удалось выполнить действие.';
}

async function loadForms() {
    loading.value = true;

    try {
        const response = await axios.get('/api/admin/print-forms');
        forms.value = response.data.data || [];
    } finally {
        loading.value = false;
    }
}

async function saveForm() {
    if (busy.value) return;

    saving.value = true;
    error.value = '';
    notice.value = '';

    try {
        const payload = { ...draft };

        let id = editingId.value;

        if (id) {
            delete payload.code;

            await axios.put(
                `/api/admin/print-forms/${id}`,
                payload
            );
        } else {
            const response = await axios.post(
                '/api/admin/print-forms',
                payload
            );

            id = response.data.data.id;
        }

        await loadForms();

        const saved = forms.value.find(item => item.id === id);

        if (saved) editForm(saved);

        notice.value = 'Настройки формы сохранены.';
    } catch (requestError) {
        error.value = await errorText(requestError);
    } finally {
        saving.value = false;
    }
}

async function uploadTemplate(event) {
    const input = event.target;
    const file = input.files?.[0];

    input.value = '';

    if (!file || !editingId.value || busy.value) return;

    if (!window.confirm(
        'Загрузить новую версию и сделать её текущей? '
        + 'Несохранённые настройки формы не изменятся.'
    )) {
        return;
    }

    uploading.value = true;
    error.value = '';
    notice.value = '';
    variables.value = null;

    try {
        const body = new FormData();
        body.append('file', file);

        const response = await axios.post(
            `/api/admin/print-forms/${editingId.value}/templates`,
            body
        );

        variables.value = response.data.data.variables || [];

        await loadForms();

        notice.value =
            `Загружена версия ${response.data.data.version}.`;
    } catch (requestError) {
        error.value = await errorText(requestError);
    } finally {
        uploading.value = false;
    }
}

async function downloadTemplate(template) {
    if (busy.value || !editingId.value) return;

    downloading.value = true;
    error.value = '';

    try {
        const response = await axios.get(
            `/api/admin/print-forms/${editingId.value}`
            + `/templates/${template.id}/download`,
            { responseType: 'blob' }
        );

        const url = URL.createObjectURL(response.data);
        const link = document.createElement('a');

        link.href = url;
        link.download = template.file_name;
        document.body.appendChild(link);
        link.click();
        link.remove();

        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (requestError) {
        error.value = await errorText(requestError);
    } finally {
        downloading.value = false;
    }
}

onMounted(async () => {
    try {
        await loadForms();

        if (forms.value.length) {
            editForm(forms.value[0]);
        }
    } catch (requestError) {
        error.value = await errorText(requestError);
    }
});
</script>

<style scoped>
.print-forms-admin {
    min-width: 0;
}

.forms-toolbar,
.template-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 14px;
}

.forms-toolbar h5,
.template-heading h6 {
    margin: 0;
}

.forms-toolbar p {
    margin: 4px 0 0;
    color: #64748b;
    font-size: 12px;
}

.forms-layout {
    display: grid;
    grid-template-columns: 270px minmax(0, 1fr);
    gap: 16px;
}

.forms-list,
.form-editor {
    min-width: 0;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    background: #ffffff;
}

.forms-list {
    align-self: start;
    overflow: hidden;
}

.form-list-item {
    display: flex;
    flex-direction: column;
    gap: 4px;
    width: 100%;
    padding: 12px;
    border: 0;
    border-bottom: 1px solid #e2e8f0;
    background: #ffffff;
    text-align: left;
}

.form-list-item.selected {
    background: #fff7ed;
    box-shadow: inset 3px 0 #f97316;
}

.form-list-item span,
.form-list-item small {
    color: #64748b;
    font-size: 11px;
}

.form-list-item strong {
    color: #334155;
    font-size: 13px;
}

.form-editor {
    padding: 16px;
}

.form-editor label>span {
    display: block;
    margin-bottom: 5px;
    color: #64748b;
    font-size: 12px;
}

.form-flags {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 18px;
    margin: 16px 0;
}

.form-flags label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
}

.templates-section {
    margin-top: 22px;
    padding-top: 18px;
    border-top: 1px solid #e2e8f0;
}

.template-name {
    overflow-wrap: anywhere;
}

.variables-panel {
    padding: 12px;
    border-radius: 7px;
    background: #f8fafc;
}

.variable-tags {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.variable-tags code {
    padding: 3px 6px;
    border: 1px solid #e2e8f0;
    border-radius: 4px;
    background: #ffffff;
}

@media (max-width: 767.98px) {
    .forms-layout {
        grid-template-columns: 1fr;
    }

    .forms-list {
        max-height: 240px;
        overflow-y: auto;
    }
}
</style>