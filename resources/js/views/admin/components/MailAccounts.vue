<template>
    <section class="card border-0 shadow-sm p-3">
        <h6>Почтовые ящики Яндекс</h6>
        <div v-if="error" class="alert alert-danger">{{ error }}</div>
        <form class="row g-2 mb-3" @submit.prevent="save">
            <div class="col-12 col-md-6 col-xl-3"><label>Филиал</label><select v-model="form.our_company_id" required class="form-select"><option value="">Выберите филиал</option><option v-for="branch in branches" :key="branch.id" :value="branch.id">{{ branch.name }}</option></select></div>
            <div class="col-12 col-md-6 col-xl-3"><label>Название</label><input v-model="form.name" required class="form-control"></div>
            <div class="col-12 col-md-6 col-xl-3"><label>Email</label><input v-model="form.email" required type="email" class="form-control"></div>
            <div class="col-12 col-md-6 col-xl-3"><label>Пароль приложения</label><input v-model="form.password" :required="!editing" type="password" autocomplete="new-password" class="form-control"></div>
            <label class="col-12 col-md-6 col-xl-3">Адрес отправителя (alias)<input v-model="form.from_email" type="email" class="form-control" placeholder="Если пусто — логин ящика"></label>
            <label class="col-12 col-md-6 col-xl-3">Папка исходящих (IMAP)<input v-model="form.sent_folder" required class="form-control"></label>
            <div class="col-12"><strong>IMAP</strong></div><label class="col-12 col-md-4">Сервер<input v-model="form.imap_host" required class="form-control"></label><label class="col-6 col-md-2">Порт<input v-model.number="form.imap_port" type="number" required class="form-control"></label><label class="col-6 col-md-2">Шифрование<select v-model="form.imap_encryption" class="form-select"><option>ssl</option><option>tls</option><option>starttls</option><option>notls</option></select></label>
            <div class="col-12"><strong>SMTP</strong></div><label class="col-12 col-md-4">Сервер<input v-model="form.smtp_host" required class="form-control"></label><label class="col-6 col-md-2">Порт<input v-model.number="form.smtp_port" type="number" required class="form-control"></label><label class="col-6 col-md-2">Шифрование<select v-model="form.smtp_encryption" class="form-select"><option>ssl</option><option>tls</option><option>starttls</option><option>notls</option></select></label>
            <div class="col-12 d-flex flex-wrap align-items-center gap-2"><label><input v-model="form.is_active" type="checkbox"> Активен</label><button class="btn btn-primary" :disabled="busy">Сохранить</button><button type="button" class="btn btn-outline-secondary" @click="reset">Отмена</button><button v-if="editing" type="button" class="btn btn-outline-info" :disabled="testing" @click="test('imap')">Проверить IMAP</button><button v-if="editing" type="button" class="btn btn-outline-info" :disabled="testing" @click="test('smtp')">Проверить SMTP</button></div>
        </form>
        <div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Ящик</th><th>Филиал</th><th>Активен</th><th></th></tr></thead><tbody><tr v-for="account in accounts" :key="account.id"><td>{{ account.name }}<br><small>{{ account.email }}</small></td><td>{{ branches.find(b => b.id === account.our_company_id)?.name }}</td><td>{{ account.is_active ? 'Да' : 'Нет' }}</td><td><button class="btn btn-sm btn-outline-primary" @click="edit(account)">Изменить</button></td></tr></tbody></table></div>
    </section>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';

const accounts = ref([]), branches = ref([]), error = ref(''), busy = ref(false), testing = ref(false), editing = ref(null);
const empty = () => ({ our_company_id: '', name: '', email: '', password: '', from_email: '', sent_folder: 'Sent', imap_host: 'imap.yandex.ru', imap_port: 993, imap_encryption: 'ssl', smtp_host: 'smtp.yandex.ru', smtp_port: 465, smtp_encryption: 'ssl', is_active: false });
const form = ref(empty());
function reset() { editing.value = null; form.value = empty(); }
function edit(account) { editing.value = account.id; form.value = { ...account, password: '' }; }
async function load() {
    try {
        const [a, b] = await Promise.all([axios.get('/api/admin/mail-accounts'), axios.get('/api/admin/our-companies')]);
        accounts.value = a.data.data;
        branches.value = b.data.data || b.data;
    } catch (e) { error.value = e.response?.data?.message || 'Не удалось загрузить настройки'; }
}
async function save() {
    busy.value = true; error.value = '';
    try {
        if (editing.value) await axios.put(`/api/admin/mail-accounts/${editing.value}`, form.value);
        else await axios.post('/api/admin/mail-accounts', form.value);
        reset(); await load();
    } catch (e) { error.value = e.response?.data?.message || 'Не удалось сохранить ящик'; }
    finally { busy.value = false; }
}
async function test(type) { testing.value = true; error.value = ''; try { const {data} = await axios.post(`/api/admin/mail-accounts/${editing.value}/test-${type}`); alert(type.toUpperCase() + ' подключение работает' + (data.folders ? `; папок: ${data.folders}` : '')); } catch (e) { error.value = e.response?.data?.message || `Ошибка ${type.toUpperCase()}`; } finally { testing.value = false; } }
onMounted(load);
</script>