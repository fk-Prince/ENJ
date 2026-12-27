<script setup lang="ts">
const { isPortal } = useSite();
useSeoMeta(isPortal
  ? {
      title: 'Student portal | ENJ Universal Skills Development Institute',
      description: 'For students of ENJ Universal Skills Development Institute, Inc. Log in to see your grades, class schedule, program and balances.',
    }
  : {
      title: 'ENJ Universal Skills Development Institute',
      description:
        'The online learning system of ENJ Universal Skills Development Institute, Inc. Log in to open lessons, submit assignments and work with your class.',
    });
</script>

<template>
  <div>
    <a
      href="#main"
      class="pill-primary fixed left-4 top-3 z-50 -translate-y-20 focus:translate-y-0"
    >
      Skip to content
    </a>
    <LandingHeader />
    <main id="main">
      <LandingPortal v-if="isPortal" />
      <template v-else>
        <LandingHero />
        <LandingFeatures />
        <LandingAbout />
        <LandingCounter />
        <LandingHelp />
      </template>
    </main>
    <LandingFooter />
    <LandingLoginDialog />
  </div>
</template>
