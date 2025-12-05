<?php

// Simple application-wide logging utility (JSON lines)
// Creates logs/app-YYYY-MM-DD.log and logs each request and event with context

if (!function_exists('app_log_request_start')) {
	/**
	 * Initialize logging directory and return current daily log file path
	 */
	function app_log_get_file_path(): string {
		$logsDir = __DIR__ . DIRECTORY_SEPARATOR . 'logs';
		if (!is_dir($logsDir)) {
			@mkdir($logsDir, 0775, true);
		}
		$filename = 'app-' . date('Y-m-d') . '.log';
		return $logsDir . DIRECTORY_SEPARATOR . $filename;
	}

	/**
	 * Build standard request context
	 */
	function app_log_build_context(array $extra = []): array {
		$context = [
			'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
			'method' => $_SERVER['REQUEST_METHOD'] ?? null,
			'uri' => $_SERVER['REQUEST_URI'] ?? null,
			'referer' => $_SERVER['HTTP_REFERER'] ?? null,
			'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
			'session_id' => session_id() ?: null,
			'user_id' => $_SESSION['user'] ?? null,
			'php_sapi' => PHP_SAPI,
		];
		return array_filter(array_merge($context, $extra), function ($v) { return $v !== null; });
	}

	/**
	 * Internal writer with file lock
	 */
	function app_log_write_line(array $record): void {
		$record['timestamp'] = date('c');
		$line = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
		$file = app_log_get_file_path();
		$fh = @fopen($file, 'ab');
		if ($fh) {
			@flock($fh, LOCK_EX);
			@fwrite($fh, $line);
			@flock($fh, LOCK_UN);
			@fclose($fh);
		}
	}

	/**
	 * Public event logger
	 */
	function app_log_event(string $category, string $action, array $data = [], string $level = 'INFO', array $contextExtra = []): void {
		$record = [
			'level' => strtoupper($level),
			'category' => $category,
			'action' => $action,
			'context' => app_log_build_context($contextExtra),
			'event' => $data,
		];
		app_log_write_line($record);
	}

	/**
	 * Exception helper
	 */
	function app_log_exception(Throwable $e, string $category = 'exception', string $action = 'throw', array $extra = []): void {
		$data = [
			'message' => $e->getMessage(),
			'code' => $e->getCode(),
			'file' => $e->getFile(),
			'line' => $e->getLine(),
			'trace' => explode("\n", $e->getTraceAsString()),
		];
		app_log_event($category, $action, array_merge($data, $extra), 'ERROR');
	}

	/**
	 * Request lifecycle logging
	 */
	function app_log_request_start(string $page = null, array $extra = []): void {
		$GLOBALS['APP_LOG_REQ'] = [
			'id' => bin2hex(random_bytes(8)),
			'start' => microtime(true),
			'page' => $page,
		];
		app_log_event('request', 'start', ['page' => $page] + $extra, 'INFO', ['request_id' => $GLOBALS['APP_LOG_REQ']['id']]);
		// Ensure we log at shutdown as well
		register_shutdown_function(function () {
			app_log_request_end();
		});
	}

	function app_log_request_end(string $status = 'success', array $extra = []): void {
		$req = $GLOBALS['APP_LOG_REQ'] ?? null;
		$durationMs = null;
		if ($req && isset($req['start'])) {
			$durationMs = (int) round((microtime(true) - $req['start']) * 1000);
		}
		$payload = [
			'page' => $req['page'] ?? null,
			'http_status' => function_exists('http_response_code') ? http_response_code() : null,
			'duration_ms' => $durationMs,
			'memory_peak' => memory_get_peak_usage(true),
			'status' => $status,
		];
		app_log_event('request', 'end', array_merge($payload, $extra), $status === 'success' ? 'INFO' : 'ERROR', ['request_id' => $req['id'] ?? null]);
	}
} 