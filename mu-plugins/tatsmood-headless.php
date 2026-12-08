<?php
/**
 * Plugin Name: Tatsmood – Tienda headless
 * Description: Conecta la tienda en Next.js con el checkout de WooCommerce: recibe el carrito desde Next.js, manda al cliente a las páginas de gracias/error de Next.js al terminar y redirige a Next.js el resto de páginas públicas de WordPress.
 * Version:     1.0.0
 *
 * Es un "must-use plugin": se carga siempre y no se puede desactivar desde el panel.
 *
 * Dirección de la web en Next.js: por defecto http://localhost:3000. En producción, añade en wp-config.php:
 *   define( 'TATSMOOD_FRONTEND_URL', 'https://tatsmood.com' );
 */

defined( 'ABSPATH' ) || exit;

function tatsmood_frontend_url( string $path = '/' ): string {
	$base = defined( 'TATSMOOD_FRONTEND_URL' ) ? TATSMOOD_FRONTEND_URL : 'http://localhost:3000';
	return untrailingslashit( $base ) . '/' . ltrim( $path, '/' );
}

/**
 * 1. Traspaso del carrito.
 * Next.js manda al cliente a /checkout/?session=<Cart-Token>. WooCommerce copia ese carrito
 * a una sesión normal del navegador, pero si el navegador ya tenía una copia de una visita anterior
 * la reutiliza aunque el carrito haya cambiado en Next.js. Para usar siempre el carrito actual,
 * ignoramos la cookie de sesión de WooCommerce en las peticiones que traen ?session=.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( is_admin() || empty( $_GET['session'] ) || ! is_string( $_GET['session'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$cookie = apply_filters( 'woocommerce_cookie', 'wp_woocommerce_session_' . COOKIEHASH );
		unset( $_COOKIE[ $cookie ] );
	},
	1
);

/**
 * 1b. WooCommerce redirige automáticamente el checkout a la página de carrito si lo ve
 * vacío. El carrito real llega poco después vía JavaScript (el bloque de Checkout pide
 * el carrito a la Store API usando el ?session=), así que desactivamos esa redirección
 * automática justo cuando venimos con ?session=: si no, WordPress nos manda fuera antes
 * de que el bloque tenga ocasión de cargar el carrito.
 */
add_filter(
	'woocommerce_checkout_redirect_empty_cart',
	static function ( $redirect ) {
		if ( ! empty( $_GET['session'] ) && is_string( $_GET['session'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		return $redirect;
	}
);

/**
 * 2. Final de la compra → páginas de Next.js.
 * Al llegar a «Pedido recibido» de WooCommerce, el cliente pasa a la web:
 *   - Pedido correcto (pagado o con el pago pendiente de confirmar): se vacía el carrito original
 *     de Next.js (la sesión de la que se copió el carrito) y se va a /order/thank-you.
 *   - Pago fallido: se conserva el carrito y se va a /order/error, con opción de reintentar el pago.
 * Se pasan el número y la clave del pedido; Next.js comprueba la clave antes de mostrar nada.
 */
add_action(
	'template_redirect',
	static function () {
		if ( ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) {
			return;
		}

		$order_id = absint( get_query_var( 'order-received' ) );
		$key      = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order    = $order_id ? wc_get_order( $order_id ) : false;

		if ( ! $order || ! $key || ! hash_equals( $order->get_order_key(), $key ) ) {
			wp_redirect( tatsmood_frontend_url( '/order/error' ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}

		$args = array(
			'order' => $order->get_id(),
			'key'   => rawurlencode( $order->get_order_key() ),
		);

		if ( $order->has_status( 'failed' ) ) {
			wp_redirect( add_query_arg( $args, tatsmood_frontend_url( '/order/error' ) ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}

		if ( WC()->session ) {
			$previous = WC()->session->get( 'previous_customer_id' );
			if ( is_string( $previous ) && str_starts_with( $previous, 't_' ) ) {
				WC()->session->delete_session( $previous );
				WC()->session->set( 'previous_customer_id', null );
			}
		}

		wp_redirect( add_query_arg( $args, tatsmood_frontend_url( '/order/thank-you' ) ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	},
	5
);

/**
 * 2b. Si el cliente cancela el pedido (p. ej. desde la pasarela de pago), va a la página de aviso de
 * Next.js en vez de al carrito de WordPress. El carrito de la web no se toca.
 */
add_action(
	'woocommerce_cancelled_order',
	static function () {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		wp_redirect( add_query_arg( 'reason', 'cancelled', tatsmood_frontend_url( '/order/error' ) ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}
);

/**
 * 2c. Volver atrás desde la página de gracias.
 * Tras pagar, el carrito queda vacío. Si el cliente pulsa «Atrás» en el navegador, este podría mostrar
 * la copia del checkout que tenía guardada (con el pedido antiguo y un error). Para evitarlo:
 *   - El checkout no se guarda en la caché de «Atrás/Adelante»: si el navegador lo restaura, se recarga.
 *   - Al cargarse con el carrito vacío, el checkout manda al cliente a la tienda de Next.js.
 */
add_action(
	'template_redirect',
	static function () {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() || is_checkout_pay_page() ) {
			return;
		}
		if ( ! empty( $_GET['session'] ) || ! WC()->cart || ! WC()->cart->is_empty() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		wp_redirect( tatsmood_frontend_url( '/store' ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	},
	4
);

add_action(
	'wp_head',
	static function () {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}
		echo "<script>window.addEventListener('pageshow',function(e){if(e.persisted){location.reload();}});</script>\n";
	},
	1
);

/**
 * 3. La parte pública de WordPress solo se usa para el checkout. Cualquier otra página
 * (portada, tienda, productos, colecciones, carrito…) redirige a la misma ruta en Next.js.
 */
add_action(
	'template_redirect',
	static function () {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_preview() || is_customize_preview() ) {
			return;
		}
		if ( function_exists( 'is_checkout' ) && ( is_checkout() || is_account_page() ) ) {
			return; // Checkout, pago de pedidos, "pedido recibido" y Mi cuenta se quedan en WordPress.
		}
		if ( isset( $_GET['wc-api'] ) || isset( $_GET['wc-ajax'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$path = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ) ?: '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			$path = '/store';
		} elseif ( function_exists( 'is_product_category' ) && is_product_category() ) {
			$path = '/store/' . get_queried_object()->slug;
		} elseif ( is_tax( 'collection' ) ) {
			$path = '/' . get_queried_object()->slug;
		} elseif ( function_exists( 'is_product' ) && is_product() ) {
			$path = '/product/' . get_post_field( 'post_name', get_queried_object_id() );
		} elseif ( function_exists( 'is_cart' ) && is_cart() ) {
			$path = '/';
		}

		// Con los parámetros de la URL (fbclid, utm_…): si un anuncio o el catálogo de Meta
		// enlaza a shop.tatsmood.com, la atribución llega intacta a la web.
		$query = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		wp_redirect( tatsmood_frontend_url( $path ) . ( '' !== $query ? '?' . $query : '' ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	},
	20
);

/**
 * 4. Enlaces de "Seguir comprando" / "Volver a la tienda" de WooCommerce → web en Next.js.
 */
add_filter( 'woocommerce_return_to_shop_redirect', static fn() => tatsmood_frontend_url( '/store' ) );
add_filter( 'woocommerce_continue_shopping_redirect', static fn() => tatsmood_frontend_url( '/store' ) );

/**
 * 5. Envío gratis: cuando el pedido tiene envío gratis, se ocultan los demás métodos de envío
 * (el cliente no tiene que elegir pagar un envío que le sale gratis). Si hay varias opciones
 * gratuitas (p. ej. recogida en tienda), se mantienen todas.
 */
add_filter(
	'woocommerce_package_rates',
	static function ( array $rates ): array {
		$free = array_filter( $rates, static fn( $rate ) => 'free_shipping' === $rate->get_method_id() );
		return $free ?: $rates;
	},
	100
);

/*
 * Webhooks al momento. Por defecto WooCommerce no envía el aviso al guardar: lo deja en
 * cola y lo manda en la siguiente visita a WordPress (WP-Cron), y el cambio tardaba
 * 30-40 s en verse en la web. Así se envía en el mismo guardado: guardar un producto tarda
 * una décima más, a cambio de que la web (que solo vacía su caché) lo muestre enseguida.
 */
add_filter( 'woocommerce_webhook_deliver_async', '__return_false' );

/**
 * 6. Vista previa de productos en la web de Next.js.
 * El botón «Vista previa» de un producto (también en borrador) abre la ficha con el diseño
 * real de la web, en /preview/product/<id>, en vez de la página de WordPress. El enlace va
 * firmado con TATSMOOD_REVALIDATE_SECRET (el mismo secreto que WC_WEBHOOK_SECRET en Next.js)
 * y caduca a las 24 h: sin la firma, nadie puede ver un borrador.
 * Enseña lo último guardado: en un producto ya publicado, guarda antes de previsualizar.
 */
add_filter(
	'preview_post_link',
	static function ( $link, $post ) {
		if ( ! $post instanceof WP_Post || 'product' !== $post->post_type || ! defined( 'TATSMOOD_REVALIDATE_SECRET' ) ) {
			return $link;
		}
		$expires = time() + DAY_IN_SECONDS;
		$token   = hash_hmac( 'sha256', "product:{$post->ID}:{$expires}", TATSMOOD_REVALIDATE_SECRET );
		return add_query_arg(
			array(
				'expires' => $expires,
				'token'   => $token,
			),
			tatsmood_frontend_url( '/preview/product/' . $post->ID )
		);
	},
	20,
	2
);

/**
 * 7. Meta (Facebook/Instagram): píxel y catálogo con la web de Next.js.
 *
 * El catálogo lo sincroniza el plugin «Meta for WooCommerce». Para que los eventos del
 * píxel de la web (ViewContent, AddToCart: components/MetaPixel.tsx en Next.js) se emparejen
 * con los productos del catálogo, Next.js necesita el mismo identificador que usa el plugin
 * para cada producto («retailer id»: «SKU_id» o «wc_post_id_id»). Se lo damos ya calculado
 * en la API de WooCommerce (campo «meta_content_id», en productos y en variaciones).
 */
function tatsmood_meta_content_id( $product ): string {
	if ( ! $product instanceof WC_Product ) {
		return '';
	}
	// La misma función que usa el plugin, si está activo (así coincide siempre).
	if ( class_exists( 'WC_Facebookcommerce_Utils' ) && method_exists( 'WC_Facebookcommerce_Utils', 'get_fb_retailer_id' ) ) {
		return (string) WC_Facebookcommerce_Utils::get_fb_retailer_id( $product );
	}
	$sku = (string) $product->get_sku();
	return '' !== $sku ? $sku . '_' . $product->get_id() : 'wc_post_id_' . $product->get_id();
}

foreach ( array( 'woocommerce_rest_prepare_product_object', 'woocommerce_rest_prepare_product_variation_object' ) as $tatsmood_hook ) {
	add_filter(
		$tatsmood_hook,
		static function ( $response, $product ) {
			if ( $response instanceof WP_REST_Response ) {
				$response->data['meta_content_id'] = tatsmood_meta_content_id( $product );
			}
			return $response;
		},
		20,
		2
	);
}

/*
 * Enlaces del catálogo de Meta a la ficha en la web (tatsmood.com/product/…), no a
 * shop.tatsmood.com: el anuncio lleva directo a la página buena, sin redirección.
 * (Si el plugin no aplicara este filtro, la redirección del apartado 3 lleva igualmente
 * a la ficha, ahora con los parámetros del anuncio.)
 */
add_filter(
	'facebook_for_woocommerce_integration_prepare_product',
	static function ( $data, $id = 0 ) {
		$product = wc_get_product( $id );
		if ( is_array( $data ) && $product ) {
			$parent      = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
			$data['url'] = tatsmood_frontend_url( '/product/' . ( $parent ? $parent->get_slug() : $product->get_slug() ) );
		}
		return $data;
	},
	20,
	2
);

/*
 * AddToCart sin duplicar. El carrito de la web se llena desde el servidor de Next.js por la
 * Store API (con la cabecera «Cart-Token»), y en ese momento el plugin de Meta mandaría su
 * propio AddToCart desde el servidor, sin los datos del visitante (cookie _fbp, navegador…).
 * El AddToCart bueno ya lo manda el píxel desde el navegador en la web, así que el del
 * plugin se quita solo en esas peticiones. En el checkout de WordPress no se toca nada:
 * InitiateCheckout y Purchase siguen siendo del plugin.
 */
add_action(
	'woocommerce_add_to_cart',
	static function () {
		$uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( empty( $_SERVER['HTTP_CART_TOKEN'] ) || false === strpos( $uri, '/wc/store/' ) ) {
			return;
		}
		global $wp_filter;
		if ( empty( $wp_filter['woocommerce_add_to_cart'] ) ) {
			return;
		}
		foreach ( $wp_filter['woocommerce_add_to_cart']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$fn = $callback['function'];
				if ( is_array( $fn ) && 'inject_add_to_cart_event' === ( $fn[1] ?? '' ) ) {
					remove_action( 'woocommerce_add_to_cart', $fn, $priority );
				}
			}
		}
	},
	1
);

/*
 * Píxel de Meta en el checkout, solo con permiso. El banner de cookies está en la web
 * (tatsmood.com) y guarda la elección en la cookie «tm_consent» para todo el dominio, así
 * que aquí se lee la misma: sin permiso de cookies de publicidad («targeting»), el plugin de
 * Meta no carga el píxel ni manda eventos (tampoco por la API de conversiones).
 */
function tatsmood_has_ad_consent(): bool {
	if ( empty( $_COOKIE['tm_consent'] ) || ! is_string( $_COOKIE['tm_consent'] ) ) {
		return false;
	}
	$consent = json_decode( wp_unslash( $_COOKIE['tm_consent'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	return is_array( $consent ) && ! empty( $consent['targeting'] );
}

add_filter(
	'facebook_for_woocommerce_integration_pixel_enabled',
	static function ( $enabled ) {
		// En el admin y en las tareas programadas no se toca. En el resto (también las
		// peticiones del checkout a la API, que llevan las cookies del navegador) manda el permiso.
		if ( is_admin() || wp_doing_cron() ) {
			return $enabled;
		}
		return $enabled && tatsmood_has_ad_consent();
	},
	20
);
