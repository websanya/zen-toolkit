<?php
/**
 * Страница «Владелец»: данные о человеке и тексты файлов.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/** Регистрация настройки. */
function zen_owner_register() {
	register_setting(
		'zen_owner_group',
		ZEN_OWNER_OPTION,
		array( 'type' => 'array', 'sanitize_callback' => 'zen_owner_sanitize', 'default' => array() )
	);
}
add_action( 'admin_init', 'zen_owner_register' );

/**
 * Чистка перед сохранением.
 *
 * Многострочные поля чистим построчно, однострочные — как текст. HTML нигде не
 * нужен: всё это уходит либо в JSON микроразметки, либо в текстовые файлы.
 */
function zen_owner_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	$out   = array();
	foreach ( zen_owner_fields() as $key => $f ) {
		// Галочка: снятая не приходит в запросе вовсе, и это надо отличать от
		// «поле оставили пустым». Хранимое значение — «1» или ничего.
		if ( 'checkbox' === ( $f['type'] ?? '' ) ) {
			if ( ! empty( $input[ $key ] ) ) {
				$out[ $key ] = '1';
			}
			continue;
		}
		$v = isset( $input[ $key ] ) ? (string) wp_unslash( $input[ $key ] ) : '';
		$v = str_replace( array( "\r\n", "\r" ), "\n", $v );
		$v = wp_strip_all_tags( $v );
		$v = trim( $v );
		// Пустое поле не сохраняем: пусть работает значение по умолчанию.
		if ( '' !== $v ) {
			$out[ $key ] = $v;
		}
	}
	return $out;
}


/** Разметка страницы. */
function zen_render_owner() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$fields = zen_owner_fields();
	$saved  = get_option( ZEN_OWNER_OPTION, array() );
	$saved  = is_array( $saved ) ? $saved : array();
	$last   = null;
	?>
	<div class="wrap zen-wrap">
		<h1>Владелец сайта</h1>
		<p class="zen-lede">
			Отсюда берут данные микроразметка, файл <code>/llms.txt</code> и
			<code>/robots.txt</code>. Раньше всё это лежало строками в коде.
			<strong>Пустое поле означает «как было по умолчанию»</strong>, а не «пусто»:
			так опечатка не выбрасывает свойство из разметки незаметно.
			После сохранения кэш сбрасывается сам, обновите страницу сайта и увидите результат.
		</p>
		<?php settings_errors(); ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'zen_owner_group' ); ?>
			<?php foreach ( $fields as $key => $f ) : ?>
				<?php if ( $f['section'] !== $last ) : ?>
					<?php echo null === $last ? '' : '</table>'; ?>
					<?php if ( null !== $last ) { do_action( 'zen_owner_section_after', $last ); } ?>
					<h2><?php echo esc_html( $f['section'] ); ?></h2>
					<table class="form-table" role="presentation">
					<?php $last = $f['section']; ?>
				<?php endif; ?>
				<?php
				$val   = isset( $saved[ $key ] ) ? $saved[ $key ] : '';
				$isdef = ( '' === trim( (string) $val ) );
				?>
				<tr>
					<th scope="row">
						<label for="zen-o-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $f['label'] ); ?></label>
						<?php if ( $isdef && 'checkbox' !== $f['type'] ) : ?><span class="zen-def">по умолчанию</span><?php endif; ?>
					</th>
					<td>
						<?php if ( 'checkbox' === $f['type'] ) : ?>
							<label>
								<input type="checkbox" value="1"
									id="zen-o-<?php echo esc_attr( $key ); ?>"
									name="<?php echo esc_attr( ZEN_OWNER_OPTION ); ?>[<?php echo esc_attr( $key ); ?>]"
									<?php checked( '1', (string) $val ); ?> />
								включено
							</label>
						<?php elseif ( 'text' === $f['type'] ) : ?>
							<input type="text" class="regular-text" id="zen-o-<?php echo esc_attr( $key ); ?>"
								name="<?php echo esc_attr( ZEN_OWNER_OPTION ); ?>[<?php echo esc_attr( $key ); ?>]"
								value="<?php echo esc_attr( $val ); ?>"
								placeholder="<?php echo esc_attr( $f['default'] ); ?>" />
						<?php else : ?>
							<textarea class="large-text code" rows="<?php echo (int) ( $f['rows'] ?? 4 ); ?>"
								id="zen-o-<?php echo esc_attr( $key ); ?>"
								name="<?php echo esc_attr( ZEN_OWNER_OPTION ); ?>[<?php echo esc_attr( $key ); ?>]"
								placeholder="<?php echo esc_attr( $f['default'] ); ?>"><?php echo esc_textarea( $val ); ?></textarea>
						<?php endif; ?>
						<p class="description"><?php echo esc_html( $f['note'] ); ?></p>
						<?php if ( $isdef && ! in_array( $f['type'], array( 'textarea', 'lines', 'checkbox' ), true ) ) : ?>
							<p class="description">Сейчас действует: <code><?php echo esc_html( $f['default'] ); ?></code></p>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</table>
			<?php do_action( 'zen_owner_section_after', $last ); ?>
			<?php submit_button( 'Сохранить и сбросить кэш' ); ?>
		</form>
	</div>
	<?php
}
