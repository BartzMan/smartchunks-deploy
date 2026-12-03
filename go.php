<?php
// Smart Chunks /go/ affiliate links (replaces Pretty Links). build.py fills in the links; edit data/site.json, not this file.
// 1. Sends the visitor on at once (307, as Pretty Links did).
// 2. Then saves one line per click outside public_html: /home/<user>/golinks/smartchunks.com/clicks-YYYY-MM.csv
//    No cookies and no IP addresses are stored. "Unique" = first click on that link by that visitor that day,
//    from a hash that changes every day, so a visitor cannot be followed from one day to the next.
// Add ?src=name to a link in a social post (e.g. /go/typefully?src=x-thread) to see which post brought the click.
declare(strict_types=1);
ini_set('display_errors', '0');

$LINKS = json_decode('{"typefully": "https://typefully.com/?via=sanketc", "cloudways": "https://unified.cloudways.com/signup?id=2163003&coupon=MIGRATE303", "hypefury": "https://hypefury.com/?via=sanket83", "beehiiv": "https://www.beehiiv.com/?via=sanket-chaukiyal", "kinstahome": "https://kinsta.com/?kaid=NUFEPHRICVEK", "kinstapricing": "https://kinsta.com/pricing/?kaid=NUFEPHRICVEK"}', true);
$SITE_HOST = 'smartchunks.com';

$slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['l'] ?? '')));
if ($slug === '' || !isset($LINKS[$slug])) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    @readfile(__DIR__ . '/404.html');
    exit;
}

header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('Location: ' . $LINKS[$slug], true, 307);
// Finish the response first, so saving the click never slows the visitor down
if (function_exists('litespeed_finish_request')) {
    litespeed_finish_request();
} elseif (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    header('Content-Length: 0');
    header('Connection: close');
    flush();
}

try {
    golinks_save($slug, $SITE_HOST);
} catch (\Throwable $e) {
    error_log('[golinks] ' . $e->getMessage());
}
exit;

function golinks_save(string $slug, string $siteHost): void
{
    $dir = dirname(__DIR__, 3) . '/golinks/' . $siteHost;
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new \RuntimeException("cannot create $dir (check open_basedir and permissions)");
    }
    $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400);
    $bot = $ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|embedly|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch|httpclient|headless|phantom|monitor|uptime|pingdom|scan|validator|lighthouse|fetch|archive/i', $ua);
    $day = gmdate('Y-m-d');

    // daily salt from a random master key that PHP creates on the first click (never leaves the server)
    $keyFile = "$dir/.key";
    if (!is_file($keyFile)) {
        @file_put_contents($keyFile, bin2hex(random_bytes(32)), LOCK_EX);
        @chmod($keyFile, 0600);
    }
    $salt = hash_hmac('sha256', $day, (string)@file_get_contents($keyFile));
    $visitor = substr(hash('sha256', $salt . '|' . golinks_client_ip() . '|' . $ua), 0, 16);

    $unique = 1;
    $seen = @fopen("$dir/seen-$day.txt", 'c+');
    if ($seen) {
        flock($seen, LOCK_EX);
        $have = stream_get_contents($seen);
        $key = "$slug:$visitor";
        if (strpos("\n" . $have, "\n$key\n") !== false) {
            $unique = 0;
        } else {
            fseek($seen, 0, SEEK_END);
            fwrite($seen, "$key\n");
        }
        flock($seen, LOCK_UN);
        fclose($seen);
    }
    if (mt_rand(1, 50) === 1) {  // tidy up: the visitor hashes are only needed for today
        foreach (glob("$dir/seen-*.txt") ?: [] as $old) {
            if (basename($old) !== "seen-$day.txt" && filemtime($old) < time() - 172800) {
                @unlink($old);
            }
        }
    }

    $ref = '';
    $r = (string)($_SERVER['HTTP_REFERER'] ?? '');
    if ($r !== '') {
        $host = strtolower(preg_replace('/^www\./', '', (string)parse_url($r, PHP_URL_HOST)));
        $ref = $host === $siteHost ? (string)parse_url($r, PHP_URL_PATH) : $host;
    }
    $src = preg_replace('/[^A-Za-z0-9._-]/', '', substr((string)($_GET['src'] ?? ''), 0, 40));
    $country = preg_replace('/[^A-Z0-9]/', '', strtoupper(substr((string)($_SERVER['HTTP_CF_IPCOUNTRY'] ?? ''), 0, 2)));

    $row = [gmdate('Y-m-d\TH:i:s\Z'), $slug, $unique, $bot ? 1 : 0, substr($ref, 0, 200), $src, $country,
            golinks_device($ua), golinks_os($ua), golinks_app($ua)];
    $fh = @fopen("$dir/clicks-" . gmdate('Y-m') . '.csv', 'a');
    if (!$fh) {
        throw new \RuntimeException("cannot write the click log in $dir");
    }
    flock($fh, LOCK_EX);
    fputcsv($fh, $row);
    flock($fh, LOCK_UN);
    fclose($fh);
}

function golinks_client_ip(): string
{
    // behind Cloudflare the visitor's address is in CF-Connecting-IP; only used for today's hash, never stored
    return (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
}

function golinks_device(string $ua): string
{
    if (preg_match('/iPad|Tablet|Nexus (7|9|10)|SM-T|Kindle|Silk/i', $ua)) return 'tablet';
    if (preg_match('/Mobi|iPhone|Android/i', $ua)) return 'mobile';
    return $ua === '' ? '' : 'desktop';
}

function golinks_os(string $ua): string
{
    foreach (['iOS' => '/iPhone|iPad|iPod/', 'Android' => '/Android/', 'Windows' => '/Windows/', 'macOS' => '/Mac OS X|Macintosh/',
              'ChromeOS' => '/CrOS/', 'Linux' => '/Linux/'] as $name => $re) {
        if (preg_match($re, $ua)) return $name;
    }
    return '';
}

function golinks_app(string $ua): string
{
    // in-app browsers tell us which social app the click came from (they send no referrer)
    foreach (['X / Twitter' => '/Twitter/i', 'LinkedIn' => '/LinkedInApp/i', 'Facebook' => '/FBAN|FBAV|FB_IAB/', 'Instagram' => '/Instagram/',
              'Threads' => '/Barcelona/', 'Reddit' => '/Reddit/i', 'Telegram' => '/Telegram/i', 'WhatsApp' => '/WhatsApp/i',
              'Edge' => '/Edg\//', 'Samsung Internet' => '/SamsungBrowser/', 'Opera' => '/OPR\//', 'Firefox' => '/Firefox|FxiOS/',
              'Chrome' => '/Chrome|CriOS/', 'Safari' => '/Safari/'] as $name => $re) {
        if (preg_match($re, $ua)) return $name;
    }
    return '';
}
