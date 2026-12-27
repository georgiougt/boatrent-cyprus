<?php
/**
 * Email notifications for form submissions.
 *
 * Every inquiry is still saved to the database first; the email is a copy sent
 * to the business inbox (business()['email']) so nobody has to watch the admin
 * dashboard. A failed send is logged and never shown to the guest — their
 * inquiry is already safe in the dashboard.
 */

/** Strip anything that could break out of a mail header (CR, LF, NUL). */
function mail_header_clean(string $value): string
{
    return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
}

/** A mail-safe "Display Name" for a From/Reply-To header. */
function mail_display_name(string $name): string
{
    $name = mail_header_clean($name);
    if (preg_match('/[^\x20-\x7E]/', $name)) {
        return mb_encode_mimeheader($name, 'UTF-8', 'B');
    }
    return '"' . addcslashes($name, '"\\') . '"';
}

/**
 * Send a plain-text email to the business inbox. $replyTo, when it is a valid
 * address, becomes the Reply-To so hitting "Reply" answers the guest directly.
 */
function notify_business(string $subject, string $body, ?string $replyTo = null, ?string $replyName = null): bool
{
    $to   = business()['email'];
    $from = business()['email'];
    $site = business()['name'];

    $headers = [
        'From: ' . mail_display_name($site . ' Website') . ' <' . $from . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'X-Mailer: BoatRentCyprus',
    ];
    if ($replyTo !== null && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $replyTo = mail_header_clean($replyTo);
        $headers[] = 'Reply-To: ' . ($replyName !== null && $replyName !== ''
            ? mail_display_name($replyName) . ' <' . $replyTo . '>'
            : $replyTo);
    }

    $encodedSubject = mb_encode_mimeheader(mail_header_clean($subject), 'UTF-8');
    $body = str_replace(["\r\n", "\r"], "\n", $body);

    try {
        $sent = mail($to, $encodedSubject, $body, implode("\r\n", $headers), '-f' . $from);
    } catch (Throwable $e) {
        $sent = false;
    }
    if (!$sent) {
        error_log('notify_business: mail() failed for "' . $subject . '"');
    }
    return $sent;
}

/**
 * Email the business a new inquiry, laid out for reading on a phone.
 * $possibleSpam marks a borderline message; $saved is false when the inquiry
 * could not be stored, so this email is the only copy.
 */
function notify_new_inquiry(array $inq, bool $possibleSpam = false, bool $saved = true): bool
{
    $lines = [
        'New inquiry from the website',
        '',
    ];
    if ($possibleSpam) {
        array_push($lines, 'This looks like it could be spam, so it is under "Spam" in the dashboard.', 'If it is a real customer, set it to New there.', '');
    }
    if (!$saved) {
        array_push($lines, 'WARNING: this could not be saved to the dashboard. This email is the only copy.', '');
    }
    array_push($lines,
        'Name:    ' . $inq['name'],
        'Email:   ' . $inq['email'],
    );
    if (!empty($inq['phone']))     $lines[] = 'Phone:   ' . $inq['phone'];
    if (!empty($inq['boat_name'])) $lines[] = 'Boat:    ' . $inq['boat_name'];
    if (!empty($inq['city']))      $lines[] = 'Where:   ' . $inq['city'];
    $dates = array_filter([$inq['date_from'] ?? '', $inq['date_to'] ?? ''], fn($d) => $d !== '');
    if ($dates) {
        $lines[] = 'Dates:   ' . implode(' to ', array_unique($dates));
    }
    if (!empty($inq['guests']))    $lines[] = 'Guests:  ' . $inq['guests'];
    $lines[] = '';
    $lines[] = 'Message:';
    $lines[] = $inq['message'] !== '' ? $inq['message'] : '(none)';
    $lines[] = '';
    $lines[] = '—';
    $lines[] = 'Reply to this email to answer ' . $inq['name'] . ' directly.';
    $lines[] = 'All inquiries: ' . base_url() . '/admin/inquiries.php';

    $subject = ($possibleSpam ? '[Possible spam] ' : '') . 'New inquiry: ' . $inq['name'] . (!empty($inq['boat_name']) ? ' — ' . $inq['boat_name'] : '');

    return notify_business($subject, implode("\n", $lines), $inq['email'], $inq['name']);
}
