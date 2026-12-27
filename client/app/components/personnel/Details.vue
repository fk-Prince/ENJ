<script setup lang="ts">
import type { TitledDocument, User } from '~/api/types';

/** What the office knows about someone who works here. Only what is filled in. */
const props = defineProps<{ person: User }>();

interface Row { label: string; value?: string | null | false; href?: string }

const id = useId();
const today = useToday();
const day = (date: string) => formatDate(date, { month: 'long', day: 'numeric', year: 'numeric' });
const isPast = (date?: string | null) => !!date && date < today.value;
const expiry = (date: string) => `${isPast(date) ? 'expired' : 'expires'} ${day(date)}`;

const groups = computed(() => {
  const { person } = props;
  const all: { title: string; rows: Row[] }[] = [
    { title: 'Contact', rows: [
      { label: 'School email', value: person.email, href: `mailto:${person.email}` },
      { label: 'Mobile number', value: showPhone(person.phone ?? null), href: `tel:${person.phone}` },
      { label: 'Current address', value: addressText(person.current_address) },
      { label: 'Permanent address', value: addressText(person.permanent_address) },
      { label: 'Date of birth', value: person.birth_date && day(person.birth_date) },
    ] },
    { title: 'Emergency contact', rows: [
      { label: 'Name', value: person.emergency_name },
      { label: 'Relationship', value: person.emergency_relationship },
      { label: 'Phone number', value: showPhone(person.emergency_phone ?? null), href: `tel:${person.emergency_phone}` },
    ] },
    { title: 'Work', rows: [
      { label: 'Account type', value: roleLabel(person.role) },
      { label: 'User ID', value: person.login_id },
      { label: (person.schools?.length ?? 0) === 1 ? 'School' : 'Schools', value: person.schools?.map(({ name }) => name).join(', ') || branchesLabel(person) },
      { label: 'Employment type', value: EMPLOYMENT_TYPES.find(({ value }) => value === person.employment_type)?.label },
      { label: 'Date hired', value: person.hired_on && day(person.hired_on) },
      { label: 'Programs', value: person.programs?.map(({ name }) => name).join(', ') },
    ] },
    { title: 'Qualifications', rows: [
      { label: 'Highest education', value: EDUCATIONS.find(({ value }) => value === person.education)?.label },
      { label: 'Specialization', value: person.specialization },
    ] },
  ];
  return all
    .map(({ title, rows }) => ({ title, rows: rows.filter(({ value }) => value), certificates: title === 'Qualifications' ? person.certificates ?? [] : [] }))
    .filter(({ rows, certificates }) => rows.length || certificates.length);
});

const { saving, message, submit } = useForm();
const download = (item: TitledDocument) => submit(async () => saveFile(await fetchFrom(`/api/users/${props.person.uuid}/documents/${item.id}`), item.name));
</script>

<template>
  <div class="app-card divide-y divide-app-line sm:px-7 sm:py-6">
    <section v-for="(group, index) in groups" :key="group.title" :aria-labelledby="`${id}-${index}`" class="py-6 first:pt-0 last:pb-0">
      <h2 :id="`${id}-${index}`" class="font-semibold">{{ group.title }}</h2>
      <dl class="mt-3 grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2">
        <div v-for="row in group.rows" :key="row.label" class="min-w-0">
          <dt class="text-app-muted">{{ row.label }}</dt>
          <dd class="mt-0.5 break-words font-medium"><a v-if="row.href" :href="row.href" class="underline-offset-4 hover:underline">{{ row.value }}</a><template v-else>{{ row.value }}</template></dd>
        </div>
        <div v-if="group.certificates.length" class="min-w-0 sm:col-span-full">
          <dt class="text-app-muted">Certificates</dt>
          <dd class="mt-0.5">
            <ul class="space-y-1.5">
              <li v-for="(item, place) in group.certificates" :key="place" class="break-words"><span class="font-medium">{{ item.type }}, {{ item.title }}</span> <span class="text-app-muted">{{ item.number }}</span><span v-if="item.expires_on" :class="isPast(item.expires_on) ? 'font-medium text-app-danger' : 'text-app-muted'">, {{ expiry(item.expires_on) }}</span></li>
            </ul>
          </dd>
        </div>
      </dl>
    </section>

    <section v-if="person.documents?.length" :aria-labelledby="`${id}-documents`" class="py-6 first:pt-0 last:pb-0">
      <h2 :id="`${id}-documents`" class="font-semibold">Documents</h2>
      <AppAlert :message="message" class="mt-3" />
      <ul class="mt-2 divide-y divide-app-line text-sm">
        <li v-for="item in person.documents" :key="item.id" class="flex items-center gap-4 py-2">
          <div class="min-w-0 flex-1">
            <p class="break-words font-medium">{{ item.title }}</p>
            <p class="break-words text-app-muted">{{ item.name }}, {{ fileSize(item.size_bytes) }}<span v-if="item.expires_on" :class="isPast(item.expires_on) ? 'font-medium text-app-danger' : ''">, {{ expiry(item.expires_on) }}</span></p>
          </div>
          <button type="button" class="app-button shrink-0" :disabled="saving" :aria-label="`Download ${item.title}`" @click="download(item)">Download</button>
        </li>
      </ul>
    </section>
  </div>
</template>
