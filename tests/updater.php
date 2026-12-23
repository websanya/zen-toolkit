<?php
define('ABSPATH', '/');
define('ZEN_FILE', '/tmp/zen-toolkit/zen-toolkit.php');
define('ZEN_SLUG', 'zen-toolkit');
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);

$GLOBALS['test_state'] = array(
	'transients'              => array(),
	'site_transients'         => array(),
	'deleted_site_transients' => array(),
	'http_response'           => array('code' => 200, 'body' => '{}'),
	'http_calls'              => array(),
	'download_result'         => null,
	'download_calls'          => 0,
	'is_admin'                => false,
	'actions'                 => array(),
	'filters'                 => array(),
);

class WP_Error {
	public $code;
	public $message;
	public function __construct($code = '', $message = '') { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

function add_action($hook, $cb, $prio = 10, $args = 1) {
	$GLOBALS['test_state']['actions'][$hook] = array('cb' => $cb, 'prio' => $prio, 'args' => $args);
}
function add_filter($hook, $cb, $prio = 10, $args = 1) {
	$GLOBALS['test_state']['filters'][$hook] = array('cb' => $cb, 'prio' => $prio, 'args' => $args);
}
function plugin_basename($file) { return 'zen-toolkit/zen-toolkit.php'; }
function is_admin() { return $GLOBALS['test_state']['is_admin']; }
function is_wp_error($thing) { return $thing instanceof WP_Error; }

function get_transient($key) { return $GLOBALS['test_state']['transients'][$key] ?? false; }
function set_transient($key, $value, $ttl) { $GLOBALS['test_state']['transients'][$key] = $value; return true; }
function delete_transient($key) { unset($GLOBALS['test_state']['transients'][$key]); return true; }

function get_site_transient($key) { return $GLOBALS['test_state']['site_transients'][$key] ?? false; }
function set_site_transient($key, $value, $ttl = 0) { $GLOBALS['test_state']['site_transients'][$key] = $value; return true; }
function delete_site_transient($key) {
	$GLOBALS['test_state']['deleted_site_transients'][] = $key;
	unset($GLOBALS['test_state']['site_transients'][$key]);
	return true;
}

function wp_safe_remote_get($url, $args = array()) {
	$GLOBALS['test_state']['http_calls'][] = array('url' => $url, 'args' => $args);
	return $GLOBALS['test_state']['http_response'];
}
function wp_remote_retrieve_response_code($response) { return is_wp_error($response) ? '' : ($response['code'] ?? ''); }
function wp_remote_retrieve_body($response) { return is_wp_error($response) ? '' : ($response['body'] ?? ''); }

function download_url($url, $args = array()) {
	$GLOBALS['test_state']['download_calls']++;
	return $GLOBALS['test_state']['download_result'];
}
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }

$_GET = array();

require dirname(__DIR__) . '/includes/zen-updater.php';

function check($cond, $name) { if (!$cond) { fwrite(STDERR, "Failed: $name\n"); exit(1); } }

function reset_state() {
	$GLOBALS['test_state']['transients'] = array();
	$GLOBALS['test_state']['site_transients'] = array();
	$GLOBALS['test_state']['deleted_site_transients'] = array();
	$GLOBALS['test_state']['http_response'] = array('code' => 200, 'body' => '{}');
	$GLOBALS['test_state']['http_calls'] = array();
	$GLOBALS['test_state']['download_result'] = null;
	$GLOBALS['test_state']['download_calls'] = 0;
	$GLOBALS['test_state']['is_admin'] = false;
	$_GET = array();
}

function prime_manifest($manifest) {
	$GLOBALS['test_state']['http_response'] = array('code' => 200, 'body' => json_encode($manifest));
}

function manifest_fixture($overrides = array()) {
	return array_merge(array(
		'version'      => '2.9.0',
		'package'      => 'https://github.com/websanya/zen-toolkit/releases/download/v2.9.0/zen-toolkit.zip',
		'sha256'       => str_repeat('a', 64),
		'url'          => 'https://github.com/websanya/zen-toolkit/releases/tag/v2.9.0',
		'requires'     => '6.0',
		'requires_php' => '8.0',
		'tested'       => '7.1',
		'changelog'    => 'Release notes',
	), $overrides);
}

$update = (object) array('sentinel' => true);
$our_file = 'zen-toolkit/zen-toolkit.php';

/* 0) зарегистрированные хуки */
$filters = $GLOBALS['test_state']['filters'];
$actions = $GLOBALS['test_state']['actions'];
check(($filters['update_plugins_github.com']['args'] ?? null) === 4, 'filter update_plugins_github.com args=4');
check(($filters['upgrader_pre_download']['args'] ?? null) === 4, 'filter upgrader_pre_download args=4');
check(($filters['plugins_api']['args'] ?? null) === 3, 'filter plugins_api args=3');
check(($actions['delete_site_transient_update_plugins']['cb'] ?? null) === 'zen_updater_clear_cache', 'action delete_site_transient_update_plugins cb');
check(($actions['upgrader_process_complete']['args'] ?? null) === 2, 'action upgrader_process_complete args=2');

/* 1) zen_updater_validate_manifest() */
$m = zen_updater_validate_manifest(manifest_fixture());
check(is_array($m), 'valid manifest is array');
check($m['version'] === '2.9.0', 'version normalized');
check($m['package'] === 'https://github.com/websanya/zen-toolkit/releases/download/v2.9.0/zen-toolkit.zip', 'package normalized');
check($m['sha256'] === str_repeat('a', 64), 'sha256 normalized');
check($m['url'] === 'https://github.com/websanya/zen-toolkit/releases/tag/v2.9.0', 'url normalized');
check($m['requires'] === '6.0' && $m['requires_php'] === '8.0' && $m['tested'] === '7.1', 'version fields');
check($m['changelog'] === 'Release notes', 'changelog');

foreach (array('2.9', 'v2.9.0', '2.9.0-rc.1', "2.9.0\n") as $bad) {
	check(zen_updater_validate_manifest(manifest_fixture(array('version' => $bad))) === null, 'bad version: ' . json_encode($bad));
}

$bad_packages = array(
	'https://example.test/zen-toolkit/releases/download/v2.9.0/zen-toolkit.zip',
	'https://github.com/websanya/zen-toolkit/releases/download/v2.9.0/zen-toolkit.tar.gz',
	'https://github.com/websanya/zen-toolkit/releases/download/v2.9.0/../zen-toolkit.zip',
	'https://github.com/websanya/zen-toolkit/releases/download/v2.9.0/zen-toolkit.zip?a=1',
	'https://github.com/websanya/zen-toolkit/releases/download/v2.9.0 /zen-toolkit.zip',
	'https://github.com/websanya/zen-toolkit/releases/download/v2.9.0/%2e%2e/zen-toolkit.zip',
	'https://github.com/websanya/zen-toolkit/releases/download/v2.8.0/zen-toolkit.zip',
);
foreach ($bad_packages as $bad) {
	check(zen_updater_validate_manifest(manifest_fixture(array('package' => $bad))) === null, 'bad package: ' . $bad);
}

check(zen_updater_validate_manifest(manifest_fixture(array('sha256' => str_repeat('A', 64)))) === null, 'uppercase sha256');
check(zen_updater_validate_manifest(manifest_fixture(array('sha256' => 'abc123'))) === null, 'short sha256');
check(zen_updater_validate_manifest(manifest_fixture(array('sha256' => str_repeat('a', 64) . "\n"))) === null, 'sha256 with trailing newline');

check(zen_updater_validate_manifest(manifest_fixture(array('url' => 'https://evil.test/x'))) === null, 'bad url');
check(zen_updater_validate_manifest(manifest_fixture(array('url' => "https://github.com/websanya/zen-toolkit/releases/tag/v2.9.0\n"))) === null, 'url with trailing newline');

$no_url = manifest_fixture();
unset($no_url['url']);
$m = zen_updater_validate_manifest($no_url);
check(is_array($m) && $m['url'] === 'https://github.com/websanya/zen-toolkit/releases/tag/v2.9.0', 'url fallback to release tag');

$long_cl = manifest_fixture(array('changelog' => str_repeat('Я', 4500)));
$m = zen_updater_validate_manifest($long_cl);
check(is_array($m), 'long changelog manifest valid');
check(mb_strlen($m['changelog'], 'UTF-8') === 4000, 'long changelog truncated to 4000 chars');
check(preg_match('//u', $m['changelog']) === 1, 'long changelog is valid utf-8');
check(esc_html($m['changelog']) !== '', 'long changelog escapes to non-empty string');

/* 2) zen_updater_fetch_manifest() / кэш / force-check / ошибки HTTP */
reset_state();
prime_manifest(manifest_fixture());
$m1 = zen_updater_fetch_manifest();
check(is_array($m1), 'fetch returns manifest');
check(count($GLOBALS['test_state']['http_calls']) === 1, 'fetch made one http call');
check($GLOBALS['test_state']['http_calls'][0]['url'] === ZEN_UPDATER_MANIFEST_URL, 'fetch used ZEN_UPDATER_MANIFEST_URL');
check(($GLOBALS['test_state']['http_calls'][0]['args']['limit_response_size'] ?? null) === 65536, 'limit_response_size 65536');
$m2 = zen_updater_fetch_manifest();
check(is_array($m2) && count($GLOBALS['test_state']['http_calls']) === 1, 'second fetch served from cache');

reset_state();
$GLOBALS['test_state']['http_response'] = array('code' => 500, 'body' => 'oops');
check(zen_updater_fetch_manifest() === null, 'http 500 returns null');
check(($GLOBALS['test_state']['transients'][ZEN_UPDATER_TRANSIENT] ?? null) === 'error', 'http 500 caches error');
check(zen_updater_fetch_manifest() === null, 'cached error returns null');
check(count($GLOBALS['test_state']['http_calls']) === 1, 'cached error does not hit http');

reset_state();
$GLOBALS['test_state']['http_response'] = array('code' => 200, 'body' => '{not-json');
check(zen_updater_fetch_manifest() === null, 'broken json returns null');
check(($GLOBALS['test_state']['transients'][ZEN_UPDATER_TRANSIENT] ?? null) === 'error', 'broken json caches error');
check(zen_updater_fetch_manifest() === null, 'cached broken json returns null');
check(count($GLOBALS['test_state']['http_calls']) === 1, 'broken json not re-fetched');

reset_state();
prime_manifest(manifest_fixture());
zen_updater_check($update, array('Version' => '2.8.3'), $our_file);
check(count($GLOBALS['test_state']['http_calls']) === 1, 'check fetched manifest once');
$GLOBALS['test_state']['is_admin'] = true;
$_GET['force-check'] = '1';
zen_updater_check($update, array('Version' => '2.8.3'), $our_file);
check(count($GLOBALS['test_state']['http_calls']) === 2, 'force-check bypasses cache');
unset($_GET['force-check']);

/* 3) zen_updater_check() */
reset_state();
check(zen_updater_check($update, array('Version' => '2.8.3'), 'other/other.php') === $update, 'foreign plugin passes through');

reset_state();
prime_manifest(manifest_fixture());
$res = zen_updater_check($update, array('Version' => '2.8.3'), $our_file);
check(is_array($res), 'new version returns array');
check($res['version'] === '2.9.0', 'new version field');
check($res['package'] === manifest_fixture()['package'], 'package field');
check($res['url'] === manifest_fixture()['url'], 'url field');
check($res['requires'] === '6.0' && $res['requires_php'] === '8.0' && $res['tested'] === '7.1', 'compat fields');

reset_state();
prime_manifest(manifest_fixture());
$res = zen_updater_check($update, array('Version' => '2.9.0'), $our_file);
check(is_array($res) && $res['version'] === '2.9.0', 'current version still returns array');

reset_state();
prime_manifest(manifest_fixture());
$res = zen_updater_check($update, array('Version' => '3.0.0'), $our_file);
check(is_array($res), 'newer installed version returns array');

reset_state();
prime_manifest(manifest_fixture(array('requires_php' => '99.0')));
check(is_array(zen_updater_check($update, array('Version' => '2.8.3'), $our_file)), 'high requires_php returns array');

reset_state();
prime_manifest(manifest_fixture(array('requires' => '99.0')));
$GLOBALS['wp_version'] = '7.1';
check(is_array(zen_updater_check($update, array('Version' => '2.8.3'), $our_file)), 'high requires returns array');
unset($GLOBALS['wp_version']);

reset_state();
$GLOBALS['test_state']['http_response'] = new WP_Error('http_request_failed', 'down');
check(zen_updater_check($update, array('Version' => '2.8.3'), $our_file) === $update, 'manifest unavailable passes through');

/* 4) zen_updater_verify_download() */
reset_state();
check(zen_updater_verify_download(false, 'https://example.test/zen-toolkit.zip', null, array()) === false, 'foreign package passes through');
check($GLOBALS['test_state']['download_calls'] === 0, 'foreign package: no download');

$old_manifest = manifest_fixture(array(
	'version' => '2.8.0',
	'package' => 'https://github.com/websanya/zen-toolkit/releases/download/v2.8.0/zen-toolkit.zip',
	'url'     => 'https://github.com/websanya/zen-toolkit/releases/tag/v2.8.0',
));
reset_state();
set_transient(ZEN_UPDATER_TRANSIENT, $old_manifest, HOUR_IN_SECONDS);
prime_manifest(manifest_fixture());
$r = zen_updater_verify_download(false, 'https://github.com/websanya/zen-toolkit/releases/download/v2.7.0/zen-toolkit.zip', null, array('plugin' => $our_file));
check($r instanceof WP_Error && $r->get_error_code() === 'zen_updater_package_mismatch', 'stale package mismatch error');
check(in_array('update_plugins', $GLOBALS['test_state']['deleted_site_transients'], true), 'stale package clears update_plugins');
check($GLOBALS['test_state']['download_calls'] === 0, 'stale package: no download');
check(count($GLOBALS['test_state']['http_calls']) === 1, 'stale package forces manifest re-request');

reset_state();
prime_manifest(manifest_fixture());
$GLOBALS['test_state']['download_result'] = new WP_Error('download_failed', 'boom');
$r = zen_updater_verify_download(false, manifest_fixture()['package'], null, array('plugin' => $our_file));
check($r instanceof WP_Error && $r->get_error_code() === 'download_failed', 'download WP_Error passed through');

$good_contents = 'good contents';
reset_state();
prime_manifest(manifest_fixture(array('sha256' => hash('sha256', $good_contents))));
$file = tempnam(sys_get_temp_dir(), 'zen_upd_test_');
try {
	file_put_contents($file, $good_contents);
	$GLOBALS['test_state']['download_result'] = $file;
	$r = zen_updater_verify_download(false, manifest_fixture()['package'], null, array('plugin' => $our_file));
	check($r === $file, 'verified download returns temp path');
	check($GLOBALS['test_state']['download_calls'] === 1, 'verified download called download_url once');
} finally {
	if (file_exists($file)) { unlink($file); }
}

reset_state();
prime_manifest(manifest_fixture(array('sha256' => hash('sha256', 'good contents'))));
$bad_file = tempnam(sys_get_temp_dir(), 'zen_upd_test_');
try {
	file_put_contents($bad_file, 'bad contents');
	$GLOBALS['test_state']['download_result'] = $bad_file;
	$r = zen_updater_verify_download(false, manifest_fixture()['package'], null, array('plugin' => $our_file));
	check($r instanceof WP_Error && $r->get_error_code() === 'zen_updater_checksum_mismatch', 'checksum mismatch error');
	check(!file_exists($bad_file), 'tampered file deleted');
} finally {
	if (file_exists($bad_file)) { unlink($bad_file); }
}

/* 5) zen_updater_plugin_info() */
$our_args = (object) array('slug' => 'zen-toolkit');

reset_state();
check(zen_updater_plugin_info('orig', 'other_action', $our_args) === 'orig', 'foreign action passes through');
check(zen_updater_plugin_info('orig', 'plugin_information', (object) array('slug' => 'other')) === 'orig', 'foreign slug passes through');

reset_state();
$GLOBALS['test_state']['http_response'] = new WP_Error('http_request_failed', 'down');
$r = zen_updater_plugin_info(false, 'plugin_information', $our_args);
check($r instanceof WP_Error && $r->get_error_code() === 'zen_updater_info_unavailable', 'unavailable manifest error');

reset_state();
prime_manifest(manifest_fixture(array('changelog' => '<script>alert(1)</script>')));
$r = zen_updater_plugin_info(false, 'plugin_information', $our_args);
check(is_object($r), 'plugin info object');
check($r->slug === 'zen-toolkit' && $r->version === '2.9.0', 'plugin info fields');
check(strpos($r->sections['changelog'], '&lt;script&gt;alert(1)&lt;/script&gt;') !== false, 'changelog escaped');
check(strpos($r->sections['changelog'], '<script>') === false, 'changelog has no raw script');

/* 6) zen_updater_on_upgrade() */
$upgrader = (object) array('result' => array());

reset_state();
set_transient(ZEN_UPDATER_TRANSIENT, manifest_fixture(), HOUR_IN_SECONDS);
zen_updater_on_upgrade($upgrader, array('action' => 'update', 'type' => 'plugin', 'plugin' => $our_file));
check(!isset($GLOBALS['test_state']['transients'][ZEN_UPDATER_TRANSIENT]), 'single plugin update clears manifest cache');

reset_state();
set_transient(ZEN_UPDATER_TRANSIENT, manifest_fixture(), HOUR_IN_SECONDS);
zen_updater_on_upgrade($upgrader, array('action' => 'update', 'type' => 'plugin', 'plugins' => array('other/other.php', $our_file)));
check(!isset($GLOBALS['test_state']['transients'][ZEN_UPDATER_TRANSIENT]), 'bulk plugin update clears manifest cache');

reset_state();
set_transient(ZEN_UPDATER_TRANSIENT, manifest_fixture(), HOUR_IN_SECONDS);
zen_updater_on_upgrade($upgrader, array('action' => 'update', 'type' => 'plugin', 'plugin' => 'other/other.php'));
check(isset($GLOBALS['test_state']['transients'][ZEN_UPDATER_TRANSIENT]), 'foreign plugin keeps manifest cache');

reset_state();
set_transient(ZEN_UPDATER_TRANSIENT, manifest_fixture(), HOUR_IN_SECONDS);
zen_updater_on_upgrade($upgrader, array('action' => 'update', 'type' => 'plugin', 'plugins' => array('other/other.php')));
check(isset($GLOBALS['test_state']['transients'][ZEN_UPDATER_TRANSIENT]), 'foreign bulk update keeps manifest cache');

fwrite(STDOUT, "updater.php: OK\n");
