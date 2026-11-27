<?php
/**
 * Settings > Howseen: paste the token (connects at once), test, disconnect, and choose author, category and
 * featured image. Only administrators (manage_options); every form has its own nonce.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'howseen_admin_menu' );
add_action( 'admin_post_howseen_connect', 'howseen_handle_connect' );
add_action( 'admin_post_howseen_test', 'howseen_handle_test' );
add_action( 'admin_post_howseen_disconnect', 'howseen_handle_disconnect' );
add_action( 'admin_post_howseen_settings', 'howseen_handle_settings' );
add_filter( 'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/howseen.php' ), 'howseen_action_links' );

function howseen_admin_menu() {
	add_options_page( 'Howseen', 'Howseen', 'manage_options', 'howseen', 'howseen_settings_page' );
}

function howseen_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=howseen' ) ) . '">' . esc_html( howseen_t( 'title' ) ) . '</a>' );
	return $links;
}

/** Common guard of every form: administrator only (each handler checks its own nonce right after). */
function howseen_guard() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'howseen' ), 403 );
	}
}

function howseen_back() {
	wp_safe_redirect( admin_url( 'options-general.php?page=howseen' ) );
	exit;
}


function howseen_handle_connect() {
	howseen_guard();
	check_admin_referer( 'howseen_connect' );
	$token = isset( $_POST['howseen_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['howseen_token'] ) ) ) : '';
	if ( ! howseen_token_valid_format( $token ) ) {
		howseen_set_status( false, howseen_t( 'err_token_format' ) );
		howseen_back();
	}
	if ( $token !== howseen_token() ) {
		delete_option( 'howseen_paired' ); // a new token is paired on its own
	}
	update_option( 'howseen_token', $token, false );
	// The administrator who connects is the default author (changeable below).
	$author = (int) get_option( 'howseen_author', 0 );
	if ( ! $author || ! user_can( $author, 'publish_posts' ) ) {
		update_option( 'howseen_author', get_current_user_id(), false );
	}
	$r = howseen_register();
	howseen_set_status( $r['ok'], $r['message'] );
	howseen_back();
}

function howseen_handle_test() {
	howseen_guard();
	check_admin_referer( 'howseen_test' );
	$r = howseen_register();
	howseen_set_status( $r['ok'], $r['message'] );
	howseen_back();
}

function howseen_handle_disconnect() {
	howseen_guard();
	check_admin_referer( 'howseen_disconnect' );
	delete_option( 'howseen_token' );
	delete_option( 'howseen_paired' );
	wp_clear_scheduled_hook( 'howseen_send_reads' );
	howseen_set_status( false, howseen_t( 'disconnected' ) );
	howseen_back();
}

function howseen_handle_settings() {
	howseen_guard();
	check_admin_referer( 'howseen_settings' );
	$author = isset( $_POST['howseen_author'] ) ? absint( $_POST['howseen_author'] ) : 0;
	if ( $author && user_can( $author, 'publish_posts' ) ) {
		update_option( 'howseen_author', $author, false );
	}
	$cat = isset( $_POST['howseen_category'] ) ? absint( $_POST['howseen_category'] ) : 0;
	update_option( 'howseen_category', ( $cat && term_exists( $cat, 'category' ) ) ? $cat : 0, false );
	update_option( 'howseen_featured', empty( $_POST['howseen_featured'] ) ? '0' : '1', false );
	wp_safe_redirect( admin_url( 'options-general.php?page=howseen&settings-updated=1' ) );
	exit;
}

function howseen_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$token  = howseen_token();
	$status = get_option( 'howseen_status', array() );
	$ok     = howseen_paired();
	$post   = esc_url( admin_url( 'admin-post.php' ) );
	?>
	<div class="wrap">
		<h1><?php echo esc_html( howseen_t( 'title' ) ); ?></h1>
		<p><?php echo esc_html( howseen_t( 'intro' ) ); ?></p>
		<?php if ( isset( $_GET['settings-updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification -- display only. ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( howseen_t( 'saved' ) ); ?></p></div>
		<?php endif; ?>
		<?php if ( is_array( $status ) && ! empty( $status['message'] ) ) : ?>
			<div class="notice <?php echo $ok ? 'notice-success' : 'notice-warning'; ?>"><p><?php echo esc_html( $status['message'] ); ?></p></div>
		<?php endif; ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php echo esc_html( howseen_t( 'status' ) ); ?></th>
				<td><strong><?php echo esc_html( $ok ? howseen_t( 'connected' ) : howseen_t( 'not_connected' ) ); ?></strong>
				<?php if ( '' !== $token ) : ?>
					<code><?php echo esc_html( substr( $token, 0, 12 ) . '…' ); ?></code>
				<?php endif; ?></td>
			</tr>
		</table>

		<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?>">
			<input type="hidden" name="action" value="howseen_connect" />
			<?php wp_nonce_field( 'howseen_connect' ); ?>
			<p><label for="howseen_token"><strong><?php echo esc_html( howseen_t( 'token' ) ); ?></strong></label><br />
			<input type="password" class="regular-text" id="howseen_token" name="howseen_token" autocomplete="off" spellcheck="false" placeholder="hswp_…" required /></p>
			<p class="description"><?php echo esc_html( howseen_t( 'where' ) ); ?></p>
			<?php submit_button( howseen_t( 'save_connect' ), 'primary', 'submit', false ); ?>
		</form>

		<?php if ( '' !== $token ) : ?>
			<div style="display:flex;gap:8px;margin-top:12px">
				<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>">
					<input type="hidden" name="action" value="howseen_test" />
					<?php wp_nonce_field( 'howseen_test' ); ?>
					<?php submit_button( howseen_t( 'test' ), 'secondary', 'submit', false ); ?>
				</form>
				<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>">
					<input type="hidden" name="action" value="howseen_disconnect" />
					<?php wp_nonce_field( 'howseen_disconnect' ); ?>
					<?php submit_button( howseen_t( 'disconnect' ), 'delete', 'submit', false ); ?>
				</form>
			</div>
		<?php endif; ?>

		<h2><?php echo esc_html( howseen_t( 'publishing' ) ); ?></h2>
		<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>">
			<input type="hidden" name="action" value="howseen_settings" />
			<?php wp_nonce_field( 'howseen_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="howseen_author"><?php echo esc_html( howseen_t( 'author' ) ); ?></label></th>
					<td>
						<?php
						wp_dropdown_users(
							array(
								'name'       => 'howseen_author',
								'id'         => 'howseen_author',
								'selected'   => (int) get_option( 'howseen_author', get_current_user_id() ),
								'capability' => array( 'publish_posts' ),
							)
						);
						?>
						<p class="description"><?php echo esc_html( howseen_t( 'author_help' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="howseen_category"><?php echo esc_html( howseen_t( 'category' ) ); ?></label></th>
					<td>
						<?php
						wp_dropdown_categories(
							array(
								'name'              => 'howseen_category',
								'id'                => 'howseen_category',
								'hide_empty'        => 0,
								'selected'          => (int) get_option( 'howseen_category', 0 ),
								'show_option_none'  => howseen_t( 'category_none' ),
								'option_none_value' => '0',
							)
						);
						?>
					</td>
				</tr>
				<tr>
					<th scope="row"></th>
					<td><label><input type="checkbox" name="howseen_featured" value="1" <?php checked( '1', (string) get_option( 'howseen_featured', '1' ) ); ?> /> <?php echo esc_html( howseen_t( 'featured' ) ); ?></label></td>
				</tr>
			</table>
			<?php submit_button( howseen_t( 'save' ) ); ?>
		</form>
	</div>
	<?php
}
