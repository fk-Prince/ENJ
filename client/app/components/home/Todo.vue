<script setup lang="ts">
import type { Todo } from '~/api/types';

const user = useUser();

const { data: todos, error: loadError, refresh } = useApi<Todo[]>('/api/todos');
const text = ref('');
const problem = ref('');
const adding = ref(false);

/** Shows the change right away, and goes back to the saved list when it fails. */
const change = async (next: Todo[], request: () => Promise<unknown>) => {
  todos.value = next;
  problem.value = '';
  try {
    await request();
  } catch (error) {
    problem.value = errorText(error);
    await refresh();
  }
};
const setDone = (todo: Todo, done: boolean) =>
  change((todos.value ?? []).map((item) => (item.uuid === todo.uuid ? { ...item, done } : item)), () => apiRequest(`/api/todos/${todo.uuid}`, 'PUT', { done }));
const remove = (todo: Todo) =>
  change((todos.value ?? []).filter((item) => item.uuid !== todo.uuid), () => apiRequest(`/api/todos/${todo.uuid}`, 'DELETE'));

const add = async () => {
  const value = text.value.trim();
  if (!value || adding.value) return;
  adding.value = true;
  problem.value = '';
  try {
    const { data } = await apiRequest<{ data: Todo }>('/api/todos', 'POST', { text: value });
    todos.value = [...(todos.value ?? []), data];
    text.value = '';
  } catch (error) {
    problem.value = errorText(error);
  } finally {
    adding.value = false;
  }
};
</script>

<template>
  <section aria-labelledby="todo-title" class="app-card">
    <h2 id="todo-title" class="font-semibold">To-do</h2>
    <HomeAssignmentsDue v-if="user?.role === 'student'" class="mt-1" />
    <AppLoad :data="todos" :error="loadError" what="your tasks" @retry="refresh()">
    <ul v-if="todos?.length" class="mt-2">
      <li v-for="todo in todos" :key="todo.uuid" class="flex items-center gap-1 text-sm">
        <label class="flex min-h-11 min-w-0 flex-1 cursor-pointer items-center gap-3">
          <input :checked="todo.done" type="checkbox" class="app-check" @change="setDone(todo, !todo.done)" />
          <span class="min-w-0 break-words" :class="todo.done ? 'text-app-muted line-through' : ''">{{ todo.text }}</span>
        </label>
        <button type="button" class="app-icon-button -mr-2.5 text-app-muted" :aria-label="`Remove ${todo.text}`" @click="remove(todo)">
          <AppIcon name="close" class="!size-4" />
        </button>
      </li>
    </ul>
    <p v-else class="mt-3 text-sm text-app-muted">No tasks yet. Add one below.</p>
    </AppLoad>
    <p v-if="problem" role="alert" class="mt-2 text-sm text-app-danger">{{ problem }}</p>
    <form class="mt-3 flex gap-2" @submit.prevent="add">
      <input v-model="text" type="text" maxlength="120" aria-label="New task" placeholder="Add a task" class="app-input !mt-0 min-w-0 flex-1" />
      <button type="submit" aria-label="Add task" class="grid size-11 shrink-0 place-items-center rounded-lg bg-primary-600 text-white transition-colors hover:bg-primary-700">
        <AppIcon name="plus" />
      </button>
    </form>
  </section>
</template>
