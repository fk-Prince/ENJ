<script setup lang="ts">
const model = defineModel<File>();
const props = defineProps<{ label: string; current?: string | null; width: number; height: number; round?: boolean; /** Shows all of the picture, for logos. */ whole?: boolean; error?: string }>();

const input = ref<HTMLInputElement>();
const preview = ref('');
const problem = ref('');
const cropping = ref<File>();
/** The one in use, so that Cancel can go back to it. */
let chosen: FileList | undefined;

const choose = () => {
  cropping.value = input.value?.files?.[0];
};
const cancel = () => {
  cropping.value = undefined;
  if (input.value) input.value.files = chosen ?? new DataTransfer().files;
};
const apply = async (crop: Crop) => {
  try {
    // The model itself only changes once the form has updated.
    const picture = await cropImage(cropping.value!, props.width, props.height, crop);
    model.value = picture;
    problem.value = '';
    chosen = input.value?.files ?? undefined;
    URL.revokeObjectURL(preview.value);
    preview.value = URL.createObjectURL(picture);
    cropping.value = undefined;
  } catch (error) {
    problem.value = (error as Error).message;
    cancel();
  }
};
onBeforeUnmount(() => URL.revokeObjectURL(preview.value));
</script>

<template>
  <div>
    <AppField :label="label" :error="problem || error">
      <span class="mt-1.5 flex items-center gap-4">
        <img v-if="preview || current" :src="preview || current || ''" alt="" :class="whole ? 'size-16 rounded-lg object-contain' : round ? 'size-16 rounded-full object-cover' : 'h-16 w-24 rounded-lg object-cover'" />
        <input ref="input" type="file" accept="image/jpeg,image/png,image/webp" class="min-w-0 flex-1 app-file" @change="choose" />
      </span>
    </AppField>
    <button v-if="preview" type="button" class="mt-1 min-h-8 text-xs font-medium text-app-link underline-offset-4 hover:underline" @click="choose">Adjust {{ label.toLowerCase() }}</button>
    <AppCropper v-if="cropping" :file="cropping" :title="`Adjust ${label.toLowerCase()}`" :aspect="width / height" :round="round" :whole="whole" @close="cancel" @apply="apply" />
  </div>
</template>
