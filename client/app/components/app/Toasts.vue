<script setup lang="ts">
import { registerToast } from '~/composables/useToast';
import type { Toast } from '~/composables/useToast';

/** Short messages at the bottom of the screen, sent with useToast(). */
const toasts = ref<Toast[]>([]);
const timers = new Map<number, ReturnType<typeof setTimeout>>();
const SHOW_MS = 5000;
let nextId = 0;

const remove = (id: number) => {
  clearTimeout(timers.get(id));
  timers.delete(id);
  toasts.value.find((toast) => toast.id === id)?.onClose?.();
  toasts.value = toasts.value.filter((toast) => toast.id !== id);
};
const wait = (toast: Toast) => timers.set(toast.id, setTimeout(() => remove(toast.id), toast.duration ?? SHOW_MS));
const hold = (toast: Toast) => clearTimeout(timers.get(toast.id));

onMounted(() => registerToast({
  add: (payload) => {
    const toast = { ...payload, id: ++nextId };
    toasts.value = [...toasts.value, toast];
    wait(toast);
    return { id: toast.id };
  },
  remove,
}));
onBeforeUnmount(() => timers.forEach((timer) => clearTimeout(timer)));
</script>

<template>
  <div role="status" class="pointer-events-none fixed inset-x-4 bottom-4 z-50 flex flex-col items-end gap-2 sm:left-auto sm:w-96 sm:[.has-bar_&]:bottom-24">
    <TransitionGroup enter-from-class="translate-y-2 opacity-0" enter-active-class="transition duration-200 ease-out motion-reduce:transform-none" leave-active-class="transition duration-150" leave-to-class="opacity-0">
      <div v-for="toast in toasts" :key="toast.id" class="pointer-events-auto flex w-full items-start gap-3 rounded-xl border border-app-line bg-app-card py-2 pl-4 pr-1.5 text-sm text-app-ink shadow-[0_12px_32px_rgb(8_30_54/0.3)]" @pointerenter="hold(toast)" @pointerleave="wait(toast)">
        <AppIcon :name="toast.type === 'error' || toast.type === 'warning' ? 'warning' : 'check'" class="mt-3" :class="toast.type === 'error' || toast.type === 'warning' ? 'text-app-danger' : 'text-app-link'" />
        <p class="min-w-0 flex-1 break-words py-3"><span class="font-medium">{{ toast.title }}</span><span v-if="toast.description" class="mt-0.5 block text-app-muted">{{ toast.description }}</span></p>
        <button type="button" class="app-icon-button" aria-label="Close message" @click="remove(toast.id)"><AppIcon name="close" class="!size-4" /></button>
      </div>
    </TransitionGroup>
  </div>
</template>
