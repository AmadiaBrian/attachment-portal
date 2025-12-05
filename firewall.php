<?php
require_once 'send_alert.php';

$admin_email   = 'otienobrian029@gmail.com';

// ================= SETTINGS =================
$ban_threshold = 10;
$ban_duration  = 3600;
$score_decay   = 1800;
$whitelist_ips = ['127.0.0.1', '::1', 'YOUR_PUBLIC_IP_HERE'];

// ================= FILES =================
$firewall_log  = 'firewall_log.txt';
$ban_file      = 'banned_ips.txt';
$offense_file  = 'offenses.txt';
$visitor_log   = 'visitors_log.txt';

// ================= HELPER FUNCTIONS =================
function getUserIP() {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) return $_SERVER['HTTP_CLIENT_IP'];
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) return explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
    return $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
}

function getIPData($file, $ip) {
    if (!file_exists($file)) return [];
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $parts = explode('|', $line);
        if ($parts[0] === $ip) return array_slice($parts, 1);
    }
    return [];
}

function saveIPData($file, $ip, array $data) {
    $lines = file_exists($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    $out = [];
    foreach ($lines as $line) {
        $parts = explode('|', $line);
        if ($parts[0] !== $ip) $out[] = $line;
    }
    $out[] = $ip . '|' . implode('|', $data);
    file_put_contents($file, implode(PHP_EOL, $out) . PHP_EOL);
}

// ================= MAIN =================
$ip = getUserIP();
$time = time();

if ($ip === '127.0.0.1' || $ip === '::1') {
    $public_ip = @file_get_contents('https://api64.ipify.org');
    if ($public_ip) {
        $ip = trim($public_ip);
    }
}

if (preg_match('/\.(css|js|jpe?g|png|gif|ico|svg|webp|woff2?|ttf|eot)(\?.*)?$/i', $_SERVER['REQUEST_URI'])) {
    exit;
}

if (in_array($ip, $whitelist_ips)) {
    logVisitor($visitor_log, $ip);
    return;
}

list($ban_until) = getIPData($ban_file, $ip) ?: [0];
if ($ban_until && $ban_until > $time) {
    header("HTTP/1.1 403 Forbidden");
    exit("Access Denied - Temporary ban until " . date('Y-m-d H:i:s', $ban_until));
}

// ✅ Always log immediately with whatever data is available
logVisitor($visitor_log, $ip, $_GET['lat'] ?? null, $_GET['lon'] ?? null);

function logVisitor($file, $ip, $lat = null, $lon = null) {
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $requestURL = $_SERVER['REQUEST_URI'] ?? '';
    $referrer = $_SERVER['HTTP_REFERER'] ?? 'Direct Visit';
    $dateTime = date("Y-m-d H:i:s");
    $browserLang = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'Unknown';

    $locationSource = "IP";
    $location = "Unknown";

    if ($lat && $lon) {
        $locationSource = "GPS";
        $geoData = @file_get_contents("https://maps.googleapis.com/maps/api/geocode/json?latlng={$lat},{$lon}&key=YOUR_GOOGLE_MAPS_API_KEY");
        $geoJson = json_decode($geoData, true);
        $location = $geoJson['results'][0]['formatted_address'] ?? "GPS Coordinates";
    } else {
        $geoData = @file_get_contents("http://ip-api.com/json/$ip");
        if ($geoData) {
            $geoData = json_decode($geoData, true);
            if (!empty($geoData['country'])) {
                $location = $geoData['city'] . ", " . $geoData['regionName'] . ", " . $geoData['country'];
                $lat = $geoData['lat'];
                $lon = $geoData['lon'];
            }
        }
    }

    $log  = "=============================\n";
    $log .= "Date & Time: $dateTime\n";
    $log .= "IP Address: $ip\n";
    $log .= "User-Agent: $userAgent\n";
    $log .= "Request URL: $requestURL\n";
    $log .= "Referrer: $referrer\n";
    $log .= "Browser Language: $browserLang\n";
    $log .= "Location Source: $locationSource\n";
    $log .= "Location: $location\n";
    $log .= "Google Maps: https://www.google.com/maps?q={$lat},{$lon}\n";
    $log .= "=============================\n\n";

    file_put_contents($file, $log, FILE_APPEND);
}

// ================= FIREWALL RULES =================
$rules = [
    'union' => 2, 'select' => 2, 'drop' => 3, 'insert' => 3, 'delete' => 3,
    'script' => 3, '<?php' => 4, '?>' => 4, 'base64' => 2, 'eval' => 4,
    'wget' => 3, 'curl' => 3, '--' => 1, '# ' => 1, 'sleep(' => 3, 'or 1=1' => 4
];

$request_data = strtolower(
    ($_SERVER['REQUEST_URI'] ?? '') .
    json_encode($_GET) .
    json_encode($_POST) .
    json_encode($_COOKIE)
);

list($score, $last_offense) = getIPData($offense_file, $ip) ?: [0, $time];
if ($time - $last_offense > $score_decay) {
    $score = 0;
}

foreach ($rules as $keyword => $points) {
    if (preg_match('/\b' . preg_quote($keyword, '/') . '\b/i', $request_data)) {
        $score += $points;
        saveIPData($offense_file, $ip, [$score, $time]);
        file_put_contents($firewall_log, "[" . date('Y-m-d H:i:s') . "] IP $ip matched '$keyword' (+$points pts) total=$score\n", FILE_APPEND);

        if ($score >= $ban_threshold) {
            saveIPData($ban_file, $ip, [$time + $ban_duration]);
            sendFirewallAlert($admin_email, "🚫 IP Temporarily Banned", "IP $ip reached $score points and is banned for " . ($ban_duration / 60) . " mins.");
            header("HTTP/1.1 403 Forbidden");
            exit("403 Forbidden - Temporary ban");
        } else {
            sendFirewallAlert($admin_email, "⚠ Suspicious Request", "IP: $ip\nKeyword: $keyword\nPoints: $points\nTotal Score: $score");
        }
    }
}
?>
<!-- ✅ Browser-side GPS grabber (no reload, works on mobile) -->
<script>
(function(){
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function(pos) {
            fetch(`?lat=${pos.coords.latitude}&lon=${pos.coords.longitude}`)
                .then(r => console.log("GPS sent"))
                .catch(e => console.warn("GPS send error", e));
        }, function(err) {
            console.warn("GPS error: " + err.message);
        }, {
            enableHighAccuracy: true,
            timeout: 5000
        });
    }
})();
</script>
