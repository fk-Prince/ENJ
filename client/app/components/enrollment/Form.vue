<script setup lang="ts">
import type { PrintedEnrollment, PrintedSchool } from '~/api/types';

/** The registration and assessment form of a student on paper: who they are, their subjects and what they pay. Only for AppPaper. */
const props = defineProps<{ enrollment: PrintedEnrollment; school?: PrintedSchool }>();

/** More letters don't fit in half of the row. */
const LONG_EMAIL = 28;

const details = computed(() => {
  const { name, student, student_type, status, program, year_level, academic_status, section, info } = props.enrollment;
  return [
    { label: 'Name', value: name },
    { label: 'Student number', value: student?.student_number },
    { label: 'Status', value: paymentStatus(status).label },
    { label: 'Student type', value: studentTypeLabel(student_type) },
    { label: 'Program', value: program.name, isWide: true },
    { label: program.level === 'senior_high' ? 'Grade level' : 'Year level', value: yearLevelText(program.level, year_level) },
    { label: 'Section', value: academic_status === 'irregular' ? 'Irregular' : section },
    { label: 'LRN', value: program.level === 'senior_high' && info?.lrn },
    { label: 'School email', value: student?.email, isWide: (student?.email.length ?? 0) > LONG_EMAIL },
    { label: 'Mobile number', value: showPhone(info?.phone ?? null) },
    { label: 'Guardian', value: [info?.guardian_name, showPhone(info?.guardian_phone ?? null)].filter(Boolean).join(', '), isWide: true },
    { label: 'Address', value: addressText(info?.address), isWide: true },
  ];
});
const subjects = computed(() => (props.enrollment.classes ?? []).map(({ course, code, teacher, schedules }) => (
  { key: course.uuid, code: course.code, title: course.title, note: teacher, class: code, units: course.units, schedules })));

const rows = computed(() => assessmentOf(props.enrollment));
const plan = computed(() => props.enrollment.price_plan);
/** Without a chosen plan only the enrollment fee is known. */
const total = computed(() => {
  const { price, paid = 0, left, enrollment_fee } = props.enrollment;
  return { amount: plan.value ? price ?? 0 : enrollment_fee ?? 0, paid, left: plan.value ? left ?? 0 : feeLeft(props.enrollment) ?? 0 };
});
const payments = computed(() => validPayments(props.enrollment.payments));
const isSenior = computed(() => props.enrollment.program.level === 'senior_high');
</script>

<template>
  <PaperSheet title="Registration and assessment form" :school="school" :term="enrollment.term.name">
    <PaperDetails title="Student" :items="details" />
    <PaperClasses title="Subjects" :items="subjects" empty="No subjects yet." one="subject" many="subjects" />

    <div class="mt-[5mm] grid items-start gap-[4mm]" :class="payments.length ? 'grid-cols-[minmax(0,1fr)_66mm]' : ''">
      <section>
        <PaperHeading :class="enrollment.covered_by ? '' : 'border-b-0'">{{ plan ? `Assessment, ${pricePlanLabel(plan).toLowerCase()}` : 'Assessment' }}</PaperHeading>
        <p v-if="enrollment.covered_by" class="border border-t-0 border-neutral-400 px-[2.5mm] py-[1.1mm]">The payment for {{ enrollment.covered_by.term }} covers this term too, so nothing has to be paid for it.</p>
        <table v-else class="paper-table">
          <thead>
            <tr>
              <th scope="col">What it is for</th>
              <th scope="col" :class="payments.length ? 'w-[23mm]' : 'w-[34mm]'" class="text-right">Amount</th>
              <th scope="col" :class="payments.length ? 'w-[23mm]' : 'w-[34mm]'" class="text-right">Paid</th>
              <th scope="col" :class="payments.length ? 'w-[23mm]' : 'w-[34mm]'" class="text-right">Left to pay</th>
            </tr>
          </thead>
          <tbody class="tabular-nums">
            <tr v-for="row in rows" :key="row.label">
              <td>{{ row.label }}</td>
              <td class="text-right">{{ peso(row.price) }}</td>
              <td class="text-right">{{ peso(row.paid) }}</td>
              <td class="text-right">{{ peso(row.left) }}</td>
            </tr>
            <tr class="font-semibold">
              <td>{{ plan ? 'Tuition' : 'Total' }}</td>
              <td class="text-right">{{ peso(total.amount) }}</td>
              <td class="text-right">{{ peso(total.paid) }}</td>
              <td class="text-right">{{ peso(total.left) }}</td>
            </tr>
            <tr v-if="!plan"><td colspan="4" class="text-neutral-700">How the tuition is paid isn't chosen yet{{ rows.length ? ', so only the enrollment fee is here' : '' }}.</td></tr>
          </tbody>
        </table>
      </section>

      <section v-if="payments.length">
        <PaperHeading class="border-b-0">Payments</PaperHeading>
        <table class="paper-table">
          <thead>
            <tr>
              <th scope="col">Payment</th>
              <th scope="col" class="w-[24mm] text-right">Amount</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in payments" :key="item.uuid">
              <td><span class="font-medium">{{ item.description }}</span><span class="block text-neutral-700">{{ fullDate(item.paid_on) }}, receipt {{ item.receipt_number }}</span></td>
              <td class="text-right tabular-nums">{{ peso(item.amount) }}</td>
            </tr>
          </tbody>
        </table>
      </section>
    </div>

    <PaperSignatures statement="I checked this form. The subjects and the amounts are correct." :people="[{ name: enrollment.name, who: `${isSenior ? 'Student or guardian' : 'Student'}, signature and date` }, { name: 'Registrar', who: 'Name, signature and date' }]" />
  </PaperSheet>
</template>
