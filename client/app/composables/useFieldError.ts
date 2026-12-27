/** The error of a field, until the person changes that field. */
export const useFieldError = (error: () => string | undefined, value: () => unknown) => {
  const shown = ref(error() ?? '');
  watch(error, (text) => {
    shown.value = text ?? '';
  });
  watch(value, () => {
    shown.value = '';
  });
  return shown;
};
