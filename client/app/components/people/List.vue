<script setup lang="ts" generic="T extends Person & Partial<Pick<User, 'role' | 'position' | 'school' | 'schools' | 'has_password' | 'uses_password'>>">
import type { Person, User } from '~/api/types';

/** With `accounts` it is the list of the office: email in its own column, and what is special about an account. */
const props = withDefaults(defineProps<{ people: T[]; showSchool?: boolean; accounts?: boolean; /** Where a name goes to. */ to?: (person: T) => string }>(), { to: (person: Person) => userPath(person.uuid) });
defineSlots<{ actions?: (props: { person: T }) => unknown }>();

const about = (person: T) => {
  const { role, position, schools } = person;
  if (!role || !isEmployeeRole(role)) return [person.detail, props.showSchool && person.school?.name];
  return [jobTitle({ role, position }), (props.showSchool || (schools?.length ?? 0) > 1) && branchesLabel({ role, schools })];
};
const line = (person: T) => [...about(person), !props.accounts && person.email].filter(Boolean).join(', ');
/** The names behind "3 schools". */
const branchNames = ({ schools }: T) => (schools && schools.length > 1 ? schools.map(({ name }) => name).join(', ') : undefined);
</script>

<template>
  <ul class="divide-y divide-app-line overflow-hidden rounded-xl bg-app-card">
    <li v-for="person in people" :key="person.uuid" class="flex items-center gap-x-5 gap-y-3 px-4 sm:px-6" :class="accounts ? 'py-3 max-sm:gap-x-3.5' : 'flex-wrap py-4'">
      <AppAvatar :person="person" class="size-12 bg-app-raised" />
      <div class="min-w-0 flex-1" :class="accounts ? 'lg:grid lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:items-center lg:gap-x-6' : person.courses?.length ? 'sm:flex-none sm:basis-52' : ''">
        <div class="min-w-0">
          <p class="font-semibold">
            <NuxtLink :to="to(person)" class="-my-2.5 mr-2 inline-block max-w-full break-words py-2.5 underline-offset-4 hover:underline">{{ person.name }}</NuxtLink>
            <span v-if="person.is_active === false" class="inline-block rounded-full bg-app-raised px-2.5 py-0.5 text-xs font-medium text-app-muted">Inactive</span>
            <span v-else-if="accounts && person.has_password === false && person.uses_password" class="inline-block whitespace-nowrap rounded-full border border-app-line px-2.5 py-0.5 text-xs font-medium text-app-muted">No password yet</span>
          </p>
          <p class="break-words text-sm text-app-muted" :title="branchNames(person)">{{ line(person) }}</p>
        </div>
        <p v-if="accounts" class="break-words text-sm text-app-muted">{{ person.email }}</p>
      </div>
      <ul v-if="person.courses?.length" class="flex w-full flex-wrap gap-2 sm:w-auto sm:flex-1" :aria-label="`Courses with ${person.name}`">
        <li v-for="course in person.courses" :key="course.uuid">
          <NuxtLink :to="{ path: '/home', query: { q: course.title }, hash: '#courses' }" class="flex min-h-11 items-center gap-2.5 rounded-lg pr-3 text-sm transition-colors hover:bg-app-raised">
            <CourseCover :course="course" class="size-9 rounded-lg" />
            {{ course.title }}
          </NuxtLink>
        </li>
      </ul>
      <div v-if="$slots.actions" class="flex flex-wrap gap-2 sm:ml-auto" :class="accounts ? '' : 'max-sm:w-full max-sm:pl-[4.25rem]'">
        <slot name="actions" :person="person" />
      </div>
    </li>
  </ul>
</template>
