<script setup lang="ts">
const form = defineModel<PersonnelFormData>('form', { required: true });
defineProps<{ errors: Record<string, string> }>();

const id = useId();
</script>

<template>
  <div class="space-y-6">
    <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2 xl:grid-cols-3">
      <AppPhoneInput v-model="form.phone" label="Mobile number" required :error="errors.phone" />
    </div>
    <div role="group" :aria-labelledby="`${id}-current`" class="border-t border-app-line pt-6">
      <h3 :id="`${id}-current`" class="font-semibold">Current address</h3>
      <AppAddress v-model="form.current_address" :errors="errors" prefix="current_address." optional class="mt-4 sm:grid-cols-2 xl:grid-cols-3 [&>:last-child]:xl:col-span-2" />
    </div>
    <div role="group" :aria-labelledby="`${id}-permanent`" class="border-t border-app-line pt-6">
      <h3 :id="`${id}-permanent`" class="font-semibold">Permanent address</h3>
      <label class="mt-2 inline-flex min-h-11 cursor-pointer items-center gap-3 text-sm"><input v-model="form.same_address" type="checkbox" class="app-check" />Same as the current address</label>
      <AppAddress v-if="!form.same_address" v-model="form.permanent_address" :errors="errors" prefix="permanent_address." optional class="mt-3 sm:grid-cols-2 xl:grid-cols-3 [&>:last-child]:xl:col-span-2" />
    </div>
    <div role="group" :aria-labelledby="`${id}-emergency`" class="border-t border-app-line pt-6">
      <h3 :id="`${id}-emergency`" class="font-semibold">Emergency contact</h3>
      <div class="mt-4 grid gap-x-8 gap-y-6 sm:grid-cols-2 xl:grid-cols-3">
        <AppInput v-model="form.emergency_name" label="Name" :maxlength="150" autocomplete="off" :error="errors.emergency_name" />
        <AppInput v-model="form.emergency_relationship" label="Relationship" :maxlength="50" autocomplete="off" placeholder="Mother, spouse" :error="errors.emergency_relationship" />
        <AppPhoneInput v-model="form.emergency_phone" label="Phone number" :error="errors.emergency_phone" />
      </div>
    </div>
  </div>
</template>
