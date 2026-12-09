<?php
/**
 * The [onlysearch] shortcode and its assets.
 *
 * Usage:
 *   [onlysearch]                  Magnifier icon that opens the search box.
 *   [onlysearch layout="bar"]     Search box always visible.
 *   [onlysearch placeholder="…"]  Custom placeholder for this instance.
 *
 * @package OnlySearch
 */

defined( 'ABSPATH' ) || exit;

class OnlySearch_Frontend {

	private static $instance = 0;

	public static function init() {
		add_shortcode( 'onlysearch', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	public static function register_assets() {
		wp_register_style( 'onlysearch', ONLYSEARCH_URL . 'assets/onlysearch.css', array(), self::asset_version( 'onlysearch.css' ) );
		wp_register_script( 'onlysearch-core', ONLYSEARCH_URL . 'assets/onlysearch-core.js', array(), self::asset_version( 'onlysearch-core.js' ), true );
		wp_register_script( 'onlysearch', ONLYSEARCH_URL . 'assets/onlysearch.js', array( 'onlysearch-core' ), self::asset_version( 'onlysearch.js' ), true );

		// The stylesheet is tiny and loads in <head> on every page, so the
		// search box never appears unstyled (the shortcode often lives in a
		// header rendered after wp_head).
		$s = OnlySearch_Settings::get();
		wp_enqueue_style( 'onlysearch' );
		wp_add_inline_style(
			'onlysearch',
			sprintf( '.onlysearch{--onlysearch-accent:%1$s;--onlysearch-text:%2$s;}', $s['accent_color'], $s['text_color'] )
		);
	}

	/** Plugin version, or the file's modification time while debugging. */
	private static function asset_version( $file ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$mtime = @filemtime( ONLYSEARCH_DIR . 'assets/' . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( $mtime ) {
				return ONLYSEARCH_VERSION . '.' . $mtime;
			}
		}
		return ONLYSEARCH_VERSION;
	}

	private static function enqueue_assets() {
		if ( wp_script_is( 'onlysearch', 'enqueued' ) ) {
			return;
		}
		if ( ! wp_script_is( 'onlysearch', 'registered' ) ) {
			self::register_assets();
		}

		$s    = OnlySearch_Settings::get();
		$meta = OnlySearch_Index::meta();

		if ( ! wp_style_is( 'onlysearch', 'enqueued' ) ) {
			wp_enqueue_style( 'onlysearch' );
		}

		$config = array(
			'indexUrl'   => ( isset( $meta['mode'] ) && 'rest' === $meta['mode'] ) ? OnlySearch_Index::rest_url() : OnlySearch_Index::file_url(),
			'restUrl'    => OnlySearch_Index::rest_url(),
			'searchUrl'  => home_url( '/' ),
			'maxResults' => (int) $s['max_results'],
			'minChars'   => (int) $s['min_chars'],
			'outOfStock' => $s['out_of_stock'],
			'texts'      => OnlySearch_Settings::texts(),
		);

		wp_enqueue_script( 'onlysearch' );
		wp_add_inline_script( 'onlysearch', 'window.OnlySearchConfig = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'layout'      => 'icon',
				'placeholder' => '',
			),
			$atts,
			'onlysearch'
		);

		self::enqueue_assets();
		self::$instance++;

		$layout      = 'bar' === $atts['layout'] ? 'bar' : 'icon';
		$texts       = OnlySearch_Settings::texts();
		$placeholder = '' !== $atts['placeholder'] ? $atts['placeholder'] : $texts['placeholder'];
		$id          = 'onlysearch-' . self::$instance;
		$search_icon = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M10 2a8 8 0 0 1 6.32 12.9l5.39 5.4-1.41 1.4-5.4-5.39A8 8 0 1 1 10 2zm0 2a6 6 0 1 0 0 12 6 6 0 0 0 0-12z"/></svg>';

		ob_start();
		?>
		<div class="onlysearch onlysearch--<?php echo esc_attr( $layout ); ?>" data-onlysearch data-layout="<?php echo esc_attr( $layout ); ?>">
			<?php if ( 'icon' === $layout ) : ?>
				<button type="button" class="onlysearch__toggle" aria-label="<?php echo esc_attr( $texts['open'] ); ?>" aria-expanded="false" aria-controls="<?php echo esc_attr( $id ); ?>-panel">
					<?php echo $search_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
				</button>
			<?php endif; ?>
			<div class="onlysearch__panel" id="<?php echo esc_attr( $id ); ?>-panel">
				<form class="onlysearch__form" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
					<input
						type="search"
						name="s"
						class="onlysearch__input"
						placeholder="<?php echo esc_attr( $placeholder ); ?>"
						aria-label="<?php echo esc_attr( $texts['open'] ); ?>"
						autocomplete="off"
						role="combobox"
						aria-autocomplete="list"
						aria-expanded="false"
						aria-controls="<?php echo esc_attr( $id ); ?>-results"
					>
					<input type="hidden" name="post_type" value="product">
					<button type="submit" class="onlysearch__submit" aria-label="<?php echo esc_attr( $texts['submit'] ); ?>">
						<?php echo $search_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
					</button>
					<?php if ( 'icon' === $layout ) : ?>
						<button type="button" class="onlysearch__close" aria-label="<?php echo esc_attr( $texts['close'] ); ?>">
							<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M18.3 5.71 12 12l6.3 6.29-1.42 1.42L10.59 13.4 4.3 19.7 2.88 18.3 9.17 12 2.88 5.71 4.3 4.29l6.29 6.3 6.3-6.3z"/></svg>
						</button>
					<?php endif; ?>
				</form>
				<ul class="onlysearch__results" id="<?php echo esc_attr( $id ); ?>-results" role="listbox" hidden></ul>
				<div class="onlysearch__status screen-reader-text" role="status" aria-live="polite"></div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
