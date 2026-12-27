<script setup lang="ts">
import type { Map as LeafletMap } from 'leaflet';
import type { School } from '~/api/types';

/** A popup with the place of a school on the map. Without a pin it shows about where the address is. */
const props = defineProps<{ school: School }>();
defineEmits<{ close: []; /** Go and put the pin there. */ pin: [] }>();

const pin = computed(() => schoolPin(props.school));
const address = computed(() => addressText(props.school));
/** Google Maps gives the way there. With a pin it is the exact place. */
const directions = computed(() => `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(pin.value ? `${pin.value.lat},${pin.value.lng}` : address.value)}`);

const box = ref<HTMLElement>();
const isLost = ref(false);
let map: LeafletMap | undefined;
let isOpen = true;
onMounted(async () => {
  const { barangay, city, province } = props.school;
  const spot = pin.value ?? await searchMap([barangay, city, province].filter(Boolean).join(', '), undefined, 1).then(([found]) => found).catch(() => undefined);
  if (!isOpen) return;
  if (!spot) {
    isLost.value = true;
    return;
  }
  const started = await startMap(() => box.value, spot, pin.value ? 17 : barangay ? 14 : 12);
  if (!started) return;
  map = started.map;
  if (pin.value) addPin(started.leaflet, map, pin.value);
});
onBeforeUnmount(() => {
  isOpen = false;
  map?.remove();
});
</script>

<template>
  <AppDialog :title="school.name" wide @close="$emit('close')">
    <p v-if="isLost" class="grid h-40 place-items-center rounded-lg bg-app-bg px-6 text-center text-sm text-app-muted">We couldn't find this address on the map. Put a pin there yourself, or open it in Google Maps.</p>
    <div v-else ref="box" role="application" :aria-label="`Map of ${school.name}`" class="isolate z-0 h-[min(26rem,50dvh)] w-full overflow-hidden rounded-lg bg-app-bg text-primary-600" />
    <p class="mt-4 flex gap-2.5"><AppIcon name="pin" class="mt-0.5 text-app-link" /><span class="min-w-0 break-words">{{ address }}</span></p>
    <p class="mt-1 pl-[1.875rem] text-sm text-app-muted">
      <span v-if="pin" class="tabular-nums">Latitude {{ pin.lat }}, longitude {{ pin.lng }}</span>
      <template v-else>This school has no pin yet, so the map shows about where it is.</template>
    </p>
    <template #buttons>
      <button v-if="!pin" type="button" class="app-button !px-6" @click="$emit('pin')">Add a pin</button>
      <a :href="directions" target="_blank" rel="noopener" class="pill-primary">Open in Google Maps</a>
    </template>
  </AppDialog>
</template>
