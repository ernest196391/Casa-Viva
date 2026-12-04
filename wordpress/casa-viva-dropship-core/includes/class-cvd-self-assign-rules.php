<?php

defined( 'ABSPATH' ) || exit;

/**
 * Autoasignación de un mensajero (4-dic-2026, #6991 Ale/Isabel/Pedri; Ernesto t72s836: «Sí, prepárame esos cambios»).
 *
 * Reglas puras (sin base de datos) para:
 *  1) Checkout: un mensajero aprobado que hace su propio vale puede elegirse A SÍ MISMO como mensajero.
 *     Las gestoras, influencers y administradores siguen viendo la lista completa, igual que antes.
 *  2) VivaBot «Me lo asigno #N»: en una venta directa (sin gestora) vale solo si quien escribe es mensajero
 *     aprobado, solo para sí mismo y solo si la carrera sigue libre. Los pedidos de gestora no cambian.
 */
final class CVD_Self_Assign_Rules {

	/**
	 * Qué selector de mensajero ve quien compra.
	 * → 'full' (lista completa, como siempre) | 'self' (solo «yo mismo») | 'none' (no ve selector).
	 */
	public static function checkout_mode( bool $logged_in, bool $team_role, bool $admin, bool $approved_seller, bool $approved_messenger ): string {
		if ( ! $logged_in || ! $team_role ) { return 'none'; }
		if ( $admin || $approved_seller ) { return 'full'; }
		if ( $approved_messenger ) { return 'self'; }
		return 'none';
	}

	/**
	 * ¿Se acepta el mensajero enviado en el checkout? En modo «self» solo vale su propio usuario.
	 */
	public static function checkout_choice_allowed( string $mode, int $chosen_id, int $user_id ): bool {
		if ( 'full' === $mode ) { return $chosen_id > 0; }
		if ( 'self' === $mode ) { return $chosen_id > 0 && $chosen_id === $user_id; }
		return false;
	}

	/**
	 * «Me lo asigno» dicho por un mensajero sobre una VENTA DIRECTA (el pedido no es de una gestora).
	 *
	 * $s = [
	 *   'role'            => 'mensajero' | 'gestora',
	 *   'messenger_ok'    => bool  (el número es de un mensajero aprobado),
	 *   'block'           => '' | 'test_order' | 'not_open' | 'too_late',
	 *   'delivery'        => estado de mensajería (unassigned|offered|assigned|accepted|...),
	 *   'holder'          => id del mensajero que tiene la carrera (0 = nadie),
	 *   'me'              => id del mensajero que escribe,
	 *   'pickup'          => bool,
	 * ]
	 * → acción: 'not_gestora_order' | 'not_messenger' | <block> | 'yours' | 'taken' | 'pickup'
	 *           | 'direct' (sin salir: asignar directo) | 'claim' (oferta abierta: cogerla como un «Yo») | 'too_late'
	 */
	public static function direct_sale_action( array $s ): string {
		if ( 'gestora' === ( $s['role'] ?? '' ) ) { return 'not_gestora_order'; } // una gestora que nombra a otro: como antes
		if ( empty( $s['messenger_ok'] ) ) { return 'not_messenger'; }
		if ( '' !== (string) ( $s['block'] ?? '' ) ) { return (string) $s['block']; }
		$me     = (int) ( $s['me'] ?? 0 );
		$holder = (int) ( $s['holder'] ?? 0 );
		if ( $me && $holder === $me ) { return 'yours'; }
		if ( $holder ) { return 'taken'; }
		if ( ! empty( $s['pickup'] ) ) { return 'pickup'; }
		$delivery = (string) ( $s['delivery'] ?? '' );
		if ( 'unassigned' === $delivery ) { return 'direct'; }
		if ( 'offered' === $delivery ) { return 'claim'; }
		return 'too_late';
	}

	/**
	 * Simulación en seco del reparto 1 minuto después de la compra (CVD_Delivery::dispatch_ready), sin «en los dos».
	 * → 'direct' (asignación directa al elegido) | 'offer' (oferta abierta: suena en Pa'llá).
	 */
	public static function dispatch_outcome( int $preferred_id, bool $preferred_still_approved ): string {
		return ( $preferred_id > 0 && $preferred_still_approved ) ? 'direct' : 'offer';
	}
}
