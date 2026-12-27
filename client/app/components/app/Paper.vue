<script setup lang="ts">
/** Something to print instead of the page. It isn't on the screen. The rest is in main.css. */
const WAIT_MS = 5000;
const isOpen = ref(false);
const paper = ref<HTMLElement>();

const close = () => {
  document.documentElement.classList.remove('is-printing');
  isOpen.value = false;
};
const print = async () => {
  isOpen.value = true;
  await nextTick();
  const pictures = [...(paper.value?.querySelectorAll('img') ?? [])].map((picture) => picture.decode().catch(() => {}));
  const fonts = [400, 500, 600].map((weight) => document.fonts.load(`${weight} 16px Poppins`).catch(() => {}));
  await Promise.race([Promise.all([...pictures, ...fonts]), new Promise((done) => setTimeout(done, WAIT_MS))]);
  // A picture that didn't load is replaced by something else.
  await nextTick();
  if (!paper.value) return;
  document.documentElement.classList.add('is-printing');
  window.addEventListener('afterprint', close, { once: true });
  window.print();
};
defineExpose({ print });
onBeforeUnmount(() => {
  window.removeEventListener('afterprint', close);
  close();
});
</script>

<template>
  <Teleport v-if="isOpen" to="body">
    <div ref="paper" class="app-paper hidden"><slot /></div>
  </Teleport>
</template>
