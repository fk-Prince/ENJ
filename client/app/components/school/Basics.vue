<script setup lang="ts">
import type { School } from '~/api/types';
import enjLogo from '~/assets/images/enj-logo.png';

const form = defineModel<SchoolFormData>('form', { required: true });
const logo = defineModel<File>('logo');
const props = defineProps<{ errors: Record<string, string>; logoUrl?: string | null; /** The one that was just chosen. */ newLogo?: string }>();

const id = useId();
/** How the school is going to look in the list. */
const card = computed(() => ({ ...form.value, name: form.value.name.trim(), code: form.value.code.trim(), logo_url: props.newLogo || props.logoUrl || null }) as unknown as School);
</script>

<template>
  <div class="grid gap-x-10 gap-y-8 lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_17rem_20rem]">
    <div class="grid content-start gap-x-8 gap-y-6 sm:grid-cols-2">
      <AppInput v-model="form.name" label="School name" required :maxlength="150" autocomplete="off" :error="errors.name" class="sm:col-span-full" />
      <AppInput v-model="form.code" label="School code" required :maxlength="20" autocomplete="off" :error="errors.code" />
      <AppCombobox v-model="form.status" label="Status" required :items="SCHOOL_STATUSES" :error="errors.status" />

      <fieldset :aria-describedby="errors.levels ? `${id}-levels` : undefined" class="min-w-0 sm:col-span-full">
        <legend class="app-label">Levels offered<span class="ml-0.5 text-app-danger" aria-hidden="true">*</span><span class="sr-only"> (required)</span></legend>
        <div class="mt-1.5 grid gap-x-8 gap-y-3 sm:grid-cols-2">
          <label v-for="level in SCHOOL_LEVELS" :key="level.value" class="flex min-h-[4.25rem] cursor-pointer items-center gap-3.5 rounded-lg border-[1.5px] px-4 py-3 text-sm transition-colors has-[:checked]:border-primary-500 has-[:checked]:bg-primary-500/10" :class="errors.levels && !form.levels.length ? 'border-app-danger' : 'border-app-line hover:bg-app-raised'">
            <input v-model="form.levels" type="checkbox" :value="level.value" class="app-check" :aria-invalid="!!errors.levels && !form.levels.length" />
            <span class="min-w-0"><span class="block font-medium">{{ level.label }}</span><span v-if="level.detail" class="block text-app-muted">{{ level.detail }}</span></span>
          </label>
        </div>
        <p v-if="errors.levels && !form.levels.length" :id="`${id}-levels`" class="mt-1.5 text-xs text-app-danger">{{ errors.levels }}</p>
      </fieldset>
    </div>
    <div class="min-w-0 lg:max-xl:row-start-2">
      <AppImageInput v-show="!form.uses_enj_logo" v-model="logo" label="Logo" :current="logoUrl" :width="512" :height="512" whole :error="errors.logo" />
      <template v-if="form.uses_enj_logo">
        <p class="app-label">Logo</p>
        <img :src="enjLogo" alt="ENJ logo" width="308" height="301" class="mt-1.5 h-32 w-auto" />
      </template>
      <label class="mt-3 flex min-h-9 w-fit cursor-pointer items-center gap-3 text-sm"><input v-model="form.uses_enj_logo" type="checkbox" class="app-check" />Same as the ENJ logo</label>
    </div>
    <section aria-label="Preview" class="min-w-0 lg:max-xl:row-span-2">
      <p class="app-label" aria-hidden="true">Preview</p>
      <SchoolCard :school="card" preview class="mt-1.5 max-w-[20rem]" />
    </section>
  </div>
</template>
