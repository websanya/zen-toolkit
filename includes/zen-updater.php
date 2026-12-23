<?php
/**
 * Автообновление zen-toolkit из GitHub Releases.
 *
 * Манифест update.json берется из последнего релиза, пакет скачивается
 * только по URL из манифеста и проверяется по SHA-256. Все проверки
 * fail-closed: при любой проблеме обновление не предлагается.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

define( 'ZEN_UPDATER_MANIFEST_URL', 'https://github.com/websanya/zen-toolkit/releases/latest/download/update.json' );
define( 'ZEN_UPDATER_PACKAGE_PREFIX', 'https://github.com/websanya/zen-toolkit/releases/download/' );
define( 'ZEN_UPDATER_TRANSIENT', 'zen_toolkit_update_manifest' );
define( 'ZEN_UPDATER_TTL', 6 * HOUR_IN_SECONDS );
define( 'ZEN_UPDATER_FAIL_TTL', 15 * MINUTE_IN_SECONDS );

/**
 * Нормализует и валидирует манифест обновления.
 *
 * Любое несовпадение с ожидаемой формой приводит к null (fail-closed).
 *
 * @param mixed $data Расшифрованный манифест из update.json.
 * @return array|null Нормализованный манифест или null.
 */
function zen_updater_validate_manifest( $data ) {
	if ( ! is_array( $data ) ) {
		return null;
	}

	$version = isset( $data['version'] ) && is_string( $data['version'] ) ? $data['version'] : '';
	if ( '' === $version || ! preg_match( '/\A\d+\.\d+\.\d+\z/', $version ) ) {
		return null;
	}

	$package          = isset( $data['package'] ) && is_string( $data['package'] ) ? $data['package'] : '';
	$expected_package = ZEN_UPDATER_PACKAGE_PREFIX . 'v' . $version . '/zen-toolkit.zip';
	if ( $package !== $expected_package ) {
		return null;
	}

	$sha256 = isset( $data['sha256'] ) && is_string( $data['sha256'] ) ? $data['sha256'] : '';
	if ( '' === $sha256 || ! preg_match( '/\A[a-f0-9]{64}\z/', $sha256 ) ) {
		return null;
	}

	if ( isset( $data['url'] ) ) {
		if ( ! is_string( $data['url'] ) ) {
			return null;
		}
		$url = $data['url'];
	} else {
		$url = '';
	}

	if ( '' === $url ) {
		$url = 'https://github.com/websanya/zen-toolkit/releases/tag/v' . $version;
	} elseif (
		0 !== strpos( $url, 'https://github.com/websanya/zen-toolkit/' )
		|| ! filter_var( $url, FILTER_VALIDATE_URL )
		|| preg_match( '/\s/', $url )
	) {
		return null;
	}

	$normalized = array(
		'version' => $version,
		'package' => $package,
		'sha256'  => $sha256,
		'url'     => $url,
	);

	foreach ( array( 'requires', 'requires_php', 'tested' ) as $field ) {
		$value                = isset( $data[ $field ] ) && is_string( $data[ $field ] ) ? $data[ $field ] : '';
		$normalized[ $field ] = ( '' !== $value && preg_match( '/\A\d+\.\d+(?:\.\d+)?\z/', $value ) ) ? $value : '';
	}

	$changelog = isset( $data['changelog'] ) && is_string( $data['changelog'] ) ? $data['changelog'] : '';
	if ( function_exists( 'mb_substr' ) ) {
		$normalized['changelog'] = mb_substr( $changelog, 0, 4000, 'UTF-8' );
	} else {
		$slice                   = substr( $changelog, 0, 4000 );
		$normalized['changelog'] = (string) preg_replace( '/[\x80-\xBF]+\z/', '', $slice );
	}

	return $normalized;
}

/**
 * Возвращает манифест обновления из кэша или из GitHub.
 *
 * @param bool $force Пропустить кэш и запросить манифест заново.
 * @return array|null Манифест или null при любой ошибке.
 */
function zen_updater_fetch_manifest( $force = false ) {
	if ( ! $force ) {
		$cached = get_transient( ZEN_UPDATER_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		if ( 'error' === $cached ) {
			return null;
		}
	}

	$response = wp_safe_remote_get(
		ZEN_UPDATER_MANIFEST_URL,
		array(
			'timeout'             => 10,
			'redirection'         => 5,
			'headers'             => array( 'Accept' => 'application/json' ),
			'limit_response_size' => 65536,
		)
	);

	$manifest = null;
	if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $body ) ) {
			$manifest = zen_updater_validate_manifest( $body );
		}
	}

	if ( $manifest ) {
		set_transient( ZEN_UPDATER_TRANSIENT, $manifest, ZEN_UPDATER_TTL );
		return $manifest;
	}

	set_transient( ZEN_UPDATER_TRANSIENT, 'error', ZEN_UPDATER_FAIL_TTL );
	return null;
}

/**
 * Добавляет zen-toolkit в список доступных обновлений.
 *
 * @param false|object|array $update      Текущее значение фильтра.
 * @param object|array       $plugin_data Данные установленного плагина.
 * @param string             $plugin_file Путь файла плагина.
 * @param array              $locales     Локали плагина.
 * @return false|object|array
 */
function zen_updater_check( $update, $plugin_data, $plugin_file, $locales = array() ) {
	if ( $plugin_file !== plugin_basename( ZEN_FILE ) ) {
		return $update;
	}

	$force = is_admin() && isset( $_GET['force-check'] ) && '1' === (string) $_GET['force-check'];

	$manifest = zen_updater_fetch_manifest( $force );
	if ( ! $manifest ) {
		return $update;
	}

	return array(
		'id'           => 'https://github.com/websanya/zen-toolkit',
		'slug'         => ZEN_SLUG,
		'version'      => $manifest['version'],
		'url'          => $manifest['url'],
		'package'      => $manifest['package'],
		'tested'       => $manifest['tested'],
		'requires_php' => $manifest['requires_php'],
		'requires'     => $manifest['requires'],
	);
}
add_filter( 'update_plugins_github.com', 'zen_updater_check', 10, 4 );

/**
 * Скачивает пакет обновления и сверяет контрольную сумму SHA-256.
 *
 * @param false|string $reply      Ответ фильтра upgrader_pre_download.
 * @param string       $package    URL скачиваемого пакета.
 * @param object|null  $upgrader   Экземпляр Upgrader.
 * @param array        $hook_extra Дополнительные данные обновления.
 * @return string|WP_Error Путь к скачанному архиву или ошибка.
 */
function zen_updater_verify_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
	if ( false !== $reply ) {
		return $reply;
	}

	$is_ours = ( is_string( $package ) && 0 === strpos( $package, ZEN_UPDATER_PACKAGE_PREFIX ) )
		|| ( is_array( $hook_extra ) && isset( $hook_extra['plugin'] ) && $hook_extra['plugin'] === plugin_basename( ZEN_FILE ) );

	if ( ! $is_ours ) {
		return $reply;
	}

	$manifest = zen_updater_fetch_manifest( false );
	if ( ! $manifest || $package !== $manifest['package'] ) {
		$manifest = zen_updater_fetch_manifest( true );
	}

	if ( ! $manifest ) {
		return new WP_Error( 'zen_updater_manifest_unavailable', 'Не удалось получить манифест обновления zen-toolkit.' );
	}

	if ( $package !== $manifest['package'] ) {
		delete_site_transient( 'update_plugins' );
		return new WP_Error( 'zen_updater_package_mismatch', 'URL пакета не совпадает с манифестом релиза.' );
	}

	$tmp = download_url( $package, 300 );
	if ( is_wp_error( $tmp ) ) {
		return $tmp;
	}

	$actual = ( is_string( $tmp ) && is_file( $tmp ) ) ? hash_file( 'sha256', $tmp ) : false;

	if ( ! is_string( $actual ) || ! hash_equals( $manifest['sha256'], strtolower( $actual ) ) ) {
		if ( is_string( $tmp ) ) {
			@unlink( $tmp );
		}
		return new WP_Error( 'zen_updater_checksum_mismatch', 'Контрольная сумма SHA-256 архива zen-toolkit не совпала.' );
	}

	return $tmp;
}
add_filter( 'upgrader_pre_download', 'zen_updater_verify_download', 10, 4 );

/**
 * Отдает карточку плагина на странице обновлений из манифеста.
 *
 * @param false|object $result Текущий результат.
 * @param string       $action Действие API.
 * @param object       $args   Аргументы запроса.
 * @return false|object|WP_Error
 */
function zen_updater_plugin_info( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || ! is_object( $args ) || ! isset( $args->slug ) || ZEN_SLUG !== $args->slug ) {
		return $result;
	}

	$manifest = zen_updater_fetch_manifest( false );
	if ( ! $manifest ) {
		return new WP_Error( 'zen_updater_info_unavailable', 'Не удалось получить сведения об обновлении zen-toolkit.' );
	}

	return (object) array(
		'name'          => 'Вебсаня Дзен',
		'slug'          => ZEN_SLUG,
		'version'       => $manifest['version'],
		'author'        => 'Александр Гончаров',
		'homepage'      => 'https://github.com/websanya/zen-toolkit',
		'requires'      => $manifest['requires'],
		'requires_php'  => $manifest['requires_php'],
		'tested'        => $manifest['tested'],
		'download_link' => $manifest['package'],
		'sections'      => array(
			'description' => '<p>Набор модульных доработок WordPress (безопасность, скорость, микроразметка, типографика). Обновления приходят из GitHub Releases с проверкой SHA-256.</p>',
			'changelog'   => '<p>' . nl2br( esc_html( $manifest['changelog'] ) ) . '</p>',
		),
	);
}
add_filter( 'plugins_api', 'zen_updater_plugin_info', 10, 3 );

/**
 * Сбрасывает кэш манифеста при удалении site transient обновлений.
 */
function zen_updater_clear_cache() {
	delete_transient( ZEN_UPDATER_TRANSIENT );
}
add_action( 'delete_site_transient_update_plugins', 'zen_updater_clear_cache' );

/**
 * Сбрасывает кэш манифеста после обновления zen-toolkit.
 *
 * @param object $upgrader   Экземпляр Upgrader.
 * @param array  $hook_extra Данные хука.
 */
function zen_updater_on_upgrade( $upgrader, $hook_extra ) {
	if (
		( isset( $hook_extra['action'] ) ? $hook_extra['action'] : '' ) !== 'update'
		|| ( isset( $hook_extra['type'] ) ? $hook_extra['type'] : '' ) !== 'plugin'
	) {
		return;
	}

	$our_file = plugin_basename( ZEN_FILE );
	$updated  = array();
	if ( isset( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] ) ) {
		$updated = $hook_extra['plugins'];
	}
	if ( isset( $hook_extra['plugin'] ) && is_string( $hook_extra['plugin'] ) ) {
		$updated[] = $hook_extra['plugin'];
	}

	if ( ! in_array( $our_file, $updated, true ) ) {
		return;
	}

	zen_updater_clear_cache();
}
add_action( 'upgrader_process_complete', 'zen_updater_on_upgrade', 10, 2 );
