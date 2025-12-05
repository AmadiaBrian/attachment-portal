<?php
require_once __DIR__ . '/logger.php';
app_log_request_start('gps_logger.php');

$visitor_log = 'visitors_log.txt';
$ip = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
$lat = $_POST['lat'] ?? null;
$lon = $_POST['lon'] ?? null;

app_log_event('gps', 'gps_logger_access', [
    'ip' => $ip,
    'has_coordinates' => !empty($lat) && !empty($lon)
], 'INFO');

if ($lat && $lon) {
    $dateTime = date("Y-m-d H:i:s");
    $log = "GPS Update: $dateTime | IP: $ip | Coordinates: ($lat, $lon) | Google Maps: https://www.google.com/maps?q={$lat},{$lon}\n";
    
    if (file_put_contents($visitor_log, $log, FILE_APPEND)) {
        app_log_event('gps', 'gps_coordinates_logged', [
            'ip' => $ip,
            'latitude' => $lat,
            'longitude' => $lon,
            'google_maps_url' => "https://www.google.com/maps?q={$lat},{$lon}"
        ], 'INFO');
    } else {
        app_log_event('gps', 'gps_logging_failed', [
            'ip' => $ip,
            'latitude' => $lat,
            'longitude' => $lon,
            'error' => 'Failed to write to visitor log'
        ], 'ERROR');
    }
} else {
    app_log_event('gps', 'gps_no_coordinates', [
        'ip' => $ip,
        'lat' => $lat,
        'lon' => $lon
    ], 'WARN');
}

app_log_request_end('success');
?>
