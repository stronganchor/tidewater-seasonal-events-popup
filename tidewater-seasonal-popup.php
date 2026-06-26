<?php
/**
 * Plugin Name: Tidewater Seasonal Popup
 * Plugin URI: https://github.com/stronganchor/tidewater-seasonal-events-popup
 * Description: Site-wide seasonal event popup for Tidewater Tours.
 * Version: 1.1.1
 * Update URI: https://github.com/stronganchor/tidewater-seasonal-events-popup
 * Author: Strong Anchor Tech
 * Author URI: https://stronganchortech.com
 * License: GPL2+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'TIDEWATER_SEASONAL_POPUP_OPTION' ) ) {
	define( 'TIDEWATER_SEASONAL_POPUP_OPTION', 'tidewater_seasonal_popup_options' );
}

if ( ! defined( 'TIDEWATER_SEASONAL_POPUP_VERSION' ) ) {
	define( 'TIDEWATER_SEASONAL_POPUP_VERSION', '1.1.1' );
}

if ( ! defined( 'TIDEWATER_SEASONAL_POPUP_FILE' ) ) {
	define( 'TIDEWATER_SEASONAL_POPUP_FILE', __FILE__ );
}

if ( ! defined( 'TIDEWATER_SEASONAL_POPUP_DIR' ) ) {
	define( 'TIDEWATER_SEASONAL_POPUP_DIR', plugin_dir_path( __FILE__ ) );
}

function tidewater_seasonal_popup_update_branch() {
	$branch = 'main';

	if ( defined( 'TIDEWATER_SEASONAL_POPUP_UPDATE_BRANCH' ) && is_string( TIDEWATER_SEASONAL_POPUP_UPDATE_BRANCH ) ) {
		$override = trim( TIDEWATER_SEASONAL_POPUP_UPDATE_BRANCH );
		if ( '' !== $override ) {
			$branch = $override;
		}
	}

	return (string) apply_filters( 'tidewater_seasonal_popup_update_branch', $branch );
}

function tidewater_seasonal_popup_update_repository() {
	return (string) apply_filters(
		'tidewater_seasonal_popup_update_repository',
		'https://github.com/stronganchor/tidewater-seasonal-events-popup'
	);
}

function tidewater_seasonal_popup_update_token() {
	foreach ( array( 'TIDEWATER_SEASONAL_POPUP_GITHUB_TOKEN', 'STRONGANCHOR_GITHUB_TOKEN', 'ANCHOR_GITHUB_TOKEN' ) as $constant_name ) {
		if ( ! defined( $constant_name ) || ! is_string( constant( $constant_name ) ) ) {
			continue;
		}

		$token = trim( (string) constant( $constant_name ) );
		if ( '' !== $token ) {
			return $token;
		}
	}

	return '';
}

function tidewater_seasonal_popup_bootstrap_update_checker() {
	$checker_file = TIDEWATER_SEASONAL_POPUP_DIR . 'plugin-update-checker/plugin-update-checker.php';
	if ( ! file_exists( $checker_file ) ) {
		return false;
	}

	require_once $checker_file;

	if ( ! class_exists( '\YahnisElsts\PluginUpdateChecker\v5\PucFactory' ) ) {
		return false;
	}

	$repo_url = tidewater_seasonal_popup_update_repository();
	$slug     = dirname( plugin_basename( TIDEWATER_SEASONAL_POPUP_FILE ) );

	$update_checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
		$repo_url,
		TIDEWATER_SEASONAL_POPUP_FILE,
		$slug
	);

	$update_checker->setBranch( tidewater_seasonal_popup_update_branch() );

	$token = tidewater_seasonal_popup_update_token();
	if ( '' !== $token ) {
		$update_checker->setAuthentication( $token );
	}

	return true;
}

function tidewater_seasonal_popup_github_request( $url ) {
	$args = array(
		'timeout' => 10,
		'headers' => array(
			'Accept'     => 'application/vnd.github+json',
			'User-Agent' => 'Tidewater Seasonal Popup/' . TIDEWATER_SEASONAL_POPUP_VERSION,
		),
	);

	$token = tidewater_seasonal_popup_update_token();
	if ( '' !== $token ) {
		$args['headers']['Authorization'] = 'Bearer ' . $token;
	}

	$response = wp_remote_get( $url, $args );
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return null;
	}

	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	return is_array( $data ) ? $data : null;
}

function tidewater_seasonal_popup_parse_github_repo() {
	$path  = wp_parse_url( tidewater_seasonal_popup_update_repository(), PHP_URL_PATH );
	$parts = array_values( array_filter( explode( '/', trim( (string) $path, '/' ) ) ) );

	if ( count( $parts ) < 2 ) {
		return null;
	}

	return array(
		'owner' => $parts[0],
		'repo'  => $parts[1],
	);
}

function tidewater_seasonal_popup_fallback_update_data() {
	$cached = get_site_transient( 'tidewater_seasonal_popup_update_data' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$repo = tidewater_seasonal_popup_parse_github_repo();
	if ( ! $repo ) {
		return null;
	}

	$api_base = sprintf(
		'https://api.github.com/repos/%1$s/%2$s',
		rawurlencode( $repo['owner'] ),
		rawurlencode( $repo['repo'] )
	);
	$data     = tidewater_seasonal_popup_github_request( $api_base . '/releases/latest' );

	if ( $data && ! empty( $data['tag_name'] ) ) {
		$update = array(
			'name'        => 'Tidewater Seasonal Popup',
			'version'     => ltrim( (string) $data['tag_name'], 'vV' ),
			'tag'         => (string) $data['tag_name'],
			'package'     => (string) ( $data['zipball_url'] ?? '' ),
			'details_url' => (string) ( $data['html_url'] ?? tidewater_seasonal_popup_update_repository() ),
			'body'        => (string) ( $data['body'] ?? '' ),
		);
	} else {
		$tags = tidewater_seasonal_popup_github_request( $api_base . '/tags?per_page=1' );
		if ( ! is_array( $tags ) || empty( $tags[0]['name'] ) ) {
			return null;
		}

		$update = array(
			'name'        => 'Tidewater Seasonal Popup',
			'version'     => ltrim( (string) $tags[0]['name'], 'vV' ),
			'tag'         => (string) $tags[0]['name'],
			'package'     => (string) ( $tags[0]['zipball_url'] ?? '' ),
			'details_url' => tidewater_seasonal_popup_update_repository(),
			'body'        => '',
		);
	}

	if ( empty( $update['version'] ) || empty( $update['package'] ) ) {
		return null;
	}

	set_site_transient( 'tidewater_seasonal_popup_update_data', $update, 6 * HOUR_IN_SECONDS );
	return $update;
}

function tidewater_seasonal_popup_fallback_update_transient( $transient ) {
	if ( ! is_object( $transient ) ) {
		return $transient;
	}

	$update = tidewater_seasonal_popup_fallback_update_data();
	if ( ! $update || ! version_compare( $update['version'], TIDEWATER_SEASONAL_POPUP_VERSION, '>' ) ) {
		return $transient;
	}

	$plugin = plugin_basename( TIDEWATER_SEASONAL_POPUP_FILE );

	$transient->response[ $plugin ] = (object) array(
		'id'          => tidewater_seasonal_popup_update_repository(),
		'slug'        => dirname( $plugin ),
		'plugin'      => $plugin,
		'new_version' => $update['version'],
		'url'         => $update['details_url'],
		'package'     => $update['package'],
	);

	return $transient;
}

function tidewater_seasonal_popup_fallback_plugin_info( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || empty( $args->slug ) || dirname( plugin_basename( TIDEWATER_SEASONAL_POPUP_FILE ) ) !== $args->slug ) {
		return $result;
	}

	$update = tidewater_seasonal_popup_fallback_update_data();
	if ( ! $update ) {
		return $result;
	}

	return (object) array(
		'name'          => $update['name'],
		'slug'          => dirname( plugin_basename( TIDEWATER_SEASONAL_POPUP_FILE ) ),
		'version'       => $update['version'],
		'homepage'      => tidewater_seasonal_popup_update_repository(),
		'download_link' => $update['package'],
		'sections'      => array(
			'description' => 'Site-wide seasonal event popup for Tidewater Tours.',
			'changelog'   => $update['body'],
		),
	);
}

function tidewater_seasonal_popup_fallback_fix_update_source( $source, $remote_source, $upgrader, $hook_extra = null ) {
	if ( empty( $hook_extra['plugin'] ) || plugin_basename( TIDEWATER_SEASONAL_POPUP_FILE ) !== $hook_extra['plugin'] ) {
		return $source;
	}

	global $wp_filesystem;
	if ( ! $wp_filesystem ) {
		return $source;
	}

	$desired = trailingslashit( $remote_source ) . dirname( plugin_basename( TIDEWATER_SEASONAL_POPUP_FILE ) );
	if ( trailingslashit( $source ) === trailingslashit( $desired ) ) {
		return $source;
	}

	if ( $wp_filesystem->exists( $desired ) ) {
		$wp_filesystem->delete( $desired, true );
	}

	if ( $wp_filesystem->move( $source, $desired, true ) ) {
		return $desired;
	}

	return $source;
}

function tidewater_seasonal_popup_bootstrap_fallback_update_checker() {
	add_filter( 'pre_set_site_transient_update_plugins', 'tidewater_seasonal_popup_fallback_update_transient' );
	add_filter( 'plugins_api', 'tidewater_seasonal_popup_fallback_plugin_info', 10, 3 );
	add_filter( 'upgrader_source_selection', 'tidewater_seasonal_popup_fallback_fix_update_source', 10, 4 );
}

if ( ! tidewater_seasonal_popup_bootstrap_update_checker() ) {
	tidewater_seasonal_popup_bootstrap_fallback_update_checker();
}

function tidewater_seasonal_popup_defaults() {
	return array(
		'enabled'              => 1,
		'popup_key'            => 'seahorse-key-lighthouse-2026-07-03',
		'content_source'       => 'fields',
		'elementor_template_id' => 0,
		'shortcode'            => '',
		'image_url'            => 'https://www.tidewatertours.com/wp-content/uploads/2026/06/IMG_6018-1024x768.jpeg',
		'title'                => 'Seahorse Key Lighthouse Taxi',
		'body'                 => implode(
			"\n",
			array(
				'Now Open July 3rd Only!',
				'(Scheduled Around Refuge Dates)',
				'$30 Per Person, Round Trip',
			)
		),
		'button_label'         => 'Learn More',
		'button_url'           => 'https://www.tidewatertours.com/tours-and-services/#lighthouse-shuttle',
		'delay_ms'             => 650,
	);
}

function tidewater_seasonal_popup_options() {
	$stored = get_option( TIDEWATER_SEASONAL_POPUP_OPTION, array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}

	return wp_parse_args( $stored, tidewater_seasonal_popup_defaults() );
}

function tidewater_seasonal_popup_content_sources() {
	return array(
		'fields'    => 'Built-in popup fields',
		'elementor' => 'Elementor template or block',
		'shortcode' => 'Shortcode output',
	);
}

function tidewater_seasonal_popup_elementor_post_types() {
	return array_values(
		array_filter(
			array( 'elementor_library', 'elementor-hf', 'hfe_template' ),
			'post_type_exists'
		)
	);
}

function tidewater_seasonal_popup_elementor_templates() {
	$post_types = tidewater_seasonal_popup_elementor_post_types();
	if ( empty( $post_types ) ) {
		return array();
	}

	return get_posts(
		array(
			'post_type'              => $post_types,
			'post_status'            => array( 'publish', 'draft', 'private' ),
			'posts_per_page'         => 200,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
}

function tidewater_seasonal_popup_activate() {
	if ( false === get_option( TIDEWATER_SEASONAL_POPUP_OPTION, false ) ) {
		add_option( TIDEWATER_SEASONAL_POPUP_OPTION, tidewater_seasonal_popup_defaults(), '', false );
	}
}
register_activation_hook( __FILE__, 'tidewater_seasonal_popup_activate' );

function tidewater_seasonal_popup_admin_menu() {
	add_options_page(
		'Seasonal Popup',
		'Seasonal Popup',
		'manage_options',
		'tidewater-seasonal-popup',
		'tidewater_seasonal_popup_settings_page'
	);
}
add_action( 'admin_menu', 'tidewater_seasonal_popup_admin_menu' );

function tidewater_seasonal_popup_sanitize_options( $raw ) {
	$defaults = tidewater_seasonal_popup_defaults();
	$raw      = is_array( $raw ) ? $raw : array();
	$options  = array();

	$options['enabled']              = empty( $raw['enabled'] ) ? 0 : 1;
	$options['popup_key']            = sanitize_key( $raw['popup_key'] ?? $defaults['popup_key'] );
	$options['content_source']       = sanitize_key( $raw['content_source'] ?? $defaults['content_source'] );
	if ( ! array_key_exists( $options['content_source'], tidewater_seasonal_popup_content_sources() ) ) {
		$options['content_source'] = $defaults['content_source'];
	}
	$options['elementor_template_id'] = absint( $raw['elementor_template_id'] ?? $defaults['elementor_template_id'] );
	$options['shortcode']            = sanitize_text_field( $raw['shortcode'] ?? $defaults['shortcode'] );
	$options['image_url']            = esc_url_raw( $raw['image_url'] ?? $defaults['image_url'] );
	$options['title']                = sanitize_text_field( $raw['title'] ?? $defaults['title'] );
	$options['body']                 = sanitize_textarea_field( $raw['body'] ?? $defaults['body'] );
	$options['button_label']         = sanitize_text_field( $raw['button_label'] ?? $defaults['button_label'] );
	$options['button_url']           = esc_url_raw( $raw['button_url'] ?? $defaults['button_url'] );
	$options['delay_ms']             = absint( $raw['delay_ms'] ?? $defaults['delay_ms'] );

	if ( '' === $options['popup_key'] ) {
		$options['popup_key'] = $defaults['popup_key'];
	}
	if ( '' === $options['button_label'] ) {
		$options['button_label'] = $defaults['button_label'];
	}
	if ( '' === $options['button_url'] ) {
		$options['button_url'] = $defaults['button_url'];
	}
	if ( $options['delay_ms'] > 5000 ) {
		$options['delay_ms'] = 5000;
	}

	return $options;
}

function tidewater_seasonal_popup_render_elementor_template( $template_id ) {
	$template_id = absint( $template_id );
	if ( ! $template_id || ! class_exists( '\Elementor\Plugin' ) ) {
		return '';
	}

	$elementor = \Elementor\Plugin::instance();
	if ( ! isset( $elementor->frontend ) || ! method_exists( $elementor->frontend, 'get_builder_content_for_display' ) ) {
		return '';
	}

	$content = $elementor->frontend->get_builder_content_for_display( $template_id, true );
	return is_string( $content ) ? trim( $content ) : '';
}

function tidewater_seasonal_popup_custom_content( $options ) {
	$content_source = $options['content_source'] ?? 'fields';

	if ( 'elementor' === $content_source ) {
		return tidewater_seasonal_popup_render_elementor_template( $options['elementor_template_id'] ?? 0 );
	}

	if ( 'shortcode' === $content_source && ! empty( $options['shortcode'] ) ) {
		return trim( do_shortcode( (string) $options['shortcode'] ) );
	}

	return '';
}

function tidewater_seasonal_popup_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( isset( $_POST['tidewater_seasonal_popup_submit'] ) ) {
		check_admin_referer( 'tidewater_seasonal_popup_save' );
		update_option(
			TIDEWATER_SEASONAL_POPUP_OPTION,
			tidewater_seasonal_popup_sanitize_options( wp_unslash( $_POST['tidewater_seasonal_popup'] ?? array() ) ),
			false
		);
		echo '<div class="notice notice-success is-dismissible"><p>Seasonal popup settings saved. Purge the public page cache after changing live popup content.</p></div>';
	}

	$options = tidewater_seasonal_popup_options();
	$content_sources     = tidewater_seasonal_popup_content_sources();
	$elementor_templates = tidewater_seasonal_popup_elementor_templates();
	?>
	<div class="wrap">
		<h1>Seasonal Popup</h1>
		<p>Controls the site-wide public popup. It is shown once per browser session for each popup key.</p>
		<form method="post">
			<?php wp_nonce_field( 'tidewater_seasonal_popup_save' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Enabled</th>
					<td>
						<label>
							<input type="checkbox" name="tidewater_seasonal_popup[enabled]" value="1" <?php checked( $options['enabled'] ); ?>>
							Show the popup on public pages
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tidewater-seasonal-popup-key">Popup key</label></th>
					<td>
						<input id="tidewater-seasonal-popup-key" class="regular-text" type="text" name="tidewater_seasonal_popup[popup_key]" value="<?php echo esc_attr( $options['popup_key'] ); ?>">
						<p class="description">Change this key when switching to a new seasonal event so visitors see the new popup once.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tidewater-seasonal-popup-content-source">Content source</label></th>
					<td>
						<select id="tidewater-seasonal-popup-content-source" name="tidewater_seasonal_popup[content_source]">
							<?php foreach ( $content_sources as $source_key => $source_label ) : ?>
								<option value="<?php echo esc_attr( $source_key ); ?>" <?php selected( $options['content_source'], $source_key ); ?>><?php echo esc_html( $source_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">Use the built-in fields for simple promos, or select an Elementor template/block so the client can edit the popup body in Elementor.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tidewater-seasonal-popup-elementor-template">Elementor template/block</label></th>
					<td>
						<select id="tidewater-seasonal-popup-elementor-template" name="tidewater_seasonal_popup[elementor_template_id]">
							<option value="0">Select a template or block</option>
							<?php
							$selected_template_found = empty( $options['elementor_template_id'] );
							foreach ( $elementor_templates as $template ) :
								if ( (int) $options['elementor_template_id'] === (int) $template->ID ) {
									$selected_template_found = true;
								}
								$template_label = sprintf(
									'%1$s (%2$s, %3$s, #%4$d)',
									get_the_title( $template ),
									$template->post_type,
									$template->post_status,
									$template->ID
								);
								?>
								<option value="<?php echo esc_attr( $template->ID ); ?>" <?php selected( $options['elementor_template_id'], $template->ID ); ?>><?php echo esc_html( $template_label ); ?></option>
							<?php endforeach; ?>
							<?php if ( ! $selected_template_found ) : ?>
								<option value="<?php echo esc_attr( $options['elementor_template_id'] ); ?>" selected>Current template #<?php echo esc_html( $options['elementor_template_id'] ); ?></option>
							<?php endif; ?>
						</select>
						<p class="description">Looks for Elementor saved templates and Header Footer & Blocks templates. The popup frame, close button, timing, and once-per-session behavior remain controlled here.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tidewater-seasonal-popup-shortcode">Shortcode source</label></th>
					<td>
						<input id="tidewater-seasonal-popup-shortcode" class="large-text" type="text" name="tidewater_seasonal_popup[shortcode]" value="<?php echo esc_attr( $options['shortcode'] ); ?>">
						<p class="description">Optional fallback if a page-builder block is exposed through a shortcode. Leave blank unless Content source is set to Shortcode output.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tidewater-seasonal-popup-image">Image URL</label></th>
					<td><input id="tidewater-seasonal-popup-image" class="large-text" type="url" name="tidewater_seasonal_popup[image_url]" value="<?php echo esc_attr( $options['image_url'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="tidewater-seasonal-popup-title">Title</label></th>
					<td><input id="tidewater-seasonal-popup-title" class="large-text" type="text" name="tidewater_seasonal_popup[title]" value="<?php echo esc_attr( $options['title'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="tidewater-seasonal-popup-body">Body lines</label></th>
					<td>
						<textarea id="tidewater-seasonal-popup-body" class="large-text" rows="5" name="tidewater_seasonal_popup[body]"><?php echo esc_textarea( $options['body'] ); ?></textarea>
						<p class="description">Each line is displayed as a separate centered line.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tidewater-seasonal-popup-button-label">Button label</label></th>
					<td><input id="tidewater-seasonal-popup-button-label" class="regular-text" type="text" name="tidewater_seasonal_popup[button_label]" value="<?php echo esc_attr( $options['button_label'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="tidewater-seasonal-popup-button-url">Button URL</label></th>
					<td><input id="tidewater-seasonal-popup-button-url" class="large-text" type="url" name="tidewater_seasonal_popup[button_url]" value="<?php echo esc_attr( $options['button_url'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="tidewater-seasonal-popup-delay">Open delay</label></th>
					<td>
						<input id="tidewater-seasonal-popup-delay" class="small-text" type="number" min="0" max="5000" step="50" name="tidewater_seasonal_popup[delay_ms]" value="<?php echo esc_attr( $options['delay_ms'] ); ?>">
						<span>milliseconds</span>
					</td>
				</tr>
			</table>
			<?php submit_button( 'Save Popup', 'primary', 'tidewater_seasonal_popup_submit' ); ?>
		</form>
	</div>
	<?php
}

function tidewater_seasonal_popup_render() {
	if ( is_admin() || wp_doing_ajax() || is_feed() ) {
		return;
	}

	$options = tidewater_seasonal_popup_options();
	if ( empty( $options['enabled'] ) ) {
		return;
	}

	$custom_content       = tidewater_seasonal_popup_custom_content( $options );
	$using_custom_content = '' !== $custom_content;
	if ( ! $using_custom_content && empty( $options['title'] ) ) {
		return;
	}

	$body_lines = array_values(
		array_filter(
			array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $options['body'] ) )
		)
	);
	$popup_key         = sanitize_key( $options['popup_key'] );
	$delay_ms          = min( 5000, absint( $options['delay_ms'] ) );
	$dialog_label_attr = $using_custom_content ? 'aria-label="Seasonal event popup"' : 'aria-labelledby="tidewater-seasonal-popup-title"';
	?>
	<div id="tidewater-seasonal-popup" class="tidewater-seasonal-popup" role="dialog" aria-modal="true" <?php echo $dialog_label_attr; ?> hidden data-popup-key="<?php echo esc_attr( $popup_key ); ?>" data-delay-ms="<?php echo esc_attr( $delay_ms ); ?>">
		<div class="tidewater-seasonal-popup__backdrop" data-tidewater-popup-close></div>
		<div class="tidewater-seasonal-popup__panel" role="document">
			<button type="button" class="tidewater-seasonal-popup__close" aria-label="Close seasonal event popup" data-tidewater-popup-close>
				<span aria-hidden="true">&times;</span>
			</button>
			<?php if ( $using_custom_content ) : ?>
				<div class="tidewater-seasonal-popup__custom-content">
					<?php echo $custom_content; ?>
				</div>
			<?php else : ?>
				<?php if ( ! empty( $options['image_url'] ) ) : ?>
					<img class="tidewater-seasonal-popup__image" src="<?php echo esc_url( $options['image_url'] ); ?>" alt="Seahorse Key lighthouse viewed from the water" loading="eager" decoding="async">
				<?php endif; ?>
				<h2 id="tidewater-seasonal-popup-title" class="tidewater-seasonal-popup__title"><?php echo esc_html( $options['title'] ); ?></h2>
				<?php if ( $body_lines ) : ?>
					<div class="tidewater-seasonal-popup__body">
						<?php foreach ( $body_lines as $index => $line ) : ?>
							<p class="<?php echo 0 === $index ? 'is-emphasis' : ''; ?>"><?php echo esc_html( $line ); ?></p>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<a class="tidewater-seasonal-popup__button" href="<?php echo esc_url( $options['button_url'] ); ?>">
					<span><?php echo esc_html( $options['button_label'] ); ?></span>
					<span aria-hidden="true" class="tidewater-seasonal-popup__button-icon">&rsaquo;</span>
				</a>
			<?php endif; ?>
		</div>
	</div>
	<style>
		.tidewater-popup-open {
			overflow: hidden !important;
		}
		.tidewater-seasonal-popup[hidden] {
			display: none !important;
		}
		.tidewater-seasonal-popup {
			position: fixed;
			inset: 0;
			z-index: 999999;
			display: flex;
			align-items: center;
			justify-content: center;
			padding: clamp(12px, 3vh, 24px);
			padding: clamp(12px, 3dvh, 24px);
			font-family: "Noto Serif", serif;
		}
		.tidewater-seasonal-popup__backdrop {
			position: absolute;
			inset: 0;
			background: rgba(11, 28, 34, 0.58);
			backdrop-filter: blur(2px);
		}
		.tidewater-seasonal-popup__panel {
			position: relative;
			width: min(100%, 620px);
			max-height: calc(100vh - 24px);
			max-height: calc(100dvh - 24px);
			overflow: visible;
			box-sizing: border-box;
			background: #f7f8f2;
			border-radius: 6px;
			box-shadow: 0 24px 80px rgba(7, 26, 33, 0.34);
			padding: clamp(24px, 5vh, 40px) clamp(24px, 6vw, 42px) clamp(24px, 4.8vh, 38px);
			padding: clamp(24px, 5dvh, 40px) clamp(24px, 6vw, 42px) clamp(24px, 4.8dvh, 38px);
			text-align: center;
			color: #5f695f;
		}
		.tidewater-seasonal-popup__close {
			position: absolute;
			top: 12px;
			right: 12px;
			display: inline-flex;
			align-items: center;
			justify-content: center;
			width: 40px;
			height: 40px;
			padding: 0;
			border: 1px solid transparent;
			border-radius: 50%;
			background: transparent;
			color: #181e19;
			font: 30px/1 Arial, sans-serif;
			cursor: pointer;
		}
		.tidewater-seasonal-popup__close:hover,
		.tidewater-seasonal-popup__close:focus-visible {
			border-color: rgba(1, 85, 125, 0.28);
			background: rgba(1, 85, 125, 0.08);
			color: #01557d;
			outline: none;
		}
		.tidewater-seasonal-popup__image {
			display: block;
			width: clamp(112px, 22vh, 180px);
			width: clamp(112px, 22dvh, 180px);
			height: clamp(112px, 22vh, 180px);
			height: clamp(112px, 22dvh, 180px);
			margin: 0 auto clamp(14px, 3.2vh, 28px);
			margin: 0 auto clamp(14px, 3.2dvh, 28px);
			border-radius: 50%;
			object-fit: cover;
			object-position: center 58%;
		}
		.tidewater-seasonal-popup__title {
			margin: 0 0 clamp(14px, 3.2vh, 30px);
			margin: 0 0 clamp(14px, 3.2dvh, 30px);
			color: #181e19;
			font-family: "Poppins", sans-serif;
			font-size: clamp(24px, 4.2vh, 30px);
			font-size: clamp(24px, 4.2dvh, 30px);
			line-height: 1.22;
			font-weight: 600;
			text-transform: none;
			letter-spacing: 0;
		}
		.tidewater-seasonal-popup__body {
			margin: 0 auto clamp(18px, 3.8vh, 34px);
			margin: 0 auto clamp(18px, 3.8dvh, 34px);
		}
		.tidewater-seasonal-popup__body p {
			margin: 0 0 clamp(6px, 1.4vh, 10px);
			margin: 0 0 clamp(6px, 1.4dvh, 10px);
			font-size: clamp(17px, 2.9vh, 21px);
			font-size: clamp(17px, 2.9dvh, 21px);
			line-height: 1.32;
		}
		.tidewater-seasonal-popup__body p.is-emphasis {
			font-weight: 700;
		}
		.tidewater-seasonal-popup__custom-content {
			width: 100%;
		}
		.tidewater-seasonal-popup__custom-content > :first-child {
			margin-top: 0;
		}
		.tidewater-seasonal-popup__custom-content > :last-child {
			margin-bottom: 0;
		}
		.tidewater-seasonal-popup__button {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			gap: 22px;
			min-width: 210px;
			min-height: clamp(50px, 7.5vh, 60px);
			min-height: clamp(50px, 7.5dvh, 60px);
			padding: clamp(12px, 2.2vh, 15px) 30px;
			padding: clamp(12px, 2.2dvh, 15px) 30px;
			border: 1px solid #01557d;
			border-radius: 8px;
			background: #fff;
			color: #01557d;
			font-family: "Poppins", sans-serif;
			font-size: 17px;
			font-weight: 600;
			line-height: 1;
			letter-spacing: 0;
			text-decoration: none;
		}
		.tidewater-seasonal-popup__button:hover,
		.tidewater-seasonal-popup__button:focus-visible {
			background: #01557d;
			color: #fff;
			outline: none;
		}
		.tidewater-seasonal-popup__button-icon {
			font-size: 26px;
			line-height: 0.7;
		}
		@media (max-width: 640px) {
			.tidewater-seasonal-popup {
				padding: clamp(10px, 2.5vh, 16px);
				padding: clamp(10px, 2.5dvh, 16px);
			}
			.tidewater-seasonal-popup__panel {
				padding: clamp(22px, 4vh, 34px) 22px clamp(22px, 3.6vh, 30px);
				padding: clamp(22px, 4dvh, 34px) 22px clamp(22px, 3.6dvh, 30px);
			}
			.tidewater-seasonal-popup__image {
				width: clamp(104px, 20vh, 140px);
				width: clamp(104px, 20dvh, 140px);
				height: clamp(104px, 20vh, 140px);
				height: clamp(104px, 20dvh, 140px);
				margin-bottom: clamp(12px, 2.8vh, 22px);
				margin-bottom: clamp(12px, 2.8dvh, 22px);
			}
			.tidewater-seasonal-popup__title {
				margin-bottom: clamp(12px, 2.8vh, 22px);
				margin-bottom: clamp(12px, 2.8dvh, 22px);
				font-size: clamp(22px, 3.4vh, 25px);
				font-size: clamp(22px, 3.4dvh, 25px);
			}
			.tidewater-seasonal-popup__body {
				margin-bottom: clamp(16px, 3.3vh, 28px);
				margin-bottom: clamp(16px, 3.3dvh, 28px);
			}
			.tidewater-seasonal-popup__body p {
				font-size: clamp(16px, 2.7vh, 18px);
				font-size: clamp(16px, 2.7dvh, 18px);
			}
			.tidewater-seasonal-popup__button {
				width: 100%;
				min-width: 0;
			}
		}
		@media (max-height: 520px) and (min-width: 540px) {
			.tidewater-seasonal-popup__panel {
				display: grid;
				grid-template-columns: minmax(92px, 132px) minmax(0, 1fr);
				grid-template-areas:
					"image title"
					"image body"
					"button button";
				column-gap: clamp(18px, 4vw, 28px);
				row-gap: 8px;
				align-items: center;
				width: min(100%, 760px);
				padding: 20px clamp(22px, 5vw, 36px);
			}
			.tidewater-seasonal-popup__image {
				grid-area: image;
				width: clamp(86px, 24vh, 132px);
				width: clamp(86px, 24dvh, 132px);
				height: clamp(86px, 24vh, 132px);
				height: clamp(86px, 24dvh, 132px);
				margin: 0;
			}
			.tidewater-seasonal-popup__title {
				grid-area: title;
				margin: 0;
				padding-right: 44px;
				text-align: left;
				font-size: clamp(22px, 5vh, 28px);
				font-size: clamp(22px, 5dvh, 28px);
			}
			.tidewater-seasonal-popup__body {
				grid-area: body;
				margin: 0;
				text-align: left;
			}
			.tidewater-seasonal-popup__body p {
				margin-bottom: 4px;
				font-size: clamp(16px, 3.6vh, 19px);
				font-size: clamp(16px, 3.6dvh, 19px);
				line-height: 1.24;
			}
			.tidewater-seasonal-popup__button {
				grid-area: button;
				justify-self: center;
				margin-top: 8px;
				min-height: 46px;
			}
		}
		@media (max-height: 420px) and (min-width: 760px) {
			.tidewater-seasonal-popup__panel {
				grid-template-columns: 112px minmax(0, 1fr) auto;
				grid-template-areas:
					"image title button"
					"image body button";
				width: min(100%, 940px);
				padding: 18px clamp(24px, 4.5vw, 38px);
			}
			.tidewater-seasonal-popup__button {
				margin-top: 0;
				min-width: 180px;
			}
		}
		@media (max-height: 420px) and (max-width: 539px) {
			.tidewater-seasonal-popup__panel {
				padding: 16px 18px;
			}
			.tidewater-seasonal-popup__close {
				top: 8px;
				right: 8px;
				width: 34px;
				height: 34px;
				font-size: 26px;
			}
			.tidewater-seasonal-popup__image {
				width: 72px;
				height: 72px;
				margin-bottom: 8px;
			}
			.tidewater-seasonal-popup__title {
				margin-bottom: 8px;
				font-size: 20px;
				line-height: 1.14;
			}
			.tidewater-seasonal-popup__body {
				margin-bottom: 10px;
			}
			.tidewater-seasonal-popup__body p {
				margin-bottom: 3px;
				font-size: 15px;
				line-height: 1.18;
			}
			.tidewater-seasonal-popup__button {
				min-height: 42px;
				padding: 10px 22px;
				font-size: 16px;
			}
		}
	</style>
	<script>
		(function () {
			var popup = document.getElementById('tidewater-seasonal-popup');
			if (!popup) {
				return;
			}

			function ready(callback) {
				if (document.readyState === 'loading') {
					document.addEventListener('DOMContentLoaded', callback, { once: true });
				} else {
					callback();
				}
			}

			function setLighthouseAnchor() {
				if (document.getElementById('lighthouse-shuttle')) {
					return;
				}

				var headings = document.querySelectorAll('h1, h2, h3');
				for (var i = 0; i < headings.length; i += 1) {
					if (headings[i].textContent.trim().toLowerCase() === 'lighthouse shuttle') {
						var section = headings[i].closest('section') || headings[i];
						section.id = 'lighthouse-shuttle';
						if (window.location.hash === '#lighthouse-shuttle') {
							window.setTimeout(function () {
								section.scrollIntoView({ behavior: 'smooth', block: 'start' });
							}, 120);
						}
						return;
					}
				}
			}

			ready(function () {
				setLighthouseAnchor();

				var key = 'tidewater_seasonal_popup_' + (popup.getAttribute('data-popup-key') || 'default');
				try {
					if (window.sessionStorage && sessionStorage.getItem(key) === '1') {
						return;
					}
				} catch (error) {}

				var lastFocused = null;
				var closeControls = popup.querySelectorAll('[data-tidewater-popup-close]');
				var focusableSelector = 'a[href], button:not([disabled]), textarea, input, select, [tabindex]:not([tabindex="-1"])';

				function closePopup() {
					popup.hidden = true;
					document.documentElement.classList.remove('tidewater-popup-open');
					document.body.classList.remove('tidewater-popup-open');
					document.removeEventListener('keydown', onKeydown);
					if (lastFocused && typeof lastFocused.focus === 'function') {
						lastFocused.focus();
					}
				}

				function onKeydown(event) {
					if (event.key === 'Escape') {
						event.preventDefault();
						closePopup();
						return;
					}

					if (event.key !== 'Tab') {
						return;
					}

					var focusable = popup.querySelectorAll(focusableSelector);
					if (!focusable.length) {
						return;
					}

					var first = focusable[0];
					var last = focusable[focusable.length - 1];
					if (event.shiftKey && document.activeElement === first) {
						event.preventDefault();
						last.focus();
					} else if (!event.shiftKey && document.activeElement === last) {
						event.preventDefault();
						first.focus();
					}
				}

				function openPopup() {
					try {
						if (window.sessionStorage) {
							sessionStorage.setItem(key, '1');
						}
					} catch (error) {}

					lastFocused = document.activeElement;
					popup.hidden = false;
					document.documentElement.classList.add('tidewater-popup-open');
					document.body.classList.add('tidewater-popup-open');
					document.addEventListener('keydown', onKeydown);

					var focusable = popup.querySelectorAll(focusableSelector);
					if (focusable.length) {
						focusable[0].focus();
					}
				}

				closeControls.forEach(function (control) {
					control.addEventListener('click', closePopup);
				});

				window.setTimeout(openPopup, parseInt(popup.getAttribute('data-delay-ms'), 10) || 0);
			});
		})();
	</script>
	<?php
}
add_action( 'wp_footer', 'tidewater_seasonal_popup_render', 20 );
