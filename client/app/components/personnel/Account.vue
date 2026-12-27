<script setup lang="ts">
import type { Role, User } from '~/api/types';

const form = defineModel<PersonnelFormData>('form', { required: true });
const photo = defineModel<File>('photo');
const props = defineProps<{ errors: Record<string, string>; roles: { value: Role; label: string; detail?: string }[]; person?: User; /** Their own account. */ isMe?: boolean; card: PersonnelCard }>();

const today = useToday();
/** Whoever changes how they log in could log in as them, see UserGuard on the server. */
const isLocked = computed(() => props.person?.can_change_login === false);
const emailHint = computed(() => {
  if (isLocked.value) return 'They also work at another school, so only an administrator can change this.';
  return form.value.role === 'teacher' ? 'The same as their Microsoft account.' : undefined;
});
</script>

<template>
  <div class="grid gap-x-10 gap-y-8 lg:grid-cols-[minmax(0,1fr)_17rem]">
    <div class="grid content-start gap-x-8 gap-y-6 sm:grid-cols-2">
      <!-- Nobody can take away their own access. -->
      <AppCombobox v-if="roles.length > 1 && !isMe" v-model="form.role" label="Account type" required :items="roles" :error="errors.role" />
      <AppImageInput v-model="photo" label="Photo" :current="person?.photo_url" :width="512" :height="512" round :error="errors.photo" :class="roles.length > 1 && !isMe ? '' : 'sm:col-span-full'" />
      <PersonnelSchools v-if="needsSchool(form.role)" v-model="form.school_uuids" :errors="errors" :person="person" class="sm:col-span-full" />
      <AppInput v-model="form.first_name" label="First name" required :maxlength="100" autocomplete="off" :error="errors.first_name" />
      <AppInput v-model="form.middle_name" label="Middle name" :maxlength="100" autocomplete="off" :error="errors.middle_name" />
      <AppInput v-model="form.last_name" label="Last name" required :maxlength="100" autocomplete="off" :error="errors.last_name" />
      <AppInput v-model="form.suffix" label="Suffix" :maxlength="10" placeholder="Jr., III" autocomplete="off" :error="errors.suffix" />
      <AppInput v-model="form.email" label="School email" required type="email" :maxlength="255" autocomplete="off" :disabled="isLocked" :hint="emailHint" :error="errors.email" />
      <AppInput v-model="form.login_id" label="User ID" required :maxlength="50" autocomplete="off" autocapitalize="off" spellcheck="false" :disabled="isLocked" :error="errors.login_id" />
      <AppInput v-model="form.birth_date" label="Date of birth" type="date" min="1900-01-02" :max="today" :error="errors.birth_date" />
      <AppInput v-if="isMe" v-model="form.password" label="New password" type="password" autocomplete="new-password" hint="Leave empty to keep the old one." :error="errors.password" />
      <AppSwitch v-if="person && !isMe && !isLocked" v-model="form.is_active" label="Active" hint="Turn this off and they can't log in anymore. Their work and grades are kept." :error="errors.is_active" class="sm:col-span-full" />
    </div>
    <section aria-label="Virtual ID" class="min-w-0">
      <p class="app-label" aria-hidden="true">Virtual ID</p>
      <PersonnelIdCard :person="card" class="mt-1.5" />
    </section>
  </div>
</template>
