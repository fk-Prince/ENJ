<script setup lang="ts">
import type { Profile, User } from '~/api/types';

/** What people may change about themselves. The rest of the account is for admins. */
const props = defineProps<{ profile: Profile }>();
const emit = defineEmits<{ close: []; saved: [person: User] }>();

const about = ref(props.profile.about ?? '');
const photo = ref<File>();
const { saving, message, errors, submit } = useForm();

const save = async () => {
  let saved: User | undefined;
  const done = await submit(async () => {
    const data = { about: about.value, ...(photo.value ? { photo: photo.value } : {}) };
    saved = (await apiRequest<{ data: User }>('/api/profile', 'PUT', data)).data;
  });
  if (done && saved) emit('saved', saved);
};
</script>

<template>
  <AppForm title="Edit your profile" :saving="saving" :message="message" @close="$emit('close')" @save="save">
    <AppImageInput v-model="photo" label="Photo" :current="profile.photo_url" :width="512" :height="512" round :error="errors.photo" class="sm:col-span-full" />
    <AppInput v-model="about" label="About you" :rows="5" :maxlength="1000" placeholder="What you study, what you like, what you are good at" :error="errors.about" class="sm:col-span-full" />
    <p class="text-sm text-app-muted sm:col-span-full">Is your name or email address wrong? Ask the school to change it.</p>
  </AppForm>
</template>
