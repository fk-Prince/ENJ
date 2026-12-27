import { ApiError } from '~/api/BaseService';

/** Saving state and error messages of a form. `errors` has the first problem of each field. */
export const useForm = () => {
  const saving = ref(false);
  const message = ref('');
  const errors = ref<Record<string, string>>({});

  /** Runs the action once, and answers whether it worked. */
  const submit = async (action: () => Promise<unknown>) => {
    if (saving.value) return false;
    saving.value = true;
    message.value = '';
    errors.value = {};
    try {
      await action();
      return true;
    } catch (error) {
      if (error instanceof ApiError) {
        errors.value = Object.fromEntries(Object.entries(error.errors).map(([field, problems]) => [field, problems[0] ?? '']));
      }
      message.value = Object.values(errors.value)[0] || errorText(error);
      return false;
    } finally {
      saving.value = false;
    }
  };

  return { saving, message, errors, submit };
};
