<?php
/** Contact form: server requirements, duplicate suppression and honest feedback. */
defined( 'ABSPATH' ) || exit;

const ZEN_CONTACT_EVENTS_VERSION = 1;

function zen_contact_form_matches( $form ) {
	return is_object( $form ) && 'contact' === $form->slug;
}

function zen_contact_reply( $code, $text, $form_id ) {
	do_action( 'zen_contact_reply', $code, (int) $form_id );
	wp_send_json( array( 'error' => $code, 'message' => array( 'type' => 'warning', 'text' => $text ) ) );
}

/** The form has no conditional fields; the client's _was_required is not authority. */
function zen_contact_validate( $error, $form, $data ) {
	if ( $error || ! zen_contact_form_matches( $form ) ) {
		return $error;
	}
	foreach ( array( 'NAME', 'EMAIL', 'MESSAGE', 'CONSENT' ) as $field ) {
		$value = $data[ $field ] ?? null;
		if ( ! is_string( $value ) || '' === trim( $value ) || ( 'CONSENT' === $field && '1' !== $value ) ) {
			return 'required_field_missing';
		}
	}
	return is_email( wp_unslash( $data['EMAIL'] ) ) ? '' : 'invalid_email';
}
add_filter( 'hf_validate_form', 'zen_contact_validate', 99, 3 );

function zen_contact_guard() {
	global $wpdb, $zen_contact_request;
	$id = $_POST['_hf_form_id'] ?? null;
	if ( ! is_scalar( $id ) || ! function_exists( 'hf_get_form' ) ) {
		return;
	}
	try {
		$form = hf_get_form( (int) $id );
	} catch ( Exception $e ) {
		return;
	}
	if ( ! zen_contact_form_matches( $form ) ) {
		return;
	}
	// Keep HTML Forms' deliberately silent honeypot handling.
	if ( ! isset( $_POST[ '_hf_h' . $form->ID ] ) || '' !== $_POST[ '_hf_h' . $form->ID ] ) {
		return;
	}
	$error = zen_contact_validate( '', $form, $_POST );
	if ( $error ) {
		zen_contact_reply( $error, 'invalid_email' === $error ? 'Проверьте адрес электронной почты.' : 'Заполните имя, почту, сообщение и подтвердите согласие на обработку данных.', $form->ID );
	}
	$values = array();
	foreach ( array( 'NAME', 'EMAIL', 'MESSAGE', 'CONSENT' ) as $field ) {
		$values[ $field ] = trim( wp_unslash( $_POST[ $field ] ) );
	}
	$values['EMAIL'] = strtolower( $values['EMAIL'] );
	$key = 'zen_contact_lock_' . hash_hmac( 'sha256', $form->ID . ':' . wp_json_encode( $values ), wp_salt( 'nonce' ) );
	$now = time();
	$expires = $now + 10 * MINUTE_IN_SECONDS;
	// A unique option key is an atomic lock; only its expiry is stored, never form data.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d", $wpdb->esc_like( 'zen_contact_lock_' ) . '%', $now ) );
	$claimed = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $key, (string) $expires ) );
	if ( false === $claimed ) {
		zen_contact_reply( 'error', 'Не удалось начать отправку. Текст остался в форме; попробуйте ещё раз.', $form->ID );
	}
	if ( 0 === $claimed ) {
		zen_contact_reply( 'already_received', 'Это обращение уже отправлено или ещё обрабатывается. Повторно отправлять его не нужно.', $form->ID );
	}
	$zen_contact_request = array( 'key' => $key, 'expires' => $expires, 'saved' => false, 'mail_active' => false, 'mail_failed' => false );
	register_shutdown_function( 'zen_contact_release_unsaved' );
}
add_action( 'wp_ajax_hf_form_submit', 'zen_contact_guard', 5 );
add_action( 'wp_ajax_nopriv_hf_form_submit', 'zen_contact_guard', 5 );

/** An unsuccessful attempt must not prevent a retry; a saved lead keeps its lock. */
function zen_contact_release_unsaved() {
	global $wpdb, $zen_contact_request;
	if ( empty( $zen_contact_request ) || $zen_contact_request['saved'] ) {
		return;
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $zen_contact_request['key'], (string) $zen_contact_request['expires'] ) );
}

add_action( 'hf_process_form', static function ( $form, $submission ) {
	global $zen_contact_request;
	if ( ! zen_contact_form_matches( $form ) ) {
		return;
	}
	// HTML Forms does not stop when its first INSERT fails; do not send or clear a lost lead.
	if ( ! empty( $form->settings['save_submissions'] ) && empty( $submission->id ) ) {
		error_log( 'zen-contact: failed to save contact submission' );
		zen_contact_reply( 'storage_failed', 'Не удалось сохранить обращение. Текст остался в форме; попробуйте отправить ещё раз.', $form->ID );
	}
	if ( ! empty( $zen_contact_request ) ) {
		$zen_contact_request['saved'] = ! empty( $submission->id );
		$zen_contact_request['submission_id'] = (int) $submission->id;
	}
}, PHP_INT_MIN, 2 );

add_action( 'hf_process_form_action_email', static function ( $settings, $submission, $form ) {
	global $zen_contact_request;
	if ( zen_contact_form_matches( $form ) && ! empty( $zen_contact_request ) ) {
		$zen_contact_request['mail_active'] = true;
	}
}, 1, 3 );
add_action( 'hf_process_form_action_email', static function () {
	global $zen_contact_request;
	if ( ! empty( $zen_contact_request ) ) {
		$zen_contact_request['mail_active'] = false;
	}
}, PHP_INT_MAX );
add_filter( 'pre_wp_mail', static function ( $pre ) {
	global $zen_contact_request;
	if ( ! empty( $zen_contact_request['mail_active'] ) && null !== $pre && ! $pre ) {
		$zen_contact_request['mail_failed'] = true;
	}
	return $pre;
}, PHP_INT_MAX );
add_action( 'wp_mail_failed', static function () {
	global $zen_contact_request;
	if ( ! empty( $zen_contact_request['mail_active'] ) ) {
		$zen_contact_request['mail_failed'] = true;
	}
} );

add_filter( 'hf_form_response', static function ( $response, $form ) {
	global $zen_contact_request;
	if ( ! zen_contact_form_matches( $form ) || empty( $zen_contact_request ) ) {
		return $response;
	}
	if ( ! empty( $zen_contact_request['saved'] ) && $zen_contact_request['mail_failed'] ) {
		error_log( 'zen-contact: notification failed for saved submission ' . $zen_contact_request['submission_id'] );
		return array( 'error' => 'notification_failed', 'saved' => true, 'hide_form' => false, 'message' => array( 'type' => 'warning', 'text' => 'Обращение сохранено, но уведомление отправить не удалось. Повторно отправлять его не нужно: обращение доступно на сайте.' ) );
	}
	return $response;
}, 10, 2 );
add_filter( 'hf_form_message_success', static function ( $message, $form ) {
	return zen_contact_form_matches( $form ) ? 'Обращение получено. Ответ будет отправлен на указанную почту.' : $message;
}, 10, 2 );

add_filter( 'hf_form_html', static function ( $html, $form ) {
	if ( zen_contact_form_matches( $form ) ) {
		wp_enqueue_script( 'zen-contact-form', plugins_url( 'assets/zen-contact-form.js', ZEN_FILE ), array( 'html-forms' ), (string) filemtime( ZEN_DIR . 'assets/zen-contact-form.js' ), true );
	}
	return $html;
}, 10, 2 );
