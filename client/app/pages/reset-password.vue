<script setup lang="ts">
import { ApiError, BaseService } from '~/api/BaseService';
import logo from '~/assets/images/enj-logo.png';

definePageMeta({ layout: false });
// The link in the address is as good as a password, so no other website may see it.
useSeoMeta({ title: 'Choose your password | ENJ Universal Skills Development Institute', referrer: 'no-referrer' });

const { path, query } = useRoute();
const token = String(query.token ?? '');
const email = String(query.email ?? '');
const userId = String(query.user ?? '');
// The router keeps the address in the state too, and would put it back.
onMounted(() => history.replaceState({ ...history.state, current: path }, '', path));

const view = ref<'form' | 'done' | 'missing' | 'expired'>(token && email ? 'form' : 'missing');
const form = reactive({ password: '', password_confirmation: '' });
const { saving, message, errors, submit } = useForm();
const box = ref<HTMLFormElement>();
const title = ref<HTMLElement>();

const save = async () => {
  const done = await submit(async () => {
    if (form.password && form.password !== form.password_confirmation) {
      throw new ApiError('The two passwords are not the same.', { errors: { password_confirmation: ['The two passwords are not the same.'] } });
    }
    await new BaseService().request('/api/auth/reset-password', 'POST', { token, email, ...form });
  });
  if (done) view.value = 'done';
  else if (errors.value.email || errors.value.token) view.value = 'expired';
  await nextTick();
  if (view.value === 'form') box.value?.querySelector<HTMLElement>('[aria-invalid=true]')?.focus();
  else title.value?.focus();
};

/** Opens the log in popup of the landing page. That page is only for visitors, so whoever is still logged in here is logged out first. */
const { saving: leaving, message: leaveProblem, submit: leave } = useForm();
const goToLogin = async (login: 'admin' | 'forgot') => {
  const isOut = await leave(() => new BaseService().request('/api/auth/logout', 'POST').catch((error) => {
    if (!(error instanceof ApiError && [401, 403].includes(error.status ?? 0))) throw error;
  }));
  // A full page load, so nothing of that person stays in the browser.
  if (isOut) await navigateTo(`/?login=${login}`, { external: true });
};
</script>

<template>
  <main class="grid min-h-svh place-items-center bg-app-bg px-4 py-10 text-app-ink">
    <form v-if="view === 'form'" ref="box" novalidate class="app-card w-full max-w-md p-6 sm:p-8" @submit.prevent="save">
      <img :src="logo" alt="" width="56" height="56" class="size-14" />
      <h1 class="mt-5 text-xl font-semibold">Choose your password</h1>
      <p class="mt-2 break-words text-sm leading-relaxed text-app-muted">{{ userId ? 'Your User ID is ' : 'For the account of ' }}<strong class="font-semibold text-app-ink">{{ userId || email }}</strong>.</p>

      <AppAlert :message="errors.password || errors.password_confirmation ? '' : message" class="mt-5" />
      <!-- So the browser knows which account the password is for. -->
      <input type="text" :value="userId || email" autocomplete="username" readonly tabindex="-1" aria-hidden="true" class="sr-only" />
      <AppInput v-model="form.password" label="New password" required type="password" autocomplete="new-password" hint="At least 12 characters, with letters and a number." :error="errors.password" class="mt-6" />
      <AppInput v-model="form.password_confirmation" label="New password again" required type="password" autocomplete="new-password" :error="errors.password_confirmation" class="mt-5" />

      <button type="submit" class="pill-primary mt-7 w-full disabled:opacity-60" :disabled="saving">{{ saving ? 'Please wait…' : 'Save password' }}</button>
    </form>

    <div v-else class="app-card w-full max-w-md p-6 sm:p-8">
      <img :src="logo" alt="" width="56" height="56" class="size-14" />
      <template v-if="view === 'done'">
        <h1 ref="title" tabindex="-1" class="mt-5 text-xl font-semibold outline-none">Your password is saved</h1>
        <p class="mt-2 text-pretty text-sm leading-relaxed text-app-muted">Log in with your User ID and your new password.</p>
      </template>
      <template v-else>
        <h1 ref="title" tabindex="-1" class="mt-5 text-xl font-semibold outline-none">{{ view === 'expired' ? "This link doesn't work anymore" : 'Open your link again' }}</h1>
        <p class="mt-2 text-pretty text-sm leading-relaxed text-app-muted">{{ view === 'expired' ? 'It was used already, or it is too old.' : 'This page only works with the full link you got from the school.' }} Ask the school for a new link. If you had a password before, you can also use Forgot password.</p>
      </template>

      <AppAlert :message="leaveProblem" class="mt-5" />
      <button type="button" class="pill-primary mt-7 w-full disabled:opacity-60" :disabled="leaving" @click="goToLogin('admin')">Log in</button>
      <button v-if="view !== 'done'" type="button" class="app-button mt-2.5 w-full" :disabled="leaving" @click="goToLogin('forgot')">Forgot password</button>
    </div>
  </main>
</template>
