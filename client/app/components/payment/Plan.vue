<script setup lang="ts">
import type { EnrollmentPayment, PricePlan } from '~/api/types';

/** Chooses how the tuition is paid, without a payment. */
const props = defineProps<{ enrollment: EnrollmentPayment }>();
const emit = defineEmits<{ close: []; saved: [enrollment: EnrollmentPayment] }>();

const plan = ref<PricePlan | ''>(props.enrollment.price_plan ?? '');
const choices = computed(() => planChoices(props.enrollment));
const id = useId();
const { saving, message, errors, submit } = useForm();
const problem = useFieldError(() => errors.value.price_plan, () => plan.value);
const save = async () => {
  let saved: EnrollmentPayment | undefined;
  const isDone = await submit(async () => {
    saved = (await apiRequest<{ data: EnrollmentPayment }>(`/api/payments/${props.enrollment.uuid}/plan`, 'PUT', { price_plan: plan.value || null })).data;
  });
  if (!isDone || !saved) return;
  useToast().success('Saved how the tuition is paid.');
  // Closes first: while a popup is open, nothing behind it can get the focus.
  emit('close');
  emit('saved', saved);
};
</script>

<template>
  <AppDialog title="How the tuition is paid" :can-close="() => !saving" @close="$emit('close')">
    <form :id="`${id}-form`" novalidate @submit.prevent="save">
      <AppAlert :message="errors.price_plan ? '' : message" class="mb-4" />
      <fieldset :disabled="saving" :aria-describedby="problem ? `${id}-problem` : undefined">
        <legend class="sr-only">How the tuition is paid</legend>
        <div class="grid gap-3">
          <label
            v-for="item in choices"
            :key="item.value"
            class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border-[1.5px] px-4 py-2.5 text-sm transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/50"
            :class="plan === item.value ? 'border-primary-500 bg-primary-500/10' : problem ? 'border-app-danger bg-app-bg' : 'border-app-line bg-app-bg hover:bg-app-raised'"
          >
            <input v-model="plan" type="radio" :name="`${id}-plan`" :value="item.value" class="sr-only" :aria-invalid="!!problem" />
            <span class="min-w-0 flex-1"><span class="block font-medium">{{ item.label }}</span><span class="block tabular-nums text-app-muted">{{ item.detail }}</span></span>
            <AppIcon v-if="plan === item.value" name="check" class="!size-4 text-app-link" />
          </label>
        </div>
        <p v-if="problem" :id="`${id}-problem`" role="alert" class="mt-1.5 text-xs text-app-danger">{{ problem }}</p>
      </fieldset>
    </form>
    <template #buttons>
      <button type="button" class="app-button !px-6" :disabled="saving" @click="$emit('close')">Cancel</button>
      <button type="submit" :form="`${id}-form`" class="pill-primary disabled:opacity-60" :disabled="saving || !plan">{{ saving ? 'Please wait…' : 'Save' }}</button>
    </template>
  </AppDialog>
</template>
