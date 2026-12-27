/** The grading scale of the school. Change it here and every grade on the website follows. */
export const GRADES = [
  { from: 97.5, grade: 1, meaning: 'Excellent' },
  { from: 94.5, grade: 1.25, meaning: 'Very good' },
  { from: 91.5, grade: 1.5, meaning: 'Very good' },
  { from: 86.5, grade: 1.75, meaning: 'Very good' },
  { from: 81.5, grade: 2, meaning: 'Good' },
  { from: 76, grade: 2.25, meaning: 'Good' },
  { from: 70.5, grade: 2.5, meaning: 'Satisfactory' },
  { from: 65, grade: 2.75, meaning: 'Satisfactory' },
  { from: 59.5, grade: 3, meaning: 'Passed' },
  { from: 0, grade: 5, meaning: 'Failed' },
];

export const gradeOf = (percent: number) => GRADES.find((step) => percent >= step.from) ?? GRADES[GRADES.length - 1]!;
export const gradeText = (percent: number | null) => (percent === null ? '' : gradeOf(percent).grade.toFixed(2));
/** How full the ring of a grade is: 1.00 fills it, 5.00 leaves it empty. */
export const gradeFill = (percent: number) => ((5 - gradeOf(percent).grade) / 4) * 100;
