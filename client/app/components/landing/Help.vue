<script setup lang="ts">
const questions = [
  {
    question: 'Who can use the ENJ eLMS?',
    answer: 'ENJ students and trainees, teachers and trainers, and school staff.',
  },
  {
    question: 'How do I get an account?',
    answer: 'You log in with the Microsoft account ENJ gives you, so there is no public sign-up. If you are enrolled and have no account yet, ask your campus office.',
  },
  {
    question: 'Which programs are on the eLMS?',
    answer: 'Senior high school, college, and TESDA and tech-voc programs.',
  },
  {
    question: 'Can I use it on my phone?',
    answer: 'Yes. It opens in the browser on phones, tablets and computers, with nothing to install.',
  },
];
</script>

<template>
  <div class="px-6 py-16 md:py-[5.5rem]">
    <div class="mx-auto grid max-w-[80rem] gap-14 lg:grid-cols-[1.7fr_1fr] lg:gap-[4.5rem]">
      <section id="faq" aria-labelledby="faq-title" class="scroll-mt-28">
        <h2 id="faq-title" class="text-2xl font-semibold">Frequently asked questions</h2>
        <div class="mt-6 divide-y divide-secondary-200 border-y border-secondary-200">
          <details v-for="item in questions" :key="item.question" class="group">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-6 py-5 font-medium hover:text-primary-700 [&::-webkit-details-marker]:hidden">
              {{ item.question }}
              <svg viewBox="0 0 24 24" class="size-5 shrink-0 transition-transform duration-200 group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M5 9l7 7 7-7" />
              </svg>
            </summary>
            <p class="max-w-[65ch] pb-6 leading-relaxed text-secondary-700">{{ item.answer }}</p>
          </details>
        </div>
      </section>

      <section id="helpdesk" aria-labelledby="helpdesk-title" class="scroll-mt-28 self-start rounded-3xl bg-primary-100 p-8">
        <h2 id="helpdesk-title" class="text-2xl font-semibold">Campus Helpdesk</h2>
        <p class="mt-4 text-pretty leading-relaxed text-secondary-700">
          Can't log in with your ENJ Microsoft account? Go to your ENJ campus office and give them your
          full name and program so they can find your account.
        </p>
      </section>
    </div>
  </div>
</template>
