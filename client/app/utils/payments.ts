import type { EnrollmentPayment, EnrollmentStatus, Payment, PaymentMethod, PricePlan, Program, TermEnrollment } from '~/api/types';

export const PAYMENT_METHODS: { value: PaymentMethod; label: string }[] = [
  { value: 'cash', label: 'Cash' },
  { value: 'e_wallet', label: 'GCash or Maya' },
  { value: 'bank_transfer', label: 'Bank transfer' },
  { value: 'check', label: 'Check' },
];
export const paymentMethodLabel = (method: PaymentMethod) => PAYMENT_METHODS.find(({ value }) => value === method)?.label ?? '';

export const PRICE_PLANS: { value: PricePlan; label: string }[] = [
  { value: 'exam', label: 'Per exam or quarter' },
  { value: 'term', label: 'Per semester' },
  { value: 'year', label: 'Per school year' },
  { value: 'whole', label: 'Whole program' },
];
export const pricePlanLabel = (plan: PricePlan) => PRICE_PLANS.find(({ value }) => value === plan)?.label ?? '';

/** What someone owes and paid. */
export type Owed = Pick<TermEnrollment, 'enrollment_fee' | 'miscellaneous_fee' | 'price_plan' | 'price' | 'exams' | 'left' | 'paid'>;
type Fees = Pick<TermEnrollment, 'enrollment_fee' | 'miscellaneous_fee'>;
type Prices = Pick<Program, 'enrollment_fee' | 'miscellaneous_fee' | 'prices' | 'exams_per_term'>;

const cents = (amount: number) => Math.round(amount * 100) / 100;

const feesOf = ({ enrollment_fee, miscellaneous_fee }: Fees) => cents((enrollment_fee ?? 0) + (miscellaneous_fee ?? 0));

/** The whole tuition with a plan. The fees are already in it, except in the price of an exam. */
const planPrice = (of: Prices, plan: PricePlan) => {
  const price = of.prices[plan] ?? 0;
  return plan === 'exam' ? cents(feesOf(of) + price * (of.exams_per_term ?? 1)) : Math.max(price, feesOf(of));
};

/** The plans the program has a price for, for a list to choose from. */
export const planChoices = (of: Prices) => PRICE_PLANS.filter(({ value }) => of.prices[value] !== null).map(({ value, label }) => ({
  value,
  label,
  detail: value === 'exam' ? `${of.exams_per_term} x ${peso(of.prices.exam ?? 0)}, ${feesOf(of) ? 'with the fees' : 'together'} ${peso(planPrice(of, value))}` : peso(planPrice(of, value)),
}));

/** How it would be with this plan. */
export const withPlan = (enrollment: EnrollmentPayment, plan: PricePlan | ''): EnrollmentPayment => {
  if (!plan) return enrollment;
  const price = planPrice(enrollment, plan);
  return {
    ...enrollment,
    price_plan: plan,
    price,
    exams: plan === 'exam' ? enrollment.exams_per_term : null,
    left: Math.max(cents(price - enrollment.paid), 0),
  };
};

/** What is still to pay before someone can be enrolled. Null when any amount is enough. */
export const feeLeft = ({ enrollment_fee, paid = 0 }: Owed) => (typeof enrollment_fee === 'number' ? Math.max(cents(enrollment_fee - paid), 0) : null);

/** What is still to pay, as far as it is known: without a plan only the enrollment fee. Null when that has no fixed amount and nothing is paid. */
export const amountLeft = (of: Owed & Pick<TermEnrollment, 'covered_by'>) => {
  if (of.covered_by) return 0;
  return of.price_plan ? of.left ?? 0 : feeLeft(of) ?? (of.paid ? 0 : null);
};

/** What the tuition is made of. The rest is for the exams or classes. */
export const tuitionParts = (of: Owed) => ({ fee: of.enrollment_fee ?? 0, miscellaneous: of.miscellaneous_fee ?? 0, rest: Math.max(cents((of.price ?? 0) - feesOf(of)), 0) });

/** What is paid of miscellaneous and of each exam or quarter. The enrollment fee is paid first, then these in their order. Miscellaneous has no number. */
export const examsOf = (of: Owed) => {
  if (of.price_plan !== 'exam' || !of.price || !of.exams) return [];
  const { fee, miscellaneous, rest: forExams } = tuitionParts(of);
  const each = cents(forExams / of.exams);
  let rest = Math.max(cents((of.paid ?? 0) - fee), 0);
  const parts: { number?: number; label: string; price: number }[] = Array.from({ length: of.exams }, (_, index) => ({ number: index + 1, label: `Exam ${index + 1}`, price: each }));
  if (miscellaneous) parts.unshift({ label: 'Miscellaneous', price: miscellaneous });
  return parts.map((part) => {
    const paid = Math.min(rest, part.price);
    rest = cents(rest - paid);
    return { ...part, paid, left: cents(part.price - paid) };
  });
};

/** Every part of the tuition with what is paid of it, in the order it is paid. Without a plan only the enrollment fee is known. */
export const assessmentOf = (of: Owed) => {
  const { fee, miscellaneous, rest: tuition } = tuitionParts(of);
  const { paid = 0 } = of;
  const parts = of.price_plan === 'exam' ? examsOf(of).map(({ label, price }) => ({ label, price }))
    : of.price_plan ? [{ label: 'Miscellaneous', price: miscellaneous }, { label: fee || miscellaneous ? 'Other tuition' : 'Tuition', price: tuition }] : [];
  let rest = paid;
  return [{ label: 'Enrollment fee', price: fee }, ...parts].filter(({ price }) => price).map((part) => {
    const covered = Math.min(rest, part.price);
    rest = cents(rest - covered);
    return { ...part, paid: covered, left: cents(part.price - covered) };
  });
};

/** What comes next: the enrollment fee, miscellaneous or an exam. Undefined when someone can pay any part of the tuition. */
export const nextToPay = (of: Owed) => {
  const fee = feeLeft(of);
  if (fee) return { label: 'Enrollment fee', amount: fee };
  const part = examsOf(of).find(({ left }) => left);
  return part && { label: part.label, amount: part.left };
};

/** What a payment of this amount is for. */
export const paymentFor = (of: Owed, amount: number) => {
  const fee = feeLeft(of);
  if (fee) return of.price_plan && amount > fee ? 'Enrollment fee and tuition' : 'Enrollment fee';
  if (!of.price_plan) return fee === null && !of.paid ? 'Enrollment fee' : 'Tuition';
  const open = examsOf(of).filter(({ left }) => left);
  if (!open.length) return 'Tuition';
  let rest = amount;
  const covered = open.filter(({ left }, index) => {
    const isPaid = !index || rest > 0;
    rest = cents(rest - left);
    return isPaid;
  });
  const numbers = covered.flatMap(({ number }) => number ?? []);
  const [first = 0, last = 0] = [numbers[0], numbers.at(-1)];
  const exams = first === last ? `Exam ${first}` : `Exams ${first} ${last - first === 1 ? 'and' : 'to'} ${last}`;
  return [numbers.length < covered.length && 'Miscellaneous', numbers.length && exams].filter(Boolean).join(' and ');
};

/** Paid only means that the enrollment fee is reached. Next to an amount that is left, that would be confusing. */
export const paymentStatus = (status: EnrollmentStatus) => (status === 'paid' ? { ...enrollmentStatus(status), label: 'Ready to enroll' } : enrollmentStatus(status));

/** What a cashier fills in, for an enrollment or something else. */
export interface PaymentInput {
  description: string;
  amount: number | '';
  method: PaymentMethod;
  reference: string;
  receipt_number: string;
  paid_on: string;
}
/** For the API. The number of a transfer is forgotten when it was cash after all. */
export const paymentBody = (form: PaymentInput) => ({
  description: form.description.trim(),
  amount: form.amount,
  method: form.method,
  reference: form.method === 'cash' ? null : form.reference,
  receipt_number: form.receipt_number,
  paid_on: form.paid_on,
});

/** The payments that count. A voided one stays in the list. */
export const validPayments = (payments: Payment[] = []) => payments.filter(({ voided_at }) => !voided_at);

export const paymentPath = (uuid: string) => `/admin/payments/${shortId(uuid)}`;
/** Payments that are not for an enrollment. */
export const OTHER_PAYMENTS_PATH = '/admin/payments?tab=others';
