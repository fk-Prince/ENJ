<script setup lang="ts">
import type { Room } from '~/api/types';

/** Adding or changing a room with its chairs, on a page of its own like a program. */
const props = defineProps<{ room?: Room }>();
useHead({ htmlAttrs: { class: 'has-bar' } });

const old = props.room;
const { schools, hasMany, data: schoolData, error: schoolError, load } = useSchools();
const form = reactive({
  school_uuid: '',
  name: old?.name ?? '',
  floor: (old?.floor ?? '') as number | '',
  rows_count: old?.rows_count ?? 6,
  columns_count: old?.columns_count ?? 8,
  chairs: [...(old?.chairs ?? [])],
});
const route = useRoute();
const user = useUser();
/** The filter of the list is most likely the school they mean. That isn't a change of theirs. */
const listed = computed(() => schools.value.find(({ uuid }) => isSameId(uuid, String(route.query.school ?? '')))?.uuid ?? '');
const school = computed({
  get: () => form.school_uuid || listed.value,
  set: (uuid) => {
    form.school_uuid = uuid;
  },
});
/** The room goes in this one, so it comes first. */
const chosen = computed(() => {
  if (old) return schools.value.find(({ uuid }) => uuid === old.school.uuid);
  return hasMany.value ? schools.value.find(({ uuid }) => uuid === school.value) : schools.value[0];
});
const schoolItems = computed(() => schools.value.filter(({ status }) => status !== 'inactive').map(({ uuid, name, code }) => ({ value: uuid, label: name, detail: code })));

const { saving, message, errors, submit } = useForm();
// A problem is gone once its field changes, so the message on top counts only what is left.
watch(() => ({ ...form }) as Record<string, unknown>, (now, before) => {
  const left = Object.entries(errors.value).filter(([name]) => {
    const [field = ''] = name.split('.');
    // The floors and names that are possible depend on the school.
    return now[field] === before[field] && now.school_uuid === before.school_uuid;
  });
  if (left.length === Object.keys(errors.value).length) return;
  errors.value = Object.fromEntries(left);
  if (!left.length) message.value = '';
});
/** Problems of one chair, like "chairs.3", are shown with the others. */
const shownErrors = computed(() => {
  const chair = Object.entries(errors.value).find(([name]) => name.startsWith('chairs'))?.[1];
  return chair ? { ...errors.value, chairs: chair } : errors.value;
});
const problem = computed(() => {
  const fields = new Set(Object.keys(errors.value).map((name) => name.split('.')[0]));
  if (!fields.size) return message.value;
  return fields.size === 1 ? 'Please check the marked field.' : `Please check the ${fields.size} marked fields.`;
});

const { leavingTo, leave } = useLeaving(() => form);
const back = computed(() => (old ? roomPath(old.uuid) : roomsPath(hasMany.value ? chosen.value?.uuid : undefined)));
const box = ref<HTMLFormElement>();
const save = async () => {
  let answer: Room | undefined;
  const isDone = await submit(async () => {
    const { school_uuid: _, ...fields } = form;
    answer = (await apiRequest<{ data: Room }>(old ? `/api/rooms/${old.uuid}` : '/api/rooms', old ? 'PUT' : 'POST', {
      ...fields, ...(!old && hasMany.value ? { school_uuid: school.value } : {}),
    })).data;
  });
  if (isDone && answer) {
    useToast().success(old ? `Saved ${answer.name}.` : `Added ${answer.name}.`);
    await leave(roomPath(answer.uuid));
    return;
  }
  // First the fields get their problems, then they show them.
  await nextTick();
  await nextTick();
  const wrong = box.value?.querySelector<HTMLElement>('[aria-invalid=true]');
  if (wrong) wrong.focus();
  else window.scrollTo({ top: 0 });
};
const id = useId();
</script>

<template>
  <!-- Fills the page below the top bar, up to its edges, like the form of a program. -->
  <div class="-mx-4 -mb-14 flex min-h-[calc(100dvh-5.25rem)] flex-col bg-app-card px-4 pt-5 sm:-mx-7 sm:px-7">
    <h1 class="flex min-h-11 items-center break-words text-2xl font-semibold">{{ old ? `Edit ${old.name}` : 'Add room' }}</h1>
    <AppAlert :message="problem" class="mt-4" />

    <form ref="box" novalidate class="mt-4 flex flex-1 flex-col" @submit.prevent="save">
      <!-- Nothing can be changed while it is saving, it would get lost. -->
      <div :inert="saving" class="divide-y divide-app-line">
        <section :aria-labelledby="`${id}-school`" class="grid gap-x-10 gap-y-5 py-8 lg:grid-cols-[15rem_minmax(0,1fr)]">
          <h2 :id="`${id}-school`" class="font-semibold">School</h2>
          <p v-if="old" class="break-words">{{ old.school.name }}</p>
          <AppLoad v-else :data="schoolData" :error="schoolError" what="schools" @retry="load(true)">
            <AppCombobox v-if="hasMany" v-model="school" label="Which school has this room" required :search="schoolItems.length > 8" placeholder="Choose a school" :items="schoolItems" :error="errors.school_uuid" class="sm:max-w-xl" />
            <p v-else-if="chosen" class="break-words">{{ chosen.name }}</p>
            <p v-else class="text-app-muted">A room belongs to a school, and there is no school yet. <NuxtLink v-if="user?.role === 'super_admin'" to="/admin/schools/new" class="font-medium text-app-link underline underline-offset-4">Add a school first</NuxtLink></p>
          </AppLoad>
        </section>

        <template v-if="old || chosen">
          <section :aria-labelledby="`${id}-room`" class="grid gap-x-10 gap-y-5 py-8 lg:grid-cols-[15rem_minmax(0,1fr)]">
            <h2 :id="`${id}-room`" class="font-semibold">Room</h2>
            <div class="grid gap-x-8 gap-y-6 sm:grid-cols-[minmax(0,1fr)_10rem]">
              <AppInput v-model="form.name" label="Name" required :maxlength="50" autocomplete="off" placeholder="Room 101" :error="errors.name" />
              <AppInput v-model="form.floor" label="Floor" type="number" min="0" :max="chosen?.floors_count ?? 200" :error="errors.floor" />
            </div>
          </section>

          <section :aria-labelledby="`${id}-chairs`" class="grid gap-x-10 gap-y-5 py-8 lg:grid-cols-[15rem_minmax(0,1fr)]">
            <h2 :id="`${id}-chairs`" class="font-semibold">Chairs</h2>
            <RoomEditor v-model:rows="form.rows_count" v-model:columns="form.columns_count" v-model:chairs="form.chairs" :errors="shownErrors" />
          </section>
        </template>
      </div>

      <div class="-mx-4 mt-auto px-4 pt-8 sm:sticky sm:bottom-0 sm:z-10 sm:-mx-7 sm:px-7">
        <div class="-mx-4 flex flex-wrap items-center gap-3 border-t border-app-line bg-app-card px-4 py-4 sm:-mx-7 sm:px-7">
          <NuxtLink :to="back" class="app-button !px-6">Cancel</NuxtLink>
          <p class="text-xs text-app-muted"><span class="text-app-danger" aria-hidden="true">*</span> Required</p>
          <button type="submit" class="pill-primary ml-auto disabled:opacity-60" :disabled="saving || !(old || chosen)">{{ saving ? 'Please wait…' : old ? 'Save changes' : 'Add room' }}</button>
        </div>
      </div>
    </form>

    <AppDialog v-if="leavingTo" title="Discard changes?" @close="leavingTo = ''">
      <p class="leading-relaxed text-app-muted">What you changed here isn't saved yet.</p>
      <template #buttons>
        <button type="button" class="app-button !px-6" @click="leavingTo = ''">Keep editing</button>
        <button type="button" class="pill bg-danger text-white hover:brightness-90" @click="leave()">Discard</button>
      </template>
    </AppDialog>
  </div>
</template>
