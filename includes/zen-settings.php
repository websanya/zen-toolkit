<?php
/**
 * Настройки модулей.
 *
 * Часть модулей раньше настраивалась правкой констант в их файлах. Для себя
 * это нормально, для чужого человека — нет: он не полезет в код, а если
 * полезет, правку затрёт первое же обновление.
 *
 * Поэтому такие величины объявляются в реестре ключом 'options' и правятся на
 * карточке модуля — там же, где он включается. Отдельной страницы настроек
 * нет намеренно: настройка, оторванная от того, что она настраивает, теряется.
 *
 * Значения по умолчанию живут в реестре, а не здесь: так вся правда о модуле
 * лежит в одном месте, рядом с его описанием и зависимостями.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/** Ключ настройки в базе. */
const ZEN_SETTINGS_OPTION = 'zen_settings';

/**
 * Все объявленные поля — плоским списком, ключ поля к его описанию.
 *
 * @return array
 */
function zen_settings_fields() {
	static $fields = null;
	if ( null !== $fields ) {
		return $fields;
	}
	$fields = array();
	foreach ( zen_modules() as $slug => $m ) {
		foreach ( (array) ( $m['options'] ?? array() ) as $key => $f ) {
			$f['module'] = $slug;
			$fields[ $key ] = $f;
		}
	}
	return $fields;
}

/**
 * Значение настройки.
 *
 * Сохранённое, а если его нет — объявленное в реестре по умолчанию. Пустая
 * строка считается «не задано»: так опечатка не превращает число в ноль.
 *
 * @param string $key Ключ поля.
 * @return int|string
 */
function zen_setting( $key ) {
	$fields = zen_settings_fields();
	$def    = $fields[ $key ]['default'] ?? 0;

	$saved = get_option( ZEN_SETTINGS_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();

	$val = $saved[ $key ] ?? '';
	if ( '' === $val || null === $val ) {
		$val = $def;
	}

	/**
	 * Фильтр значения настройки — для тех, кто предпочитает код админке.
	 *
	 * @param int|string $val Значение.
	 * @param string     $key Ключ поля.
	 */
	return apply_filters( 'zen_setting', $val, $key );
}

/**
 * Чистка перед сохранением.
 *
 * Форма присылает только поля своей страницы, поэтому берём сохранённое
 * целиком и переписываем в нём ровно те ключи, которые относятся к
 * отправленной группе. Иначе сохранение на одной странице обнуляло бы
 * настройки всех остальных — та же ловушка, что с галочками модулей.
 *
 * @param array $input Присланные значения.
 * @return array
 */
function zen_sanitize_settings( $input ) {
	$input = is_array( $input ) ? $input : array();
	$out   = get_option( ZEN_SETTINGS_OPTION, array() );
	$out   = is_array( $out ) ? $out : array();

	$group = isset( $_POST['zen_group_submitted'] ) ? sanitize_key( wp_unslash( $_POST['zen_group_submitted'] ) ) : '';
	if ( ! $group || ! array_key_exists( $group, zen_groups() ) ) {
		return $out;
	}

	$mine = array_keys( zen_modules_in( $group ) );
	foreach ( zen_settings_fields() as $key => $f ) {
		if ( ! in_array( $f['module'], $mine, true ) ) {
			continue;
		}
		/*
		 * Галочка — особый случай. Снятую браузер не присылает вовсе, и общее
		 * правило «нет значения — вернуть умолчание» означало бы, что галочку,
		 * включённую по умолчанию, невозможно снять: она возвращалась бы сама.
		 * Поэтому у галочек храним оба состояния явно.
		 */
		if ( 'checkbox' === ( $f['type'] ?? '' ) ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
			continue;
		}

		$v = isset( $input[ $key ] ) ? trim( (string) wp_unslash( $input[ $key ] ) ) : '';
		if ( '' === $v ) {
			// Пустое поле — вернуться к значению по умолчанию.
			unset( $out[ $key ] );
			continue;
		}
		$v = (int) $v;
		if ( isset( $f['min'] ) ) {
			$v = max( (int) $f['min'], $v );
		}
		if ( isset( $f['max'] ) ) {
			$v = min( (int) $f['max'], $v );
		}
		$out[ $key ] = $v;
	}
	return $out;
}

/**
 * Поля настроек одного модуля — разметка для карточки.
 *
 * @param string $slug Модуль.
 * @param array  $m    Его запись в реестре.
 */
function zen_render_module_options( $slug, $m ) {
	$opts = (array) ( $m['options'] ?? array() );
	if ( ! $opts ) {
		return;
	}
	$saved = get_option( ZEN_SETTINGS_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();
	?>
	<div class="zen-opts">
		<?php foreach ( $opts as $key => $f ) : ?>
			<?php $val = $saved[ $key ] ?? ''; ?>
			<?php if ( 'checkbox' === ( $f['type'] ?? '' ) ) : ?>
				<?php
				// Значение по умолчанию действует, пока в базе ничего нет.
				$on = ( '' === $val || null === $val ) ? ! empty( $f['default'] ) : ! empty( $val );
				?>
				<p class="zen-opt zen-opt--check">
					<label for="zen-s-<?php echo esc_attr( $key ); ?>">
						<input type="checkbox" value="1"
							id="zen-s-<?php echo esc_attr( $key ); ?>"
							name="<?php echo esc_attr( ZEN_SETTINGS_OPTION ); ?>[<?php echo esc_attr( $key ); ?>]"
							<?php checked( true, $on ); ?> />
						<?php echo esc_html( $f['label'] ); ?>
					</label>
					<span class="zen-opt__note"><?php echo esc_html( $f['note'] ?? '' ); ?></span>
				</p>
				<?php continue; ?>
			<?php endif; ?>
			<p class="zen-opt">
				<label for="zen-s-<?php echo esc_attr( $key ); ?>">
					<?php echo esc_html( $f['label'] ); ?>
				</label>
				<input type="number" class="small-text"
					id="zen-s-<?php echo esc_attr( $key ); ?>"
					name="<?php echo esc_attr( ZEN_SETTINGS_OPTION ); ?>[<?php echo esc_attr( $key ); ?>]"
					value="<?php echo esc_attr( (string) $val ); ?>"
					placeholder="<?php echo esc_attr( (string) $f['default'] ); ?>"
					<?php echo isset( $f['min'] ) ? 'min="' . (int) $f['min'] . '"' : ''; ?>
					<?php echo isset( $f['max'] ) ? 'max="' . (int) $f['max'] . '"' : ''; ?> />
				<span class="zen-opt__note">
					<?php echo esc_html( $f['note'] ?? '' ); ?>
					<?php if ( '' === (string) $val ) : ?>
						<em>по умолчанию <?php echo esc_html( (string) $f['default'] ); ?></em>
					<?php endif; ?>
				</span>
			</p>
		<?php endforeach; ?>
	</div>
	<?php
}
