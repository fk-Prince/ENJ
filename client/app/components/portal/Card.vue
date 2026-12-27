<script setup lang="ts">
/** A part of a page in the portal: a bar with a gold line below it, and then what it is about. */
defineProps<{ title: string; detail?: string; /** Where the link on the right goes to. */ more?: { to: string; label: string; about?: string } }>();
const id = useId();
const { linkTo } = useSite();
</script>

<template>
  <section :aria-labelledby="id" class="overflow-hidden rounded-lg bg-app-card shadow-[0_1px_4px_rgb(8_30_54/0.08)]">
    <header class="flex min-h-14 items-center justify-between gap-4 border-b border-accent-500 bg-app-raised/50 px-5 py-2.5">
      <div class="min-w-0">
        <h2 :id="id" class="break-words font-semibold leading-snug">{{ title }}</h2>
        <p v-if="detail" class="break-words text-xs text-app-muted">{{ detail }}</p>
      </div>
      <NuxtLink v-if="more" :to="linkTo(more.to)" class="-my-1 inline-flex min-h-11 shrink-0 items-center text-sm font-medium text-app-link underline-offset-4 hover:underline" :aria-label="more.about">{{ more.label }}</NuxtLink>
    </header>
    <slot />
  </section>
</template>
