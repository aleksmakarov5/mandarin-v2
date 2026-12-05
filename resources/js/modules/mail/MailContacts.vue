<template>
    <section class="border rounded p-3 mb-3">
        <h6>Адресная книга</h6>
        <div v-if="error" class="alert alert-danger">{{ error }}</div>
        <form class="row g-2 mb-3" @submit.prevent="save">
            <div class="col-12 col-md-6 col-xl-3"><input v-model="form.name" required maxlength="255" class="form-control" placeholder="Имя" aria-label="Имя"></div>
            <div class="col-12 col-md-6 col-xl-3"><input v-model="form.email" required type="email" class="form-control" placeholder="Email" aria-label="Email"></div>
            <div class="col-12 col-md-6 col-xl-3"><input v-model="form.organization" class="form-control" placeholder="Организация" aria-label="Организация"></div>
            <div class="col-12 col-md-6 col-xl-3"><input v-model="form.phone" class="form-control" placeholder="Телефон" aria-label="Телефон"></div>
            <div class="col-12 d-flex gap-2"><button class="btn btn-primary" :disabled="busy">{{ editing ? 'Сохранить' : 'Добавить' }}</button><button type="button" class="btn btn-outline-secondary" @click="reset">Отмена</button></div>
        </form>
        <input v-model="search" class="form-control mb-2" placeholder="Поиск контактов" aria-label="Поиск контактов">
        <div class="table-responsive"><table class="table align-middle"><tbody><tr v-for="contact in filtered" :key="contact.id"><td>{{ contact.name }}<br><small>{{ contact.organization }}</small></td><td>{{ contact.email }}<br><small>{{ contact.phone }}</small></td><td><button class="btn btn-sm btn-outline-primary me-1" @click="edit(contact)">Изменить</button><button class="btn btn-sm btn-outline-danger" :disabled="busy" @click="remove(contact)">Удалить</button></td></tr></tbody></table></div>
    </section>
</template>
<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
const props = defineProps({ account: { type: Number, required: true } });
const contacts = ref([]), error = ref(''), search = ref(''), busy = ref(false), editing = ref(null);
const empty = () => ({ name: '', email: '', organization: '', phone: '', insurance_company_id: null, city_id: null });
const form = ref(empty());
const filtered = computed(() => contacts.value.filter(c => [c.name,c.email,c.organization,c.phone].some(v => String(v ?? '').toLowerCase().includes(search.value.toLowerCase()))));
const base = () => `/api/mail/accounts/${props.account}/contacts`;
function reset() { editing.value = null; form.value = empty(); }
function edit(c) { editing.value = c.id; form.value = { name:c.name,email:c.email,organization:c.organization,phone:c.phone }; }
async function load() {
    const account = props.account;
    try { const {data} = await axios.get(base()); if (account === props.account) contacts.value = data.data; }
    catch (e) { error.value = e.response?.data?.message || 'Ошибка загрузки контактов'; }
}
async function save() {
    busy.value = true; error.value = '';
    try { if (editing.value) await axios.put(`${base()}/${editing.value}`,form.value); else await axios.post(base(),form.value); reset(); await load(); }
    catch (e) { error.value = e.response?.data?.message || 'Ошибка сохранения контакта'; }
    finally { busy.value = false; }
}
async function remove(c) {
    if (!confirm('Удалить контакт?')) return;
    busy.value = true;
    try { await axios.delete(`${base()}/${c.id}`); await load(); }
    catch (e) { error.value = e.response?.data?.message || 'Ошибка удаления контакта'; }
    finally { busy.value = false; }
}
watch(() => props.account, () => { reset(); contacts.value = []; load(); }, { immediate:true });
</script>