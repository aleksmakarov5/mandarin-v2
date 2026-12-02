<template>
    <Teleport to="body">

        <div class="modal fade" id="insuranceCompanyModal" tabindex="-1" ref="modalRef" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content border-0 shadow-lg">
                    <div class="modal-header bg-light border-bottom py-3">
                        <h5 class="modal-title fw-bold text-dark">
                            <i class="bi me-2 text-primary"
                                :class="isEdit ? 'bi-pencil-square' : 'bi-building-fill-add'"></i>
                            {{ isEdit ? 'Редактировать страховую компанию' : 'Новая страховая компания' }}
                        </h5>
                        <button type="button" class="btn-close" @click="closeModal" aria-label="Закрыть"></button>
                    </div>

                    <form @submit.prevent="handleSubmit">
                        <div class="modal-body p-4">
                            <div v-if="generalError" class="alert alert-danger py-2 small mb-3">
                                {{ generalError }}
                            </div>

                            <!-- Предпросмотр бейджа СК -->
                            <div class="p-3 bg-light rounded text-center mb-3 border">
                                <small class="text-muted d-block mb-1">Предпросмотр бейджа в таблице реестра:</small>
                                <span class="badge px-3 py-2 fw-bold shadow-sm" :style="{
                                    backgroundColor: form.bg_color,
                                    color: form.text_color,
                                    border: '1px solid ' + form.text_color + '55',
                                    fontSize: '0.85rem'
                                }">
                                    {{ form.name || 'НАИМЕНОВАНИЕ СК' }}
                                </span>
                            </div>

                            <div class="row g-3">
                                <!-- Наименование СК -->
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold text-muted">Наименование СК <span
                                            class="text-danger">*</span></label>
                                    <input v-model="form.name" type="text" class="form-control"
                                        :class="{ 'is-invalid': errors.name }"
                                        placeholder="ВСК, Ингосстрах, РЕСО, СОГАЗ..." required />
                                    <div v-if="errors.name" class="invalid-feedback">{{ errors.name[0] }}</div>
                                </div>

                                <!-- Куратор / Менеджер -->
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold text-muted">ФИО Куратора /
                                        Менеджера</label>
                                    <input v-model="form.curator" type="text" class="form-control"
                                        placeholder="Иванов Алексей" />
                                </div>

                                <!-- Реквизиты страховой для печатных форм -->
                                <div class="col-12">
                                    <label for="insurance-company-full-name"
                                        class="form-label small fw-semibold text-muted">
                                        Полное официальное наименование
                                    </label>

                                    <input id="insurance-company-full-name" v-model="form.full_name" type="text"
                                        class="form-control" :class="{ 'is-invalid': errors.full_name }" maxlength="500"
                                        placeholder="Наименование страховой компании для документов" />

                                    <div v-if="errors.full_name" class="invalid-feedback">
                                        {{ errors.full_name[0] }}
                                    </div>

                                    <div class="form-text">
                                        Используется в печатных формах. Краткое название выше
                                        остаётся названием бейджа в реестре.
                                    </div>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="insurance-company-inn" class="form-label small fw-semibold text-muted">
                                        ИНН страховой
                                    </label>

                                    <input id="insurance-company-inn" v-model="form.inn" type="text" inputmode="numeric"
                                        pattern="[0-9]{10}([0-9]{2})?" maxlength="12"
                                        class="form-control font-monospace" :class="{ 'is-invalid': errors.inn }"
                                        placeholder="10 или 12 цифр" />

                                    <div v-if="errors.inn" class="invalid-feedback">
                                        {{ errors.inn[0] }}
                                    </div>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="insurance-company-kpp" class="form-label small fw-semibold text-muted">
                                        КПП страховой
                                    </label>

                                    <input id="insurance-company-kpp" v-model="form.kpp" type="text" inputmode="numeric"
                                        pattern="[0-9]{9}" maxlength="9" class="form-control font-monospace"
                                        :class="{ 'is-invalid': errors.kpp }" placeholder="9 цифр" />

                                    <div v-if="errors.kpp" class="invalid-feedback">
                                        {{ errors.kpp[0] }}
                                    </div>
                                </div>

                                <!-- Настройка темы бейджа СК -->
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold text-muted">Цвет фона бейджа</label>
                                    <div class="input-group">
                                        <input v-model="form.bg_color" type="color"
                                            class="form-control form-control-color p-1" style="width: 48px;"
                                            title="Выбрать цвет фона" />
                                        <input v-model="form.bg_color" type="text"
                                            class="form-control text-uppercase font-monospace" maxlength="7" />
                                    </div>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold text-muted">Цвет текста бейджа</label>
                                    <div class="input-group">
                                        <input v-model="form.text_color" type="color"
                                            class="form-control form-control-color p-1" style="width: 48px;"
                                            title="Выбрать цвет текста" />
                                        <input v-model="form.text_color" type="text"
                                            class="form-control text-uppercase font-monospace" maxlength="7" />
                                    </div>
                                </div>

                                <!-- Быстрые палитры для СК -->
                                <div class="col-12">
                                    <small class="text-muted d-block mb-1">Готовые палитры СК:</small>
                                    <div class="d-flex flex-wrap gap-1">
                                        <button type="button" class="btn btn-sm border py-0 px-2"
                                            style="font-size: 0.72rem; background: #fce7f3; color: #be185d;"
                                            @click="applyPreset('#fce7f3', '#be185d')">Розовый (Ингос / РЕСО)</button>
                                        <button type="button" class="btn btn-sm border py-0 px-2"
                                            style="font-size: 0.72rem; background: #e0f2fe; color: #0369a1;"
                                            @click="applyPreset('#e0f2fe', '#0369a1')">Голубой (ВСК)</button>
                                        <button type="button" class="btn btn-sm border py-0 px-2"
                                            style="font-size: 0.72rem; background: #f3e8ff; color: #7e22ce;"
                                            @click="applyPreset('#f3e8ff', '#7e22ce')">Фиолетовый (СОГАЗ)</button>
                                        <button type="button" class="btn btn-sm border py-0 px-2"
                                            style="font-size: 0.72rem; background: #ffedd5; color: #c2410c;"
                                            @click="applyPreset('#ffedd5', '#c2410c')">Оранжевый (Альфа /
                                            Югория)</button>
                                        <button type="button" class="btn btn-sm border py-0 px-2"
                                            style="font-size: 0.72rem; background: #dcfce7; color: #15803d;"
                                            @click="applyPreset('#dcfce7', '#15803d')">Зеленый (Сбер /
                                            Согласие)</button>
                                        <button type="button" class="btn btn-sm border py-0 px-2"
                                            style="font-size: 0.72rem; background: #f1f5f9; color: #334155;"
                                            @click="applyPreset('#f1f5f9', '#334155')">Серый (Прочее)</button>
                                    </div>
                                </div>

                                <!-- Контакты -->
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold text-muted">Телефон</label>
                                    <input v-model="form.phone" type="text" class="form-control"
                                        placeholder="+7 (999) 000-00-00" />
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold text-muted">Email</label>
                                    <input v-model="form.email" type="email" class="form-control"
                                        placeholder="curator@company.ru" />
                                </div>

                                <div class="col-12">
                                    <label for="insurance-company-address"
                                        class="form-label small fw-semibold text-muted">
                                        Адрес СК / отдела выплат
                                    </label>

                                    <input id="insurance-company-address" v-model="form.address" type="text"
                                        class="form-control" :class="{ 'is-invalid': errors.address }"
                                        placeholder="г. Москва, ул. Примерная, д. 1" />

                                    <div v-if="errors.address" class="invalid-feedback">
                                        {{ errors.address[0] }}
                                    </div>

                                    <div class="form-text">
                                        Этот адрес передаётся в печатные формы как адрес страховой.
                                        Проверьте, что он подходит для ваших документов.
                                    </div>
                                </div>

                                <!-- Основания для печатных форм -->
                                <div class="col-12">
                                    <div class="border rounded bg-light p-3">
                                        <div class="fw-bold text-dark mb-2">
                                            <i class="bi bi-file-earmark-text text-primary me-2"></i>
                                            Основания для документов
                                        </div>

                                        <div class="small text-muted mb-3">
                                            В маркер ${osn} подставляется текст, соответствующий
                                            типу убытка дела. Укажите основание полностью,
                                            включая номер и дату договора, если они необходимы.
                                        </div>

                                        <div class="mb-3">
                                            <label for="insurance-company-osn-osago"
                                                class="form-label small fw-semibold text-muted">
                                                Основание ОСАГО
                                            </label>

                                            <textarea id="insurance-company-osn-osago" v-model="form.osn_osago"
                                                class="form-control" :class="{ 'is-invalid': errors.osn_osago }"
                                                rows="3" maxlength="10000" placeholder="Договор № … от …"></textarea>

                                            <div v-if="errors.osn_osago" class="invalid-feedback">
                                                {{ errors.osn_osago[0] }}
                                            </div>
                                        </div>

                                        <div>
                                            <label for="insurance-company-osn-casco"
                                                class="form-label small fw-semibold text-muted">
                                                Основание КАСКО
                                            </label>

                                            <textarea id="insurance-company-osn-casco" v-model="form.osn_casco"
                                                class="form-control" :class="{ 'is-invalid': errors.osn_casco }"
                                                rows="3" maxlength="10000" placeholder="Договор № … от …"></textarea>

                                            <div v-if="errors.osn_casco" class="invalid-feedback">
                                                {{ errors.osn_casco[0] }}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <!-- Настройка согласованной суммы страховой компании -->
                                <div class="col-12">
                                    <div class="border rounded bg-light p-3">
                                        <div class="form-check form-switch">
                                            <input id="insurance-company-split-total" v-model="form.split_ic_total"
                                                class="form-check-input" type="checkbox" role="switch"
                                                :disabled="loading" :class="{ 'is-invalid': errors.split_ic_total }" />

                                            <label class="form-check-label fw-semibold text-dark"
                                                for="insurance-company-split-total">
                                                Делить итоговую сумму
                                            </label>
                                        </div>

                                        <div class="small text-muted mt-2">
                                            При включении согласованная сумма СК рассчитывается
                                            отдельно по ремонту и дефектовке.
                                        </div>

                                        <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                                            <template v-if="form.split_ic_total">
                                                <span class="badge bg-white text-dark border">
                                                    Ремонт
                                                </span>

                                                <span class="text-muted">+</span>

                                                <span class="badge bg-white text-dark border">
                                                    Дефектовка
                                                </span>

                                                <span class="text-muted">=</span>

                                                <span class="badge bg-primary">
                                                    Согласовано СК
                                                </span>
                                            </template>

                                            <span v-else class="badge bg-white text-secondary border">
                                                Единая согласованная сумма
                                            </span>
                                        </div>

                                        <div v-if="errors.split_ic_total" class="small text-danger mt-2">
                                            {{ errors.split_ic_total[0] }}
                                        </div>

                                        <div class="small text-muted mt-3">
                                            Настройка применяется к делам этой страховой компании.
                                            Уже введённые суммы автоматически не распределяются.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="modal-footer bg-light border-top py-2 px-4 d-flex justify-content-between">
                            <button type="button" class="btn btn-outline-secondary btn-sm" @click="closeModal"
                                :disabled="loading">
                                Отмена
                            </button>
                            <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold" :disabled="loading">
                                <span v-if="loading" class="spinner-border spinner-border-sm me-1"></span>
                                {{ isEdit ? 'Сохранить' : 'Создать' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue';
import axios from 'axios';

const emit = defineEmits(['saved']);

const modalRef = ref(null);
let bsModal = null;

const isEdit = ref(false);
const editingId = ref(null);
const loading = ref(false);

const generalError = ref('');
const errors = ref({});

const initialForm = {
    name: '',
    full_name: '',
    inn: '',
    kpp: '',

    bg_color: '#fce7f3',
    text_color: '#be185d',

    curator: '',
    phone: '',
    email: '',
    address: '',

    osn_osago: '',
    osn_casco: '',

    split_ic_total: false,
};

const form = reactive({ ...initialForm });

onMounted(() => {
    if (window.bootstrap && modalRef.value) {
        bsModal = new window.bootstrap.Modal(
            modalRef.value,
            {
                backdrop: 'static',
                keyboard: false,
            }
        );
    }
});

const applyPreset = (bg, text) => {
    if (loading.value) return;

    form.bg_color = bg;
    form.text_color = text;
};

const open = (item = null) => {
    if (loading.value) return;

    generalError.value = '';
    errors.value = {};

    /*
     * Не оставляем значения предыдущей СК,
     * если в новой записи поле отсутствует.
     */
    Object.assign(form, initialForm);

    isEdit.value = Boolean(item);
    editingId.value = item?.id ?? null;

    if (item) {
        form.name = item.name ?? '';
        form.full_name = item.full_name ?? '';
        form.inn = item.inn ?? '';
        form.kpp = item.kpp ?? '';

        form.bg_color = item.bg_color || initialForm.bg_color;
        form.text_color = item.text_color || initialForm.text_color;

        // Сохраняем совместимость с текущей схемой контактов.
        form.curator = item.curator || item.manager || '';
        form.phone = item.phone ?? '';
        form.email = item.email ?? '';
        form.address = item.address ?? '';

        form.osn_osago = item.osn_osago ?? '';
        form.osn_casco = item.osn_casco ?? '';

        form.split_ic_total = [
            true,
            1,
            '1',
        ].includes(item.split_ic_total);
    }

    bsModal?.show();
};

const closeModal = () => {
    if (loading.value) return;

    bsModal?.hide();
};

const nullableText = (value) => {
    const text = String(value ?? '').trim();

    return text === '' ? null : text;
};

const handleSubmit = async () => {
    if (loading.value) return;

    loading.value = true;
    generalError.value = '';
    errors.value = {};

    /*
     * Отправляем снимок формы, а не reactive-объект.
     * Пустые новые реквизиты сохраняем как NULL.
     */
    const payload = {
        ...form,

        name: String(form.name ?? '').trim(),

        full_name: nullableText(form.full_name),
        inn: nullableText(form.inn),
        kpp: nullableText(form.kpp),

        osn_osago: nullableText(form.osn_osago),
        osn_casco: nullableText(form.osn_casco),

        split_ic_total: form.split_ic_total === true,
    };

    try {
        if (isEdit.value) {
            await axios.put(
                `/api/admin/insurance-companies/${editingId.value}`,
                payload
            );
        } else {
            await axios.post(
                '/api/admin/insurance-companies',
                payload
            );
        }

        /*
         * Вызываем hide напрямую: closeModal()
         * блокирует закрытие, пока loading = true.
         */
        bsModal?.hide();

        emit('saved');
    } catch (err) {
        if (err.response?.status === 422) {
            errors.value = err.response.data.errors || {};

            generalError.value =
                'Проверьте заполненные поля.';
        } else {
            generalError.value =
                err.response?.data?.message
                || 'Ошибка сохранения страховой компании.';
        }
    } finally {
        loading.value = false;
    }
};

defineExpose({
    open,
    closeModal,
});
</script>