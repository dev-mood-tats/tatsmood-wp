<?php
/**
 * Correos de WooCommerce con el estilo de la web.
 *
 * No se sobrescriben las plantillas de WooCommerce (así siguen actualizándose solas): se
 * añade CSS encima del suyo («woocommerce_email_styles», que WooCommerce pasa a estilos en
 * línea antes de enviar) y se ajustan un par de detalles con filtros.
 * - Inter Tight (en Gmail/Outlook, que no cargan fuentes externas, Helvetica/Arial).
 * - Jerarquía de tamaños (22 / 15 / 13 / 11px), sin negritas; título e introducción centrados,
 *   el resto a la izquierda; líneas finas #e9e5e5.
 * - Fotos de producto en vertical (4:5), como en la web.
 * - Pie con enlaces a la tienda y redes ({shop_url} = la web en Next.js).
 * Colores, logo y texto del pie: WooCommerce → Ajustes → Correos electrónicos.
 */

defined( 'ABSPATH' ) || exit;

const TATSMOOD_EMAIL_FONT = "'Inter Tight', 'Helvetica Neue', Helvetica, Arial, sans-serif";

/** Fuente de la web (la cargan Apple Mail, iOS y la mayoría de apps; el resto usa Helvetica/Arial). */
add_action(
	'woocommerce_email_header',
	static function () {
		echo '<link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@300;400&display=swap" rel="stylesheet" type="text/css">';
	},
	1
);

add_filter(
	'woocommerce_email_styles',
	static function ( $css ) {
		$font = TATSMOOD_EMAIL_FONT;
		$line = '#e9e5e5';
		return $css . "
#template_header, #body_content_inner, .text, .address-title, .order-item-data, .email-logo-text,
#template_footer #credit, #body_content table td td.email-additional-content, h1, h2, h3 {
	font-family: {$font};
}

/* Tamaños: título 22px · subtítulos 15px · texto (también el total) 13px · detalles 11px. */
#body_content_inner, .td, .address, .text, .order-item-data {
	color: #000000;
	font-size: 13px;
	font-weight: 300;
	line-height: 19px;
}
#template_header { font-weight: 300; }
#template_header_image { padding: 40px 32px 0; }
/* Logo (assets/logo-email.png, a 2x): 130px de ancho, nítido en pantallas retina. */
#template_header_image img { width: 130px; max-width: 130px; height: auto; }
#header_wrapper { padding: 32px 32px 0; }
h1, #header_wrapper h1 {
	font-size: 22px;
	font-weight: 400;
	letter-spacing: -0.2px;
	line-height: 28px;
	text-align: center;
}
h2, h3 {
	font-size: 15px;
	font-weight: 400;
	line-height: 20px;
	margin: 0 0 6px;
	text-align: left;
}
h2.email-order-detail-heading span,
h2.email-order-detail-heading span a {
	display: block;
	color: #000000;
	font-size: 11px;
	font-weight: 300;
	line-height: 16px;
}
/* Todo el texto en grosor fino (300), como en la web; solo los títulos van a 400. Con
   !important porque WooCommerce pone «font-weight: normal/bold» en línea en algunas celdas. */
#body_content td, #body_content th, #body_content p, #body_content li, #body_content span,
#body_content address, #body_content strong, #body_content b, #body_content a,
#body_content .order-item-data h3, #body_content h3.wc-product-name { font-weight: 300 !important; }
/* Títulos pequeños (cabecera de la tabla, «Customer note», direcciones): 400, como los grandes. */
#body_content .email-order-details thead th, #body_content b.address-title,
#body_content .order-customer-note b, #body_content #addresses h2 { font-weight: 400 !important; }
#body_content .email-order-details thead th { font-size: 11px; }
#body_content .email-order-details .order-totals-total th,
#body_content .email-order-details .order-totals-total td {
	font-size: 13px;
	font-weight: 300;
}
.email-order-item-meta, #body_content td ul.wc-item-meta { font-size: 11px; line-height: 16px; color: #000000; }
.email-order-item-thumbnail img { width: 48px; height: auto; }

/* Centrados: el título, la introducción («Hi John, …»), «Order summary» con el número de
   pedido y el pie. A la izquierda: la tabla del pedido, la nota del cliente, las direcciones y el texto final. */
.email-introduction, .email-introduction p, #template_footer #credit,
#body_content h2.email-order-detail-heading, h2.email-order-detail-heading span { text-align: center; }
/* Aire entre «Order summary» y la tabla de productos. */
#body_content h2.email-order-detail-heading { margin-bottom: 24px; }
h2, h3, #body_content .email-additional-content p, .email-additional-content-aligned p,
.address, .address-title, #addresses td, #addresses h2 { text-align: left; }
#body_content p { margin: 0 0 12px; }
#body_content .email-order-details td p, .order-item-data, .order-item-data td, .order-item-data p { text-align: left; }
.order-item-data h3, h3.wc-product-name { font-size: 13px; line-height: 19px; margin: 0; text-align: left; }

/* Líneas finas como en la web. WooCommerce añade además un <hr> bajo cada tabla (salían
   dos líneas seguidas): fuera. */
#body_content hr { display: none !important; }
.hr { border-bottom: 1px solid {$line}; opacity: 1; }
#body_content .email-order-details tbody tr:last-child td,
#body_content .email-order-details .order-totals-last td,
#body_content .email-order-details .order-totals-last th,
#body_content .email-order-details .order-customer-note td,
#template_footer #credit { border-color: {$line}; }
#body_content .email-order-details .order-customer-note td { text-align: left; }
#addresses { margin-top: 24px; }
/* Totales: la primera fila (Subtotal) con el mismo aire por arriba que la nota del cliente
   (24px); WooCommerce le pone solo 5px y quedaba pegada a la línea de los productos. */
#body_content .email-order-details .order-totals-subtotal th,
#body_content .email-order-details .order-totals-subtotal td { padding-top: 24px !important; }

/* Enlaces sin subrayar (en negro y con el mismo grosor que el texto). */
a, .link { color: #000000; font-weight: 300; text-decoration: none !important; }
/* Pie (enlaces a la tienda, Instagram y TikTok): mismo tamaño que el resto del texto. */
#template_footer #credit { font-size: 13px; font-weight: 300; line-height: 19px; }
#template_footer #credit a { color: #000000; }
";
	}
);

/** Fotos de producto del pedido en su proporción (4:5 en la web), no recortadas en cuadrado. */
add_filter(
	'woocommerce_order_item_thumbnail',
	static function ( $image, $item ) {
		$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
		$id      = $product ? (int) $product->get_image_id() : 0;
		if ( ! $id && $product && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$id     = $parent ? (int) $parent->get_image_id() : 0;
		}
		if ( ! $id ) {
			return $image;
		}
		$src = function_exists( 'tatsmood_thumb_url' ) ? tatsmood_thumb_url( $id, 'medium' ) : wp_get_attachment_image_url( $id, 'medium' );
		return sprintf( '<img src="%s" alt="" width="48" style="width:48px;height:auto;display:block;border:0;" />', esc_url( $src ) );
	},
	10,
	2
);

/** {shop_url} en los textos de los correos (p. ej. el pie): la web en Next.js, no WordPress. */
function tatsmood_email_shop_url( $string ) {
	$url = function_exists( 'tatsmood_theme_frontend_url' ) ? tatsmood_theme_frontend_url( '/' ) : home_url( '/' );
	return str_replace( '{shop_url}', untrailingslashit( $url ), (string) $string );
}
add_filter( 'woocommerce_email_format_string', 'tatsmood_email_shop_url' );
add_filter( 'woocommerce_email_footer_text', 'tatsmood_email_shop_url', 20 );

/** El logo del correo enlaza a la web (tatsmood.com), no al WordPress (shop.tatsmood.com). */
add_filter(
	'woocommerce_email_header_image_url',
	static fn() => function_exists( 'tatsmood_theme_frontend_url' ) ? tatsmood_theme_frontend_url( '/' ) : home_url( '/' )
);

/**
 * Logo de los correos: versión con el interior del óvalo en blanco y un borde blanco fino
 * (assets/logo-email.png, a 2x). El logo normal es negro sobre transparente y, con el modo
 * oscuro (Gmail, Apple Mail…), el fondo se vuelve oscuro y el logo casi no se ve; las apps
 * de correo no cambian los colores de las imágenes, así que esta versión se ve igual en
 * claro y en oscuro. Sustituye a la imagen elegida en WooCommerce → Ajustes → Correos.
 */
add_filter(
	'pre_option_woocommerce_email_header_image',
	static fn() => get_theme_file_uri( 'assets/logo-email.png' )
);

/**
 * Correos siempre en claro (fondo blanco, texto negro), también con el modo oscuro activado:
 * se declara que el correo solo tiene versión clara («color-scheme: light only»). Lo respetan
 * Apple Mail (Mac, iPhone, iPad), Outlook para Mac y otros; Gmail web ya los enseña en claro.
 * Las apps de Gmail no dejan forzarlo y aplican su propio modo oscuro: para esos casos el logo
 * lleva el óvalo relleno de blanco (assets/logo-email.png), que se lee bien igualmente.
 *
 * Se añade al <head> del correo ya terminado («woocommerce_mail_content», después de que
 * WooCommerce pase los estilos a línea).
 */
add_filter(
	'woocommerce_mail_content',
	static function ( $message ) {
		if ( ! is_string( $message ) || false === stripos( $message, '</head>' ) ) {
			return $message;
		}
		$head = '<meta name="color-scheme" content="light only"><meta name="supported-color-schemes" content="light">'
			. '<style>:root { color-scheme: light only; supported-color-schemes: light; }</style>';
		return preg_replace( '~</head>~i', $head . '</head>', $message, 1 );
	}
);

/**
 * Respuestas de los clientes a tatsmood@gmail.com.
 *
 * Los correos salen con el remitente de WooCommerce → Ajustes → Correos (una dirección del
 * dominio, p. ej. noreply@tatsmood.com: así los aceptan mejor Gmail y Outlook), pero si el
 * cliente pulsa «Responder», le escribe a Tat en su Gmail. Solo en los correos al cliente:
 * en los avisos a la tienda (nuevo pedido…) WooCommerce ya pone el correo del cliente.
 */
const TATSMOOD_REPLY_TO = 'tatsmood@gmail.com';

add_filter(
	'woocommerce_email_headers',
	static function ( $headers, $email_id, $object, $email = null ) {
		if ( ! $email instanceof WC_Email || ! $email->is_customer_email() ) {
			return $headers;
		}
		$headers = preg_replace( '/^Reply-To:.*(\r?\n)?/mi', '', (string) $headers );
		return $headers . 'Reply-To: tatsmood <' . TATSMOOD_REPLY_TO . ">\r\n";
	},
	20,
	4
);
