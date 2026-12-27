/** Asks before leaving a page with changes that aren't saved. `leavingTo` is where to, while asking. With `isTab` also before going to another tab of the page. */
export const useLeaving = (look: () => unknown, isTab = false) => {
  const user = useUser();
  const text = () => JSON.stringify(look());
  const before = text();
  const leavingTo = ref('');
  let canLeave = false;

  /** The link to skip to the content stays on the page. */
  const page = ({ fullPath }: { fullPath: string }) => fullPath.split('#')[0];
  const ask = (to: { fullPath: string }, from: { fullPath: string }) => {
    if (page(to) === page(from)) return;
    // After being logged out there is nothing to stay for.
    if (canLeave || text() === before || !user.value) return;
    leavingTo.value = to.fullPath;
    return false;
  };
  onBeforeRouteLeave(ask);
  if (isTab) onBeforeRouteUpdate(ask);
  const onClose = (event: BeforeUnloadEvent) => {
    if (!canLeave && text() !== before) event.preventDefault();
  };
  onMounted(() => window.addEventListener('beforeunload', onClose));
  onBeforeUnmount(() => window.removeEventListener('beforeunload', onClose));

  return {
    leavingTo,
    /** Without asking. */
    leave: async (to = leavingTo.value) => {
      canLeave = true;
      await navigateTo(to);
    },
  };
};
