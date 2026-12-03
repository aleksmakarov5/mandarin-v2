<template><div>
 <!-- tabs[].applicationIds: ВСЕ дела вкладки, не только текущая страница пагинации. -->
 <button v-for="tab in tabs" :key="tab.key" type="button">{{tab.title}} <CaseChatBadge :application-ids="tab.applicationIds" /></button>
 <div v-for="item in rows" :key="item.id"><button type="button" @click="openCaseChat(item.id)">#{{item.id}} <CaseChatBadge :application-id="item.id" /></button></div>
</div></template>
<script setup>
import {CaseChatBadge,openCaseChat} from '../resources/js/case-chat';
defineProps({rows:Array,tabs:Array});
</script>
