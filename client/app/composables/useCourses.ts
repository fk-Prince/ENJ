import type { Course } from '~/api/types';

/** The courses this person may see, split into the tabs that make sense for them. */
export const useCourses = () => {
  const user = useUser();
  const { data, status, error, refresh } = useApi<Course[]>('/api/courses');

  const tabs = computed(() => {
    const courses = (data.value ?? []).filter((course) => course.is_active);
    if (user.value?.role === 'student') {
      return [
        { id: 'enrolled', label: 'Enrolled', courses: courses.filter((course) => !course.is_completed) },
        { id: 'completed', label: 'Completed', courses: courses.filter((course) => course.is_completed) },
      ];
    }
    return [{ id: 'all', label: isAdminRole(user.value?.role) ? 'All courses' : 'My courses', courses }];
  });

  return { data, status, error, refresh, tabs };
};
