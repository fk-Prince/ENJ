import type { ActivityType, Quiz } from '~/api/types';

/** Answered on the page and scored right away, instead of handing in a file. */
export const isQuiz = (type: ActivityType) => type === 'matching' || type === 'multiple_choice';

export const MIN_CHOICES = 2;
export const MAX_CHOICES = 6;
/** "A" for the first choice. */
export const choiceLetter = (index: number) => 'ABCDEF'.charAt(index);

/** A question while a teacher writes it. The answer is for a matching quiz, the choices for multiple choice. */
export interface QuizRow {
  key: string;
  question: string;
  answer: string;
  choices: { text: string }[];
  right: number | null;
}

let made = 0;
export const newQuizRow = (): QuizRow => ({ key: `new ${++made}`, question: '', answer: '', choices: Array.from({ length: 4 }, () => ({ text: '' })), right: null });

export const quizRows = (quiz?: Quiz): QuizRow[] =>
  quiz?.questions.map((item) => ({ key: item.uuid, question: item.question, answer: item.answer ?? '', choices: (item.choices ?? []).map((text) => ({ text })), right: item.right ?? null })) ?? [newQuizRow()];

/** What the API needs to save it. */
export const quizData = (type: ActivityType, rows: QuizRow[], extra: { text: string }[]) =>
  type === 'matching'
    ? { questions: rows.map(({ question, answer }) => ({ question, answer })), extra_answers: extra.map((item) => item.text) }
    : { questions: rows.map(({ question, choices, right }) => ({ question, choices: choices.map((item) => item.text), right })) };
