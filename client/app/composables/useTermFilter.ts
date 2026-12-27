const ALL_TERMS = 'all';

/** The term and school of a list, kept in the address so they are still there after looking at one row. Without a choice it is the current term. */
export const useTermFilter = () => {
  const route = useRoute();
  const { terms, data: termData, error: termError, load: loadTerms, currentTerm } = useTerms();
  const { schools, hasMany } = useSchools();
  const setQuery = (query: Record<string, string | undefined>) => navigateTo({ query: { ...route.query, ...query } }, { replace: true });

  const term = computed({
    get: () => (route.query.term === ALL_TERMS ? ALL_TERMS : (terms.value.find(({ uuid }) => isSameId(uuid, String(route.query.term ?? ''))) ?? currentTerm.value ?? terms.value[0])?.uuid ?? ''),
    set: (uuid) => { void setQuery({ term: uuid === ALL_TERMS ? uuid : shortId(uuid) }); },
  });
  const school = computed({
    get: () => schools.value.find(({ uuid }) => isSameId(uuid, String(route.query.school ?? '')))?.uuid ?? '',
    set: (uuid) => { void setQuery({ school: shortId(uuid) || undefined }); },
  });
  const isAllTerms = computed(() => term.value === ALL_TERMS);

  return {
    terms, termData, termError, loadTerms, hasMany, term, school, isAllTerms, setQuery,
    termItems: computed(() => [...terms.value.map(({ uuid, name, is_open }) => ({ value: uuid, label: name, detail: is_open ? undefined : 'Closed' })), { value: ALL_TERMS, label: 'All terms' }]),
    schoolItems: computed(() => [{ value: '', label: 'All schools' }, ...schools.value.map(({ uuid, name, code }) => ({ value: uuid, label: name, detail: code }))]),
    /** For the API. Null while the terms aren't there yet. */
    filters: computed(() => (term.value ? { term: isAllTerms.value ? '' : term.value, school: school.value } : null)),
  };
};
