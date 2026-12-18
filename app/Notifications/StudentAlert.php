<?php

namespace App\Notifications;

/**
 * One message on the student's notification bell (and in their browser, when they turned browser
 * notifications on - see App\Services\Push\PushDispatcher). The wording is written in
 * App\Services\Notification\StudentNotifier; this class only carries it (see BellAlert).
 *
 *   kind   saved as the row's `type`: welcome, payment_verified, payment_rejected, courses_opened,
 *          access_extended, access_ending, exam_result, assignment_graded, class_added,
 *          class_changed, class_cancelled, voucher_given, certificate_issued, support_replied (the website picks the icon
 *          from it)
 *   url    a website path the message opens, e.g. /dashboard/payments/CSA-2611-0001
 */
class StudentAlert extends BellAlert {}
