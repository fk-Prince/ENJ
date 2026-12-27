<script setup lang="ts">
/** Phone number of any country. The model has the country code in it, like "+639771171913". */
const model = defineModel<string>({ required: true });
const props = defineProps<{ label: string; required?: boolean; error?: string }>();

const countries = phoneCountries();
const saved = model.value ? readPhone(model.value) : undefined;
const country = ref(saved?.country ?? HOME_COUNTRY);
const text = ref(saved?.formatNational() ?? model.value);

const id = useId();
const number = computed(() => readPhone(text.value, country.value));
const isWrong = computed(() => !!text.value.trim() && !number.value?.isValid());
/** Only once they are done typing. */
const isDone = ref(!!text.value);
const serverProblem = useFieldError(() => props.error, () => model.value);
const problem = computed(() => {
  if (isWrong.value && (isDone.value || serverProblem.value)) return `This number isn't right for ${countryName(country.value)}. It should look like ${examplePhone(country.value)}.`;
  return serverProblem.value;
});

// A wrong number is sent as it is, so the server refuses it too.
watch([text, country], () => {
  model.value = number.value?.number ?? (text.value.trim() ? `${dialCode(country.value)} ${text.value.trim()}` : '');
});

const onInput = (event: Event) => {
  const field = event.target as HTMLInputElement;
  field.value = field.value.replace(/[^\d+()\s.-]/g, '');
  text.value = field.value;
  isDone.value = false;
  // Pasting a whole number, like +1 202 555 0123, also chooses its country.
  if (!text.value.trim().startsWith('+') || !number.value?.isValid() || !number.value.country) return;
  country.value = number.value.country;
  text.value = number.value.formatNational();
};
const onBlur = () => {
  isDone.value = true;
  if (number.value?.isValid() && number.value.country === country.value) text.value = number.value.formatNational();
};
</script>

<template>
  <div>
    <label :for="id" class="app-label">{{ label }}<span v-if="required" class="ml-0.5 text-app-danger" aria-hidden="true">*</span></label>
    <div class="mt-1.5 flex">
      <AppCombobox v-model="country" label="Country" :items="countries" search compact :class="problem ? '[&_.app-input]:!border-app-danger' : ''">
        <template #icon="{ value }"><img :src="flagUrl(value)" alt="" width="21" height="14" loading="lazy" class="h-3.5 w-[1.3125rem] shrink-0 rounded-[2px] object-cover" /></template>
      </AppCombobox>
      <input
        :id="id" :value="text" type="tel" inputmode="tel" autocomplete="off" maxlength="25" :placeholder="examplePhone(country)" :required="required"
        class="app-input !mt-0 min-w-0 flex-1 !rounded-l-none focus:relative" :class="problem ? '!border-app-danger' : ''" :aria-invalid="!!problem" :aria-describedby="problem ? `${id}-note` : undefined"
        @input="onInput" @blur="onBlur"
      />
    </div>
    <p v-if="problem" :id="`${id}-note`" class="mt-1.5 text-xs text-app-danger">{{ problem }}</p>
  </div>
</template>
