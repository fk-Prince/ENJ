<script setup lang="ts">
import type { Lesson } from '~/api/types';

const props = defineProps<{ course: string; module: Lesson | null }>();
const emit = defineEmits<{ close: []; saved: [title: string] }>();

const old = props.module;
const form = reactive({ title: old?.title ?? '', position: old?.position ?? 1 });
const cover = ref<File>();
const { saving, message, errors, submit } = useForm();
const save = async () => {
  const data = { title: form.title, ...(old ? { position: form.position } : {}), ...(cover.value ? { cover: cover.value } : {}) };
  if (await submit(() => apiRequest(old ? `/api/lessons/${old.uuid}` : `/api/courses/${props.course}/lessons`, old ? 'PUT' : 'POST', data))) emit('saved', form.title);
};
</script>

<template>
  <AppForm :title="old ? 'Edit module' : 'Add module'" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <AppInput v-model="form.title" label="Title" required :maxlength="150" :error="errors.title" :class="old ? '' : 'sm:col-span-full'" />
    <AppInput v-if="old" v-model="form.position" label="Order" type="number" min="1" max="1000" :error="errors.position" />
    <AppImageInput v-model="cover" label="Picture" :current="old?.cover_url" :width="960" :height="640" :error="errors.cover" class="sm:col-span-full" />
    <p v-if="!old" class="text-sm text-app-muted sm:col-span-full">Without a picture, the module shows the picture of the course. After saving, use Add section to put handouts and activities in it.</p>
  </AppForm>
</template>
