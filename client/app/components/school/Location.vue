<script setup lang="ts">
import type { User } from '~/api/types';

const form = defineModel<SchoolFormData>('form', { required: true });
defineProps<{ errors: Record<string, string> }>();

const pin = computed(() => (form.value.latitude === null || form.value.longitude === null ? null : { lat: form.value.latitude, lng: form.value.longitude }));
const movePin = (spot: Spot | null) => Object.assign(form.value, { latitude: spot?.lat ?? null, longitude: spot?.lng ?? null });
const address = useTemplateRef('address');
const area = computed(() => [form.value.barangay, form.value.city, form.value.province].filter(Boolean).join(', '));

// Branch head
const { find, items } = usePeopleSearch(
  async (search) => (await apiRequest<{ data: User[] }>('/api/users', 'GET', { staff: 1, ...(search ? { search } : {}) })).data
    .map(({ uuid, name, detail, school }) => ({ uuid, name, detail: [detail, school?.name].filter(Boolean).join(', ') })),
  () => form.value.head_uuid,
);
const heads = computed(() => {
  const chosen = form.value.head_uuid && !items.value.some(({ value }) => value === form.value.head_uuid) ? [{ value: form.value.head_uuid, label: form.value.head_name || 'Chosen before' }] : [];
  return [{ value: '', label: 'Add later' }, ...chosen, ...items.value];
});
const chooseHead = (uuid: string) => {
  form.value.head_name = uuid ? heads.value.find(({ value }) => value === uuid)?.label ?? '' : '';
};
</script>

<template>
  <div class="grid gap-x-8 gap-y-6 lg:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
    <!-- In another city the pin isn't right anymore. -->
    <AppAddress ref="address" v-model="form" :errors="errors" class="content-start" @moved="movePin(null)" />
    <div class="min-w-0">
      <SchoolMap :pin="pin" :area="area" @move="movePin" @found="address?.fillIn($event)" />
      <p v-if="errors.latitude || errors.longitude" role="alert" class="text-xs text-app-danger">The pin must be in the Philippines. Move it or remove it.</p>
    </div>

    <div class="grid gap-x-8 gap-y-6 border-t border-app-line pt-6 sm:grid-cols-2 lg:col-span-full xl:grid-cols-3">
      <AppPhoneInput v-model="form.phone" label="Phone number" required :error="errors.phone" />
      <AppInput v-model="form.email" label="Email" type="email" :maxlength="150" autocomplete="off" :error="errors.email" />
      <AppCombobox v-model="form.head_uuid" label="Branch head" search remote :items="heads" :error="errors.head_uuid" @find="find" @update:model-value="chooseHead" />
    </div>
  </div>
</template>
