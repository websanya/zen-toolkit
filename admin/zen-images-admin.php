<?php
/**
 * Страница «Картинки»: аватар и обложка профиля в Fediverse.
 *
 * Обе картинки выбираются и обрезаются встроенным кадровщиком WordPress —
 * тем же, каким режется «Иконка сайта». Своего кода обработки изображений
 * здесь нет: рамку тянет мышью человек, режет ядро, готовое вложение кладётся
 * в медиатеку. Нам остаётся запомнить его номер.
 *
 * Как это устроено в ядре: media-модалка с двумя состояниями — выбор файла и
 * кадрирование, — а обрезка уходит запросом `crop-image`. Ветка «по умолчанию»
 * в обработчике этого запроса подходит для любого назначения: она режет,
 * заводит вложение и возвращает его. Поэтому свой контроллер отличается от
 * ядерного одной строкой — именем назначения.
 *
 * @package zen-toolkit
 */
defined( 'ABSPATH' ) || exit;

/** Настройка страницы: номера готовых вложений. */
const ZEN_IMAGES_OPTION = 'zen_images';
/** Сторона аватара. */
const ZEN_AVATAR_SIDE = 512;
/** Обложка профиля: Mastodon рекомендует 1500×500. */
const ZEN_HEADER_W = 1500;
const ZEN_HEADER_H = 500;

/** Регистрация настройки. */
function zen_images_register() {
	register_setting(
		'zen_images_group',
		ZEN_IMAGES_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'zen_images_sanitize',
			'default'           => array(),
		)
	);
}
add_action( 'admin_init', 'zen_images_register' );

/**
 * Сохранение: разложить номера по местам и разбудить Fediverse.
 *
 * Аватар хранится в своей настройке (её читает модуль «Три иконки»), обложка —
 * в настройке плагина ActivityPub. Плагин следит за своей и сам рассылает
 * обновление профиля; за нашей он не следит, поэтому при смене аватара
 * обновление отправляем руками. Иначе у подписчиков останется прежняя
 * картинка — и узнается это очень нескоро.
 *
 * @param array $input Присланные значения.
 * @return array
 */
function zen_images_sanitize( $input ) {
	$input  = is_array( $input ) ? $input : array();
	$avatar = isset( $input['avatar_id'] ) ? max( 0, (int) $input['avatar_id'] ) : 0;
	$header = isset( $input['header_id'] ) ? max( 0, (int) $input['header_id'] ) : 0;

	$old_avatar = (int) get_option( ZEN_AVATAR_OPTION );
	$changed    = array();

	if ( $avatar && $avatar !== $old_avatar ) {
		update_option( ZEN_AVATAR_OPTION, $avatar );
		$changed[] = 'аватар';
	}
	if ( $header && $header !== (int) get_option( 'activitypub_header_image' ) ) {
		update_option( 'activitypub_header_image', $header );
		$changed[] = 'обложка';
	}

	if ( $changed ) {
		zen_images_push_actor();
		add_settings_error(
			'zen_images',
			'ok',
			'Обновлено: ' . implode( ' и ', $changed ) . '. Профилю в Fediverse отправлено обновление.',
			'success'
		);
	}

	return array( 'avatar_id' => $avatar, 'header_id' => $header );
}

/**
 * Сказать Fediverse, что профиль изменился.
 *
 * Плагин будит рассылку только на своих настройках. Здесь дёргаем ту же
 * функцию, что и его команда `wp activitypub actor update`.
 */
function zen_images_push_actor() {
	if ( ! function_exists( 'Activitypub\add_to_outbox' ) || ! class_exists( '\Activitypub\Collection\Actors' ) ) {
		return;
	}
	$id    = \Activitypub\Collection\Actors::BLOG_USER_ID;
	$actor = \Activitypub\Collection\Actors::get_by_id( $id );
	if ( $actor && ! is_wp_error( $actor ) ) {
		\Activitypub\add_to_outbox( $actor, 'Update', $id );
	}
}

/** Медиатека и кадровщик нужны только на этой странице. */
function zen_images_admin_assets( $hook ) {
	if ( false === strpos( (string) $hook, ZEN_SLUG . '-images' ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_script( 'imgareaselect' );
	wp_enqueue_style( 'imgareaselect' );
}
add_action( 'admin_enqueue_scripts', 'zen_images_admin_assets' );

/**
 * Одно поле: превью, кнопка и скрытый номер вложения.
 *
 * @param string $key   Ключ.
 * @param int    $value Текущее вложение.
 * @param int    $w     Ширина результата.
 * @param int    $h     Высота результата.
 * @param string $round Показывать превью кругом.
 */
function zen_images_field( $key, $value, $w, $h, $round = '' ) {
	$url = $value ? wp_get_attachment_url( (int) $value ) : '';
	?>
	<div class="zen-crop" data-key="<?php echo esc_attr( $key ); ?>"
		data-w="<?php echo (int) $w; ?>" data-h="<?php echo (int) $h; ?>">
		<input type="hidden" name="<?php echo esc_attr( ZEN_IMAGES_OPTION ); ?>[<?php echo esc_attr( $key ); ?>]"
			value="<?php echo esc_attr( (int) $value ); ?>" />
		<p>
			<img class="zen-crop__prev"
				src="<?php echo esc_url( $url ); ?>"
				alt=""
				style="<?php echo $url ? '' : 'display:none;'; ?>max-width:<?php echo $round ? '160px' : '480px'; ?>;height:auto;border:1px solid #ccd0d4;<?php echo $round ? 'border-radius:50%;width:160px;height:160px;object-fit:cover;' : ''; ?>" />
		</p>
		<p>
			<button type="button" class="button zen-crop__btn">
				<?php echo $value ? 'Заменить и обрезать' : 'Выбрать и обрезать'; ?>
			</button>
			<span class="zen-crop__note description"></span>
		</p>
	</div>
	<?php
}

/** Разметка страницы. */
function zen_render_images() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$avatar = (int) get_option( ZEN_AVATAR_OPTION );
	$header = (int) get_option( 'activitypub_header_image' );
	?>
	<div class="wrap zen-wrap">
		<h1>Картинки профиля</h1>
		<p class="zen-lede">
			Выбираете файл из медиатеки, тянете рамку мышью — режет сам WordPress,
			тем же кадровщиком, что и «Иконку сайта». Обрезанная картинка попадает
			в медиатеку отдельным файлом, исходник остаётся нетронутым.
			После сохранения профилю в Fediverse уходит обновление, иначе подписчики
			увидят прежние картинки.
		</p>
		<?php settings_errors( 'zen_images' ); ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'zen_images_group' ); ?>

			<h2>Аватар</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Картинка</th>
					<td>
						<?php zen_images_field( 'avatar_id', $avatar, ZEN_AVATAR_SIDE, ZEN_AVATAR_SIDE, 'round' ); ?>
						<p class="description">
							Квадрат <?php echo (int) ZEN_AVATAR_SIDE; ?>×<?php echo (int) ZEN_AVATAR_SIDE; ?>.
							Показан кругом — так его обрежет Mastodon.
							Идёт в профиль Fediverse, в блок «Подписаться» и в плитку на телефоне.
						</p>
					</td>
				</tr>
			</table>

			<h2>Обложка профиля</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Картинка</th>
					<td>
						<?php zen_images_field( 'header_id', $header, ZEN_HEADER_W, ZEN_HEADER_H ); ?>
						<p class="description">
							Полоса <?php echo (int) ZEN_HEADER_W; ?>×<?php echo (int) ZEN_HEADER_H; ?>.
							В Mastodon её левый нижний угол закроют аватар и имя — держите там спокойный фон.
						</p>
					</td>
				</tr>
			</table>

			<?php submit_button( 'Сохранить' ); ?>
		</form>
	</div>

	<script>
	jQuery( function ( $ ) {
		if ( ! window.wp || ! wp.media || ! wp.media.controller.Cropper ) { return; }

		/*
		 * Свой кадровщик отличается от ядерного одной вещью — назначением,
		 * с которым уходит запрос. Ветка «по умолчанию» в обработчике ядра
		 * режет, заводит вложение и возвращает его.
		 */
		function makeFrame( box ) {
			var W = parseInt( box.data( 'w' ), 10 ),
				H = parseInt( box.data( 'h' ), 10 ),
				ratio = W / H;

			var Cropper = wp.media.controller.Cropper.extend( {
				createCropContent: function () {
					this.cropperView = new wp.media.view.Cropper( {
						controller: this,
						attachment: this.get( 'selection' ).first()
					} );
					this.cropperView.on( 'image-loaded', this.createCropToolbar, this );
					this.frame.content.set( this.cropperView );
				},
				doCrop: function ( attachment ) {
					var d = attachment.get( 'cropDetails' );
					d.dst_width = W;
					d.dst_height = H;
					return wp.ajax.post( 'crop-image', {
						nonce: attachment.get( 'nonces' ).edit,
						id: attachment.get( 'id' ),
						context: 'zen-' + box.data( 'key' ),
						cropDetails: d
					} );
				}
			} );

			return wp.media( {
				button: { text: 'Обрезать', close: false },
				states: [
					new wp.media.controller.Library( {
						title: 'Выберите картинку',
						library: wp.media.query( { type: 'image' } ),
						multiple: false,
						date: false,
						priority: 20,
						suggestedWidth: W,
						suggestedHeight: H
					} ),
					new Cropper( {
						imgSelectOptions: function ( attachment ) {
							var iw = attachment.get( 'width' ),
								ih = attachment.get( 'height' ),
								cw = iw, ch = Math.round( iw / ratio );
							if ( ch > ih ) { ch = ih; cw = Math.round( ih * ratio ); }
							var x = Math.round( ( iw - cw ) / 2 ),
								y = Math.round( ( ih - ch ) / 2 );
							return {
								handles: true, keys: true, instance: true, persistent: true,
								imageWidth: iw, imageHeight: ih,
								aspectRatio: W + ':' + H,
								x1: x, y1: y, x2: x + cw, y2: y + ch
							};
						}
					} )
				]
			} );
		}

		$( '.zen-crop' ).each( function () {
			var box = $( this );
			box.find( '.zen-crop__btn' ).on( 'click', function () {
				var frame = makeFrame( box );
				frame.on( 'select', function () { frame.setState( 'cropper' ); } );
				frame.on( 'cropped', function ( a ) { done( box, a ); frame.close(); } );
				frame.on( 'skippedcrop', function ( a ) { done( box, a.toJSON ? a.toJSON() : a ); frame.close(); } );
				frame.open();
			} );
		} );

		function done( box, a ) {
			box.find( 'input[type=hidden]' ).val( a.id );
			box.find( '.zen-crop__prev' ).attr( 'src', a.url ).show();
			box.find( '.zen-crop__note' ).text( 'обрезано, вложение ' + a.id + ' — нажмите «Сохранить»' );
		}
	} );
	</script>
	<?php
}
