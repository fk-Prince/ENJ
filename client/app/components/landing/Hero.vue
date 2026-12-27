<script setup lang="ts">
import classroomLarge from '~/assets/images/hero-classroom-1920.webp';
import classroomSmall from '~/assets/images/hero-classroom-960.webp';
import techvocLarge from '~/assets/images/hero-techvoc-1920.webp';
import techvocSmall from '~/assets/images/hero-techvoc-960.webp';

const SLIDE_MS = 10_000;

const loginOpen = useLoginDialog();
const slides = [
  { large: classroomLarge, small: classroomSmall, position: 'object-[70%_0%]' },
  { large: techvocLarge, small: techvocSmall, position: 'object-[60%_50%]' },
];

const current = ref(0);
const playing = ref(true);
const paused = ref(false);

const go = (step: number) => {
  current.value = (current.value + step + slides.length) % slides.length;
};

let timer: ReturnType<typeof setTimeout> | undefined;

const schedule = () => {
  clearTimeout(timer);
  if (playing.value && !paused.value) timer = setTimeout(() => go(1), SLIDE_MS);
};

onMounted(() => {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) playing.value = false;
  watch([current, playing, paused], schedule, { immediate: true });
});
onBeforeUnmount(() => clearTimeout(timer));

const slideClass = (index: number) =>
  index === current.value ? 'opacity-100' : 'invisible opacity-0';
const copyClass = (index: number) =>
  index === current.value ? 'translate-y-0' : 'translate-y-6';
</script>

<template>
  <section
    id="hero"
    aria-roledescription="carousel"
    aria-label="Welcome"
    class="relative h-[min(100svh,46rem)] min-h-[34rem] md:h-[min(100svh,62.5vw)] md:min-h-[36rem] overflow-hidden bg-secondary-800 text-white"
    @mouseenter="paused = true"
    @mouseleave="paused = false"
    @focusin="paused = true"
    @focusout="paused = false"
  >
    <div
      v-for="(slide, index) in slides"
      :key="slide.large"
      role="group"
      aria-roledescription="slide"
      :aria-label="`${index + 1} of ${slides.length}`"
      :inert="index !== current"
      class="absolute inset-x-0 bottom-0 top-header transition-[opacity,visibility] duration-1000 ease-out-expo motion-reduce:transition-none"
      :class="slideClass(index)"
    >
      <img
        :src="slide.large"
        :srcset="`${slide.small} 960w, ${slide.large} 1920w`"
        sizes="100vw"
        width="1920"
        height="1280"
        alt=""
        :fetchpriority="index === 0 ? 'high' : 'low'"
        class="size-full object-cover"
        :class="slide.position"
      />
      <div class="absolute inset-0 bg-gradient-to-t from-secondary-900/90 via-secondary-900/60 to-secondary-900/20 md:bg-gradient-to-r md:from-secondary-900/90 md:via-secondary-900/60 md:to-transparent" />

      <div class="absolute inset-x-0 bottom-28 px-6 md:bottom-auto md:top-1/2 md:-translate-y-1/2 md:px-[7.6vw]">
        <div
          class="max-w-[31rem] transition-transform duration-1000 ease-out-expo motion-reduce:transition-none"
          :class="copyClass(index)"
        >
          <template v-if="index === 0">
            <h1 class="text-balance text-4xl font-semibold leading-tight md:text-[2.75rem]">
              Welcome to the ENJ eLMS
            </h1>
            <p class="mt-4 text-pretty text-lg leading-relaxed md:text-xl md:leading-relaxed">
              Your lessons, assignments and classmates in one place. Log in with your ENJ Microsoft account.
            </p>
            <button type="button" class="pill-light mt-9 px-10" @click="loginOpen = true">
              Log in
            </button>
          </template>
          <template v-else>
            <h2 class="text-balance text-4xl font-semibold leading-tight md:text-[2.75rem]">
              Senior high, college and tech-voc
            </h2>
            <p class="mt-4 text-pretty text-lg leading-relaxed md:text-xl md:leading-relaxed">
              Every ENJ program learns here, from strand subjects to TESDA skills training.
            </p>
            <a href="#features" class="pill-light mt-9 px-10">See what's inside</a>
          </template>
        </div>
      </div>
    </div>

    <div class="absolute bottom-6 left-4 flex items-center gap-1 md:left-auto md:right-7">
      <button type="button" class="hero-control" aria-label="Previous slide" @click="go(-1)">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" /></svg>
      </button>
      <button type="button" class="hero-control" :aria-label="playing ? 'Pause slides' : 'Play slides'" @click="playing = !playing">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path :d="playing ? 'M9 6v12M15 6v12' : 'M8 5l11 7-11 7z'" /></svg>
      </button>
      <button type="button" class="hero-control" aria-label="Next slide" @click="go(1)">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7" /></svg>
      </button>
    </div>
  </section>
</template>

<style scoped>
.hero-control {
  @apply grid size-11 place-items-center rounded-full bg-secondary-900/60 text-white transition-colors hover:bg-white hover:text-secondary-800;
}

.hero-control svg {
  @apply size-5 fill-none stroke-current stroke-2;
  stroke-linecap: round;
  stroke-linejoin: round;
}
</style>
