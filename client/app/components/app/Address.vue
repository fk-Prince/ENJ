<script setup lang="ts">
/** The fields of an address: places that exist, the street and the ZIP code. Of a school and of people. */
const form = defineModel<AddressFormData>({ required: true });
const props = defineProps<{ errors: Record<string, string>; /** What comes before the names of its errors, like "current_address.". */ prefix?: string; /** It can be left out, but not half filled in. */ optional?: boolean }>();
const emit = defineEmits<{ /** Another city was chosen by hand. */ moved: [] }>();

const { data: places, error: placesError, refresh } = useApi<Record<string, Record<string, string | null>>>('/api/places');
const toItems = (names: string[]) => names.map((name) => ({ value: name, label: name }));
const provinces = computed(() => [...(props.optional ? [{ value: '', label: 'Not chosen' }] : []), ...toItems(Object.keys(places.value ?? {}))]);
const cities = computed(() => toItems(Object.keys(places.value?.[form.value.province] ?? {})));
const isNeeded = computed(() => !props.optional || Object.values(addressForm(form.value)).some(Boolean));
const problem = (field: string) => props.errors[`${props.prefix ?? ''}${field}`];

const barangays = ref<string[]>([]);
const barangaysError = ref(false);
let latest = 0;
const loadBarangays = async () => {
  const mine = ++latest;
  const { province, city } = form.value;
  barangays.value = [];
  barangaysError.value = false;
  if (!city) return;
  try {
    const { data } = await apiRequest<{ data: string[] }>('/api/places/barangays', 'GET', { province, city });
    if (mine === latest) barangays.value = data;
  } catch {
    if (mine === latest) barangaysError.value = true;
  }
};
onMounted(loadBarangays);

/** What the page filled in itself may be replaced, what someone typed stays. */
const filled = { zip_code: form.value.zip_code, street: '' };
const fill = (field: keyof typeof filled, value: string) => {
  if (form.value[field] && form.value[field] !== filled[field]) return;
  form.value[field] = filled[field] = value;
};
const setCity = async (province: string, city: string) => {
  if (province === form.value.province && city === form.value.city) return;
  // The ZIP code belonged to the city that was there.
  if (form.value.city) form.value.zip_code = '';
  Object.assign(form.value, { province, city, barangay: '' });
  fill('zip_code', places.value?.[province]?.[city] ?? '');
  await loadBarangays();
};
/** Another city by hand: a street that was found is not there anymore. */
const chooseCity = (province: string, city: string) => {
  if (province === form.value.province && city === form.value.city) return;
  emit('moved');
  fill('street', '');
  void setCity(province, city);
  // "Not chosen" empties all of it.
  if (!province) Object.assign(form.value, { street: '', zip_code: '' });
};
let foundBarangay = '';
defineExpose({
  /** Fills in a place that was found on the map. */
  fillIn: async (found: FoundPlace) => {
    const match = matchCity(places.value ?? {}, found);
    if (match) {
      await setCity(match.province, match.city);
      const barangay = matchBarangay(barangays.value, found);
      if (barangay || form.value.barangay === foundBarangay) form.value.barangay = foundBarangay = barangay ?? '';
      if (found.zip_code) fill('zip_code', found.zip_code);
    }
    fill('street', found.street);
  },
});
</script>

<template>
  <div class="grid gap-x-8 gap-y-6">
    <div v-if="placesError" role="alert" class="col-span-full text-sm text-app-muted">
      Couldn't load the list of provinces.
      <button type="button" class="min-h-11 font-medium text-app-link underline underline-offset-4" @click="refresh()">Try again</button>
    </div>
    <AppCombobox :model-value="form.province" label="Province" :required="isNeeded" search :items="provinces" placeholder="Choose a province" :error="problem('province')" @update:model-value="chooseCity($event, '')" />
    <AppCombobox :model-value="form.city" label="City or municipality" :required="isNeeded" search :disabled="!form.province" :items="cities" :placeholder="form.province ? 'Choose a city or municipality' : 'Choose the province first'" :error="problem('city')" @update:model-value="chooseCity(form.province, $event)" />
    <div>
      <AppCombobox v-model="form.barangay" label="Barangay" :required="isNeeded" search :disabled="!form.city" :items="toItems(barangays)" :placeholder="form.city ? 'Choose a barangay' : 'Choose the city or municipality first'" :error="problem('barangay')" />
      <p v-if="barangaysError" role="alert" class="mt-1 text-xs text-app-muted">Couldn't load the barangays. <button type="button" class="min-h-8 font-medium text-app-link underline underline-offset-4" @click="loadBarangays">Try again</button></p>
    </div>
    <div class="grid gap-x-4 gap-y-6 sm:grid-cols-[1fr_7rem]">
      <AppInput v-model="form.street" label="Street" :maxlength="255" autocomplete="off" placeholder="Building, number and street" :error="problem('street')" />
      <AppInput v-model="form.zip_code" label="ZIP code" :maxlength="4" inputmode="numeric" autocomplete="off" :error="problem('zip_code')" />
    </div>
  </div>
</template>
