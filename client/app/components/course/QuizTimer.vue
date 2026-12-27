<script setup lang="ts">
/** The time left in a quiz. It has its place above the questions, and floats over the page while that place is out of sight. */
const props = defineProps<{ /** In seconds. */ left: number; /** The last answers aren't saved yet, because something went wrong. */ isFailing: boolean }>();

const LAST_MINUTE = 60;
const isLast = computed(() => props.left <= LAST_MINUTE);
const clock = computed(() => {
  const two = (value: number) => String(value).padStart(2, '0');
  const [hours, minutes, seconds] = [Math.floor(props.left / 3600), Math.floor(props.left / 60) % 60, two(props.left % 60)];
  return hours ? `${hours}:${two(minutes)}:${seconds}` : `${minutes}:${seconds}`;
});

/** A screen reader hears these moments, not every second. */
const MOMENTS = [300, 60, 10];
const news = ref('');
watch(() => props.left, (now, before) => {
  if (now > 0 && MOMENTS.some((moment) => now <= moment && moment < before)) news.value = `${now < 60 ? `${now} seconds` : durationText(Math.ceil(now / 60))} left.`;
});

const place = ref<HTMLElement>();
const floats = ref<'top' | 'bottom'>();
let observer: IntersectionObserver | undefined;
onMounted(() => {
  observer = new IntersectionObserver((entries) => {
    const entry = entries.at(-1)!;
    floats.value = entry.intersectionRatio >= 0.9 ? undefined : entry.boundingClientRect.top < 0 ? 'top' : 'bottom';
  }, { threshold: 0.9 });
  observer.observe(place.value!);
});
onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
  <div ref="place" class="min-h-7 min-w-24">
    <div class="flex flex-wrap items-center text-sm" :class="floats ? ['pointer-events-none fixed left-1/2 z-20 w-max max-w-[calc(100vw-1.5rem)] -translate-x-1/2 justify-center rounded-3xl border border-app-line bg-app-card px-5 py-2 shadow-[0_12px_32px_rgb(8_30_54/0.3)]', floats === 'top' ? 'top-3' : 'bottom-3'] : 'min-h-7'">
      <p role="timer" class="flex items-center gap-2" :class="isLast ? 'font-semibold text-app-danger' : 'font-medium'"><AppIcon :name="isLast ? 'warning' : 'clock'" class="!size-4" />{{ isLast ? 'Last minute' : 'Time left' }} <span class="text-base font-semibold tabular-nums">{{ clock }}</span></p>
      <p role="status" class="text-app-danger" :class="isFailing ? 'sm:ml-4' : ''">{{ isFailing ? 'Not saved yet. Trying again…' : '' }}</p>
    </div>
    <p class="sr-only" aria-live="polite">{{ news }}</p>
  </div>
</template>
