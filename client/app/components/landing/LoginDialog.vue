<script setup lang="ts">
import { ApiError, BaseService } from '~/api/BaseService';
import type { User } from '~/api/types';

type View = 'sso' | 'admin' | 'forgot' | 'done';

// The Microsoft route returns { url }, the sign-in page for ENJ's Entra ID tenant.
const MICROSOFT_URL_ENDPOINT = '/api/auth/microsoft/url';
const ADMIN_LOGIN_ENDPOINT = '/api/auth/admin/login';
const FORGOT_PASSWORD_ENDPOINT = '/api/auth/forgot-password';

// Why the popup opened by itself, from the address (?login=...). The last four come from Microsoft log in.
const REASONS: Record<string, string> = {
  needed: 'Log in to open that page.',
  busy: 'Too many requests. Please wait a minute and try again.',
  ended: 'You were logged out. Please log in again.',
  offline: "Can't reach the school's server right now. Please try again in a few minutes.",
  cancelled: 'The Microsoft log in was cancelled.',
  failed: "The Microsoft log in didn't work. Please try again.",
  not_registered: "That Microsoft account isn't registered at ENJ. Please contact the school.",
  not_student: 'The student portal is only for students. Please log in to the eLMS instead.',
};

const MICROSOFT_ORIGIN = 'https://login.microsoftonline.com/';
const OPENING_MS = 600;

const api = new BaseService();
const open = useLoginDialog();
const route = useRoute();
const user = useUser();
const { isPortal, linkTo } = useSite();
/** Students only use Microsoft. NUXT_PUBLIC_PORTAL_API is for trying the portal without that. */
const hasPassword = !isPortal || !!useRuntimeConfig().public.portalApi;
let reason = '';
/** What the popup opens with. */
let first: View = 'sso';
const dialog = ref<HTMLDialogElement>();
const view = ref<View>('sso');
const loading = ref(false);
const error = ref('');
const doneMessage = ref('');
const admin = reactive({ user_id: '', password: '', remember: false });
const email = ref('');
const errors = reactive({ user_id: '', password: '', email: '' });
/** Marks the empty or wrong fields and goes to the first one. Answers whether all is fine. */
const check = async (problems: Partial<typeof errors>) => {
  Object.assign(errors, { user_id: '', password: '', email: '' });
  await nextTick();
  Object.assign(errors, problems);
  await nextTick();
  dialog.value?.querySelector<HTMLElement>('[aria-invalid=true]')?.focus();
  return !Object.values(problems).some(Boolean);
};

const title = computed(() => (view.value === 'forgot' ? 'Forgot password' : 'Log in'));

let openingTimer: ReturnType<typeof setTimeout> | undefined;
let request: AbortController | undefined;

/** Applies a change, then animates the popup from its old size to its new one. */
const morph = async (change: () => void) => {
  const box = dialog.value;
  const from = { width: `${box?.offsetWidth}px`, height: `${box?.offsetHeight}px` };
  change();
  await nextTick();
  if (!box?.open || matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  box.animate(
    [from, { width: `${box.offsetWidth}px`, height: `${box.offsetHeight}px` }],
    { duration: 420, easing: 'cubic-bezier(0.16, 1, 0.3, 1)' },
  );
};

const show = async (next: View, message = '') => {
  await morph(() => {
    loading.value = false;
    view.value = next;
    error.value = message;
  });
  dialog.value?.querySelector<HTMLElement>('[data-first]')?.focus({ preventScroll: true });
};

const stop = () => {
  clearTimeout(openingTimer);
  request?.abort();
  admin.password = '';
};

watch(open, (isOpen) => {
  stop();
  if (!isOpen) {
    dialog.value?.close();
    return;
  }
  loading.value = true;
  dialog.value?.showModal();
  openingTimer = setTimeout(() => {
    void show(first, reason);
    reason = '';
    first = 'sso';
  }, OPENING_MS);
});

onMounted(async () => {
  const asked = String(route.query.login ?? route.query.login_error ?? '');
  reason = REASONS[asked] ?? '';
  // From the page where someone chooses a password.
  if (hasPassword && (asked === 'admin' || asked === 'forgot')) first = asked;
  else if (!reason) return;
  open.value = true;
  await navigateTo('/', { replace: true });
});
onBeforeUnmount(stop);

/** Shows the loading dots while a request runs, and any error when it fails. */
const send = async (action: (signal: AbortSignal) => Promise<void>) => {
  const current = view.value;
  request = new AbortController();
  void morph(() => {
    loading.value = true;
  });

  try {
    await action(request.signal);
  } catch (err) {
    if (err instanceof ApiError && err.cancelled) return;
    await show(
      current,
      err instanceof ApiError ? err.message : 'Something went wrong. Please try again.',
    );
  }
};

const goHome = async () => {
  // Nothing of the person who was logged in before may stay on screen.
  clearNuxtData();
  open.value = false;
  await navigateTo(homePath(user.value?.role));
};

const loginWithMicrosoft = () =>
  send(async (signal) => {
    const { url } = await api.request<{ url: string }>(MICROSOFT_URL_ENDPOINT, 'POST', {}, { signal });
    if (!url?.startsWith(MICROSOFT_ORIGIN)) throw new Error('Unexpected sign-in address');
    window.location.assign(url);
  });

const loginAsAdmin = async () => {
  const isFilled = await check({ user_id: admin.user_id.trim() ? '' : 'Enter your User ID.', password: admin.password ? '' : 'Enter your password.' });
  if (!isFilled) return;
  return send(async (signal) => {
    const { data } = await api.request<{ data: User }>(ADMIN_LOGIN_ENDPOINT, 'POST', { ...admin }, { signal });
    user.value = data;
    await goHome();
  });
};

const sendResetLink = async () => {
  const isEmail = /^\S+@\S+\.\S+$/.test(email.value.trim());
  if (!(await check({ email: isEmail ? '' : 'Enter a full email address, like juan@example.com.' }))) return;
  return send(async (signal) => {
    await api.request(FORGOT_PASSWORD_ENDPOINT, 'POST', { email: email.value.trim() }, { signal });
    doneMessage.value = 'If that email belongs to an account with a password, a link to choose a new one is on its way.';
    await show('done');
  });
};
</script>

<template>
  <dialog
    ref="dialog"
    aria-label="Log in"
    class="login-dialog mx-auto mb-auto mt-5 max-w-[calc(100vw-2rem)] overflow-hidden rounded-lg bg-white p-0 text-secondary-900 shadow-[0_8px_28px_rgb(8_30_54/0.28)] outline-none sm:mt-8"
    @close="open = false"
    @click.self="open = false"
  >
    <div v-if="loading" role="status" class="flex h-[5.625rem] w-[11.25rem] items-center justify-center gap-2.5">
      <span class="sr-only">Loading</span>
      <span v-for="dot in 3" :key="dot" class="login-dot" :style="{ animationDelay: `${(dot - 1) * 160}ms` }" />
    </div>

    <div v-else :key="view" class="login-panel w-[30rem] max-w-full">
      <div class="flex items-center justify-between pl-[1.125rem] pr-1.5 pt-0.5">
        <h2 class="font-semibold">{{ title }}</h2>
        <button
          type="button"
          aria-label="Close"
          class="grid size-11 place-items-center rounded-full hover:bg-secondary-100"
          @click="open = false"
        >
          <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true">
            <path d="M5 5l14 14M19 5L5 19" />
          </svg>
        </button>
      </div>

      <div class="px-5 pb-8 pt-5 text-[0.9375rem] sm:px-8">
        <AppAlert :message="error" class="mb-5" />

        <template v-if="view === 'sso'">
          <button
            type="button"
            data-first
            class="pill w-full gap-2.5 border border-secondary-200 bg-white shadow-[0_1px_3px_rgb(12_43_75/0.12)] hover:bg-secondary-50"
            @click="loginWithMicrosoft"
          >
            <svg viewBox="0 0 21 21" class="size-[1.125rem] shrink-0" aria-hidden="true">
              <path fill="#f25022" d="M0 0h10v10H0z" />
              <path fill="#7fba00" d="M11 0h10v10H11z" />
              <path fill="#00a4ef" d="M0 11h10v10H0z" />
              <path fill="#ffb900" d="M11 11h10v10H11z" />
            </svg>
            Log in with Microsoft Entra ID
          </button>
          <button v-if="hasPassword" type="button" class="pill-primary mt-6 w-full" @click="show('admin')">{{ isPortal ? 'Log in with a password' : 'Admin log in' }}</button>
          <p v-if="isPortal" class="mt-4 text-center">Not a student? <a :href="linkTo('/')" class="inline-flex min-h-11 items-center font-medium text-primary-700 underline underline-offset-4 hover:text-primary-800">Go to the eLMS</a></p>
        </template>

        <form v-else-if="view === 'admin'" novalidate @submit.prevent="loginAsAdmin">
          <AppInput v-model="admin.user_id" label="User ID" required :error="errors.user_id" data-first autocomplete="username" autocapitalize="off" autocorrect="off" spellcheck="false" />
          <AppInput v-model="admin.password" label="Password" type="password" required :error="errors.password" autocomplete="current-password" class="mt-5" />

          <div class="mt-5 flex flex-wrap items-center justify-between gap-x-4">
            <label class="flex min-h-11 cursor-pointer items-center gap-2">
              <input v-model="admin.remember" type="checkbox" class="app-check" />
              Remember me
            </label>
            <button type="button" class="min-h-11 font-medium text-primary-700 underline-offset-4 hover:underline" @click="show('forgot')">
              Forgot password?
            </button>
          </div>

          <button type="submit" class="pill-primary mt-3 w-full">Log in</button>
          <button type="button" class="pill-dark mt-2.5 w-full" @click="show('sso')">Back to SSO</button>
        </form>

        <form v-else-if="view === 'forgot'" novalidate @submit.prevent="sendResetLink">
          <p class="mb-5 text-pretty leading-relaxed text-secondary-700">
            Enter your school email and we'll send you a link to choose a new password. If you never had one, ask the school for your link.
          </p>
          <AppInput v-model="email" label="School email" type="email" required :error="errors.email" data-first autocomplete="email" />
          <button type="submit" class="pill-primary mt-6 w-full">Send link</button>
          <button type="button" class="pill-dark mt-2.5 w-full" @click="show('admin')">Back to log in</button>
        </form>

        <p v-else role="status" class="leading-relaxed">{{ doneMessage }}</p>
      </div>
    </div>
  </dialog>
</template>

<style scoped>
/* The popup drops in from the top while the page behind it dims. */
.login-dialog {
  --drop: -3rem;
  opacity: 0;
  transform: translateY(var(--drop));
  transition:
    opacity 260ms ease-out,
    transform 420ms theme('transitionTimingFunction.out-expo'),
    overlay 420ms allow-discrete,
    display 420ms allow-discrete;
}

.login-dialog::backdrop {
  background-color: theme('colors.secondary.900 / 45%');
  opacity: 0;
  transition:
    opacity 260ms ease-out,
    overlay 420ms allow-discrete,
    display 420ms allow-discrete;
}

.login-dialog[open],
.login-dialog[open]::backdrop {
  opacity: 1;
  transform: none;
}

@starting-style {
  .login-dialog[open] {
    opacity: 0;
    transform: translateY(var(--drop));
  }

  .login-dialog[open]::backdrop {
    opacity: 0;
  }
}

.login-panel {
  --rise: 0.75rem;
  animation: login-panel 420ms theme('transitionTimingFunction.out-expo');
}

@keyframes login-panel {
  from {
    opacity: 0;
    transform: translateY(var(--rise));
  }
}

.login-dot {
  @apply size-3 rounded-full bg-primary-600;
  animation: login-dot 1s ease-in-out infinite;
}

@keyframes login-dot {
  40% {
    transform: scale(0.45);
  }

  0%,
  80%,
  100% {
    transform: scale(1);
  }
}

/* With system animations off, keep the fades and drop the movement. */
@media (prefers-reduced-motion: reduce) {
  .login-dialog {
    --drop: 0;
  }

  .login-panel {
    --rise: 0;
  }

  .login-dot {
    animation-name: login-dot-fade;
  }
}

@keyframes login-dot-fade {
  40% {
    opacity: 0.35;
  }

  0%,
  80%,
  100% {
    opacity: 1;
  }
}
</style>
