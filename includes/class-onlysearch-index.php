<?php
/**
 * Builds the product index: a static JSON file in uploads/onlysearch/ that
 * the browser downloads once and searches locally.
 *
 * The index is rebuilt when a product changes (save, price, stock, status,
 * categories), at most once per request, and every hour as a safety net.
 *
 * @package OnlySearch
 */

defined( 'ABSPATH' ) || exit;

class OnlySearch_Index {

	const CRON_HOOK    = 'onlysearch_rebuild';
	const DEFER_HOOK   = 'onlysearch_rebuild_deferred';
	const DIRTY_OPTION = 'onlysearch_index_dirty';
	const META_OPTION  = 'onlysearch_index_meta';
	const LOCK         = 'onlysearch_index_lock';
	const FILE_NAME    = 'index.json';

	/** Builds slower than this (seconds) move to a background event. */
	const INLINE_LIMIT = 2.0;

	/** Products loaded per query while building, to keep memory flat. */
	const BATCH = 200;

	private static $dirty = false;

	public static function init() {
		$mark = array( __CLASS__, 'mark_dirty' );

		foreach ( array(
			'woocommerce_new_product',
			'woocommerce_update_product',
			'woocommerce_new_product_variation',
			'woocommerce_update_product_variation',
			'woocommerce_product_set_stock',
			'woocommerce_variation_set_stock',
			'woocommerce_product_set_stock_status',
			'woocommerce_variation_set_stock_status',
			'edited_product_cat',
			'delete_product_cat',
		) as $hook ) {
			add_action( $hook, $mark );
		}

		add_action( 'transition_post_status', array( __CLASS__, 'on_status_change' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'on_deleted_post' ), 10, 2 );
		add_action( 'set_object_terms', array( __CLASS__, 'on_terms_set' ), 10, 4 );

		add_action( 'shutdown', array( __CLASS__, 'maybe_rebuild' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'rebuild' ) );
		add_action( self::DEFER_HOOK, array( __CLASS__, 'rebuild' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_route' ) );
	}

	public static function mark_dirty() {
		self::$dirty = true;
	}

	public static function on_status_change( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && $post instanceof WP_Post && 'product' === $post->post_type ) {
			self::mark_dirty();
		}
	}

	public static function on_deleted_post( $post_id, $post = null ) {
		if ( $post instanceof WP_Post && 'product' === $post->post_type ) {
			self::mark_dirty();
		}
	}

	public static function on_terms_set( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( in_array( $taxonomy, array( 'product_cat', 'product_visibility' ), true ) && 'product' === get_post_type( $object_id ) ) {
			self::mark_dirty();
		}
	}

	/** Runs at the end of every request; rebuilds only if something changed. */
	public static function maybe_rebuild() {
		if ( ! self::$dirty && ! get_option( self::DIRTY_OPTION ) ) {
			return;
		}
		self::$dirty = false;

		$meta = self::meta();
		if ( isset( $meta['duration'] ) && $meta['duration'] > self::INLINE_LIMIT ) {
			// Large catalog: do it in the background instead of slowing this request.
			update_option( self::DIRTY_OPTION, 1 );
			if ( ! wp_next_scheduled( self::DEFER_HOOK ) ) {
				wp_schedule_single_event( time() + 10, self::DEFER_HOOK );
			}
			return;
		}

		self::rebuild();
	}

	/**
	 * Builds the index and writes it to disk.
	 *
	 * @return array Index metadata (or an 'error' key).
	 */
	public static function rebuild() {
		if ( get_transient( self::LOCK ) ) {
			// Another request is building; make sure the change is not lost.
			update_option( self::DIRTY_OPTION, 1 );
			return self::meta();
		}
		set_transient( self::LOCK, 1, MINUTE_IN_SECONDS );
		delete_option( self::DIRTY_OPTION );
		delete_transient( 'onlysearch_index_cache' );

		$start = microtime( true );
		$data  = self::build_data();
		$json  = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		$meta = array(
			'built'    => time(),
			'count'    => count( $data['items'] ),
			'bytes'    => strlen( (string) $json ),
			'duration' => round( microtime( true ) - $start, 3 ),
			'mode'     => 'file',
			'error'    => '',
		);

		$written = false !== $json && self::write_file( $json );
		if ( ! $written ) {
			// Uploads not writable: the browser falls back to the REST endpoint.
			$meta['mode']  = 'rest';
			$meta['error'] = __( 'Could not write the index file in the uploads folder. Using the slower REST endpoint instead.', 'onlysearch' );
		}

		update_option( self::META_OPTION, $meta, false );
		delete_transient( self::LOCK );

		return $meta;
	}

	public static function meta() {
		$meta = get_option( self::META_OPTION, array() );
		return is_array( $meta ) ? $meta : array();
	}

	/** @return array{dir:string,url:string} */
	public static function location() {
		$uploads = wp_upload_dir( null, false );
		return array(
			'dir' => trailingslashit( $uploads['basedir'] ) . 'onlysearch',
			'url' => set_url_scheme( trailingslashit( $uploads['baseurl'] ) . 'onlysearch' ),
		);
	}

	public static function file_url() {
		$loc = self::location();
		return $loc['url'] . '/' . self::FILE_NAME;
	}

	public static function rest_url() {
		return rest_url( 'onlysearch/v1/index' );
	}

	private static function write_file( $json ) {
		$loc = self::location();
		if ( ! wp_mkdir_p( $loc['dir'] ) ) {
			return false;
		}

		$target = $loc['dir'] . '/' . self::FILE_NAME;
		$tmp    = $target . '.' . wp_generate_password( 8, false ) . '.tmp';

		// Write to a temporary file and rename, so visitors never get half a file.
		if ( false === file_put_contents( $tmp, $json, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return false;
		}
		if ( ! @rename( $tmp, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_delete_file( $tmp );
			return false;
		}
		return true;
	}

	/**
	 * Collects every product that is published and visible in search.
	 *
	 * Item keys are kept short because the file is downloaded by visitors:
	 * i = id, n = name, u = url, p = price, r = regular price (on sale only),
	 * m = image url, s = stock (1 in stock, 0 out of stock, 2 backorder),
	 * k = SKUs and GTINs, c = category names.
	 */
	public static function build_data() {
		$settings = OnlySearch_Settings::get();
		$items    = array();
		$page     = 1;

		do {
			$products = wc_get_products(
				array(
					'status'     => 'publish',
					'visibility' => 'search',
					'limit'      => self::BATCH,
					'page'       => $page,
					'orderby'    => 'ID',
					'order'      => 'ASC',
				)
			);

			foreach ( $products as $product ) {
				$item = self::item( $product, $settings['image_size'] );
				if ( $item ) {
					$items[] = $item;
				}
			}

			$page++;
		} while ( count( $products ) === self::BATCH );

		return array(
			'version' => 1,
			'built'   => time(),
			'items'   => $items,
		);
	}

	/**
	 * @param WC_Product $product
	 * @param string     $image_size
	 */
	private static function item( $product, $image_size ) {
		$name = self::plain( $product->get_name() );
		if ( '' === $name ) {
			return null;
		}

		$item = array(
			'i' => $product->get_id(),
			'n' => $name,
			'u' => get_permalink( $product->get_id() ),
			'p' => self::price_text( $product ),
			's' => self::stock_code( $product->get_stock_status() ),
		);

		if ( $product->is_on_sale() && ! $product->is_type( 'variable' ) && '' !== $product->get_regular_price() ) {
			$item['r'] = self::money( wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) ) );
		}

		$image_id  = $product->get_image_id();
		$item['m'] = $image_id ? (string) wp_get_attachment_image_url( $image_id, $image_size ) : wc_placeholder_img_src( $image_size );

		$codes = self::codes( $product );
		if ( $codes ) {
			$item['k'] = $codes;
		}

		$cats = wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'names' ) );
		if ( ! is_wp_error( $cats ) && $cats ) {
			$item['c'] = self::plain( implode( ' ', $cats ) );
		}

		return $item;
	}

	private static function price_text( $product ) {
		if ( '' === $product->get_price() ) {
			return '';
		}

		if ( $product->is_type( 'variable' ) ) {
			$min = $product->get_variation_price( 'min', true );
			$max = $product->get_variation_price( 'max', true );
			if ( $min !== $max ) {
				return self::money( $min ) . ' – ' . self::money( $max );
			}
			return self::money( $min );
		}

		return self::money( wc_get_price_to_display( $product ) );
	}

	private static function money( $amount ) {
		return self::plain( wc_price( $amount ) );
	}

	/** SKU and GTIN of the product and of its variations, space separated. */
	private static function codes( $product ) {
		$codes = array( $product->get_sku() );
		if ( method_exists( $product, 'get_global_unique_id' ) ) {
			$codes[] = $product->get_global_unique_id();
		}

		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$codes[] = get_post_meta( $child_id, '_sku', true );
				$codes[] = get_post_meta( $child_id, '_global_unique_id', true );
			}
		}

		$codes = array_unique( array_filter( array_map( 'strval', $codes ), 'strlen' ) );
		return implode( ' ', $codes );
	}

	private static function stock_code( $status ) {
		if ( 'outofstock' === $status ) {
			return 0;
		}
		return 'onbackorder' === $status ? 2 : 1;
	}

	private static function plain( $html ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
		$text = str_replace( "\xc2\xa0", ' ', $text ); // Non-breaking space from wc_price().
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/** Fallback for sites where the uploads folder is not writable. */
	public static function register_rest_route() {
		register_rest_route(
			'onlysearch/v1',
			'/index',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => function () {
					$data = get_transient( 'onlysearch_index_cache' );
					if ( false === $data ) {
						$data = self::build_data();
						set_transient( 'onlysearch_index_cache', $data, 10 * MINUTE_IN_SECONDS );
					}
					return rest_ensure_response( $data );
				},
			)
		);
	}
}
