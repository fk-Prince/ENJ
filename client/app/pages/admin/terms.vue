<script setup lang="ts">
import type { Term } from '~/api/types';

definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Terms | ENJ Universal Skills Development Institute' });

const user = useUser();
const isAdmin = computed(() => isAdminRole(user.value?.role));
const { terms, data, error, load } = useTerms();

/** Not set: closed. Null: a new term. */
const editing = ref<Term | null>();
const closing = ref<Term>();
const removing = ref<Term>();
const saved = (name: string) => {
  useToast().success(editing.value ? `Saved ${name}.` : `Added ${name}.`);
  editing.value = undefined;
  void load(true);
};
const setOpen = async ({ uuid, name, starts_on, ends_on }: Term, is_open: boolean) => {
  await apiRequest(`/api/terms/${uuid}`, 'PUT', { name, starts_on, ends_on, is_open });
  useToast().success(is_open ? `${name} is open again.` : `Closed ${name}.`);
  await load(true);
};
const { saving, message, submit } = useForm();
/** Only closing asks first: students notice that right away. */
const toggle = (term: Term) => {
  if (term.is_open) closing.value = term;
  else void submit(() => setOpen(term, true));
};
const remove = async () => {
  await apiRequest(`/api/terms/${removing.value!.uuid}`, 'DELETE');
  useToast().success(`Deleted ${removing.value!.name}.`);
  await load(true);
};
</script>

<template>
  <div>
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-4">
      <h1 class="text-2xl font-semibold">Terms</h1>
      <button v-if="isAdmin" type="button" class="pill-primary gap-2 !px-5" @click="editing = null"><AppIcon name="plus" class="!size-4" />Add term</button>
    </div>
    <p class="mt-2 max-w-prose text-pretty text-app-muted">In a closed term nobody can be enrolled or submit work, but everything stays readable.</p>
    <AppAlert :message="message" class="mt-4" />

    <AppLoad :data="data" :error="error" what="terms" class="mt-6" @retry="load(true)">
      <div v-if="terms.length" class="mt-6 rounded-xl bg-app-card p-2 sm:p-5">
        <table class="w-full table-fixed text-left text-[0.9375rem]">
          <caption class="sr-only">Terms, newest first</caption>
          <thead class="text-xs">
            <tr class="[&>th]:bg-app-bg [&>th]:py-3 [&>th]:font-semibold">
              <th scope="col" class="rounded-l-lg px-3 sm:px-5">Term</th>
              <th scope="col" class="hidden w-60 px-2 lg:table-cell">Dates</th>
              <th scope="col" class="hidden w-20 px-2 text-right sm:table-cell">Classes</th>
              <th scope="col" class="w-24 px-3" :class="isAdmin ? 'max-md:rounded-r-lg' : 'rounded-r-lg'">Status</th>
              <th v-if="isAdmin" scope="col" class="hidden w-64 rounded-r-lg md:table-cell"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-app-line">
            <tr v-for="term in terms" :key="term.uuid">
              <th scope="row" class="px-3 py-3.5 font-medium sm:px-5">
                <span class="block break-words">{{ term.name }}</span>
                <span class="mt-0.5 block text-sm font-normal text-app-muted lg:hidden">{{ dateRange(term.starts_on, term.ends_on) }}<span class="sm:hidden">, {{ counted(term.classes_count, 'class', 'classes') }}</span></span>
                <!-- On a phone the buttons go under the name, so long names keep their space. -->
                <AdminRowActions v-if="isAdmin" :name="term.name" class="mt-2 md:hidden" @edit="editing = term" @remove="removing = term">
                  <button type="button" class="app-button" :disabled="saving" :aria-label="term.is_open ? `Close ${term.name}` : `Open ${term.name} again`" @click="toggle(term)">{{ term.is_open ? 'Close' : 'Open again' }}</button>
                </AdminRowActions>
              </th>
              <td class="hidden px-2 text-app-muted lg:table-cell">{{ dateRange(term.starts_on, term.ends_on) }}</td>
              <td class="hidden px-2 text-right tabular-nums sm:table-cell">{{ term.classes_count }}</td>
              <td class="px-3 align-top md:align-middle"><span class="inline-block rounded-full px-2.5 py-1 text-xs font-medium max-md:mt-3" :class="term.is_open ? 'bg-primary-600 text-white' : 'bg-app-raised text-app-muted'">{{ term.is_open ? 'Open' : 'Closed' }}</span></td>
              <td v-if="isAdmin" class="hidden py-2 pr-2 md:table-cell">
                <AdminRowActions :name="term.name" class="justify-end" @edit="editing = term" @remove="removing = term">
                  <button type="button" class="app-button" :disabled="saving" :aria-label="term.is_open ? `Close ${term.name}` : `Open ${term.name} again`" @click="toggle(term)">{{ term.is_open ? 'Close' : 'Open again' }}</button>
                </AdminRowActions>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="app-card mt-6 text-app-muted">{{ isAdmin ? 'No terms yet. Use Add term to make the first one, like a school year or a semester.' : 'No terms yet. An admin can add one.' }}</p>
    </AppLoad>

    <AdminTermForm v-if="editing !== undefined" :term="editing" @close="editing = undefined" @saved="saved" />
    <AppConfirm v-if="closing" :title="`Close ${closing.name}?`" button="Close term" :action="() => setOpen(closing!, false)" @close="closing = undefined">Nobody can be enrolled or removed, and students can't submit or finish anything anymore. Everything stays readable, and you can open the term again.</AppConfirm>
    <AppConfirm v-if="removing" title="Delete term?" button="Delete" :action="remove" @close="removing = undefined">"{{ removing.name }}" will be gone. This only works while it has no classes. You can't undo this.</AppConfirm>
  </div>
</template>
