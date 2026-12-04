<?php
/**
 * Plugin Name: Tatsmood – Correo por SMTP
 * Description: Envía todos los correos de WordPress (pedidos de WooCommerce, contraseñas…) a través de un buzón real por SMTP (p. ej. Gmail), para que lleguen a la bandeja de entrada y no a spam.
 *
 * Se activa solo si wp-config.php tiene los datos del buzón (nunca en el repositorio):
 *   define( 'TATSMOOD_SMTP_USER', 'cuenta@gmail.com' );
 *   define( 'TATSMOOD_SMTP_PASS', 'xxxxxxxxxxxxxxxx' );  // Gmail: «contraseña de aplicación», no la de la cuenta
 * Opcionales (por defecto, Gmail):
 *   define( 'TATSMOOD_SMTP_HOST', 'smtp.gmail.com' );
 *   define( 'TATSMOOD_SMTP_PORT', 587 );                // 587 = STARTTLS; 465 = SSL
 *
 * Los correos salen desde TATSMOOD_SMTP_USER (Gmail no deja usar otra dirección) con el nombre de
 * remitente que ya traiga el correo (WooCommerce: el de sus ajustes) o, si no, el de la web.
 * Las respuestas van a quien corresponda: los correos al cliente llevan «Responder a»
 * tatsmood@gmail.com (themes/tatsmood-headless/emails.php) y los avisos a la tienda, al cliente.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'TATSMOOD_SMTP_USER' ) || ! defined( 'TATSMOOD_SMTP_PASS' ) || ! TATSMOOD_SMTP_USER || ! TATSMOOD_SMTP_PASS ) {
	return;
}

add_action(
	'phpmailer_init',
	static function ( $phpmailer ) {
		$port = defined( 'TATSMOOD_SMTP_PORT' ) ? (int) TATSMOOD_SMTP_PORT : 587;

		$phpmailer->isSMTP();
		$phpmailer->Host       = defined( 'TATSMOOD_SMTP_HOST' ) ? (string) TATSMOOD_SMTP_HOST : 'smtp.gmail.com';
		$phpmailer->Port       = $port;
		$phpmailer->SMTPAuth   = true;
		$phpmailer->SMTPSecure = 465 === $port ? 'ssl' : 'tls';
		$phpmailer->Username   = (string) TATSMOOD_SMTP_USER;
		$phpmailer->Password   = (string) TATSMOOD_SMTP_PASS;
		$phpmailer->Timeout    = 20;

		// Remitente: el buzón (si no, Gmail lo cambia o lo marca), con el nombre que ya tuviera.
		$name = trim( (string) $phpmailer->FromName );
		if ( '' === $name || 'WordPress' === $name ) {
			$name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		}
		$phpmailer->setFrom( (string) TATSMOOD_SMTP_USER, $name, false );
		$phpmailer->Sender = (string) TATSMOOD_SMTP_USER;
	},
	99
);

// Si un correo no sale, el motivo queda en el registro de errores de PHP (sin la contraseña).
add_action(
	'wp_mail_failed',
	static function ( WP_Error $error ) {
		error_log( 'Tatsmood – correo no enviado: ' . $error->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
);
