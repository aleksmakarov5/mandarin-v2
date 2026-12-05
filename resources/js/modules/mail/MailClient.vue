<template>
    <section class="mail-workspace" :class="{ 'mail-case': applicationId }">
        <aside v-if="!applicationId" class="mail-sidebar">
            <h5><i class="bi bi-envelope me-2"></i>Почта</h5>
            <div class="mail-profiles" aria-label="Почтовые ящики">
                <button type="button" class="mail-profile" :class="{ active: !account }" title="Все ящики" aria-label="Все ящики" :aria-pressed="!account" @click="selectAccount('')"><i class="bi bi-inboxes"></i><span v-if="allUnread > 0" class="mail-profile-badge">{{ allUnread > 99 ? '99+' : allUnread }}</span></button>
                <button v-for="a in accounts" :key="a.id" type="button" class="mail-profile" :class="{ active: account === a.id }"
                    :title="`${a.name} — ${a.email}`" :aria-label="`${a.name} — ${a.email}`" :aria-pressed="account === a.id" @click="selectAccount(a.id)">
                    {{ (a.name || a.email).trim().slice(0, 2).toUpperCase() }}
                    <span v-if="unreadForAccount(a.id) > 0" class="mail-profile-badge">{{ unreadForAccount(a.id) > 99 ? '99+' : unreadForAccount(a.id) }}</span>
                </button>
            </div>
            <div class="mail-address">{{ selectedAccountAddress || 'Все почтовые ящики' }}</div>
            <nav class="mail-folders" aria-label="Папки почты">
                <button v-for="f in visibleFolders" :key="f.value" type="button" :class="{ active: folder === f.value }" :aria-pressed="folder === f.value" @click="selectFolder(f.value)">
                    <i :class="f.value === 'INBOX' ? 'bi bi-inbox' : f.value === 'Sent' ? 'bi bi-send' : 'bi bi-folder2'" aria-hidden="true"></i>{{ f.label }}
                </button>
            </nav>
        </aside>
        <div class="mail-main">
        <div class="mail-controls">
        <h5 v-if="applicationId"><i class="bi bi-envelope me-2"></i>Переписка с СК</h5>
        <div v-if="error" class="alert alert-danger">{{ error }}</div>
        <Teleport :to="toolbarTarget || 'body'" :disabled="!toolbarTarget">
            <div class="mail-toolbar" :class="{ 'mb-2': !toolbarTarget }">
                <form class="mail-toolbar-search" role="search" @submit.prevent="searchAll">
                    <input v-model="search" type="search" class="form-control" :placeholder="applicationId ? 'Поиск по переписке' : 'Поиск по всей почте'" aria-label="Поиск писем">
                    <button type="submit" class="btn mail-tool" :disabled="loading" title="Поиск" aria-label="Поиск"><i class="bi bi-search" aria-hidden="true"></i></button>
                </form>
                <button v-if="account" type="button" class="btn mail-tool" :disabled="loading" title="Загрузить новые письма" aria-label="Загрузить новые письма" @click="sync(false)"><i class="bi bi-cloud-download" aria-hidden="true"></i></button>
                <button type="button" class="btn mail-tool" :disabled="loading" title="Обновить список" aria-label="Обновить список" @click="load(page)"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
                <button v-if="accounts.length" type="button" class="btn btn-primary" title="Новое письмо" aria-label="Новое письмо" @click="newMail()"><i class="bi bi-pencil-square" aria-hidden="true"></i></button>
                <button v-if="!applicationId" type="button" class="btn mail-tool" :disabled="!account" :title="account ? 'Адресная книга' : 'Выберите почтовый ящик для адресной книги'" aria-label="Адресная книга" :aria-expanded="Boolean(contactsOpen && account)" @click="contactsOpen = !contactsOpen"><i class="bi bi-person-lines-fill" aria-hidden="true"></i></button>
            </div>
        </Teleport>
        <MailContacts v-if="contactsOpen && account && !applicationId" :key="account" :account="Number(account)" />
        <form v-if="composeOpen" class="border rounded p-3 mb-3" @submit.prevent="send">
            <label v-if="templates.length" class="form-label w-100">Вид письма<select v-model="templateId" class="form-select" @change="applyTemplate"><option value="">Обычное письмо</option><option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
            <div class="row g-2 mb-2">
                <label class="col-12 col-md-6">Отправить из ящика<select v-model="senderAccount" required class="form-select"><option v-for="item in accounts" :key="item.id" :value="item.id">{{ item.name }} — {{ item.email }}</option></select></label>
                    <label v-if="recipients.length" class="col-12 col-md-6">Адресная книга<select class="form-select" @change="addRecipient"><option value="">Выберите контакт</option><option v-for="item in recipients" :key="item.id" :value="item.email">{{ item.name }} — {{ item.email }}</option></select></label>
            </div>
            <div class="row g-2"><div class="col-12 col-lg-6"><input v-model="compose.to" required class="form-control" placeholder="Получатели через запятую" aria-label="Получатели"></div><div class="col-12 col-lg-6"><input v-model="compose.subject" required class="form-control" placeholder="Тема" aria-label="Тема"></div><div class="col-12"><textarea v-model="compose.body" required rows="6" class="form-control" placeholder="Текст письма" aria-label="Текст письма"></textarea></div><div class="col-12 d-flex gap-2"><button class="btn btn-primary" :disabled="sending">Отправить</button><button type="button" class="btn btn-outline-secondary" @click="composeOpen=false">Отмена</button></div></div>
            <div class="mt-2"><label class="form-label small">Файлы с компьютера <input type="file" multiple class="form-control" @change="compose.files = [...$event.target.files]"></label><div v-if="replyApplication" class="small"><strong>Документы дела:</strong><p v-if="!matchingDocuments.length" class="text-muted">Нет доступных файлов выбранного типа</p><label v-for="file in matchingDocuments" :key="file.id" class="d-block text-break"><input v-model="compose.documentFiles" type="checkbox" :value="file.id"> {{ file.name }} ({{ Math.ceil(file.size / 1024) }} КБ)</label></div></div>
        </form>
        </div>
        <div class="mail-panes">
            <div class="col-12 col-lg-5" :class="{'d-none d-lg-block': selected}">
                <div v-if="loading" class="text-muted">Загрузка…</div>
                <div v-else-if="!messages.length" class="text-muted">Нет писем</div>
                <article v-for="m in messages" :key="m.id" class="mail-row" :class="[m.application_id ? (m.is_outgoing ? 'mail-linked-out' : 'mail-linked-in') : '', { 'mail-current': selected?.id === m.id }]">
                    <button type="button" class="mail-row-open" :class="{'fw-bold': !m.is_read}" @click="open(m)">
                        <span class="text-truncate d-block">{{ m.subject || '(Без темы)' }}</span>
                        <small class="d-block text-truncate">{{ m.sender }} · {{ date(m.message_date) }}</small>
                    </button>
                    <RouterLink v-if="m.application_id && !applicationId" class="btn mail-tool" :title="`Перейти к делу №${m.application_id}`" :aria-label="`Перейти к делу №${m.application_id}`" :to="caseLink(m)"><i class="bi bi-box-arrow-up-right"></i></RouterLink>
                    <button v-else-if="!m.application_id && !applicationId" type="button" class="btn mail-tool" title="Привязать письмо к делу" aria-label="Привязать письмо к делу" @click="open(m, true)"><i class="bi bi-link-45deg"></i></button>
                </article>
                <div class="d-flex align-items-center gap-2 mt-2"><button class="btn btn-sm btn-outline-secondary" :disabled="page <= 1" @click="load(page - 1)">Назад</button><span>{{ page }} / {{ lastPage }}</span><button class="btn btn-sm btn-outline-secondary" :disabled="page >= lastPage" @click="load(page + 1)">Далее</button></div>
                <button v-if="!applicationId" class="btn btn-outline-primary w-100 mt-2" :disabled="loading || !account" @click="sync(true)">Загрузить ещё 5 писем из входящих</button>
                <div v-if="notice" class="small text-muted mt-2">{{ notice }}</div>
            </div>
            <div class="col-12 col-lg-7" :class="{'d-none d-lg-block': !selected}"><div class="mail-reader">
                <template v-if="selected">
                    <button class="btn btn-sm btn-outline-secondary mb-2" @click="selected = null">К списку</button>
                    <h6 class="text-break">{{ selected.subject }}</h6><div class="small text-break">От: {{ selected.sender }}</div><div class="small text-break">Кому: {{ selected.recipients }}</div>
                    <div class="d-flex flex-wrap gap-2 my-2"><button class="btn btn-sm btn-outline-primary" @click="mark(!selected.is_read)">{{ selected.is_read ? 'Отметить непрочитанным' : 'Отметить прочитанным' }}</button><RouterLink v-if="selected.application_id && !applicationId" class="btn btn-sm btn-outline-primary" :to="{name: 'applications.correspondence', params: {id: selected.application_id}}">К делу</RouterLink></div>
                    <div class="small text-muted mb-2">Разбор: {{ selected.parser || 'не выполнен' }}<span v-if="selected.parse_error" class="text-danger ms-2">{{ selected.parse_error }}</span></div>
                    <button v-if="!selected.is_outgoing && !selected.application_id && !applicationId" class="btn mail-tool mb-2" title="Повторно разобрать" aria-label="Повторно разобрать" @click="reparse" :disabled="reparsing"><i class="bi bi-arrow-repeat"></i></button>
                    <button v-if="!selected.is_outgoing && !applicationId" class="btn mail-tool mb-2 ms-1" title="Журнал разбора" aria-label="Журнал разбора" @click="loadParseAttempts"><i class="bi bi-journal-text"></i></button>
                    <div v-if="parseAttempts.length" class="small border rounded p-2 mb-2"><div v-for="attempt in parseAttempts" :key="attempt.id"><span :class="attempt.status === 'matched' ? 'text-success' : 'text-muted'">{{ attempt.created_at }} — {{ attempt.parser || 'без правила' }} — {{ attempt.status }}</span><span v-if="attempt.error" class="text-danger">: {{ attempt.error }}</span></div></div>
                    <button v-if="!selected.is_outgoing && accounts.some(item => item.id === selected.mail_account_id)" class="btn mail-tool mb-2 ms-1" title="Ответить" aria-label="Ответить" @click="newMail(selected)"><i class="bi bi-reply"></i></button>
                    <form v-if="!selected.application_id && !applicationId" class="d-flex flex-wrap gap-2 mb-3" @submit.prevent="attach">
                        <input ref="caseInput" v-model="attachId" type="number" min="1" required class="form-control w-auto" placeholder="Номер дела" aria-label="Номер дела">
                        <button class="btn mail-tool" title="Прикрепить к делу" aria-label="Прикрепить к делу" :disabled="attaching"><i class="bi bi-link-45deg"></i></button>
                    </form>
                    <div class="border-top pt-3 mail-body">{{ selected.body_text }}</div>
                    <div v-if="selected.attachments?.length" class="border-top mt-3 pt-2">
                        <h6>Вложения</h6>
                        <button v-for="file in selected.attachments" :key="file.id" class="btn btn-outline-secondary text-break text-start m-1" @click="download(file)"><i class="bi bi-paperclip me-1"></i>{{ file.name }} ({{ Math.ceil(file.size / 1024) }} КБ)</button>
                    </div>
                </template>
                <div v-else class="mail-empty"><i class="bi bi-envelope-open" aria-hidden="true"></i><span>Выберите письмо</span></div>
            </div></div>
        </div>
        </div>
    </section>
</template>
<script setup>
import { computed, nextTick, ref, watch, onMounted } from 'vue';
import axios from 'axios';
import MailContacts from './MailContacts.vue';
const contactsOpen = ref(false);
const composeOpen = ref(false), sending = ref(false);
const compose = ref({to: '', subject: '', body: '', files: [], documentFiles: []});
const senderAccount = ref(null), recipients = ref([]), replyApplication = ref(null);
const documents = ref([]);
const templates = ref([]);
const templateId = ref('');
const activeTemplate = computed(() => templates.value.find(t => t.id === templateId.value));
const matchingDocuments = computed(() => {
    const type = activeTemplate.value?.document_type_id;
    return type ? documents.value.filter(file => Number(file.document_type_id) === Number(type)) : documents.value;
});
function applyTemplate() {
    const template = activeTemplate.value;
    compose.value.documentFiles = [];
    if (!template) return;
    if (template.recipient) compose.value.to = template.recipient;
    compose.value.subject = template.subject;
    compose.value.body = template.body;
}
const props = defineProps({ applicationId: Number, toolbarTarget: { type: Object, default: null } });
const accounts = ref([]), folders = ref([]), messages = ref([]), selected = ref(null);
const account = ref(''), folder = ref(''), search = ref(''), error = ref(''), loading = ref(false), page = ref(1), lastPage = ref(1);
const notice = ref('');
const attachId = ref(''), attaching = ref(false);
const caseInput = ref(null);
const caseLink = item => ({ name: 'applications.correspondence', params: { id: item.application_id } });
function selectAccount(id) { account.value = id; changeAccount(); }
function selectFolder(value) { folder.value = value; selected.value = null; ++selection; load(1); }
const reparsing = ref(false);
const parseAttempts = ref([]);
let sequence = 0, selection = 0;
const date = value => value ? new Date(value).toLocaleString('ru-RU') : '';
const selectedAccount = computed(() => accounts.value.find(a => Number(a.id) === Number(account.value)) || null);
const selectedAccountAddress = computed(() => selectedAccount.value?.from_email || selectedAccount.value?.email || '');
const allUnread = computed(() => messages.value.filter(m => !m.is_read && !m.is_outgoing).length);
const unreadForAccount = id => messages.value.filter(m => Number(m.mail_account_id) === Number(id) && !m.is_read && !m.is_outgoing).length;
const visibleFolders = computed(() => {
    const common = [{ value: '', label: 'Все папки' }, { value: 'INBOX', label: 'Входящие' }, { value: 'Sent', label: 'Отправленные' }];
    return account.value ? [...common, ...folders.value.filter(f => !['INBOX', 'Sent'].includes(f)).map(f => ({ value: f, label: f }))] : common;
});
async function load(p) {
    const request = ++sequence; loading.value = true; error.value = '';
    try {
        const {data} = await axios.get('/api/mail/messages', {params: {account: account.value || undefined, folder: folder.value || undefined, application: props.applicationId || undefined, search: search.value || undefined, page: p}});
        if (request !== sequence) return;
        messages.value = data.data; page.value = data.current_page; lastPage.value = data.last_page;
    } catch (e) { if (request === sequence) error.value = e.response?.data?.message || 'Ошибка загрузки писем'; }
    finally { if (request === sequence) loading.value = false; }
}
async function changeAccount() {
    const id = account.value; folder.value = ''; folders.value = []; selected.value = null; ++selection;
    try { if (id) { const {data} = await axios.get(`/api/mail/accounts/${id}/folders`); if (account.value === id) folders.value = data.data; } }
    catch (e) { error.value = e.response?.data?.message || 'Ошибка загрузки папок'; }
    await load(1);
}
async function open(m, attachToCase = false) {
    attachId.value = '';
    parseAttempts.value = [];
    const request = ++selection;
    try {
        const {data} = await axios.get(`/api/mail/messages/${m.id}`);
        if (request !== selection) return;
        selected.value = data.data;
        if (attachToCase) { await nextTick(); caseInput.value?.focus(); }
    }
    catch (e) { error.value = e.response?.data?.message || 'Ошибка открытия письма'; }
}
async function loadParseAttempts() {
    if (!selected.value) return;
    try { parseAttempts.value = (await axios.get(`/api/mail/messages/${selected.value.id}/parse-attempts`)).data.data; }
    catch (e) { error.value = 'Не удалось загрузить журнал разбора'; }
}
async function download(file) {
    const id = selected.value?.id;
    if (!id) return;
    try {
        const {data} = await axios.get(`/api/mail/messages/${id}/attachments/${file.id}`, {responseType: 'blob'});
        const url = URL.createObjectURL(data);
        const link = document.createElement('a');
        link.href = url;
        link.download = file.name;
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (e) { error.value = 'Не удалось скачать вложение'; }
}
async function reparse() {
    if (!selected.value || reparsing.value) return;
    reparsing.value = true; error.value = '';
    try { await axios.post(`/api/mail/messages/${selected.value.id}/reparse`); notice.value = 'Письмо поставлено в очередь на повторный разбор'; await loadParseAttempts(); }
    catch (e) { error.value = e.response?.data?.message || 'Не удалось повторно разобрать письмо'; }
    finally { reparsing.value = false; }
}
async function attach() {
    const id = selected.value?.id;
    if (!id || attaching.value) return;
    attaching.value = true;
    error.value = '';
    try {
        const {data} = await axios.post(`/api/mail/messages/${id}/attach`, {application_id: Number(attachId.value)});
        if (selected.value?.id === id) selected.value = data.data;
        await load(page.value);
    } catch (e) { error.value = e.response?.data?.message || 'Не удалось прикрепить письмо'; }
    finally { attaching.value = false; }
}
function newMail(message = null) {
    if (sending.value) return;
    senderAccount.value = message?.mail_account_id || account.value || accounts.value[0]?.id;
    const from = message?.sender || '';
    const address = from.match(/<([^<>]+)>/)?.[1] || from;
    const subject = message?.subject || '(Без темы)';
    compose.value = {to: address, subject: message ? (/^re:/i.test(subject) ? subject : `Re: ${subject}`) : '', body: '', files: [], documentFiles: []};
    replyApplication.value = props.applicationId || message?.application_id || null;
    documents.value = [];
    const caseId = replyApplication.value;
    templates.value = [];
    templateId.value = '';
    if (caseId) axios.get(`/api/mail/applications/${caseId}/templates`).then(({data}) => { if (replyApplication.value === caseId) templates.value = data.data; }).catch(() => { if (replyApplication.value === caseId) error.value = 'Не удалось загрузить шаблоны писем'; });
    if (caseId) axios.get(`/api/mail/applications/${caseId}/contacts`).then(({data}) => { if (replyApplication.value === caseId) recipients.value = data.data; }).catch(() => { if (replyApplication.value === caseId) error.value = 'Не удалось загрузить адресную книгу'; });
    if (caseId) axios.get(`/api/mail/applications/${caseId}/documents`).then(({data}) => { if (replyApplication.value === caseId) documents.value = data.data; }).catch(() => { if (replyApplication.value === caseId) error.value = 'Не удалось загрузить документы дела'; });
    composeOpen.value = true;
}
function addRecipient(event) {
    const value = event.target.value;
    if (!value) return;
    compose.value.to = [...new Set([...compose.value.to.split(',').map(v => v.trim()).filter(Boolean), value])].join(', ');
    event.target.value = '';
}
watch(senderAccount, async (id, _, onCleanup) => {
    recipients.value = [];
    if (!id) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try { recipients.value = (await axios.get(`/api/mail/accounts/${id}/contacts`, {signal: controller.signal})).data.data; }
    catch (e) { if (!controller.signal.aborted) error.value = e.response?.data?.message || 'Не удалось загрузить контакты'; }
});
async function send() {
    if (sending.value || !senderAccount.value) return;
    sending.value = true; error.value = '';
    try {
        const payload = new FormData();
        payload.append('account', Number(senderAccount.value));
        if (props.applicationId || replyApplication.value) payload.append('application_id', props.applicationId || replyApplication.value);
        payload.append('subject', compose.value.subject); payload.append('body', compose.value.body);
        compose.value.to.split(',').map(v => v.trim()).filter(Boolean).forEach(v => payload.append('to[]', v));
        compose.value.documentFiles.forEach(v => payload.append('document_files[]', v)); compose.value.files.forEach(v => payload.append('files[]', v));
        const { data } = await axios.post('/api/mail/send', payload);
        compose.value = {to: '', subject: '', body: '', files: [], documentFiles: []};
        composeOpen.value = false;
        await load(1);
        notice.value = data.warning || 'Письмо отправлено и сохранено на Яндексе';
    } catch (e) { error.value = e.response?.data?.message || 'Не удалось отправить письмо'; }
    finally { sending.value = false; }
}
async function mark(value) {
    const id = selected.value.id;
    try { const {data} = await axios.patch(`/api/mail/messages/${id}/read`, {is_read: value}); if (selected.value?.id === id) selected.value = data.data; await load(page.value); }
    catch (e) { error.value = e.response?.data?.message || 'Ошибка обновления письма'; }
}
async function sync(older = false) {
    if (!account.value || syncInProgress) return;
    syncInProgress = true;
    loading.value = true; error.value = '';
    try {
        const id = account.value;
        const base = `/api/mail/accounts/${id}/sync`;
        const { data } = await axios.post(base, {older, folder: folder.value || null});
        notice.value = 'Загрузка поставлена в очередь';
        for (let attempt = 0; attempt < 100 && account.value === id; attempt++) {
            await new Promise(resolve => setTimeout(resolve, 3000));
            if (account.value !== id) return;
            const { data: state } = await axios.get(`${base}/${data.token}`);
            if (state.status === 'failed') { error.value = state.message; notice.value = ''; return; }
            if (state.status === 'done') { notice.value = `Обработано писем: ${state.saved}`; await load(1); return; }
        }
        notice.value = 'Загрузка ещё не завершена. Проверьте, запущен ли обработчик очереди mail, затем обновите список.';
    }
    catch (e) {
        const wait = Number(e.response?.headers?.['retry-after']);
        error.value = e.response?.status === 429
            ? `Слишком много запросов. Повторите загрузку через ${wait > 0 ? wait : 60} сек.`
            : e.response?.data?.message || 'Ошибка синхронизации';
    }
    finally { syncInProgress = false; loading.value = false; }
}
let syncInProgress = false;
async function searchAll() {
    if (props.applicationId || !search.value.trim()) { await load(1); return; }
    account.value = ''; folder.value = ''; folders.value = []; selected.value = null; ++selection;
    loading.value = true; notice.value = '';
    try {
        const {data} = await axios.post('/api/mail/search', {search: search.value.trim()});
        await load(1);
        notice.value = data.failed_accounts ? `Не удалось проверить ящиков: ${data.failed_accounts}` : `Дополнительно найдено писем: ${data.saved}`;
    } catch (e) { await load(1); error.value = e.response?.data?.message || 'Поиск на сервере недоступен; показаны локальные письма'; }
    finally { loading.value = false; }
}
async function loadAccounts() {
    const id = props.applicationId;
    accounts.value = [];
    try {
        const {data} = await axios.get('/api/mail/accounts', {params: {application: id || undefined}});
        if (id === props.applicationId) accounts.value = data.data;
    } catch (e) { if (id === props.applicationId) error.value = e.response?.data?.message || 'Ошибка загрузки ящиков'; }
}
watch(() => props.applicationId, () => { ++selection; selected.value = null; messages.value = []; composeOpen.value = false; load(1); loadAccounts(); });
onMounted(() => { load(1); loadAccounts(); });
</script>
<style scoped>
.mail-workspace { display: grid; grid-template-columns: minmax(180px, 215px) minmax(0, 1fr); gap: 14px; min-height: 100%; padding: 0; background: transparent; color: #243044; }
.mail-workspace.mail-case { grid-template-columns: minmax(0, 1fr); }
.mail-sidebar { align-self: start; min-width: 0; padding: 18px 12px; border-radius: 18px; color: #f8fafc; background: rgb(30 41 59 / 91%); backdrop-filter: blur(18px); box-shadow: 0 10px 28px #1e293b24; }
.mail-profiles { display: flex; align-items: center; min-height: 48px; padding-left: 8px; }
.mail-profile { position: relative; z-index: 1; width: 42px; height: 42px; margin-left: -8px; border-radius: 50%; border: 2px solid #334155; color: inherit; background: #475569; box-shadow: 0 3px 8px #02061755; transition: transform .15s ease, z-index .15s ease; }
.mail-profile:hover, .mail-profile.active { z-index: 10; transform: translateY(-5px) scale(1.12); border-color: #fdba74; background: #64748b; }
.mail-profile-badge { position: absolute; top: -8px; right: -7px; min-width: 18px; padding: 1px 5px; border-radius: 99px; color: white; background: #dc2626; font: 700 10px/16px system-ui; box-shadow: 0 1px 3px #0005; }
.mail-address { font-size: .8rem; margin: 10px 0 16px; overflow-wrap: anywhere; }
.mail-folders { display: grid; }
.mail-folders button { border: 0; border-radius: 10px; background: transparent; color: inherit; text-align: left; padding: 8px; overflow-wrap: anywhere; }
.mail-folders button:hover, .mail-folders button.active { background: #ffffff20; }
.mail-main { display: flex; flex-direction: column; gap: 10px; min-width: 0; min-height: 0; }
.mail-controls { min-height: 0; max-height: 55%; overflow: auto; color: #243044; }
.mail-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.mail-toolbar-search { display: flex; flex: 1 1 160px; min-width: 0; gap: 6px; }
.mail-toolbar-search .form-control { min-width: 0; }
.mail-controls :is(.form-control, .btn-outline-secondary, .btn-outline-primary, .btn-outline-success) { background-color: #fff; }
.mail-controls > :is(form, section) { background: rgb(255 255 255 / 90%); }
.mail-panes { display: grid; grid-template-columns: minmax(0, 36fr) minmax(0, 64fr); gap: 12px; flex: 1; min-height: 0; }
.mail-panes > :is(.col-lg-5, .col-lg-7) { width: auto; min-width: 0; min-height: 0; overflow: auto; overscroll-behavior: contain; padding: 10px; border: 1px solid #ffffffb3; border-radius: 16px; background: rgb(255 255 255 / 88%); box-shadow: 0 8px 22px #1e293b12; scrollbar-color: transparent transparent; scrollbar-width: thin; }
.mail-panes > :is(.col-lg-5, .col-lg-7):hover, .mail-panes > :is(.col-lg-5, .col-lg-7):focus-within { scrollbar-color: #94a3b8 transparent; }
.mail-panes > :is(.col-lg-5, .col-lg-7)::-webkit-scrollbar { width: 8px; height: 8px; }
.mail-panes > :is(.col-lg-5, .col-lg-7)::-webkit-scrollbar-thumb { background: transparent; border-radius: 99px; }
.mail-panes > :is(.col-lg-5, .col-lg-7):hover::-webkit-scrollbar-thumb, .mail-panes > :is(.col-lg-5, .col-lg-7):focus-within::-webkit-scrollbar-thumb { background: #94a3b8; }
.mail-row { display: flex; align-items: center; gap: 4px; min-width: 0; margin-bottom: 6px; padding: 5px; border-radius: 12px; background: #fff; border: 1px solid #dce3eb; }
.mail-linked-in { background: #e4f3ff; border-color: #a8d4f5; }
.mail-linked-out { background: #e3f7eb; border-color: #a8d8bb; }
.mail-current, .mail-row:hover { border-color: #ea580c; }
.mail-row-open { flex: 1; min-width: 0; text-align: left; padding: 6px; background: transparent; border: 0; color: inherit; }
.mail-tool { flex-shrink: 0; background: #fff9f3; color: #9a3412; border: 1px solid #fed7aa; }
.mail-tool:hover { background: #ffedd5; color: #7c2d12; }
.mail-reader { min-height: 100%; padding: 6px; background: #ffffff; border-radius: 12px; }
.mail-empty { display: grid; place-content: center; text-align: center; gap: 8px; min-height: 170px; color: #64748b; }
.mail-empty i { font-size: 2rem; }
.mail-body { white-space: pre-wrap; overflow-wrap: anywhere; }
@media (max-width: 991.98px) { .mail-workspace { grid-template-columns: minmax(0, 1fr); grid-template-rows: auto minmax(0, 1fr); } .mail-workspace.mail-case { grid-template-rows: minmax(0, 1fr); } .mail-panes { grid-template-columns: minmax(0, 1fr); } .mail-folders { display: flex; flex-wrap: wrap; } }
@media (max-width: 575.98px) { .mail-workspace { gap: 8px; } .mail-sidebar { padding: 12px; } }
</style>