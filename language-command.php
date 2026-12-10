<?php

if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}
$wpcli_languageoffline_init = function () {
	if ( ! defined( 'WP_CONTENT_DIR' ) ) {
		define('FS_METHOD', 'direct');

		class dummydb {
			public $options = 'offline_options';

			public function suppress_errors( $suppress = true ) {
				return false;
			}

			public function prepare( $query, ...$args ) {
				if ( ! in_array( $query, array(
					"SELECT option_value FROM $this->options WHERE option_name = %s LIMIT 1",
					"SELECT autoload FROM $this->options WHERE option_name = %s",
				), true ) || count( $args ) !== 1 ) {
					throw new \RuntimeException( 'Unexpected offline database query: ' . $query );
				}
				return array( $query, $args[0] );
			}

			public function get_row( $query ) {
				if ( ! is_array( $query ) || count( $query ) !== 2 ) {
					throw new \RuntimeException( 'Unexpected offline database read.' );
				}
				if ( str_starts_with( $query[0], 'SELECT option_value' ) && ! in_array( $query[1], array(
					'_site_transient_update_core',
					'_site_transient_update_plugins',
					'_site_transient_update_themes',
					'_site_transient_timeout_theme_roots',
					'_site_transient_theme_roots',
					'deferred_translation_updates',
				), true ) ) {
					throw new \RuntimeException( 'Unexpected offline option: ' . $query[1] );
				}
				WP_CLI::debug( 'Offline option read: ' . $query[1] );
				return null;
			}

			public function get_results( $query ) {
				if ( ! preg_match( "/^SELECT option_name, option_value FROM offline_options(?: WHERE autoload (?:= 'yes'|IN \\( [^)]+ \\)))?$/", $query ) ) {
					throw new \RuntimeException( 'Unexpected offline database query: ' . $query );
				}
				WP_CLI::debug( 'Offline autoloaded options read.' );
				return array();
			}
		}
		
		global $wpdb;
		$wpdb = new dummydb();

		define( 'WPINC', 'wp-includes' );
		define('WPLANG', 'de_DE');
		require_once ABSPATH . WPINC . '/load.php';
		require_once ABSPATH . WPINC . '/functions.php';
		require_once ABSPATH . WPINC . '/default-constants.php';
		wp_initial_constants();
		define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
		define( 'WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins' );

		function __( $text, $domain = 'default' ) {
			return $text;
		}
		require_once ABSPATH . WPINC . '/version.php';
		require_once ABSPATH . WPINC . '/plugin.php';
		require_once ABSPATH . WPINC . '/general-template.php';
		require_once ABSPATH . WPINC . '/cache.php';
		wp_cache_init();
		require_once ABSPATH . WPINC . '/class-wp-error.php';
		require_once ABSPATH . WPINC . '/class-wp-http.php';
		require_once ABSPATH . WPINC . '/class-wp-http-curl.php';
		require_once ABSPATH . WPINC . '/class-wp-http-requests-hooks.php';
		require_once ABSPATH . WPINC . '/class-wp-http-proxy.php';
		require_once ABSPATH . WPINC . '/class-wp-http-response.php';
		require_once ABSPATH . WPINC . '/class-wp-http-requests-response.php';
		require_once ABSPATH . WPINC . '/http.php';
		require_once ABSPATH . WPINC . '/compat.php';
		require_once ABSPATH . WPINC . '/utf8.php';
		require_once ABSPATH . WPINC . '/formatting.php';
		require_once ABSPATH . WPINC . '/pluggable.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . WPINC . '/theme.php';
		require_once ABSPATH . WPINC . '/update.php';
		require_once ABSPATH . WPINC . '/kses.php';
		require_once ABSPATH . WPINC . '/class-wp-theme.php';
		require_once ABSPATH . WPINC . '/error-protection.php';
		require_once ABSPATH . WPINC . '/class-wp-paused-extensions-storage.php';
		require_once ABSPATH . WPINC . '/class-wp-recovery-mode.php';
		require_once ABSPATH . WPINC . '/class-wp-recovery-mode-cookie-service.php';
		require_once ABSPATH . WPINC . '/class-wp-recovery-mode-key-service.php';
		require_once ABSPATH . WPINC . '/class-wp-recovery-mode-link-service.php';
		require_once ABSPATH . WPINC . '/class-wp-recovery-mode-email-service.php';
		wp_set_lang_dir();
		register_theme_directory( get_theme_root() );

		add_filter( 'pre_wp_load_alloptions', function () {
			return array();
		} );
		$options = array(
			'siteurl' => 'wpoffline',
			'upload_path' => '',
			'upload_url_path' => '',
			'uploads_use_yearmonth_folders' => 1,
			'blog_charset' => 'UTF-8',
			'stylesheet' => 'mvsu',
			'initial_db_version' => -1,
			'timezone_string' => 'Europe/Berlin',
			'home' => 'wpoffline',
		);
		foreach ( $options as $option => $value ) {
			add_filter( "pre_option_{$option}", function () use ( $value ) {
				return $value;
			} );
		}
		add_filter( 'pre_option_active_plugins', function () {
			return custom_get_plugins();
		} );
		foreach ( array(
			'_site_transient_update_core',
			'_site_transient_update_plugins',
			'_site_transient_update_themes',
			'_site_transient_timeout_theme_roots',
			'_site_transient_theme_roots',
			'deferred_translation_updates',
		) as $option ) {
			add_filter( "default_option_{$option}", '__return_false' );
		}
		define( 'WP_CONTENT_URL', get_option( 'siteurl' ) . '/wp-content' );

		function wp_get_pomo_file_data( $po_file ) {
			$headers = get_file_data(
				$po_file,
				array(
					'POT-Creation-Date'  => '"POT-Creation-Date',
					'PO-Revision-Date'   => '"PO-Revision-Date',
					'Project-Id-Version' => '"Project-Id-Version',
					'X-Generator'        => '"X-Generator',
				)
			);
			foreach ( $headers as $header => $value ) {
				// Remove possible contextual '\n' and closing double quote.
				$headers[ $header ] = preg_replace( '~(\\\n)?"$~', '', $value );
			}
			return $headers;
		}

		// Load WP-CLI utilities
		require WP_CLI_ROOT . '/php/utils-wp.php';

		function get_locale() {
			return WPLANG;
		}

		function home_url() {
			return "wpoffline";
		}

		function get_user_count() {
			return -1;
		}

		function wp_next_scheduled() {}

		function set_url_scheme( $url, $scheme = null ) {
			$orig_scheme = $scheme;
		
			if ( ! $scheme ) {
				$scheme = is_ssl() ? 'https' : 'http';
			} elseif ( 'admin' === $scheme || 'login' === $scheme || 'login_post' === $scheme || 'rpc' === $scheme ) {
				$scheme = is_ssl() || force_ssl_admin() ? 'https' : 'http';
			} elseif ( 'http' !== $scheme && 'https' !== $scheme && 'relative' !== $scheme ) {
				$scheme = is_ssl() ? 'https' : 'http';
			}
		
			$url = trim( $url );
			if ( str_starts_with( $url, '//' ) ) {
				$url = 'http:' . $url;
			}
		
			if ( 'relative' === $scheme ) {
				$url = ltrim( preg_replace( '#^\w+://[^/]*#', '', $url ) );
				if ( '' !== $url && '/' === $url[0] ) {
					$url = '/' . ltrim( $url, "/ \t\n\r\0\x0B" );
				}
			} else {
				$url = preg_replace( '#^\w+://#', $scheme . '://', $url );
			}
		
			/**
			 * Filters the resulting URL after setting the scheme.
			 *
			 * @since 3.4.0
			 *
			 * @param string      $url         The complete URL including scheme and path.
			 * @param string      $scheme      Scheme applied to the URL. One of 'http', 'https', or 'relative'.
			 * @param string|null $orig_scheme Scheme requested for the URL. One of 'http', 'https', 'login',
			 *                                 'login_post', 'admin', 'relative', 'rest', 'rpc', or null.
			 */
			return apply_filters( 'set_url_scheme', $url, $scheme, $orig_scheme );
		}

		function wp_get_installed_translations( $type ) {
			if ( 'themes' !== $type && 'plugins' !== $type && 'core' !== $type ) {
				return array();
			}
		
			$dir = 'core' === $type ? '' : "/$type";
		
			if ( ! is_dir( WP_LANG_DIR ) ) {
				return array();
			}
		
			if ( $dir && ! is_dir( WP_LANG_DIR . $dir ) ) {
				return array();
			}
		
			$files = scandir( WP_LANG_DIR . $dir );
			if ( ! $files ) {
				return array();
			}
		
			$language_data = array();
		
			foreach ( $files as $file ) {
				if ( '.' === $file[0] || is_dir( WP_LANG_DIR . "$dir/$file" ) ) {
					continue;
				}
				if ( ! str_ends_with( $file, '.po' ) ) {
					continue;
				}
				if ( ! preg_match( '/(?:(.+)-)?([a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?).po/', $file, $match ) ) {
					continue;
				}
				if ( ! in_array( substr( $file, 0, -3 ) . '.mo', $files, true ) ) {
					continue;
				}
		
				list( , $textdomain, $language ) = $match;
				if ( '' === $textdomain ) {
					$textdomain = 'default';
				}
				$language_data[ $textdomain ][ $language ] = wp_get_pomo_file_data( WP_LANG_DIR . "$dir/$file" );
			}
			return $language_data;
		}

		function get_available_languages( $dir = null ) {
			$languages = array();
		
			$lang_files = glob( ( is_null( $dir ) ? WP_LANG_DIR : $dir ) . '/*.mo' );
			if ( $lang_files ) {
				foreach ( $lang_files as $lang_file ) {
					$lang_file = basename( $lang_file, '.mo' );
					if ( ! str_starts_with( $lang_file, 'continents-cities' ) && ! str_starts_with( $lang_file, 'ms-' ) &&
						! str_starts_with( $lang_file, 'admin-' ) ) {
						$languages[] = $lang_file;
					}
				}
			}
		
			/**
			 * Filters the list of available language codes.
			 *
			 * @since 4.7.0
			 *
			 * @param string[] $languages An array of available language codes.
			 * @param string   $dir       The directory where the language files were found.
			 */
			return apply_filters( 'get_available_languages', $languages, $dir );
		}

		$GLOBALS['wp_plugin_paths'] = [];

		function custom_get_plugins( $plugin_folder = '' ) {
		
			$wp_plugins  = array();
			$plugin_root = WP_PLUGIN_DIR;
			if ( ! empty( $plugin_folder ) ) {
				$plugin_root .= $plugin_folder;
			}
		
			// Files in wp-content/plugins directory.
			$plugins_dir  = @opendir( $plugin_root );
			$plugin_files = array();
		
			if ( $plugins_dir ) {
				while ( ( $file = readdir( $plugins_dir ) ) !== false ) {
					if ( str_starts_with( $file, '.' ) ) {
						continue;
					}
		
					if ( is_dir( $plugin_root . '/' . $file ) ) {
						$plugins_subdir = @opendir( $plugin_root . '/' . $file );
		
						if ( $plugins_subdir ) {
							while ( ( $subfile = readdir( $plugins_subdir ) ) !== false ) {
								if ( str_starts_with( $subfile, '.' ) ) {
									continue;
								}
		
								if ( str_ends_with( $subfile, '.php' ) ) {
									$plugin_files[] = "$file/$subfile";
								}
							}
		
							closedir( $plugins_subdir );
						}
					} else {
						if ( str_ends_with( $file, '.php' ) ) {
							$plugin_files[] = $file;
						}
					}
				}
		
				closedir( $plugins_dir );
			}
		
			if ( empty( $plugin_files ) ) {
				return $wp_plugins;
			}
		
			foreach ( $plugin_files as $plugin_file ) {
				if ( ! is_readable( "$plugin_root/$plugin_file" ) ) {
					continue;
				}
		
				// Do not apply markup/translate as it will be cached.
				$plugin_data = get_plugin_data( "$plugin_root/$plugin_file", false, false );
		
				if ( empty( $plugin_data['Name'] ) ) {
					continue;
				}
		
				$wp_plugins[] = $plugin_file;
			}
		
			return $wp_plugins;
		}

		

		foreach ( custom_get_plugins() as $plugin ) {
			WP_CLI::debug($plugin);
			WP_CLI::debug("" . wp_register_plugin_realpath( WP_PLUGIN_DIR . '/' . $plugin ));
		}
	}
};

$wpcli_language_autoloader = __DIR__ . '/vendor/autoload.php';

if ( file_exists( $wpcli_language_autoloader ) ) {
	require_once $wpcli_language_autoloader;
}

$wpcli_language_check_requirements = function () {
	if ( \WP_CLI\Utils\wp_version_compare( '4.0', '<' ) ) {
		WP_CLI::error( 'Requires WordPress 4.0 or greater.' );
	}
};

WP_CLI::add_command(
	'language-offline core',
	'Core_Language_Command',
	array( 'before_invoke' => $wpcli_languageoffline_init )
);

WP_CLI::add_command(
	'language-offline plugin',
	'Plugin_Language_Command',
	array( 'before_invoke' => $wpcli_languageoffline_init )
);

WP_CLI::add_command(
	'language-offline theme',
	'Theme_Language_Command',
	array( 'before_invoke' => $wpcli_languageoffline_init )
);

if ( class_exists( 'WP_CLI\Dispatcher\CommandNamespace' ) ) {
	WP_CLI::add_command( 'language-offline', 'Language_Namespace' );
}
