<script setup lang="ts">
import type { Map as LeafletMap, Marker } from 'leaflet';

/** A map to put a pin on. The search, a click and dragging the pin all tell which address is there. */
const props = defineProps<{ pin: Spot | null; /** What to show while there is no pin, like "Buhangin, Davao City". */ area: string }>();
const emit = defineEmits<{ move: [spot: Spot | null]; found: [place: FoundPlace] }>();

const PHILIPPINES: [number, number] = [12.3, 122.6];
const ZOOM: Record<string, number> = { house: 17, street: 16, locality: 15, district: 14, city: 12, county: 10, state: 9 };

const box = ref<HTMLElement>();
const status = ref('');
let leaflet: typeof import('leaflet') | undefined;
let map: LeafletMap | undefined;
let marker: Marker | undefined;

const draw = (pin: Spot | null) => {
  if (!leaflet || !map) return;
  if (!pin) {
    marker?.remove();
    marker = undefined;
    return;
  }
  if (marker) {
    marker.setLatLng(pin);
    return;
  }
  marker = addPin(leaflet, map, pin, true);
  marker.on('dragend', () => void place(marker!.getLatLng()));
};
watch(() => props.pin, (pin) => {
  draw(pin);
  if (pin) return;
  // Without a pin nothing that was looked up for it counts anymore.
  latest++;
  status.value = '';
  chosen.value = null;
});

/** Only the last question counts when someone is faster than the map service. */
let latest = 0;
const place = async ({ lat, lng }: Spot, known?: FoundPlace) => {
  const mine = ++latest;
  const spot = { lat: Number(lat.toFixed(6)), lng: Number(lng.toFixed(6)) };
  emit('move', spot);
  status.value = 'Looking up the address…';
  const found = known ?? await placeAt(spot).catch(() => null);
  if (mine !== latest) return;
  if (found) emit('found', found);
  status.value = found ? 'Pin placed. Check the address, the map can be a little off.' : found === null ? "The pin is placed, but the address couldn't be looked up. Fill it in yourself." : 'The pin is placed, but no address is known there. Fill it in yourself.';
};
const root = ref<HTMLElement>();
const clear = async () => {
  emit('move', null);
  await nextTick();
  root.value?.querySelector<HTMLElement>('[role=combobox]')?.focus();
};

// Search
const results = shallowRef<FoundPlace[]>([]);
const chosen = ref<number | null>(null);
const empty = ref('Type at least 3 letters.');
let searched = 0;
let timer: ReturnType<typeof setTimeout> | undefined;
const find = (text: string) => {
  clearTimeout(timer);
  const mine = ++searched;
  results.value = [];
  chosen.value = null;
  empty.value = text.length < 3 ? 'Type at least 3 letters.' : 'Searching…';
  if (text.length < 3) return;
  timer = setTimeout(async () => {
    const center = map?.getCenter();
    const places = await searchMap(text, center).catch(() => null);
    if (mine !== searched) return;
    results.value = places ?? [];
    empty.value = places ? 'Nothing found. Try another name, or click the map.' : "The search doesn't work right now. Click the map instead.";
  }, 350);
};
const items = computed(() => results.value.map(({ name, detail }, value) => ({ value, label: name, detail })));
const choose = (index: number | null) => {
  const found = results.value[index ?? -1];
  if (!found) return;
  map?.setView(found, ZOOM[found.type] ?? 16);
  void place(found, found);
};

/** Goes to the chosen city or barangay, as long as there is no pin. */
let shownArea = 0;
const showArea = async () => {
  const mine = ++shownArea;
  if (props.pin || !props.area) return;
  const [found] = await searchMap(props.area, undefined, 1).catch(() => []);
  if (mine !== shownArea || !found || props.pin) return;
  map?.setView(found, 11 + Math.min(props.area.split(', ').length, 3));
};
watch(() => props.area, showArea);

onMounted(async () => {
  const started = await startMap(() => box.value, props.pin ?? PHILIPPINES, props.pin ? 16 : 5);
  if (!started) return;
  ({ leaflet, map } = started);
  map.on('click', ({ latlng }) => void place(latlng));
  draw(props.pin);
  void showArea();
});
onBeforeUnmount(() => {
  clearTimeout(timer);
  map?.remove();
  map = undefined;
});
</script>

<template>
  <div ref="root" class="min-w-0">
    <AppCombobox v-model="chosen" label="Find on the map" :items="items" search remote :empty="empty" placeholder="Search a street, building or place" @find="find" @update:model-value="choose" />
    <div ref="box" role="application" aria-label="Map. With the keyboard, use the search above to place the pin." class="isolate z-0 mt-3 h-72 w-full overflow-hidden rounded-lg border-[1.5px] border-app-line bg-app-bg text-primary-600 lg:h-[21rem]" />
    <div class="mt-1.5 flex min-h-8 items-start justify-between gap-3 text-xs text-app-muted">
      <p role="status" class="pt-1">{{ status || (pin ? 'Drag the pin to the entrance of the school.' : 'Optional. Search or click the map to fill in the address.') }}</p>
      <button v-if="pin" type="button" class="min-h-8 shrink-0 font-medium text-app-link underline-offset-4 hover:underline" @click="clear">Remove pin</button>
    </div>
  </div>
</template>

<style>
@import 'leaflet/dist/leaflet.css';

.leaflet-container {
  font: inherit;
}

</style>
