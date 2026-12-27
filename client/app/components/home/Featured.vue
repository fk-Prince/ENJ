<script setup lang="ts">
import type { Course } from '~/api/types';
import classroom from '~/assets/images/hero-classroom-1920.webp';
import computerLab from '~/assets/images/band-computer-lab-1200.webp';
import cookery from '~/assets/images/banner-cookery-1200.webp';
import drafting from '~/assets/images/hero-techvoc-1920.webp';

interface Slide {
  id: string;
  title: string;
  text: string;
  image: string;
  /** Button label and the page it opens. */
  action: string;
  to: string;
  /** Shows the student's progress in this course. */
  course?: Course;
}

const user = useUser();
/** Students have slides about their courses, and teachers about their classes. */
const isTeacher = user.value?.role === 'teacher';
const courses = user.value?.role === 'student' || isTeacher ? useCourses().tabs : undefined;
const toGrade = isTeacher ? useToGrade().data : undefined;

const LOCKER: Slide = { id: 'locker', title: 'Keep your files in one place', text: 'Save files to your locker and open them on any computer.', image: drafting, action: 'Open your locker', to: '/resources?tab=locker' };
const CATALOG: Slide = { id: 'catalog', title: 'Find extra materials', text: 'See the files your teachers and the school share.', image: computerLab, action: 'Open the catalog', to: '/resources?tab=catalog' };
const FRIENDS: Slide = { id: 'friends', title: 'Study with your classmates', text: 'Add friends and see which courses you share.', image: classroom, action: 'Find friends', to: '/users?tab=friends' };
const COURSES: Slide = { id: 'courses', title: 'Set up your courses', text: 'Add a course with its modules, then its classes with a teacher and students.', image: cookery, action: 'Manage courses', to: '/courses' };
const ACCOUNTS: Slide = { id: 'accounts', title: 'Manage accounts', text: 'Add students, teachers and parents, or change their details.', image: classroom, action: 'Manage users', to: '/users' };
const ENROLLMENT: Slide = { id: 'enrollment', title: 'Enroll your students', text: 'Start an enrollment for this term, or continue one that was left open.', image: cookery, action: 'Open enrollment', to: '/admin/enrollment' };
const PAYMENTS: Slide = { id: 'payments', title: 'Receive payments', text: 'See who can pay their enrollment fee now, and who still has tuition to pay.', image: cookery, action: 'Open payments', to: '/admin/payments' };
const STUDENTS: Slide = { id: 'students', title: 'Keep accounts up to date', text: 'Add students and parents, or change their details.', image: classroom, action: 'Manage students', to: '/admin/students' };

/** Up to three classes of this teacher, first the ones with work to grade. */
const classSlides = () => {
  const work = toGrade?.value ?? [];
  const slides = (courses?.value[0]?.courses ?? []).flatMap((course) => course.classes.filter((item) => item.term.is_open).map((item) => {
    const mine = work.filter((one) => one.class?.uuid === item.uuid);
    const count = mine.reduce((sum, one) => sum + (one.waiting_count ?? 0), 0);
    return {
      id: item.uuid,
      count,
      title: className(course, item.code),
      text: count ? `${counted(count, 'student waits', 'students wait')} for a grade.` : `${counted(item.students_count ?? 0, 'student', 'students')}${toGrade?.value && item.students_count ? ', nothing to grade' : ''}.`,
      image: course.cover_url ?? computerLab,
      action: count ? 'Grade work' : 'Open class',
      to: coursePath(course.uuid, mine[0]?.uuid, item.uuid),
    };
  }));
  return slides.sort((a, b) => b.count - a.count).slice(0, 3);
};

/** Students first see the next module of up to three courses. */
const featured = computed<Slide[]>(() => {
  if (user.value?.role === 'school_registrar') return [ENROLLMENT, STUDENTS, CATALOG];
  if (user.value?.role === 'school_cashier') return [PAYMENTS, CATALOG];
  if (isAdminRole(user.value?.role)) return [COURSES, ACCOUNTS, CATALOG];
  if (isTeacher) return [...classSlides(), CATALOG, LOCKER];
  if (user.value?.role !== 'student') return [CATALOG, LOCKER];

  const lessons = (courses?.value[0]?.courses ?? []).filter((course) => course.next_lesson).slice(0, 3).map((course) => ({
    id: course.uuid,
    title: course.next_lesson!.title,
    text: `Next module in ${course.title}`,
    image: course.cover_url ?? computerLab,
    action: 'View course',
    to: coursePath(course.uuid),
    course,
  }));
  return [...lessons, CATALOG, FRIENDS];
});

const { slider, atStart, atEnd, current, measure, slide, showItem } = useSlider();

watch(featured, () => measure(), { flush: 'post' });

// Moves on by itself every 10 seconds and starts over after the last slide.
// It waits while the mouse is over it or a keyboard user is inside it.
const AUTO_SLIDE_MS = 10_000;
const hovered = ref(false);
const focused = ref(false);
const onFocus = (event: FocusEvent) => {
  focused.value = (event.target as HTMLElement).matches(':focus-visible');
};

onMounted(() => {
  // Every slide change restarts the 10 seconds, so a slide you picked yourself stays just as long.
  watch([current, hovered, focused], (_, __, onCleanup) => {
    if (hovered.value || focused.value || user.value?.settings?.display.auto_slide === false) return;
    const timer = setInterval(() => {
      if (!document.hidden) showItem(atEnd.value ? 0 : current.value + 1);
    }, AUTO_SLIDE_MS);
    onCleanup(() => clearInterval(timer));
  }, { immediate: true });
});

const arrowClass = 'grid size-11 place-items-center rounded-full transition-colors hover:bg-white/15 aria-disabled:cursor-default aria-disabled:opacity-40 aria-disabled:hover:bg-transparent';
</script>

<template>
  <section
    aria-roledescription="carousel"
    aria-label="Highlights"
    class="relative overflow-hidden rounded-xl bg-secondary-800 text-white"
    @pointerenter="hovered = true"
    @pointerleave="hovered = false"
    @focusin="onFocus"
    @focusout="focused = false"
  >
    <ul
      ref="slider"
      class="flex snap-x snap-mandatory overflow-x-auto overscroll-x-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
      @scroll.passive="measure"
    >
      <li v-for="(item, index) in featured" :key="item.id" class="relative isolate flex w-full shrink-0 snap-start snap-always items-center">
        <img
          :src="item.image"
          alt=""
          width="1200"
          height="800"
          :loading="index ? 'lazy' : 'eager'"
          class="absolute inset-y-0 right-0 -z-10 h-full w-full object-cover object-[50%_30%] md:w-3/5"
        />
        <div class="absolute inset-y-0 right-0 -z-10 w-full bg-secondary-800/85 md:w-[calc(60%+1px)] md:bg-transparent md:bg-gradient-to-r md:from-secondary-800 md:via-secondary-800/50 md:to-transparent" />
        <div class="max-w-[34rem] px-6 pb-24 pt-9 sm:px-9 md:py-12">
          <h2 class="text-balance text-2xl font-semibold leading-snug">{{ item.title }}</h2>
          <p class="mt-2 text-pretty leading-relaxed text-secondary-100">{{ item.text }}</p>
          <HomeProgress v-if="item.course" :done="item.course.lessons_done ?? 0" :total="item.course.lessons_total ?? 0" :label="item.course.title" class="mt-6 max-w-xs" />
          <NuxtLink :to="item.to" class="pill-light mt-7">{{ item.action }}</NuxtLink>
        </div>
      </li>
    </ul>

    <div class="absolute bottom-4 left-4 flex items-center rounded-full bg-secondary-900/80 sm:left-7 md:left-auto md:right-4">
      <button type="button" :class="arrowClass" aria-label="Previous slide" :aria-disabled="atStart" @click="slide(-1)">
        <AppIcon name="left" />
      </button>
      <button
        v-for="(item, index) in featured"
        :key="item.id"
        type="button"
        class="group grid h-11 w-6 place-items-center"
        :aria-label="`Slide ${index + 1} of ${featured.length}: ${item.title}`"
        :aria-current="index === current"
        @click="showItem(index)"
      >
        <span class="size-2 rounded-full bg-white/50 transition-colors group-hover:bg-white group-aria-[current=true]:bg-accent-500" />
      </button>
      <button type="button" :class="arrowClass" aria-label="Next slide" :aria-disabled="atEnd" @click="slide(1)">
        <AppIcon name="right" />
      </button>
    </div>
  </section>
</template>
