<?php

defined( 'ABSPATH' ) || exit;

/**
 * 25-dic-2026: Plugin «Tu propio Gemini (BYOK)» para tiendas marca blanca.
 * Cifra la clave API del vendedor en _cvd_seller_gemini_key_enc usando CVD_Estudio_Vault (sodium/openssl).
 * Nunca devuelve la clave al navegador. Ejecuta las llamadas desde el servidor (sin VPN en Cuba).
 */
final class CVD_Seller_Gemini {

	private const META_KEY = '_cvd_seller_gemini_key_enc';
	private const API_BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';
	private const IMG_MODELS = array( 'gemini-2.5-flash-image', 'gemini-2.0-flash-exp-image-generation' );

	private static function vault_key(): string {
		if ( ! class_exists( 'CVD_Estudio_Vault' ) && is_readable( __DIR__ . '/class-cvd-estudio-core.php' ) ) {
			require_once __DIR__ . '/class-cvd-estudio-core.php';
		}
		$secret = defined( 'CVD_ESTUDIO_SECRET' ) ? (string) CVD_ESTUDIO_SECRET : wp_salt( 'auth' );
		return CVD_Estudio_Vault::derive_key( $secret );
	}

	private static function raw_key( int $seller_id ): ?string {
		$stored = (string) get_user_meta( $seller_id, self::META_KEY, true );
		if ( '' === $stored ) { return null; }
		return CVD_Estudio_Vault::decrypt( $stored, self::vault_key() );
	}

	public static function status( int $seller_id ): array {
		$raw = self::raw_key( $seller_id );
		return array(
			'connected' => null !== $raw && '' !== $raw,
			'last4'     => ( null !== $raw && strlen( $raw ) >= 4 ) ? substr( $raw, -4 ) : '',
		);
	}

	/** Guarda la clave cifrada tras comprobarla contra la API de Gemini. */
	public static function save_key( int $seller_id, string $key ) {
		$key = trim( $key );
		if ( ! class_exists( 'CVD_Estudio_Vault' ) && is_readable( __DIR__ . '/class-cvd-estudio-core.php' ) ) {
			require_once __DIR__ . '/class-cvd-estudio-core.php';
		}
		if ( ! CVD_Estudio_Vault::looks_like_key( $key ) ) {
			return new WP_Error( 'gemini_key', 'Esa clave no parece una API Key válida de Google AI Studio (empieza por AIza…).' );
		}
		$test = wp_remote_get(
			self::API_BASE . 'gemini-2.5-flash?key=' . rawurlencode( $key ),
			array( 'timeout' => 15, 'sslverify' => true )
		);
		if ( is_wp_error( $test ) ) {
			return new WP_Error( 'gemini_net', 'No se pudo conectar con Google AI Studio ahora. Inténtalo en unos segundos.' );
		}
		$code = (int) wp_remote_retrieve_response_code( $test );
		if ( $code < 200 || $code >= 300 ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $test ), true );
			$msg  = (string) ( $body['error']['message'] ?? '' );
			$st   = (string) ( $body['error']['status'] ?? '' );
			$human = class_exists( 'CVD_Estudio_Errors' )
				? CVD_Estudio_Errors::human( $code, $st, $msg, 'clave' )
				: 'Google rechazó esa clave. Revisa que esté copiada completa y sin espacios.';
			return new WP_Error( 'gemini_auth', $human );
		}
		$enc = CVD_Estudio_Vault::encrypt( $key, self::vault_key() );
		update_user_meta( $seller_id, self::META_KEY, $enc );
		return self::status( $seller_id );
	}

	public static function delete_key( int $seller_id ): void {
		delete_user_meta( $seller_id, self::META_KEY );
	}

	/**
	 * Genera una foto de estudio 1:1 sobre fondo blanco puro #FFFFFF a partir de un adjunto del vendedor.
	 * Devuelve ['id' => attachment_id, 'url' => url] sin añadirla automáticamente al producto (vista previa).
	 */
	public static function studio_photo( int $seller_id, int $attachment_id, string $product_title = '' ) {
		$key = self::raw_key( $seller_id );
		if ( ! $key ) {
			return new WP_Error( 'gemini_missing', 'Conecta primero tu clave gratuita de Gemini en Tienda → Tu propio Gemini.' );
		}
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! is_readable( $file ) ) {
			return new WP_Error( 'gemini_file', 'No encontramos la foto original del producto.' );
		}
		$bytes = file_get_contents( $file );
		if ( false === $bytes || strlen( $bytes ) < 100 ) {
			return new WP_Error( 'gemini_file', 'No se pudo leer la foto seleccionada.' );
		}
		$mime = (string) get_post_mime_type( $attachment_id ) ?: 'image/jpeg';
		$b64  = base64_encode( $bytes );

		$prompt = 'Create a clean, ultra-sharp commercial studio e-commerce product photograph of this exact product'
			. ( '' !== $product_title ? ' (' . $product_title . ')' : '' )
			. ' centered on a pure seamless solid white background (#FFFFFF). '
			. 'Keep the exact product shape, label text, colors, and proportions faithful to the input photo. '
			. 'Soft diffused studio lighting, subtle natural contact shadow underneath, square 1:1 composition, no props, no hands, no watermarks, no extra text.';

		$payload = array(
			'contents' => array(
				array(
					'parts' => array(
						array( 'text' => $prompt ),
						array( 'inlineData' => array( 'mimeType' => $mime, 'data' => $b64 ) ),
					),
				),
			),
			'generationConfig' => array(
				'responseModalities' => array( 'TEXT', 'IMAGE' ),
			),
		);

		$last_err = 'No se pudo generar la foto de estudio ahora.';
		foreach ( self::IMG_MODELS as $model ) {
			$res = wp_remote_post(
				self::API_BASE . $model . ':generateContent?key=' . rawurlencode( $key ),
				array(
					'timeout' => 55,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( $payload ),
				)
			);
			if ( is_wp_error( $res ) ) {
				$last_err = 'Tiempo de espera agotado con Gemini. Inténtalo de nuevo.';
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( $code < 200 || $code >= 300 ) {
				$msg = (string) ( $json['error']['message'] ?? '' );
				$st  = (string) ( $json['error']['status'] ?? '' );
				$last_err = class_exists( 'CVD_Estudio_Errors' )
					? CVD_Estudio_Errors::human( $code, $st, $msg, 'foto' )
					: 'Tu clave de Gemini devolvió un error (' . $code . ').';
				continue;
			}
			$parts = $json['candidates'][0]['content']['parts'] ?? array();
			foreach ( (array) $parts as $part ) {
				$inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
				if ( is_array( $inline ) && ! empty( $inline['data'] ) ) {
					$img_bin  = base64_decode( (string) $inline['data'] );
					$img_mime = (string) ( $inline['mimeType'] ?? $inline['mime_type'] ?? 'image/png' );
					$ext      = false !== strpos( $img_mime, 'jpeg' ) ? 'jpg' : 'png';
					$fname    = 'estudio-ia-' . $seller_id . '-' . time() . '.' . $ext;
					$upload   = wp_upload_bits( $fname, null, $img_bin );
					if ( ! empty( $upload['error'] ) ) {
						return new WP_Error( 'gemini_save', 'No se pudo guardar la imagen generada.' );
					}
					require_once ABSPATH . 'wp-admin/includes/image.php';
					$aid = wp_insert_attachment(
						array(
							'post_mime_type' => $img_mime,
							'post_title'     => sanitize_file_name( pathinfo( $fname, PATHINFO_FILENAME ) ),
							'post_status'    => 'inherit',
							'post_author'    => $seller_id,
						),
						$upload['file']
					);
					if ( is_wp_error( $aid ) || ! $aid ) {
						return new WP_Error( 'gemini_save', 'No se pudo registrar la foto generada.' );
					}
					wp_update_attachment_metadata( $aid, wp_generate_attachment_metadata( $aid, $upload['file'] ) );
					return array(
						'id'  => (int) $aid,
						'url' => (string) wp_get_attachment_image_url( (int) $aid, 'medium' ),
						'lg'  => (string) wp_get_attachment_image_url( (int) $aid, 'large' ),
					);
				}
			}
		}
		return new WP_Error( 'gemini_gen', $last_err );
	}
}
