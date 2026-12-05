<template>
    <Teleport to="body">
        <dialog ref="dialog" class="mail-dialog" aria-labelledby="mail-window-title" @close="$emit('close')">
            <header class="mail-dialog-header">
                <strong id="mail-window-title"><i class="bi bi-envelope me-2" aria-hidden="true"></i>Почта</strong>
                <div ref="headerToolbar" class="mail-dialog-toolbar"></div>
                <button type="button" class="mail-close" aria-label="Закрыть почту" title="Закрыть почту" autofocus @click="dialog?.close()"><i class="bi bi-x-lg"></i></button>
            </header>
            <div class="mail-dialog-content">
                <MailClient v-if="initialized && headerToolbar" :toolbar-target="headerToolbar" />
            </div>
        </dialog>
    </Teleport>
</template>

<script setup>
import { defineAsyncComponent, ref, watch } from 'vue';

const MailClient = defineAsyncComponent(() => import('./MailClient.vue'));
const props = defineProps({ open: Boolean });
defineEmits(['close']);
const dialog = ref(null);
const headerToolbar = ref(null);
const initialized = ref(false);

watch([() => props.open, dialog], ([open, element]) => {
    if (!element) return;
    if (open && !element.open) {
        initialized.value = true;
        element.showModal();
    } else if (!open && element.open) {
        element.close();
    }
}, { flush: 'post' });
</script>

<style scoped>
.mail-dialog {
    width: min(1500px, calc(100% - 32px));
    height: min(900px, calc(100dvh - 32px));
    max-width: none;
    max-height: none;
    padding: 0;
    border: 0;
    border-radius: 16px;
    background: transparent;
    color: var(--bs-body-color, #212529);
}
.mail-dialog[open] { display: flex; flex-direction: column; gap: 10px; }
.mail-dialog::backdrop { background: rgb(255 255 255 / 8%); backdrop-filter: blur(7px); }
.mail-dialog-header { flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; min-height: 56px; padding: 10px 16px; border: 1px solid rgb(255 255 255 / 70%); border-radius: 16px; color: #243044; background: rgb(255 255 255 / 86%); backdrop-filter: blur(16px); box-shadow: 0 8px 24px rgb(15 23 42 / 12%); }
.mail-close { display: inline-grid; place-items: center; width: 34px; height: 34px; border: 1px solid #cbd5e1; border-radius: 10px; color: #9a3412; background: #fff7ed; }
.mail-close:hover { color: #7c2d12; background: #ffedd5; }
.mail-dialog-header { gap: 12px; }
.mail-dialog-toolbar { flex: 1; min-width: 0; }
.mail-close { flex-shrink: 0; }
.mail-dialog-content { flex: 1; min-height: 0; }
.mail-dialog-content :deep(.mail-workspace) { height: 100%; min-height: 0; grid-template-rows: minmax(0, 1fr); }
.mail-dialog-content :deep(.mail-sidebar) { min-height: 0; max-height: 100%; overflow: auto; }

@media (max-width: 991.98px) {
    .mail-dialog-content :deep(.mail-workspace) { grid-template-rows: fit-content(40%) minmax(0, 1fr); }
}

@media (max-width: 767.98px) {
    .mail-dialog { width: calc(100% - 12px); height: calc(100dvh - 12px); }
    .mail-dialog-header { flex-wrap: wrap; gap: 8px; }
    .mail-dialog-toolbar { flex-basis: 100%; order: 1; }
}
</style>