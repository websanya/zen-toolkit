<?php
/**
 * Same-origin CSP violation report endpoint for zen-toolkit.
 *
 * Deploy this file outside the web root (for example
 * /usr/local/lib/site-browser-policy/csp-report.php) and route the path
 * /__csp_report to it through the fastcgi location in
 * examples/nginx/snippets/zen-csp-report.conf. The report-uri in the policy
 * template points at that path, so violation reports never leave the origin.
 *
 * Zero dependencies: no WordPress, no Composer, no framework. The helpers
 * below are pure functions, so tests/csp-report.php can require this file and
 * exercise them without an HTTP run, headers, or an exit().
 *
 * The runtime block at the bottom fires only when this file is the entry
 * script (SCRIPT_FILENAME resolves to this file), so a plain require from a
 * test defines the helpers and returns quietly.
 *
 * A stored row keeps five fields only: time, host, path, directive, blocked
 * origin. No script-sample, no query, no fragment, no userinfo, no cookies,
 * no IP address, no request headers.
 *
 * @package zen-toolkit
 * @license GPL-2.0-or-later
 */

/**
 * Reduce a blocked-uri to something safe to store.
 *
 * Pseudo-sources pass through untouched. An http or https URL keeps scheme,
 * lowercase host and optional port only: userinfo, path, query and fragment
 * are dropped. Everything else collapses to "other".
 */
function zen_csp_report_origin( string $url ): string {
	if ( in_array( $url, array( 'inline', 'eval', 'wasm-eval', 'self', 'data', 'blob' ), true ) ) {
		return $url;
	}
	$parts = parse_url( $url );
	if ( ! is_array( $parts ) ) {
		return 'other';
	}
	$scheme = strtolower( $parts['scheme'] ?? '' );
	if ( 'http' !== $scheme && 'https' !== $scheme ) {
		return 'other';
	}
	$host = $parts['host'] ?? '';
	if ( '' === $host ) {
		return 'other';
	}
	$origin = $scheme . '://' . strtolower( $host );
	$port   = $parts['port'] ?? null;
	if ( null !== $port && (int) $port >= 1 && (int) $port <= 65535 ) {
		$origin .= ':' . (int) $port;
	}
	return $origin;
}

/**
 * Normalize an HTTP Host header value for strict comparison.
 *
 * Lowercases, trims whitespace, and strips a valid trailing :port. IPv6
 * literals arrive bracketed, so a colon inside the brackets is never a port
 * separator: "[::1]:8443" normalizes to "[::1]".
 */
function zen_csp_report_normalize_host( string $host ): string {
	$host = strtolower( trim( $host ) );
	if ( '' === $host ) {
		return '';
	}
	$colon = strrpos( $host, ':' );
	if ( false === $colon ) {
		return $host;
	}
	// A colon inside IPv6 brackets never starts a port.
	$close = strrpos( $host, ']' );
	if ( false !== $close && $colon < $close ) {
		return $host;
	}
	$port = substr( $host, $colon + 1 );
	if ( preg_match( '/^\d{1,5}$/', $port ) && (int) $port >= 1 && (int) $port <= 65535 ) {
		$host = substr( $host, 0, $colon );
	}
	return $host;
}

/**
 * Turn one CSP report into the smallest row worth storing.
 *
 * Requires document-uri, blocked-uri and effective-directive to be strings of
 * at most 8192 bytes. The document must be same-origin with $host: strict,
 * lowercased, port-insensitive comparison. Returns null when anything is off;
 * the HTTP handler answers 400 in that case.
 *
 * The row keeps: gmdate('c') time, normalized host, path (default "/", at
 * most 512 bytes, no control characters), the directive name, and the
 * blocked origin. script-sample, query, fragment, userinfo, cookies, IP
 * addresses and headers are never kept.
 */
function zen_csp_report_row( array $report, string $host ): ?array {
	foreach ( array( 'document-uri', 'blocked-uri', 'effective-directive' ) as $field ) {
		if ( ! isset( $report[ $field ] ) || ! is_string( $report[ $field ] ) || strlen( $report[ $field ] ) > 8192 ) {
			return null;
		}
	}
	if ( preg_match( '/[\x00-\x1f\x7f]/', $report['document-uri'] ) === 1 ) {
		return null;
	}
	$document = parse_url( $report['document-uri'] );
	if ( ! is_array( $document ) ) {
		return null;
	}
	$scheme = strtolower( $document['scheme'] ?? '' );
	if ( 'http' !== $scheme && 'https' !== $scheme ) {
		return null;
	}
	$normalized = zen_csp_report_normalize_host( $host );
	$doc_host   = strtolower( $document['host'] ?? '' );
	if ( '' === $normalized || '' === $doc_host || $doc_host !== $normalized ) {
		return null;
	}
	$directive = $report['effective-directive'];
	if ( preg_match( '/^[a-z][a-z-]{1,48}$/D', $directive ) !== 1 ) {
		return null;
	}
	$path = $document['path'] ?? '/';
	if ( '' === $path ) {
		$path = '/';
	}
	if ( strlen( $path ) > 512 || preg_match( '/[\x00-\x20\x7f]/', $path ) === 1 ) {
		return null;
	}
	return array(
		'time'      => gmdate( 'c' ),
		'host'      => $normalized,
		'path'      => $path,
		'directive' => $directive,
		'blocked'   => zen_csp_report_origin( $report['blocked-uri'] ),
	);
}

/**
 * Sanity assertions for the helpers above.
 *
 * Run directly from the CLI (php csp-report.php) the exit code is the test
 * result: 0 when everything holds, 1 otherwise.
 */
function zen_csp_report_self_test(): bool {
	$checks = array();

	// Pseudo-sources survive verbatim, including the bare "data" keyword.
	foreach ( array( 'inline', 'eval', 'wasm-eval', 'self', 'data', 'blob' ) as $pseudo ) {
		$checks[] = zen_csp_report_origin( $pseudo ) === $pseudo;
	}

	// A data: URI carrying a payload is not the bare keyword and becomes other.
	$checks[] = zen_csp_report_origin( 'data:text/html;base64,PHNjcmlwdD4=' ) === 'other';
	$checks[] = zen_csp_report_origin( 'javascript:alert(1)' ) === 'other';
	$checks[] = zen_csp_report_origin( 'about:blank' ) === 'other';

	// Origin keeps scheme, lowercase host and a non-default port, and drops
	// path, query, fragment and userinfo.
	$checks[] = zen_csp_report_origin( 'https://CDN.Example.ORG:8443/app.js?secret=1#frag' ) === 'https://cdn.example.org:8443';
	$checks[] = zen_csp_report_origin( 'http://user:pass@example.org/x' ) === 'http://example.org';

	// Host normalization: trim, lowercase, strip a valid trailing port.
	$checks[] = zen_csp_report_normalize_host( ' Example.ORG:443 ' ) === 'example.org';
	$checks[] = zen_csp_report_normalize_host( '[::1]:8443' ) === '[::1]';
	$checks[] = zen_csp_report_normalize_host( 'example.org' ) === 'example.org';

	// A row from a matching host keeps host, path, directive and blocked origin.
	$report = array(
		'document-uri'        => 'https://example.org/post/?p=3#top',
		'blocked-uri'         => 'https://cdn.example.org:8443/app.js?secret=1',
		'effective-directive' => 'script-src',
		'script-sample'       => 'leaked sample',
	);
	$row    = zen_csp_report_row( $report, 'example.org' );
	$checks[] = is_array( $row );
	if ( is_array( $row ) ) {
		$checks[] = $row['host'] === 'example.org';
		$checks[] = $row['path'] === '/post/';
		$checks[] = $row['directive'] === 'script-src';
		$checks[] = $row['blocked'] === 'https://cdn.example.org:8443';
		$encoded  = (string) json_encode( $row );
		$checks[] = strpos( $encoded, 'leaked' ) === false;
		$checks[] = strpos( $encoded, 'p=3' ) === false;
		$checks[] = strpos( $encoded, 'top' ) === false;
	}

	// HTTP_HOST may carry a port; only the same origin matches.
	$checks[] = zen_csp_report_row( $report, 'example.org:443' ) !== null;
	$checks[] = zen_csp_report_row( $report, 'other.org' ) === null;
	$checks[] = zen_csp_report_row( $report, 'sub.example.org' ) === null;
	$checks[] = zen_csp_report_row( $report, '' ) === null;

	// Non-string, missing and oversized fields are rejected.
	$bad                = $report;
	$bad['blocked-uri'] = 12345;
	$checks[]           = zen_csp_report_row( $bad, 'example.org' ) === null;
	$bad                = $report;
	$bad['effective-directive'] = null;
	$checks[]                   = zen_csp_report_row( $bad, 'example.org' ) === null;
	$bad                        = $report;
	unset( $bad['blocked-uri'] );
	$checks[]            = zen_csp_report_row( $bad, 'example.org' ) === null;
	$bad                 = $report;
	$bad['document-uri'] = 'https://example.org/' . str_repeat( 'a', 8193 );
	$checks[]            = zen_csp_report_row( $bad, 'example.org' ) === null;

	// Control characters and overlong paths are rejected.
	$bad                 = $report;
	$bad['document-uri'] = 'https://example.org/post/a' . chr( 1 ) . 'b';
	$checks[]            = zen_csp_report_row( $bad, 'example.org' ) === null;
	$bad                 = $report;
	$bad['document-uri'] = 'https://example.org/' . str_repeat( 'a', 513 );
	$checks[]            = zen_csp_report_row( $bad, 'example.org' ) === null;

	// Malformed directive names are rejected.
	foreach ( array( 'Script-src', 'script_src', '', 'x' ) as $directive ) {
		$bad                        = $report;
		$bad['effective-directive'] = $directive;
		$checks[]                   = zen_csp_report_row( $bad, 'example.org' ) === null;
	}

	// Only http and https document-uri schemes pass.
	$bad                 = $report;
	$bad['document-uri'] = 'data:text/html,<b>x</b>';
	$checks[]            = zen_csp_report_row( $bad, 'example.org' ) === null;
	$bad                 = $report;
	$bad['document-uri'] = 'javascript:alert(1)';
	$checks[]            = zen_csp_report_row( $bad, 'example.org' ) === null;

	foreach ( $checks as $ok ) {
		if ( true !== $ok ) {
			return false;
		}
	}
	return true;
}

/*
 * Runtime block. Fires only when this file is the entry script, so a require
 * from tests/csp-report.php defines the helpers and returns without sending
 * headers, reading the request body, or exiting.
 */
$zen_csp_script_file = $_SERVER['SCRIPT_FILENAME'] ?? '';
if ( ! is_string( $zen_csp_script_file ) || '' === $zen_csp_script_file || realpath( $zen_csp_script_file ) !== realpath( __FILE__ ) ) {
	return;
}

if ( PHP_SAPI === 'cli' ) {
	exit( zen_csp_report_self_test() ? 0 : 1 );
}

header( 'Cache-Control: no-store' );

$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( $_SERVER['REQUEST_METHOD'] ) : '';
if ( 'POST' !== $method ) {
	header( 'Allow: POST' );
	http_response_code( 405 );
	exit;
}

// Read at most 16385 bytes so an oversized body is detectable, then refuse.
$handle = fopen( 'php://input', 'rb' );
$raw    = false;
if ( false !== $handle ) {
	$raw = stream_get_contents( $handle, 16385 );
	fclose( $handle );
}
if ( false === $raw || strlen( $raw ) > 16384 ) {
	http_response_code( 413 );
	exit;
}

$payload = json_decode( $raw, true, 12 );
if ( ! is_array( $payload ) || ! isset( $payload['csp-report'] ) || ! is_array( $payload['csp-report'] ) ) {
	http_response_code( 400 );
	exit;
}

$row = zen_csp_report_row( $payload['csp-report'], (string) ( $_SERVER['HTTP_HOST'] ?? '' ) );
if ( null === $row ) {
	http_response_code( 400 );
	exit;
}

$env     = getenv( 'ZEN_CSP_REPORT_LOG' );
$logPath = ( is_string( $env ) && $env !== '' ) ? $env : '/var/log/site-browser-policy/violations.jsonl';
$line    = json_encode( $row, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
if ( false === $line || false === file_put_contents( $logPath, $line . "\n", FILE_APPEND | LOCK_EX ) ) {
	http_response_code( 503 );
	exit;
}

http_response_code( 204 );
