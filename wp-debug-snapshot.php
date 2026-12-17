<?php
/**
 * Plugin Name:       WP Debug Snapshot
 * Plugin URI:        https://github.com/gauravkuthari/wp-debug-snapshot
 * Description:       A read-only admin page that shows the key facts you need when debugging a WordPress site: versions, limits, debug settings, active plugins and the end of the debug log. One click copies it as plain text for a support ticket.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Gaurav Kuthari
 * Author URI:        https://gauravkuthari.com
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       wp-debug-snapshot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

/**
 * Add the page under Tools. Only administrators can see it.
 */
function wpds_register_page() {
	add_management_page(
		__( 'Debug Snapshot', 'wp-debug-snapshot' ),
		__( 'Debug Snapshot', 'wp-debug-snapshot' ),
		'manage_options',
		'wp-debug-snapshot',
		'wpds_render_page'
	);
}
add_action( 'admin_menu', 'wpds_register_page' );

/**
 * Turn a PHP constant into a readable value.
 */
function wpds_const( $name ) {
	if ( ! defined( $name ) ) {
		return 'not defined';
	}
	$value = constant( $name );
	if ( is_bool( $value ) ) {
		return $value ? 'true' : 'false';
	}
	return (string) $value;
}

/**
 * Read the last few lines of the debug log without loading the whole file.
 */
function wpds_log_tail( $lines = 25 ) {
	$path = '';

	if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) ) {
		$path = WP_DEBUG_LOG;
	} elseif ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
		$path = WP_CONTENT_DIR . '/debug.log';
	}

	if ( '' === $path ) {
		return 'Debug log is off. Set WP_DEBUG_LOG to true in wp-config.php to enable it.';
	}
	if ( ! is_readable( $path ) ) {
		return 'No debug log file found yet (no errors have been logged).';
	}

	$size = filesize( $path );
	if ( 0 === $size ) {
		return 'The debug log is empty.';
	}

	// Read only the last 32 KB, then keep the final lines.
	$read   = min( $size, 32768 );
	$handle = fopen( $path, 'rb' );
	if ( ! $handle ) {
		return 'Could not open the debug log.';
	}
	fseek( $handle, -$read, SEEK_END );
	$chunk = fread( $handle, $read );
	fclose( $handle );

	$all = preg_split( '/\r\n|\r|\n/', trim( (string) $chunk ) );
	return implode( "\n", array_slice( $all, -$lines ) );
}

/**
 * Collect everything into sections: title => array of label => value.
 */
function wpds_collect() {
	global $wpdb;

	$theme = wp_get_theme();

	$sections = array();

	$sections['Environment'] = array(
		'Site URL'       => site_url(),
		'WordPress'      => get_bloginfo( 'version' ),
		'PHP'            => PHP_VERSION,
		'Database'       => $wpdb->db_server_info(),
		'Web server'     => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown',
		'Multisite'      => is_multisite() ? 'yes' : 'no',
		'Language'       => get_locale(),
		'HTTPS'          => is_ssl() ? 'yes' : 'no',
	);

	$sections['PHP limits'] = array(
		'memory_limit'        => ini_get( 'memory_limit' ),
		'WP_MEMORY_LIMIT'     => wpds_const( 'WP_MEMORY_LIMIT' ),
		'max_execution_time'  => ini_get( 'max_execution_time' ) . ' s',
		'upload_max_filesize' => ini_get( 'upload_max_filesize' ),
		'post_max_size'       => ini_get( 'post_max_size' ),
		'max_input_vars'      => ini_get( 'max_input_vars' ),
	);

	$sections['Debug settings'] = array(
		'WP_DEBUG'         => wpds_const( 'WP_DEBUG' ),
		'WP_DEBUG_LOG'     => wpds_const( 'WP_DEBUG_LOG' ),
		'WP_DEBUG_DISPLAY' => wpds_const( 'WP_DEBUG_DISPLAY' ),
		'SCRIPT_DEBUG'     => wpds_const( 'SCRIPT_DEBUG' ),
		'DISABLE_WP_CRON'  => wpds_const( 'DISABLE_WP_CRON' ),
	);

	$sections['Theme'] = array(
		'Active theme' => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
		'Parent theme' => $theme->parent() ? $theme->parent()->get( 'Name' ) : 'none',
		'Block theme'  => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ? 'yes' : 'no',
	);

	// Active plugins.
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$all_plugins = get_plugins();
	$active      = (array) get_option( 'active_plugins', array() );
	$plugins     = array();
	foreach ( $active as $file ) {
		if ( isset( $all_plugins[ $file ] ) ) {
			$plugins[ $all_plugins[ $file ]['Name'] ] = $all_plugins[ $file ]['Version'];
		}
	}
	ksort( $plugins );
	$sections[ 'Active plugins (' . count( $plugins ) . ')' ] = $plugins ? $plugins : array( 'None' => '' );

	// Must-use plugins.
	$mu = get_mu_plugins();
	if ( $mu ) {
		$mu_list = array();
		foreach ( $mu as $data ) {
			$mu_list[ $data['Name'] ] = $data['Version'];
		}
		$sections['Must-use plugins'] = $mu_list;
	}

	$sections['Scheduled tasks'] = array(
		'Next cron event' => wpds_next_cron(),
	);

	return $sections;
}

/**
 * Describe the next scheduled cron event.
 */
function wpds_next_cron() {
	$crons = _get_cron_array();
	if ( empty( $crons ) ) {
		return 'none scheduled';
	}
	$timestamp = array_key_first( $crons );
	$hooks     = array_keys( $crons[ $timestamp ] );
	$when      = human_time_diff( time(), $timestamp );
	$state     = $timestamp < time() ? 'overdue by ' . $when : 'in ' . $when;
	return $state . ' (' . reset( $hooks ) . ')';
}

/**
 * Plain-text version for copying into a support ticket.
 */
function wpds_to_text( $sections, $log ) {
	$out = "WP Debug Snapshot\n" . gmdate( 'Y-m-d H:i' ) . " UTC\n\n";
	foreach ( $sections as $title => $rows ) {
		$out .= '== ' . $title . " ==\n";
		foreach ( $rows as $label => $value ) {
			$out .= '' === (string) $value ? $label . "\n" : $label . ': ' . $value . "\n";
		}
		$out .= "\n";
	}
	$out .= "== Last lines of debug log ==\n" . $log . "\n";
	return $out;
}

/**
 * Draw the page.
 */
function wpds_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'wp-debug-snapshot' ) );
	}

	$sections = wpds_collect();
	$log      = wpds_log_tail();
	$text     = wpds_to_text( $sections, $log );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Debug Snapshot', 'wp-debug-snapshot' ); ?></h1>
		<p><?php esc_html_e( 'A read-only summary of this site. Nothing here changes your settings.', 'wp-debug-snapshot' ); ?></p>

		<p>
			<button type="button" class="button button-primary" id="wpds-copy">
				<?php esc_html_e( 'Copy as text', 'wp-debug-snapshot' ); ?>
			</button>
			<span id="wpds-copied" style="margin-left:8px;display:none;"><?php esc_html_e( 'Copied.', 'wp-debug-snapshot' ); ?></span>
		</p>

		<textarea id="wpds-text" readonly style="position:absolute;left:-9999px;"><?php echo esc_textarea( $text ); ?></textarea>

		<?php foreach ( $sections as $title => $rows ) : ?>
			<h2><?php echo esc_html( $title ); ?></h2>
			<table class="widefat striped" style="max-width:760px;">
				<tbody>
				<?php foreach ( $rows as $label => $value ) : ?>
					<tr>
						<th scope="row" style="width:240px;"><?php echo esc_html( $label ); ?></th>
						<td><?php echo esc_html( (string) $value ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>

		<h2><?php esc_html_e( 'Last lines of debug log', 'wp-debug-snapshot' ); ?></h2>
		<pre style="max-width:760px;max-height:320px;overflow:auto;background:#fff;border:1px solid #c3c4c7;padding:12px;white-space:pre-wrap;"><?php echo esc_html( $log ); ?></pre>
	</div>

	<script>
	document.getElementById('wpds-copy').addEventListener('click', function () {
		var box = document.getElementById('wpds-text');
		var done = function () {
			var note = document.getElementById('wpds-copied');
			note.style.display = 'inline';
			setTimeout(function () { note.style.display = 'none'; }, 2000);
		};
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(box.value).then(done);
		} else {
			box.select();
			document.execCommand('copy');
			done();
		}
	});
	</script>
	<?php
}
