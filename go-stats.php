<?php
// Click stats for the /go/ links, as JSON, for the Business Dashboard (n8n) and the weekly link check.
// Only answers the n8n server (stats_allow_ips in data/site.json) plus any address listed, one per line,
// in /home/<user>/golinks/<site>/allow.txt on the server. Everyone else gets 403.
// Totals = Pretty Links history (to 2026-12-03) + clicks saved by go.php since the switch. Bots are left out.
declare(strict_types=1);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');

$LINKS = json_decode('{"typefully": "https://typefully.com/?via=sanketc", "cloudways": "https://unified.cloudways.com/signup?id=2163003&coupon=MIGRATE303", "hypefury": "https://hypefury.com/?via=sanket83", "beehiiv": "https://www.beehiiv.com/?via=sanket-chaukiyal", "kinstahome": "https://kinsta.com/?kaid=NUFEPHRICVEK", "kinstapricing": "https://kinsta.com/pricing/?kaid=NUFEPHRICVEK"}', true);
$HISTORY = json_decode('{"source": "Pretty Links Lite click history on smartchunks.com, read 26 Nov 2026 in wp-admin (REST /pretty-links/v1/clicks, 675 rows). Removed: 119 bot clicks, 8 clicks from wp-admin (our own editor tests), 7 clicks from Claude\'s link checks on 25-26 Nov. No IP addresses kept. Pretty Links \'uniques\' = first click ever per visitor cookie. Plus clicks 27 Nov to 2026-12-03 read 3 Dec 2026 through the REST API before the switch (13 rows, 0 bots/admin removed; uniques for those days counted as clicks).", "until": "2026-12-03", "monthly": {"cloudways": {"2026-05": [17, 17], "2026-06": [26, 26], "2026-07": [60, 60], "2026-08": [72, 72], "2026-09": [42, 42], "2026-10": [30, 30], "2026-11": [25, 25], "2026-12": [1, 1]}, "typefully": {"2026-05": [22, 22], "2026-06": [4, 4], "2026-07": [15, 15], "2026-08": [32, 31], "2026-09": [28, 28], "2026-10": [26, 26], "2026-11": [24, 24], "2026-12": [1, 1]}, "hypefury": {"2026-05": [14, 14], "2026-06": [3, 3], "2026-07": [15, 15], "2026-08": [25, 25], "2026-09": [28, 28], "2026-10": [17, 17], "2026-11": [27, 25]}, "beehiiv": {}, "kinstahome": {}, "kinstapricing": {}}, "referrers": {"cloudways": {"(no referrer: apps, social, typed)": 225, "/cloudways-review-managed-cloud-hosting-honest-verdict/": 28, "/": 13, "google.com": 7}, "typefully": {"(no referrer: apps, social, typed)": 119, "/typefully-vs-hypefury-vs-buffer-x-threading-comparison/": 11, "/schedule-x-linkedin-bluesky-typefully-tutorial/": 10, "/typefully-review-honest-creator-perspective/": 6, "/": 4, "google.com": 1}, "hypefury": {"(no referrer: apps, social, typed)": 93, "/typefully-vs-hypefury-vs-buffer-x-threading-comparison/": 12, "/schedule-x-linkedin-bluesky-typefully-tutorial/": 8, "/": 7, "/typefully-review-honest-creator-perspective/": 6, "google.com": 1}}, "countries": {"cloudways": {"unknown": 65, "US": 65, "HK": 30, "SG": 19, "BR": 14, "CN": 13, "IN": 6, "FR": 6, "BY": 1, "PH": 1}, "typefully": {"US": 66, "unknown": 32, "SG": 15, "FR": 6, "IN": 4, "CA": 3, "DE": 3, "JP": 2}, "hypefury": {"US": 61, "unknown": 23, "SG": 14, "FR": 4, "IQ": 2, "CA": 2, "CN": 2, "DE": 2, "BR": 1}}}', true);
$ALLOW = json_decode('["107.175.87.179"]', true);
$SITE_HOST = 'smartchunks.com';
$CLOUDFLARE = ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
    '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14',
    '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
    '2a06:98c0::/29', '2c0f:f248::/32'];

$dir = dirname(__DIR__, 3) . '/golinks/' . $SITE_HOST;
if (is_file("$dir/allow.txt")) {
    foreach (preg_split('/\s+/', (string)file_get_contents("$dir/allow.txt")) as $ip) {
        if ($ip !== '') $ALLOW[] = $ip;
    }
}

// The caller's address: CF-Connecting-IP only counts when the request really came through Cloudflare
$remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$caller = $remote;
foreach ($CLOUDFLARE as $range) {
    if (stats_in_range($remote, $range)) {
        $caller = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $remote);
        break;
    }
}
if (!in_array($caller, $ALLOW, true)) {
    http_response_code(403);
    exit('{"ok":false,"error":"forbidden"}');
}

$now = time();
$today = gmdate('Y-m-d', $now);
$d7 = gmdate('Y-m-d', $now - 6 * 86400);
$d30 = gmdate('Y-m-d', $now - 29 * 86400);
$d60 = gmdate('Y-m-d', $now - 59 * 86400);
$d90 = gmdate('Y-m-d', $now - 89 * 86400);

$links = [];
foreach ($LINKS as $slug => $target) {
    $links[$slug] = ['slug' => $slug, 'path' => "/go/$slug", 'target' => $target, 'clicks' => 0, 'uniques' => 0,
        'last_7d' => 0, 'last_30d' => 0, 'prev_30d' => 0, 'since_switch' => 0, 'last_click' => null];
}
$monthly = [];   // "YYYY-MM" => slug => [clicks, uniques]
foreach (($HISTORY['monthly'] ?? []) as $slug => $months) {
    foreach ($months as $m => $cu) {
        $monthly[$m][$slug] = [(int)$cu[0], (int)$cu[1]];
        if (isset($links[$slug])) {
            $links[$slug]['clicks'] += (int)$cu[0];
            $links[$slug]['uniques'] += (int)$cu[1];
        }
    }
}

$daily = []; $refs = []; $countries = []; $devices = []; $apps = []; $sources = []; $bots30 = 0; $rows = 0; $bad = 0;
foreach (glob("$dir/clicks-*.csv") ?: [] as $file) {
    $fh = @fopen($file, 'r');
    if (!$fh) continue;
    while (($r = fgetcsv($fh)) !== false) {
        if (count($r) < 10) { $bad++; continue; }
        [$ts, $slug, $uniq, $bot, $ref, $src, $country, $device, $os, $app] = $r;
        $day = substr($ts, 0, 10);
        if ($bot === '1') { if ($day >= $d30) $bots30++; continue; }
        $rows++;
        $u = (int)$uniq;
        $m = substr($ts, 0, 7);
        $monthly[$m][$slug][0] = ($monthly[$m][$slug][0] ?? 0) + 1;
        $monthly[$m][$slug][1] = ($monthly[$m][$slug][1] ?? 0) + $u;
        if (!isset($links[$slug])) continue;  // a link that was removed later: still in the monthly totals
        $L = &$links[$slug];
        $L['clicks']++; $L['uniques'] += $u; $L['since_switch']++;
        if ($day >= $d7) $L['last_7d']++;
        if ($day >= $d30) $L['last_30d']++;
        elseif ($day >= $d60) $L['prev_30d']++;
        if ($L['last_click'] === null || $ts > $L['last_click']) $L['last_click'] = $ts;
        unset($L);
        if ($day >= $d90) {
            $daily[$day][$slug] = ($daily[$day][$slug] ?? 0) + 1;
            $refs[$ref === '' ? '(no referrer: apps, social, typed)' : $ref] = ($refs[$ref === '' ? '(no referrer: apps, social, typed)' : $ref] ?? 0) + 1;
            $countries[$country === '' ? 'unknown' : $country] = ($countries[$country === '' ? 'unknown' : $country] ?? 0) + 1;
            $devices[$device === '' ? 'unknown' : $device] = ($devices[$device === '' ? 'unknown' : $device] ?? 0) + 1;
            if ($app !== '') $apps[$app] = ($apps[$app] ?? 0) + 1;
            if ($src !== '') $sources[$src] = ($sources[$src] ?? 0) + 1;
        }
    }
    fclose($fh);
}
ksort($monthly);
ksort($daily);
$top = function (array $a, int $n = 12): array { arsort($a); return array_slice($a, 0, $n, true); };
$out = [
    'ok' => true,
    'generated_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
    'today_utc' => $today,
    'log_writable' => is_dir($dir) ? is_writable($dir) : is_writable(dirname($dir)) || is_writable(dirname($dir, 2)),
    'live_clicks_logged' => $rows,
    'bad_lines' => $bad,
    'bots_last_30d' => $bots30,
    'links' => array_values($links),
    'monthly' => $monthly,
    'daily_last_90d' => $daily,
    'last_90d' => ['referrers' => $top($refs), 'countries' => $top($countries), 'devices' => $devices, 'apps' => $top($apps), 'sources' => $top($sources)],
    'history' => ['until' => $HISTORY['until'] ?? null, 'note' => $HISTORY['source'] ?? '', 'referrers' => $HISTORY['referrers'] ?? [], 'countries' => $HISTORY['countries'] ?? []],
];
echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

function stats_in_range(string $ip, string $cidr): bool
{
    [$net, $bits] = explode('/', $cidr);
    $a = @inet_pton($ip);
    $b = @inet_pton($net);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) return false;
    $bits = (int)$bits;
    $bytes = intdiv($bits, 8);
    if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) return false;
    $rest = $bits % 8;
    if ($rest === 0) return true;
    $mask = chr((0xFF << (8 - $rest)) & 0xFF);
    return (($a[$bytes] & $mask) === ($b[$bytes] & $mask));
}
