<?php

defined( 'ABSPATH' ) || exit;

/**
 * Encuesta «Las reglas de Pa'llá las ponen los mensajeros» (9-dic-2026). Definición para CVD_Survey.
 * Otro comercio: copiar este archivo, cambiar slug, textos, roster/verify y preguntas, y añadir su definición con el filtro.
 */
final class CVD_Survey_Mensajeros_Def {
	public const SLUG = 'mensajeros';
	public const VERSION = '2026-12-09';

	public static function register(): void {
		add_filter( 'cvd_survey_definitions', array( __CLASS__, 'add' ) );
	}

	public static function add( $defs ): array {
		$defs = is_array( $defs ) ? $defs : array();
		$defs[ self::SLUG ] = self::definition();
		return $defs;
	}

	/** Mensajeros aprobados. id => nombre, si tiene móvil guardado, y si por defecto no cuenta (administradores, tienda, pruebas). */
	public static function roster(): array {
		$out = array();
		if ( ! class_exists( 'CVD_Registration' ) ) { return $out; }
		foreach ( get_users( array( 'role' => 'cvd_messenger', 'number' => 500 ) ) as $u ) {
			if ( 'approved' !== CVD_Registration::status_for( $u, 'mensajero' ) ) { continue; }
			$roles = (array) $u->roles;
			$out[ (int) $u->ID ] = array(
				'name' => trim( (string) $u->display_name ),
				'tel_ok' => '' !== self::movil( $u ),
				'excl_default' => in_array( 'administrator', $roles, true ) || in_array( 'cvd_clerk', $roles, true ) || false !== stripos( (string) $u->display_name, '(prueba)' ),
			);
		}
		return $out;
	}

	private static function movil( WP_User $u ): string {
		$m = class_exists( 'CVD_Palla_Entrar' ) ? (string) CVD_Palla_Entrar::movil_de( $u ) : '';
		return preg_replace( '/\D/', '', $m );
	}

	/** 1 = las 4 últimas cifras coinciden, 0 = no, -1 = esa persona no tiene móvil guardado. El número nunca sale del servidor. */
	public static function verify( int $uid, string $last4 ): int {
		$u = get_userdata( $uid );
		if ( ! $u ) { return 0; }
		$m = self::movil( $u );
		if ( strlen( $m ) < 4 ) { return -1; }
		return hash_equals( substr( $m, -4 ), $last4 ) ? 1 : 0;
	}

	private static function o( string $key, string $label, bool $text = false ): array { return $text ? array( 'key' => $key, 'label' => $label, 'text' => true ) : array( 'key' => $key, 'label' => $label ); }

	public static function definition(): array {
		$o = array( __CLASS__, 'o' );
		return array(
			'slug' => self::SLUG,
			'path' => 'encuesta-mensajeros',
			'version' => self::VERSION,
			'anonymous' => true, // 9-dic (Ernesto t97u): abierta a cualquiera, sin nombre ni código. Quitar esta línea vuelve al modo con identificación (lista + 4 cifras / enlace personal).
			'optional_ids' => array( 'q1_0' ), // preguntas que no cuentan como «contestó algo»
			'title' => 'Las reglas de Pa\'llá las ponemos entre todos',
			'intro' => 'Vamos a repartir las carreras solo por la app Pa\'llá y el grupo quedará para avisos. Ernesto no quiere poner las reglas solo: las ponen ustedes. Son unas 35 preguntas de marcar, como 5 minutos. No hay respuestas buenas ni malas.',
			'thanks' => '¡Gracias! 💛 Cuando contesten todos, Ernesto lee los resultados y hacemos las reglas con lo que ustedes dijeron. Si quieres cambiar algo, vuelve a abrir este enlace desde este teléfono.',
			'closed_text' => 'La encuesta de mensajeros todavía no está abierta. Vuelve a abrir este enlace cuando Ernesto avise en el grupo.',
			'roster' => array( __CLASS__, 'roster' ),
			'verify' => array( __CLASS__, 'verify' ),
			'sections' => array(
				array( 'id' => 's1', 'title' => '1. Sobre ti y la app', 'intro' => 'Para entender cómo trabajas hoy.', 'questions' => array(
					array( 'id' => 'q1_0', 'type' => 'text', 'short' => true, 'label' => 'Tu nombre (solo si quieres; puedes dejarlo vacío)', 'placeholder' => 'Opcional' ),
					array( 'id' => 'q1_1', 'type' => 'single', 'label' => '¿Cuántos días a la semana haces carreras?', 'required' => true, 'options' => array( $o( 'd12', '1 o 2 días' ), $o( 'd34', '3 o 4 días' ), $o( 'd56', '5 o 6 días' ), $o( 'd7', 'Todos los días' ) ) ),
					array( 'id' => 'q1_2', 'type' => 'single', 'label' => '¿Cuánto usas hoy la app Pa\'llá?', 'options' => array( $o( 'todo', 'Todos los días' ), $o( 'aveces', 'A veces' ), $o( 'poco', 'Casi no la uso' ), $o( 'no', 'No la tengo instalada' ) ) ),
					array( 'id' => 'q1_3', 'type' => 'single', 'label' => '¿Cómo te va con la app en tu teléfono?', 'options' => array( $o( 'bien', 'Va bien' ), $o( 'lenta', 'A veces va lenta o se traba' ), $o( 'datos', 'Me gastan muchos datos' ), $o( 'nopuedo', 'No puedo instalarla o abrirla' ) ) ),
				) ),
				array( 'id' => 's2', 'title' => '2. Cómo se asigna una carrera', 'intro' => 'Cuando sale una carrera nueva, ¿quién se la queda?', 'questions' => array(
					array( 'id' => 'q2_1', 'type' => 'single', 'label' => '¿Cómo debe decidirse quién se queda la carrera?', 'required' => true, 'options' => array(
						$o( 'primero', 'El primero que toca (el más rápido)' ),
						$o( 'ventana_puntos', 'Hay unos segundos para apuntarse y gana el de mejor puntuación' ),
						$o( 'ventana_menos', 'Hay unos segundos para apuntarse y gana el que lleva menos carreras hoy' ),
						$o( 'rotacion', 'Por turnos: le toca a uno y luego al siguiente' ),
						$o( 'cercano', 'El que está más cerca de la tienda' ),
						$o( 'otra', 'Otra manera', true ) ) ),
					array( 'id' => 'q2_2', 'type' => 'single', 'label' => 'Si hay unos segundos para apuntarse, ¿cuántos?', 'options' => array( $o( 's10', '10 segundos' ), $o( 's20', '20 segundos' ), $o( 's30', '30 segundos' ), $o( 's60', '1 minuto' ), $o( 'sin', 'Sin tiempo: el primero que toca' ) ) ),
					array( 'id' => 'q2_3', 'type' => 'single', 'label' => 'Si dos se apuntan igual, ¿quién gana?', 'options' => array( $o( 'primero', 'El que se apuntó primero' ), $o( 'menos', 'El que lleva menos carreras hoy' ), $o( 'puntos', 'El de mejor puntuación' ), $o( 'sorteo', 'Un sorteo' ) ) ),
					array( 'id' => 'q2_4', 'type' => 'text', 'label' => '¿Algo más sobre cómo se debe asignar?' ),
				) ),
				array( 'id' => 's3', 'title' => '3. Puntuación', 'intro' => 'La puntuación decide quién tiene prioridad. ¿Qué debe sumar?', 'questions' => array(
					array( 'id' => 'q3_1', 'type' => 'multi', 'max' => 5, 'label' => '¿Qué debe dar puntos? (elige lo más importante)', 'required' => true, 'options' => array(
						$o( 'rapidez', 'Apuntarse rápido' ), $o( 'tiempo', 'Entregar a tiempo' ), $o( 'nosoltar', 'No soltar carreras' ), $o( 'eta', 'Decir rápido la hora de llegada' ),
						$o( 'cliente', 'Buena opinión del cliente' ), $o( 'horas', 'Horas conectado y disponible' ), $o( 'anios', 'Años con Casa Viva' ), $o( 'cantidad', 'Carreras hechas en total' ), $o( 'avisar', 'Avisar a tiempo si hay un problema' ) ) ),
					array( 'id' => 'q3_2', 'type' => 'single', 'label' => '¿Qué pesa más: la rapidez o el cumplimiento?', 'required' => true, 'options' => array(
						$o( 'r100', 'Solo la rapidez' ), $o( 'r70', 'Más la rapidez (70 rapidez / 30 cumplimiento)' ), $o( 'r50', 'Mitad y mitad' ), $o( 'c70', 'Más el cumplimiento (70 cumplimiento / 30 rapidez)' ), $o( 'c100', 'Solo el cumplimiento' ) ) ),
					array( 'id' => 'q3_3', 'type' => 'single', 'label' => '¿Cuántos días hacia atrás debe mirar la puntuación?', 'options' => array( $o( 'd7', '7 días' ), $o( 'd14', '14 días' ), $o( 'd30', '30 días' ), $o( 'todo', 'Todo el historial' ) ) ),
					array( 'id' => 'q3_4', 'type' => 'single', 'label' => 'Un mensajero nuevo, ¿con cuánta puntuación empieza?', 'options' => array( $o( 'igual', 'Igual que los demás' ), $o( 'menos', 'Un poco menos, hasta que demuestre' ), $o( 'mas', 'Un poco más, para que empiece a trabajar' ) ) ),
					array( 'id' => 'q3_5', 'type' => 'text', 'label' => '¿Algo más sobre los puntos?' ),
				) ),
				array( 'id' => 's4', 'title' => '4. Carreras a la vez', 'intro' => 'Cuántas puede llevar cada uno al mismo tiempo.', 'questions' => array(
					array( 'id' => 'q4_1', 'type' => 'single', 'label' => '¿Cuántas carreras a la vez puede tener un mensajero?', 'required' => true, 'options' => array( $o( 'n1', '1 sola' ), $o( 'n2', '2' ), $o( 'n3', '3' ), $o( 'sin', 'Sin límite' ) ) ),
					array( 'id' => 'q4_2', 'type' => 'multi', 'label' => 'Para darle otra mientras lleva una, ¿qué debe cumplirse?', 'options' => array( $o( 'tienda', 'Que sea de la misma tienda' ), $o( 'recogida', 'Que ya haya recogido la primera' ), $o( 'cerca', 'Que la entrega quede cerca' ), $o( 'entregada', 'Que ya la haya entregado' ), $o( 'nada', 'Nada: que pueda coger otra cuando quiera' ) ) ),
					array( 'id' => 'q4_3', 'type' => 'single', 'label' => 'Si ya lleva el máximo, ¿puede apuntarse a otra?', 'options' => array( $o( 'no', 'No, hasta que termine' ), $o( 'camino', 'Sí, si queda de camino' ), $o( 'menos', 'Sí, pero con menos prioridad' ) ) ),
					array( 'id' => 'q4_4', 'type' => 'text', 'label' => '¿Algo más sobre carreras a la vez?' ),
				) ),
				array( 'id' => 's5', 'title' => '5. Gestoras, parejas y familia', 'intro' => 'Cuando una gestora quiere que su esposo, su esposa o un familiar mensajero lleve sus pedidos, o al revés.', 'questions' => array(
					array( 'id' => 'q5_1', 'type' => 'single', 'label' => 'Una gestora que quiere que su esposo o familiar mensajero coja sus carreras:', 'required' => true, 'options' => array(
						$o( 'permitido', 'Está permitido, como cualquier otro' ), $o( 'preferido', 'Solo si lo marca como «mensajero preferido», a la vista de todos' ), $o( 'no', 'No debe permitirse' ) ) ),
					array( 'id' => 'q5_2', 'type' => 'single', 'label' => 'Dos mensajeros de la misma casa (pareja o familia):', 'options' => array( $o( 'uno', 'Cuentan como una sola persona para repartir las carreras' ), $o( 'separado', 'Cada uno cuenta aparte' ), $o( 'solouno', 'Solo uno de los dos se puede apuntar a cada carrera' ) ) ),
					array( 'id' => 'q5_3', 'type' => 'single', 'label' => 'Cuando una gestora pide un mensajero preferido:', 'options' => array(
						$o( 'directo', 'El pedido va directo a él y todos lo ven' ), $o( 'directo2', 'Va directo, pero si no acepta en 2 minutos pasa a todos' ), $o( 'unapunte', 'Se da a todos igual; el preferido es solo un apunte más' ), $o( 'nada', 'No debe existir el preferido' ) ) ),
					array( 'id' => 'q5_4', 'type' => 'single', 'label' => '¿Cuántas carreras directas (preferido) puede tener un mensajero al día?', 'options' => array( $o( 'sin', 'Sin límite' ), $o( 'n5', 'Hasta 5' ), $o( 'n3', 'Hasta 3' ), $o( 'mitad', 'Hasta la mitad de sus carreras del día' ) ) ),
					array( 'id' => 'q5_5', 'type' => 'text', 'label' => '¿Algún caso que te preocupe en esto?' ),
				) ),
				array( 'id' => 's6', 'title' => '6. Penalizaciones', 'intro' => 'Qué pasa cuando alguien no cumple. Cuánto tiempo pierde la prioridad.', 'questions' => array(
					array( 'id' => 'q6_1', 'type' => 'single', 'label' => 'Soltar una carrera que ya cogió, sin motivo:', 'required' => true, 'options' => array( $o( 'nada', 'Nada, si avisa' ), $o( 'h1', 'Pierde la prioridad 1 hora' ), $o( 'dia', 'Pierde la prioridad el resto del día' ), $o( 'd3', 'Pierde la prioridad 3 días' ) ) ),
					array( 'id' => 'q6_2', 'type' => 'single', 'label' => 'No aparecer a recogerla:', 'options' => array( $o( 'dia', 'Pierde la prioridad 1 día' ), $o( 'd3', '3 días' ), $o( 'sem', '1 semana' ), $o( 'hablar', 'Se le quitan las carreras hasta hablar con Ernesto' ) ) ),
					array( 'id' => 'q6_3', 'type' => 'single', 'label' => 'Llegar tarde a la entrega:', 'options' => array( $o( 'puntos', 'Solo pierde puntos' ), $o( 'aviso', 'Primero un aviso y si se repite pierde puntos' ), $o( 'h1', 'Pierde la prioridad 1 hora' ), $o( 'nada', 'Nada, depende del caso' ) ) ),
					array( 'id' => 'q6_4', 'type' => 'single', 'label' => 'Si hay un motivo justo (se rompió la moto, lluvia fuerte, emergencia):', 'options' => array( $o( 'avisa', 'No se penaliza si avisa antes' ), $o( 'revisa', 'Se revisa cada caso' ), $o( 'igual', 'Se penaliza igual para ser justos' ) ) ),
					array( 'id' => 'q6_5', 'type' => 'text', 'label' => '¿Algo más sobre penalizaciones?' ),
				) ),
				array( 'id' => 's7', 'title' => '7. Transparencia', 'intro' => 'Qué debe ver cada uno.', 'questions' => array(
					array( 'id' => 'q7_1', 'type' => 'single', 'label' => '¿Se debe ver quién se llevó cada carrera?', 'options' => array( $o( 'si', 'Sí, todos lo ven' ), $o( 'no', 'No, solo el que la coge y la tienda' ) ) ),
					array( 'id' => 'q7_2', 'type' => 'single', 'label' => '¿Cómo ves tu puntuación?', 'options' => array( $o( 'noche', 'Me llega cada noche en privado' ), $o( 'app', 'La veo siempre en la app' ), $o( 'no', 'No hace falta verla' ) ) ),
					array( 'id' => 'q7_3', 'type' => 'single', 'label' => '¿Ranking de mensajeros?', 'options' => array( $o( 'todos', 'Público con todos los nombres' ), $o( 'top5', 'Público, solo los 5 mejores' ), $o( 'privado', 'No público: cada uno ve solo el suyo' ) ) ),
					array( 'id' => 'q7_4', 'type' => 'single', 'label' => '¿Ver cuántas carreras lleva cada uno en el día?', 'options' => array( $o( 'si', 'Sí' ), $o( 'no', 'No' ) ) ),
					array( 'id' => 'q7_5', 'type' => 'text', 'label' => '¿Algo más sobre lo que se debe ver?' ),
				) ),
				array( 'id' => 's8', 'title' => '8. Solo la app y el grupo para avisos', 'intro' => 'El cambio de WhatsApp a la app.', 'questions' => array(
					array( 'id' => 'q8_1', 'type' => 'single', 'label' => '¿Cuándo pasamos a solo la app?', 'required' => true, 'options' => array( $o( 'ya', 'Ya, cuanto antes' ), $o( 'sem1', 'En 1 semana' ), $o( 'sem2', 'En 2 semanas, con los dos a la vez' ), $o( 'mes', 'En 1 mes' ), $o( 'cuando', 'Solo cuando la app tenga lo que pedimos' ) ) ),
					array( 'id' => 'q8_2', 'type' => 'multi', 'max' => 5, 'label' => '¿Qué necesitas de la app para trabajar bien?', 'options' => array(
						$o( 'sonido', 'Aviso fuerte con sonido' ), $o( 'poca', 'Que gaste pocos datos' ), $o( 'ganancia', 'Ver cuánto gano antes de coger' ), $o( 'mapa', 'Mapa con la tienda y el cliente' ), $o( 'chat', 'Hablar con la tienda desde la app' ),
						$o( 'hoy', 'Ver mis carreras y mis cobros de hoy' ), $o( 'ayuda', 'Botón para pedir ayuda' ), $o( 'offline', 'Que funcione con mala señal' ), $o( 'puntos', 'Ver mi puntuación' ) ) ),
					array( 'id' => 'q8_3', 'type' => 'multi', 'label' => '¿Qué debe quedar en el grupo?', 'options' => array( $o( 'avisos', 'Avisos generales' ), $o( 'reglas', 'Cambios de reglas' ), $o( 'urgentes', 'Carreras urgentes que nadie cogió' ), $o( 'nada', 'Nada más: solo avisos de Ernesto' ) ) ),
					array( 'id' => 'q8_4', 'type' => 'text', 'label' => '¿Qué te preocupa de pasar solo a la app?' ),
				) ),
				array( 'id' => 's9', 'title' => '9. Para terminar', 'intro' => 'Último paso.', 'questions' => array(
					array( 'id' => 'q9_1', 'type' => 'text', 'label' => 'Si pudieras cambiar UNA cosa hoy en cómo se reparten las carreras, ¿cuál sería?' ),
					array( 'id' => 'q9_2', 'type' => 'text', 'label' => 'Otras sugerencias o ideas:' ),
				) ),
			),
		);
	}
}
