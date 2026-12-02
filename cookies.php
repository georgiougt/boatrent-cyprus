<?php
require_once __DIR__ . '/includes/legal.php';

$pageTitle = 'Cookie Policy';
$pageDescription = 'BoatRent Cyprus uses one strictly necessary session cookie, plus Google Analytics cookies only if you accept them. No advertising cookies, no third-party embeds. Here is exactly what is stored on your device and why.';
$canonical = base_url() . '/cookies';

$sections = [];

$sections[] = ['id' => 'summary', 'title' => 'The short version', 'html' => <<<'HTML'
<div class="legal-note">
  <p>Without your permission this website sets <strong>one cookie</strong>, and only because the site cannot work without it. The only optional cookies are <strong>Google Analytics</strong>, which help us see which boats and pages people find useful — and they are set only if you click <em>Accept</em> on our cookie banner. Click <em>Reject</em>, or ignore the banner, and Google Analytics never loads. There is no advertising and no other third-party content on these pages.</p>
</div>
<p>The rest of this page explains precisely what is stored, so you can verify that claim rather than take our word for it.</p>
HTML];

$sections[] = ['id' => 'what-is-a-cookie', 'title' => 'What a cookie actually is', 'html' => <<<'HTML'
<p>A cookie is a small text file a website asks your browser to keep and send back on your next request. It lets a site recognise the same browser between pages. Related technologies do the same job differently — <strong>local storage</strong>, for instance, keeps a value in your browser but never transmits it to the server at all.</p>
<p>Cookies are commonly split into those that are <strong>strictly necessary</strong> for a site to function, and everything else — preferences, analytics and advertising. Only the first group can be set without asking you first. We use only the first group.</p>
HTML];

$sections[] = ['id' => 'what-we-set', 'title' => 'Exactly what we store on your device', 'html' => <<<'HTML'
<div class="legal-table-wrap">
<table>
  <thead>
    <tr><th>Name</th><th>Type</th><th>Purpose</th><th>Expires</th></tr>
  </thead>
  <tbody>
    <tr>
      <td>PHPSESSID</td>
      <td>Cookie &middot; strictly necessary</td>
      <td>Our server's session identifier. It keeps what you typed in the contact form if the page reloads with an error, carries the "message sent" confirmation across to the next page, and protects forms against cross-site request forgery. On the owner-login area it is what keeps an administrator signed in. It holds a random identifier — no name, email or browsing history.</td>
      <td>When you close your browser</td>
    </tr>
    <tr>
      <td>brc_seen_intro</td>
      <td>Local storage &middot; functional</td>
      <td>Remembers that you have already seen the short opening animation on the homepage, so it plays once rather than on every visit. The value is literally the character <code>1</code>. It never leaves your browser and is not sent to our server.</td>
      <td>Stays until you clear your browser data</td>
    </tr>
    <tr>
      <td>brc_consent</td>
      <td>Local storage &middot; strictly necessary</td>
      <td>Remembers whether you accepted or rejected analytics cookies, so we do not ask again on every page. Holds the word <code>granted</code> or <code>denied</code>. It never leaves your browser.</td>
      <td>Stays until you clear your browser data</td>
    </tr>
    <tr>
      <td>_ga, _ga_&lt;ID&gt;</td>
      <td>Cookie &middot; analytics &middot; <strong>only with your consent</strong></td>
      <td>Set by Google Analytics 4 (Google Ireland Ltd) to count visits and tell one browser from another, so we can see which pages and boats are viewed, roughly where visitors come from, and whether an inquiry was sent. We do not use it for advertising and have not enabled Google signals or ad personalisation.</td>
      <td>Up to 2 years, or until you withdraw consent</td>
    </tr>
  </tbody>
</table>
</div>
<p>That is the complete list. If you would like to check it yourself, open your browser's developer tools, go to the storage or application panel, and look at what this domain has set.</p>
HTML];

$sections[] = ['id' => 'not-used', 'title' => 'What we deliberately do not use', 'html' => <<<'HTML'
<ul>
  <li><strong>No advertising or remarketing cookies.</strong> No Meta pixel, no Google Ads tag, no conversion tracking.</li>
  <li><strong>No social media embeds.</strong> Our Instagram and Facebook links are ordinary links — they load nothing from those companies until you click.</li>
  <li><strong>No third-party fonts.</strong> Typefaces are served from our own server, so loading a page makes no request to Google Fonts and reveals your IP address to no one but us.</li>
  <li><strong>No video or map embeds.</strong> Guest reels are files on our own server, not YouTube or Vimeo players.</li>
</ul>
<p>The practical effect is that, unless you accept analytics cookies, visiting this site does not tell any other company that you were here.</p>
HTML];

$sections[] = ['id' => 'control', 'title' => 'How to control or delete them', 'html' => <<<'HTML'
<p>You can change your analytics choice at any time with the <strong>Cookie settings</strong> link at the bottom of every page. Rejecting after you accepted stops Google Analytics and deletes its cookies.</p>
<p>You are also in charge of what your browser keeps. Every major browser lets you view and delete cookies and local storage, block them by site, or clear everything when you close it — look under Settings for "Privacy", "Cookies" or "Site data". Private or incognito windows discard both automatically when the window closes.</p>
<div class="legal-note">
  <p>Worth knowing before you block ours: if you refuse the session cookie, the contact and inquiry forms will fail their security check and you will not be able to send us a message. Nothing else on the site depends on it — you can browse the whole fleet with cookies blocked.</p>
</div>
HTML];

$sections[] = ['id' => 'changes', 'title' => 'If this ever changes', 'html' => <<<'HTML'
<p>If we add anything else that is not strictly necessary — an advertising tag, say — the law requires us to ask for your consent <strong>before</strong> it loads, to make refusing as easy as accepting, and to let you change your mind later. We will ask again through the banner and update this page to list the new cookies and name the companies behind them. The "last updated" date at the top confirms the version you are reading, and any questions are welcome at our <a href="/contact">contact page</a>.</p>
HTML];

include __DIR__ . '/includes/header.php';
render_legal_page([
    'eyebrow' => 'No tracking without your consent',
    'title'   => 'Cookie Policy',
    'intro'   => 'A complete and verifiable list of what this website stores on your device — which is far less than most.',
], $sections);
include __DIR__ . '/includes/footer.php';
