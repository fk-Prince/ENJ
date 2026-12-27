<script setup lang="ts">
/** The popup of every "Add" and "Edit" form, with its error message and buttons. */
const props = withDefaults(defineProps<{ title: string; saving: boolean; message?: string; button?: string; extraWide?: boolean }>(), { message: '', button: 'Save' });
const emit = defineEmits<{ close: []; save: [] }>();

const id = useId();
const dialog = useTemplateRef('dialog');
const form = ref<HTMLFormElement>();
const alert = ref<HTMLElement>();
const text = ref('');
const hasRequired = ref(false);
onMounted(async () => {
  await nextTick();
  hasRequired.value = !!form.value?.querySelector('[required], [aria-required=true]');
});

/** While the message is about the fields, it follows them: a corrected field isn't marked anymore. */
let isAboutFields = false;
const showFields = () => {
  const wrong = form.value?.querySelectorAll<HTMLElement>('[aria-invalid=true]') ?? [];
  text.value = !wrong.length ? '' : wrong.length === 1 ? 'Please check the marked field.' : `Please check the ${wrong.length} marked fields.`;
  return wrong;
};
let observer: MutationObserver | undefined;
onMounted(() => {
  observer = new MutationObserver(() => { if (isAboutFields) showFields(); });
  if (form.value) observer.observe(form.value, { subtree: true, childList: true, attributeFilter: ['aria-invalid'] });
});
onBeforeUnmount(() => observer?.disconnect());

// Every field shows its own error, so the message on top only has to point there.
watch(() => props.message, async (message) => {
  isAboutFields = false;
  text.value = message;
  if (!message) return;
  await nextTick();
  isAboutFields = !!form.value?.querySelector('[aria-invalid=true]');
  if (isAboutFields) showFields()[0]?.focus();
  else alert.value?.scrollIntoView({ block: 'nearest' });
});

// Closing by accident must not throw away what someone typed.
const isChanged = ref(false);
const isAsking = ref(false);
const onInput = (event: Event) => {
  if (!(event.target as HTMLElement).closest('[type=search], [popover]')) isChanged.value = true;
};
const canClose = () => {
  if (!isChanged.value || props.saving) return !props.saving;
  isAsking.value = true;
  return false;
};
</script>

<template>
  <AppDialog ref="dialog" :title="title" wide :extra-wide="extraWide" :can-close="canClose" @close="$emit('close')">
    <form :id="id" ref="form" novalidate class="grid gap-x-6 gap-y-5 sm:grid-cols-2" @submit.prevent="$emit('save')" @input="onInput">
      <div v-if="text" ref="alert" class="sm:col-span-full"><AppAlert :message="text" /></div>
      <slot />
    </form>
    <template #buttons>
      <p v-if="hasRequired" class="mr-auto self-center text-xs text-app-muted"><span class="text-app-danger" aria-hidden="true">*</span> Required</p>
      <button type="button" class="app-button !px-6" @click="dialog?.requestClose()">Cancel</button>
      <button type="submit" :form="id" class="pill-primary disabled:opacity-60" :disabled="saving">{{ saving ? 'Please wait…' : button }}</button>
    </template>
  </AppDialog>
  <AppDialog v-if="isAsking" title="Discard your changes?" @close="isAsking = false">
    <p class="leading-relaxed text-app-muted">What you typed here isn't saved yet.</p>
    <template #buttons>
      <button type="button" class="app-button !px-6" @click="isAsking = false">Keep editing</button>
      <button type="button" class="pill bg-danger text-white hover:brightness-90" @click="emit('close')">Discard</button>
    </template>
  </AppDialog>
</template>
