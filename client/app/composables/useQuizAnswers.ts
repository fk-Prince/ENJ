import type { Activity, Quiz, QuizAttempt } from '~/api/types';

/** What a student chose in a quiz they didn't submit yet, and the question they are at. The quiz and the list beside it share it, and it stays while they look at another page. */
export const useQuizAnswers = (item: Activity) => {
  const key = `${item.uuid} ${useUser().value?.uuid}`;
  return {
    /** Which answer, by the uuid of the question. */
    chosen: useState<Record<string, number>>(`quiz ${key}`, () => ({})),
    /** From 0. */
    step: useState<number>(`quiz step ${key}`, () => 0),
    /** Only with a time limit: how often they changed an answer, and how many of these changes the server has. */
    changes: useState<number>(`quiz changes ${key}`, () => 0),
    saved: useState<number>(`quiz saved ${key}`, () => 0),
    /** Only with a time limit: when it is over, on the clock of performance.now. 0: not known yet. */
    end: useState<number>(`quiz end ${key}`, () => 0),
  };
};

/** The answers as the API wants them: which choice it is, or the text in a matching quiz. Null: empty. */
export const answersToSend = (quiz: Quiz, isMatching: boolean, chosen: Record<string, number>) =>
  Object.fromEntries(quiz.questions.map(({ uuid }) => {
    const index = chosen[uuid];
    return [uuid, index === undefined ? null : isMatching ? quiz.answers?.[index] : index];
  }));

/** The other way around, for answers that were saved. A text that is in the box twice gets another position each time. */
export const answersFromServer = (quiz: Quiz, answers: QuizAttempt['answers']) => {
  const used = new Set<number>();
  const chosen: Record<string, number> = {};
  for (const { uuid } of quiz.questions) {
    const answer: string | number | null | undefined = answers[uuid];
    const index = typeof answer === 'string' ? quiz.answers?.findIndex((text, position) => text === answer && !used.has(position)) : answer;
    if (index === undefined || index === null || index < 0) continue;
    used.add(index);
    chosen[uuid] = index;
  }
  return chosen;
};
