<?php
// Include logging functionality
require_once 'logger.php';
app_log_request_start('admin_ip_ban.php');

// ==========================
// CONFIG
// ==========================
$banFile = 'banned_ips.txt';
$logFile = 'access_logs.txt';
$visitorsLog = 'visitors_log.txt';
$appLogsDir = __DIR__ . '/logs';
$firewallLog = 'firewall_log.txt';
$intruderLogFile = 'intruder_log.txt';
$rateLimitsFile = 'rate_limits.txt';
$offensesFile = 'offenses.txt';

// Intruder data
$intruderDir = __DIR__ . "/intruders";
$intruderLog = $intruderDir . "/log.txt";

if (!is_dir($intruderDir)) {
	mkdir($intruderDir, 0777, true);
}

// Load banned IPs
$ips = file_exists($banFile) ? file($banFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
$visitorIP = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';

// Log admin access to IP ban management
app_log_event('admin', 'ip_ban_page_access', [
    'ip' => $visitorIP,
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
]);

// Utility functions
function log_action($ip, $action, $logFile) {
	$time = date('Y-m-d H:i:s');
	$entry = "[$time] $ip - $action" . PHP_EOL;
	file_put_contents($logFile, $entry, FILE_APPEND);
}

function log_visitor($ip, $lat, $lon, $visitorsLog) {
	$time = date('Y-m-d H:i:s');
	$location = "Unknown";
	if (filter_var($ip, FILTER_VALIDATE_IP)) {
		$ipData = @json_decode(file_get_contents("http://ip-api.com/json/{$ip}?fields=city,country,status"), true);
		if ($ipData && $ipData['status'] === 'success') {
			$location = $ipData['city'] . ", " . $ipData['country'];
		}
	}
	$entry = "[$time] IP: $ip | Location: $location";
	if ($lat && $lon) {
		$entry .= " | GPS: ($lat, $lon)";
	} else {
		$entry .= " | GPS: Not provided";
	}
	$entry .= PHP_EOL;
	file_put_contents($visitorsLog, $entry, FILE_APPEND);
}

// ==========================
// AJAX HANDLER
// ==========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
	header('Content-Type: application/json');
	$action = $_POST['action'];
	$response = ['status' => 'error'];

	switch ($action) {
		case 'get_data':
			$logs = file_exists($logFile) ? file($logFile, FILE_IGNORE_NEW_LINES) : [];
			$visitorLogs = file_exists($visitorsLog) ? file($visitorsLog, FILE_IGNORE_NEW_LINES) : [];
			$intruderLogs = file_exists($intruderLog) ? file($intruderLog, FILE_IGNORE_NEW_LINES) : [];
			$firewallLogs = file_exists($firewallLog) ? file($firewallLog, FILE_IGNORE_NEW_LINES) : [];
			$rateLimits = file_exists($rateLimitsFile) ? file($rateLimitsFile, FILE_IGNORE_NEW_LINES) : [];
			$offenses = file_exists($offensesFile) ? file($offensesFile, FILE_IGNORE_NEW_LINES) : [];

			// Get intruder images
			$intruderImages = [];
			foreach (glob($intruderDir . "/*.jpg") as $file) {
				$intruderImages[] = [
					'file' => basename($file),
					'time' => date("Y-m-d H:i:s", filemtime($file)),
					'url'  => 'intruders/' . basename($file)
				];
			}

			$response = [
				'status' => 'success',
				'ips' => $ips,
				'logs' => $logs,
				'visitorLogs' => $visitorLogs,
				'intruderLogs' => $intruderLogs,
				'intruderImages' => $intruderImages,
				'firewallLogs' => $firewallLogs,
				'rateLimits' => $rateLimits,
				'offenses' => $offenses
			];
			break;

		case 'add_ip':
			$new_ip = trim($_POST['ip_address']);
			if (filter_var($new_ip, FILTER_VALIDATE_IP) && !in_array($new_ip, $ips)) {
				$ips[] = $new_ip;
				file_put_contents($banFile, implode(PHP_EOL, $ips) . PHP_EOL);
				log_action($visitorIP, "Added IP to ban list: $new_ip", $logFile);
				
				app_log_event('admin', 'ip_banned', [
					'ip_banned' => $new_ip,
					'admin_ip' => $visitorIP
				]);
			}
			$response = ['status' => 'success', 'ips' => $ips];
			break;

		case 'delete_ip':
			$delete_ip = trim($_POST['ip']);
			$ips = array_filter($ips, fn($ip) => $ip !== $delete_ip);
			file_put_contents($banFile, implode(PHP_EOL, $ips) . PHP_EOL);
			log_action($visitorIP, "Removed IP from ban list: $delete_ip", $logFile);
			
			app_log_event('admin', 'ip_unbanned', [
				'ip_unbanned' => $delete_ip,
				'admin_ip' => $visitorIP
			]);
			
			$response = ['status' => 'success', 'ips' => array_values($ips)];
			break;

		case 'clear_logs':
			file_put_contents($logFile, "");
			log_action($visitorIP, "Cleared access logs", $logFile);
			
			app_log_event('admin', 'logs_cleared', [
				'log_type' => 'access_logs',
				'admin_ip' => $visitorIP
			]);
			
			$response = ['status' => 'success', 'logs' => []];
			break;

		case 'clear_visitor_logs':
			file_put_contents($visitorsLog, "");
			log_action($visitorIP, "Cleared visitor logs", $logFile);
			
			app_log_event('admin', 'logs_cleared', [
				'log_type' => 'visitor_logs',
				'admin_ip' => $visitorIP
			]);
			
			$response = ['status' => 'success', 'visitorLogs' => []];
			break;

		case 'delete_visitor_log':
			$line = intval($_POST['line']);
			$lines = file_exists($visitorsLog) ? file($visitorsLog, FILE_IGNORE_NEW_LINES) : [];
			if (isset($lines[$line])) {
				$deletedEntry = $lines[$line];
				unset($lines[$line]);
				file_put_contents($visitorsLog, implode(PHP_EOL, $lines) . PHP_EOL);
				log_action($visitorIP, "Deleted a visitor log entry", $logFile);
				
				app_log_event('admin', 'log_entry_deleted', [
					'log_type' => 'visitor_log',
					'deleted_entry' => $deletedEntry,
					'admin_ip' => $visitorIP
				]);
			}
			$response = ['status' => 'success', 'visitorLogs' => array_values($lines)];
			break;

		case 'send_gps':
			$lat = $_POST['lat'] ?? null;
			$lon = $_POST['lon'] ?? null;
			log_visitor($visitorIP, $lat, $lon, $visitorsLog);
			$response = ['status' => 'success'];
			break;

		// Intruder logs
		case 'clear_intruder_logs':
			file_put_contents($intruderLog, "");
			
			app_log_event('admin', 'logs_cleared', [
				'log_type' => 'intruder_logs',
				'admin_ip' => $visitorIP
			]);
			
			$response = ['status' => 'success', 'intruderLogs' => []];
			break;

		case 'delete_intruder_log':
			$line = intval($_POST['line']);
			$lines = file_exists($intruderLog) ? file($intruderLog, FILE_IGNORE_NEW_LINES) : [];
			if (isset($lines[$line])) {
				$deletedEntry = $lines[$line];
				unset($lines[$line]);
				file_put_contents($intruderLog, implode(PHP_EOL, $lines) . PHP_EOL);
				
				app_log_event('admin', 'log_entry_deleted', [
					'log_type' => 'intruder_log',
					'deleted_entry' => $deletedEntry,
					'admin_ip' => $visitorIP
				]);
			}
			$response = ['status' => 'success', 'intruderLogs' => array_values($lines)];
			break;

		// Intruder images
		case 'delete_intruder_image':
			$file = basename($_POST['file']);
			$path = $intruderDir . "/" . $file;
			if (file_exists($path)) {
				unlink($path);
				
				app_log_event('admin', 'intruder_image_deleted', [
					'image_file' => $file,
					'admin_ip' => $visitorIP
				]);
			}
			$response = ['status' => 'success'];
			break;

		case 'clear_intruder_images':
			$deletedCount = 0;
			foreach (glob($intruderDir . "/*.jpg") as $file) {
				unlink($file);
				$deletedCount++;
			}
			
			app_log_event('admin', 'intruder_images_cleared', [
				'deleted_count' => $deletedCount,
				'admin_ip' => $visitorIP
			]);
			
			$response = ['status' => 'success', 'intruderImages' => []];
			break;

		// Firewall logs
		case 'clear_firewall_logs':
			file_put_contents($firewallLog, "");
			
			app_log_event('admin', 'logs_cleared', [
				'log_type' => 'firewall_logs',
				'admin_ip' => $visitorIP
			]);
			
			$response = ['status' => 'success', 'firewallLogs' => []];
			break;

		case 'delete_firewall_log':
			$line = intval($_POST['line']);
			$lines = file_exists($firewallLog) ? file($firewallLog, FILE_IGNORE_NEW_LINES) : [];
			if (isset($lines[$line])) {
				$deletedEntry = $lines[$line];
				unset($lines[$line]);
				file_put_contents($firewallLog, implode(PHP_EOL, $lines) . PHP_EOL);
				
				app_log_event('admin', 'log_entry_deleted', [
					'log_type' => 'firewall_log',
					'deleted_entry' => $deletedEntry,
					'admin_ip' => $visitorIP
				]);
			}
			$response = ['status' => 'success', 'firewallLogs' => array_values($lines)];
			break;

		// Rate limits
		case 'clear_rate_limits':
			file_put_contents($rateLimitsFile, "");
			
			app_log_event('admin', 'logs_cleared', [
				'log_type' => 'rate_limits',
				'admin_ip' => $visitorIP
			]);
			
			$response = ['status' => 'success', 'rateLimits' => []];
			break;

		case 'delete_rate_limit':
			$line = intval($_POST['line']);
			$lines = file_exists($rateLimitsFile) ? file($rateLimitsFile, FILE_IGNORE_NEW_LINES) : [];
			if (isset($lines[$line])) {
				$deletedEntry = $lines[$line];
				unset($lines[$line]);
				file_put_contents($rateLimitsFile, implode(PHP_EOL, $lines) . PHP_EOL);
				
				app_log_event('admin', 'log_entry_deleted', [
					'log_type' => 'rate_limit',
					'deleted_entry' => $deletedEntry,
					'admin_ip' => $visitorIP
				]);
			}
			$response = ['status' => 'success', 'rateLimits' => array_values($lines)];
			break;

		// Offenses
		case 'clear_offenses':
			file_put_contents($offensesFile, "");
			
			app_log_event('admin', 'logs_cleared', [
				'log_type' => 'offenses',
				'admin_ip' => $visitorIP
			]);
			
			$response = ['status' => 'success', 'offenses' => []];
			break;

		case 'delete_offense':
			$line = intval($_POST['line']);
			$lines = file_exists($offensesFile) ? file($offensesFile, FILE_IGNORE_NEW_LINES) : [];
			if (isset($lines[$line])) {
				$deletedEntry = $lines[$line];
				unset($lines[$line]);
				file_put_contents($offensesFile, implode(PHP_EOL, $lines) . PHP_EOL);
				
				app_log_event('admin', 'log_entry_deleted', [
					'log_type' => 'offense',
					'deleted_entry' => $deletedEntry,
					'admin_ip' => $visitorIP
				]);
			}
			$response = ['status' => 'success', 'offenses' => array_values($lines)];
			break;

		// ==========================
		// Application JSON logs management
		// ==========================
		case 'get_app_log_files':
			$files = [];
			if (is_dir($appLogsDir)) {
				foreach (glob($appLogsDir . '/app-*.log') as $file) {
					$files[] = [
						'name' => basename($file),
						'size' => filesize($file),
						'mtime' => filemtime($file)
					];
				}
				usort($files, function($a, $b){ return $b['mtime'] <=> $a['mtime']; });
			}
			$response = ['status' => 'success', 'files' => $files];
			break;

		case 'read_app_log':
			$fname = basename($_POST['file'] ?? '');
			if (!preg_match('/^app-\d{4}-\d{2}-\d{2}\.log$/', $fname)) {
				$response = ['status' => 'error', 'message' => 'Invalid file'];
				break;
			}
			$path = $appLogsDir . '/' . $fname;
			if (!file_exists($path)) {
				$response = ['status' => 'success', 'lines' => []];
				break;
			}
			$lines = file($path, FILE_IGNORE_NEW_LINES);
			$max = intval($_POST['max'] ?? 800);
			$max = $max > 0 ? $max : 800;
			$lines = array_slice($lines, -$max);
			$response = ['status' => 'success', 'lines' => $lines];
			break;

		case 'clear_app_log':
			$fname = basename($_POST['file'] ?? '');
			if (!preg_match('/^app-\d{4}-\d{2}-\d{2}\.log$/', $fname)) {
				$response = ['status' => 'error', 'message' => 'Invalid file'];
				break;
			}
			$path = $appLogsDir . '/' . $fname;
			if (file_exists($path)) {
				file_put_contents($path, '');
				
				app_log_event('admin', 'app_log_cleared', [
					'log_file' => $fname,
					'admin_ip' => $visitorIP
				]);
			}
			$response = ['status' => 'success'];
			break;

		case 'delete_app_log_file':
			$fname = basename($_POST['file'] ?? '');
			if (!preg_match('/^app-\d{4}-\d{2}-\d{2}\.log$/', $fname)) {
				$response = ['status' => 'error', 'message' => 'Invalid file'];
				break;
			}
			$path = $appLogsDir . '/' . $fname;
			if (file_exists($path)) {
				unlink($path);
				
				app_log_event('admin', 'app_log_deleted', [
					'log_file' => $fname,
					'admin_ip' => $visitorIP
				]);
			}
			$response = ['status' => 'success'];
			break;

		case 'clear_all_app_logs':
			$deletedCount = 0;
			if (is_dir($appLogsDir)) {
				foreach (glob($appLogsDir . '/app-*.log') as $file) {
					@unlink($file);
					$deletedCount++;
				}
			}
			
			app_log_event('admin', 'all_app_logs_cleared', [
				'deleted_count' => $deletedCount,
				'admin_ip' => $visitorIP
			]);
			
			$response = ['status' => 'success'];
			break;

		// Bulk operations
		case 'clear_all_logs':
			$clearedFiles = [];
			
			// Clear various log files
			if (file_exists($logFile)) {
				file_put_contents($logFile, "");
				$clearedFiles[] = 'access_logs.txt';
			}
			if (file_exists($visitorsLog)) {
				file_put_contents($visitorsLog, "");
				$clearedFiles[] = 'visitors_log.txt';
			}
			if (file_exists($intruderLog)) {
				file_put_contents($intruderLog, "");
				$clearedFiles[] = 'intruder_log.txt';
			}
			if (file_exists($firewallLog)) {
				file_put_contents($firewallLog, "");
				$clearedFiles[] = 'firewall_log.txt';
			}
			if (file_exists($rateLimitsFile)) {
				file_put_contents($rateLimitsFile, "");
				$clearedFiles[] = 'rate_limits.txt';
			}
			if (file_exists($offensesFile)) {
				file_put_contents($offensesFile, "");
				$clearedFiles[] = 'offenses.txt';
			}
			
			// Clear application logs
			if (is_dir($appLogsDir)) {
				foreach (glob($appLogsDir . '/app-*.log') as $file) {
					@unlink($file);
					$clearedFiles[] = basename($file);
				}
			}
			
			// Clear intruder images
			$imageCount = 0;
			foreach (glob($intruderDir . "/*.jpg") as $file) {
				unlink($file);
				$imageCount++;
			}
			
			app_log_event('admin', 'all_logs_cleared', [
				'cleared_files' => $clearedFiles,
				'images_deleted' => $imageCount,
				'admin_ip' => $visitorIP
			]);
			
			$response = ['status' => 'success', 'cleared_files' => $clearedFiles, 'images_deleted' => $imageCount];
			break;
	}

	echo json_encode($response);
	exit;
}
?>
<!DOCTYPE html>
<html>
<head>
	<title>Admin Control Panel</title>
	<style>
		body { font-family: Arial; margin: 20px; }
		table { border-collapse: collapse; width: 100%; }
		th, td { border: 1px solid #ccc; padding: 8px; }
		.btn { padding: 5px 10px; cursor: pointer; }
		.btn-delete { background: red; color: white; border: none; }
		.btn-add { background: green; color: white; border: none; }
		img { max-width: 150px; }

		/* Scrollable sections */
		.scroll-section {
			max-height: 200px;
			overflow-y: auto;
			border: 1px solid #ccc;
			margin-bottom: 10px;
			padding: 5px;
			background: #f9f9f9;
		}

		.mono { white-space: pre-wrap; font-family: Consolas, 'Courier New', monospace; font-size: 12px; }
		.small { font-size: 12px; color: #555; }
		.level-INFO { color: #1b5e20; font-weight: 600; }
		.level-WARN { color: #e65100; font-weight: 700; }
		.level-ERROR { color: #b71c1c; font-weight: 800; }
		.badge { display: inline-block; padding: 2px 6px; border-radius: 4px; font-size: 11px; background: #eee; }

		/* Enhanced styling */
		.search-box {
			margin: 10px 0;
			padding: 10px;
			background: #f8f9fa;
			border-radius: 5px;
			border: 1px solid #dee2e6;
		}
		
		.search-box input {
			padding: 8px 12px;
			border: 1px solid #ced4da;
			border-radius: 4px;
			margin-right: 10px;
			width: 200px;
		}
		
		.search-box button {
			padding: 8px 16px;
			background: #007bff;
			color: white;
			border: none;
			border-radius: 4px;
			cursor: pointer;
		}
		
		.search-box button:hover {
			background: #0056b3;
		}
		
		.log-entry {
			padding: 8px;
			margin: 2px 0;
			background: white;
			border-radius: 3px;
			border-left: 3px solid #007bff;
		}
		
		.log-entry:hover {
			background: #f8f9fa;
		}
		
		.stats-grid {
			display: grid;
			grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
			gap: 15px;
			margin: 15px 0;
		}
		
		.stat-card {
			text-align: center;
			padding: 15px;
			background: white;
			border-radius: 8px;
			box-shadow: 0 2px 4px rgba(0,0,0,0.1);
			transition: transform 0.2s;
		}
		
		.stat-card:hover {
			transform: translateY(-2px);
			box-shadow: 0 4px 8px rgba(0,0,0,0.15);
		}
		
		.stat-number {
			font-size: 28px;
			font-weight: bold;
			margin: 10px 0;
		}
		
		.stat-label {
			color: #666;
			font-size: 14px;
		}
	</style>
</head>
<body>

<h2>🚫 Banned IPs</h2>
<div class="scroll-section">
	<table id="ipTable"><tr><th>IP Address</th><th>Action</th></tr></table>
</div>
<input type="text" id="ipInput" placeholder="Enter IP" />
<button class="btn btn-add" onclick="addIP()">Add IP</button>

<h2>📊 Log Statistics</h2>
<div id="logStats" class="stats-grid">
	<div class="stat-card">
		<h4 style="margin: 0; color: #007bff;">Banned IPs</h4>
		<div id="bannedIPCount" class="stat-number">0</div>
		<div class="stat-label">Total Banned</div>
	</div>
	<div class="stat-card">
		<h4 style="margin: 0; color: #28a745;">Access Logs</h4>
		<div id="accessLogCount" class="stat-number">0</div>
		<div class="stat-label">Total Access</div>
	</div>
	<div class="stat-card">
		<h4 style="margin: 0; color: #ffc107;">Visitor Logs</h4>
		<div id="visitorLogCount" class="stat-number">0</div>
		<div class="stat-label">Total Visitors</div>
	</div>
	<div class="stat-card">
		<h4 style="margin: 0; color: #dc3545;">Intruder Logs</h4>
		<div id="intruderLogCount" class="stat-number">0</div>
		<div class="stat-label">Total Intruders</div>
	</div>
	<div class="stat-card">
		<h4 style="margin: 0; color: #6f42c1;">Firewall Logs</h4>
		<div id="firewallLogCount" class="stat-number">0</div>
		<div class="stat-label">Total Firewall</div>
	</div>
	<div class="stat-card">
		<h4 style="margin: 0; color: #fd7e14;">Intruder Images</h4>
		<div id="intruderImageCount" class="stat-number">0</div>
		<div class="stat-label">Total Images</div>
	</div>
</div>

<h2>📜 Access Logs</h2>
<div id="logs" class="scroll-section">
	<div class="search-box">
		<input type="text" id="logSearch" placeholder="Search logs...">
		<button onclick="searchLogs()">Search</button>
	</div>
	<div class="log-entry" id="logEntryTemplate" style="display:none;">
		<span class="small">Time: <span class="time"></span></span><br>
		<span class="small">Level: <span class="level"></span></span><br>
		<span class="small">Category: <span class="category"></span></span><br>
		<span class="small">Action: <span class="action"></span></span><br>
		<span class="small">User: <span class="user"></span></span><br>
		<span class="small">IP: <span class="ip"></span></span><br>
		<span class="small">Method: <span class="method"></span></span><br>
		<span class="small">URI: <span class="uri"></span></span><br>
		<span class="small">Status: <span class="status"></span></span><br>
		<span class="small">Duration: <span class="duration"></span></span><br>
		<span class="small">Context: <span class="context"></span></span><br>
		<span class="small">Event: <span class="event"></span></span>
	</div>
</div>
<button class="btn btn-delete" onclick="clearLogs()">Clear Logs</button>

<h2>📘 Application Logs (JSON)</h2>
<div>
	<select id="appLogSelect"></select>
	<button class="btn" onclick="refreshAppLogFiles()">Refresh List</button>
	<button class="btn" onclick="viewSelectedAppLog()">View Selected</button>
	<button class="btn btn-delete" onclick="clearSelectedAppLog()">Clear Selected</button>
	<button class="btn btn-delete" onclick="deleteSelectedAppLog()">Delete Selected</button>
	<button class="btn btn-delete" onclick="clearAllAppLogs()">Clear All</button>
</div>
<div class="small" style="margin:6px 0 8px 0;">
	<label><input type="radio" name="appLogViewMode" value="formatted" checked> Formatted</label>
	<label style="margin-left:12px;"><input type="radio" name="appLogViewMode" value="raw"> Raw</label>
	<span style="margin-left:16px;">Level:</span>
	<select id="appLogLevelFilter">
		<option value="">All</option>
		<option value="INFO">INFO</option>
		<option value="WARN">WARN</option>
		<option value="ERROR">ERROR</option>
		<option value="DEBUG">DEBUG</option>
	</select>
	<span style="margin-left:12px;">Category:</span>
	<input id="appLogCategoryFilter" placeholder="e.g. request, db, letters" style="width:160px;">
	<span style="margin-left:12px;">Search:</span>
	<input id="appLogSearch" placeholder="text in action/context/event" style="width:200px;">
	<button class="btn" onclick="applyAppLogFilters()">Apply</button>
	<button class="btn" onclick="exportFilteredLogs()">Export Filtered</button>
	<button class="btn" onclick="downloadSelectedLog()">Download Selected</button>
	<button class="btn" onclick="showLogStatistics()">Show Stats</button>
	<button class="btn" id="autoRefreshBtn" onclick="toggleAutoRefresh()">Auto-Refresh Off</button>
	<button class="btn" onclick="clearAllFilters()">Clear Filters</button>
</div>
<div id="appLogFormatted" class="scroll-section"></div>
<div id="appLogContent" class="scroll-section mono" style="display:none;"></div>

<h2>👀 Visitor Logs</h2>
<div class="scroll-section">
	<table id="visitorTable"><tr><th>Visitor Entry</th><th>Action</th></tr></table>
</div>
<button class="btn btn-delete" onclick="clearVisitorLogs()">Clear Visitor Logs</button>

<h2>🚨 Intruder Images</h2>
<div class="scroll-section">
	<table id="intruderTable"><tr><th>Image</th><th>Time</th><th>Action</th></tr></table>
</div>
<button class="btn btn-delete" onclick="clearIntruderImages()">Clear All Intruder Images</button>

<h2>📓 Intruder Logs</h2>
<div class="scroll-section">
	<table id="intruderLogTable"><tr><th>Log Entry</th><th>Action</th></tr></table>
</div>
<button class="btn btn-delete" onclick="clearIntruderLogs()">Clear Intruder Logs</button>

<h2>🛡️ Firewall Logs</h2>
<div class="scroll-section">
	<table id="firewallLogTable"><tr><th>Log Entry</th><th>Action</th></tr></table>
</div>
<button class="btn btn-delete" onclick="clearFirewallLogs()">Clear Firewall Logs</button>

<h2>⚡ Rate Limits</h2>
<div class="scroll-section">
	<table id="rateLimitsTable"><tr><th>Rate Limit Entry</th><th>Action</th></tr></table>
</div>
<button class="btn btn-delete" onclick="clearRateLimits()">Clear Rate Limits</button>

<h2>🚫 Offenses</h2>
<div class="scroll-section">
	<table id="offensesTable"><tr><th>Offense Entry</th><th>Action</th></tr></table>
</div>
<button class="btn btn-delete" onclick="clearOffenses()">Clear Offenses</button>

<h2>🧹 Bulk Operations</h2>
<div style="margin: 10px 0; padding: 15px; background: #f0f0f0; border-radius: 5px;">
	<button class="btn btn-delete" onclick="clearAllLogs()" style="background: #d32f2f; color: white; padding: 10px 20px; font-size: 14px;">
		🗑️ Clear ALL Logs & Images
	</button>
	<p style="margin: 8px 0 0 0; font-size: 12px; color: #666;">
		⚠️ This will permanently delete ALL log files, visitor logs, intruder logs, firewall logs, rate limits, offenses, and intruder images. Use with extreme caution!
	</p>
</div>

<script>
function loadData() {
	fetch('', { method: 'POST', body: new URLSearchParams({action: 'get_data'}) })
	.then(res => res.json())
	.then(data => {
		if (data.status === 'success') {
			// IPs
			let ipRows = '<tr><th>IP Address</th><th>Action</th></tr>';
			data.ips.forEach(ip => {
				ipRows += `<tr><td>${ip}</td><td><button class="btn btn-delete" onclick="deleteIP('${ip}')">Remove</button></td></tr>`;
			});
			document.getElementById('ipTable').innerHTML = ipRows;

			// Logs
			document.getElementById('logs').innerHTML = data.logs.length ? data.logs.reverse().join('<br>') : 'No logs yet.';

			// Visitor Logs
			let visitorRows = '<tr><th>Visitor Entry</th><th>Action</th></tr>';
			data.visitorLogs.forEach((entry, index) => {
				visitorRows += `<tr><td>${entry}</td><td><button class="btn btn-delete" onclick="deleteVisitorLog(${index})">Delete</button></td></tr>`;
			});
			document.getElementById('visitorTable').innerHTML = visitorRows;

			// Intruder Images
			let intruderRows = '<tr><th>Image</th><th>Time</th><th>Action</th></tr>';
			data.intruderImages.forEach(img => {
				intruderRows += `<tr>
					<td><img src="${img.url}" alt="Intruder"></td>
					<td>${img.time}</td>
					<td><button class="btn btn-delete" onclick="deleteIntruderImage('${img.file}')">Delete</button></td>
				</tr>`;
			});
			document.getElementById('intruderTable').innerHTML = intruderRows;

			// Intruder Logs
			let intruderLogRows = '<tr><th>Log Entry</th><th>Action</th></tr>';
			data.intruderLogs.forEach((log, index) => {
				intruderLogRows += `<tr><td>${log}</td><td><button class="btn btn-delete" onclick="deleteIntruderLog(${index})">Delete</button></td></tr>`;
			});
			document.getElementById('intruderLogTable').innerHTML = intruderLogRows;

			// Firewall Logs
			let firewallRows = '<tr><th>Log Entry</th><th>Action</th></tr>';
			data.firewallLogs.forEach((log, index) => {
				firewallRows += `<tr><td>${log}</td><td><button class="btn btn-delete" onclick="deleteFirewallLog(${index})">Delete</button></td></tr>`;
			});
			document.getElementById('firewallLogTable').innerHTML = firewallRows;

			// Rate Limits
			let rateLimitRows = '<tr><th>Rate Limit Entry</th><th>Action</th></tr>';
			data.rateLimits.forEach((entry, index) => {
				rateLimitRows += `<tr><td>${entry}</td><td><button class="btn btn-delete" onclick="deleteRateLimit(${index})">Delete</button></td></tr>`;
			});
			document.getElementById('rateLimitsTable').innerHTML = rateLimitRows;

			// Offenses
			let offenseRows = '<tr><th>Offense Entry</th><th>Action</th></tr>';
			data.offenses.forEach((entry, index) => {
				offenseRows += `<tr><td>${entry}</td><td><button class="btn btn-delete" onclick="deleteOffense(${index})">Delete</button></td></tr>`;
			});
			document.getElementById('offensesTable').innerHTML = offenseRows;

			// Update statistics
			document.getElementById('bannedIPCount').textContent = data.ips.length;
			document.getElementById('accessLogCount').textContent = data.logs.length;
			document.getElementById('visitorLogCount').textContent = data.visitorLogs.length;
			document.getElementById('intruderLogCount').textContent = data.intruderLogs.length;
			document.getElementById('firewallLogCount').textContent = data.firewallLogs.length;
			document.getElementById('intruderImageCount').textContent = data.intruderImages.length;
		}
	});
}

// Application logs (JSON) helpers
function refreshAppLogFiles() {
	fetch('', { method: 'POST', body: new URLSearchParams({action: 'get_app_log_files'}) })
	.then(res => res.json())
	.then(data => {
		if (data.status === 'success') {
			const sel = document.getElementById('appLogSelect');
			sel.innerHTML = '';
			data.files.forEach(f => {
				const opt = document.createElement('option');
				opt.value = f.name;
				opt.textContent = `${f.name} (${Math.round(f.size/1024)} KB)`;
				sel.appendChild(opt);
			});
			if (sel.options.length > 0) {
				viewSelectedAppLog();
			} else {
				document.getElementById('appLogContent').textContent = 'No application logs found.';
				document.getElementById('appLogFormatted').innerHTML = '';
			}
		}
	});
}

function clearSelectedAppLog() {
	const sel = document.getElementById('appLogSelect');
	if (!sel.value) { 
		alert('Please select a log file first.');
		return; 
	}
	if (confirm(`Are you sure you want to clear the contents of ${sel.value}?`)) {
		fetch('', { method: 'POST', body: new URLSearchParams({action: 'clear_app_log', file: sel.value}) })
		.then(res => res.json())
		.then(data => {
			if (data.status === 'success') {
				alert('Log file cleared successfully.');
				viewSelectedAppLog();
			} else {
				alert('Error clearing log file.');
			}
		});
	}
}

function deleteSelectedAppLog() {
	const sel = document.getElementById('appLogSelect');
	if (!sel.value) { 
		alert('Please select a log file first.');
		return; 
	}
	if (confirm(`Are you sure you want to permanently delete ${sel.value}? This action cannot be undone.`)) {
		fetch('', { method: 'POST', body: new URLSearchParams({action: 'delete_app_log_file', file: sel.value}) })
		.then(res => res.json())
		.then(data => {
			if (data.status === 'success') {
				alert('Log file deleted successfully.');
				refreshAppLogFiles();
			} else {
				alert('Error deleting log file.');
			}
		});
	}
}

function clearAllAppLogs() {
	if (confirm('Are you sure you want to clear ALL application log files? This action cannot be undone.')) {
		fetch('', { method: 'POST', body: new URLSearchParams({action: 'clear_all_app_logs'}) })
		.then(res => res.json())
		.then(data => {
			if (data.status === 'success') {
				alert('All application log files cleared successfully.');
				refreshAppLogFiles();
			} else {
				alert('Error clearing all log files.');
			}
		});
	}
}

function exportFilteredLogs() {
	const level = document.getElementById('appLogLevelFilter').value.trim();
	const cat = document.getElementById('appLogCategoryFilter').value.trim().toLowerCase();
	const q = document.getElementById('appLogSearch').value.trim().toLowerCase();
	
	let rows = (window.__appLogEntries||[]).slice();
	if (level) rows = rows.filter(r => (r.level||'') === level);
	if (cat) rows = rows.filter(r => (r.category||'').toLowerCase().includes(cat));
	if (q) rows = rows.filter(r => {
		const hay = [r.action, r.category, r.uri, r.ip, JSON.stringify(r.context), JSON.stringify(r.event)].join(' ').toLowerCase();
		return hay.includes(q);
	});
	
	if (rows.length === 0) {
		alert('No filtered results to export.');
		return;
	}
	
	// Create CSV content
	let csv = 'Time,Level,Category,Action,User_ID,IP,Method,URI,Status,Duration_MS,Context,Event\n';
	rows.forEach(row => {
		csv += `"${row.time}","${row.level}","${row.category}","${row.action}","${row.user_id}","${row.ip}","${row.method}","${row.uri}","${row.status}","${row.duration_ms}","${JSON.stringify(row.context)}","${JSON.stringify(row.event)}"\n`;
	});
	
	// Download CSV file
	const blob = new Blob([csv], { type: 'text/csv' });
	const url = window.URL.createObjectURL(blob);
	const a = document.createElement('a');
	a.href = url;
	a.download = `app_logs_filtered_${new Date().toISOString().slice(0,10)}.csv`;
	document.body.appendChild(a);
	a.click();
	document.body.removeChild(a);
	window.URL.revokeObjectURL(url);
	
	alert(`Exported ${rows.length} filtered log entries to CSV.`);
}

function downloadSelectedLog() {
	const sel = document.getElementById('appLogSelect');
	if (!sel.value) { 
		alert('Please select a log file first.');
		return; 
	}
	
	// Create download link for the selected log file
	const a = document.createElement('a');
	a.href = `logs/${sel.value}`;
	a.download = sel.value;
	document.body.appendChild(a);
	a.click();
	document.body.removeChild(a);
}

function showLogStatistics() {
	const entries = window.__appLogEntries || [];
	if (entries.length === 0) {
		alert('No log data available. Please select a log file first.');
		return;
	}
	
	// Calculate statistics
	const stats = {
		total: entries.length,
		byLevel: {},
		byCategory: {},
		byAction: {},
		byStatus: {},
		timeRange: { start: null, end: null },
		avgDuration: 0,
		errors: 0,
		warnings: 0
	};
	
	let totalDuration = 0;
	let durationCount = 0;
	
	entries.forEach(entry => {
		// Count by level
		const level = entry.level || 'UNKNOWN';
		stats.byLevel[level] = (stats.byLevel[level] || 0) + 1;
		
		// Count by category
		const category = entry.category || 'UNKNOWN';
		stats.byCategory[category] = (stats.byCategory[category] || 0) + 1;
		
		// Count by action
		const action = entry.action || 'UNKNOWN';
		stats.byAction[action] = (stats.byAction[action] || 0) + 1;
		
		// Count by status
		const status = entry.status || 'UNKNOWN';
		stats.byStatus[status] = (stats.byStatus[status] || 0) + 1;
		
		// Track time range
		if (entry.time) {
			const time = new Date(entry.time);
			if (!stats.timeRange.start || time < stats.timeRange.start) {
				stats.timeRange.start = time;
			}
			if (!stats.timeRange.end || time > stats.timeRange.end) {
				stats.timeRange.end = time;
			}
		}
		
		// Track duration
		if (entry.duration_ms) {
			totalDuration += parseFloat(entry.duration_ms);
			durationCount++;
		}
		
		// Count errors and warnings
		if (level === 'ERROR') stats.errors++;
		if (level === 'WARN') stats.warnings++;
	});
	
	if (durationCount > 0) {
		stats.avgDuration = Math.round(totalDuration / durationCount);
	}
	
	// Format time range
	const formatTime = (time) => time ? time.toLocaleString() : 'N/A';
	
	// Create statistics display
	let html = '<div style="background:#f0f0f0; padding:15px; border-radius:5px; margin:10px 0;">';
	html += '<h4>📊 Log Statistics</h4>';
	html += `<p><strong>Total Entries:</strong> ${stats.total}</p>`;
	html += `<p><strong>Time Range:</strong> ${formatTime(stats.timeRange.start)} to ${formatTime(stats.timeRange.end)}</p>`;
	html += `<p><strong>Errors:</strong> <span style="color:#b71c1c; font-weight:bold;">${stats.errors}</span> | <strong>Warnings:</strong> <span style="color:#e65100; font-weight:bold;">${stats.warnings}</span></p>`;
	html += `<p><strong>Average Duration:</strong> ${stats.avgDuration}ms</p>`;
	
	// Top levels
	html += '<h5>By Level:</h5><ul>';
	Object.entries(stats.byLevel).sort((a, b) => b[1] - a[1]).forEach(([level, count]) => {
		html += `<li>${level}: ${count}</li>`;
	});
	html += '</ul>';
	
	// Top categories
	html += '<h5>By Category:</h5><ul>';
	Object.entries(stats.byCategory).sort((a, b) => b[1] - a[1]).slice(0, 5).forEach(([cat, count]) => {
		html += `<li>${cat}: ${count}</li>`;
	});
	html += '</ul>';
	
	// Top actions
	html += '<h5>By Action:</h5><ul>';
	Object.entries(stats.byAction).sort((a, b) => b[1] - a[1]).slice(0, 5).forEach(([action, count]) => {
		html += `<li>${action}: ${count}</li>`;
	});
	html += '</ul>';
	
	html += '</div>';
	
	// Show in a modal-like display
	const statsDiv = document.createElement('div');
	statsDiv.innerHTML = html;
	statsDiv.style.cssText = 'position:fixed; top:50%; left:50%; transform:translate(-50%,-50%); background:white; border:2px solid #333; border-radius:10px; padding:20px; max-width:600px; max-height:80vh; overflow-y:auto; z-index:1000; box-shadow:0 0 20px rgba(0,0,0,0.5);';
	
	// Add close button
	const closeBtn = document.createElement('button');
	closeBtn.textContent = 'Close';
	closeBtn.className = 'btn';
	closeBtn.style.cssText = 'position:absolute; top:10px; right:10px;';
	closeBtn.onclick = () => document.body.removeChild(statsDiv);
	statsDiv.appendChild(closeBtn);
	
	document.body.appendChild(statsDiv);
}

// Auto-refresh functionality
let autoRefreshInterval = null;

function toggleAutoRefresh() {
	const btn = document.getElementById('autoRefreshBtn');
	if (autoRefreshInterval) {
		clearInterval(autoRefreshInterval);
		autoRefreshInterval = null;
		btn.textContent = 'Auto-Refresh Off';
		btn.style.background = '';
	} else {
		autoRefreshInterval = setInterval(() => {
			if (document.getElementById('appLogSelect').value) {
				viewSelectedAppLog();
			}
		}, 5000); // Refresh every 5 seconds
		btn.textContent = 'Auto-Refresh On (5s)';
		btn.style.background = '#4CAF50';
		btn.style.color = 'white';
	}
}

function clearAllFilters() {
	document.getElementById('appLogLevelFilter').value = '';
	document.getElementById('appLogCategoryFilter').value = '';
	document.getElementById('appLogSearch').value = '';
	applyAppLogFilters();
}

function escapeHtml(s){
	return s==null ? '' : String(s)
		.replace(/&/g,'&amp;')
		.replace(/</g,'&lt;')
		.replace(/>/g,'&gt;')
		.replace(/"/g,'&quot;')
		.replace(/'/g,'&#39;');
}

function viewSelectedAppLog() {
	const sel = document.getElementById('appLogSelect');
	if (!sel.value) { return; }
	fetch('', { method: 'POST', body: new URLSearchParams({action: 'read_app_log', file: sel.value, max: 800}) })
	.then(res => res.json())
	.then(data => {
		if (data.status === 'success') {
			// Raw
			document.getElementById('appLogContent').textContent = data.lines.join('\n');
			// Parse lines to objects
			let entries = [];
			for (const line of data.lines) {
				try {
					const rec = JSON.parse(line);
					entries.push({
						time: rec.timestamp || '',
						level: rec.level || '',
						category: rec.category || '',
						action: rec.action || '',
						user_id: (rec.context && rec.context.user_id) || '',
						ip: (rec.context && rec.context.ip) || '',
						method: (rec.context && rec.context.method) || '',
						uri: (rec.context && rec.context.uri) || '',
						status: (rec.event && (rec.event.http_status || rec.event.status)) || '',
						duration_ms: (rec.event && rec.event.duration_ms) || '',
						context: rec.context || {},
						event: rec.event || {},
						_raw: rec
					});
				} catch (_) { /* ignore non-JSON lines */ }
			}
			window.__appLogEntries = entries;
			applyAppLogFilters();
			applyAppLogViewMode();
		}
	});
}

function renderAppLogFormatted(rows){
	if (!rows || rows.length === 0) {
		document.getElementById('appLogFormatted').innerHTML = 'No entries to display.';
		return;
	}
	let html = '<table><thead><tr>'+
		'<th>Time</th><th>Level</th><th>Category</th><th>Action</th><th>User / IP</th><th>Method / URI</th><th>Status / Duration</th><th>Details</th>'+
		'</tr></thead><tbody>';
	for (const e of rows) {
		const levelClass = 'level-'+escapeHtml(e.level || '');
		html += '<tr>'+
			`<td class="small">${escapeHtml(e.time)}</td>`+
			`<td class="${levelClass}">${escapeHtml(e.level)}</td>`+
			`<td>${escapeHtml(e.category)}</td>`+
			`<td><span class="badge">${escapeHtml(e.action)}</span></td>`+
			`<td class="small">${escapeHtml(e.user_id)}<br>${escapeHtml(e.ip)}</td>`+
			`<td class="small">${escapeHtml(e.method)}<br>${escapeHtml(e.uri)}</td>`+
			`<td class="small">${escapeHtml(e.status)}<br>${escapeHtml(e.duration_ms? e.duration_ms+' ms' : '')}</td>`+
			`<td><details><summary>View</summary><pre class="mono">${escapeHtml(JSON.stringify({context:e.context,event:e.event}, null, 2))}</pre></details></td>`+
			'</tr>';
	}
	html += '</tbody></table>';
	document.getElementById('appLogFormatted').innerHTML = html;
}

function applyAppLogFilters(){
	let rows = (window.__appLogEntries||[]).slice();
	const level = document.getElementById('appLogLevelFilter').value.trim();
	const cat = document.getElementById('appLogCategoryFilter').value.trim().toLowerCase();
	const q = document.getElementById('appLogSearch').value.trim().toLowerCase();
	if (level) rows = rows.filter(r => (r.level||'') === level);
	if (cat) rows = rows.filter(r => (r.category||'').toLowerCase().includes(cat));
	if (q) rows = rows.filter(r => {
		const hay = [r.action, r.category, r.uri, r.ip, JSON.stringify(r.context), JSON.stringify(r.event)].join(' ').toLowerCase();
		return hay.includes(q);
	});
	// Show newest first
	rows.sort((a,b) => (a.time > b.time ? -1 : 1));
	renderAppLogFormatted(rows);
}

function applyAppLogViewMode(){
	const mode = document.querySelector('input[name="appLogViewMode"]:checked')?.value || 'formatted';
	document.getElementById('appLogFormatted').style.display = (mode === 'formatted') ? '' : 'none';
	document.getElementById('appLogContent').style.display = (mode === 'raw') ? '' : 'none';
}

document.addEventListener('change', function(e){
	if (e.target && e.target.name === 'appLogViewMode') {
		applyAppLogViewMode();
	}
});

// CRUD functions
function addIP() { let ip=document.getElementById('ipInput').value; fetch('', {method:'POST', body:new URLSearchParams({action:'add_ip', ip_address:ip})}).then(()=>{document.getElementById('ipInput').value='';loadData();}); }
function deleteIP(ip) { fetch('', {method:'POST', body:new URLSearchParams({action:'delete_ip', ip:ip})}).then(()=>loadData()); }
function clearLogs() { fetch('', {method:'POST', body:new URLSearchParams({action:'clear_logs'})}).then(()=>loadData()); }
function clearVisitorLogs() { fetch('', {method:'POST', body:new URLSearchParams({action:'clear_visitor_logs'})}).then(()=>loadData()); }
function deleteVisitorLog(line) { fetch('', {method:'POST', body:new URLSearchParams({action:'delete_visitor_log', line:line})}).then(()=>loadData()); }

// Intruder functions
function deleteIntruderImage(file) { fetch('', {method:'POST', body:new URLSearchParams({action:'delete_intruder_image', file:file})}).then(()=>loadData()); }
function clearIntruderImages() { fetch('', {method:'POST', body:new URLSearchParams({action:'clear_intruder_images'})}).then(()=>loadData()); }
function clearIntruderLogs() { fetch('', {method:'POST', body:new URLSearchParams({action:'clear_intruder_logs'})}).then(()=>loadData()); }
function deleteIntruderLog(line) { fetch('', {method:'POST', body:new URLSearchParams({action:'delete_intruder_log', line:line})}).then(()=>loadData()); }

// Firewall logs
function clearFirewallLogs() { fetch('', {method:'POST', body:new URLSearchParams({action:'clear_firewall_logs'})}).then(()=>loadData()); }
function deleteFirewallLog(line) { fetch('', {method:'POST', body:new URLSearchParams({action:'delete_firewall_log', line:line})}).then(()=>loadData()); }

// Rate limits
function clearRateLimits() { fetch('', {method:'POST', body:new URLSearchParams({action:'clear_rate_limits'})}).then(()=>loadData()); }
function deleteRateLimit(line) { fetch('', {method:'POST', body:new URLSearchParams({action:'delete_rate_limit', line:line})}).then(()=>loadData()); }

// Offenses
function clearOffenses() { fetch('', {method:'POST', body:new URLSearchParams({action:'clear_offenses'})}).then(()=>loadData()); }
function deleteOffense(line) { fetch('', {method:'POST', body:new URLSearchParams({action:'delete_offense', line:line})}).then(()=>loadData()); }

// Bulk operations
function clearAllLogs() {
	if (confirm('Are you absolutely sure you want to clear ALL log files, visitor logs, intruder logs, firewall logs, rate limits, offenses, and intruder images? This action cannot be undone.')) {
		fetch('', { method: 'POST', body: new URLSearchParams({action: 'clear_all_logs'}) })
		.then(res => res.json())
		.then(data => {
			if (data.status === 'success') {
				alert('All logs and images cleared successfully.');
				loadData(); // Reload data to reflect cleared files
			} else {
				alert('Error clearing all logs and images.');
			}
		});
	}
}

// Search functionality for logs
function searchLogs() {
	const searchInput = document.getElementById('logSearch').value.trim();
	const logEntries = document.getElementById('logs').querySelectorAll('.log-entry');
	const template = document.getElementById('logEntryTemplate');

	logEntries.forEach(entry => {
		const time = entry.querySelector('.time').textContent;
		const level = entry.querySelector('.level').textContent;
		const category = entry.querySelector('.category').textContent;
		const action = entry.querySelector('.action').textContent;
		const user = entry.querySelector('.user').textContent;
		const ip = entry.querySelector('.ip').textContent;
		const method = entry.querySelector('.method').textContent;
		const uri = entry.querySelector('.uri').textContent;
		const status = entry.querySelector('.status').textContent;
		const duration = entry.querySelector('.duration').textContent;
		const context = entry.querySelector('.context').textContent;
		const event = entry.querySelector('.event').textContent;

		const matches = [
			time.toLowerCase().includes(searchInput),
			level.toLowerCase().includes(searchInput),
			category.toLowerCase().includes(searchInput),
			action.toLowerCase().includes(searchInput),
			user.toLowerCase().includes(searchInput),
			ip.toLowerCase().includes(searchInput),
			method.toLowerCase().includes(searchInput),
			uri.toLowerCase().includes(searchInput),
			status.toLowerCase().includes(searchInput),
			duration.toLowerCase().includes(searchInput),
			context.toLowerCase().includes(searchInput),
			event.toLowerCase().includes(searchInput)
		];

		if (matches.some(match => match)) {
			entry.style.display = ''; // Show matching entries
		} else {
			entry.style.display = 'none'; // Hide non-matching entries
		}
	});
}

loadData();
refreshAppLogFiles();
setInterval(loadData, 2000);
</script>
</body>
</html>
