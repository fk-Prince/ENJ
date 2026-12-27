<script setup lang="ts">
import type { PasswordLink, User } from '~/api/types';

/** How someone who works here gets to choose their password. The link itself is only shown right after it was made. */
const props = defineProps<{ person: User }>();
const emit = defineEmits<{ changed: [] }>();

const links = useState<Record<string, PasswordLink>>('password-links', () => ({}));
const link = computed(() => links.value[props.person.uuid]);
const until = computed(() => link.value && formatDate(schoolDate(link.value.expires_at), { month: 'short', day: 'numeric' }));

const { saving, message, submit } = useForm();
const isAsking = ref(false);
const box = ref<HTMLElement>();
const make = async () => {
  const { uuid } = props.person;
  const { password_link } = await apiRequest<{ password_link: PasswordLink }>(`/api/users/${uuid}/password-link`, 'POST');
  links.value = { ...links.value, [uuid]: password_link };
  isCopied.value = false;
  emit('changed');
};
/** The button that was pressed is gone when there is a link. */
const focusLink = async () => {
  isAsking.value = false;
  await nextTick();
  box.value?.focus();
};

const COPIED_MS = 4000;
const field = ref<HTMLInputElement>();
const isCopied = ref(false);
const copyProblem = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
const copy = async () => {
  if (!link.value) return;
  copyProblem.value = '';
  try {
    await navigator.clipboard.writeText(link.value.url);
    isCopied.value = true;
  } catch {
    // Without https the browser has no clipboard, only this older way.
    field.value?.select();
    isCopied.value = document.execCommand('copy');
  }
  if (!isCopied.value) copyProblem.value = "Couldn't copy the link. It is selected now, so copy it yourself.";
  clearTimeout(timer);
  timer = setTimeout(() => { isCopied.value = false; }, COPIED_MS);
};
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
  <section aria-label="Password">
    <div v-if="link" ref="box" tabindex="-1" class="rounded-xl border-[1.5px] border-primary-500 bg-primary-500/10 p-5 outline-none">
      <h2 class="font-semibold">Password link</h2>
      <p class="mt-1 max-w-prose text-pretty leading-relaxed">Send this link to {{ person.first_name }}. With it they choose their own password. It works once, until {{ until }}.</p>
      <div class="mt-4 flex flex-wrap gap-3">
        <input ref="field" :value="link.url" readonly aria-label="Password link" class="app-input !mt-0 min-w-0 flex-1 basis-56" @focus="field?.select()" />
        <button type="button" class="pill-primary min-w-32 gap-2 !px-5" @click="copy"><AppIcon :name="isCopied ? 'check' : 'copy'" class="!size-4" />{{ isCopied ? 'Copied' : 'Copy link' }}</button>
      </div>
      <span role="status" class="sr-only">{{ isCopied ? 'Copied the link.' : '' }}</span>
      <AppAlert :message="copyProblem" class="mt-3" />
      <p class="mt-3 break-words text-sm text-app-muted">{{ link.emailed ? `It was also emailed to ${person.email}.` : "It wasn't emailed, so send it yourself or print the slip." }} You can't see it again after you leave this page.</p>
    </div>

    <div v-else-if="person.has_password === false" class="flex flex-wrap items-center gap-x-5 gap-y-3 rounded-xl bg-app-raised p-5">
      <p class="min-w-0 flex-1 basis-56 break-words">{{ person.first_name }} hasn't chosen a password yet.</p>
      <button type="button" class="pill-primary gap-2 !px-5 disabled:opacity-60" :disabled="saving" @click="submit(make).then(focusLink)"><AppIcon name="link" class="!size-4" />{{ saving ? 'Please wait…' : 'Make a new link' }}</button>
      <AppAlert :message="message" class="w-full" />
    </div>

    <button v-else type="button" class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-app-link underline-offset-4 hover:underline" @click="isAsking = true"><AppIcon name="lock" class="!size-4" />New password link</button>

    <AppConfirm v-if="isAsking" title="Make a new password link?" button="Make new link" :action="make" @close="focusLink">The old password of {{ person.first_name }} stops working right away and they are logged out everywhere. They can log in again after choosing a new password with the link.</AppConfirm>
  </section>
</template>
