<script setup lang="ts">
import type { ActivityFile } from '~/api/types';

/** The file of a handout or activity. A PDF is shown on the page, except on phones, which can't do that. */
const props = defineProps<{ file: ActivityFile }>();
const WIDE = '(min-width: 768px)';

const { saving, message, submit } = useForm();
const download = () => submit(() => downloadFile(props.file));

const isPdf = computed(() => props.file.mime_type === 'application/pdf');
const pdf = ref('');
const isLoading = ref(false);
onMounted(async () => {
  if (!isPdf.value || !window.matchMedia(WIDE).matches) return;
  isLoading.value = true;
  try {
    // Always opened as a PDF, whatever is inside.
    pdf.value = URL.createObjectURL(new Blob([await fetchFile(props.file.uuid)], { type: 'application/pdf' }));
  } catch {
    message.value = "The PDF can't be shown here. Try to download it.";
  } finally {
    isLoading.value = false;
  }
});
onBeforeUnmount(() => URL.revokeObjectURL(pdf.value));
</script>

<template>
  <div>
    <button type="button" class="flex min-h-11 max-w-full items-center gap-3 text-left font-medium text-app-link underline-offset-4 hover:underline disabled:opacity-60" :disabled="saving" @click="download">
      <AppIcon :name="isPdf ? 'file' : 'paperclip'" /><span class="min-w-0 break-words">{{ file.name }}</span><span class="shrink-0 text-sm font-normal text-app-muted">{{ saving ? 'Downloading…' : fileSize(file.size_bytes) }}</span>
    </button>
    <AppAlert :message="message" class="mt-3" />
    <p v-if="isLoading" role="status" class="mt-3 text-sm text-app-muted">Opening the PDF…</p>
    <iframe v-if="pdf" :src="pdf" :title="file.name" class="mt-3 h-[75vh] w-full rounded-lg border border-app-line bg-white" />
  </div>
</template>
