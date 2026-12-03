<template><span v-if="count" class="cc-badge" :aria-label="`${count} непрочитанных сообщений`">{{count>99?'99+':count}}</span></template>
<script>
import {chatState,countForCases,subscribeSummary} from './client';
export default {name:'CaseChatBadge',props:{applicationId:[Number,String],applicationIds:Array},computed:{count(){return this.applicationIds?countForCases(this.applicationIds):Number(chatState.byCase[String(this.applicationId)]||0);}},mounted(){this.unsubscribe=subscribeSummary();},beforeUnmount(){this.unsubscribe?.();}};
</script>
<style scoped>.cc-badge{display:inline-flex;align-items:center;justify-content:center;min-width:21px;height:21px;padding:0 5px;box-sizing:border-box;border-radius:50px;background:#1baf65;color:#fff;font:700 11px/1 system-ui;vertical-align:middle;box-shadow:0 0 0 2px #ffffffb3;margin-left:5px}</style>
