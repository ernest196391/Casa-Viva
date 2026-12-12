<?php
// Sin ABSPATH a propósito: reglas puras, se prueban con php CLI (tests/ventana-yo-rules.test.php).
if ( defined( 'ABSPATH' ) === false && ! defined( 'CVD_VENTANA_TEST' ) ) { exit; }

/**
 * Ventana de 10 s para coger carreras (9-dic-2026, Ernesto t95u: regla provisional hasta la encuesta y la app nueva).
 * El «Yo» del grupo y «La cojo» de Pa'llá se apuntan como candidatos con su hora; al cerrar la ventana gana el de mejor
 * puntuación: 50 % rapidez (orden de llegada) + 50 % cumplimiento de los últimos 14 días. Empate → el primero.
 * Los demás quedan en orden como reserva. Reglas puras: sin WordPress ni base de datos.
 */
final class CVD_Ventana_Yo_Rules {
	/** Cumplimiento 0..1 con suavizado: sin historial = 0,5 (neutral). */
	public static function reliability( int $delivered, int $released, int $failed = 0 ): float {
		return ( $delivered + 1 ) / ( $delivered + $released + $failed + 2 );
	}

	/** Rapidez 0..1 por orden de llegada: el 1.º = 1, el último de n = 1/n. */
	public static function speed( int $index, int $n ): float {
		return $n <= 1 ? 1.0 : 1.0 - ( $index / $n );
	}

	/** Estado vacío de una oferta (se reinicia si la oferta cambió: nueva oferta = nueva ventana). */
	public static function fresh( string $offered_at ): array {
		return array( 'offered' => $offered_at, 'cands' => array(), 'result' => null, 'seq' => 0 );
	}

	/** Apunta un candidato (uno por mensajero; repetir no cambia su hora). Devuelve el estado nuevo. */
	public static function register( array $state, array $cand ): array {
		foreach ( $state['cands'] as $c ) { if ( (int) $c['user'] === (int) $cand['user'] ) { return $state; } }
		$state['seq'] = (int) ( $state['seq'] ?? 0 ) + 1;
		$cand['seq'] = $state['seq'];
		$state['cands'][] = $cand;
		return $state;
	}

	/** ¿Qué toca? open (se apunta) | resolve (cerró con candidatos sin decidir) | resolved | none (sin candidatos: lo de siempre). */
	public static function phase( array $state, float $now, float $end ): string {
		if ( ! empty( $state['result'] ) ) { return 'resolved'; }
		if ( $now < $end ) { return 'open'; }
		return $state['cands'] ? 'resolve' : 'none';
	}

	/**
	 * Orden final. $rel = [ user_id => 0..1 ]. Cada candidato: user, at (segundos con decimales), seq.
	 * → lista ordenada con 'score', 'speed', 'rel' (mejor primero; empate: el que llegó antes).
	 */
	public static function rank( array $cands, array $rel ): array {
		usort( $cands, static fn( $a, $b ) => ( $a['at'] <=> $b['at'] ) ?: ( $a['seq'] <=> $b['seq'] ) );
		$n = count( $cands );
		foreach ( $cands as $i => &$c ) {
			$c['speed'] = self::speed( $i, $n );
			$c['rel'] = isset( $rel[ $c['user'] ] ) ? (float) $rel[ $c['user'] ] : 0.5;
			$c['score'] = round( 0.5 * $c['speed'] + 0.5 * $c['rel'], 6 );
			$c['arrival'] = $i;
		}
		unset( $c );
		usort( $cands, static fn( $a, $b ) => ( $b['score'] <=> $a['score'] ) ?: ( $a['arrival'] <=> $b['arrival'] ) );
		return $cands;
	}

	/** Hora del «Yo» del grupo: la de WhatsApp (segundos enteros) + 0,5; nunca en el futuro ni antes de la oferta. */
	public static function group_time( ?float $wa_ts, float $now, float $start ): float {
		if ( ! $wa_ts ) { return $now; }
		$t = $wa_ts + 0.5;
		if ( $t > $now ) { $t = $now; }
		if ( $t < $start - 5 ) { $t = $now; }
		return $t;
	}
}
