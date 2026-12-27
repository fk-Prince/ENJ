<script setup lang="ts">
/** Text field with its label and error, in the style of the Capstone forms. Other attributes go to the field itself. */
defineOptions({ inheritAttrs: false });
const model = defineModel<string | number | null>({ required: true });
const props = withDefaults(defineProps<{
  label: string;
  type?: string;
  required?: boolean;
  error?: string;
  hint?: string;
  maxlength?: number;
  /** More than one row makes it a text area. */
  rows?: number;
}>(), { type: 'text', error: '', hint: '', maxlength: undefined, rows: 1 });

const value = computed({
  get: () => model.value ?? '',
  set: (text) => {
    model.value = props.type === 'number' && text !== '' ? Number(text) : text;
  },
});
const id = useId();
const problem = useFieldError(() => props.error, () => model.value);
const showPassword = ref(false);
const length = computed(() => String(value.value).length);
</script>

<template>
  <div :class="$attrs.class">
    <label :for="id" class="app-label">{{ label }}<span v-if="required" class="ml-0.5 text-app-danger" aria-hidden="true">*</span></label>
    <textarea v-if="rows > 1" v-bind="{ ...$attrs, class: undefined }" :id="id" v-model="value" :rows="rows" :maxlength="maxlength" :required="required" class="app-input block !h-auto resize-none py-2.5" :class="problem ? '!border-app-danger' : ''" :aria-invalid="!!problem" :aria-describedby="`${id}-note`" />
    <div v-else class="relative">
      <input v-bind="{ ...$attrs, class: undefined }" :id="id" v-model="value" :type="showPassword ? 'text' : type" :maxlength="maxlength" :required="required" class="app-input" :class="[problem ? '!border-app-danger' : '', type === 'password' ? '!pr-11' : '']" :aria-invalid="!!problem" :aria-describedby="`${id}-note`" />
      <button v-if="type === 'password'" type="button" class="absolute bottom-0 right-0 grid size-11 place-items-center rounded-lg text-app-muted hover:text-app-ink" :aria-label="showPassword ? 'Hide password' : 'Show password'" :aria-pressed="showPassword" @click="showPassword = !showPassword"><AppIcon :name="showPassword ? 'eyeOff' : 'eye'" /></button>
    </div>
    <div :id="`${id}-note`" class="flex justify-between gap-3 text-xs">
      <p v-if="problem" class="mt-1.5 text-app-danger">{{ problem }}</p>
      <p v-else-if="hint" class="mt-1.5 text-app-muted">{{ hint }}</p>
      <span v-if="rows > 1 && maxlength" class="ml-auto mt-1.5 tabular-nums text-app-muted">{{ length }}/{{ maxlength }}</span>
    </div>
  </div>
</template>
