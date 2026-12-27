<script setup lang="ts">
/** Pictures, audio and video from the device, and a voice recording made right here. With `documents` also other files, and small buttons for a narrow place. */
const files = defineModel<File[]>({ required: true });
const recording = defineModel<boolean>('recording', { required: true });
defineProps<{ error?: string; documents?: boolean }>();

const PICTURES = 'image/jpeg,image/png,image/webp,image/gif';
const VIDEOS = 'video/mp4,video/quicktime,video/webm';
const MEDIA = `${PICTURES},audio/*,${VIDEOS}`;
const KINDS = [
  { label: 'Add a file', icon: 'paperclip', accept: '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.txt,.csv,.zip,.mp3,.m4a,.wav' },
  { label: 'Add a picture', icon: 'image', accept: PICTURES },
  { label: 'Add a video', icon: 'video', accept: VIDEOS },
] as const;
const MAX_FILES = 5;
const MAX_TOTAL = 50 * 1024 * 1024;
const root = ref<HTMLElement>();
const picker = ref<HTMLInputElement>();
const problem = ref('');
const isFull = computed(() => files.value.length + (recording.value ? 1 : 0) >= MAX_FILES);

const add = (added: File[]) => {
  const all = [...files.value, ...added];
  if (all.length > MAX_FILES) problem.value = `Add up to ${MAX_FILES} files.`;
  else if (all.reduce((total, file) => total + file.size, 0) > MAX_TOTAL) problem.value = 'These files are too big together. The limit is 50 MB.';
  else files.value = all;
};
const pick = (accept: string) => {
  picker.value!.accept = accept;
  picker.value!.click();
};
const choose = async (event: Event) => {
  const input = event.target as HTMLInputElement;
  const chosen = [...(input.files ?? [])];
  input.value = '';
  problem.value = '';
  try {
    add(await Promise.all(chosen.map((file) => (/^image\/(jpeg|png|webp)$/.test(file.type) ? shrinkImage(file, file.name) : file))));
  } catch (error) {
    problem.value = (error as Error).message;
  }
};
const remove = (file: File) => {
  files.value = files.value.filter((item) => item !== file);
};

// Also when they are sent.
watch(files, () => (problem.value = ''));

// Each browser records in its own format.
const FORMATS = [{ type: 'audio/webm', extension: 'weba' }, { type: 'audio/mp4', extension: 'm4a' }, { type: 'audio/ogg', extension: 'ogg' }];
const MAX_SECONDS = 300;
const seconds = ref(0);
const clock = computed(() => `${Math.floor(seconds.value / 60)}:${String(seconds.value % 60).padStart(2, '0')}`);
let recorder: MediaRecorder | undefined;
let timer: ReturnType<typeof setInterval> | undefined;
let isGone = false;

const turnOffMicrophone = (stream: MediaStream) => stream.getTracks().forEach((track) => track.stop());
const start = async () => {
  problem.value = '';
  const format = typeof MediaRecorder === 'undefined' ? undefined : FORMATS.find((item) => MediaRecorder.isTypeSupported(item.type));
  if (!format || !navigator.mediaDevices) {
    problem.value = "This browser can't record here. Add an audio file instead.";
    return;
  }
  let stream: MediaStream;
  try {
    stream = await navigator.mediaDevices.getUserMedia({ audio: true });
  } catch (error) {
    problem.value = (error as Error).name === 'NotFoundError' ? 'No microphone found. Connect one and try again.' : 'Allow the microphone in your browser, then try again.';
    return;
  }
  if (isGone) return turnOffMicrophone(stream);
  const parts: Blob[] = [];
  recorder = new MediaRecorder(stream, { mimeType: format.type });
  recorder.ondataavailable = (event) => parts.push(event.data);
  recorder.onstop = () => {
    clearInterval(timer);
    turnOffMicrophone(stream);
    if (isGone) return;
    recording.value = false;
    add([new File(parts, `Voice message.${format.extension}`, { type: format.type })]);
    // So the form asks before it throws the recording away.
    root.value?.dispatchEvent(new Event('input', { bubbles: true }));
  };
  recorder.start();
  seconds.value = 0;
  recording.value = true;
  timer = setInterval(() => {
    seconds.value++;
    if (seconds.value >= MAX_SECONDS) stop();
  }, 1000);
};
const stop = () => {
  if (recorder?.state === 'recording') recorder.stop();
};

const shown = computed(() => files.value.map((file) => ({ file, name: file.name, kind: file.type.split('/')[0] ?? '', url: URL.createObjectURL(file) })));
watch(shown, (_, old) => old.forEach((item) => URL.revokeObjectURL(item.url)));
onBeforeUnmount(() => {
  isGone = true;
  stop();
  shown.value.forEach((item) => URL.revokeObjectURL(item.url));
});
</script>

<template>
  <div ref="root">
    <div class="flex flex-wrap items-center gap-2">
      <template v-if="documents">
        <button v-for="kind in KINDS" :key="kind.label" type="button" class="app-icon-button" :aria-label="kind.label" :title="kind.label" :disabled="isFull" @click="pick(kind.accept)"><AppIcon :name="kind.icon" /></button>
      </template>
      <button v-else type="button" class="app-button gap-2" :disabled="isFull" @click="pick(MEDIA)"><AppIcon name="image" class="!size-4" />Add picture or media</button>
      <button v-if="recording" type="button" class="app-button gap-2" @click="stop"><span class="size-2.5 rounded-sm bg-app-danger" aria-hidden="true" />Stop recording <span class="tabular-nums" aria-hidden="true">{{ clock }}</span></button>
      <button v-else-if="documents" type="button" class="app-icon-button" aria-label="Record voice" title="Record voice" :disabled="isFull" @click="start"><AppIcon name="mic" /></button>
      <button v-else type="button" class="app-button gap-2" :disabled="isFull" @click="start"><AppIcon name="mic" class="!size-4" />Record voice</button>
      <input ref="picker" type="file" multiple class="hidden" aria-label="Files from this device" @change="choose" />
      <slot />
    </div>
    <p v-if="problem || error" role="alert" class="mt-2 text-xs text-app-danger">{{ problem || error }}</p>
    <ul v-if="shown.length" class="mt-3 grid gap-3" :class="documents ? '' : 'sm:grid-cols-2'">
      <li v-for="item in shown" :key="item.url" class="flex min-w-0 items-center gap-3 rounded-lg border-[1.5px] border-app-line p-2">
        <img v-if="item.kind === 'image'" :src="item.url" alt="" class="size-14 rounded-md object-cover" />
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-medium">{{ item.name }}</p>
          <audio v-if="item.kind === 'audio'" :src="item.url" controls class="mt-1 h-10 w-full" />
          <p v-else class="text-xs text-app-muted">{{ fileSize(item.file.size) }}</p>
        </div>
        <button type="button" class="app-icon-button" :aria-label="`Remove ${item.name}`" @click="remove(item.file)"><AppIcon name="close" class="!size-4" /></button>
      </li>
    </ul>
  </div>
</template>
