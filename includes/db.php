<?php
/**
 * Database bootstrap for BoatRent Cyprus.
 * Uses PDO SQLite — zero external setup. The database file lives in /data
 * and is created + seeded automatically on first run.
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dataDir = __DIR__ . '/../data';
    if (!is_dir($dataDir)) {
        mkdir($dataDir, 0775, true);
    }

    $dbFile = $dataDir . '/boatrent.sqlite';
    $isNew  = !file_exists($dbFile);

    $pdo = new PDO('sqlite:' . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    init_schema($pdo);
    if ($isNew) {
        seed_data($pdo);
    }

    return $pdo;
}

function init_schema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS cities (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            name        TEXT NOT NULL,
            slug        TEXT NOT NULL UNIQUE,
            tagline     TEXT,
            description TEXT,
            image_url   TEXT
        );

        CREATE TABLE IF NOT EXISTS boats (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            name          TEXT NOT NULL,
            slug          TEXT NOT NULL UNIQUE,
            city_id       INTEGER NOT NULL REFERENCES cities(id) ON DELETE CASCADE,
            type          TEXT NOT NULL,
            capacity      INTEGER NOT NULL DEFAULT 1,
            length_m      REAL,
            cabins        INTEGER DEFAULT 0,
            year          INTEGER,
            crewed        INTEGER NOT NULL DEFAULT 0,
            price_hour    REAL,
            price_day     REAL NOT NULL DEFAULT 0,
            description   TEXT,
            features      TEXT,            -- JSON array
            image_url     TEXT,
            gallery       TEXT,            -- JSON array
            featured      INTEGER NOT NULL DEFAULT 0,
            status        TEXT NOT NULL DEFAULT 'active',  -- active | hidden
            builder       TEXT,            -- shipyard / manufacturer
            speed         TEXT,            -- cruising speed, e.g. 28 Knots
            beam          TEXT,            -- hull beam, e.g. 16 ft
            price_label   TEXT,            -- headline price string, e.g. 8800 per day
            pricing       TEXT,            -- JSON map of rate options (half day, full day, weekly)
            price_note    TEXT,            -- fine print (APA, fuel, etc.)
            created_at    TEXT NOT NULL DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS inquiries (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            boat_id     INTEGER REFERENCES boats(id) ON DELETE SET NULL,
            boat_name   TEXT,
            name        TEXT NOT NULL,
            email       TEXT NOT NULL,
            phone       TEXT,
            city        TEXT,
            date_from   TEXT,
            date_to     TEXT,
            guests      INTEGER,
            message     TEXT,
            status      TEXT NOT NULL DEFAULT 'new',  -- new | contacted | closed | spam
            created_at  TEXT NOT NULL DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS admins (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            username      TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS reels (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            guest_name   TEXT NOT NULL,
            guest_email  TEXT,
            location     TEXT,
            boat_name    TEXT,
            caption      TEXT,
            video_path   TEXT NOT NULL,      -- web path, e.g. /uploads/reels/ab12.mp4
            poster_path  TEXT,               -- optional still captured in the browser
            mime         TEXT,
            filesize     INTEGER NOT NULL DEFAULT 0,
            status       TEXT NOT NULL DEFAULT 'pending',  -- pending | approved | rejected
            on_home      INTEGER NOT NULL DEFAULT 0,       -- show in the homepage reel strip
            sort_order   INTEGER NOT NULL DEFAULT 0,
            ip           TEXT,
            created_at   TEXT NOT NULL DEFAULT (datetime('now'))
        );

        CREATE INDEX IF NOT EXISTS idx_reels_home ON reels (status, on_home, sort_order);

        -- Attempts at login and form posts, for per-IP throttling (rate_limit_hit()).
        CREATE TABLE IF NOT EXISTS rate_limits (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            action     TEXT NOT NULL,
            key        TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );
        CREATE INDEX IF NOT EXISTS idx_rate_limits ON rate_limits (action, key, created_at);
    ");

    // Migrate older databases: add charter-yacht columns if they don't exist yet.
    $boatCols = array_column($pdo->query('PRAGMA table_info(boats)')->fetchAll(), 'name');
    $newCols = [
        'builder'     => 'TEXT',
        'speed'       => 'TEXT',
        'beam'        => 'TEXT',
        'price_label' => 'TEXT',
        'pricing'     => 'TEXT',
        'price_note'  => 'TEXT',
    ];
    foreach ($newCols as $col => $type) {
        if (!in_array($col, $boatCols, true)) {
            $pdo->exec("ALTER TABLE boats ADD COLUMN {$col} {$type}");
        }
    }

    // Ensure an admin row exists. It gets a random password nobody knows, so a
    // fresh install is never reachable with a guessable default: set the real
    // password through data/admin-password.hash (see apply_admin_password_reset()).
    $count = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)');
        $stmt->execute(['admin', password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)]);
    }
}

function seed_data(PDO $pdo): void
{
    $cities = [
        ['Limassol', 'limassol', 'Cyprus\' cosmopolitan marina capital', 'Home to the island\'s largest marina, Limassol is the launchpad for luxury day cruises along the southern coast.', '/assets/scenery/yacht-hero.webp'],
        ['Paphos', 'paphos', 'Mythical coves & golden sunsets', 'Sail the birthplace of Aphrodite, with crystal sea caves and quiet swimming bays just offshore.', '/assets/scenery/paphos.webp'],
        ['Larnaca', 'larnaca', 'Relaxed shores & shipwreck dives', 'Calm waters and the famous Zenobia wreck make Larnaca a favourite for families and divers alike.', '/assets/scenery/larnaca.webp'],
        ['Ayia Napa', 'ayia-napa', 'Turquoise bays & party cruises', 'The vibrant heart of the southeast — think neon-blue lagoons, sea caves and sunset party boats.', '/assets/scenery/ayia-napa.webp'],
        ['Protaras', 'protaras', 'Calm coves & family days out', 'Sheltered, shallow bays like Fig Tree make Protaras ideal for easy, relaxed days on the water.', '/assets/scenery/protaras.webp'],
        ['Latsi', 'latsi', 'Untouched Akamas wilderness', 'Cruise from the quiet harbour of Latsi to the Blue Lagoon and the wild Akamas peninsula.', '/assets/scenery/latsi.webp'],
    ];
    $cityStmt = $pdo->prepare('INSERT INTO cities (name, slug, tagline, description, image_url) VALUES (?, ?, ?, ?, ?)');
    foreach ($cities as $c) {
        $cityStmt->execute($c);
    }
    $cityIds = [];
    foreach ($pdo->query('SELECT id, slug FROM cities') as $row) {
        $cityIds[$row['slug']] = (int) $row['id'];
    }

    // Load the real charter fleet from charter_yachts.json (single source of truth).
    // Every vessel is a Limassol-based charter; fall back to the first city if needed.
    $homeCityId = $cityIds['limassol'] ?? (int) reset($cityIds);
    insert_charter_yachts($pdo, __DIR__ . '/../charter_yachts.json', $homeCityId);

    // A couple of sample inquiries so the dashboard isn't empty on first look.
    $pdo->prepare("INSERT INTO inquiries (boat_id, boat_name, name, email, phone, city, date_from, date_to, guests, message, status)
        VALUES (1, 'Princess 30M', 'Daniel Hughes', 'daniel.h@example.com', '+44 7700 900123', 'Limassol', date('now','+10 day'), date('now','+10 day'), 8, 'Hi, we''d love a full-day charter with catering for a birthday. Is the date available?', 'new')")->execute();
    $pdo->prepare("INSERT INTO inquiries (boat_id, boat_name, name, email, phone, city, date_from, date_to, guests, message, status)
        VALUES (2, 'Azimut 27 Grande', 'Sofia Andreou', 'sofia.a@example.com', '+357 99 123456', 'Limassol', date('now','+3 day'), date('now','+3 day'), 5, 'Looking to charter for a full day around the coast. Is catering available?', 'contacted')")->execute();
}

/**
 * Parse charter_yachts.json into normalised boat rows and insert them, replacing
 * any existing boats. Shared by first-run seeding and the standalone importer so
 * the JSON stays the one source of truth for the fleet.
 */
function insert_charter_yachts(PDO $pdo, string $jsonPath, int $cityId): int
{
    $raw = @file_get_contents($jsonPath);
    $yachts = $raw ? json_decode($raw, true) : null;
    if (!is_array($yachts)) {
        return 0;
    }

    // Flagship vessels to surface in the homepage "Featured" row.
    $featuredNames = [
        'Princess 30M', 'Princess 88', 'Falcon 86',
        'Private Yacht 110ft', 'Sunseeker Manhattan 56', 'Azimut 27 Grande',
    ];

    // Map city slugs -> ids so a record can name its own home port ("city" slug).
    // Records without a "city" fall back to the passed default (Limassol).
    $cityBySlug = [];
    foreach ($pdo->query('SELECT id, slug FROM cities') as $row) {
        $cityBySlug[$row['slug']] = (int) $row['id'];
    }

    // Replace the fleet atomically. Without this, a bad record (e.g. a duplicate
    // slug) would abort the loop after the DELETE had already run, leaving the
    // site with no boats at all.
    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    // Photos uploaded in the admin exist only on the server, so an import must
    // not lose them: boats in the file keep their uploaded photos and status,
    // and boats added by hand (not in the file) are left alone.
    $fileSlugs = array_map(fn($y) => $y['slug'] ?? slugify($y['name']), $yachts);
    $keepIds = [0];
    $keepPhotos = [];
    foreach ($pdo->query('SELECT id, slug, image_url, gallery, status FROM boats')->fetchAll(PDO::FETCH_ASSOC) as $b) {
        $paths = array_merge([$b['image_url']], json_decode((string) $b['gallery'], true) ?: []);
        if (!array_filter($paths, fn($p) => strpos((string) $p, '/uploads/boats/') === 0)) {
            continue;
        }
        if (in_array($b['slug'], $fileSlugs, true)) {
            $keepPhotos[] = $b;
        } else {
            $keepIds[] = (int) $b['id'];
        }
    }

    try {
        $pdo->exec('DELETE FROM boats WHERE id NOT IN (' . implode(',', $keepIds) . ')');

        $stmt = $pdo->prepare("
            INSERT INTO boats
                (name, slug, city_id, type, capacity, length_m, cabins, year, crewed,
                 price_hour, price_day, description, features, image_url, gallery, featured,
                 status, builder, speed, beam, price_label, pricing, price_note)
            VALUES
                (:name, :slug, :city_id, :type, :capacity, :length_m, :cabins, :year, :crewed,
                 :price_hour, :price_day, :description, :features, :image_url, :gallery, :featured,
                 :status, :builder, :speed, :beam, :price_label, :pricing, :price_note)
        ");

        $count = 0;
        foreach ($yachts as $y) {
            $specs   = $y['specs'] ?? [];
            $pricing = $y['detailedPricing'] ?? [];
            $crew    = cy_int($specs['crew'] ?? null);
            $stmt->execute([
                ':name'        => $y['name'],
                ':slug'        => $y['slug'] ?? slugify($y['name']),
                ':city_id'     => $cityBySlug[$y['city'] ?? ''] ?? $cityId,
                ':type'        => $y['type'] ?? 'Motor Yacht',
                ':capacity'    => cy_int($y['capacity'] ?? null) ?? 1,
                ':length_m'    => cy_length_m($y['length'] ?? null),
                ':cabins'      => cy_int($specs['cabins'] ?? null) ?? 0,
                ':year'        => cy_int($specs['year'] ?? null),
                ':crewed'      => $crew && $crew > 0 ? 1 : 0,
                ':price_hour'  => null,
                ':price_day'   => cy_day_rate($pricing, $y['price'] ?? null),
                ':description' => $y['description'] ?? '',
                ':features'    => json_encode($y['features'] ?? []),
                ':image_url'   => $y['image'] ?? '',
                ':gallery'     => json_encode($y['gallery'] ?? []),
                ':featured'    => in_array($y['name'], $featuredNames, true) ? 1 : 0,
                // "status": "hidden" keeps a boat in the file but off the site.
                ':status'      => ($y['status'] ?? 'active') === 'hidden' ? 'hidden' : 'active',
                ':builder'     => $specs['builder'] ?? null,
                ':speed'       => $y['speed'] ?? null,
                ':beam'        => $specs['beam'] ?? null,
                ':price_label' => $y['price'] ?? null,
                ':pricing'     => json_encode($pricing),
                ':price_note'  => $y['priceNote'] ?? null,
            ]);
            $count++;
        }

        $restore = $pdo->prepare('UPDATE boats SET image_url = ?, gallery = ?, status = ? WHERE slug = ?');
        foreach ($keepPhotos as $b) {
            $restore->execute([$b['image_url'], $b['gallery'], $b['status'], $b['slug']]);
        }
    } catch (Throwable $e) {
        if ($ownTransaction) {
            $pdo->rollBack();
        }
        throw $e;
    }

    if ($ownTransaction) {
        $pdo->commit();
    }
    return $count;
}

/** Extract the first integer from a spec string ("12 Guests" → 12, "" → null). */
function cy_int(?string $s): ?int
{
    if ($s !== null && preg_match('/\d+/', $s, $m)) {
        return (int) $m[0];
    }
    return null;
}

/** Convert a length string to metres ("100 ft" → 30.5, "27 meters" → 27.0). */
function cy_length_m(?string $s): ?float
{
    if (!$s || !preg_match('/([\d.]+)/', $s, $m)) {
        return null;
    }
    $v = (float) $m[1];
    if (stripos($s, 'ft') !== false || stripos($s, 'feet') !== false) {
        $v *= 0.3048;
    }
    return round($v, 1);
}

/**
 * Comparable per-day price for a boat. Never displayed — cards and detail
 * pages print `price_label` verbatim — but it drives price sorting and the
 * price filter on /boats.
 *
 * The headline label is the source of truth wherever it parses, because a
 * visitor filtering "under €4,000 a day" is comparing against the number on
 * the card. Operators don't agree on what "a day" means (some price it as
 * their 8-hour block, others as their 24-hour rate) so deriving it from the
 * rate table instead would leave the sort disagreeing with the card. Labels in
 * other units are scaled: "€95,000 / week" sorts as a nightly figure.
 *
 * The rate table is the fallback for boats whose label carries no number
 * ("Upon Request"). There, "a day" is the longest daytime block on offer, and
 * overnight / 24-hour / weekly products are used only when nothing shorter
 * exists.
 *
 * The previous version matched a fixed list of literal keys and ignored the
 * label entirely, which had three consequences worth remembering:
 *  - It was case-sensitive, so the 14 records keyed "overnight" never matched
 *    while the 15 keyed "Overnight" did.
 *  - Weekly-only yachts matched nothing and sorted at 0 — the €95,000/week
 *    Princess 30M ranked as the cheapest boat on the site.
 *  - Boats whose label came from a different product than the matched key
 *    sorted on a number the visitor never saw.
 */
function cy_day_rate(array $pricing, ?string $priceLabel = null): float
{
    // 1. Whatever the card advertises, normalised to a day.
    if ($priceLabel !== null && preg_match('/([\d][\d,]*(?:\.\d+)?)/', $priceLabel, $m)) {
        $amount = (float) str_replace(',', '', $m[1]);
        if ($amount > 0) {
            if (preg_match('/\bweek/i', $priceLabel)) {
                return round($amount / 7, 2);
            }
            if (preg_match('/\bmonth/i', $priceLabel)) {
                return round($amount / 30, 2);
            }
            return $amount;
        }
    }

    // 2. No usable label — fall back to the rate table.
    return cy_day_rate_from_pricing($pricing);
}

/** Longest daytime block a boat sells, falling back through its other products. */
function cy_day_rate_from_pricing(array $pricing): float
{
    // Normalise: case-insensitive keys, numeric values, drop what won't parse
    // (e.g. "Upon Request" -> 0).
    $rates = [];
    foreach ($pricing as $key => $value) {
        $num = cy_price_num(is_scalar($value) ? (string) $value : null);
        if ($num > 0) {
            $rates[strtolower(trim((string) $key))] = $num;
        }
    }
    if (!$rates) {
        return 0.0;
    }

    if (isset($rates['fullday'])) {
        return $rates['fullday'];
    }

    // Longest daytime block on offer: "8 Hours" beats "6 Hours" beats "4 Hours".
    $best = 0.0;
    $bestHours = 0;
    foreach ($rates as $key => $num) {
        if (preg_match('/^(\d+)\s*hours?$/', $key, $m)) {
            $hours = (int) $m[1];
            if ($hours <= 12 && $hours > $bestHours) {
                $bestHours = $hours;
                $best = $num;
            }
        }
    }
    if ($best > 0) {
        return $best;
    }

    // Nothing shorter than a full day and night on offer.
    foreach (['overnight', '24 hours'] as $key) {
        if (isset($rates[$key])) {
            return $rates[$key];
        }
    }

    // Weekly-only yachts: scale to a nightly figure so they sort on the same
    // axis as everything else instead of dropping out.
    foreach (['weekly', 'weekly charter'] as $key) {
        if (isset($rates[$key])) {
            return round($rates[$key] / 7, 2);
        }
    }

    if (isset($rates['halfday'])) {
        return $rates['halfday'];
    }

    // Anything left ("other", one-off packages) beats sorting at zero.
    return (float) max($rates);
}

/** Parse a euro price string to a number ("€11,900" → 11900.0, "Upon Request" → 0). */
function cy_price_num(?string $s): float
{
    if (!$s || !preg_match('/([\d][\d,]*)/', $s, $m)) {
        return 0.0;
    }
    return (float) str_replace(',', '', $m[1]);
}

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
}
