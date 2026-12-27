<?php
/**
 * Spam checks for the inquiry forms. No captcha and no outside service, so
 * guests notice nothing and no data leaves the site.
 *
 * Each check adds points. From SPAM_THRESHOLD the inquiry is filed under "Spam"
 * in the admin and emailed with "[Possible spam]" in the subject, since some of
 * these are real guests. From SPAM_CERTAIN it is filed but not emailed. Nothing
 * is thrown away, so a real guest caught by mistake can still be moved back.
 */

const SPAM_THRESHOLD = 3;

/** Needs at least two strong signs, e.g. sent instantly and without a browser. */
const SPAM_CERTAIN = 6;

/** A person needs at least this long to fill in a form. */
const SPAM_MIN_SECONDS = 3;

/** Per-session key that signs the time a form was shown. Never sent to the browser. */
function form_time_key(): string
{
    if (empty($_SESSION['form_key'])) {
        $_SESSION['form_key'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['form_key'];
}

/**
 * Hidden fields for a public form: the honeypot, the signed time the form was
 * shown, and an empty field that js/main.js fills once someone uses the form.
 * Needs an active session.
 */
function spam_fields(): string
{
    $time   = (string) time();
    $signed = $time . '.' . hash_hmac('sha256', $time, form_time_key());
    return '<p class="hidden" aria-hidden="true"><label for="website">Website</label>'
        . '<input id="website" name="website" type="text" tabindex="-1" autocomplete="off"></p>'
        . '<input type="hidden" name="form_time" value="' . e($signed) . '">'
        . '<input type="hidden" name="form_used" value="" data-form-used>';
}

/** Seconds since the submitted form was shown, or null if that is missing or forged. */
function form_age_seconds(array $post): ?int
{
    $signed = $post['form_time'] ?? '';
    if (!is_string($signed) || !preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/', $signed, $m)) {
        return null;
    }
    if (!hash_equals(hash_hmac('sha256', $m[1], form_time_key()), $m[2])) {
        return null;
    }
    return time() - (int) $m[1];
}

/** Links to other websites in $text. Email addresses and our own domain don't count. */
function outside_links(string $text): array
{
    $text = preg_replace('/[^\s@]+@[^\s@]+/u', ' ', $text) ?? $text;
    preg_match_all(
        '~https?://([^\s/]+)|\b((?:[a-z0-9-]+\.)+(?:com|net|org|info|biz|io|co|ru|xyz|top|site|online|shop|club|store|live|link|click))\b~i',
        $text,
        $m
    );
    $hosts = array_map('strtolower', array_filter(array_merge($m[1], $m[2])));
    return array_values(array_unique(array_filter(
        $hosts,
        fn($h) => !preg_match('/(^|\.)boatrentcyprus\.com$/', $h)
    )));
}

/**
 * Spam points for an inquiry. $post is the raw form; $inq the cleaned-up values.
 * $retry: the guest is resending after an error, with the form already filled
 * in, so sending it quickly means nothing.
 */
function spam_score(array $post, array $inq, bool $retry = false): int
{
    $score   = 0;
    $message = (string) $inq['message'];

    // How the form was sent.
    $age = form_age_seconds($post);
    if ($age === null || ($age < SPAM_MIN_SECONDS && !$retry)) {
        $score += 3;
    }
    $used = $post['form_used'] ?? '';
    if ($used === '' || $used !== ($post['form_time'] ?? null)) {
        $score += 3;
    }

    // What it says. A link on its own is fine: guests do send them.
    $hasLink = outside_links($message) !== [];
    if ($hasLink) {
        $score += 2;
    }
    if (preg_match('/https?:|www\./i', $inq['name'])) {
        $score += 3;
    }
    if (preg_match('~boatrentcyprus\.com(?!/(?:boat|routes)/)~i', $message)) {
        $score += 1;   // sales pitches quote our address back at us; guests link to a boat
    }
    if (preg_match('/\b(?:earn|make|income|profit|win)\b.{0,40}[$€£]\s?\d|\b(?:casino|crypto|bitcoin|forex|backlinks?|seo services?|viagra|payday loans?)\b/iu', $message)) {
        $score += 2;
    }

    // The same linked text sent again, or one sender rotating phone numbers.
    if ($message !== '') {
        $stmt = db()->prepare("
            SELECT email, phone FROM inquiries
            WHERE message = ? AND created_at > datetime('now', '-7 days') LIMIT 20
        ");
        $stmt->execute([$message]);
        foreach ($stmt->fetchAll() as $prev) {
            $newPhone = strcasecmp($prev['email'], $inq['email']) === 0
                && $prev['phone'] !== '' && $inq['phone'] !== '' && $prev['phone'] !== $inq['phone'];
            if ($hasLink || $newPhone) {
                $score += 3;
                break;
            }
        }
    }

    return $score;
}
