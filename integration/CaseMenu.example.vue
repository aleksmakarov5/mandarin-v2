<template><button type="button" class="nav-link" @click="openCaseChat(applicationId)">Чат <CaseChatBadge :application-id="applicationId" /></button></template>
<script setup>
import {CaseChatBadge,openCaseChat} from '../resources/js/case-chat';
defineProps({applicationId:{type:[Number,String],required:true}});
</script>
