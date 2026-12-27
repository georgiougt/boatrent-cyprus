<?php
/** Reading and checking the inquiry form (boat pages and /contact). */

/** Longest message accepted. The forms use the same number as maxlength. */
const INQUIRY_MAX_MESSAGE = 5000;

/** One posted text field: trimmed, valid UTF-8, no NUL bytes, at most $max characters. */
function inquiry_text(array $post, string $key, int $max): string
{
    $value = $post[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    return mb_substr(trim(str_replace("\0", '', mb_scrub($value, 'UTF-8'))), 0, $max, 'UTF-8');
}

/** The posted form, keyed the way the forms read it back from $_SESSION['old']. */
function inquiry_input(array $post): array
{
    $guests = inquiry_text($post, 'guests', 10);
    return [
        'name'      => inquiry_text($post, 'name', 120),
        'email'     => inquiry_text($post, 'email', 254),
        'phone'     => inquiry_text($post, 'phone', 40),
        'dial_code' => inquiry_text($post, 'dial_code', 8),
        'city'      => inquiry_text($post, 'city', 80),
        'from'      => inquiry_text($post, 'date_from', 20),
        'to'        => inquiry_text($post, 'date_to', 20),
        'guests'    => $guests === '' ? null : (int) $guests,
        'message'   => inquiry_text($post, 'message', INQUIRY_MAX_MESSAGE),
    ];
}

/** Today in Cyprus, where the trips are, as YYYY-MM-DD. */
function cyprus_today(): string
{
    return (new DateTime('now', new DateTimeZone('Asia/Nicosia')))->format('Y-m-d');
}

/** True for a real calendar date written as YYYY-MM-DD. */
function inquiry_valid_date(string $date): bool
{
    return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m)
        && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

/** What the guest must correct, or '' if the inquiry can be sent. */
function inquiry_error(array $in, ?array $boat): string
{
    if ($in['name'] === '' || !filter_var($in['email'], FILTER_VALIDATE_EMAIL)) {
        return 'Please add your name and a valid email so we can reply.';
    }
    foreach (['from', 'to'] as $key) {
        if ($in[$key] === '') {
            continue;
        }
        if (!inquiry_valid_date($in[$key])) {
            return 'Please pick your dates from the calendar, or leave them empty.';
        }
        if ($in[$key] < cyprus_today()) {
            return 'Please choose dates from today onwards.';
        }
    }
    if ($in['from'] !== '' && $in['to'] !== '' && $in['to'] < $in['from']) {
        return 'The "To" date is before the "From" date — please check your dates.';
    }
    if ($in['guests'] !== null) {
        if ($in['guests'] < 1) {
            return 'Please choose how many guests are coming.';
        }
        if ($boat && $in['guests'] > (int) $boat['capacity']) {
            return 'This boat takes up to ' . (int) $boat['capacity'] . ' guests. Please choose a smaller number, or ask us about a larger boat.';
        }
    }
    return '';
}

/** Add the chosen country code, unless the guest already typed one (+44… or 0044…). */
function inquiry_phone(string $dialCode, string $phone): string
{
    if ($phone === '' || $dialCode === '' || preg_match('/^(\+|00)/', $phone)) {
        return $phone;
    }
    return $dialCode . ' ' . $phone;
}
