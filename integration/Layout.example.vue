<template><div><header><CaseChatNotifications /></header><RouterView /><CaseChatHost /></div></template>
<script setup>
// Пример: перенести два компонента в существующий постоянный layout, НЕ заменять layout целиком.
import {CaseChatHost,CaseChatNotifications} from '../resources/js/case-chat';
</script>
