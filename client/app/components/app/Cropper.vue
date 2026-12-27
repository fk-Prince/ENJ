<script setup lang="ts">
/** Lets people move and zoom a picture before it is used. Without an aspect the picture keeps its own shape. */
const props = defineProps<{ file: File; title: string; aspect?: number; round?: boolean; /** Starts with all of it in the frame, with empty space around it. */ whole?: boolean; /** How many more pictures come after this one. */ more?: number }>();
const emit = defineEmits<{ close: []; apply: [crop: Crop]; rest: [] }>();

const MAX_ZOOM = 3;
const url = URL.createObjectURL(props.file);
onBeforeUnmount(() => URL.revokeObjectURL(url));

const problem = ref('');
const ratio = ref(0);
const onLoad = (event: Event) => {
  const { naturalWidth, naturalHeight } = event.target as HTMLImageElement;
  ratio.value = naturalWidth / naturalHeight;
  reset();
};
const aspect = computed(() => props.aspect ?? (ratio.value || 1));

const zoom = ref(1);
// 1 fills the frame.
const minZoom = computed(() => (props.whole && ratio.value ? Math.min(ratio.value / aspect.value, aspect.value / ratio.value) : 1));
const x = ref(0);
const y = ref(0);
/** Size of the picture, where 1 is as big as the frame. */
const size = computed(() => ({ width: Math.max(1, ratio.value / aspect.value) * zoom.value, height: Math.max(1, aspect.value / ratio.value) * zoom.value }));
// A side that fills the frame keeps filling it, a smaller one stays in the middle.
const move = (toX: number, toY: number) => {
  const limit = (value: number, side: number) => (side <= 1 ? 0 : Math.max(-(side - 1) / 2, Math.min((side - 1) / 2, value)));
  x.value = limit(toX, size.value.width);
  y.value = limit(toY, size.value.height);
};
const zoomTo = (value: number) => {
  const before = zoom.value;
  zoom.value = Math.max(minZoom.value, Math.min(MAX_ZOOM, value));
  // Keeps the middle of the frame where it is.
  move((x.value * zoom.value) / before, (y.value * zoom.value) / before);
};
const reset = () => {
  zoom.value = minZoom.value;
  move(0, 0);
};

const frame = ref<HTMLElement>();
let start: { x: number; y: number; fromX: number; fromY: number } | undefined;
const dragging = ref(false);
const onDown = (event: PointerEvent) => {
  if (!event.isPrimary || event.button) return;
  frame.value?.setPointerCapture(event.pointerId);
  start = { x: event.clientX, y: event.clientY, fromX: x.value, fromY: y.value };
  dragging.value = true;
};
const onMove = (event: PointerEvent) => {
  if (!start || !event.isPrimary || !frame.value) return;
  move(start.fromX + (event.clientX - start.x) / frame.value.clientWidth, start.fromY + (event.clientY - start.y) / frame.value.clientHeight);
};
const onUp = () => {
  start = undefined;
  dragging.value = false;
};
const ARROWS: Record<string, [number, number]> = { ArrowLeft: [-0.05, 0], ArrowRight: [0.05, 0], ArrowUp: [0, -0.05], ArrowDown: [0, 0.05] };
const onKey = (event: KeyboardEvent) => {
  const step = ARROWS[event.key];
  if (!step) return;
  event.preventDefault();
  move(x.value + step[0], y.value + step[1]);
};
</script>

<template>
  <AppDialog :title="title" @close="emit('close')">
    <AppAlert v-if="problem" :message="problem" />
    <template v-else>
      <p class="text-sm text-app-muted">Drag the picture to move it. Zoom in to crop it closer.</p>
      <div
        ref="frame" tabindex="0" role="group" aria-label="Picture. Use the arrow keys to move it."
        class="relative mx-auto mt-4 touch-none select-none overflow-hidden bg-app-bg" :class="[round ? 'rounded-full' : 'rounded-lg', dragging ? 'cursor-grabbing' : 'cursor-grab']"
        :style="{ aspectRatio: aspect, width: `min(100%, ${round ? '17rem' : '27rem'}, ${45 * aspect}dvh)` }"
        @pointerdown="onDown" @pointermove="onMove" @pointerup="onUp" @pointercancel="onUp" @wheel.prevent="zoomTo(zoom - $event.deltaY * 0.0015)" @keydown="onKey"
      >
        <img
          :src="url" alt="" draggable="false" class="pointer-events-none absolute max-w-none" :class="ratio ? '' : 'invisible'"
          :style="{ width: `${size.width * 100}%`, height: `${size.height * 100}%`, left: `${(0.5 + x - size.width / 2) * 100}%`, top: `${(0.5 + y - size.height / 2) * 100}%` }"
          @load="onLoad" @error="problem = `This picture can't be opened. Choose a JPG, PNG or WebP file.`"
        />
      </div>
      <div class="mt-4 flex items-center gap-1">
        <button type="button" class="app-icon-button shrink-0 disabled:opacity-40" aria-label="Zoom out" :disabled="zoom <= minZoom" @click="zoomTo(zoom - 0.2)"><AppIcon name="minus" class="!size-4" /></button>
        <!-- The value comes last, because the browser keeps it between the smallest and biggest one. -->
        <input type="range" :min="minZoom" :max="MAX_ZOOM" step="0.01" :value="zoom" aria-label="Zoom" :aria-valuetext="`${Math.round(zoom * 100)}%`" class="h-11 min-w-0 flex-1 cursor-pointer accent-primary-500" @input="zoomTo(Number(($event.target as HTMLInputElement).value))" />
        <button type="button" class="app-icon-button shrink-0 disabled:opacity-40" aria-label="Zoom in" :disabled="zoom >= MAX_ZOOM" @click="zoomTo(zoom + 0.2)"><AppIcon name="plus" class="!size-4" /></button>
        <button type="button" class="ml-2 min-h-11 shrink-0 px-2 text-sm font-medium text-app-link underline-offset-4 hover:underline" @click="reset">Reset</button>
      </div>
      <button v-if="more" type="button" class="mt-2 min-h-11 text-sm font-medium text-app-link underline-offset-4 hover:underline" @click="emit('rest')">Add this and the other {{ more }} without cropping</button>
    </template>
    <template #buttons>
      <button type="button" class="app-button !px-6" @click="emit('close')">Cancel</button>
      <button v-if="!problem" type="button" class="pill-primary disabled:opacity-60" :disabled="!ratio" @click="emit('apply', { zoom, x, y })">Apply</button>
    </template>
  </AppDialog>
</template>
