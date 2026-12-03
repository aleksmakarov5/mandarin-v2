<template><CaseChat ref="chat" :application-id="caseId" :show-trigger="false" /></template>
<script>
import CaseChat from './CaseChat.vue';
export default {name:'CaseChatHost',components:{CaseChat},data:()=>({caseId:null}),mounted(){this.listener=async e=>{this.caseId=Number(e.detail.applicationId);await this.$nextTick();await this.$refs.chat.open(e.detail.messageId);};window.addEventListener('case-chat:open',this.listener);},beforeUnmount(){window.removeEventListener('case-chat:open',this.listener);}};
</script>
