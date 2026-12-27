<script setup lang="ts">
/** A popup that is open as long as it is on the page: use it with v-if. */
const props = defineProps<{ title: string; wide?: boolean; /** For forms with three columns. */ extraWide?: boolean; /** Answers false to stay open. */ canClose?: () => boolean }>();
defineEmits<{ close: [] }>();

const dialog = ref<HTMLDialogElement>();
onMounted(() => dialog.value?.showModal());

const requestClose = () => {
  if (props.canClose?.() ?? true) dialog.value?.close();
};
defineExpose({ requestClose });
</script>

<template>
  <Teleport to="body">
    <dialog ref="dialog" :aria-label="title" class="app-dialog m-auto outline-none max-h-[94dvh] max-w-[calc(100vw-1.5rem)] overflow-hidden rounded-2xl border border-app-line bg-app-card p-0 text-app-ink shadow-[0_24px_64px_rgb(8_30_54/0.4)]" :class="extraWide ? 'w-[66rem]' : wide ? 'w-[60rem]' : 'w-[30rem]'" @cancel.self.prevent="requestClose" @close="$emit('close')">
      <div class="flex max-h-[94dvh] flex-col">
        <div class="flex shrink-0 items-center justify-between gap-3 border-b border-app-line py-3 pl-5 pr-3 sm:pl-6 sm:pr-4">
          <h2 class="min-w-0 break-words text-lg font-semibold">{{ title }}</h2>
          <button type="button" class="app-icon-button" aria-label="Close" @click="requestClose"><AppIcon name="close" /></button>
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-6 sm:py-6"><slot /></div>
        <div class="flex shrink-0 flex-wrap justify-end gap-3 border-t border-app-line px-5 py-4 sm:px-6"><slot name="buttons" /></div>
      </div>
    </dialog>
  </Teleport>
</template>

<style scoped>
.app-dialog::backdrop {
  background-color: theme('colors.secondary.900 / 60%');
  backdrop-filter: blur(4px);
}

.app-dialog[open] {
  --rise: 0.5rem;
  animation: dialog 200ms ease-out;
}

@keyframes dialog {
  from {
    opacity: 0;
    transform: translateY(var(--rise));
  }
}

@media (prefers-reduced-motion: reduce) {
  .app-dialog[open] {
    --rise: 0;
  }
}
</style>
