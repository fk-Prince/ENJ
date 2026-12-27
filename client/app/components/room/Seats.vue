<script setup lang="ts">
import type { ClassSeats, CourseClass } from '~/api/types';

/** Which student of a class sits where, in each room it uses. Nobody has to have a chair. */
const props = defineProps<{ item: CourseClass }>();
type Seated = Record<string, string>;

const url = `/api/classes/${props.item.uuid}/seats`;
const { data, error, refresh } = useApi<ClassSeats>(url);
const canAssign = computed(() => !!data.value?.can_assign);
const students = computed(() => new Map(data.value?.students.map((student) => [student.uuid, student])));
const nameOf = (uuid?: string) => students.value.get(uuid ?? '')?.name ?? '';

/** The student on each chair, by room. It is only sent with Save. On the server the watcher below runs before there is data, so without a draft what is saved counts. */
const drafts = ref<Record<string, Seated>>({});
const savedIn = (room: ClassSeats['rooms'][number]): Seated => Object.fromEntries(room.seats.map(({ chair, student_uuid }) => [chair, student_uuid]));
watch(data, (now) => {
  // What isn't saved yet stays, except for chairs and students that are gone.
  drafts.value = Object.fromEntries((now?.rooms ?? []).map((room) => [
    room.uuid,
    Object.fromEntries(Object.entries(drafts.value[room.uuid] ?? savedIn(room)).filter(([chair, student]) => room.chairs.includes(chair) && students.value.has(student))),
  ]));
}, { immediate: true });

const chosenRoom = ref('');
const room = computed(() => data.value?.rooms.find(({ uuid }) => uuid === chosenRoom.value) ?? data.value?.rooms[0]);
const roomId = computed({
  get: () => room.value?.uuid ?? '',
  set: (uuid) => {
    chosenRoom.value = uuid;
  },
});
const tabs = computed(() => (data.value?.rooms ?? []).map(({ uuid, name }) => ({ id: uuid, label: name })));
const numbers = computed(() => chairNumbers(room.value?.chairs ?? []));
const seated = computed<Seated>(() => drafts.value[roomId.value] ?? (room.value ? savedIn(room.value) : {}));
const chairOf = computed(() => new Map(Object.entries(seated.value).map(([chair, student]) => [student, chair])));
const waiting = computed(() => (data.value?.students ?? []).filter(({ uuid }) => !chairOf.value.has(uuid)));
const freeChairs = computed(() => (room.value?.chairs ?? []).filter((chair) => !seated.value[chair]));

/** A student or a free chair, whichever was chosen first. */
const student = ref('');
const chair = ref('');
/** What just happened, until something else is chosen. */
const said = ref('');
const choose = (next: { student?: string; chair?: string } = {}, text = '') => {
  student.value = next.student ?? '';
  chair.value = next.chair ?? '';
  said.value = text;
};
watch(roomId, () => choose());

const plan = ref<{ focus: (place?: string) => void }>();
const list = ref<HTMLElement>();
const change = (next: Seated) => {
  drafts.value = { ...drafts.value, [roomId.value]: next };
};
const seat = (uuid: string, place: string) => {
  const next = { ...seated.value };
  const from = chairOf.value.get(uuid);
  const other = next[place];
  if (from) delete next[from];
  // Two who both have a chair change places. Otherwise the other one goes back to the list.
  if (from && other) next[from] = other;
  next[place] = uuid;
  change(next);
  const rest = !other ? '' : from ? ` ${nameOf(other)} has chair ${numbers.value.get(from)}.` : ` ${nameOf(other)} has no chair now.`;
  choose({}, `${nameOf(uuid)} has chair ${numbers.value.get(place)}.${rest}`);
};
const pressChair = (place: string) => {
  const sitting = seated.value[place];
  if (student.value) {
    if (sitting === student.value) choose();
    else seat(student.value, place);
  } else if (sitting && chair.value) seat(sitting, chair.value);
  else if (sitting) choose({ student: sitting });
  else choose(chair.value === place ? {} : { chair: place });
};
const pressStudent = async (uuid: string, index: number) => {
  if (!chair.value) {
    choose(student.value === uuid ? {} : { student: uuid });
    return;
  }
  const place = chair.value;
  seat(uuid, place);
  // The button of this student is gone, so go on with the next one.
  await nextTick();
  const buttons = list.value?.querySelectorAll<HTMLElement>('button');
  const next = buttons?.[Math.min(index, buttons.length - 1)];
  if (next) next.focus();
  else plan.value?.focus(place);
};
const takeAway = async () => {
  const place = chairOf.value.get(student.value);
  if (!place) return;
  const { [place]: _, ...rest } = seated.value;
  change(rest);
  choose({}, `${nameOf(student.value)} has no chair now.`);
  await nextTick();
  plan.value?.focus(place);
};
const seatEveryone = () => {
  const free = freeChairs.value;
  const placed = waiting.value.slice(0, free.length);
  const left = waiting.value.length - placed.length;
  change({ ...seated.value, ...Object.fromEntries(placed.map(({ uuid }, index) => [free[index]!, uuid])) });
  choose({}, left ? `No free chairs left. ${counted(left, 'student has', 'students have')} no chair.` : 'Everyone has a chair.');
};
const clear = () => {
  change({});
  choose({}, 'All chairs are free now.');
};

const hint = computed(() => {
  if (student.value) {
    const place = chairOf.value.get(student.value);
    return place ? `${nameOf(student.value)}, chair ${numbers.value.get(place)}. Choose another chair to move.` : `Choose a chair for ${nameOf(student.value)}.`;
  }
  if (chair.value) return `Choose a student for chair ${numbers.value.get(chair.value)}.`;
  return said.value || (students.value.size ? 'Choose a student, then a chair.' : '');
});

const changed = computed(() => (data.value?.rooms ?? []).filter((one) => {
  const before = savedIn(one);
  const now = drafts.value[one.uuid] ?? before;
  return one.chairs.some((place) => now[place] !== before[place]);
}));
const isChanged = computed(() => canAssign.value && changed.value.length > 0);
const reset = () => {
  drafts.value = Object.fromEntries((data.value?.rooms ?? []).map((one) => [one.uuid, savedIn(one)]));
  choose();
};

const { saving, message, submit } = useForm();
const save = async () => {
  const isDone = await submit(async () => {
    // Each answer has the seats of all rooms, so a room that is saved doesn't count as changed anymore.
    for (const { uuid, chairs } of changed.value) {
      const now = drafts.value[uuid] ?? {};
      const seats = chairs.flatMap((place) => (now[place] ? [{ chair: place, student_uuid: now[place] }] : []));
      data.value = (await apiRequest<{ data: ClassSeats }>(`${url}/${uuid}`, 'PUT', { seats })).data;
    }
  });
  if (isDone) {
    choose();
    useToast().success('Saved the seat plan.');
  } else {
    // Someone may have left the class, or the room was changed. When this fails too, what is on the page stays.
    data.value = await loadData<ClassSeats>(url).catch(() => data.value);
  }
};

const { leavingTo } = useLeaving(() => isChanged.value);
// The other tabs of the class are the same page with another address.
onBeforeRouteUpdate((to) => {
  if (!isChanged.value) return;
  leavingTo.value = to.fullPath;
  return false;
});
const discard = async () => {
  const to = leavingTo.value;
  reset();
  leavingTo.value = '';
  await navigateTo(to);
};
</script>

<template>
  <section aria-labelledby="seats-title" @keydown.esc="choose()">
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-x-4 gap-y-2">
      <h2 id="seats-title" class="text-lg font-semibold">Seat plan</h2>
      <div v-if="canAssign && room && students.size" class="flex flex-wrap gap-2.5">
        <button type="button" class="app-button" :disabled="saving || !waiting.length || !freeChairs.length" @click="seatEveryone">Seat everyone</button>
        <button type="button" class="app-button" :disabled="saving || !chairOf.size" @click="clear">Clear</button>
      </div>
    </div>
    <p v-if="!item.term.is_open" class="mt-1 text-sm text-app-muted">{{ item.term.name }} is closed, so the seats can't be changed anymore.</p>

    <AppLoad :data="data" :error="error" what="the seat plan" @retry="refresh()">
      <p v-if="!room" class="app-card mt-3 text-app-muted">This class has no room yet. An admin chooses one in the schedule of the class.</p>
      <template v-else>
        <AppPillTabs v-if="tabs.length > 1" v-model="roomId" :tabs="tabs" label="Rooms of this class" panel="seats" class="mt-3" />
        <AppAlert :message="message" class="mt-4" />
        <div id="seats" :role="tabs.length > 1 ? 'tabpanel' : undefined" :aria-labelledby="tabs.length > 1 ? `tab-${roomId}` : undefined" :inert="saving" class="mt-4 grid items-start gap-5" :class="canAssign ? 'lg:grid-cols-[15rem_minmax(0,1fr)]' : ''">
          <section v-if="canAssign" aria-labelledby="waiting-title" class="min-w-0 rounded-xl bg-app-card p-3">
            <h3 id="waiting-title" class="px-2 pt-1 text-sm font-semibold">Without a chair <span class="font-normal tabular-nums text-app-muted">{{ waiting.length }}</span></h3>
            <ul v-if="waiting.length" ref="list" class="mt-2 max-h-56 space-y-1 overflow-y-auto p-1 lg:max-h-[32rem]">
              <li v-for="(person, index) in waiting" :key="person.uuid">
                <button type="button" class="flex min-h-11 w-full flex-col justify-center rounded-lg px-3 py-1.5 text-left text-sm font-medium transition-colors" :class="person.uuid === student ? 'bg-primary-600 text-white' : 'hover:bg-app-raised'" :aria-pressed="person.uuid === student" @click="pressStudent(person.uuid, index)">
                  <span class="max-w-full break-words">{{ person.name }}</span>
                  <span v-if="person.student_number" class="text-xs font-normal tabular-nums" :class="person.uuid === student ? '' : 'text-app-muted'">{{ person.student_number }}</span>
                </button>
              </li>
            </ul>
            <p v-else class="px-2 pb-1 pt-2 text-sm text-app-muted">{{ students.size ? 'Everyone has a chair.' : 'Nobody is in this class yet.' }}</p>
          </section>

          <section aria-labelledby="plan-title" class="min-w-0 rounded-xl bg-app-card p-3 sm:p-5">
            <h3 id="plan-title" class="px-1.5 font-semibold">{{ room.name }}<span class="ml-2 text-sm font-normal tabular-nums text-app-muted">{{ [floorText(room.floor), `${chairOf.size} of ${counted(room.chairs.length, 'chair', 'chairs')} taken`].filter(Boolean).join(', ') }}</span></h3>
            <!-- Always as high as its button, so the plan stays where it is. -->
            <div v-if="canAssign" class="mt-1 flex min-h-11 flex-wrap items-center gap-x-4 gap-y-1 px-1.5">
              <p role="status" class="min-w-0 break-words text-sm text-app-muted">{{ hint }}</p>
              <button v-if="chairOf.has(student)" type="button" class="app-button" @click="takeAway">Take away chair</button>
            </div>
            <RoomPlan
              v-slot="{ place, number, tabindex }"
              ref="plan"
              wide
              :look="!canAssign"
              :rows="room.rows_count"
              :columns="room.columns_count"
              :chairs="room.chairs"
              :label="canAssign ? `Chairs of ${room.name}` : `Plan of ${room.name}, ${chairOf.size} of ${counted(room.chairs.length, 'chair', 'chairs')} taken`"
              class="mt-3"
            >
              <component
                :is="canAssign ? 'button' : 'div'"
                class="flex min-w-0 flex-col items-center justify-center rounded-lg border-[1.5px] px-1.5 text-center text-xs transition-colors"
                :class="place === chair || (seated[place] && seated[place] === student)
                  ? 'border-primary-600 bg-primary-600 text-white'
                  : seated[place]
                    ? ['border-secondary-700 bg-secondary-700 text-white', canAssign ? 'hover:border-secondary-600 hover:bg-secondary-600' : '']
                    : [student ? 'border-primary-500' : 'border-app-line', 'text-app-muted', canAssign ? 'hover:bg-app-raised' : '']"
                v-bind="canAssign ? { 'type': 'button', 'data-place': place, tabindex, 'aria-pressed': place === chair || (!!seated[place] && seated[place] === student), 'aria-label': `Chair ${number}, ${nameOf(seated[place]) || 'free'}` } : {}"
                :title="nameOf(seated[place]) || undefined"
                @click="canAssign && pressChair(place)"
              >
                <span class="tabular-nums" :class="seated[place] ? 'text-[0.6875rem]' : 'text-sm font-medium'">{{ number }}</span>
                <span v-if="seated[place]" class="line-clamp-2 w-full break-words font-medium leading-tight">{{ nameOf(seated[place]) }}</span>
              </component>
            </RoomPlan>
            <!-- The plan is a picture when it can't be changed, so the names are also here for screen readers. -->
            <ul v-if="!canAssign && chairOf.size" aria-label="Students by chair" class="sr-only">
              <li v-for="place in room.chairs.filter((one) => seated[one])" :key="place">Chair {{ numbers.get(place) }}: {{ nameOf(seated[place]) }}</li>
            </ul>
          </section>
        </div>

        <div v-if="canAssign && (students.size || isChanged)" class="mt-5 flex flex-wrap justify-end gap-3">
          <button type="button" class="app-button !px-6" :disabled="saving || !isChanged" @click="reset">Cancel</button>
          <button type="button" class="pill-primary disabled:cursor-not-allowed disabled:opacity-60" :disabled="saving || !isChanged" @click="save">{{ saving ? 'Please wait…' : 'Save' }}</button>
        </div>
      </template>
    </AppLoad>

    <AppDialog v-if="leavingTo" title="Discard changes?" @close="leavingTo = ''">
      <p class="leading-relaxed text-app-muted">The seat plan isn't saved yet.</p>
      <template #buttons>
        <button type="button" class="app-button !px-6" @click="leavingTo = ''">Keep editing</button>
        <button type="button" class="pill bg-danger text-white hover:brightness-90" @click="discard">Discard</button>
      </template>
    </AppDialog>
  </section>
</template>
