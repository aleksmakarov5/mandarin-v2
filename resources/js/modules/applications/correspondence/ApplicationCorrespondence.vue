<template><MailClient :application-id="applicationId" /></template>
<script setup>
import MailClient from '../../mail/MailClient.vue';
defineProps({ applicationId: { type: Number, required: true } });
</script>
