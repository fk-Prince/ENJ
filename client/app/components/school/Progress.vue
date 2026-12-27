<script setup lang="ts">
/** Where someone is in the form. Steps they already saw can be opened again. */
withDefaults(defineProps<{ step: number; reached: number; /** Those of a school, unless another form uses this. */ steps?: readonly { id: string; title: string }[] }>(), { steps: () => SCHOOL_STEPS });
defineEmits<{ open: [step: number] }>();
</script>

<template>
  <nav aria-label="Steps">
    <h2 id="step-title" tabindex="-1" class="text-lg font-semibold outline-none">Step {{ step }} of {{ steps.length }}: {{ steps[step - 1]!.title }}</h2>
    <ol class="mt-3 grid gap-1.5 sm:gap-3" :class="steps.length > 5 ? 'grid-cols-6' : 'grid-cols-5'">
      <li v-for="(item, index) in steps" :key="item.id">
        <button type="button" class="group block w-full py-2.5 text-left text-[0.8125rem] disabled:cursor-default md:pb-1 md:pt-0" :disabled="index + 1 > reached || index + 1 === step" :aria-current="index + 1 === step ? 'step' : undefined" :aria-label="item.title" @click="$emit('open', index + 1)">
          <span class="block h-1.5 rounded-full transition-colors" :class="index < step ? 'bg-primary-500' : 'bg-app-line'" />
          <span class="mt-2 hidden md:block" :class="[index + 1 === step ? 'font-semibold' : 'text-app-muted', index + 1 <= reached ? 'group-enabled:group-hover:text-app-ink group-enabled:group-hover:underline' : '', 'underline-offset-4']">{{ item.title }}</span>
        </button>
      </li>
    </ol>
  </nav>
</template>
