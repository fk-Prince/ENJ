<script setup lang="ts">
import type { Friendship, Person } from '~/api/types';

const { data: friends, error, refresh: refreshFriends } = useApi<Friendship[]>('/api/friends');
const { data: requests, refresh: refreshRequests } = useApi<Friendship[]>('/api/friend-requests');
const { data: classmates } = useApi<Person[]>('/api/classmates');
const problem = ref('');
const asked = ref<string[]>([]);

const run = async (action: () => Promise<unknown>) => {
  problem.value = '';
  try {
    await action();
  } catch (failure) {
    problem.value = errorText(failure);
  }
  await Promise.all([refreshFriends(), refreshRequests()]);
};
const accept = (item: Friendship) => run(() => apiRequest(`/api/friend-requests/${item.uuid}/accept`, 'POST'));
const remove = (item: Friendship) => run(() => apiRequest(`/api/friendships/${item.uuid}`, 'DELETE'));
const ask = (person: Person) => run(async () => {
  await apiRequest('/api/friend-requests', 'POST', { user_uuid: person.uuid });
  asked.value.push(person.uuid);
});

const people = (list?: Friendship[] | null) => (list ?? []).map((item) => item.person);
const find = (list: Friendship[] | null | undefined, person: Person) => list!.find((item) => item.person.uuid === person.uuid)!;
const others = computed(() => {
  const known = [...people(friends.value), ...people(requests.value)].map((person) => person.uuid);
  return (classmates.value ?? []).filter((person) => !known.includes(person.uuid));
});
</script>

<template>
  <div class="space-y-9">
    <AppAlert :message="problem" />

    <section v-if="requests?.length" aria-labelledby="requests-title">
      <h2 id="requests-title" class="font-semibold">Wants to be your friend</h2>
      <PeopleList :people="people(requests)" class="mt-3">
        <template #actions="{ person }">
          <button type="button" class="pill-primary !px-5 text-sm" :aria-label="`Accept ${person.name}`" @click="accept(find(requests, person))">Accept</button>
          <button type="button" class="app-button" :aria-label="`Decline ${person.name}`" @click="remove(find(requests, person))">Decline</button>
        </template>
      </PeopleList>
    </section>

    <section aria-labelledby="friends-title">
      <h2 id="friends-title" class="font-semibold">Your friends</h2>
      <AppLoad :data="friends" :error="error" what="your friends" @retry="refreshFriends()">
        <PeopleList v-if="friends?.length" :people="people(friends)" class="mt-3">
          <template #actions="{ person }">
            <button type="button" class="app-button" :aria-label="`Remove ${person.name}`" @click="remove(find(friends, person))">Remove</button>
          </template>
        </PeopleList>
        <p v-else class="mt-3 text-app-muted">You have no friends here yet. Add a classmate, and they show up here once they accept.</p>
      </AppLoad>
    </section>

    <section v-if="others.length" aria-labelledby="classmates-title">
      <h2 id="classmates-title" class="font-semibold">Classmates</h2>
      <PeopleList :people="others" class="mt-3">
        <template #actions="{ person }">
          <span v-if="asked.includes(person.uuid)" class="inline-flex min-h-11 items-center gap-2 text-sm text-app-muted"><AppIcon name="check" class="!size-4" />Request sent</span>
          <button v-else type="button" class="app-button" :aria-label="`Add ${person.name}`" @click="ask(person)">Add friend</button>
        </template>
      </PeopleList>
    </section>
  </div>
</template>
