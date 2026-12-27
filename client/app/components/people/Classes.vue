<script setup lang="ts">
/** For teachers: the students of each of their classes. */
const { data, error, refresh } = useCourses();
const classes = computed(() => (data.value ?? []).flatMap((course) => course.classes.map((item) => ({ course, item }))));
</script>

<template>
  <AppLoad :data="data" :error="error" what="your classes" @retry="refresh()">
    <div v-if="classes.length" class="space-y-9">
      <section v-for="{ course, item } in classes" :key="item.uuid">
        <h2 class="mb-3 text-balance break-words font-semibold">{{ className(course, item.code) }}</h2>
        <PeopleLoaded :url="`/api/classes/${item.uuid}/students`" empty="Nobody is in this class yet." />
      </section>
    </div>
    <p v-else class="text-app-muted">Your students show here once an admin gives you a class.</p>
  </AppLoad>
</template>
