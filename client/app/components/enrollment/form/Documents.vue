<script setup lang="ts">
import type { TermEnrollment } from '~/api/types';
import DocumentRows from './DocumentRows.vue';

/** Step 5: what the student brings. */
defineProps<{ enrollment: TermEnrollment; errors: Record<string, string> }>();

const list = ref<InstanceType<typeof DocumentRows>>();
const save = () => list.value!.save();
const isChanged = computed(() => list.value?.isChanged ?? false);
defineExpose({ save, isChanged });
</script>

<template>
  <div>
    <p v-if="!enrollment.required_documents?.length" class="mb-4 text-pretty text-sm">No documents are required for {{ enrollment.student_type === 'returnee' ? 'a returnee' : 'an old student' }}. You can still add some.</p>
    <DocumentRows ref="list" :enrollment="enrollment" :errors="errors" />
  </div>
</template>
