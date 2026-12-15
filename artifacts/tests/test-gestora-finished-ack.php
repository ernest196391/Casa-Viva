<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ );

function sanitize_key( $key ): string {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $key ) );
}

class WC_Order {
	private string $status;
	private array $meta;

	public function __construct( string $status, array $meta ) {
		$this->status = $status;
		$this->meta = $meta;
	}

	public function get_status(): string {
		return $this->status;
	}

	public function get_meta( string $key, bool $single = true ) {
		return $this->meta[ $key ] ?? '';
	}
}

class CVD_Delivery {
	public static function status( WC_Order $order ): string {
		return sanitize_key( (string) $order->get_meta( '_cvd_delivery_status', true ) );
	}
}

require dirname( __DIR__, 2 ) . '/wordpress/casa-viva-dropship-core/includes/class-cvd-bot-bridge.php';

function expect_kind( string $expected, WC_Order $order, string $case ): void {
	$actual = CVD_Bot_Bridge::finished_kind( $order );
	if ( $actual !== $expected ) {
		fwrite( STDERR, $case . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . PHP_EOL );
		exit( 1 );
	}
}

expect_kind(
	'',
	new WC_Order( 'completed', array(
		'_cvd_fulfillment_type' => 'delivery',
		'_cvd_delivery_status'  => 'picked_up',
	) ),
	'completed sin acuse logístico'
);

expect_kind(
	'delivery',
	new WC_Order( 'processing', array(
		'_cvd_fulfillment_type' => 'delivery',
		'_cvd_delivery_status'  => 'delivered',
	) ),
	'entrega con acuse'
);

expect_kind(
	'pickup',
	new WC_Order( 'completed', array(
		'_cvd_fulfillment_type' => 'pickup',
		'_cvd_operation_status' => '',
	) ),
	'recogida completada'
);

echo "gestora-finished-ack: ok\n";
