<?php
// Standalone zero-dependency test for examples/csp-report.php, in the style of tests/unified-modules.php.
// Run: php tests/csp-report.php. Exits 0 with a short OK line on pass, exits 1 with a STDERR message on failure.
require dirname(__DIR__) . '/examples/csp-report.php';
function check($v, $name) { if (!$v) { fwrite(STDERR, "Failed: $name\n"); exit(1); } }
// Pseudo-sources pass through verbatim, the bare "data" keyword included.
foreach (array('inline', 'eval', 'wasm-eval', 'self', 'data', 'blob') as $p) { check(zen_csp_report_origin($p) === $p, "pseudo-source $p"); }
// A data: URI with a payload is not the bare keyword; javascript: and about: are other.
check(zen_csp_report_origin('data:text/html;base64,PHNjcmlwdD4=') === 'other', 'data payload -> other');
check(zen_csp_report_origin('javascript:alert(1)') === 'other', 'javascript -> other');
check(zen_csp_report_origin('about:blank') === 'other', 'about:blank -> other');
// Origin keeps scheme, lowercase host and a non-default port; query, fragment, userinfo and path never survive.
check(zen_csp_report_origin('https://CDN.Example.ORG:8443/app.js?secret=1#frag') === 'https://cdn.example.org:8443', 'origin lowercases host and keeps port');
check(zen_csp_report_origin('http://user:pass@example.org/x') === 'http://example.org', 'origin drops userinfo and path');
// Host normalization: trim, lowercase, strip a valid trailing port, IPv6 bracket safe.
check(zen_csp_report_normalize_host(' Example.ORG:443 ') === 'example.org', 'normalize trims, lowercases, strips port');
check(zen_csp_report_normalize_host('[::1]:8443') === '[::1]', 'normalize keeps IPv6 brackets');
check(zen_csp_report_normalize_host('example.org') === 'example.org', 'normalize bare host');
// A valid report from the matching host becomes a five-field row.
$report = array(
	'document-uri' => 'https://example.org/post/?p=3#top',
	'blocked-uri' => 'https://cdn.example.org:8443/app.js?secret=1',
	'effective-directive' => 'script-src',
	'script-sample' => 'leaked sample',
);
$row = zen_csp_report_row($report, 'example.org');
check(is_array($row), 'valid row accepted');
check($row['host'] === 'example.org', 'row host');
check($row['path'] === '/post/', 'row path');
check($row['directive'] === 'script-src', 'row directive');
check($row['blocked'] === 'https://cdn.example.org:8443', 'row blocked origin keeps port');
$flat = (string) json_encode($row);
check(strpos($flat, 'leaked') === false, 'script-sample never stored');
check(strpos($flat, 'p=3') === false, 'query never stored');
check(strpos($flat, 'top') === false, 'fragment never stored');
// HTTP_HOST may carry a port; the comparison is strict per origin.
check(zen_csp_report_row($report, 'example.org:443') !== null, 'host with port matches');
check(zen_csp_report_row($report, 'other.org') === null, 'foreign host rejected');
check(zen_csp_report_row($report, 'sub.example.org') === null, 'subdomain mismatch rejected');
check(zen_csp_report_row($report, '') === null, 'empty host rejected');
// Field validation: strings only, at most 8192 bytes, present.
$bad = $report; $bad['blocked-uri'] = 12345; check(zen_csp_report_row($bad, 'example.org') === null, 'non-string field rejected');
$bad = $report; $bad['effective-directive'] = null; check(zen_csp_report_row($bad, 'example.org') === null, 'null directive rejected');
$bad = $report; unset($bad['blocked-uri']); check(zen_csp_report_row($bad, 'example.org') === null, 'missing field rejected');
$bad = $report; $bad['document-uri'] = 'https://example.org/' . str_repeat('a', 8193); check(zen_csp_report_row($bad, 'example.org') === null, 'oversized field rejected');
// Path rules: no control characters, at most 512 bytes.
$bad = $report; $bad['document-uri'] = 'https://example.org/post/a' . chr(1) . 'b'; check(zen_csp_report_row($bad, 'example.org') === null, 'control char in path rejected');
$bad = $report; $bad['document-uri'] = 'https://example.org/' . str_repeat('a', 513); check(zen_csp_report_row($bad, 'example.org') === null, '513-byte path rejected');
// Directive names: lowercase letters and hyphens, two to forty-nine characters.
foreach (array('Script-src', 'script_src', '', 'x') as $d) { $bad = $report; $bad['effective-directive'] = $d; check(zen_csp_report_row($bad, 'example.org') === null, "directive '$d' rejected"); }
// Only http and https document-uri schemes pass.
$bad = $report; $bad['document-uri'] = 'data:text/html,<b>x</b>'; check(zen_csp_report_row($bad, 'example.org') === null, 'data scheme document rejected');
$bad = $report; $bad['document-uri'] = 'javascript:alert(1)'; check(zen_csp_report_row($bad, 'example.org') === null, 'javascript document rejected');
// The bundled self-test must hold as well.
check(zen_csp_report_self_test() === true, 'self-test');
// HTTP integration: run the endpoint under php -S on a free loopback port.
// A report body over 10 KB (long original-policy) must be stored completely,
// and a body over the 16384 byte cap must be refused with 413.
function zen_test_http_post($port, $hostHeader, $path, $body) {
	$fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 2);
	if (!is_resource($fp)) {
		return 0;
	}
	$req = "POST $path HTTP/1.1\r\n"
		. "Host: $hostHeader\r\n"
		. "Content-Type: application/csp-report\r\n"
		. "Content-Length: " . strlen($body) . "\r\n"
		. "Connection: close\r\n\r\n"
		. $body;
	fwrite($fp, $req);
	$status = (int) substr((string) fgets($fp), 9, 3);
	stream_get_contents($fp);
	fclose($fp);
	return $status;
}
$examplesDir = dirname(__DIR__) . '/examples';
$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
check(is_resource($listener), 'free port listener');
$addr = (string) stream_socket_get_name($listener, false);
fclose($listener);
$port = (int) substr($addr, strrpos($addr, ':') + 1);
check($port > 0, 'free port number');
$logFile = tempnam(sys_get_temp_dir(), 'zen-csp-log-');
check(is_string($logFile), 'temp log file');
$env = array('ZEN_CSP_REPORT_LOG' => $logFile) + (array) getenv();
$proc = proc_open(
	array(PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $examplesDir),
	array(0 => array('pipe', 'r'), 1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')),
	$pipes,
	null,
	$env
);
check(is_resource($proc), 'php -S process');
try {
	$ready = false;
	for ($i = 0; $i < 100; $i++) {
		$probe = @fsockopen('127.0.0.1', $port, $probeErrno, $probeErrstr, 0.1);
		if (is_resource($probe)) {
			fclose($probe);
			$ready = true;
			break;
		}
		usleep(20000);
	}
	check($ready, 'php -S answers on the free port');
	$policy = str_repeat("font-src 'self'; ", 700);
	$bigReport = array('csp-report' => array(
		'document-uri' => 'https://example.org/post/?p=3#top',
		'blocked-uri' => 'https://cdn.example.org:8443/app.js?secret=leaked-token',
		'effective-directive' => 'script-src',
		'script-sample' => 'leaked-script-sample',
		'original-policy' => $policy,
	));
	$bigBody = (string) json_encode($bigReport);
	check(strlen($bigBody) > 10240, 'report body over 10 KB');
	check(strlen($bigBody) <= 16384, 'report body within the endpoint cap');
	check(zen_test_http_post($port, 'example.org', '/csp-report.php', $bigBody) === 204, 'valid report answered 204');
	$rawLog = (string) file_get_contents($logFile);
	$lines = array();
	foreach (explode("\n", $rawLog) as $line) {
		if (trim($line) !== '') {
			$lines[] = $line;
		}
	}
	check(count($lines) === 1, 'exactly one stored row');
	$stored = json_decode($lines[0], true);
	check(is_array($stored), 'stored row is valid JSON');
	$storedKeys = array_keys($stored);
	sort($storedKeys);
	check($storedKeys === array('blocked', 'directive', 'host', 'path', 'time'), 'stored row keeps exactly five fields');
	check($stored['host'] === 'example.org', 'stored host');
	check($stored['path'] === '/post/', 'stored path');
	check($stored['blocked'] === 'https://cdn.example.org:8443', 'stored blocked origin keeps port');
	check(strpos($rawLog, 'secret') === false, 'no secret in the log');
	check(strpos($rawLog, 'script-sample') === false, 'no script-sample in the log');
	check(strpos($rawLog, 'leaked') === false, 'no leaked marker in the log');
	check(strpos($rawLog, '?') === false, 'no query in the log');
	$oversized = (string) json_encode(array('csp-report' => array(
		'document-uri' => 'https://example.org/',
		'blocked-uri' => 'https://cdn.example.org/',
		'effective-directive' => 'script-src',
		'original-policy' => str_repeat('a', 17000),
	)));
	check(strlen($oversized) > 16384, 'oversized body over the cap');
	check(zen_test_http_post($port, 'example.org', '/csp-report.php', $oversized) === 413, 'oversized body answered 413');
	$rawLog = (string) file_get_contents($logFile);
	check(substr_count($rawLog, "\n") === 1, 'the 413 request stored nothing');
} finally {
	if (is_resource($proc)) {
		proc_terminate($proc);
		proc_close($proc);
	}
	if (is_string($logFile) && file_exists($logFile)) {
		unlink($logFile);
	}
}
echo "OK\n";
