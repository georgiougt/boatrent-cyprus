<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/spam.php';
require_once __DIR__ . '/includes/inquiry.php';
require_once __DIR__ . '/includes/mailer.php';
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /boats');
    exit;
}

$in   = inquiry_input($_POST);
$slug = inquiry_text($_POST, 'boat_slug', 120);

// Resolve the boat once — used for the clean redirect and the dashboard label.
// Import Fleet gives every boat a new ID, so a page opened before an import
// still sends the old one: the slug finds the same boat again.
$inquiryBoat = null;
try {
    $inquiryBoat = get_boat((int) inquiry_text($_POST, 'boat_id', 20))
        ?? ($slug !== '' ? get_boat_by_slug($slug) : null);
} catch (Throwable $e) {
    error_log('submit-inquiry: boat lookup failed: ' . $e->getMessage());
}
$onBoatPage = $inquiryBoat && $inquiryBoat['status'] === 'active';
$redirect   = ($onBoatPage ? '/boat/' . $inquiryBoat['slug'] : '/contact') . '#inquiry';

/** Send the guest back to the form with a message and everything they typed. */
$sendBack = function (string $error) use ($in, $redirect): void {
    $_SESSION['flash_error']   = $error;
    $_SESSION['old']           = $in;
    $_SESSION['inquiry_retry'] = true;   // a quick second try is not a bot (see spam_score())
    header('Location: ' . $redirect);
    exit;
};

if (!csrf_check()) {
    $sendBack('The page was open for a long time, so your inquiry was not sent yet. Your details are still here — please check them and send again.');
}

// Honeypot — real people leave this hidden field empty. Pretend it worked so
// bots get no signal to adapt to.
if (inquiry_text($_POST, 'website', 200) !== '') {
    $_SESSION['flash_success'] = 'Thanks! Your inquiry is in — our team will get back to you shortly.';
    header('Location: ' . $redirect);
    exit;
}

$error = inquiry_error($in, $inquiryBoat);
if ($error !== '') {
    $sendBack($error);
}

// No more than 5 inquiries per IP per hour — plenty for a real guest. Counted
// after validation, so correcting a mistake doesn't use up the allowance.
$limited = false;
try {
    $limited = rate_limit_hit('inquiry', $_SERVER['REMOTE_ADDR'] ?? 'unknown', 5, 3600);
} catch (Throwable $e) {
    error_log('submit-inquiry: rate limit check failed: ' . $e->getMessage());
}
if ($limited) {
    $sendBack('You\'ve sent us several inquiries already — please try again in an hour, or email us at ' . business()['email'] . '.');
}

$phone = inquiry_phone($in['dial_code'], $in['phone']);
$city  = $in['city'];

// Boat details for the dashboard (already fetched above)
$boatName = null;
if ($inquiryBoat) {
    $boatName = $inquiryBoat['name'];
    if ($city === '') {
        $city = $inquiryBoat['city_name'];
    }
} elseif (preg_match('/^[a-z0-9-]+$/', $slug)) {
    // The boat was removed while the guest had its page open. Keep what they asked for.
    $boatName = ucwords(str_replace('-', ' ', $slug)) . ' (no longer listed)';
}

// Likely spam is kept, but filed under "Spam" in the admin.
$score = 0;
try {
    $score = spam_score($_POST, [
        'name' => $in['name'], 'email' => $in['email'], 'phone' => $phone, 'message' => $in['message'],
    ], !empty($_SESSION['inquiry_retry']));
} catch (Throwable $e) {
    error_log('submit-inquiry: spam check failed: ' . $e->getMessage());
}
$isSpam = $score >= SPAM_THRESHOLD;

$saved = false;
try {
    $stmt = db()->prepare("
        INSERT INTO inquiries (boat_id, boat_name, name, email, phone, city, date_from, date_to, guests, message, status)
        VALUES (:boat_id, :boat_name, :name, :email, :phone, :city, :date_from, :date_to, :guests, :message, :status)
    ");
    $saved = $stmt->execute([
        ':boat_id'   => $inquiryBoat ? (int) $inquiryBoat['id'] : null,
        ':boat_name' => $boatName,
        ':name'      => $in['name'],
        ':email'     => $in['email'],
        ':phone'     => $phone,
        ':city'      => $city,
        ':date_from' => $in['from'],
        ':date_to'   => $in['to'],
        ':guests'    => $in['guests'],
        ':message'   => $in['message'],
        ':status'    => $isSpam ? 'spam' : 'new',
    ]);
} catch (Throwable $e) {
    error_log('submit-inquiry: could not save the inquiry: ' . $e->getMessage());
}

// Copy the inquiry to the business inbox. Borderline messages go too, marked
// "[Possible spam]", because some are real guests. Only obvious spam is silent.
$emailed = false;
if ($score < SPAM_CERTAIN) {
    $emailed = notify_new_inquiry([
        'name'      => $in['name'],
        'email'     => $in['email'],
        'phone'     => $phone,
        'boat_name' => $boatName,
        'city'      => $city,
        'date_from' => $in['from'],
        'date_to'   => $in['to'],
        'guests'    => $in['guests'],
        'message'   => $in['message'],
    ], $isSpam, $saved);
}

// Never tell a guest it worked when the inquiry reached neither place.
if (!$saved && !$emailed) {
    $sendBack('Sorry, something went wrong on our side and your inquiry was not sent. Please try again, or email us at ' . business()['email'] . '.');
}

if (!$isSpam) {
    $_SESSION['ga_lead'] = true;   // footer.php reports this to GA4 as a generate_lead event
}
$_SESSION['flash_success'] = 'Thanks ' . $in['name'] . '! Your inquiry is in — our team will get back to you shortly.';
unset($_SESSION['old'], $_SESSION['inquiry_retry']);
header('Location: ' . $redirect);
exit;
