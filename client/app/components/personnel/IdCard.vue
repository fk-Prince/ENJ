<script setup lang="ts">
import { renderSVG } from 'uqr';
import type { User } from '~/api/types';
import seal from '~/assets/images/enj-logo.png';

/** The ID of someone who works here, 54 by 85.6 mm. Also shown while they are being added.
 * All sizes are parts of the width (cqw), so it looks the same on a phone and on paper. */
const props = defineProps<{ person: Pick<User, 'name' | 'photo_url' | 'role' | 'position' | 'schools'> & { employee_number?: string | null } }>();

const isBroken = ref(false);
watch(() => props.person.photo_url, () => { isBroken.value = false; });
const photo = computed(() => (isBroken.value ? null : props.person.photo_url));

const name = computed(() => props.person.name.trim());
const initials = computed(() => {
  const words = name.value.split(/\s+/).filter((word) => word && !/^(jr|sr|[ivx]+)\.?$/i.test(word));
  return [words[0], words.length > 1 ? words.at(-1) : ''].map((word) => [...(word ?? '')][0] ?? '').join('').toUpperCase();
});
/** Long names, or names with one very long word, get smaller letters. */
const nameSize = computed(() => {
  const longest = Math.max(0, ...name.value.split(/\s+/).map((word) => word.length));
  if (name.value.length > 44 || longest > 16) return 'text-[5.2cqw]';
  return name.value.length > 24 || longest > 12 ? 'text-[6.4cqw]' : 'text-[8cqw]';
});
/** What fits in two lines. */
const LONGEST_BRANCHES = 40;
const branches = computed(() => {
  const names = (props.person.schools ?? []).map((school) => school.name).join(', ');
  return names && names.length <= LONGEST_BRANCHES ? names : branchesLabel(props.person);
});
const code = computed(() => (props.person.employee_number ? renderSVG(props.person.employee_number, { ecc: 'M', border: 3 }) : ''));
</script>

<template>
  <article :aria-label="name ? `ID of ${name}` : 'ID'" class="w-[17rem] max-w-full [container-type:inline-size] [-webkit-print-color-adjust:exact] [print-color-adjust:exact]">
    <div class="relative isolate flex aspect-[54/85.6] w-full flex-col overflow-hidden rounded-[5.9cqw] bg-secondary-800 text-center leading-tight text-white">
      <img :src="seal" alt="" width="308" height="301" class="pointer-events-none absolute -right-[34cqw] top-[22cqw] -z-10 h-auto w-[105cqw] max-w-none opacity-[0.09]" />

      <div class="flex shrink-0 items-center gap-[3cqw] px-[6cqw] pt-[6cqw] text-left">
        <img :src="seal" alt="" width="308" height="301" class="h-auto w-[17cqw] shrink-0" />
        <p class="text-[4.7cqw] font-semibold leading-[1.25]">ENJ Universal Skills Development Institute, Inc.</p>
      </div>

      <div class="mx-auto mt-[4.5cqw] size-[54cqw] shrink-0 overflow-hidden rounded-[4cqw] border-[1.2cqw] border-white bg-primary-600">
        <img v-if="photo" :src="photo" alt="" class="size-full object-cover" @error="isBroken = true" />
        <span v-else class="grid size-full place-items-center text-[19cqw] font-semibold" aria-hidden="true">
          <template v-if="initials">{{ initials }}</template>
          <AppIcon v-else name="user" class="!size-[25cqw]" />
        </span>
      </div>

      <div class="flex min-h-0 flex-1 flex-col items-center justify-center px-[5cqw]">
        <p class="line-clamp-3 max-w-full text-balance font-semibold leading-[1.15] [overflow-wrap:anywhere]" :class="[nameSize, name ? '' : 'text-white/70']">{{ name || 'Full name' }}</p>
        <p class="mt-[1.2cqw] line-clamp-2 max-w-full text-balance text-[4.6cqw] font-medium text-accent-400 [overflow-wrap:anywhere]">{{ jobTitle(person) }}</p>
      </div>

      <div class="mx-[3.5cqw] mb-[3.5cqw] flex h-[33cqw] shrink-0 items-center gap-[2cqw] rounded-[3.5cqw] bg-white pl-[4cqw] pr-[2cqw] text-left text-secondary-800">
        <dl class="min-w-0 flex-1 text-[4.3cqw]">
          <dt class="text-[3.6cqw] text-secondary-600">Employee number</dt>
          <dd class="font-semibold tabular-nums [overflow-wrap:anywhere]">{{ person.employee_number || 'Given when saved' }}</dd>
          <template v-if="branches">
            <dt class="mt-[1.8cqw] text-[3.6cqw] text-secondary-600">{{ (person.schools?.length ?? 0) === 1 ? 'School' : 'Schools' }}</dt>
            <dd class="line-clamp-2 font-semibold [overflow-wrap:anywhere]">{{ branches }}</dd>
          </template>
        </dl>
        <!-- Only squares, made here from the text. -->
        <div v-if="code" class="size-[29cqw] shrink-0" aria-hidden="true" v-html="code" />
        <div v-else class="mr-[2cqw] size-[23cqw] shrink-0 rounded-[2cqw] border-[0.5cqw] border-dashed border-secondary-300" aria-hidden="true" />
      </div>
    </div>
  </article>
</template>
