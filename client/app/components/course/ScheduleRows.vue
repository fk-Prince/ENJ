<script setup lang="ts">
import type { ClassSchedule, Room, RoomTime } from '~/api/types';

/** When a class meets each week. A row can be on several days. The units of the course are its hours a week, split over all days, so the ends follow. */
const rows = defineModel<ScheduleRow[]>({ required: true });
const props = defineProps<{
  errors: Record<string, string>;
  /** Of the course. Undefined until it is chosen. */
  units?: number;
  /** Of the school of the class, with when they are used in its term. */
  rooms: Room[];
  roomsError?: string;
  /** Whether the rooms are known, or why not yet. */
  roomState: 'ready' | 'loading' | 'no-school';
  /** The class itself, and its times that are saved. */
  classId?: string;
  before?: ClassSchedule[];
  /** What a free time is looked for with. Null: something for it isn't chosen yet. */
  freeTime: { course: string; params: object } | null;
  /** What happens without a time. */
  none?: string;
}>();
defineEmits<{ retry: [] }>();

const DAYS = DAY_NAMES.map((name, index) => ({ value: index + 1, label: name.slice(0, 3), name }));
const id = useId();
const user = useUser();
const root = ref<HTMLElement>();

/** The API counts the entries, one for each day, so find the row of each error. It stays with that row when another is removed. */
const problems = ref<Record<string, Record<string, string | undefined>>>({});
watch(() => props.errors, (errors) => {
  const owners = rows.value.flatMap((row) => scheduleEntries([row]).map(() => row));
  const found: typeof problems.value = {};
  for (const [name, text] of Object.entries(errors)) {
    const [field, index, part = 'day'] = name.split('.');
    const row = field === 'schedules' && index !== undefined ? owners[Number(index)] : undefined;
    if (!row) continue;
    const ofRow = (found[row.key] ??= {});
    ofRow[part] ??= part === 'day' && !row.days.length ? 'Choose at least one day.' : text;
  }
  problems.value = found;
}, { immediate: true });
/** Another number of days changes how long every time takes, so it can solve what was wrong with all of them. An empty start stays marked. */
const forgetTimes = () => {
  found.value = '';
  for (const { key, starts_at } of rows.value) {
    const ofRow = problems.value[key];
    if (!ofRow) continue;
    ofRow.room_uuid = undefined;
    if (starts_at) ofRow.starts_at = undefined;
  }
};
const changeDays = (row: ScheduleRow) => {
  const ofRow = problems.value[row.key];
  if (ofRow) ofRow.day = undefined;
  forgetTimes();
};
/** Another start can also solve an overlap that is shown at another row. */
const changeStart = (row: ScheduleRow) => {
  for (const { key, starts_at } of rows.value) {
    const ofRow = problems.value[key];
    if (!ofRow) continue;
    if (key === row.key) ofRow.room_uuid = undefined;
    if (key === row.key || starts_at) ofRow.starts_at = undefined;
  }
};

/** Of each time. */
const minutes = computed(() => (props.units ? meetingMinutes(props.units, rows.value) : undefined));
const splitText = computed(() => (props.units && minutes.value && meetingCount(rows.value) > 1
  ? `${durationText(props.units * 60)} a week, ${durationText(minutes.value)} each time` : ''));
const endOf = (row: ScheduleRow) => {
  if (!minutes.value) return { note: 'Choose the course first' };
  if (!row.starts_at) return { note: 'Enter the start first' };
  const end = classEnd(row.starts_at, minutes.value);
  return end ? { time: clockTime(end), length: durationText(minutes.value) } : { note: 'After midnight', isLate: true };
};

// Rooms
const LONG = 8;
const saved = computed(() => new Map((props.before ?? []).flatMap(({ room, room_uuid }) => (room && room_uuid ? [[room_uuid, room] as const] : []))));
/** The day only when the row has more than one. */
const useText = (row: ScheduleRow, { course, class: used, day, starts_at, ends_at }: RoomTime) =>
  `Used by ${course.title} ${used.code}${row.days.length > 1 ? ` on ${DAY_NAMES[day - 1]}` : ''}, ${timeRange(starts_at, ends_at)}`;
/** Free rooms first. A used one can still be chosen, the server says why it isn't possible. */
const roomsOf = computed(() => Object.fromEntries(rows.value.map((row) => {
  const free: { value: string; label: string; detail?: string }[] = [];
  const used: typeof free = [];
  for (const room of props.rooms) {
    if (!room.is_active && !saved.value.has(room.uuid)) continue;
    const use = roomUse(room, row, minutes.value, props.classId);
    const chairs = counted(room.chairs.length, 'chair', 'chairs');
    (use ? used : free).push({ value: room.uuid, label: room.name, detail: use ? useText(row, use) : room.is_active ? chairs : `Inactive, ${chairs}` });
  }
  // While the rooms load, or when that failed, the name of the saved one is still known.
  const name = saved.value.get(row.room_uuid);
  if (name && !props.rooms.some(({ uuid }) => uuid === row.room_uuid)) free.unshift({ value: row.room_uuid, label: name });
  return [row.key, { items: [{ value: '', label: 'No room' }, ...free, ...used], conflict: used.find(({ value }) => value === row.room_uuid)?.detail }];
})));
const hasRooms = computed(() => props.rooms.some(({ is_active }) => is_active));
const roomHint = (row: ScheduleRow) => {
  if (props.roomState === 'no-school') return 'Choose the school first.';
  if (props.roomState === 'ready' && !props.roomsError && !hasRooms.value) return `No rooms in this school yet. ${isAdminRole(user.value?.role) ? 'Add them on the Rooms page first.' : 'An admin adds them on the Rooms page.'}`;
  return roomsOf.value[row.key]?.conflict;
};

const add = async () => {
  rows.value.push({ key: newKey(), days: [], starts_at: '', room_uuid: '' });
  await nextTick();
  root.value?.querySelector<HTMLElement>('li:last-child input')?.focus();
};
/** The server looks for a time and room that are free, also next to the other rows. */
const isFinding = ref(false);
const found = ref('');
const isBlank = (row: ScheduleRow) => !row.days.length && !row.starts_at && !row.room_uuid;
const find = async () => {
  if (!props.freeTime || isFinding.value) return;
  isFinding.value = true;
  found.value = '';
  try {
    const { course, params } = props.freeTime;
    const asked = JSON.stringify(props.freeTime);
    const taken = scheduleEntries(rows.value.filter(({ days, starts_at }) => days.length && starts_at));
    const { data: free } = await apiRequest<{ data: ClassSchedule | null }>(`/api/courses/${course}/free-time`, 'POST', { ...params, schedules: taken });
    // Another school, term or teacher was chosen in the meantime, so this may not be free for them.
    if (JSON.stringify(props.freeTime) !== asked) found.value = 'The class changed while we looked. Please try again.';
    else if (free) {
      const row = { key: newKey(), days: [free.day], starts_at: free.starts_at, room_uuid: free.room_uuid ?? '' };
      const blank = rows.value.findIndex(isBlank);
      const all = blank < 0 ? [...rows.value, row] : rows.value.map((one, index) => (index === blank ? row : one));
      const ends = props.units ? classEnd(free.starts_at, meetingMinutes(props.units, all)) : null;
      forgetTimes();
      rows.value = all;
      root.value?.dispatchEvent(new Event('input', { bubbles: true }));
      found.value = `Added ${scheduleText([{ ...free, ends_at: ends ?? free.ends_at }])}.`;
    } else {
      found.value = 'No time with a free room was found, Monday to Saturday from 7:00 AM to 9:00 PM. You can add a time yourself.';
    }
  } catch (error) {
    found.value = `Couldn't look for a free time. ${errorText(error)}`;
  }
  isFinding.value = false;
};

const remove = async (row: ScheduleRow) => {
  forgetTimes();
  rows.value = rows.value.filter(({ key }) => key !== row.key);
  // So the form knows something changed, like with a field.
  root.value?.dispatchEvent(new Event('input', { bubbles: true }));
  await nextTick();
  root.value?.querySelector<HTMLElement>('[data-add]')?.focus();
};
</script>

<template>
  <div ref="root" role="group" :aria-labelledby="id" class="min-w-0">
    <h3 :id="id" class="text-[0.8125rem] font-semibold">Schedule</h3>
    <AppAlert :message="errors.schedules ?? ''" class="mt-3" />
    <div v-if="roomsError && rows.length" class="mt-3 flex flex-wrap items-center gap-3"><AppAlert :message="`Couldn't load the rooms. ${roomsError}`" /><button type="button" class="app-button" @click="$emit('retry')">Try again</button></div>
    <ul v-if="rows.length" class="mt-3 divide-y divide-app-line border-y border-app-line">
      <li v-for="(row, index) in rows" :key="row.key" class="flex items-start gap-2 py-4">
        <div class="grid min-w-0 flex-1 grid-cols-2 gap-x-4 gap-y-4 sm:grid-cols-[8.5rem_9rem_minmax(0,1fr)] lg:grid-cols-[18rem_8.5rem_9rem_minmax(0,1fr)]">
          <fieldset class="col-span-full min-w-0 lg:col-span-1" :aria-describedby="problems[row.key]?.day ? `${id}-${row.key}` : undefined">
            <legend class="app-label">Days<span class="ml-0.5 text-app-danger" aria-hidden="true">*</span></legend>
            <div class="mt-1.5 grid grid-cols-6 gap-1">
              <label
                v-for="(day, place) in DAYS"
                :key="day.value"
                class="relative flex h-10 cursor-pointer items-center justify-center rounded-lg border-[1.5px] text-xs font-medium transition-colors sm:text-[0.8125rem] has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/50"
                :class="row.days.includes(day.value) ? 'border-primary-600 bg-primary-600 text-white' : problems[row.key]?.day ? 'border-app-danger bg-app-bg' : 'border-app-line bg-app-bg hover:bg-app-raised'"
              >
                <input v-model="row.days" type="checkbox" :value="day.value" class="sr-only" :aria-label="day.name" :aria-invalid="!!problems[row.key]?.day && !place" @change="changeDays(row)" />
                {{ day.label }}
              </label>
            </div>
            <p v-if="problems[row.key]?.day" :id="`${id}-${row.key}`" class="mt-1.5 text-xs text-app-danger">{{ problems[row.key]?.day }}</p>
          </fieldset>
          <AppInput v-model="row.starts_at" label="Starts at" required type="time" :error="problems[row.key]?.starts_at" @update:model-value="changeStart(row)" />
          <div class="min-w-0">
            <span :id="`${id}-${row.key}-end`" class="app-label">Ends at</span>
            <output :aria-labelledby="`${id}-${row.key}-end`" class="mt-1.5 flex min-h-10 items-center text-[0.8125rem] leading-snug tabular-nums">
              <span v-if="endOf(row).time">{{ endOf(row).time }}<span class="text-app-muted">, {{ endOf(row).length }}</span></span>
              <span v-else :class="endOf(row).isLate ? 'text-app-danger' : 'text-app-muted'">{{ endOf(row).note }}</span>
            </output>
          </div>
          <AppCombobox
            v-model="row.room_uuid"
            label="Room"
            :items="roomsOf[row.key]?.items ?? []"
            :search="(roomsOf[row.key]?.items.length ?? 0) > LONG"
            :disabled="roomState === 'no-school'"
            :hint="roomHint(row)"
            :error="problems[row.key]?.room_uuid"
            class="min-w-0 max-sm:col-span-full"
          />
        </div>
        <button type="button" class="app-icon-button mt-6" title="Remove" :aria-label="`Remove time ${index + 1}`" @click="remove(row)"><AppIcon name="trash" class="!size-4" /></button>
      </li>
    </ul>
    <p v-else-if="none" class="mt-1.5 text-pretty text-sm text-app-muted">{{ none }}</p>
    <p role="status" class="text-pretty text-sm text-app-muted" :class="splitText ? 'mt-3' : ''">{{ splitText }}</p>
    <div v-if="scheduleEntries(rows).length < MAX_SCHEDULES" class="mt-3 flex flex-wrap gap-2.5">
      <button type="button" data-add class="app-button gap-2" @click="add"><AppIcon name="plus" class="!size-4" />Add a time</button>
      <button type="button" class="app-button gap-2" :disabled="!freeTime || isFinding" @click="find"><AppIcon name="search" class="!size-4" />{{ isFinding ? 'Looking…' : 'Find a free time' }}</button>
    </div>
    <p role="status" class="text-pretty text-sm" :class="found ? 'mt-3' : ''">{{ found }}</p>
  </div>
</template>
