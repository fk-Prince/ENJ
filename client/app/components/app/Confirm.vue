<script setup lang="ts">
/** Asks before something that can't be undone. Stays open and says why when it didn't work. */
const props = defineProps<{ title: string; button: string; /** Nothing gets lost, so the button isn't red. */ safe?: boolean; /** With more to look at, see the slot "details". */ wide?: boolean; action: () => Promise<unknown> }>();
const emit = defineEmits<{ close: [] }>();

const { saving, message, submit } = useForm();
const run = async () => {
  if (await submit(props.action)) emit('close');
};
</script>

<template>
  <AppDialog :title="title" :wide="wide" @close="$emit('close')">
    <AppAlert :message="message" class="mb-4" />
    <p class="text-pretty leading-relaxed text-app-muted"><slot /></p>
    <slot name="details" />
    <template #buttons>
      <button type="button" class="app-button !px-6" @click="$emit('close')">Cancel</button>
      <button type="button" class="disabled:opacity-60" :class="safe ? 'pill-primary' : 'pill bg-danger text-white hover:brightness-90'" :disabled="saving" @click="run">{{ saving ? 'Please wait…' : button }}</button>
    </template>
  </AppDialog>
</template>
