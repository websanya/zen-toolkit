<?php
/**
 * Админка: обзор и по странице на каждую группу.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/** Меню. */
function zen_admin_menu() {
	add_menu_page(
		'Вебсаня Дзен',
		'Вебсаня Дзен',
		'manage_options',
		ZEN_SLUG,
		'zen_render_overview',
		'dashicons-admin-customizer',
		81
	);
	add_submenu_page( ZEN_SLUG, 'Обзор', 'Обзор', 'manage_options', ZEN_SLUG, 'zen_render_overview' );
	add_submenu_page( ZEN_SLUG, 'Владелец сайта', 'Владелец', 'manage_options', ZEN_SLUG . '-owner', 'zen_render_owner' );
	add_submenu_page( ZEN_SLUG, 'Картинки профиля', 'Картинки', 'manage_options', ZEN_SLUG . '-images', 'zen_render_images' );
	foreach ( zen_groups() as $slug => $g ) {
		add_submenu_page(
			ZEN_SLUG,
			$g['title'],
			$g['name'],
			'manage_options',
			ZEN_SLUG . '-' . $slug,
			static function () use ( $slug ) {
				zen_render_group( $slug );
			}
		);
	}
}
add_action( 'admin_menu', 'zen_admin_menu' );

/** Регистрация настроек: по группе настроек на каждую страницу. */
function zen_register_settings() {
	foreach ( array_keys( zen_groups() ) as $slug ) {
		register_setting(
			'zen_group_' . $slug,
			ZEN_OPTION,
			array( 'type' => 'array', 'sanitize_callback' => 'zen_sanitize_modules', 'default' => array() )
		);
		// Настройки модулей сохраняются той же формой, что и галочки.
		register_setting(
			'zen_group_' . $slug,
			ZEN_SETTINGS_OPTION,
			array( 'type' => 'array', 'sanitize_callback' => 'zen_sanitize_settings', 'default' => array() )
		);
	}
	register_setting(
		'zen_env_group',
		ZEN_ENV_OPTION,
		array( 'type' => 'array', 'sanitize_callback' => 'zen_sanitize_env', 'default' => array() )
	);
}
add_action( 'admin_init', 'zen_register_settings' );

/**
 * Сохранение галочек.
 *
 * Форма присылает только свою группу, а снятая галочка не присылается вовсе.
 * Поэтому берём сохранённое целиком и переписываем в нём ровно те ключи,
 * которые относятся к отправленной группе, — иначе сохранение на одной странице
 * гасило бы модули на всех остальных.
 */
function zen_sanitize_modules( $input ) {
	$input = is_array( $input ) ? $input : array();
	$out   = get_option( ZEN_OPTION, array() );
	$out   = is_array( $out ) ? $out : array();

	$group = isset( $_POST['zen_group_submitted'] ) ? sanitize_key( wp_unslash( $_POST['zen_group_submitted'] ) ) : '';
	if ( ! $group || ! array_key_exists( $group, zen_groups() ) ) {
		return $out;   // не поняли, откуда пришло, — ничего не трогаем
	}

	foreach ( zen_modules_in( $group ) as $slug => $m ) {
		if ( ! empty( $m['always'] ) ) {
			continue;
		}
		/*
		 * Погашенная галочка браузером не отправляется, и без этой проверки
		 * модуль с недостающей зависимостью выключался бы сам при сохранении
		 * любой другой галочки на странице — молча и навсегда.
		 */
		if ( zen_deps_missing( $m ) ) {
			continue;
		}
		$out[ $slug ] = ! empty( $input[ $slug ] ) ? 1 : 0;
	}
	return $out;
}

/** Сохранение путей. Пустое поле = вернуться к автоопределению. */
function zen_sanitize_env( $input ) {
	$input = is_array( $input ) ? $input : array();
	$out   = array();
	foreach ( array( 'nginx_cache_dir', 'audit_dir' ) as $k ) {
		$v = isset( $input[ $k ] ) ? trim( wp_unslash( $input[ $k ] ) ) : '';
		if ( '' !== $v ) {
			$out[ $k ] = rtrim( $v, '/' );
		}
	}
	delete_transient( 'zen_env_nginx_dir' );
	return $out;
}

/** Одна карточка модуля. */
function zen_card( $slug, $m, $is_on ) {
	$file    = ZEN_DIR . 'modules/' . $m['file'];
	$size    = is_readable( $file ) ? size_format( filesize( $file ) ) : '—';
	$missing = ! is_readable( $file );
	$locked  = ! empty( $m['always'] );
	$env     = zen_env_report();
	$deps    = zen_deps();
	$lacks   = zen_deps_missing( $m );
	?>
	<div class="zen-card<?php echo $is_on ? ' is-on' : ''; ?>">
		<div class="zen-card__head">
			<label class="zen-toggle">
				<input type="checkbox"
					name="<?php echo esc_attr( ZEN_OPTION ); ?>[<?php echo esc_attr( $slug ); ?>]"
					value="1" <?php checked( $is_on ); ?> <?php disabled( $locked || $lacks ); ?> />
				<span class="zen-toggle__text"><?php echo $is_on ? 'Включено' : 'Выключено'; ?></span>
			</label>
			<h2><?php echo esc_html( $m['name'] ); ?></h2>
			<span class="zen-meta"><code><?php echo esc_html( $m['file'] ); ?></code> · <?php echo esc_html( $size ); ?></span>
		</div>

		<p class="zen-desc"><?php echo esc_html( $m['desc'] ); ?></p>

		<?php if ( ! empty( $m['risk'] ) ) : ?>
			<p class="zen-note"><strong>Если выключить:</strong> <?php echo esc_html( $m['risk'] ); ?></p>
		<?php endif; ?>

		<?php if ( ! empty( $m['settings'] ) ) : ?>
			<p class="zen-note zen-where">
				<strong>Настраивается:</strong> <?php echo esc_html( $m['settings'] ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . ZEN_SLUG . '-owner' ) ); ?>">Открыть «Владелец»</a>
			</p>
		<?php endif; ?>

		<?php if ( ! empty( $m['bound'] ) ) : ?>
			<p class="zen-note"><strong>При переносе на другой сайт:</strong> <?php echo esc_html( $m['bound'] ); ?></p>
		<?php endif; ?>

		<?php
		foreach ( (array) ( $m['env'] ?? array() ) as $key ) :
			if ( empty( $env[ $key ] ) ) {
				continue;
			}
			$e = $env[ $key ];
			?>
			<p class="zen-env<?php echo $e['ok'] ? '' : ' is-bad'; ?>">
				<?php echo esc_html( $e['label'] ); ?>:
				<?php if ( $e['value'] ) : ?>
					<code><?php echo esc_html( $e['value'] ); ?></code>
					<span class="zen-src">(<?php echo esc_html( $e['source'] ); ?>)</span>
					<?php echo $e['ok'] ? '' : ' — <strong>недоступен</strong>'; ?>
				<?php else : ?>
					<strong>не найден</strong> — <?php echo esc_html( $e['hint'] ); ?>
				<?php endif; ?>
			</p>
		<?php endforeach; ?>

		<?php zen_render_module_options( $slug, $m ); ?>

		<?php foreach ( $lacks as $zen_dep ) : ?>
			<p class="zen-env is-bad">
				Нужен <?php echo esc_html( $deps[ $zen_dep ]['label'] ); ?> —
				<strong><?php echo 'hard' === $deps[ $zen_dep ]['kind'] ? 'не подключён' : 'бездействует'; ?></strong>,
				<?php echo esc_html( $deps[ $zen_dep ]['hint'] ); ?>.
			</p>
		<?php endforeach; ?>

		<?php if ( $locked ) : ?>
			<p class="zen-locked">Выключить отсюда нельзя. Снимите файл модуля на сервере или деактивируйте плагин.</p>
		<?php endif; ?>

		<?php if ( $missing ) : ?>
			<p class="zen-missing"><strong>Файл модуля не найден</strong> — <code><?php echo esc_html( $m['file'] ); ?></code>.</p>
		<?php endif; ?>
	</div>
	<?php
}

/** Страница группы. */
function zen_render_group( $group ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$groups = zen_groups();
	$g      = $groups[ $group ];
	$mods   = zen_modules_in( $group );
	$states = zen_states();
	?>
	<div class="wrap zen-wrap">
		<h1><?php echo esc_html( $g['title'] ); ?></h1>
		<p class="zen-lede"><?php echo esc_html( $g['desc'] ); ?></p>
		<?php settings_errors(); ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'zen_group_' . $group ); ?>
			<input type="hidden" name="zen_group_submitted" value="<?php echo esc_attr( $group ); ?>" />
			<?php foreach ( $mods as $slug => $m ) : ?>
				<?php zen_card( $slug, $m, ! empty( $states[ $slug ] ) ); ?>
			<?php endforeach; ?>
			<?php submit_button( 'Сохранить' ); ?>
		</form>
	</div>
	<?php
}

/** Обзорная страница: что где включено и какие пути нашлись. */
function zen_render_overview() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$states = zen_states();
	$mods   = zen_modules();
	$env    = zen_env_report();
	?>
	<div class="wrap zen-wrap">
		<h1>Вебсаня Дзен</h1>
		<p class="zen-lede">
			Собственные доработки сайта. Включено <strong><?php echo count( array_filter( $states ) ); ?></strong>
			из <strong><?php echo count( $mods ); ?></strong>. Модули разложены по группам —
			выбирайте в меню слева.
		</p>

		<h2>Группы</h2>
		<div class="zen-groups">
			<?php foreach ( zen_groups() as $slug => $g ) : ?>
				<?php
				$in = zen_modules_in( $slug );
				$n  = count( array_filter( array_intersect_key( $states, $in ) ) );
				?>
				<a class="zen-group" href="<?php echo esc_url( admin_url( 'admin.php?page=' . ZEN_SLUG . '-' . $slug ) ); ?>">
					<strong><?php echo esc_html( $g['name'] ); ?></strong>
					<span><?php echo (int) $n; ?> из <?php echo count( $in ); ?> включено</span>
				</a>
			<?php endforeach; ?>
		</div>

		<h2>Окружение</h2>
		<p class="zen-lede">
			Пути не зашиты в код — плагин ищет их сам, чтобы его можно было перенести на другой сайт
			без правки файлов. Пустое поле означает «определять автоматически».
			Значение из <code>wp-config.php</code> перебивает всё остальное.
		</p>
		<?php settings_errors(); ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'zen_env_group' ); ?>
			<table class="form-table" role="presentation">
				<?php foreach ( $env as $key => $e ) : ?>
					<tr>
						<th scope="row"><label for="zen-env-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $e['label'] ); ?></label></th>
						<td>
							<input type="text" class="regular-text code" id="zen-env-<?php echo esc_attr( $key ); ?>"
								name="<?php echo esc_attr( ZEN_ENV_OPTION ); ?>[<?php echo esc_attr( $key ); ?>]"
								value="<?php echo esc_attr( zen_env_overrides()[ $key ] ?? '' ); ?>"
								placeholder="<?php echo esc_attr( $e['value'] ?: 'не найдено' ); ?>" />
							<p class="description">
								Сейчас используется:
								<?php if ( $e['value'] ) : ?>
									<code><?php echo esc_html( $e['value'] ); ?></code>
									— <?php echo esc_html( $e['source'] ); ?>,
									<?php echo $e['ok'] ? 'доступен' : '<strong>недоступен</strong>'; ?>.
								<?php else : ?>
									<strong>ничего не найдено</strong>.
								<?php endif; ?>
								<?php echo esc_html( $e['hint'] ); ?>
							</p>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php submit_button( 'Сохранить и искать заново' ); ?>
		</form>
	</div>
	<?php
}

/** Стили. */
function zen_admin_css( $hook ) {
	if ( false === strpos( (string) $hook, ZEN_SLUG ) ) {
		return;
	}
	$css = '
	.zen-wrap { max-width: 900px; }
	.zen-lede { font-size: 14px; color: #50575e; margin: 0 0 20px; max-width: 78ch; line-height: 1.6; }
	.zen-card { background: #fff; border: 1px solid #dcdcde; border-left: 4px solid #c3c4c7;
		border-radius: 4px; padding: 16px 20px; margin: 0 0 14px; }
	.zen-card.is-on { border-left-color: #2271b1; }
	.zen-card__head { display: flex; align-items: baseline; flex-wrap: wrap; gap: 10px; }
	.zen-card__head h2 { margin: 0; font-size: 15px; font-weight: 600; flex: 1 1 auto; }
	.zen-meta { color: #787c82; font-size: 12px; }
	.zen-meta code, .zen-env code { font-size: 12px; background: #f0f0f1; padding: 1px 5px; }
	.zen-toggle { display: inline-flex; align-items: center; gap: 6px; order: -1; min-width: 118px; font-size: 13px; }
	.zen-toggle__text { color: #50575e; }
	.zen-desc { margin: 10px 0 0; max-width: 78ch; line-height: 1.6; }
	.zen-note { margin: 8px 0 0; max-width: 78ch; line-height: 1.6; color: #50575e; font-size: 13px; }
	.zen-env { margin: 8px 0 0; font-size: 13px; color: #50575e; }
	.zen-env.is-bad { padding: 8px 12px; background: #fcf9e8; border-left: 3px solid #dba617; }
	.zen-src { color: #787c82; }
	.zen-where { padding: 8px 12px; background: #f6f7f7; border-left: 3px solid #2271b1; }
	.zen-preview { margin: 0 0 24px; padding: 16px 20px; background: #fff; border: 1px solid #dcdcde; border-radius: 4px; }
	.zen-preview img { display: block; max-width: 600px; width: 100%; height: auto;
		border: 1px solid #e0e0e0; border-radius: 3px; }
	.zen-preview .description { margin: 10px 0 0; }
	.zen-def { display: inline-block; margin-left: 8px; font-weight: 400; font-size: 11px;
		color: #787c82; background: #f0f0f1; border-radius: 3px; padding: 1px 6px; vertical-align: middle; }
	.zen-locked { margin: 8px 0 0; font-size: 13px; color: #787c82; font-style: italic; }
	.zen-missing { margin: 8px 0 0; padding: 8px 12px; background: #fcf0f1; border-left: 3px solid #d63638; }
	.zen-groups { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; margin: 0 0 24px; }
	.zen-group { display: block; background: #fff; border: 1px solid #dcdcde; border-radius: 4px;
		padding: 14px 16px; text-decoration: none; color: inherit; }
	.zen-group:hover { border-color: #2271b1; }
	.zen-group strong { display: block; font-size: 14px; margin-bottom: 4px; }
	.zen-group span { color: #787c82; font-size: 13px; }
	';
	wp_add_inline_style( 'common', $css );
}
add_action( 'admin_enqueue_scripts', 'zen_admin_css' );

/** Ссылка «Настройки» в списке плагинов. */
function zen_action_link( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . ZEN_SLUG ) ) . '">Настройки</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( ZEN_FILE ), 'zen_action_link' );

require_once ZEN_DIR . 'admin/zen-owner-admin.php';
