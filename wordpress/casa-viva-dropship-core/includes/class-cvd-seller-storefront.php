<?php

defined( 'ABSPATH' ) || exit;

/**
 * 25-dic-2026: Tienda pública marca blanca mobile-first (Opción 3 aprobada + Oferta 1 completa).
 * 100 % reutilizable por metadatos del vendedor. Cero menciones visibles a la plataforma.
 * Soporta galería múltiple, variantes con precio/foto/stock propio, precios mayoristas por tramos,
 * visibilidad Activo/Pausado/Agotado sin perder URL, checkout de 1 pantalla con carrito multi-artículo,
 * pagos cubanos y USD con captura, envío por municipio o km, cupones, cintillo, reseñas y seguimiento.
 */
final class CVD_Seller_Storefront {

	public static function clean( string $text ): string {
		$text = wp_strip_all_tags( $text );
		$text = str_replace( array( '—', '–', '…' ), array( '-', '-', '...' ), $text );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	private static function hex( $value, string $fallback ): string {
		$v = is_string( $value ) ? trim( $value ) : '';
		return preg_match( '/^#[0-9a-fA-F]{6}$/', $v ) ? strtoupper( $v ) : $fallback;
	}

	private static function norm( string $s ): string {
		$s = mb_strtolower( $s, 'UTF-8' );
		return strtr( $s, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n' ) );
	}

	private static function img( int $id, string $size ): string {
		if ( $id <= 0 ) { return ''; }
		$u = wp_get_attachment_image_url( $id, $size );
		return $u ? (string) $u : '';
	}

	public static function brand( WP_User $seller ): array {
		$uid    = (int) $seller->ID;
		$name   = self::clean( CVD_Seller_Store::store_name( $seller ) );
		$slogan = self::clean( (string) ( get_user_meta( $uid, '_cvd_seller_slogan', true ) ?: get_user_meta( $uid, '_cvd_seller_brand_slogan', true ) ) );
		$color  = self::hex( get_user_meta( $uid, '_cvd_seller_color', true ) ?: get_user_meta( $uid, '_cvd_seller_brand_color', true ), '#14453D' );
		$accent = self::hex( get_user_meta( $uid, '_cvd_seller_accent', true ) ?: get_user_meta( $uid, '_cvd_seller_brand_accent', true ), '#C97A2B' );
		$av_id  = absint( get_user_meta( $uid, '_cvd_seller_avatar_id', true ) ?: get_user_meta( $uid, '_cvd_seller_brand_avatar', true ) );
		$lg_id  = absint( get_user_meta( $uid, '_cvd_seller_logo_id', true ) ?: get_user_meta( $uid, '_cvd_seller_brand_logo', true ) );
		$ic_id  = absint( get_user_meta( $uid, '_cvd_seller_isotipo_id', true ) ?: get_user_meta( $uid, '_cvd_seller_brand_icon', true ) );
		$raw_ch = get_user_meta( $uid, '_cvd_seller_chips', true );
		$chips  = is_string( $raw_ch ) && '' !== $raw_ch ? json_decode( $raw_ch, true ) : ( is_array( $raw_ch ) ? $raw_ch : get_user_meta( $uid, '_cvd_seller_brand_chips', true ) );
		$slug   = CVD_Seller_Store::brand_slug( $uid );
		return array(
			'name'     => $name ?: 'Tienda',
			'slogan'   => $slogan,
			'color'    => $color,
			'accent'   => $accent,
			'avatar'   => self::img( $av_id ?: ( $ic_id ?: $lg_id ), 'medium' ),
			'logo'     => self::img( $lg_id ?: ( $av_id ?: $ic_id ), 'large' ),
			'icon'     => self::img( $ic_id ?: $av_id, 'thumbnail' ),
			'slug'     => $slug,
			'chips'    => is_array( $chips ) ? $chips : array(),
			'verified' => class_exists( 'CVD_Seller_Plans' ) && CVD_Seller_Plans::is_verified( $uid ),
		);
	}

	private static function chips( array $brand, array $items ): array {
		$out = array( array( 'id' => 'all', 'label' => 'Todos', 'n' => count( $items ) ) );
		$hoy = 0;
		foreach ( $items as $it ) {
			if ( 'agotado' !== ( $it['vis'] ?? 'activo' ) && ( null === $it['stock'] || $it['stock'] > 0 ) ) { $hoy++; }
		}
		if ( $hoy > 0 && $hoy < count( $items ) ) {
			$out[] = array( 'id' => 'hoy', 'label' => 'Disponibles', 'n' => $hoy );
		}
		if ( $brand['chips'] ) {
			foreach ( array_values( $brand['chips'] ) as $ri => $rule ) {
				$lbl = self::clean( (string) ( $rule['label'] ?? '' ) );
				if ( '' === $lbl ) { continue; }
				$cnt = 0;
				foreach ( $items as $it ) {
					if ( in_array( 'r' . $ri, $it['chips'], true ) ) { $cnt++; }
				}
				if ( $cnt > 0 ) { $out[] = array( 'id' => 'r' . $ri, 'label' => $lbl, 'n' => $cnt ); }
			}
		} else {
			$by_cat = array();
			foreach ( $items as $it ) {
				if ( '' !== $it['category'] ) { $by_cat[ $it['category'] ] = ( $by_cat[ $it['category'] ] ?? 0 ) + 1; }
			}
			foreach ( $by_cat as $c => $n ) { $out[] = array( 'id' => 'c:' . $c, 'label' => $c, 'n' => $n ); }
		}
		return $out;
	}

	public static function rate_for( int $seller_id ): float {
		$mode = (string) get_user_meta( $seller_id, '_cvd_store_rate_mode', true );
		$manual = (float) get_user_meta( $seller_id, '_cvd_store_rate_manual', true );
		if ( 'manual' === $mode && $manual > 0 ) { return round( $manual, 2 ); }
		return CVD_Seller_Store::day_rate();
	}

	public static function render( WP_User $seller, array $posts, string $ref, string $consulta_url, string $focus_product = '' ): void {
		$brand  = self::brand( $seller );
		$phone  = CVD_Seller_Store::client_phone( $seller );
		$rate   = self::rate_for( $seller->ID );
		$show_cup = 'no' !== (string) get_user_meta( $seller->ID, '_cvd_seller_show_cup', true ) && $rate > 0;
		$noindex  = 'yes' === (string) get_user_meta( $seller->ID, '_cvd_store_noindex', true );

		$payments = class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::payments_of( $seller->ID ) : array( 'enabled' => true, 'require_receipt' => false, 'methods' => array() );
		$shipping = class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::shipping_of( $seller->ID ) : array( 'mode' => 'municipality', 'pickup_enabled' => true, 'free_over_usd' => 0, 'per_km_cup' => 150, 'municipalities' => array() );
		$banner   = class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::banner_of( $seller->ID ) : array( 'active' => false, 'text' => '' );
		$reviews  = class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::reviews_of( $seller->ID, true ) : array();

		// Detectar producto enfocado (incluso si está pausado para mantener URL viva).
		$paused_focus = null;
		$focus_id     = 0;
		if ( '' !== $focus_product ) {
			$cand = is_numeric( $focus_product )
				? get_post( absint( $focus_product ) )
				: get_page_by_path( sanitize_title( $focus_product ), OBJECT, CVD_Seller_Store::ITEM );
			if ( ! $cand ) {
				// Buscar por slug de título entre los productos del vendedor
				$all_p = get_posts( array( 'post_type' => CVD_Seller_Store::ITEM, 'post_status' => array( 'publish', 'draft' ), 'author' => $seller->ID, 'posts_per_page' => 200 ) );
				foreach ( $all_p as $ap ) {
					if ( sanitize_title( $ap->post_name ) === sanitize_title( $focus_product ) || sanitize_title( $ap->post_title ) === sanitize_title( $focus_product ) ) {
						$cand = $ap; break;
					}
				}
			}
			if ( $cand && CVD_Seller_Store::ITEM === $cand->post_type && (int) $cand->post_author === (int) $seller->ID ) {
				$cvis = (string) get_post_meta( $cand->ID, '_cvd_si_visibility', true );
				if ( 'pausado' === $cvis || 'publish' !== $cand->post_status ) {
					$paused_focus = array( 'title' => self::clean( $cand->post_title ) );
				} else {
					$focus_id = (int) $cand->ID;
				}
			}
		}

		$items = array();
		$focus_item_data = null;
		foreach ( $posts as $post ) {
			$photos = array_values( array_filter( array_map( 'absint', (array) get_post_meta( $post->ID, '_cvd_si_photos', true ) ) ) );
			$pid    = $photos ? (int) $photos[0] : 0;
			$gallery = array();
			foreach ( $photos as $gpid ) {
				$u = self::img( $gpid, 'large' );
				if ( $u ) { $gallery[] = $u; }
			}
			$stock_raw = get_post_meta( $post->ID, '_cvd_si_stock', true );
			$stock = '' === (string) $stock_raw ? null : max( 0, (int) $stock_raw );
			$vis   = (string) get_post_meta( $post->ID, '_cvd_si_visibility', true ) ?: 'activo';
			if ( 'agotado' === $vis ) { $stock = 0; }
			$price = round( (float) get_post_meta( $post->ID, '_cvd_si_price', true ), 2 );
			$reg_raw = get_post_meta( $post->ID, '_cvd_si_regular_price', true );
			if ( '' === (string) $reg_raw ) { $reg_raw = get_post_meta( $post->ID, '_regular_price', true ); }
			$reg_price = ( is_numeric( $reg_raw ) && (float) $reg_raw > $price && $price > 0 ) ? round( (float) $reg_raw, 2 ) : 0.0;
			$tiers = get_post_meta( $post->ID, '_cvd_si_wholesale', true );
			$tiers = is_array( $tiers ) ? array_values( $tiers ) : array();

			$row = array(
				'id'       => (int) $post->ID,
				'slug'     => $post->post_name ?: (string) $post->ID,
				'title'    => self::clean( $post->post_title ),
				'price'    => $price,
				'regPrice' => $reg_price,
				'desc'     => self::clean_multiline( (string) $post->post_content ),
				'category' => self::clean( (string) get_post_meta( $post->ID, '_cvd_si_category', true ) ),
				'stock'    => $stock,
				'vis'      => $vis,
				'imgSm'    => $pid ? self::img( $pid, 'medium' ) : '',
				'imgLg'    => $pid ? self::img( $pid, 'large' ) : '',
				'gallery'  => $gallery,
				'wholesale'=> $tiers,
				'chips'    => array(),
			);
			$vars = self::variants_of( (int) $post->ID );
			if ( $vars ) {
				$sum = 0;
				$opts = array();
				foreach ( $vars['options'] as $o ) {
					$sum += $o['stock'];
					$vphoto = ! empty( $o['photo'] ) ? self::img( (int) $o['photo'], 'large' ) : '';
					$opts[] = array(
						'key'   => $o['key'],
						'label' => $o['label'],
						'stock' => $o['stock'],
						'price' => isset( $o['price'] ) && (float) $o['price'] > 0 ? round( (float) $o['price'], 2 ) : $price,
						'regPrice' => ( isset( $o['regular_price'] ) && (float) $o['regular_price'] > 0 ) ? round( (float) $o['regular_price'], 2 ) : ( ( ! isset( $o['price'] ) || round( (float) $o['price'], 2 ) === $price ) ? $reg_price : 0.0 ),
						'photo' => $vphoto,
					);
				}
				if ( 'agotado' !== $vis ) { $row['stock'] = $sum; }
				$row['variants'] = array( 'label' => $vars['label'], 'options' => $opts );
			}
			if ( $focus_id === (int) $post->ID ) { $focus_item_data = $row; }
			$items[] = $row;
		}

		$has_hoy = false;
		foreach ( $items as $it ) { if ( 'agotado' !== $it['vis'] && ( null === $it['stock'] || $it['stock'] > 0 ) ) { $has_hoy = true; } }
		foreach ( $items as $k => $it ) {
			$ids = array();
			if ( $has_hoy && 'agotado' !== $it['vis'] && ( null === $it['stock'] || $it['stock'] > 0 ) ) { $ids[] = 'hoy'; }
			if ( $brand['chips'] ) {
				$hay = self::norm( $it['title'] );
				foreach ( array_values( $brand['chips'] ) as $ri => $rule ) {
					$any  = array_map( array( __CLASS__, 'norm' ), array_map( 'strval', (array) ( $rule['any'] ?? array() ) ) );
					$none = array_map( array( __CLASS__, 'norm' ), array_map( 'strval', (array) ( $rule['none'] ?? array() ) ) );
					$hit  = ! $any;
					foreach ( $any as $w ) { if ( '' !== $w && false !== mb_strpos( $hay, $w ) ) { $hit = true; break; } }
					foreach ( $none as $w ) { if ( '' !== $w && false !== mb_strpos( $hay, $w ) ) { $hit = false; break; } }
					if ( $hit ) { $ids[] = 'r' . $ri; }
				}
			} elseif ( '' !== $it['category'] ) {
				$ids[] = 'c:' . $it['category'];
			}
			$items[ $k ]['chips'] = $ids;
		}

		$chips = self::chips( $brand, $items );
		$store_url = home_url( '/' . $brand['slug'] . '/' );
		$checkout_url = home_url( '/' . $brand['slug'] . '/checkout/' );
		$coupons_pub = array();
		if ( class_exists( 'CVD_Seller_Plans' ) ) {
			foreach ( CVD_Seller_Plans::coupons_of( $seller->ID ) as $cp ) {
				if ( ! empty( $cp['active'] ) && ! empty( $cp['code'] ) ) {
					$coupons_pub[] = array(
						'code' => strtoupper( (string) $cp['code'] ),
						'type' => (string) ( $cp['type'] ?? 'percent' ),
						'val'  => (float) ( $cp['value'] ?? 0 ),
						'min'  => (float) ( $cp['min_usd'] ?? 0 ),
					);
				}
			}
		}

		$hours_cfg = class_exists( 'CVD_Seller_Receipt' ) ? CVD_Seller_Receipt::hours_of( $seller->ID ) : array( 'configured' => false );
		$status_now = class_exists( 'CVD_Seller_Receipt' ) ? CVD_Seller_Receipt::status_now( $hours_cfg ) : array( 'configured' => false );
		$addr_cfg  = class_exists( 'CVD_Seller_Receipt' ) ? CVD_Seller_Receipt::address_of( $seller->ID ) : array( 'address' => '', 'mapUrl' => '' );
		$rules_cfg = class_exists( 'CVD_Seller_Receipt' ) ? CVD_Seller_Receipt::delivery_rules_of( $seller->ID ) : array( 'delivery' => array(), 'pickup' => array(), 'pickupHours' => '', 'receiptShort' => array() );

		$data = array(
			'name'     => $brand['name'],
			'hours'    => $hours_cfg,
			'address'  => $addr_cfg['address'],
			'mapUrl'   => $addr_cfg['mapUrl'],
			'rules'    => $rules_cfg,
			'phone'    => $phone,
			'rate'     => $show_cup ? $rate : 0,
			'ref'      => $ref,
			'consulta' => $consulta_url,
			'checkout' => $checkout_url,
			'storeUrl' => $store_url,
			'slug'     => $brand['slug'],
			'focusId'  => $focus_id,
			'payments' => $payments,
			'shipping' => $shipping,
			'coupons'  => $coupons_pub,
			'reviews'  => $reviews,
			'items'    => array_map( static function ( array $it ): array { unset( $it['category'] ); return $it; }, $items ),
		);

		$c = esc_attr( $brand['color'] );
		$a = esc_attr( $brand['accent'] );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		if ( $noindex ) { header( 'X-Robots-Tag: noindex' ); }
		$page_url = $focus_item_data ? home_url( '/' . $brand['slug'] . '/p/' . $focus_item_data['slug'] . '/' ) : $store_url;
		?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><?php echo $noindex ? '<meta name="robots" content="noindex">' : ''; ?><meta name="theme-color" content="#FFFFFF">
<title><?php echo esc_html( $focus_item_data ? $focus_item_data['title'] . ' · ' . $brand['name'] : $brand['name'] . ( $brand['slogan'] ? ' · ' . $brand['slogan'] : '' ) ); ?></title>
<?php if ( class_exists( 'CVD_Seller_Export' ) ) { echo CVD_Seller_Export::og_tags( $brand, $page_url, $focus_item_data ); } ?>
<?php if ( $brand['icon'] ) : ?><link rel="icon" href="<?php echo esc_url( $brand['icon'] ); ?>"><?php endif; ?>
<style>
:root{--brand:<?php echo $c; ?>;--accent:<?php echo $a; ?>;--ink:#0F172A;--muted:#64748B;--line:#E5E7EB;--soft:#F3F4F6;--bg:#F7F8FA}
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
html,body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.4 -apple-system,BlinkMacSystemFont,"Inter","Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased;overflow-x:hidden}
button,input,select,textarea{font:inherit;color:inherit}
button{cursor:pointer}
img{display:block}
[hidden]{display:none!important}
.promo{background:var(--brand);color:#fff;text-align:center;font-size:12.5px;font-weight:600;padding:8px 14px}
.top{position:sticky;top:0;z-index:20;background:#fff;border-bottom:1px solid #ECEEF0}
.top-in,.search-wrap,.chips,.grid,.empty,.rev-sec,.paused-box{max-width:960px;margin:0 auto}
.top-in{display:flex;align-items:center;gap:10px;padding:10px 14px 8px}
.avatar{width:44px;height:44px;border-radius:50%;border:1px solid #E3E7E6;background:#fff;object-fit:cover;flex:none}
.avatar-txt{display:flex;align-items:center;justify-content:center;font-weight:800;color:var(--brand);font-size:15px}
.brand{min-width:0;flex:1}
.brand-row{display:flex;align-items:center;gap:5px}
.brand h1{margin:0;font-size:17px;line-height:1.2;font-weight:700;letter-spacing:-.01em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vbadge{display:inline-flex;width:16px;height:16px;border-radius:50%;background:#15803D;color:#fff;align-items:center;justify-content:center;font-size:10px;flex:none}
.brand p{margin:2px 0 0;font-size:11.5px;color:#64748B;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.tools{display:flex;align-items:center;gap:6px;flex:none}
.cur{display:flex;border:1px solid #E3E5E8;border-radius:999px;padding:2px;background:#fff;height:32px}
.cur button{border:0;background:transparent;border-radius:999px;padding:0 9px;font-size:12px;font-weight:700;color:#64748B;line-height:26px}
.cur button[aria-pressed=true]{background:var(--brand);color:#fff}
.bag{position:relative;width:40px;height:40px;border:0;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;color:var(--brand)}
.bag svg{width:23px;height:23px}
.bag b{position:absolute;top:3px;right:1px;min-width:17px;height:17px;padding:0 4px;border-radius:999px;background:var(--brand);color:#fff;font-size:10.5px;line-height:17px;text-align:center;font-weight:700;border:1.5px solid #fff}
.search-wrap{padding:8px 14px 10px;background:#fff}
.search{display:flex;align-items:center;gap:8px;background:var(--soft);border-radius:12px;padding:0 12px;height:42px}
.search svg{width:17px;height:17px;color:#8A9099;flex:none}
.search input{border:0;background:transparent;outline:none;flex:1;font-size:14.5px;min-width:0}
.chips{display:flex;gap:6px;overflow-x:auto;padding:10px 14px 4px;scrollbar-width:none}
.chips::-webkit-scrollbar{display:none}
.chip{border:1px solid var(--line);background:#fff;border-radius:999px;padding:6px 12px;font-size:12.5px;font-weight:600;white-space:nowrap;color:#334155}
.chip.on{background:var(--brand);border-color:var(--brand);color:#fff}
.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;padding:10px 14px 96px}
@media(min-width:640px){.grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}}
@media(min-width:880px){.grid{grid-template-columns:repeat(4,minmax(0,1fr))}}
.card{background:#fff;border:1px solid #ECEEF0;border-radius:14px;overflow:hidden;display:flex;flex-direction:column;position:relative}
.card.out{opacity:.68}
.cimg{width:100%;aspect-ratio:1/1;background:#F8FAFC;object-fit:cover}
.cph{width:100%;aspect-ratio:1/1;background:#F1F5F9;display:flex;align-items:center;justify-content:center;color:var(--brand);font-weight:800;font-size:22px}
.cbadge{position:absolute;top:8px;left:8px;background:rgba(15,23,42,.82);color:#fff;font-size:10.5px;font-weight:700;padding:3px 8px;border-radius:999px}
.cbadge.w{background:#FEF3C7;color:#92400E}
.cbody{padding:10px;display:flex;flex-direction:column;gap:4px;flex:1}
.ctit{font-size:13.5px;font-weight:600;line-height:1.25;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.cprice{font-size:14.5px;font-weight:800;color:var(--brand);margin-top:auto;padding-top:4px}
.ccup{font-size:11px;color:var(--muted)}
.cadd{margin-top:6px;min-height:36px;border-radius:10px;border:1px solid var(--brand);background:#fff;color:var(--brand);font-weight:700;font-size:12.5px}
.cadd:disabled{border-color:#CBD5E1;color:#94A3B8;cursor:not-allowed}
.empty,.paused-box{padding:36px 20px;text-align:center;color:var(--muted)}
.paused-box{background:#fff;border:1px solid var(--line);border-radius:14px;margin:14px}
.rev-sec{padding:0 14px 36px}
.rev-card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px;margin-top:8px}
footer{padding:18px 14px 90px;text-align:center;font-size:12px;color:var(--muted)}

/* Floating cart bar */
.cart-bar{position:fixed;left:14px;right:14px;bottom:calc(12px + env(safe-area-inset-bottom));max-width:520px;margin:0 auto;background:var(--brand);color:#fff;border:0;border-radius:999px;min-height:50px;padding:0 18px;display:flex;align-items:center;justify-content:space-between;font-weight:700;font-size:14.5px;box-shadow:0 12px 28px rgba(15,23,42,.28);z-index:35}

/* Sheets */
.bk{position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:50;display:flex;align-items:flex-end;justify-content:center}
.sh{background:#fff;width:100%;max-width:520px;max-height:92vh;overflow-y:auto;border-radius:20px 20px 0 0;padding:16px 16px calc(20px + env(safe-area-inset-bottom));box-shadow:0 -12px 36px rgba(0,0,0,.22)}
.sh-hdr{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px}
.sh-hdr h2{margin:0;font-size:17px}
.xbtn{width:34px;height:34px;border-radius:50%;border:1px solid var(--line);background:#fff;font-size:18px;line-height:1}
.gal-main{width:100%;aspect-ratio:1/1;object-fit:cover;border-radius:14px;background:#F8FAFC}
.gal-thumbs{display:flex;gap:8px;overflow-x:auto;margin-top:8px;padding-bottom:4px}
.gal-thumbs img{width:54px;height:54px;border-radius:10px;object-fit:cover;border:2px solid transparent;flex:none;cursor:pointer}
.gal-thumbs img.on{border-color:var(--brand)}
.vpills{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0}
.vpill{border:1px solid #CBD5E1;background:#fff;border-radius:999px;padding:7px 13px;font-size:13px;font-weight:600}
.vpill.on{background:var(--brand);border-color:var(--brand);color:#fff}
.vpill:disabled{opacity:.4;text-decoration:line-through;cursor:not-allowed}
.wtbl{background:#FFFBEB;border:1px solid #FDE68A;border-radius:10px;padding:8px 10px;margin:10px 0;font-size:12.5px}
.qty-row{display:flex;align-items:center;gap:10px;margin:12px 0}
.qbtn{width:38px;height:38px;border-radius:10px;border:1px solid #CBD5E1;background:#fff;font-weight:800;font-size:17px}
.btn-main{width:100%;min-height:46px;border-radius:999px;border:0;background:var(--brand);color:#fff;font-weight:700;font-size:15px}
.btn-main:disabled{opacity:.5}
.btn-sec{width:100%;min-height:44px;border-radius:12px;border:1px solid #CBD5E1;background:#fff;color:var(--ink);font-weight:700;font-size:14px;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:6px}
.fld{margin-bottom:11px}
.fld label{display:block;font-size:12.5px;font-weight:700;margin-bottom:4px;color:#334155}
.inp{width:100%;min-height:42px;border:1px solid #CBD5E1;border-radius:10px;padding:0 11px;background:#fff;font-size:14.5px;outline:none}
.inp:focus{border-color:var(--brand)}
.row2{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.cline{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 0;border-bottom:1px solid #F1F5F9;font-size:13.5px}
.pay-box{background:#F8FAFC;border:1px solid var(--line);border-radius:10px;padding:10px;font-size:12.5px;margin-top:6px}
.tot-box{background:#F8FAFC;border:1px solid var(--line);border-radius:12px;padding:12px;margin:12px 0;font-size:13.5px}
.tot-row{display:flex;justify-content:space-between;margin:3px 0}
.tot-row.big{font-size:16px;font-weight:800;color:var(--brand);margin-top:6px;padding-top:6px;border-top:1px solid var(--line)}
.toast{position:fixed;left:50%;top:14px;transform:translateX(-50%);background:#0F172A;color:#fff;padding:9px 15px;border-radius:999px;font-size:13px;font-weight:600;z-index:95;box-shadow:0 8px 20px rgba(15,23,42,.2)}
.meta-bar{max-width:540px;margin:0 auto;padding:2px 14px 8px;display:flex;flex-direction:column;gap:5px}
.st-live{display:inline-flex;align-items:center;gap:7px;background:none;border:0;padding:2px 0;font-size:13.5px;color:var(--ink);text-align:left;cursor:pointer;width:fit-content}
.st-dot{width:9px;height:9px;border-radius:50%;background:#16A34A;flex:none}
.st-dot.off{background:#94A3B8}
.st-live b{font-weight:700}
.st-live span{color:var(--muted)}
.loc-row{display:inline-flex;align-items:center;gap:6px;font-size:13px;color:#334155;text-decoration:none;line-height:1.35}
.loc-row svg{width:15px;height:15px;flex:none;color:var(--muted)}
.dl-pills{max-width:540px;margin:0 auto;padding:2px 14px 8px;display:grid;grid-template-columns:1fr 1fr;gap:8px}
.dl-pill{display:flex;align-items:center;gap:8px;padding:9px 10px;border:1px solid var(--line);border-radius:12px;background:#fff;text-align:left;min-height:48px;cursor:pointer}
.dl-pill.on{border-color:var(--accent);background:#FFFDFB}
.dl-pill svg{width:18px;height:18px;flex:none;color:var(--accent)}
.dl-pill.rec svg{color:#334155}
.dl-pill-txt{font-size:12px;line-height:1.25;color:var(--ink)}
.dl-pill-txt b{display:block;font-weight:700}
.dl-pill-txt span{color:var(--muted);font-size:11.5px}
.cbadge.off{background:var(--accent);color:#fff;left:8px;right:auto;top:8px;font-weight:800;font-size:11.5px;padding:4px 8px;border-radius:8px}
.creg{font-size:12px;color:var(--muted);text-decoration:line-through;line-height:1.1;margin-top:2px}
.rule-list{margin:8px 0 14px;padding-left:18px;font-size:13.5px;color:#334155;line-height:1.55}
.rule-list li{margin:4px 0}
.hr-tbl{width:100%;border-collapse:collapse;font-size:13.5px;margin:8px 0 12px}
.hr-tbl td{padding:7px 4px;border-bottom:1px solid var(--line)}
.hr-tbl td:last-child{text-align:right;color:var(--muted);font-weight:600}
.hr-tbl tr.today td{color:var(--brand);font-weight:700}
</style>
</head>
<body>
<?php if ( ! empty( $banner['active'] ) ) : ?>
<div class="promo"><?php echo esc_html( $banner['text'] ); ?></div>
<?php endif; ?>

<header class="top">
  <div class="top-in">
    <?php if ( $brand['avatar'] ) : ?>
      <img class="avatar" src="<?php echo esc_url( $brand['avatar'] ); ?>" alt="<?php echo esc_attr( $brand['name'] ); ?>">
    <?php else : ?>
      <div class="avatar avatar-txt"><?php echo esc_html( strtoupper( mb_substr( $brand['name'], 0, 2 ) ) ); ?></div>
    <?php endif; ?>
    <div class="brand">
      <div class="brand-row">
        <h1><?php echo esc_html( $brand['name'] ); ?></h1>
        <?php if ( $brand['verified'] ) : ?><span class="vbadge" title="Tienda verificada">✓</span><?php endif; ?>
      </div>
      <?php if ( $brand['slogan'] ) : ?><p><?php echo esc_html( $brand['slogan'] ); ?></p><?php endif; ?>
    </div>
    <div class="tools">
      <?php if ( $show_cup ) : ?>
      <div class="cur" role="group" aria-label="Moneda">
        <button type="button" id="cUsd" aria-pressed="true">USD</button>
        <button type="button" id="cCup" aria-pressed="false">CUP</button>
      </div>
      <?php endif; ?>
      <button type="button" class="bag" id="btnBag" aria-label="Carrito">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
        <b id="bagCount" hidden>0</b>
      </button>
    </div>
  </div>
  <?php if ( ! empty( $status_now['configured'] ) || '' !== $addr_cfg['address'] ) : ?>
  <div class="meta-bar">
    <?php if ( ! empty( $status_now['configured'] ) ) : ?>
    <button type="button" class="st-live" id="btnHours">
      <i class="st-dot<?php echo empty( $status_now['isOpen'] ) ? ' off' : ''; ?>" id="stDot"></i>
      <b id="stLbl"><?php echo esc_html( $status_now['label'] ); ?></b>
      <?php if ( '' !== $status_now['detail'] ) : ?><span id="stDet">· <?php echo esc_html( $status_now['detail'] ); ?></span><?php else : ?><span id="stDet"></span><?php endif; ?>
    </button>
    <?php endif; ?>
    <?php if ( '' !== $addr_cfg['address'] ) : ?>
    <a class="loc-row" href="<?php echo esc_url( $addr_cfg['mapUrl'] ); ?>" target="_blank" rel="noopener">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
      <span><?php echo esc_html( $addr_cfg['address'] ); ?></span>
    </a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <?php
  $show_dl_pills = ( ! empty( $rules_cfg['delivery'] ) || ! empty( $rules_cfg['pickup'] ) || '' !== $addr_cfg['address'] || 'aparte' === ( $shipping['mode'] ?? '' ) );
  if ( $show_dl_pills ) :
    $dl_sub = 'aparte' === ( $shipping['mode'] ?? 'aparte' ) ? 'Mensajería aparte' : ( 'km' === ( $shipping['mode'] ?? '' ) ? 'Tarifa por km' : 'Según municipio' );
    $pk_sub = $rules_cfg['pickupHours'] ? preg_replace( '/^[A-ZÁÉÍÓÚ-]+s+/u', '', $rules_cfg['pickupHours'] ) : 'Gratis en tienda';
  ?>
  <div class="dl-pills"<?php echo empty( $shipping['pickup_enabled'] ) ? ' style="grid-template-columns:1fr"' : ''; ?>>
    <button type="button" class="dl-pill on" id="pillDeliv">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="1" y="3" width="15" height="13" rx="1"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
      <div class="dl-pill-txt"><b>Domicilio ·</b><span><?php echo esc_html( $dl_sub ); ?></span></div>
    </button>
    <?php if ( ! empty( $shipping['pickup_enabled'] ) ) : ?>
    <button type="button" class="dl-pill rec" id="pillPickup">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M3 9l1-5h16l1 5"/><path d="M4 9v11h16V9"/><path d="M9 20v-6h6v6"/></svg>
      <div class="dl-pill-txt"><b>Recogida ·</b><span><?php echo esc_html( $pk_sub ); ?></span></div>
    </button>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <div class="search-wrap">
    <div class="search">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      <input id="q" type="search" placeholder="Buscar en <?php echo esc_attr( $brand['name'] ); ?>…">
    </div>
  </div>
</header>

<?php if ( $paused_focus ) : ?>
<div class="paused-box">
  <b style="color:var(--ink)"><?php echo esc_html( $paused_focus['title'] ); ?></b>
  <p style="margin:6px 0 0;font-size:13.5px">Este producto no está disponible ahora. Explora el resto del catálogo abajo.</p>
</div>
<?php endif; ?>

<nav class="chips" id="chips"></nav>
<main class="grid" id="grid"></main>
<p class="empty" id="empty" hidden>No hay productos con ese filtro.</p>

<?php if ( $reviews ) : ?>
<section class="rev-sec">
  <h2 style="font-size:16px;margin:0 0 8px">Reseñas de clientes</h2>
  <?php foreach ( array_slice( $reviews, 0, 5 ) as $rv ) : ?>
  <div class="rev-card">
    <div style="display:flex;justify-content:space-between;font-size:13px"><b><?php echo esc_html( $rv['author'] ); ?></b><span style="color:#D97706"><?php echo esc_html( str_repeat( '★', $rv['rating'] ) ); ?></span></div>
    <p style="margin:4px 0 0;font-size:13px;color:var(--muted)"><?php echo esc_html( $rv['comment'] ); ?></p>
  </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<footer>© <?php echo esc_html( wp_date( 'Y' ) . ' ' . $brand['name'] ); ?></footer>

<button type="button" class="cart-bar" id="cartBar" hidden>
  <span id="cartBarLbl">Ver pedido</span>
  <span id="cartBarTot">USD 0.00</span>
</button>

<!-- Ficha de producto -->
<div class="bk" id="mProd" hidden><div class="sh" id="mProdIn"></div></div>
<!-- Carrito + Checkout 1 pantalla -->
<div class="bk" id="mCart" hidden><div class="sh" id="mCartIn"></div></div>
<div class="toast" id="toast" hidden></div>
<?php if ( class_exists( 'CVD_Seller_Receipt' ) ) { echo CVD_Seller_Receipt::script_tags(); } ?>
<script>
(function(){
  var D = <?php echo wp_json_encode( $data ); ?>;
  var CHIPS = <?php echo wp_json_encode( $chips ); ?>;
  var cur = 'USD', activeChip = 'all', q = '', cart = [], appliedCoupon = null, preferredDeliv = 'envio';
  try { var sd = localStorage.getItem('cvd_deliv_'+D.slug); if(sd==='envio'||sd==='recogida') preferredDeliv=sd; } catch(e){}
  var $ = function(id){ return document.getElementById(id); };
  function esc(s){ return String(s||'').replace(/[&<>"']/g,function(m){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];}); }
  function normStr(s){ return String(s||'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,''); }
  function fmtCupNum(n){ return String(Math.round(Number(n||0))).replace(/\B(?=(\d{3})+(?!\d))/g,'.') + ' CUP'; }
  function toast(m){ var t=$('toast'); t.textContent=m; t.hidden=false; clearTimeout(t._t); t._t=setTimeout(function(){t.hidden=true;},2200); }
  function fmt(usd){
    if(cur==='CUP' && D.rate>0){ return fmtCupNum(usd*D.rate); }
    return 'USD ' + Number(usd).toFixed(2);
  }
  function offerPct(reg, now){
    reg = Number(reg||0); now = Number(now||0);
    if(!(reg > now && now > 0)) return 0;
    return Math.round(((reg - now) / reg) * 100);
  }
  function calcStoreStatus(){
    var h = D.hours;
    if(!h || !h.configured || !h.days) return null;
    if(h.manualClosed) return { isOpen:false, label:'Cerrado', detail: h.manualReason || 'Cierre temporal' };
    try {
      var parts = new Intl.DateTimeFormat('en-US', { timeZone:'America/Havana', weekday:'short', hour:'2-digit', minute:'2-digit', hour12:false }).formatToParts(new Date());
      var map = {}; parts.forEach(function(p){ map[p.type]=p.value; });
      var wdMap = { Mon:1, Tue:2, Wed:3, Thu:4, Fri:5, Sat:6, Sun:7 };
      var dow = wdMap[map.weekday] || 1;
      var hh = Number(map.hour||0); if(hh===24) hh=0;
      var mins = hh*60 + Number(map.minute||0);
      var toMin = function(s){ var a=String(s||'09:00').split(':'); return Number(a[0]||0)*60+Number(a[1]||0); };
      var trim0 = function(s){ return String(s||'').replace(/^0/,''); };
      var dNames = {1:'el lunes',2:'el martes',3:'el miércoles',4:'el jueves',5:'el viernes',6:'el sábado',7:'el domingo'};
      var td = h.days[String(dow)];
      if(td && td.open){
        var f = toMin(td.from), t = toMin(td.to);
        if(mins >= f && mins < t){
          var rem = t - mins, rh = Math.floor(rem/60), rm = rem%60;
          return { isOpen:true, label:'Abierto', detail:'Cierra en '+(rh>0?(rh+'h'+(rm>0?' '+rm+'m':'')):(rm+'m')) };
        }
        if(mins < f) return { isOpen:false, label:'Cerrado', detail:'Abre hoy a las '+trim0(td.from) };
      }
      for(var i=1;i<=7;i++){
        var nd = ((dow - 1 + i) % 7) + 1;
        var nr = h.days[String(nd)];
        if(nr && nr.open){
          return { isOpen:false, label:'Cerrado', detail:'Abre '+(i===1?'mañana':dNames[nd])+' a las '+trim0(nr.from) };
        }
      }
    } catch(e){}
    return null;
  }
  function refreshHoursUi(){
    var st = calcStoreStatus();
    if(!st || !$('stLbl')) return;
    $('stLbl').textContent = st.label;
    if($('stDet')) $('stDet').textContent = st.detail ? '· ' + st.detail : '';
    if($('stDot')) $('stDot').className = 'st-dot' + (st.isOpen ? '' : ' off');
  }
  function syncDelivPills(){
    if($('pillDeliv')) $('pillDeliv').classList.toggle('on', preferredDeliv==='envio');
    if($('pillPickup')) $('pillPickup').classList.toggle('on', preferredDeliv==='recogida');
  }
  if($('btnHours')) $('btnHours').onclick = function(){
    var h = D.hours || {};
    var names = ['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'];
    var rows = names.map(function(nm, idx){
      var d = (h.days && h.days[String(idx+1)]) || {};
      return '<tr><td>'+nm+'</td><td>'+(d.open ? (d.from.replace(/^0/,'')+' – '+d.to.replace(/^0/,'')) : 'Cerrado')+'</td></tr>';
    }).join('');
    $('mProdIn').innerHTML = '<div class="sh-hdr"><h2>Horario de '+esc(D.name)+'</h2><button type="button" class="xbtn" id="pClose">×</button></div>'
      + '<table class="hr-tbl">'+rows+'</table>'
      + (D.address ? '<p style="font-size:13px;color:var(--muted);margin:4px 0 12px">'+esc(D.address)+'</p>' : '')
      + '<button type="button" class="btn-main" id="hrOk">Entendido</button>';
    $('pClose').onclick = $('hrOk').onclick = function(){ $('mProd').hidden = true; };
    $('mProd').hidden = false;
  };
  function openDeliveryInfo(mode){
    var isPick = mode === 'recogida';
    var list = isPick ? ((D.rules && D.rules.pickup) || []) : ((D.rules && D.rules.delivery) || []);
    if(!list.length){
      list = isPick
        ? ['Recogida gratis en tienda.', D.address ? 'Dirección: '+D.address : 'Se coordina la entrega por WhatsApp.']
        : ['Entrega a domicilio disponible.', (D.shipping && D.shipping.mode==='aparte') ? 'La mensajería es un servicio aparte y se coordina al confirmar.' : 'El costo de envío se calcula al finalizar el pedido.'];
    }
    $('mProdIn').innerHTML = '<div class="sh-hdr"><h2>'+(isPick?'Recogida en tienda':'Envío a domicilio')+'</h2><button type="button" class="xbtn" id="pClose">×</button></div>'
      + '<ul class="rule-list">'+list.map(function(x){ return '<li>'+esc(x)+'</li>'; }).join('')+'</ul>'
      + '<button type="button" class="btn-main" id="dlChoose">'+(isPick?'Elegir recogida':'Elegir domicilio')+'</button>';
    $('pClose').onclick = function(){ $('mProd').hidden = true; };
    $('dlChoose').onclick = function(){
      preferredDeliv = isPick ? 'recogida' : 'envio';
      try { localStorage.setItem('cvd_deliv_'+D.slug, preferredDeliv); } catch(e){}
      syncDelivPills();
      $('mProd').hidden = true;
      toast(isPick ? 'Recogida seleccionada' : 'Domicilio seleccionado');
    };
    $('mProd').hidden = false;
  }
  if($('pillDeliv')) $('pillDeliv').onclick = function(){ openDeliveryInfo('envio'); };
  if($('pillPickup')) $('pillPickup').onclick = function(){ openDeliveryInfo('recogida'); };
  syncDelivPills();
  refreshHoursUi();
  setInterval(refreshHoursUi, 60000);
  document.addEventListener('visibilitychange', function(){ if(!document.hidden) refreshHoursUi(); });
  function unitPrice(item, vkey, qty){
    var base = Number(item.price);
    if(item.variants && vkey){
      var v = item.variants.options.find(function(o){ return o.key===vkey; });
      if(v && Number(v.price)>0) base = Number(v.price);
    }
    if(qty>1 && item.wholesale && item.wholesale.length){
      var tiers = item.wholesale.slice().sort(function(a,b){ return Number(a.min_qty)-Number(b.min_qty); });
      tiers.forEach(function(t){
        if(qty >= Number(t.min_qty)){
          if(t.type==='price' && Number(t.value)>0 && Number(t.value)<base) base = Number(t.value);
          else if(t.type!=='price' && Number(t.value)>0 && Number(t.value)<=90) base = Math.round(base*(1-Number(t.value)/100)*100)/100;
        }
      });
    }
    return base;
  }

  function renderChips(){
    $('chips').innerHTML = CHIPS.map(function(c){
      return '<button type="button" class="chip'+(c.id===activeChip?' on':'')+'" data-c="'+esc(c.id)+'">'+esc(c.label)+' ('+c.n+')</button>';
    }).join('');
  }
  $('chips').addEventListener('click', function(e){
    var b = e.target.closest('.chip'); if(!b) return;
    activeChip = b.getAttribute('data-c'); renderChips(); renderGrid();
  });
  $('q').addEventListener('input', function(){ q = this.value.trim().toLowerCase(); renderGrid(); });

  if($('cUsd')){
    $('cUsd').addEventListener('click', function(){ cur='USD'; $('cUsd').setAttribute('aria-pressed','true'); $('cCup').setAttribute('aria-pressed','false'); renderGrid(); updateCartBar(); });
    $('cCup').addEventListener('click', function(){ cur='CUP'; $('cCup').setAttribute('aria-pressed','true'); $('cUsd').setAttribute('aria-pressed','false'); renderGrid(); updateCartBar(); });
  }

  function renderGrid(){
    var nq = normStr(q);
    var list = D.items.filter(function(it){
      if(activeChip!=='all' && (!it.chips || it.chips.indexOf(activeChip)<0)) return false;
      if(nq && normStr(it.title).indexOf(nq)<0 && normStr(it.desc||'').indexOf(nq)<0) return false;
      return true;
    });
    $('empty').hidden = list.length > 0;
    $('grid').innerHTML = list.map(function(it){
      var out = it.vis==='agotado' || (it.stock!==null && it.stock<=0);
      var hasW = it.wholesale && it.wholesale.length > 0;
      var pct = offerPct(it.regPrice, it.price);
      var badge = out ? '<span class="cbadge">Agotado</span>'
        : (pct > 0 ? '<span class="cbadge off">-'+pct+' %</span>' : (hasW ? '<span class="cbadge w">Mayorista</span>' : ''));
      return '<article class="card'+(out?' out':'')+'" data-id="'+it.id+'">'
        + badge
        + (it.imgSm ? '<img class="cimg" src="'+esc(it.imgSm)+'" alt="'+esc(it.title)+'" loading="lazy">' : '<div class="cph">'+esc(it.title.slice(0,2).toUpperCase())+'</div>')
        + '<div class="cbody"><div class="ctit">'+esc(it.title)+'</div>'
        + (pct > 0 ? '<div class="creg">'+esc(fmt(it.regPrice))+'</div>' : '')
        + '<div class="cprice">'+esc(fmt(it.price))+'</div>'
        + (cur==='USD' && D.rate>0 ? '<div class="ccup">'+fmtCupNum(it.price*D.rate)+'</div>' : '')
        + '<button type="button" class="cadd" '+(out?'disabled':'')+' data-open="'+it.id+'">'+(out?'Agotado':(it.variants?'Elegir opción':'Añadir'))+'</button>'
        + '</div></article>';
    }).join('');
  }

  $('grid').addEventListener('click', function(e){
    var card = e.target.closest('.card'); if(!card) return;
    var it = D.items.find(function(x){ return x.id === Number(card.getAttribute('data-id')); });
    if(it) openProduct(it);
  });

  function pingConsulta(id){
    try{ var f=new FormData(); f.append('id',id); f.append('ref',D.ref||''); navigator.sendBeacon(D.consulta,f); }catch(x){}
  }

  function openProduct(it){
    pingConsulta(it.id);
    var selVar = it.variants && it.variants.options.length ? (it.variants.options.find(function(o){return o.stock>0;}) || it.variants.options[0]).key : '';
    var qty = 1;
    var gal = it.gallery && it.gallery.length ? it.gallery : (it.imgLg ? [it.imgLg] : []);
    var curImg = gal[0] || '';

    function draw(){
      var vObj = (it.variants && selVar) ? it.variants.options.find(function(o){return o.key===selVar;}) : null;
      var maxStk = vObj ? vObj.stock : (it.stock===null ? 99 : it.stock);
      var out = it.vis==='agotado' || maxStk <= 0;
      if(qty > Math.max(1, maxStk)) qty = Math.max(1, maxStk);
      var up = unitPrice(it, selVar, qty);
      var mainImg = (vObj && vObj.photo) ? vObj.photo : curImg;

      var h = '<div class="sh-hdr"><h2>'+esc(it.title)+'</h2><button type="button" class="xbtn" id="pClose">×</button></div>';
      if(mainImg){
        h += '<img class="gal-main" src="'+esc(mainImg)+'" alt="">';
        if(gal.length > 1){
          h += '<div class="gal-thumbs">' + gal.map(function(u){ return '<img src="'+esc(u)+'" class="'+(u===mainImg?'on':'')+'" data-g="'+esc(u)+'">'; }).join('') + '</div>';
        }
      }
      var vReg = (vObj && vObj.regPrice) ? Number(vObj.regPrice) : Number(it.regPrice||0);
      var vPct = offerPct(vReg, up);
      if(vPct > 0) h += '<div style="display:flex;align-items:center;gap:8px;margin-top:12px"><span class="creg" style="font-size:14px">'+esc(fmt(vReg))+'</span><span style="background:var(--accent);color:#fff;font-size:11.5px;font-weight:800;padding:2px 7px;border-radius:6px">-'+vPct+' %</span></div>';
      h += '<div style="margin-top:'+(vPct>0?'2':'12')+'px;font-size:20px;font-weight:800;color:var(--brand)">'+esc(fmt(up))+'</div>';
      if(cur==='USD' && D.rate>0) h += '<div style="font-size:12px;color:var(--muted)">'+fmtCupNum(up*D.rate)+'</div>';
      if(it.desc) h += '<p style="font-size:13.5px;color:#334155;white-space:pre-line;margin:10px 0">'+esc(it.desc)+'</p>';
      if(it.variants){
        h += '<div style="font-size:12.5px;font-weight:700;margin-top:8px">'+esc(it.variants.label)+'</div><div class="vpills">';
        it.variants.options.forEach(function(o){
          h += '<button type="button" class="vpill'+(o.key===selVar?' on':'')+'" '+(o.stock<=0?'disabled':'')+' data-v="'+esc(o.key)+'">'+esc(o.label)+' · USD '+Number(o.price).toFixed(2)+'</button>';
        });
        h += '</div>';
      }
      if(it.wholesale && it.wholesale.length){
        h += '<div class="wtbl"><b>Precio mayorista:</b> ' + it.wholesale.map(function(t){
          return t.min_qty+'+ uds → '+(t.type==='price'?'USD '+Number(t.value).toFixed(2):t.value+' % dto');
        }).join(' · ') + '</div>';
      }
      if(!out){
        h += '<div class="qty-row"><button type="button" class="qbtn" id="qM">−</button><b style="min-width:26px;text-align:center">'+qty+'</b><button type="button" class="qbtn" id="qP">+</button><span style="font-size:12px;color:var(--muted)">'+(it.stock!==null?'Disponibles: '+maxStk:'Disponible')+'</span></div>';
        h += '<button type="button" class="btn-main" id="pAdd">Añadir · '+esc(fmt(up*qty))+'</button>';
      } else {
        h += '<button type="button" class="btn-main" disabled>Agotado</button>';
      }
      $('mProdIn').innerHTML = h;
      $('pClose').onclick = function(){ $('mProd').hidden = true; };
      $('mProdIn').querySelectorAll('[data-g]').forEach(function(im){ im.onclick=function(){ curImg=im.getAttribute('data-g'); draw(); }; });
      $('mProdIn').querySelectorAll('[data-v]').forEach(function(vp){ vp.onclick=function(){ selVar=vp.getAttribute('data-v'); qty=1; draw(); }; });
      if($('qM')) $('qM').onclick = function(){ if(qty>1){ qty--; draw(); } };
      if($('qP')) $('qP').onclick = function(){ if(qty<maxStk){ qty++; draw(); } else toast('Solo quedan '+maxStk); };
      if($('pAdd')) $('pAdd').onclick = function(){
        var ex = cart.find(function(c){ return c.id===it.id && c.vkey===selVar; });
        if(ex){ ex.qty = Math.min(maxStk, ex.qty + qty); }
        else { cart.push({ id: it.id, vkey: selVar, vlabel: vObj ? (it.variants.label+': '+vObj.label) : '', qty: qty }); }
        $('mProd').hidden = true;
        updateCartBar();
        toast('Añadido al pedido');
      };
    }
    draw();
    $('mProd').hidden = false;
  }

  function cartSubtotal(){
    var s = 0;
    cart.forEach(function(c){
      var it = D.items.find(function(x){return x.id===c.id;});
      if(it) s += unitPrice(it, c.vkey, c.qty) * c.qty;
    });
    return Math.round(s*100)/100;
  }

  function updateCartBar(){
    var n = cart.reduce(function(a,b){return a+b.qty;}, 0);
    $('bagCount').textContent = n;
    $('bagCount').hidden = n <= 0;
    $('cartBar').hidden = n <= 0;
    if(n > 0){
      $('cartBarLbl').textContent = n + (n===1?' artículo · Finalizar':' artículos · Finalizar');
      $('cartBarTot').textContent = fmt(cartSubtotal());
    }
  }

  function openCheckout(){
    if(!cart.length){ toast('Tu carrito está vacío'); return; }
    var sh = D.shipping || {};
    var munis = (sh.municipalities || []).filter(function(m){ return m.active !== false; });
    var payMethods = ((D.payments && D.payments.methods) || []).filter(function(m){ return m.active; });
    if(!payMethods.length) payMethods = [{key:'efectivo',label:'Efectivo',details:'Pago contra entrega'}];

    var deliv = (sh.pickup_enabled !== false && preferredDeliv === 'recogida') ? 'recogida' : 'envio';
    var selMuni = munis[0] ? munis[0].name : 'Playa', kmVal = 3, selPay = payMethods[0].key;
    var isAparte = (sh.mode === 'aparte' || !sh.mode);

    function calcShip(sub){
      if(deliv === 'recogida' || isAparte) return 0;
      if(sh.free_over_usd > 0 && sub >= sh.free_over_usd) return 0;
      if(sh.mode === 'km' && D.rate > 0){
        return Math.round((Math.max(1, Number(kmVal||1)) * Number(sh.per_km_cup||150) / D.rate)*100)/100;
      }
      var m = munis.find(function(x){ return x.name === selMuni; });
      return m ? Number(m.usd||0) : 0;
    }

    function calcDisc(sub){
      if(!appliedCoupon) return 0;
      if(sub < Number(appliedCoupon.min||0)) return 0;
      if(appliedCoupon.type === 'fixed') return Math.min(sub, Number(appliedCoupon.val||0));
      return Math.round(sub * (Number(appliedCoupon.val||0)/100) * 100)/100;
    }

    function draw(){
      var sub = cartSubtotal(), disc = calcDisc(sub), ship = calcShip(sub - disc), tot = Math.max(0, Math.round((sub - disc + ship)*100)/100);
      var pmObj = payMethods.find(function(m){return m.key===selPay;}) || payMethods[0];
      var h = '<div class="sh-hdr"><h2>Finalizar pedido</h2><button type="button" class="xbtn" id="cClose">×</button></div>';
      h += '<div>' + cart.map(function(c, idx){
        var it = D.items.find(function(x){return x.id===c.id;}); if(!it) return '';
        var up = unitPrice(it, c.vkey, c.qty);
        return '<div class="cline"><div><b>'+esc(it.title)+'</b>'+(c.vlabel?'<div style="font-size:11.5px;color:var(--muted)">'+esc(c.vlabel)+'</div>':'')+'<div style="font-size:12px;color:var(--brand)">'+c.qty+' × '+esc(fmt(up))+'</div></div>'
          + '<button type="button" class="xbtn" data-rm="'+idx+'" style="width:28px;height:28px;font-size:14px">×</button></div>';
      }).join('') + '</div>';

      h += '<form id="coForm" style="margin-top:12px">';
      h += '<div class="row2"><div class="fld"><label>Tu nombre</label><input class="inp" name="buyer" required placeholder="Nombre y apellido"></div>'
        + '<div class="fld"><label>WhatsApp (+53)</label><input class="inp" name="phone" type="tel" inputmode="numeric" required placeholder="51234567"></div></div>';

      h += '<div class="fld"><label>Entrega</label><div class="vpills">'
        + '<button type="button" class="vpill'+(deliv==='envio'?' on':'')+'" data-dl="envio">Envío a domicilio</button>'
        + (sh.pickup_enabled !== false ? '<button type="button" class="vpill'+(deliv==='recogida'?' on':'')+'" data-dl="recogida">Recogida gratis</button>' : '')
        + '</div></div>';

      if(deliv === 'envio'){
        if(sh.mode === 'km'){
          h += '<div class="row2"><div class="fld"><label>Distancia aprox. (km)</label><input class="inp" id="coKm" type="number" min="1" max="60" value="'+kmVal+'"></div>'
            + '<div class="fld"><label>Dirección</label><input class="inp" name="address" required placeholder="Calle, número, entre calles"></div></div>';
        } else if(isAparte) {
          h += '<div class="fld"><label>Municipio</label><select class="inp" id="coMuni">'
            + munis.map(function(m){ return '<option value="'+esc(m.name)+'"'+(m.name===selMuni?' selected':'')+'>'+esc(m.name)+'</option>'; }).join('')
            + '</select></div><div class="fld"><label>Dirección exacta</label><input class="inp" name="address" required placeholder="Calle, número, entre calles"></div>'
            + '<div class="pay-box" style="margin-bottom:10px">Mensajería aparte · se coordina al confirmar.'+(D.rules && D.rules.delivery && D.rules.delivery.length ? ' '+esc(D.rules.delivery.slice(1).join(' ')) : '')+'</div>';
        } else {
          h += '<div class="fld"><label>Municipio</label><select class="inp" id="coMuni">'
            + munis.map(function(m){ return '<option value="'+esc(m.name)+'"'+(m.name===selMuni?' selected':'')+'>'+esc(m.name)+' (USD '+Number(m.usd).toFixed(2)+')</option>'; }).join('')
            + '</select></div><div class="fld"><label>Dirección exacta</label><input class="inp" name="address" required placeholder="Calle, número, entre calles"></div>';
        }
      }

      h += '<div class="fld"><label>Método de pago</label><div class="vpills">'
        + payMethods.map(function(m){ return '<button type="button" class="vpill'+(m.key===selPay?' on':'')+'" data-pm="'+esc(m.key)+'">'+esc(m.label)+'</button>'; }).join('')
        + '</div>' + (pmObj.details ? '<div class="pay-box">'+esc(pmObj.details)+'</div>' : '') + '</div>';

      if(selPay !== 'efectivo'){
        h += '<div class="fld"><label>Captura de pago '+(D.payments && D.payments.require_receipt ? '(obligatoria)' : '(opcional)')+'</label>'
          + '<input class="inp" style="padding:8px" type="file" name="receipt" accept="image/*,.pdf"'+(D.payments && D.payments.require_receipt ? ' required' : '')+'></div>';
      }

      if(D.coupons && D.coupons.length){
        h += '<div class="fld"><label>Cupón de descuento</label><div style="display:flex;gap:6px"><input class="inp" id="coCupInp" placeholder="Código" value="'+(appliedCoupon?esc(appliedCoupon.code):'')+'"><button type="button" class="btn-sec" id="coCupBtn" style="width:auto;padding:0 14px">Aplicar</button></div></div>';
      }

      h += '<div class="fld"><label>Nota para la tienda (opcional)</label><input class="inp" name="public_note" maxlength="300" placeholder="Ej. Entregar después de las 3 pm"></div>';

      var shipLbl = deliv==='recogida' ? 'Recogida gratis' : (isAparte ? 'Mensajería aparte' : (ship>0 ? fmt(ship) : 'Gratis'));
      h += '<div class="tot-box">'
        + '<div class="tot-row"><span>Subtotal</span><b>'+esc(fmt(sub))+'</b></div>'
        + (disc>0 ? '<div class="tot-row" style="color:#15803D"><span>Descuento ('+esc(appliedCoupon.code)+')</span><b>−'+esc(fmt(disc))+'</b></div>' : '')
        + '<div class="tot-row"><span>Entrega</span><b>'+esc(shipLbl)+'</b></div>'
        + '<div class="tot-row big"><span>Total</span><span>USD '+tot.toFixed(2)+(D.rate>0?' · '+fmtCupNum(tot*D.rate):'')+'</span></div>'
        + '</div>';

      h += '<div id="coErr" style="color:#B91C1C;font-size:12.5px;font-weight:600;margin-bottom:8px"></div>';
      h += '<button type="submit" class="btn-main" id="coSubmit">Confirmar pedido</button></form>';

      $('mCartIn').innerHTML = h;
      $('cClose').onclick = function(){ $('mCart').hidden = true; };
      $('mCartIn').querySelectorAll('[data-rm]').forEach(function(b){ b.onclick=function(){ cart.splice(Number(b.getAttribute('data-rm')),1); updateCartBar(); if(!cart.length){$('mCart').hidden=true;} else draw(); }; });
      $('mCartIn').querySelectorAll('[data-dl]').forEach(function(b){ b.onclick=function(){ deliv=b.getAttribute('data-dl'); draw(); }; });
      $('mCartIn').querySelectorAll('[data-pm]').forEach(function(b){ b.onclick=function(){ selPay=b.getAttribute('data-pm'); draw(); }; });
      if($('coMuni')) $('coMuni').onchange = function(){ selMuni = this.value; draw(); };
      if($('coKm')) $('coKm').oninput = function(){ kmVal = this.value; draw(); };
      if($('coCupBtn')) $('coCupBtn').onclick = function(){
        var code = ($('coCupInp').value||'').trim().toUpperCase();
        var f = D.coupons.find(function(x){return x.code===code;});
        if(!f){ toast('Cupón no válido'); appliedCoupon=null; } else { appliedCoupon=f; toast('Cupón aplicado'); }
        draw();
      };
      $('coForm').onsubmit = function(e){
        e.preventDefault();
        var btn = $('coSubmit'); btn.disabled = true; btn.textContent = 'Confirmando…'; $('coErr').textContent = '';
        var fd = new FormData(this);
        fd.append('lines', JSON.stringify(cart));
        fd.append('delivery_mode', deliv);
        fd.append('municipality', deliv==='envio' ? selMuni : '');
        fd.append('km', deliv==='envio' ? kmVal : 0);
        fd.append('payment_method', selPay);
        fd.append('coupon', appliedCoupon ? appliedCoupon.code : '');
        fd.append('ref', D.ref || '');
        fetch(D.checkout, { method: 'POST', body: fd })
          .then(function(r){ return r.json(); })
          .then(function(res){
            btn.disabled = false; btn.textContent = 'Confirmar pedido';
            if(!res.ok){ $('coErr').textContent = res.error || 'No se pudo crear el pedido.'; return; }
            cart = []; appliedCoupon = null; updateCartBar();
            $('mCartIn').innerHTML = '<div style="text-align:center;padding:12px 4px">'
              + '<div style="width:52px;height:52px;margin:0 auto 10px;border-radius:50%;background:#DCFCE7;color:#15803D;display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:800">✓</div>'
              + '<h2 style="margin:0 0 6px">¡Pedido #'+res.orderId+' confirmado!</h2>'
              + '<p style="margin:0 0 14px;font-size:13.5px;color:var(--muted)">Descarga tu vale con QR o envíalo por WhatsApp a '+esc(D.name)+'.</p>'
              + '<button type="button" class="btn-main" id="coDlPng" style="margin-bottom:8px">Descargar vale PNG</button>'
              + '<a class="btn-sec" style="margin-bottom:8px" href="'+esc(res.waUrl)+'" target="_blank" rel="noopener">Enviar por WhatsApp</a>'
              + '<a class="btn-sec" href="'+esc(res.trackUrl)+'">Ver vale y seguimiento</a>'
              + '</div>';
            if($('coDlPng') && res.receipt && window.CVSellerReceipt){
              $('coDlPng').onclick = function(){ window.CVSellerReceipt.downloadPng(res.receipt).then(function(){ toast('Vale PNG descargado'); }); };
            }
          })
          .catch(function(){ btn.disabled=false; btn.textContent='Confirmar pedido'; $('coErr').textContent='Error de conexión.'; });
      };
    }
    draw();
    $('mCart').hidden = false;
  }

  $('btnBag').onclick = openCheckout;
  $('cartBar').onclick = openCheckout;
  $('mProd').addEventListener('click', function(e){ if(e.target===$('mProd')) $('mProd').hidden=true; });
  $('mCart').addEventListener('click', function(e){ if(e.target===$('mCart')) $('mCart').hidden=true; });

  renderChips();
  renderGrid();
  if(D.focusId){
    var fi = D.items.find(function(x){return x.id===D.focusId;});
    if(fi) openProduct(fi);
  }
})();
</script>
</body></html>
		<?php
	}

	/** POST /<marca>/checkout/ — crea pedido multi-línea con stock atómico y tasa congelada. */
	public static function handle_checkout( WP_User $seller ): void {
		if ( 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
			wp_send_json( array( 'ok' => false, 'error' => 'Método no permitido.' ), 405 );
		}
		if ( ! class_exists( 'CVD_Seller_Panel' ) && is_readable( __DIR__ . '/class-cvd-seller-panel.php' ) ) {
			require_once __DIR__ . '/class-cvd-seller-panel.php';
		}

		$buyer = trim( sanitize_text_field( (string) wp_unslash( $_POST['buyer'] ?? '' ) ) ); // phpcs:ignore
		$phone = preg_replace( '/\D+/', '', (string) wp_unslash( $_POST['phone'] ?? '' ) ); // phpcs:ignore
		if ( 8 === strlen( $phone ) && '5' === $phone[0] ) { $phone = '53' . $phone; }
		if ( mb_strlen( $buyer ) < 2 || strlen( $phone ) < 8 ) {
			wp_send_json( array( 'ok' => false, 'error' => 'Escribe tu nombre y tu WhatsApp (+53).' ), 422 );
		}
		$lines_raw = json_decode( (string) wp_unslash( $_POST['lines'] ?? '[]' ), true ); // phpcs:ignore
		if ( ! is_array( $lines_raw ) || empty( $lines_raw ) ) {
			wp_send_json( array( 'ok' => false, 'error' => 'Tu carrito está vacío.' ), 422 );
		}

		$deliv = sanitize_key( (string) wp_unslash( $_POST['delivery_mode'] ?? 'envio' ) ); // phpcs:ignore
		$muni  = sanitize_text_field( (string) wp_unslash( $_POST['municipality'] ?? '' ) ); // phpcs:ignore
		$addr  = sanitize_text_field( (string) wp_unslash( $_POST['address'] ?? '' ) ); // phpcs:ignore
		$km    = max( 0, (int) ( $_POST['km'] ?? 0 ) ); // phpcs:ignore
		$pm    = sanitize_key( (string) wp_unslash( $_POST['payment_method'] ?? 'efectivo' ) ); // phpcs:ignore
		$cp_in = strtoupper( trim( sanitize_text_field( (string) wp_unslash( $_POST['coupon'] ?? '' ) ) ) ); // phpcs:ignore
		$ref   = strtoupper( trim( sanitize_text_field( (string) wp_unslash( $_POST['ref'] ?? '' ) ) ) ); // phpcs:ignore
		$pnote = mb_substr( sanitize_textarea_field( (string) wp_unslash( $_POST['public_note'] ?? '' ) ), 0, 500 ); // phpcs:ignore

		$rate = self::rate_for( $seller->ID );
		$taken = array();
		$resolved = array();
		$subtotal = 0.0;

		foreach ( $lines_raw as $ln ) {
			$iid  = absint( $ln['id'] ?? 0 );
			$qty  = max( 1, min( 999, (int) ( $ln['qty'] ?? 1 ) ) );
			$vkey = sanitize_title( (string) ( $ln['vkey'] ?? '' ) );
			$post = get_post( $iid );
			if ( ! $post || CVD_Seller_Store::ITEM !== $post->post_type || (int) $post->post_author !== (int) $seller->ID || 'publish' !== $post->post_status ) {
				foreach ( $taken as $tk ) { CVD_Seller_Panel::stock_give_back( $tk['id'], $tk['qty'], $tk['v'] ); }
				wp_send_json( array( 'ok' => false, 'error' => 'Uno de los productos ya no está disponible.' ), 422 );
			}
			$base = (float) get_post_meta( $iid, '_cvd_si_price', true );
			$vlabel = '';
			$vdata = self::variants_of( $iid );
			if ( $vdata ) {
				$vo = '' !== $vkey ? self::variant_find( $vdata, $vkey ) : null;
				if ( ! $vo ) {
					foreach ( $taken as $tk ) { CVD_Seller_Panel::stock_give_back( $tk['id'], $tk['qty'], $tk['v'] ); }
					wp_send_json( array( 'ok' => false, 'error' => 'Elige una opción válida para ' . self::clean( $post->post_title ) ), 422 );
				}
				$vkey   = $vo['key'];
				$vlabel = $vdata['label'] . ': ' . $vo['label'];
				if ( isset( $vo['price'] ) && (float) $vo['price'] > 0 ) { $base = (float) $vo['price']; }
			} else {
				$vkey = '';
			}
			if ( ! CVD_Seller_Panel::stock_take( $iid, $qty, $vkey ) ) {
				foreach ( $taken as $tk ) { CVD_Seller_Panel::stock_give_back( $tk['id'], $tk['qty'], $tk['v'] ); }
				wp_send_json( array( 'ok' => false, 'error' => 'Un producto se agotó mientras comprabas: ' . self::clean( $post->post_title ) ), 409 );
			}
			$taken[] = array( 'id' => $iid, 'qty' => $qty, 'v' => $vkey );
			$tiers = get_post_meta( $iid, '_cvd_si_wholesale', true );
			$wp_calc = class_exists( 'CVD_Seller_Plans' ) && is_array( $tiers )
				? CVD_Seller_Plans::apply_wholesale( $base, $qty, $tiers )
				: array( 'unit' => $base );
			$unit = (float) $wp_calc['unit'];
			$subtotal += round( $unit * $qty, 2 );
			$resolved[] = array(
				'item'    => $iid,
				'title'   => self::clean( $post->post_title ),
				'variant' => $vkey,
				'vlabel'  => $vlabel,
				'qty'     => $qty,
				'unit'    => $unit,
				'total'   => round( $unit * $qty, 2 ),
			);
		}

		// Cupón
		$disc = 0.0;
		$coupon_used = '';
		if ( '' !== $cp_in && class_exists( 'CVD_Seller_Plans' ) ) {
			foreach ( CVD_Seller_Plans::coupons_of( $seller->ID ) as $cp ) {
				if ( ! empty( $cp['active'] ) && strtoupper( (string) ( $cp['code'] ?? '' ) ) === $cp_in ) {
					if ( $subtotal >= (float) ( $cp['min_usd'] ?? 0 ) ) {
						$coupon_used = $cp_in;
						$disc = 'fixed' === ( $cp['type'] ?? '' )
							? min( $subtotal, (float) ( $cp['value'] ?? 0 ) )
							: round( $subtotal * ( (float) ( $cp['value'] ?? 0 ) / 100 ), 2 );
					}
					break;
				}
			}
		}

		// Envío
		$ship_usd = 0.0;
		if ( 'envio' === $deliv && class_exists( 'CVD_Seller_Plans' ) ) {
			$sh = CVD_Seller_Plans::shipping_of( $seller->ID );
			if ( 'aparte' === ( $sh['mode'] ?? 'aparte' ) ) {
				$ship_usd = 0.0;
			} elseif ( $sh['free_over_usd'] > 0 && ( $subtotal - $disc ) >= $sh['free_over_usd'] ) {
				$ship_usd = 0.0;
			} elseif ( 'km' === $sh['mode'] && $rate > 0 ) {
				$ship_usd = round( ( max( 1, $km ) * $sh['per_km_cup'] ) / $rate, 2 );
			} else {
				foreach ( $sh['municipalities'] as $mo ) {
					if ( ( $mo['name'] ?? '' ) === $muni ) { $ship_usd = round( (float) ( $mo['usd'] ?? 0 ), 2 ); break; }
				}
			}
		}

		$total = max( 0.01, round( $subtotal - $disc + $ship_usd, 2 ) );

		// Captura de pago opcional/obligatoria
		$receipt_id = 0;
		if ( ! empty( $_FILES['receipt']['tmp_name'] ) && UPLOAD_ERR_OK === (int) ( $_FILES['receipt']['error'] ?? 1 ) ) { // phpcs:ignore
			if ( (int) ( $_FILES['receipt']['size'] ?? 0 ) <= 8 * 1024 * 1024 ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$rid = media_handle_upload( 'receipt', 0 );
				if ( ! is_wp_error( $rid ) && $rid > 0 ) { $receipt_id = (int) $rid; }
			}
		}

		$first = $resolved[0];
		$post_title = count( $resolved ) > 1
			? $first['title'] . ' (+' . ( count( $resolved ) - 1 ) . ')'
			: $first['title'] . ( $first['vlabel'] ? ' (' . $first['vlabel'] . ')' : '' );

		$oid = (int) wp_insert_post( array(
			'post_type'   => CVD_Seller_Store::SALE,
			'post_status' => 'publish',
			'post_title'  => $post_title,
			'post_author' => $seller->ID,
		), true );
		if ( ! $oid ) {
			foreach ( $taken as $tk ) { CVD_Seller_Panel::stock_give_back( $tk['id'], $tk['qty'], $tk['v'] ); }
			wp_send_json( array( 'ok' => false, 'error' => 'No se pudo guardar el pedido.' ), 500 );
		}

		// Atribución gestora por ?ref=
		$gid = 0;
		if ( '' !== $ref ) {
			$gids = get_users( array( 'number' => 1, 'fields' => 'ids', 'meta_key' => '_cvd_referral_code', 'meta_value' => $ref ) );
			if ( $gids ) { $gid = (int) $gids[0]; }
		}
		$pct = CVD_Seller_Store::commission_pct( $seller->ID );
		$pct = $pct > 0 ? $pct : 10.0;
		$sp  = CVD_Seller_Store::split_commission( $total, $pct, $rate );

		$token = bin2hex( random_bytes( 12 ) );
		$meta = array(
			'_cvd_ss_item'                  => $first['item'],
			'_cvd_ss_qty'                   => $first['qty'],
			'_cvd_ss_variant'               => $first['variant'],
			'_cvd_ss_variant_label'         => $first['vlabel'],
			'_cvd_ss_lines'                 => $resolved,
			'_cvd_ss_subtotal'              => round( $subtotal, 2 ),
			'_cvd_ss_discount'              => round( $disc, 2 ),
			'_cvd_ss_coupon'                => $coupon_used,
			'_cvd_ss_shipping_usd'          => $ship_usd,
			'_cvd_ss_shipping_municipality' => $muni,
			'_cvd_ss_address'               => $addr,
			'_cvd_ss_delivery_mode'         => $deliv,
			'_cvd_ss_payment_method'        => $pm,
			'_cvd_ss_receipt_id'            => $receipt_id,
			'_cvd_ss_payment_verified'      => '0',
			'_cvd_ss_total'                 => $total,
			'_cvd_ss_rate'                  => $rate,
			'_cvd_ss_rate_source'           => ( (float) get_user_meta( $seller->ID, '_cvd_seller_custom_rate', true ) > 0 ? 'Tasa del día' : 'Tasa ElToque' ),
			'_cvd_ss_buyer'                 => $buyer,
			'_cvd_ss_phone'                 => $phone,
			'_cvd_ss_public_note'           => $pnote,
			'_cvd_ss_internal_note'         => '',
			'_cvd_ss_state'                 => 'ok',
			'_cvd_ss_status'                => 'nuevo',
			'_cvd_ss_stock_taken'           => '1',
			'_cvd_ss_channel'               => $gid ? 'gestora' : 'tienda',
			'_cvd_ss_track_token'           => $token,
			'_cvd_ss_gestora'               => $gid,
			'_cvd_ss_ref'                   => $gid ? $ref : '',
			'_cvd_ss_commission_pct'        => $pct,
			'_cvd_ss_commission_usd'        => $gid ? $sp['commissionUsd'] : 0,
			'_cvd_ss_gestora_usd'           => $gid ? $sp['commissionUsd'] : 0,
			'_cvd_ss_commission_state'      => $gid ? 'pendiente' : '',
		);
		foreach ( $meta as $k => $v ) { update_post_meta( $oid, $k, $v ); }

		if ( class_exists( 'CVD_Seller_Plans' ) ) {
			CVD_Seller_Plans::crm_upsert( $seller->ID, $phone, $buyer, 'compro', $total );
		}

		$brand = self::brand( $seller );
		$track_url = home_url( '/' . $brand['slug'] . '/pedido/' . $token . '/' );
		$order_post = get_post( $oid );
		$receipt = ( $order_post && class_exists( 'CVD_Seller_Receipt' ) ) ? CVD_Seller_Receipt::public_order( $seller, $order_post ) : null;
		$wa_lines = array( 'Hola ' . $brand['name'] . ', acabo de hacer el pedido #' . $oid . ':' );
		if ( $receipt ) {
			$wa_lines[] = 'Fecha: ' . $receipt['dateCuba'];
			$wa_lines[] = 'Cliente: ' . $receipt['buyer'];
			$wa_lines[] = '';
			foreach ( $receipt['lines'] as $rl ) {
				$wa_lines[] = '• ' . $rl['title'] . ( '' !== $rl['variant'] ? ' — ' . $rl['variant'] : '' ) . ' × ' . $rl['qty'] . ' = ' . CVD_Seller_Receipt::fmt_usd( (float) $rl['total'] );
			}
			$wa_lines[] = '';
			$wa_lines[] = 'Subtotal: ' . CVD_Seller_Receipt::fmt_usd( (float) $receipt['subtotal'] );
			$wa_lines[] = 'Descuento: ' . CVD_Seller_Receipt::fmt_usd( (float) $receipt['discount'] ) . ( $receipt['discount'] > 0 && $receipt['coupon'] ? ' (' . $receipt['coupon'] . ')' : '' );
			$wa_lines[] = 'Entrega: ' . $receipt['deliveryWa'];
			if ( '' !== $receipt['deliveryAddress'] ) { $wa_lines[] = 'Dirección: ' . $receipt['deliveryAddress']; }
			$wa_lines[] = 'Total: ' . CVD_Seller_Receipt::fmt_usd( (float) $receipt['total'] ) . ( $receipt['rate'] > 0 ? ' (' . CVD_Seller_Receipt::fmt_cup( (int) $receipt['totalCup'] ) . ')' : '' );
			if ( $receipt['rate'] > 0 ) { $wa_lines[] = $receipt['rateSource'] . ': ' . number_format( (float) $receipt['rate'], 0, ',', '.' ) . ' CUP por USD'; }
			$wa_lines[] = 'Pago: ' . $receipt['paymentLabel'] . ' · Pendiente';
			$wa_lines[] = 'Estado: Nuevo';
			if ( '' !== $receipt['publicNote'] ) { $wa_lines[] = 'Nota: ' . $receipt['publicNote']; }
			$wa_lines[] = 'Seguimiento y vale: ' . $track_url;
		}

		$seller_phone = CVD_Seller_Store::client_phone( $seller );
		$wa_url = 'https://wa.me/' . $seller_phone . '?text=' . rawurlencode( implode( "\n", $wa_lines ) );

		wp_send_json( array(
			'ok'       => true,
			'orderId'  => $oid,
			'trackUrl' => $track_url,
			'waUrl'    => $wa_url,
			'receipt'  => $receipt,
		), 201 );
	}

	/** GET /<marca>/pedido/<token>/ — seguimiento público (NUNCA muestra internal_note). */
	public static function render_tracking( WP_User $seller, string $token ): void {
		$posts = get_posts( array(
			'post_type'      => CVD_Seller_Store::SALE,
			'post_status'    => 'publish',
			'author'         => $seller->ID,
			'posts_per_page' => 1,
			'meta_key'       => '_cvd_ss_track_token',
			'meta_value'     => $token,
		) );
		if ( ! $posts ) {
			status_header( 404 );
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pedido no encontrado</title><body style="font-family:sans-serif;text-align:center;padding:40px"><h2>Pedido no encontrado</h2><p>Verifica tu enlace de seguimiento.</p></body>';
			return;
		}
		if ( class_exists( 'CVD_Seller_Receipt' ) ) {
			CVD_Seller_Receipt::render_tracking_page( $seller, $posts[0], $token );
			return;
		}
	}

	/** POST /<marca>/resena/ — registra una reseña pendiente de moderación para pedido entregado. */
	public static function handle_review( WP_User $seller ): void {
		global $wpdb;
		$token = sanitize_text_field( (string) wp_unslash( $_POST['token'] ?? '' ) ); // phpcs:ignore
		$posts = get_posts( array(
			'post_type'      => CVD_Seller_Store::SALE,
			'post_status'    => 'publish',
			'author'         => $seller->ID,
			'posts_per_page' => 1,
			'meta_key'       => '_cvd_ss_track_token',
			'meta_value'     => $token,
		) );
		$brand = self::brand( $seller );
		if ( $posts && 'entregado' === (string) get_post_meta( $posts[0]->ID, '_cvd_ss_status', true ) ) {
			$table = $wpdb->prefix . 'cvd_store_reviews';
			$wpdb->replace( $table, array(
				'seller_id'  => $seller->ID,
				'item_id'    => absint( get_post_meta( $posts[0]->ID, '_cvd_ss_item', true ) ),
				'order_id'   => (int) $posts[0]->ID,
				'author'     => mb_substr( sanitize_text_field( (string) wp_unslash( $_POST['author'] ?? 'Cliente' ) ), 0, 80 ), // phpcs:ignore
				'rating'     => max( 1, min( 5, (int) ( $_POST['rating'] ?? 5 ) ) ), // phpcs:ignore
				'comment'    => mb_substr( sanitize_textarea_field( (string) wp_unslash( $_POST['comment'] ?? '' ) ), 0, 500 ), // phpcs:ignore
				'status'     => 'pending',
				'created_at' => current_time( 'mysql' ),
			) );
		}
		wp_safe_redirect( home_url( '/' . $brand['slug'] . '/pedido/' . $token . '/' ) );
		exit;
	}

	private static function clean_multiline( string $text ): string {
		$lines = preg_split( '/\r\n|\r|\n/', wp_strip_all_tags( $text ) );
		$out   = array();
		foreach ( (array) $lines as $l ) {
			$c = self::clean( (string) $l );
			if ( '' !== $c ) { $out[] = $c; }
		}
		return implode( "\n", $out );
	}

	/* ====================================================================== variantes */

	public static function variants_of( int $item_id ): ?array {
		$raw = get_post_meta( $item_id, '_cvd_si_variants', true );
		if ( ! is_array( $raw ) || empty( $raw['options'] ) || ! is_array( $raw['options'] ) ) { return null; }
		$opts = array();
		foreach ( $raw['options'] as $o ) {
			if ( ! is_array( $o ) ) { continue; }
			$key = sanitize_title( (string) ( $o['key'] ?? $o['label'] ?? '' ) );
			$lbl = self::clean( (string) ( $o['label'] ?? '' ) );
			if ( '' === $key || '' === $lbl ) { continue; }
			$opts[] = array(
				'key'   => $key,
				'label' => $lbl,
				'stock' => max( 0, (int) ( $o['stock'] ?? 0 ) ),
				'price' => isset( $o['price'] ) && '' !== (string) $o['price'] ? round( (float) $o['price'], 2 ) : 0.0,
				'photo' => absint( $o['photo'] ?? 0 ),
				'wc'    => absint( $o['wc'] ?? 0 ),
			);
		}
		if ( ! $opts ) { return null; }
		return array(
			'label'   => self::clean( (string) ( $raw['label'] ?? 'Opción' ) ) ?: 'Opción',
			'options' => $opts,
		);
	}

	public static function has_variants( int $item_id ): bool {
		return null !== self::variants_of( $item_id );
	}

	/** ¿Puede este vendedor (o un admin) asociar o mover el stock de ese producto/variación de WooCommerce? */
	public static function wc_puede_tocar( int $wc_id, int $seller_id ): bool {
		if ( $wc_id <= 0 ) { return true; }
		$post = get_post( $wc_id );
		if ( ! $post || ! in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) { return false; }
		if ( current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ) ) { return true; }
		$author = (int) $post->post_author;
		if ( 'product_variation' === $post->post_type ) {
			$parent = get_post( (int) $post->post_parent );
			if ( $parent ) { $author = (int) $parent->post_author ?: $author; }
		}
		return $seller_id > 0 && $author === $seller_id;
	}

	/** IDs de WooCommerce de las variantes que no pertenecen al vendedor. */
	public static function wc_ids_ajenos( array $variants, int $seller_id ): array {
		$ajenos = array();
		foreach ( (array) ( $variants['options'] ?? array() ) as $o ) {
			$wc = absint( is_array( $o ) ? ( $o['wc'] ?? 0 ) : 0 );
			if ( $wc > 0 && ! self::wc_puede_tocar( $wc, $seller_id ) ) { $ajenos[] = $wc; }
		}
		return array_values( array_unique( $ajenos ) );
	}

	public static function variant_find( array $variants, string $key ): ?array {
		$key = sanitize_title( $key );
		foreach ( $variants['options'] as $o ) { if ( $o['key'] === $key ) { return $o; } }
		return null;
	}

	private static function lock( int $item_id ): bool {
		global $wpdb;
		return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', 'cvd_sv_' . $item_id ) );
	}

	private static function unlock( int $item_id ): void {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'cvd_sv_' . $item_id ) );
	}

	public static function variants_save( int $item_id, array $variants ): void {
		$sum = 0;
		foreach ( $variants['options'] as $o ) { $sum += max( 0, (int) $o['stock'] ); }
		update_post_meta( $item_id, '_cvd_si_variants', $variants );
		update_post_meta( $item_id, '_cvd_si_stock', $sum );
		self::variants_sync_wc( $item_id );
	}

	public static function variant_take( int $item_id, string $key, int $qty ) {
		if ( $qty <= 0 ) { return true; }
		if ( ! self::lock( $item_id ) ) { return new WP_Error( 'stock', 'Inténtalo otra vez en unos segundos.' ); }
		$v = self::variants_of( $item_id );
		$ok = false;
		if ( $v ) {
			foreach ( $v['options'] as $i => $o ) {
				if ( $o['key'] === sanitize_title( $key ) ) {
					if ( $o['stock'] >= $qty ) { $v['options'][ $i ]['stock'] = $o['stock'] - $qty; $ok = true; }
					break;
				}
			}
			if ( $ok ) { self::variants_save( $item_id, $v ); }
		}
		self::unlock( $item_id );
		return $ok;
	}

	public static function variant_give_back( int $item_id, string $key, int $qty ): void {
		if ( $qty <= 0 || ! self::lock( $item_id ) ) { return; }
		$v = self::variants_of( $item_id );
		if ( $v ) {
			foreach ( $v['options'] as $i => $o ) {
				if ( $o['key'] === sanitize_title( $key ) ) { $v['options'][ $i ]['stock'] = $o['stock'] + $qty; self::variants_save( $item_id, $v ); break; }
			}
		}
		self::unlock( $item_id );
	}

	public static function variant_set( int $item_id, string $key, int $stock ) {
		if ( $stock < 0 || ! self::lock( $item_id ) ) { return false; }
		$v  = self::variants_of( $item_id );
		$ok = false;
		if ( $v ) {
			foreach ( $v['options'] as $i => $o ) {
				if ( $o['key'] === sanitize_title( $key ) ) { $v['options'][ $i ]['stock'] = $stock; self::variants_save( $item_id, $v ); $ok = true; break; }
			}
		}
		self::unlock( $item_id );
		return $ok;
	}

	public static function variants_sync_wc( int $item_id ): void {
		if ( ! function_exists( 'wc_get_product' ) ) { return; }
		$v = self::variants_of( $item_id );
		if ( ! $v ) { return; }
		$item = get_post( $item_id );
		$seller_id = $item ? (int) $item->post_author : 0;
		$sum = 0;
		foreach ( $v['options'] as $o ) {
			$sum += $o['stock'];
			if ( $o['wc'] > 0 && self::wc_puede_tocar( (int) $o['wc'], $seller_id ) ) {
				$vp = wc_get_product( $o['wc'] );
				if ( $vp ) {
					$vp->set_manage_stock( true );
					$vp->set_stock_quantity( $o['stock'] );
					$vp->set_stock_status( $o['stock'] > 0 ? 'instock' : 'outofstock' );
					$vp->save();
				}
			}
		}
		$parent_id = absint( get_post_meta( $item_id, '_cvd_si_wc_product', true ) );
		if ( $parent_id > 0 && self::wc_puede_tocar( $parent_id, $seller_id ) ) {
			$pp = wc_get_product( $parent_id );
			if ( $pp ) {
				$pp->set_stock_status( $sum > 0 ? 'instock' : 'outofstock' );
				$pp->save();
			}
		}
	}
}
