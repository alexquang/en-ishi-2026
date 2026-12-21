<?php
/**
 * Plugin Name: PT Cache & Optimization Bootstrap
 * Description: Ensures WP Super Cache and Autoptimize are automatically activated and enabled in the database on first load after deployment.
 * Version:     1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keep WP Super Cache and Autoptimize whitelisted on BuddyNext isolated routes.
 */
add_filter(
	'buddynext_isolation_whitelist',
	static function ( $whitelist ) {
		if ( ! is_array( $whitelist ) ) {
			return $whitelist;
		}
		$extra = array(
			'wp-super-cache/wp-cache.php',
			'autoptimize/autoptimize.php',
			'paid-memberships-pro/paid-memberships-pro.php',
		);
		return array_values( array_unique( array_merge( $whitelist, $extra ) ) );
	}
);

/**
 * Ensure both plugins remain active immediately on the very first request
 * (before the one-time DB persistence in `init` runs), unless an admin has
 * already completed the one-time bootstrap (allowing manual deactivation later if desired).
 */
add_filter(
	'option_active_plugins',
	static function ( $plugins ) {
		if ( ! is_array( $plugins ) ) {
			return $plugins;
		}

		global $wpdb;
		static $bootstrapped = null;
		if ( null === $bootstrapped ) {
			// Raw query because option_active_plugins runs very early in wp-settings.php.
			$val          = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'pt_enabled_wpsc_autoptimize_v1' LIMIT 1" );
			$bootstrapped = ( '1' === $val );
		}

		if ( $bootstrapped ) {
			return $plugins;
		}

		$required = array(
			'wp-super-cache/wp-cache.php',
			'autoptimize/autoptimize.php',
		);

		foreach ( $required as $plugin_file ) {
			if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) && ! in_array( $plugin_file, $plugins, true ) ) {
				$plugins[] = $plugin_file;
			}
		}

		sort( $plugins );
		return $plugins;
	},
	5
);

/**
 * One-time persistent DB activation & safe initial settings for WP Super Cache + Autoptimize.
 */
add_action(
	'init',
	static function () {
		if ( '1' === get_option( 'pt_enabled_wpsc_autoptimize_v1' ) ) {
			return;
		}

		// 1. Persist both plugins into the raw `active_plugins` database row.
		global $wpdb;
		$raw_active = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'active_plugins' LIMIT 1" );
		$active     = is_string( $raw_active ) ? maybe_unserialize( $raw_active ) : array();
		if ( ! is_array( $active ) ) {
			$active = array();
		}

		$targets = array(
			'wp-super-cache/wp-cache.php',
			'autoptimize/autoptimize.php',
		);
		$changed = false;
		foreach ( $targets as $plugin_file ) {
			if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) && ! in_array( $plugin_file, $active, true ) ) {
				$active[] = $plugin_file;
				$changed  = true;
			}
		}
		if ( $changed ) {
			sort( $active );
			update_option( 'active_plugins', $active );
		}

		// 2. Ensure cache directories exist and WP Super Cache GC is scheduled.
		$cache_dirs = array(
			WP_CONTENT_DIR . '/cache',
			WP_CONTENT_DIR . '/cache/supercache',
			WP_CONTENT_DIR . '/cache/blogs',
			WP_CONTENT_DIR . '/cache/meta',
			WP_CONTENT_DIR . '/cache/autoptimize',
		);
		foreach ( $cache_dirs as $dir ) {
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
			$idx = $dir . '/index.html';
			if ( is_dir( $dir ) && ! file_exists( $idx ) ) {
				@file_put_contents( $idx, '' );
			}
		}

		if ( function_exists( 'wp_cache_enable' ) ) {
			wp_cache_enable();
		}
		if ( function_exists( 'wp_super_cache_enable' ) ) {
			wp_super_cache_enable();
		}
		if ( ! wp_next_scheduled( 'wp_cache_gc' ) ) {
			wp_schedule_single_event( time() + 600, 'wp_cache_gc' );
		}

		// 3. Seed safe Autoptimize options (only if not already configured in DB).
		$ao_defaults = array(
			'autoptimize_js'                     => 'on',
			'autoptimize_js_aggregate'           => '',
			'autoptimize_js_defer_not_aggregate' => 'on',
			'autoptimize_js_defer_inline'        => 'on',
			'autoptimize_js_exclude'             => 'wp-includes/js/dist/, wp-includes/js/tinymce/, js/jquery/jquery.min.js, js/jquery/jquery.js, maps.googleapis.com',
			'autoptimize_css'                    => 'on',
			'autoptimize_css_aggregate'          => '',
			'autoptimize_css_exclude'            => 'admin-bar.min.css, dashicons.min.css, wp-content/cache/, wp-content/uploads/',
			'autoptimize_html'                   => 'on',
			'autoptimize_html_keepcomments'      => '',
			'autoptimize_cache_nogzip'           => 'on',
			'autoptimize_optimize_logged'        => '',
			'autoptimize_optimize_checkout'      => '',
			'autoptimize_minify_excluded'        => 'on',
			'autoptimize_cache_fallback'         => 'on',
		);

		foreach ( $ao_defaults as $opt_key => $opt_val ) {
			if ( false === get_option( $opt_key, false ) ) {
				update_option( $opt_key, $opt_val );
			}
		}

		update_option( 'pt_enabled_wpsc_autoptimize_v1', '1', true );
	},
	1
);
