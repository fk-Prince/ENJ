<script setup lang="ts">
import logo from '~/assets/images/enj-logo.png';

/** The first page of the student portal on its own domain. Only students get further, so the others stay here. */
const loginOpen = useLoginDialog();
const user = useUser();
const { linkTo } = useSite();
const { logOut, error } = useLogOut();
const isLeaving = ref(false);
const leave = async () => {
  isLeaving.value = true;
  await logOut();
  // Without a problem, the page loads again.
  isLeaving.value = !error.value;
};
</script>

<template>
  <section aria-labelledby="portal-title" class="flex min-h-[calc(100svh-8.125rem)] items-center border-b-4 border-accent-500 bg-secondary-800 px-6 pb-16 pt-[8.375rem] text-white md:px-[7.6vw]">
    <div class="mx-auto flex w-full max-w-[72rem] items-center justify-between gap-16">
      <div class="min-w-0 max-w-[33rem]">
        <h1 id="portal-title" class="text-balance text-4xl font-semibold leading-tight md:text-[2.75rem]">Student portal</h1>
        <template v-if="user">
          <p class="mt-4 text-pretty break-words text-lg leading-relaxed md:text-xl md:leading-relaxed">This website is only for students, and you are logged in as {{ user.name }}. Your pages are in the eLMS.</p>
          <AppAlert :message="error" class="mt-6" />
          <div class="mt-9 flex flex-wrap gap-3">
            <a :href="linkTo('/')" class="pill bg-accent-400 px-10 text-secondary-900 hover:bg-accent-300">Go to the eLMS</a>
            <button type="button" class="pill-outline disabled:cursor-not-allowed disabled:opacity-60" :disabled="isLeaving" @click="leave">{{ isLeaving ? 'Please wait…' : 'Log out' }}</button>
          </div>
        </template>
        <template v-else>
          <p class="mt-4 text-pretty text-lg leading-relaxed md:text-xl md:leading-relaxed">Log in with your ENJ Microsoft account to see your grades, class schedule, program and balances.</p>
          <button type="button" class="pill mt-9 bg-accent-400 px-10 text-secondary-900 hover:bg-accent-300" @click="loginOpen = true">Log in</button>
        </template>
      </div>
      <img :src="logo" alt="" width="308" height="301" class="hidden h-64 w-auto shrink-0 md:block lg:h-72" />
    </div>
  </section>
</template>
