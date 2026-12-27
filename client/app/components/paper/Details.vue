<script setup lang="ts">
/** Boxes with who someone is. What isn't filled in is left out. */
export interface PaperDetail { label: string; value?: string | null | false; /** Can be long, so it takes the whole width. */ isWide?: boolean }
const props = defineProps<{ title: string; items: PaperDetail[] }>();

/** Two in a row. One that stands alone before a wide one, or at the end, gets the whole row. */
const boxes = computed(() => {
  let isSecond = false;
  const filled = props.items.filter(({ value }) => value);
  return filled.map((item, index) => {
    const next = filled[index + 1];
    const isWide = item.isWide || (!isSecond && (!next || next.isWide));
    isSecond = !isWide && !isSecond;
    return { ...item, isWide };
  });
});
</script>

<template>
  <section class="mt-[5mm]">
    <PaperHeading>{{ title }}</PaperHeading>
    <dl class="grid grid-cols-2 border-l border-neutral-400">
      <div v-for="{ label, value, isWide } in boxes" :key="label" class="flex gap-[2mm] border-b border-r border-neutral-400 px-[2.5mm] py-[1.1mm] [break-inside:avoid]" :class="isWide ? 'col-span-2' : ''">
        <dt class="w-[29mm] shrink-0 text-neutral-700">{{ label }}</dt>
        <dd class="min-w-0 flex-1 font-semibold [overflow-wrap:anywhere]">{{ value }}</dd>
      </div>
    </dl>
  </section>
</template>
