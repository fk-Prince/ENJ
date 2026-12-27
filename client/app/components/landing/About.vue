<script setup lang="ts">
import computerLab from '~/assets/images/band-computer-lab-1200.webp';
</script>

<template>
  <section aria-labelledby="about-title" class="bg-secondary-800 px-6 py-10 text-white md:py-5">
    <div class="mx-auto grid max-w-[80rem] items-center gap-8 md:grid-cols-2 md:gap-[4.5rem]">
      <img
        :src="computerLab"
        alt="Two people working through a problem together at a computer"
        width="1200"
        height="800"
        loading="lazy"
        class="aspect-[16/9] w-full rounded-3xl object-cover"
      />
      <div class="max-w-[34rem]">
        <h2 id="about-title" class="text-balance text-2xl font-semibold leading-snug">
          Learning that continues after class
        </h2>
        <p class="mt-4 text-pretty leading-relaxed text-secondary-100">
          ENJ has been building skills since 2019. The eLMS brings that work online, so students keep
          learning between classes and teachers can follow their progress from anywhere.
        </p>
        <a href="#faq" class="pill-outline mt-8">Read common questions</a>
      </div>
    </div>
  </section>
</template>
