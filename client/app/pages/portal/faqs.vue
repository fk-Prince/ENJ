<script setup lang="ts">
definePageMeta({ layout: 'portal' });
useSeoMeta({ title: 'FAQs | ENJ Universal Skills Development Institute' });

const QUESTIONS = [
  { question: 'When do I see my grades?', answer: 'As soon as your teacher saves them. Every period has its own grade. If one is missing, ask the teacher of that subject.' },
  { question: 'Where do I pay?', answer: 'At the cashier of your school. The payment is under Balances as soon as the cashier saves it.' },
  { question: 'A payment or my balance is wrong. What do I do?', answer: 'Take your receipt to the cashier of your school. Only the cashier can correct it.' },
  { question: 'How do I change a class or its time?', answer: 'Ask the registrar of your school. Class schedule shows the change right away.' },
  { question: 'How do I print my registration and assessment form?', answer: 'Open Class schedule or Balances, choose the term and click Print form.' },
  { question: 'Why does a course of an earlier term say "In progress"?', answer: 'The school hasn\'t recorded yet whether you passed it. Ask the registrar.' },
  { question: 'Where are my lessons and assignments?', answer: 'In the eLMS. Click eLMS at the top of this page.' },
];
</script>

<template>
  <div>
    <h1 class="mb-4 text-2xl font-semibold leading-tight lg:sr-only">FAQs</h1>
    <PortalCard title="Frequently asked questions">
      <div class="divide-y divide-app-line px-5">
        <details v-for="item in QUESTIONS" :key="item.question" class="group">
          <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-6 py-3 font-medium hover:text-app-link [&::-webkit-details-marker]:hidden">{{ item.question }}<AppIcon name="down" class="!size-4 transition-transform duration-200 group-open:rotate-180 motion-reduce:transition-none" /></summary>
          <p class="max-w-[70ch] pb-4 leading-relaxed text-app-muted">{{ item.answer }}</p>
        </details>
      </div>
    </PortalCard>
  </div>
</template>
