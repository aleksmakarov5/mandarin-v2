<template>
    <section class="card p-3 my-3">
        <div class="d-flex justify-content-between"><h6>Шаблоны писем — {{ company.name }}</h6><button class="btn-close" aria-label="Закрыть" @click="$emit('close')"></button></div>
        <div v-if="error" class="alert alert-danger">{{ error }}</div>
        <form class="row g-2" @submit.prevent="save">
            <label class="col-12 col-md-6">Вид письма<input v-model="form.name" required class="form-control"></label>
            <label class="col-12 col-md-6">Получатели по умолчанию<input v-model="form.recipient" class="form-control" placeholder="email1@example.ru, email2@example.ru"></label>
            <label class="col-12">Тема<input v-model="form.subject" required class="form-control"></label>
            <label class="col-12">Текст<textarea v-model="form.body" required rows="4" class="form-control"></textarea></label>
            <small class="text-muted">Переменные: {case_id}, {claim}, {vin}</small>
            <label class="col-12 col-md-6">Тип документа<select v-model="form.document_type_id" class="form-select"><option :value="null">Без типа</option><option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
            <div class="col-12"><button class="btn btn-primary me-2" :disabled="busy">Сохранить</button><button type="button" class="btn btn-outline-secondary" @click="reset">Новый</button></div>
        </form>
        <div v-for="t in templates" :key="t.id" class="border-top mt-2 pt-2 d-flex flex-wrap gap-2 align-items-center"><span class="flex-grow-1 text-break">{{ t.name }} — {{ t.recipient || 'Адрес не задан' }}</span><button class="btn btn-sm btn-outline-primary" @click="form = {...t}">Изменить</button><button class="btn btn-sm btn-outline-danger" :disabled="busy" @click="remove(t)">Удалить</button></div>
    </section>
</template>
<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';
const props = defineProps({ company: {type:Object, required:true} });
defineEmits(['close']);
const empty = () => ({name:'',recipient:'',subject:'',body:'',document_type_id:null});
const form = ref(empty()), templates = ref([]), types = ref([]), error = ref(''), busy = ref(false);
const base = `/api/admin/insurance-companies/${props.company.id}/mail-templates`;
function reset(){ form.value = empty(); }
async function load(){try{const {data}=await axios.get(base);templates.value=data.data;types.value=data.types;}catch(e){error.value=e.response?.data?.message||'Ошибка загрузки';}}
async function save(){busy.value=true;error.value='';try{if(form.value.id) await axios.put(`${base}/${form.value.id}`,form.value);else await axios.post(base,form.value);reset();await load();}catch(e){error.value=e.response?.data?.message||'Ошибка сохранения';}finally{busy.value=false;}}
async function remove(t){if(!confirm('Удалить шаблон?'))return;busy.value=true;try{await axios.delete(`${base}/${t.id}`);reset();await load();}catch(e){error.value=e.response?.data?.message||'Ошибка удаления';}finally{busy.value=false;}}
onMounted(load);
</script>