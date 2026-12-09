<?php
/**
 * Plugin settings: defaults, reading and sanitizing.
 *
 * @package OnlySearch
 */

defined( 'ABSPATH' ) || exit;

class OnlySearch_Settings {

	const OPTION = 'onlysearch_settings';

	/** Where out-of-stock products go in the results. */
	const OUT_OF_STOCK_MODES = array( 'end', 'mixed', 'hide' );

	/**
	 * Default values. Texts left empty fall back to the translated defaults
	 * from texts(), so the plugin speaks the site's language out of the box.
	 */
	public static function defaults() {
		return array(
			'accent_color'  => '#2271b1',
			'text_color'    => '#1d2327',
			'max_results'   => 8,
			'min_chars'     => 2,
			'out_of_stock'  => 'end',
			'image_size'    => 'woocommerce_gallery_thumbnail',
			'placeholder'   => '',
			'no_results'    => '',
			'view_all'      => '',
			'out_of_stock_label' => '',
		);
	}

	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/** Visitor-facing texts, with the saved custom text or the translated default. */
	public static function texts() {
		$s = self::get();
		return array(
			'placeholder'      => '' !== $s['placeholder'] ? $s['placeholder'] : __( 'Search products…', 'onlysearch' ),
			'noResults'        => '' !== $s['no_results'] ? $s['no_results'] : __( 'No products found for “%s”', 'onlysearch' ),
			'viewAll'          => '' !== $s['view_all'] ? $s['view_all'] : __( 'View all results (%d)', 'onlysearch' ),
			'outOfStock'       => '' !== $s['out_of_stock_label'] ? $s['out_of_stock_label'] : __( 'Out of stock', 'onlysearch' ),
			'loading'          => __( 'Loading…', 'onlysearch' ),
			'error'            => __( 'Search is not available right now. Press Enter to search.', 'onlysearch' ),
			'open'             => __( 'Search products', 'onlysearch' ),
			'close'            => __( 'Close search', 'onlysearch' ),
			'submit'           => __( 'Search', 'onlysearch' ),
			'resultsAvailable' => __( '%d results available. Use the up and down arrows to browse them.', 'onlysearch' ),
		);
	}

	public static function sanitize( $input ) {
		$d   = self::defaults();
		$in  = is_array( $input ) ? $input : array();
		$out = array();

		foreach ( array( 'accent_color', 'text_color' ) as $key ) {
			$color       = isset( $in[ $key ] ) ? sanitize_hex_color( $in[ $key ] ) : '';
			$out[ $key ] = $color ? $color : $d[ $key ];
		}

		$out['max_results'] = isset( $in['max_results'] ) ? min( 20, max( 3, absint( $in['max_results'] ) ) ) : $d['max_results'];
		$out['min_chars']   = isset( $in['min_chars'] ) ? min( 4, max( 1, absint( $in['min_chars'] ) ) ) : $d['min_chars'];

		$mode                = isset( $in['out_of_stock'] ) ? sanitize_key( $in['out_of_stock'] ) : '';
		$out['out_of_stock'] = in_array( $mode, self::OUT_OF_STOCK_MODES, true ) ? $mode : $d['out_of_stock'];

		$size              = isset( $in['image_size'] ) ? sanitize_key( $in['image_size'] ) : '';
		$out['image_size'] = in_array( $size, get_intermediate_image_sizes(), true ) ? $size : $d['image_size'];

		foreach ( array( 'placeholder', 'no_results', 'view_all', 'out_of_stock_label' ) as $key ) {
			$out[ $key ] = isset( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : '';
		}

		// The image size is baked into the index: rebuild it.
		$old = self::get();
		if ( $old['image_size'] !== $out['image_size'] ) {
			update_option( OnlySearch_Index::DIRTY_OPTION, 1 );
		}

		return $out;
	}
}
