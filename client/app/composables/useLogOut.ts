export const useLogOut = () => {
  const error = ref('');
  const logOut = async () => {
    error.value = '';
    try {
      await apiRequest('/api/auth/logout', 'POST');
    } catch (problem) {
      error.value = errorText(problem);
      return;
    }
    // A full page load, so nothing of this person stays in the browser.
    await navigateTo('/', { external: true });
  };

  return { logOut, error };
};
