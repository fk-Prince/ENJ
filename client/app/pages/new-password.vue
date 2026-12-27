<script setup lang="ts">
import type { User } from '~/api/types';
import logo from '~/assets/images/enj-logo.png';

definePageMeta({ layout: false });
useSeoMeta({ title: 'Choose your password | ENJ Universal Skills Development Institute' });

const user = useUser();
const form = reactive({ password: '', password_confirmation: '' });
const { saving, message, errors, submit } = useForm();
const { logOut, error: logOutError } = useLogOut();
const box = ref<HTMLFormElement>();

const save = async () => {
  let saved: User | undefined;
  const done = await submit(async () => {
    saved = (await apiRequest<{ data: User }>('/api/auth/password', 'PUT', form)).data;
  });
  if (done && saved) {
    user.value = saved;
    await navigateTo(homePath(saved.role), { replace: true });
    return;
  }
  await nextTick();
  box.value?.querySelector<HTMLElement>('[aria-invalid=true]')?.focus();
};
</script>

<template>
  <main class="grid min-h-svh place-items-center bg-app-bg px-4 py-10 text-app-ink">
    <form ref="box" novalidate class="app-card w-full max-w-md p-6 sm:p-8" @submit.prevent="save">
      <img :src="logo" alt="" width="56" height="56" class="size-14" />
      <h1 class="mt-5 text-xl font-semibold">Choose your own password</h1>
      <p class="mt-2 text-pretty text-sm leading-relaxed text-app-muted">You still have the first password the school gave you. Other people could guess it, so choose one only you know.</p>

      <AppAlert :message="errors.password ? '' : message || logOutError" class="mt-5" />
      <!-- So the browser saves the password with the right User ID. -->
      <input type="text" :value="user?.login_id" autocomplete="username" readonly tabindex="-1" aria-hidden="true" class="sr-only" />
      <AppInput v-model="form.password" label="New password" required type="password" autocomplete="new-password" hint="At least 12 characters, with letters and a number." :error="errors.password" class="mt-6" />
      <AppInput v-model="form.password_confirmation" label="New password again" required type="password" autocomplete="new-password" class="mt-5" />

      <button type="submit" class="pill-primary mt-7 w-full disabled:opacity-60" :disabled="saving">{{ saving ? 'Please wait…' : 'Save and continue' }}</button>
      <button type="button" class="mt-2 min-h-11 w-full text-sm font-medium text-app-muted underline-offset-4 hover:text-app-ink hover:underline" @click="logOut">Log out</button>
    </form>
  </main>
</template>
