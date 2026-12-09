<?php
/**
 * Settings page under WooCommerce → OnlySearch.
 *
 * @package OnlySearch
 */

defined( 'ABSPATH' ) || exit;

class OnlySearch_Admin {

	const PAGE = 'onlysearch';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_onlysearch_rebuild', array( __CLASS__, 'handle_rebuild' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ONLYSEARCH_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		add_submenu_page(
			'woocommerce',
			'OnlySearch',
			'OnlySearch',
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'onlysearch' ) . '</a>' );
		return $links;
	}

	public static function register_settings() {
		register_setting(
			'onlysearch',
			OnlySearch_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'OnlySearch_Settings', 'sanitize' ),
				'default'           => OnlySearch_Settings::defaults(),
			)
		);
	}

	public static function handle_rebuild() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'onlysearch' ), 403 );
		}
		check_admin_referer( 'onlysearch_rebuild' );

		OnlySearch_Index::rebuild();

		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'rebuilt' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$s     = OnlySearch_Settings::get();
		$meta  = OnlySearch_Index::meta();
		$texts = OnlySearch_Settings::texts();
		$name  = OnlySearch_Settings::OPTION;
		?>
		<div class="wrap">
			<h1>OnlySearch</h1>
			<?php settings_errors(); ?>
			<p><?php esc_html_e( 'Instant product search: the catalog is saved as a small file that the visitor\'s browser downloads once, so results appear while typing without asking the server each time.', 'onlysearch' ); ?></p>

			<?php if ( isset( $_GET['rebuilt'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Index rebuilt.', 'onlysearch' ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'How to use it', 'onlysearch' ); ?></h2>
			<p><?php esc_html_e( 'Add a Shortcode block or widget wherever you want the search (header, menu, shop page) with one of these:', 'onlysearch' ); ?></p>
			<ul style="list-style:disc;padding-left:20px">
				<li><code>[onlysearch]</code> — <?php esc_html_e( 'a magnifier icon that opens the search box (full screen on phones).', 'onlysearch' ); ?></li>
				<li><code>[onlysearch layout="bar"]</code> — <?php esc_html_e( 'the search box always visible.', 'onlysearch' ); ?></li>
			</ul>

			<h2><?php esc_html_e( 'Index status', 'onlysearch' ); ?></h2>
			<table class="widefat striped" style="max-width:760px">
				<tbody>
					<tr>
						<th><?php esc_html_e( 'Products indexed', 'onlysearch' ); ?></th>
						<td><?php echo isset( $meta['count'] ) ? esc_html( number_format_i18n( $meta['count'] ) ) : '—'; ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Last built', 'onlysearch' ); ?></th>
						<td>
							<?php
							echo ! empty( $meta['built'] )
								? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $meta['built'] ) )
								: esc_html__( 'Not built yet', 'onlysearch' );
							?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Size / build time', 'onlysearch' ); ?></th>
						<td>
							<?php
							if ( isset( $meta['bytes'] ) ) {
								echo esc_html( size_format( $meta['bytes'], 1 ) . ' / ' . number_format_i18n( $meta['duration'], 2 ) . ' s' );
							} else {
								echo '—';
							}
							?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'File', 'onlysearch' ); ?></th>
						<td>
							<?php if ( isset( $meta['mode'] ) && 'file' === $meta['mode'] ) : ?>
								<a href="<?php echo esc_url( OnlySearch_Index::file_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( OnlySearch_Index::file_url() ); ?></a>
							<?php elseif ( ! empty( $meta['error'] ) ) : ?>
								<span style="color:#b32d2e"><?php echo esc_html( $meta['error'] ); ?></span>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
					</tr>
				</tbody>
			</table>
			<p class="description" style="max-width:760px"><?php esc_html_e( 'The index updates by itself when a product is created, edited, deleted or changes price or stock, and once an hour as a safety net.', 'onlysearch' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="onlysearch_rebuild">
				<?php wp_nonce_field( 'onlysearch_rebuild' ); ?>
				<?php submit_button( __( 'Rebuild index now', 'onlysearch' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Settings', 'onlysearch' ); ?></h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'onlysearch' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="onlysearch-accent"><?php esc_html_e( 'Accent color', 'onlysearch' ); ?></label></th>
						<td><input type="color" id="onlysearch-accent" name="<?php echo esc_attr( $name ); ?>[accent_color]" value="<?php echo esc_attr( $s['accent_color'] ); ?>">
						<p class="description"><?php esc_html_e( 'Icon, border and highlighted words.', 'onlysearch' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="onlysearch-text"><?php esc_html_e( 'Text color', 'onlysearch' ); ?></label></th>
						<td><input type="color" id="onlysearch-text" name="<?php echo esc_attr( $name ); ?>[text_color]" value="<?php echo esc_attr( $s['text_color'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="onlysearch-max"><?php esc_html_e( 'Results shown', 'onlysearch' ); ?></label></th>
						<td><input type="number" min="3" max="20" id="onlysearch-max" name="<?php echo esc_attr( $name ); ?>[max_results]" value="<?php echo esc_attr( $s['max_results'] ); ?>" class="small-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="onlysearch-min"><?php esc_html_e( 'Start searching after', 'onlysearch' ); ?></label></th>
						<td><input type="number" min="1" max="4" id="onlysearch-min" name="<?php echo esc_attr( $name ); ?>[min_chars]" value="<?php echo esc_attr( $s['min_chars'] ); ?>" class="small-text"> <?php esc_html_e( 'characters', 'onlysearch' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="onlysearch-oos"><?php esc_html_e( 'Out-of-stock products', 'onlysearch' ); ?></label></th>
						<td>
							<select id="onlysearch-oos" name="<?php echo esc_attr( $name ); ?>[out_of_stock]">
								<option value="end" <?php selected( $s['out_of_stock'], 'end' ); ?>><?php esc_html_e( 'Show them last, marked as out of stock', 'onlysearch' ); ?></option>
								<option value="mixed" <?php selected( $s['out_of_stock'], 'mixed' ); ?>><?php esc_html_e( 'Show them mixed with the rest', 'onlysearch' ); ?></option>
								<option value="hide" <?php selected( $s['out_of_stock'], 'hide' ); ?>><?php esc_html_e( 'Hide them', 'onlysearch' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="onlysearch-size"><?php esc_html_e( 'Image size', 'onlysearch' ); ?></label></th>
						<td>
							<select id="onlysearch-size" name="<?php echo esc_attr( $name ); ?>[image_size]">
								<?php foreach ( get_intermediate_image_sizes() as $size ) : ?>
									<option value="<?php echo esc_attr( $size ); ?>" <?php selected( $s['image_size'], $size ); ?>><?php echo esc_html( $size ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'A small size keeps results fast. Changing it rebuilds the index.', 'onlysearch' ); ?></p>
						</td>
					</tr>
				</table>

				<h3><?php esc_html_e( 'Texts', 'onlysearch' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Leave a field empty to use the default text in your site\'s language.', 'onlysearch' ); ?></p>
				<table class="form-table" role="presentation">
					<?php
					$fields = array(
						'placeholder'        => array( __( 'Placeholder', 'onlysearch' ), $texts['placeholder'], '' ),
						'no_results'         => array( __( 'No results', 'onlysearch' ), $texts['noResults'], __( '%s is replaced by what the visitor typed.', 'onlysearch' ) ),
						'view_all'           => array( __( 'View all link', 'onlysearch' ), $texts['viewAll'], __( '%d is replaced by the number of results.', 'onlysearch' ) ),
						'out_of_stock_label' => array( __( 'Out-of-stock label', 'onlysearch' ), $texts['outOfStock'], '' ),
					);
					foreach ( $fields as $key => $field ) :
						?>
						<tr>
							<th scope="row"><label for="onlysearch-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label></th>
							<td>
								<input type="text" class="regular-text" id="onlysearch-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $s[ $key ] ); ?>" placeholder="<?php echo esc_attr( $field[1] ); ?>">
								<?php if ( $field[2] ) : ?>
									<p class="description"><?php echo esc_html( $field[2] ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
