<?php

namespace App\Services\Notification;

use App\Enums\InstallmentStatus;
use App\Enums\ItemType;
use App\Models\BatchClassSchedule;
use App\Models\BatchExam;
use App\Models\Certificate;
use App\Models\SupportTicket;
use App\Models\Course;
use App\Models\CoursePrice;
use App\Models\Enrollment;
use App\Models\EnrollmentResult;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentVoucher;
use App\Models\Student;
use App\Notifications\StudentAlert;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Every message a student gets on the notification bell (and in their browser, if they turned
 * browser notifications on), worded in one place. Called by the services and admin actions that
 * cause them; each method sends at once (one row per student; the browser copy is queued).
 *
 * Links are website paths: My courses for course things, the order's page for payments. When the
 * in-course pages exist, course links can point there instead (new messages only).
 */
class StudentNotifier
{
    private const MY_COURSES = '/dashboard/courses';
    private const COURSES = '/courses';

    // ------------------------------------------------------------------ account

    /** A new account (signed up, or added by an admin). */
    public function welcome(Student $student): void
    {
        $this->send($student, new StudentAlert('welcome', 'Welcome to '.config('app.name'),
            'Your account is ready. Browse our courses and enroll in the one that fits you.', self::COURSES));
    }

    // ------------------------------------------------------------------ payments

    /**
     * An admin verified a payment. $opened: titles of courses that just opened with it (first
     * payment); $renewed: enrollments whose access a paid renewal just extended.
     *
     * @param  list<string>  $opened
     * @param  list<Enrollment>  $renewed
     */
    public function paymentVerified(Payment $payment, Order $order, array $opened, array $renewed): void
    {
        $body = 'We received '.self::taka((float) $payment->amount)." for order {$order->order_no}.";
        if ($opened) {
            $body .= ' '.self::list($opened).(count($opened) === 1 ? ' is' : ' are').' now open in My courses.';
        }
        foreach ($renewed as $enrollment) {
            $body .= ' '.$this->courseTitle($enrollment->course_list_id).': access now runs until '.self::date($enrollment->access_expires_at).'.';
        }

        $url = ($opened || $renewed) ? self::MY_COURSES : self::orderUrl($order);
        $this->send($payment->student_id, new StudentAlert('payment_verified', 'Payment verified', $body, $url));
    }

    public function paymentRejected(Payment $payment, Order $order): void
    {
        $body = 'Your payment of '.self::taka((float) $payment->amount)." for order {$order->order_no} was not accepted";
        $body .= filled($payment->reject_reason) ? ': '.rtrim(trim($payment->reject_reason), '.').'.' : '.';
        $body .= ' Please check the details and send it again.';

        $this->send($payment->student_id, new StudentAlert('payment_rejected', 'Payment not accepted', $body, self::orderUrl($order)));
    }

    /**
     * An admin made an order for this student (Sales > New order) and it has something to pay:
     * what it is for, what to pay now, and until when. Opens the order's page, to pay it.
     */
    public function orderCreated(Order $order): void
    {
        $order->loadMissing('items.course:id,title', 'items.installments');
        $titles = $order->items->map(fn ($item) => $item->course?->title ?? 'a course')->all();
        // each course's first unpaid due keeps the order (an installment plan has more later)
        $first = round($order->items->sum(fn ($item) => (float) $item->installments->where('status', InstallmentStatus::Unpaid)->sortBy('sequence')->first()?->amount), 2);

        $body = "Order {$order->order_no} for ".self::list($titles).' is ready. Pay '.self::taka($first)
            .($first < (float) $order->total - 0.01 ? ' (the first payment)' : '')
            .($order->expires_at ? ' before '.self::dateTime($order->expires_at) : '')
            .' to keep your seat.';
        $this->send($order->student_id, new StudentAlert('order_created', 'An order was made for you', $body, self::orderUrl($order)));
    }

    /** A free order (100% voucher, or a free course): its courses opened at checkout. @param list<string> $titles */
    public function coursesOpened(int $studentId, array $titles): void
    {
        if (!$titles) {
            return;
        }

        $body = self::list($titles).(count($titles) === 1 ? ' is' : ' are').' now open in My courses.';
        $this->send($studentId, new StudentAlert('courses_opened', "You're enrolled", $body, self::MY_COURSES));
    }

    // ------------------------------------------------------------------ course access

    /** Access moved forward: an admin extended it, or a free renewal was applied. */
    public function accessExtended(Enrollment $enrollment): void
    {
        $body = $this->courseTitle($enrollment->course_list_id).': videos, recordings and resources are open until '
            .self::date($enrollment->access_expires_at).'.';

        $this->send($enrollment->student_id, new StudentAlert('access_extended', 'Access extended', $body, self::MY_COURSES));
    }

    /** A few days before access ends (notifications:access-ending). */
    public function accessEnding(Enrollment $enrollment): void
    {
        $body = $this->courseTitle($enrollment->course_list_id).': videos, recordings and resources lock on '
            .self::dateTime($enrollment->access_expires_at).'.';

        $renewable = CoursePrice::where('course_list_id', $enrollment->course_list_id)->where('is_active', true)->first()?->offersRenewal();
        if ($renewable) {
            $body .= ' Renew from My courses to keep learning.';
        }

        $this->send($enrollment->student_id, new StudentAlert('access_ending', 'Course access ends soon', $body, self::MY_COURSES));
    }

    /** A course was completed (and fully paid): its certificate is ready. Opens the course's page. */
    public function certificateIssued(Certificate $certificate, ?string $courseSlug): void
    {
        $body = "Congratulations on completing {$certificate->data['course']}! View, download or share your certificate.";
        $url = $courseSlug ? self::MY_COURSES.'/'.rawurlencode($courseSlug) : self::MY_COURSES;

        $this->send($certificate->student_id, new StudentAlert('certificate_issued', 'Your certificate is ready', $body, $url));
    }

    /** An admin replied to the student's support ticket. Opens the ticket. */
    public function supportReplied(SupportTicket $ticket): void
    {
        $this->send($ticket->user_id, new StudentAlert('support_replied', 'New reply to your support ticket',
            "{$ticket->ticket_no}: {$ticket->subject}", '/dashboard/support/'.rawurlencode($ticket->ticket_no)));
    }

    // ------------------------------------------------------------------ results

    /** An exam's result was published: every student with marks or an absent mark. @return int how many were told */
    public function examResultsPublished(BatchExam $exam): int
    {
        $results = EnrollmentResult::where('batchwise_exam_id', $exam->id)
            ->whereIn('status', [EnrollmentResult::STATUS_GRADED, EnrollmentResult::STATUS_ABSENT])
            ->with('enrollment:id,student_id,course_list_id')
            ->get();

        foreach ($results as $result) {
            $this->examResult($result, $exam, false);
        }

        return $results->count();
    }

    /** One student's exam marks (on publishing, or changed after the result was published). */
    public function examResult(EnrollmentResult $result, BatchExam $exam, bool $updated): void
    {
        $course = $this->courseTitle($result->enrollment->course_list_id);
        $body = $result->status === EnrollmentResult::STATUS_ABSENT
            ? "{$course}: you were marked absent."
            : "{$course}: you got ".self::marks($result->marks_obtained).' out of '.self::marks($result->total_marks).'.';

        $title = ($updated ? 'Exam marks updated: ' : 'Exam result: ').$exam->title;
        $this->send($result->enrollment->student_id, new StudentAlert('exam_result', $title, $body, self::MY_COURSES));
    }

    /** An assignment was marked (first time), or its marks changed. Students see these at once. */
    public function assignmentGraded(EnrollmentResult $result, bool $updated): void
    {
        $assignment = $result->assignment;
        $body = $this->courseTitle($result->enrollment->course_list_id).': you got '
            .self::marks($result->marks_obtained).' out of '.self::marks($result->total_marks).'.';

        $title = ($updated ? 'Assignment marks updated: ' : 'Assignment marked: ').($assignment?->title ?? 'Assignment');
        $this->send($result->enrollment->student_id, new StudentAlert('assignment_graded', $title, $body, self::MY_COURSES));
    }

    // ------------------------------------------------------------------ live classes

    public function classAdded(BatchClassSchedule $class): void
    {
        $this->toBatch($class, 'class_added', 'New live class: '.$this->classTitle($class),
            $this->courseTitle($class->batch?->course_list_id).' · '.self::classTime($class->class_start_time).'.');
    }

    public function classChanged(BatchClassSchedule $class, CarbonInterface $was): void
    {
        $this->toBatch($class, 'class_changed', 'Class time changed: '.$this->classTitle($class),
            $this->courseTitle($class->batch?->course_list_id).' · now '.self::classTime($class->class_start_time)
            .' (was '.self::classTime($was).').');
    }

    public function classCancelled(BatchClassSchedule $class): void
    {
        $this->toBatch($class, 'class_cancelled', 'Class cancelled: '.$this->classTitle($class),
            $this->courseTitle($class->batch?->course_list_id).' · the class on '.self::classTime($class->class_start_time).' will not take place.');
    }

    /** Is this a live class that hasn't started yet (the only kind worth a message)? */
    public static function upcomingLive(BatchClassSchedule $class): bool
    {
        return $class->class_start_time?->isFuture() && $class->item?->item_type === ItemType::Live;
    }

    // ------------------------------------------------------------------ helpers

    /** Every student enrolled in the class's batch. */
    private function toBatch(BatchClassSchedule $class, string $kind, string $title, string $body): void
    {
        $students = Student::whereIn('id', Enrollment::where('batch_list_id', $class->batch_list_id)->select('student_id'))->get();

        $this->send($students, new StudentAlert($kind, $title, $body, self::MY_COURSES));
    }

    /** @param int|Student|Collection<int, Student> $to */
    /** An admin made a voucher for this student. Opens the course list, where they can pick a course to use it on. */
    public function voucherGiven(PaymentVoucher $voucher): void
    {
        $body = "Use code {$voucher->code} at checkout to get {$voucher->amountLabel()}."
            .($voucher->expires_at ? ' Valid until '.$voucher->expires_at->format('j M Y').'.' : '');
        $this->send($voucher->student_id, new StudentAlert('voucher_given', 'You got a voucher', $body, self::COURSES));
    }

    private function send(int|Student|Collection $to, StudentAlert $alert): void
    {
        $alert = new StudentAlert($alert->kind, Str::limit($alert->title, 150), Str::limit($alert->body, 600), $alert->url);
        $students = is_int($to) ? Student::whereKey($to)->get() : collect($to instanceof Student ? [$to] : $to);

        if ($students->isNotEmpty()) {
            Notification::send($students, $alert);
        }
    }

    /** @var array<int, string> course titles already looked up in this request */
    private array $courseTitles = [];

    private function courseTitle(?int $courseId): string
    {
        if (!$courseId) {
            return 'Your course';
        }

        return $this->courseTitles[$courseId] ??= (Course::withTrashed()->whereKey($courseId)->value('title') ?? 'Your course');
    }

    private function classTitle(BatchClassSchedule $class): string
    {
        return $class->item?->objective ?: 'Live class';
    }

    private static function orderUrl(Order $order): string
    {
        return '/dashboard/payments/'.rawurlencode($order->order_no);
    }

    /** 7000 -> "৳7,000", 7000.5 -> "৳7,000.50" (same as the website) */
    private static function taka(float $amount): string
    {
        return '৳'.number_format($amount, fmod($amount, 1.0) == 0.0 ? 0 : 2);
    }

    /** 42.00 -> "42", 42.50 -> "42.5" */
    private static function marks(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    /** "A", "A and B", "A, B and C" */
    private static function list(array $items): string
    {
        $last = array_pop($items);

        return $items ? implode(', ', $items).' and '.$last : (string) $last;
    }

    private static function date(?CarbonInterface $at): string
    {
        return $at ? $at->copy()->timezone(config('app.timezone'))->format('j M Y') : '';
    }

    private static function dateTime(?CarbonInterface $at): string
    {
        return $at ? $at->copy()->timezone(config('app.timezone'))->format('j M Y, g:i A') : '';
    }

    /** "Mon, 12 Jan, 8:00 PM" */
    private static function classTime(?CarbonInterface $at): string
    {
        return $at ? $at->copy()->timezone(config('app.timezone'))->format('D, j M, g:i A') : '';
    }
}
