<script setup lang="ts">
import type { PrintedSchool } from '~/api/types';
import seal from '~/assets/images/enj-logo.png';

/** A form of the school on paper, with its name and address on top. Only for AppPaper. */
const props = defineProps<{ title: string; school?: PrintedSchool; term?: string }>();
const today = useToday();
const contact = computed(() => [showPhone(props.school?.phone ?? null), props.school?.email].filter(Boolean).join(', '));
</script>

<template>
  <!-- With more pages, each one keeps the space around it. -->
  <article class="px-[14mm] pb-[10mm] pt-[12mm] text-[9pt] leading-[1.4] text-black [-webkit-print-color-adjust:exact] [box-decoration-break:clone] [print-color-adjust:exact]">
    <header class="flex items-start gap-[5mm] border-b-2 border-secondary-800 pb-[4mm]">
      <img :src="seal" alt="" width="308" height="301" class="h-auto w-[20mm] shrink-0" />
      <div class="min-w-0 flex-1 text-center">
        <p class="text-[12pt] font-semibold leading-tight text-secondary-800">ENJ Universal Skills Development Institute, Inc.</p>
        <template v-if="school">
          <p class="mt-[0.5mm] font-medium">{{ school.name }}</p>
          <p v-if="addressText(school)">{{ addressText(school) }}</p>
          <p v-if="contact" class="[overflow-wrap:anywhere]">{{ contact }}</p>
        </template>
      </div>
      <div class="w-[40mm] shrink-0 text-right">
        <h1 class="text-balance font-semibold leading-tight" :class="title.length > 20 ? 'text-[11pt]' : 'text-[13pt]'">{{ title }}</h1>
        <p v-if="term" class="font-medium">{{ term }}</p>
        <p>{{ fullDate(today) }}</p>
      </div>
    </header>
    <slot />
  </article>
</template>
