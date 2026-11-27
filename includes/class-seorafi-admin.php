<?php
/**
 * Settings, SEO Rank Fixer: paste the connection key, see recent changes and undo them here too.
 * Only administrators (manage_options) can open the page or send its forms.
 *
 * @package SeoRankFixer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screen.
 */
class SEORAFI_Admin {

	const SLUG = 'rankfixer-seo-ranker';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_seorafi_save_key', array( __CLASS__, 'save_key' ) );
		add_action( 'admin_post_seorafi_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_seorafi_undo', array( __CLASS__, 'undo' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SEORAFI_PLUGIN_FILE ), array( __CLASS__, 'links' ) );
	}

	/**
	 * Add the settings page.
	 */
	public static function menu() {
		add_options_page( __( 'SEO Rank Fixer', 'rankfixer-seo-ranker' ), __( 'SEO Rank Fixer', 'rankfixer-seo-ranker' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * A Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'rankfixer-seo-ranker' ) . '</a>' );
		return $links;
	}

	/**
	 * Back to the settings page with a notice.
	 *
	 * @param string $notice Notice code.
	 */
	private static function back( $notice ) {
		wp_safe_redirect( add_query_arg( 'seorafi_notice', $notice, admin_url( 'options-general.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * Stop unless the current user may change settings (each handler then checks its own nonce).
	 */
	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rankfixer-seo-ranker' ), 403 );
		}
	}

	/**
	 * Save the connection key.
	 */
	public static function save_key() {
		self::guard();
		check_admin_referer( 'seorafi_save_key' );
		$key = isset( $_POST['seorafi_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['seorafi_key'] ) ) ) : '';
		if ( ! SEORAFI_Auth::is_valid_key( $key ) ) {
			self::back( 'bad_key' );
		}
		update_option( SEORAFI_Auth::OPTION, $key, false );
		self::back( 'saved' );
	}

	/**
	 * Remove the connection key: SEO Rank Fixer can no longer change anything.
	 */
	public static function disconnect() {
		self::guard();
		check_admin_referer( 'seorafi_disconnect' );
		delete_option( SEORAFI_Auth::OPTION );
		self::back( 'disconnected' );
	}

	/**
	 * Undo one change from this screen.
	 */
	public static function undo() {
		self::guard();
		check_admin_referer( 'seorafi_undo' );
		$id = isset( $_POST['seorafi_change'] ) ? sanitize_text_field( wp_unslash( $_POST['seorafi_change'] ) ) : '';
		if ( 1 !== preg_match( '/^[0-9a-f-]{36}$/', $id ) ) {
			self::back( 'undo_failed' );
		}
		$out = SEORAFI_Changes::undo( $id );
		self::back( is_wp_error( $out ) ? 'undo_failed' : 'undone' );
	}

	/**
	 * The settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$key     = SEORAFI_Auth::key();
		$notice  = isset( $_GET['seorafi_notice'] ) ? sanitize_key( wp_unslash( $_GET['seorafi_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$notices = array(
			'saved'        => array( 'success', __( 'Key saved. Go back to SEO Rank Fixer and press Check connection.', 'rankfixer-seo-ranker' ) ),
			'bad_key'      => array( 'error', __( 'That is not a SEO Rank Fixer connection key. Copy it again from your site settings in SEO Rank Fixer.', 'rankfixer-seo-ranker' ) ),
			'disconnected' => array( 'success', __( 'Disconnected. SEO Rank Fixer can no longer change this site. Changes already made stay until you undo them.', 'rankfixer-seo-ranker' ) ),
			'undone'       => array( 'success', __( 'Change undone.', 'rankfixer-seo-ranker' ) ),
			'undo_failed'  => array( 'error', __( 'That change could not be undone.', 'rankfixer-seo-ranker' ) ),
		);
		$seo     = SEORAFI_Store::seo_plugin();
		$seo_names = array(
			'yoast'    => 'Yoast SEO',
			'rankmath' => 'Rank Math',
			'seopress' => 'SEOPress',
			'aioseo'   => 'All in One SEO',
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SEO Rank Fixer', 'rankfixer-seo-ranker' ); ?></h1>
			<?php if ( isset( $notices[ $notice ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> is-dismissible"><p><?php echo esc_html( $notices[ $notice ][1] ); ?></p></div>
			<?php endif; ?>

			<p><?php esc_html_e( 'This plugin lets you apply the fixes SEO Rank Fixer writes (titles, meta descriptions, structured data, FAQ blocks and image alt text) with one click, so Google and Bing see them. You press Apply in SEO Rank Fixer for each fix; every change can be undone there or below.', 'rankfixer-seo-ranker' ); ?></p>

			<h2><?php esc_html_e( 'Connection', 'rankfixer-seo-ranker' ); ?></h2>
			<?php if ( '' !== $key ) : ?>
				<p>
					<?php
					/* translators: %s: last characters of the key. */
					printf( esc_html__( 'Connected with the key ending in %s.', 'rankfixer-seo-ranker' ), '<code>' . esc_html( substr( $key, -4 ) ) . '</code>' );
					?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="seorafi_disconnect" />
					<?php wp_nonce_field( 'seorafi_disconnect' ); ?>
					<?php submit_button( __( 'Disconnect', 'rankfixer-seo-ranker' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="seorafi_save_key" />
				<?php wp_nonce_field( 'seorafi_save_key' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="seorafi_key"><?php esc_html_e( 'Connection key', 'rankfixer-seo-ranker' ); ?></label></th>
						<td>
							<input type="password" id="seorafi_key" name="seorafi_key" class="regular-text" autocomplete="off" spellcheck="false" placeholder="srfwp1_..." />
							<p class="description"><?php esc_html_e( 'In SEO Rank Fixer, open your site, then Settings, Connect WordPress, and copy the key.', 'rankfixer-seo-ranker' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( '' !== $key ? __( 'Replace key', 'rankfixer-seo-ranker' ) : __( 'Save key', 'rankfixer-seo-ranker' ) ); ?>
			</form>

			<p>
				<?php
				if ( isset( $seo_names[ $seo ] ) ) {
					/* translators: %s: SEO plugin name. */
					printf( esc_html__( '%s is active: new titles and descriptions are saved in its fields, so your pages never get two.', 'rankfixer-seo-ranker' ), esc_html( $seo_names[ $seo ] ) );
				} else {
					esc_html_e( 'No SEO plugin found: this plugin prints the new titles and meta descriptions itself.', 'rankfixer-seo-ranker' );
				}
				?>
			</p>

			<h2><?php esc_html_e( 'Recent changes', 'rankfixer-seo-ranker' ); ?></h2>
			<?php self::render_changes(); ?>
		</div>
		<?php
	}

	/**
	 * The last changes, with Undo.
	 */
	private static function render_changes() {
		$changes = array_slice( SEORAFI_Changes::all(), 0, 30, true );
		if ( ! $changes ) {
			echo '<p>' . esc_html__( 'No changes yet.', 'rankfixer-seo-ranker' ) . '</p>';
			return;
		}
		$labels = array(
			'title'       => __( 'Title', 'rankfixer-seo-ranker' ),
			'description' => __( 'Meta description', 'rankfixer-seo-ranker' ),
			'schema'      => __( 'Structured data', 'rankfixer-seo-ranker' ),
			'faq'         => __( 'FAQ block', 'rankfixer-seo-ranker' ),
			'alt'         => __( 'Image alt text', 'rankfixer-seo-ranker' ),
		);
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'When', 'rankfixer-seo-ranker' ); ?></th>
					<th><?php esc_html_e( 'Page', 'rankfixer-seo-ranker' ); ?></th>
					<th><?php esc_html_e( 'What changed', 'rankfixer-seo-ranker' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $changes as $id => $change ) : ?>
				<?php
				$what = array();
				foreach ( (array) $change['fields'] as $field ) {
					$what[ $field['field'] ] = isset( $labels[ $field['field'] ] ) ? $labels[ $field['field'] ] : $field['field'];
				}
				?>
				<tr>
					<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $change['time'] ) ); ?></td>
					<td><a href="<?php echo esc_url( $change['url'] ); ?>"><?php echo esc_html( $change['url'] ); ?></a></td>
					<td><?php echo esc_html( implode( ', ', $what ) ); ?></td>
					<td>
						<?php if ( empty( $change['undone'] ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="seorafi_undo" />
								<input type="hidden" name="seorafi_change" value="<?php echo esc_attr( $id ); ?>" />
								<?php wp_nonce_field( 'seorafi_undo' ); ?>
								<?php submit_button( __( 'Undo', 'rankfixer-seo-ranker' ), 'small', 'submit', false ); ?>
							</form>
						<?php else : ?>
							<?php esc_html_e( 'Undone', 'rankfixer-seo-ranker' ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
