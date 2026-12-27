<script setup lang="ts">
import seal from '~/assets/images/enj-logo.png';

/** The strip on top of a school's card: the streets around its pin, or the seal when there is no pin yet. */
const props = defineProps<{ name: string; pin: Spot | null }>();

const ZOOM = 16;
const SIZE = 256;
/** The map pictures around the pin, placed from the middle of the strip. Wide enough for one card on a big screen. */
const tiles = computed(() => {
  if (!props.pin) return [];
  const world = 2 ** ZOOM;
  const angle = (props.pin.lat * Math.PI) / 180;
  const x = ((props.pin.lng + 180) / 360) * world;
  const y = ((1 - Math.log(Math.tan(angle) + 1 / Math.cos(angle)) / Math.PI) / 2) * world;
  const rows = y % 1 < 0.5 ? [-1, 0] : [0, 1];
  return rows.flatMap((down) => [-2, -1, 0, 1, 2].map((right) => {
    const [column, row] = [Math.floor(x) + right, Math.floor(y) + down];
    return { url: `https://tile.openstreetmap.org/${ZOOM}/${column}/${row}.png`, left: Math.round((column - x) * SIZE), top: Math.round((row - y) * SIZE) };
  }));
});
</script>

<template>
  <div class="relative h-36 overflow-hidden bg-secondary-700">
    <template v-if="pin">
      <div class="tiles absolute left-1/2 top-1/2" role="img" :aria-label="`Map of the streets around ${name}`">
        <img v-for="tile in tiles" :key="tile.url" :src="tile.url" alt="" loading="lazy" width="256" height="256" class="absolute max-w-none" :style="{ left: `${tile.left}px`, top: `${tile.top}px` }" />
      </div>
      <svg viewBox="0 0 28 38" width="28" height="38" aria-hidden="true" class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-full text-primary-600"><path d="M14 37C14 37 26 22.500 26 13.500A12 12 0 0 0 2 13.500C2 22.500 14 37 14 37Z" fill="currentColor" stroke="white" stroke-width="2" /><circle cx="14" cy="13.500" r="4.500" fill="white" /></svg>
    </template>
    <img v-else :src="seal" alt="" width="308" height="301" class="absolute -right-10 -top-16 h-72 w-auto max-w-none opacity-15" />
  </div>
</template>

<style scoped>
/* The map is made for light pages. In the dark this turns it around and keeps the green parks green. */
[data-theme='dark'] .tiles {
  filter: invert(1) hue-rotate(180deg) brightness(0.95) contrast(0.85);
}
</style>
