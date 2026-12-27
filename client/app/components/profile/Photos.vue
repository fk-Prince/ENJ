<script setup lang="ts">
import type { Photo } from '~/api/types';

const props = defineProps<{ uuid: string; isMe: boolean; canRemove: boolean }>();
const { data: photos, error, refresh } = useApi<Photo[]>(`/api/profiles/${props.uuid}/photos`);

const PER_REQUEST = 5;
const picker = ref<HTMLInputElement>();
const { saving, message, submit } = useForm();
/** The chosen photos, and how those before the one on screen were cropped. */
const files = ref<File[]>([]);
const crops = ref<Crop[]>([]);
const cropping = computed(() => files.value[crops.value.length]);
const choose = (event: Event) => {
  const input = event.target as HTMLInputElement;
  files.value = [...(input.files ?? [])];
  crops.value = [];
  input.value = '';
};
const crop = (area: Crop) => {
  crops.value.push(area);
  if (!cropping.value) return upload();
};
const upload = async () => {
  const chosen = files.value.map((file, index) => ({ file, crop: crops.value[index] }));
  files.value = [];
  let problem = '';
  await submit(async () => {
    const pictures: File[] = [];
    for (const { file, crop } of chosen) await shrinkImage(file, undefined, crop).then((picture) => pictures.push(picture), (failure: Error) => (problem = failure.message));
    for (let start = 0; start < pictures.length; start += PER_REQUEST) await apiRequest('/api/photos', 'POST', { photos: pictures.slice(start, start + PER_REQUEST) });
    if (pictures.length) useToast().success(pictures.length === 1 ? 'Added the photo.' : `Added ${pictures.length} photos.`);
  });
  if (problem) message.value = problem;
  await refresh();
};

const open = ref<Photo>();
const caption = ref('');
const show = (photo: Photo) => {
  open.value = photo;
  caption.value = photo.caption ?? '';
};
const captionForm = useForm();
const saveCaption = async () => {
  if (!(await captionForm.submit(() => apiRequest(`/api/photos/${open.value!.uuid}`, 'PUT', { caption: caption.value })))) return;
  open.value = undefined;
  useToast().success('Saved the caption.');
  await refresh();
};
const removing = ref<Photo>();
const remove = async () => {
  await apiRequest(`/api/photos/${removing.value!.uuid}`, 'DELETE');
  open.value = undefined;
  await refresh();
};
</script>

<template>
  <div>
    <div v-if="isMe" class="mb-5 flex flex-wrap items-center justify-between gap-3">
      <p class="max-w-prose text-app-muted">You choose who sees your photos in <NuxtLink :to="{ query: { tab: 'privacy' } }" class="font-medium text-app-link underline underline-offset-4">Privacy</NuxtLink>.</p>
      <button type="button" class="pill-primary gap-2 !px-5 disabled:opacity-60" :disabled="saving" @click="picker?.click()"><AppIcon name="plus" class="!size-4" />{{ saving ? 'Uploading…' : 'Add photos' }}</button>
      <input ref="picker" type="file" multiple accept="image/jpeg,image/png,image/webp" class="hidden" aria-label="Photos to add" @change="choose" />
    </div>
    <AppAlert :message="message" class="mb-4" />
    <AppCropper v-if="cropping" :key="crops.length" :file="cropping" :title="files.length > 1 ? `Adjust photo ${crops.length + 1} of ${files.length}` : 'Adjust photo'" :more="files.length - crops.length - 1" @close="files = []" @apply="crop" @rest="upload" />
    <AppLoad :data="photos" :error="error" what="the photos" @retry="refresh()">
      <ul v-if="photos?.length" class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
        <li v-for="(photo, index) in photos" :key="photo.uuid">
          <button type="button" class="group block w-full overflow-hidden rounded-xl bg-app-card" :aria-label="`Open ${photo.caption || `photo ${index + 1}`}`" @click="show(photo)">
            <img :src="photo.url" alt="" loading="lazy" class="aspect-square w-full object-cover transition-transform duration-300 ease-out-expo group-hover:scale-105 motion-reduce:transform-none" />
          </button>
          <p v-if="photo.caption" class="mt-1.5 truncate text-sm text-app-muted">{{ photo.caption }}</p>
        </li>
      </ul>
      <p v-else class="text-app-muted">No photos yet.</p>
    </AppLoad>

    <AppDialog v-if="open" title="Photo" wide @close="open = undefined">
      <img :src="open.url" :alt="open.caption ?? 'Photo without a caption'" class="mx-auto max-h-[60dvh] rounded-lg object-contain" />
      <AppAlert :message="captionForm.message.value" class="mt-4" />
      <AppInput v-if="isMe" v-model="caption" label="Caption" :maxlength="200" class="mt-4" @keydown.enter.prevent="saveCaption" />
      <p v-else-if="open.caption" class="mt-4 break-words">{{ open.caption }}</p>
      <p class="mt-3 text-sm text-app-muted">Added {{ longDate(open.created_at) }}</p>
      <template #buttons>
        <button v-if="canRemove" type="button" class="app-button mr-auto !px-6" @click="removing = open">Remove</button>
        <button v-if="isMe" type="button" class="pill-primary disabled:opacity-60" :disabled="captionForm.saving.value" @click="saveCaption">Save caption</button>
      </template>
    </AppDialog>
    <AppConfirm v-if="removing" title="Remove photo?" button="Remove" :action="remove" @close="removing = undefined">The photo is deleted for good. You can't undo this.</AppConfirm>
  </div>
</template>
