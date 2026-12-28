<?php
/**
 * Plugin Name: Petling Related Products Override
 * Description: Override στα Related Products του WooCommerce με συνταγή 6 ίδιας κατηγορίας + mix διαφορετικών εταιριών (χωρίς διπλανές μάρκες), φίλτρο οικογένειας SKU/τίτλου και αυστηρό έλεγχο αποθέματος.
 * Version: 1.15.0
 * Author: Petling
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PETLING_RO_META_KEY', '_petling_related_product_ids' );
define( 'PETLING_RO_OPT_IDS', 'petling_ro_default_ids' );
define( 'PETLING_RO_OPT_CAT_MAP', 'petling_ro_category_ids_map' );
define( 'PETLING_RO_OPT_HIDE_OOS', 'petling_ro_hide_out_of_stock' );
define( 'PETLING_RO_OPT_AUTO_MIX', 'petling_ro_auto_brand_mix' );
define( 'PETLING_RO_OPT_SKU_FAMILY', 'petling_ro_sku_family_filter' );

function petling_ro_is_product_available( WC_Product $prod, bool $hide_oos ): bool {
	if ( $prod->get_status() !== 'publish' ) {
		return false;
	}

	$visibility = $prod->get_catalog_visibility();
	if ( 'visible' !== $visibility && 'catalog' !== $visibility ) {
		return false;
	}

	if ( ! $hide_oos ) {
		return true;
	}

	if ( 'outofstock' === $prod->get_stock_status() || ! $prod->is_in_stock() ) {
		return false;
	}

	if ( $prod->managing_stock() ) {
		$qty = $prod->get_stock_quantity();
		if ( null !== $qty && (float) $qty <= 0 && ! $prod->backorders_allowed() ) {
			return false;
		}
	}

	if ( $prod->is_type( 'variable' ) ) {
		$children = $prod->get_children();
		if ( ! empty( $children ) ) {
			$has_available_child = false;
			foreach ( $children as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( ! ( $child instanceof WC_Product ) ) {
					continue;
				}
				if ( 'outofstock' === $child->get_stock_status() || ! $child->is_in_stock() ) {
					continue;
				}
				if ( $child->managing_stock() ) {
					$cqty = $child->get_stock_quantity();
					if ( null !== $cqty && (float) $cqty <= 0 && ! $child->backorders_allowed() ) {
						continue;
					}
				}
				$has_available_child = true;
				break;
			}
			if ( ! $has_available_child ) {
				return false;
			}
		}
	}

	return true;
}

function petling_ro_get_brand_taxonomy(): string {
	static $resolved = null;
	if ( $resolved !== null ) {
		return $resolved;
	}

	$candidates = [
		'product_brand',
		'product_brands',
		'pa_brand',
		'pwb-brand',
		'yith_product_brand',
		'berocket_brand',
	];

	foreach ( $candidates as $tax ) {
		if ( taxonomy_exists( $tax ) ) {
			$resolved = $tax;
			return $resolved;
		}
	}

	if ( function_exists( 'get_object_taxonomies' ) ) {
		$product_taxes = get_object_taxonomies( 'product', 'names' );
		foreach ( (array) $product_taxes as $tax ) {
			if ( stripos( (string) $tax, 'brand' ) !== false ) {
				$resolved = (string) $tax;
				return $resolved;
			}
		}
	}

	$resolved = '';
	return $resolved;
}

function petling_ro_get_product_brand_key( int $product_id ): string {
	$tax = petling_ro_get_brand_taxonomy();
	if ( $tax !== '' ) {
		$terms = get_the_terms( $product_id, $tax );
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			return 'tax_' . (int) $terms[0]->term_id;
		}
	}

	foreach ( [ '_product_brand', 'product_brand', '_brand', 'brand' ] as $meta_key ) {
		$val = get_post_meta( $product_id, $meta_key, true );
		if ( is_scalar( $val ) && trim( (string) $val ) !== '' ) {
			return 'meta_' . strtolower( trim( (string) $val ) );
		}
	}

	return 'pid_' . $product_id;
}

function petling_ro_get_product_cat_ids( int $product_id ): array {
	$terms = get_the_terms( $product_id, 'product_cat' );
	if ( ! is_array( $terms ) || empty( $terms ) ) {
		return [];
	}

	$ids = [];
	foreach ( $terms as $t ) {
		if ( $t->slug !== 'uncategorized' ) {
			$ids[] = (int) $t->term_id;
		}
	}
	return $ids;
}

function petling_ro_shares_any_category( int $a_id, int $b_id ): bool {
	$a_cats = petling_ro_get_product_cat_ids( $a_id );
	$b_cats = petling_ro_get_product_cat_ids( $b_id );
	if ( empty( $a_cats ) || empty( $b_cats ) ) {
		return false;
	}
	return count( array_intersect( $a_cats, $b_cats ) ) > 0;
}

function petling_ro_get_sku_family_key( WC_Product $prod ): string {
	$sku = strtoupper( trim( (string) $prod->get_sku() ) );
	if ( $sku === '' ) {
		return 'id_' . (int) $prod->get_id();
	}

	$base = preg_replace( '/([_-][A-Z0-9]+)+$/', '', $sku );
	$base = preg_replace( '/\/.*$/', '', (string) $base );
	$base = trim( (string) $base, '_-/ ' );

	if ( strlen( $base ) >= 4 ) {
		return 'sku_' . $base;
	}

	return 'sku_' . substr( $sku, 0, min( 6, strlen( $sku ) ) );
}

function petling_ro_get_title_family_key( WC_Product $prod ): string {
	$title = mb_strtolower( wp_strip_all_tags( (string) $prod->get_name() ) );
	$title = preg_replace( '/\s*[–—-]\s*.*$/u', '', $title );
	$title = preg_replace( '/\b\d+(\s*[.,]\s*\d+)?\s*(kg|g|gr|ml|l|cm|m|tabs)\b/iu', '', $title );
	$title = preg_replace( '/\s+/u', ' ', trim( (string) $title ) );
	return $title !== '' ? 't_' . md5( $title ) : 'pid_' . (int) $prod->get_id();
}

function petling_ro_resolve_token_to_id( $token ): int {
	$token = trim( (string) $token );
	if ( $token === '' ) {
		return 0;
	}

	if ( ctype_digit( $token ) ) {
		$id = absint( $token );
		if ( $id > 0 && function_exists( 'wc_get_product' ) && wc_get_product( $id ) ) {
			return $id;
		}
	}

	if ( function_exists( 'wc_get_product_id_by_sku' ) ) {
		$sku_id = absint( wc_get_product_id_by_sku( $token ) );
		if ( $sku_id > 0 ) {
			$prod = wc_get_product( $sku_id );
			if ( $prod && $prod->is_type( 'variation' ) && $prod->get_parent_id() ) {
				return absint( $prod->get_parent_id() );
			}
			return $sku_id;
		}
	}

	return 0;
}

function petling_ro_parse_ids( $raw ): array {
	if ( is_array( $raw ) ) {
		$parts = $raw;
	} else {
		$parts = preg_split( '/[\s,]+/', (string) $raw );
	}

	$ids = [];
	foreach ( (array) $parts as $part ) {
		$id = petling_ro_resolve_token_to_id( $part );
		if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
			$ids[] = $id;
		}
	}

	return $ids;
}

function petling_ro_get_category_map(): array {
	$raw = get_option( PETLING_RO_OPT_CAT_MAP, [] );
	if ( ! is_array( $raw ) ) {
		return [];
	}

	$map = [];
	foreach ( $raw as $term_id => $ids ) {
		$tid = absint( $term_id );
		if ( $tid <= 0 ) {
			continue;
		}
		$parsed = petling_ro_parse_ids( $ids );
		if ( ! empty( $parsed ) ) {
			$map[ $tid ] = $parsed;
		}
	}

	return $map;
}

function petling_ro_clear_related_transients( int $product_id = 0 ): void {
	global $wpdb;

	if ( $product_id > 0 ) {
		$like = $wpdb->esc_like( '_transient_wc_related_' . $product_id . '_' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		$like_timeout = $wpdb->esc_like( '_transient_timeout_wc_related_' . $product_id . '_' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like_timeout ) );
		return;
	}

	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_wc_related_%' OR option_name LIKE '_transient_timeout_wc_related_%'" );
}

function petling_ro_find_parent_slug(): string {
	$candidates = [ 'petling-main', 'petling', 'petling-admin', 'petling-dashboard', 'petling-settings' ];
	foreach ( $candidates as $slug ) {
		if ( ! empty( $GLOBALS['admin_page_hooks'][ $slug ] ) || isset( $GLOBALS['submenu'][ $slug ] ) ) {
			return $slug;
		}
	}

	if ( ! empty( $GLOBALS['menu'] ) && is_array( $GLOBALS['menu'] ) ) {
		foreach ( $GLOBALS['menu'] as $item ) {
			$title = isset( $item[0] ) ? wp_strip_all_tags( (string) $item[0] ) : '';
			$slug  = $item[2] ?? '';
			if ( $slug && mb_stripos( $title, 'petling' ) !== false ) {
				return (string) $slug;
			}
		}
	}

	return 'woocommerce';
}

add_action( 'admin_menu', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	add_submenu_page(
		petling_ro_find_parent_slug(),
		'Related Products',
		'Related Products',
		'manage_options',
		'petling-related-products',
		'petling_ro_render_settings_page'
	);
}, 100 );

function petling_ro_render_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Δεν έχετε δικαίωμα πρόσβασης.' );
	}

	$saved = false;
	if ( isset( $_POST['petling_ro_save'] ) && check_admin_referer( 'petling_ro_settings_nonce' ) ) {
		$ids      = petling_ro_parse_ids( wp_unslash( $_POST['petling_ro_default_ids'] ?? '' ) );
		$hide_oos = ! empty( $_POST['petling_ro_hide_out_of_stock'] ) ? '1' : '0';

		$cat_map = [];
		if ( isset( $_POST['petling_ro_cat_ids'] ) && is_array( $_POST['petling_ro_cat_ids'] ) ) {
			foreach ( $_POST['petling_ro_cat_ids'] as $term_id => $raw_ids ) {
				$tid    = absint( $term_id );
				$parsed = petling_ro_parse_ids( wp_unslash( $raw_ids ) );
				if ( $tid > 0 && ! empty( $parsed ) ) {
					$cat_map[ $tid ] = $parsed;
				}
			}
		}

		update_option( PETLING_RO_OPT_IDS, $ids );
		update_option( PETLING_RO_OPT_CAT_MAP, $cat_map );
		update_option( PETLING_RO_OPT_HIDE_OOS, $hide_oos );
		update_option( PETLING_RO_OPT_AUTO_MIX, '1' );
		update_option( PETLING_RO_OPT_SKU_FAMILY, '1' );
		petling_ro_clear_related_transients( 0 );
		$saved = true;
	}

	$current_ids = petling_ro_parse_ids( get_option( PETLING_RO_OPT_IDS, [] ) );
	$cat_map     = petling_ro_get_category_map();
	$hide_oos    = get_option( PETLING_RO_OPT_HIDE_OOS, '1' ) === '1';

	$categories = get_terms( [
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
		'orderby'    => 'name',
		'order'      => 'ASC',
	] );
	if ( is_wp_error( $categories ) ) {
		$categories = [];
	}

	$products = function_exists( 'wc_get_products' )
		? wc_get_products( [ 'status' => 'publish', 'limit' => 200, 'orderby' => 'title', 'order' => 'ASC' ] )
		: [];
	?>
	<div class="wrap">
		<h1>Petling — Related Products (Ανά Κατηγορία &amp; Γενικό Fallback)</h1>
		<?php if ( $saved ) : ?>
			<div class="notice notice-success is-dismissible"><p>Αποθηκεύτηκαν οι ρυθμίσεις Related Products και καθαρίστηκε η cache.</p></div>
		<?php endif; ?>

		<form method="post" style="max-width:920px;background:#fff;padding:20px;border:1px solid #ccd0d4;border-radius:8px;margin-top:14px;">
			<?php wp_nonce_field( 'petling_ro_settings_nonce' ); ?>

			<h2 style="margin-top:0;">Γενικό Fallback (όταν δεν υπάρχει override προϊόντος ούτε κανόνας κατηγορίας)</h2>
			<p>
				<label for="petling_ro_default_ids"><strong>Προεπιλεγμένα IDs ή SKUs:</strong></label><br>
				<input type="text" id="petling_ro_default_ids" name="petling_ro_default_ids" class="large-text"
					value="<?php echo esc_attr( implode( ', ', $current_ids ) ); ?>"
					placeholder="π.χ. 1008534, MIXDUO2-1.5, 3326">
			</p>
			<p>
				<label>
					<input type="checkbox" name="petling_ro_hide_out_of_stock" value="1" <?php checked( $hide_oos ); ?>>
					Απόκρυψη εξαντλημένων προϊόντων (out of stock — parent, qty &amp; παραλλαγές)
				</label>
			</p>

			<hr style="margin:22px 0;">

			<h2>Κανόνες ανά Κατηγορία Προϊόντων</h2>
			<p class="description">Συμπλήρωσε IDs ή SKUs μόνο στις κατηγορίες που θες να έχουν δικά τους σχετικά προϊόντα. Όσες αφήσεις κενές πέφτουν στο Γενικό Fallback ή στο αυτόματο mix (6 ίδιας κατηγορίας + διαφορετικές εταιρίες).</p>

			<table class="widefat striped" style="margin-top:12px;">
				<thead>
					<tr>
						<th style="width:260px;">Κατηγορία</th>
						<th>IDs ή SKUs σχετικών προϊόντων</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $categories as $cat ) : ?>
						<?php
						$tid     = (int) $cat->term_id;
						$val_ids = $cat_map[ $tid ] ?? [];
						?>
						<tr>
							<td>
								<strong><?php echo esc_html( $cat->name ); ?></strong><br>
								<span style="color:#666;font-size:12px;">ID: <?php echo $tid; ?> (<?php echo (int) $cat->count; ?> προϊόντα)</span>
							</td>
							<td>
								<input type="text" name="petling_ro_cat_ids[<?php echo $tid; ?>]" class="large-text"
									value="<?php echo esc_attr( implode( ', ', $val_ids ) ); ?>"
									placeholder="π.χ. 1008534, 464, 3326">
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p style="margin-top:18px;">
				<button type="submit" name="petling_ro_save" class="button button-primary">Αποθήκευση</button>
			</p>
		</form>

		<?php if ( ! empty( $products ) ) : ?>
			<details style="margin-top:18px;max-width:920px;">
				<summary><strong>Γρήγορος οδηγός IDs &amp; SKUs προϊόντων</strong></summary>
				<ul style="columns:2;margin-top:10px;">
					<?php foreach ( $products as $prod ) : ?>
						<?php $sku = $prod->get_sku(); ?>
						<li>#<?php echo (int) $prod->get_id(); ?><?php echo $sku ? ' (SKU: ' . esc_html( $sku ) . ')' : ''; ?> — <?php echo esc_html( $prod->get_name() ); ?></li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>
	</div>
	<?php
}

add_action( 'add_meta_boxes', function () {
	add_meta_box(
		'petling_ro_product_box',
		'Petling Related Products',
		'petling_ro_render_product_metabox',
		'product',
		'side',
		'default'
	);
} );

function petling_ro_render_product_metabox( WP_Post $post ): void {
	wp_nonce_field( 'petling_ro_product_nonce', 'petling_ro_product_nonce_field' );
	$ids = petling_ro_parse_ids( get_post_meta( $post->ID, PETLING_RO_META_KEY, true ) );
	?>
	<p>
		<label for="petling_ro_product_ids">IDs ή SKUs προϊόντων (override):</label>
		<input type="text" id="petling_ro_product_ids" name="petling_ro_product_ids" class="widefat"
			value="<?php echo esc_attr( implode( ', ', $ids ) ); ?>"
			placeholder="π.χ. 1008534, MIXDUO2-1.5, 3326">
	</p>
	<p class="description">Αν μείνει κενό, χρησιμοποιείται ο κανόνας κατηγορίας και μετά το γενικό fallback.</p>
	<?php
}

add_action( 'save_post_product', function ( int $post_id ) {
	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	if ( empty( $_POST['petling_ro_product_nonce_field'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['petling_ro_product_nonce_field'] ) ), 'petling_ro_product_nonce' ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$ids = petling_ro_parse_ids( wp_unslash( $_POST['petling_ro_product_ids'] ?? '' ) );
	if ( empty( $ids ) ) {
		delete_post_meta( $post_id, PETLING_RO_META_KEY );
	} else {
		update_post_meta( $post_id, PETLING_RO_META_KEY, $ids );
	}

	petling_ro_clear_related_transients( $post_id );
} );

function petling_ro_auto_mix_by_brand( int $product_id, int $limit = 12 ): array {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return [];
	}

	$limit        = max( 1, $limit );
	$hide_oos     = get_option( PETLING_RO_OPT_HIDE_OOS, '1' ) === '1';
	$current_prod = wc_get_product( $product_id );
	$current_fam  = ( $current_prod instanceof WC_Product ) ? petling_ro_get_sku_family_key( $current_prod ) : '';
	$cat_ids      = petling_ro_get_product_cat_ids( $product_id );

	$args = [
		'status'  => 'publish',
		'limit'   => 400,
		'exclude' => [ $product_id ],
		'orderby' => 'rand',
		'return'  => 'objects',
	];
	if ( $hide_oos ) {
		$args['stock_status'] = 'instock';
	}

	$candidates = wc_get_products( $args );
	if ( empty( $candidates ) ) {
		return [];
	}

	$same_cat_pool   = [];
	$other_cat_pool  = [];
	$brand_for_pid   = [];

	foreach ( $candidates as $prod ) {
		if ( ! ( $prod instanceof WC_Product ) || ! petling_ro_is_product_available( $prod, $hide_oos ) ) {
			continue;
		}
		$pid = (int) $prod->get_id();
		if ( $current_fam !== '' && petling_ro_get_sku_family_key( $prod ) === $current_fam ) {
			continue;
		}

		$brand_for_pid[ $pid ] = petling_ro_get_product_brand_key( $pid );
		$prod_cats             = petling_ro_get_product_cat_ids( $pid );
		$same_cat              = ! empty( $cat_ids ) && ! empty( array_intersect( $cat_ids, $prod_cats ) );

		if ( $same_cat ) {
			$same_cat_pool[] = $prod;
		} else {
			$other_cat_pool[] = $prod;
		}
	}

	$picked      = [];
	$seen_ids    = [];
	$seen_family = [];
	$seen_title  = [];
	$last_brand  = '';

	$pick_from_pool = function ( array &$pool, int $target_total, bool $strict_non_adjacent ) use (
		&$picked,
		&$seen_ids,
		&$seen_family,
		&$seen_title,
		&$last_brand,
		&$brand_for_pid
	): void {
		foreach ( $pool as $idx => $prod ) {
			if ( count( $picked ) >= $target_total ) {
				break;
			}
			$pid  = (int) $prod->get_id();
			$bkey = $brand_for_pid[ $pid ] ?? 'pid_' . $pid;
			$fam  = petling_ro_get_sku_family_key( $prod );
			$tit  = petling_ro_get_title_family_key( $prod );

			if ( isset( $seen_ids[ $pid ] ) || isset( $seen_family[ $fam ] ) || isset( $seen_title[ $tit ] ) ) {
				continue;
			}
			if ( $strict_non_adjacent && $last_brand !== '' && $bkey === $last_brand ) {
				continue;
			}

			$picked[]            = $pid;
			$seen_ids[ $pid ]    = true;
			$seen_family[ $fam ] = true;
			$seen_title[ $tit ]  = true;
			$last_brand          = $bkey;
			unset( $pool[ $idx ] );
		}
	};

	// 1. Έως 6 προϊόντα της ίδιας κατηγορίας (χωρίς διπλανές μάρκες)
	$same_cat_target = min( 6, $limit );
	$pick_from_pool( $same_cat_pool, $same_cat_target, true );
	if ( count( $picked ) < $same_cat_target ) {
		$pick_from_pool( $same_cat_pool, $same_cat_target, false );
	}

	// 2. Τα υπόλοιπα από άλλες κατηγορίες / διαφορετικές εταιρίες (χωρίς διπλανές μάρκες)
	$pick_from_pool( $other_cat_pool, $limit, true );
	if ( count( $picked ) < $limit ) {
		$remaining_all = array_merge( $same_cat_pool, $other_cat_pool );
		$pick_from_pool( $remaining_all, $limit, true );
	}

	// 3. Συμπλήρωση αν δεν αρκούν τα μη-διπλανά
	if ( count( $picked ) < $limit ) {
		$fallback_pool = array_merge( $same_cat_pool, $other_cat_pool );
		$pick_from_pool( $fallback_pool, $limit, false );
	}

	return $picked;
}

function petling_ro_get_source_ids_for_product( int $product_id, int $limit = 12 ): array {
	// 1. Override ανά προϊόν
	$custom_ids = petling_ro_parse_ids( get_post_meta( $product_id, PETLING_RO_META_KEY, true ) );
	if ( ! empty( $custom_ids ) ) {
		return $custom_ids;
	}

	// 2. Κανόνας ανά κατηγορία
	$cat_map = petling_ro_get_category_map();
	if ( ! empty( $cat_map ) ) {
		$terms = get_the_terms( $product_id, 'product_cat' );
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			$fallback_uncat = [];
			foreach ( $terms as $term ) {
				$tid = (int) $term->term_id;
				if ( empty( $cat_map[ $tid ] ) ) {
					continue;
				}
				if ( $term->slug === 'uncategorized' ) {
					$fallback_uncat = $cat_map[ $tid ];
					continue;
				}
				return $cat_map[ $tid ];
			}
			if ( ! empty( $fallback_uncat ) ) {
				return $fallback_uncat;
			}
		}
	}

	// 3. Γενικό fallback
	$default_ids = petling_ro_parse_ids( get_option( PETLING_RO_OPT_IDS, [] ) );
	if ( ! empty( $default_ids ) ) {
		return $default_ids;
	}

	// 4. Συνταγή 6 ίδιας κατηγορίας + mix διαφορετικών εταιριών
	if ( get_option( PETLING_RO_OPT_AUTO_MIX, '1' ) === '1' ) {
		return petling_ro_auto_mix_by_brand( $product_id, max( 5, $limit ) );
	}

	return [];
}

function petling_ro_has_override( int $product_id ): bool {
	return ! empty( petling_ro_get_source_ids_for_product( $product_id, 5 ) );
}

function petling_ro_resolve_related_ids( int $product_id, int $limit = 12, array $fallback = [] ): array {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return $fallback;
	}

	$source_ids = petling_ro_get_source_ids_for_product( $product_id, $limit );
	if ( empty( $source_ids ) ) {
		return $fallback;
	}

	$hide_oos = get_option( PETLING_RO_OPT_HIDE_OOS, '1' ) === '1';
	$result   = [];

	foreach ( $source_ids as $candidate_id ) {
		if ( $candidate_id === $product_id ) {
			continue;
		}
		$prod = wc_get_product( $candidate_id );
		if ( ! ( $prod instanceof WC_Product ) || ! petling_ro_is_product_available( $prod, $hide_oos ) ) {
			continue;
		}
		$result[] = $candidate_id;
		if ( count( $result ) >= $limit ) {
			break;
		}
	}

	return ! empty( $result ) ? $result : $fallback;
}

add_filter( 'woocommerce_related_products', function ( array $related_ids, int $product_id, array $args ): array {
	$limit = isset( $args['posts_per_page'] ) ? max( 1, (int) $args['posts_per_page'] ) : 12;
	return petling_ro_resolve_related_ids( $product_id, $limit, $related_ids );
}, 999, 3 );

add_filter( 'woocommerce_related_products_args', function ( array $args ): array {
	$product_id = isset( $args['post__not_in'][0] ) ? 0 : get_the_ID();
	if ( ! $product_id || ! petling_ro_has_override( (int) $product_id ) ) {
		return $args;
	}

	$limit    = isset( $args['posts_per_page'] ) ? max( 1, (int) $args['posts_per_page'] ) : 12;
	$resolved = petling_ro_resolve_related_ids( (int) $product_id, $limit, [] );
	if ( empty( $resolved ) ) {
		return $args;
	}

	$args['post__in']       = $resolved;
	$args['orderby']        = 'post__in';
	$args['posts_per_page'] = count( $resolved );
	$args['post__not_in']   = [ (int) $product_id ];

	if ( get_option( PETLING_RO_OPT_HIDE_OOS, '1' ) === '1' ) {
		$args['meta_query']   = (array) ( $args['meta_query'] ?? [] );
		$args['meta_query'][] = [
			'key'     => '_stock_status',
			'value'   => 'outofstock',
			'compare' => '!=',
		];
	}

	return $args;
}, 999 );

add_filter( 'woocommerce_product_related_posts_relate_by_category', function ( bool $relate, int $product_id ): bool {
	return petling_ro_has_override( $product_id ) ? false : $relate;
}, 999, 2 );

add_filter( 'woocommerce_product_related_posts_relate_by_tag', function ( bool $relate, int $product_id ): bool {
	return petling_ro_has_override( $product_id ) ? false : $relate;
}, 999, 2 );

add_filter( 'elementor/widget/render_content', function ( string $content, $widget ): string {
	if ( is_admin() || ! function_exists( 'is_product' ) || ! is_product() ) {
		return $content;
	}

	$widget_name = method_exists( $widget, 'get_name' ) ? (string) $widget->get_name() : '';
	if ( stripos( $widget_name, 'related' ) === false ) {
		return $content;
	}

	$product_id = get_the_ID();
	if ( ! $product_id || ! petling_ro_has_override( (int) $product_id ) ) {
		return $content;
	}

	$settings = method_exists( $widget, 'get_settings_for_display' ) ? (array) $widget->get_settings_for_display() : [];
	$limit    = isset( $settings['posts_per_page'] ) ? max( 1, (int) $settings['posts_per_page'] ) : 12;
	$columns  = isset( $settings['columns'] ) ? max( 1, min( 6, (int) $settings['columns'] ) ) : 5;

	$resolved = petling_ro_resolve_related_ids( (int) $product_id, $limit, [] );
	if ( count( $resolved ) <= 1 ) {
		return $content;
	}

	$rendered_count = substr_count( $content, 'class="product ' ) + substr_count( $content, 'type-product' );
	if ( $rendered_count >= min( $limit, $columns ) ) {
		return $content;
	}

	ob_start();
	woocommerce_related_products( [
		'posts_per_page' => count( $resolved ),
		'columns'        => $columns,
		'orderby'        => 'post__in',
	] );
	$fallback_html = ob_get_clean();

	return $fallback_html !== '' ? $fallback_html : $content;
}, 999, 2 );