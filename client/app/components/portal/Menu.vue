<script setup lang="ts">
defineEmits<{ navigate: [] }>();
const { linkTo } = useSite();
</script>

<template>
  <nav aria-label="Student portal" class="py-3 [@media(max-height:680px)]:py-1">
    <div v-for="group in portalNav" :key="group.label ?? 'home'" class="mb-2 [@media(max-height:680px)]:mb-0">
      <p v-if="group.label" :id="`portal-${group.label}`" class="px-6 pb-1.5 pt-3 text-sm font-semibold [@media(max-height:680px)]:pb-0 [@media(max-height:680px)]:pt-2">{{ group.label }}</p>
      <ul :aria-labelledby="group.label && `portal-${group.label}`">
        <li v-for="item in group.items" :key="item.to">
          <NuxtLink :to="linkTo(item.to)" class="flex min-h-11 items-center gap-5 px-6 text-[0.9375rem] text-app-muted transition-colors hover:bg-app-raised hover:text-app-ink focus-visible:-outline-offset-4 aria-[current=page]:bg-app-raised aria-[current=page]:font-medium aria-[current=page]:text-app-ink [@media(max-height:680px)]:lg:min-h-9" @click="$emit('navigate')"><AppIcon :name="item.icon" />{{ item.label }}</NuxtLink>
        </li>
      </ul>
    </div>
  </nav>
</template>
