<script setup lang="ts">
import lessons from '~/assets/images/feature-lessons.svg?url';
import activities from '~/assets/images/feature-activities.svg?url';
import attendance from '~/assets/images/feature-attendance.svg?url';
import collaborate from '~/assets/images/feature-collaborate.svg?url';

const features = [
  {
    image: lessons,
    title: 'Open your lessons anytime',
    text: 'Read ahead, go back to past topics and watch lesson videos on a phone, tablet or computer.',
  },
  {
    image: activities,
    title: 'Answer quizzes and assignments',
    text: 'Check what you know with quizzes and hands-on tasks, then submit your work online.',
  },
  {
    image: attendance,
    title: 'Keep track of attendance',
    text: 'Teachers mark who is present, late or absent in each online class, and students can see their record.',
  },
  {
    image: collaborate,
    title: 'Work with your classmates',
    text: 'Message your class, join discussions and finish group projects without leaving the site.',
  },
];
</script>

<template>
  <section id="features" aria-labelledby="features-title" class="scroll-mt-header px-6 py-16 md:py-[5.5rem]">
    <h2 id="features-title" class="sr-only">What you can do in the ENJ eLMS</h2>
    <ul class="mx-auto grid max-w-[80rem] gap-x-12 gap-y-14 sm:grid-cols-2 xl:grid-cols-4">
      <li v-for="feature in features" :key="feature.title" class="text-center">
        <img :src="feature.image" alt="" width="440" height="330" loading="lazy" class="mx-auto w-full max-w-[15rem]" />
        <h3 class="mt-6 font-semibold">{{ feature.title }}</h3>
        <p class="mx-auto mt-3 max-w-[19rem] text-pretty text-[0.9375rem] leading-relaxed text-secondary-700">
          {{ feature.text }}
        </p>
      </li>
    </ul>
  </section>
</template>
