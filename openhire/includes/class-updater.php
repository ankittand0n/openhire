<?php
/**
 * GitHub Releases update checker and native WordPress one-click updater.
 *
 * Checks https://api.github.com/repos/<owner>/<repo>/releases/latest and
 * integrates directly with WordPress's Plugins update pipeline so admins
 * can update in place while preserving all vacancies, applications, and CVs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenHire_Updater {

	const CACHE_KEY = 'openhire_latest_release';
	const CACHE_TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * Register WordPress update hooks.
	 */
	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_post_install', array( __CLASS__, 'after_install' ), 10, 3 );
	}

	/**
	 * Plugin basename (e.g. openhire/openhire.php).
	 *
	 * @return string
	 */
	public static function plugin_basename() {
		return plugin_basename( OPENHIRE_PLUGIN_FILE );
	}

	/**
	 * Fetch latest GitHub Release metadata (cached for 6 hours unless forced).
	 *
	 * @param bool $force Bypass transient cache.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function fetch_latest_release( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) && isset( $cached['version'] ) ) {
				return $cached;
			}
		}

		$repo = defined( 'OPENHIRE_GITHUB_REPO' ) ? trim( (string) OPENHIRE_GITHUB_REPO, '/' ) : '';
		if ( '' === $repo || false === strpos( $repo, '/' ) ) {
			return new WP_Error( 'invalid_repo', 'GitHub repository is not configured.' );
		}

		$api_url  = 'https://api.github.com/repos/' . $repo . '/releases/latest';
		$response = wp_remote_get(
			$api_url,
			array(
				'timeout' => 12,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'OpenHire-WordPress/' . OPENHIRE_VERSION,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'http_error', 'Could not reach GitHub: ' . $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			return new WP_Error( 'no_release', 'No published GitHub releases found yet.' );
		}
		if ( 403 === $code ) {
			return new WP_Error( 'rate_limited', 'GitHub API rate limit reached. Please try again in a few minutes.' );
		}
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'bad_status', sprintf( 'GitHub returned HTTP %d while checking for updates.', $code ) );
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['tag_name'] ) ) {
			return new WP_Error( 'bad_payload', 'Unexpected response from GitHub Releases API.' );
		}

		$version      = ltrim( trim( (string) $body['tag_name'] ), 'vV' );
		$download_url = '';

		// Prefer the workflow-built openhire*.zip asset (clean top-level openhire/ folder).
		if ( ! empty( $body['assets'] ) && is_array( $body['assets'] ) ) {
			foreach ( $body['assets'] as $asset ) {
				if ( empty( $asset['name'] ) || empty( $asset['browser_download_url'] ) ) {
					continue;
				}
				$name = strtolower( (string) $asset['name'] );
				if ( 0 === strpos( $name, 'openhire' ) && '.zip' === substr( $name, -4 ) ) {
					$download_url = esc_url_raw( (string) $asset['browser_download_url'] );
					break;
				}
			}
		}

		$info = array(
			'version'      => sanitize_text_field( $version ),
			'tag'          => sanitize_text_field( (string) $body['tag_name'] ),
			'name'         => ! empty( $body['name'] ) ? sanitize_text_field( (string) $body['name'] ) : ( 'OpenHire ' . $body['tag_name'] ),
			'notes'        => ! empty( $body['body'] ) ? (string) $body['body'] : '',
			'release_url'  => ! empty( $body['html_url'] ) ? esc_url_raw( (string) $body['html_url'] ) : ( 'https://github.com/' . $repo . '/releases' ),
			'download_url' => $download_url,
			'published_at' => ! empty( $body['published_at'] ) ? sanitize_text_field( (string) $body['published_at'] ) : '',
			'checked_at'   => current_time( 'mysql' ),
		);

		set_transient( self::CACHE_KEY, $info, self::CACHE_TTL );
		return $info;
	}

	/**
	 * Build status summary array for the admin Updates panel & AJAX check button.
	 *
	 * @param bool $force Bypass cache and hit GitHub live.
	 * @return array<string, mixed>
	 */
	public static function get_status( $force = false ) {
		$release = self::fetch_latest_release( $force );

		if ( is_wp_error( $release ) ) {
			return array(
				'ok'               => false,
				'installed'        => OPENHIRE_VERSION,
				'latest'           => '',
				'update_available' => false,
				'message'          => $release->get_error_message(),
				'checked_at'       => current_time( 'd M Y, h:i A' ),
				'notes'            => '',
				'release_url'      => 'https://github.com/' . OPENHIRE_GITHUB_REPO . '/releases',
				'upgrade_url'      => '',
				'has_asset'        => false,
			);
		}

		$update_available = version_compare( $release['version'], OPENHIRE_VERSION, '>' );
		$has_asset        = ! empty( $release['download_url'] );
		$upgrade_url      = '';

		if ( $update_available && $has_asset && current_user_can( 'update_plugins' ) ) {
			$upgrade_url = add_query_arg(
				array(
					'action'   => 'upgrade-plugin',
					'plugin'   => self::plugin_basename(),
					'_wpnonce' => wp_create_nonce( 'upgrade-plugin_' . self::plugin_basename() ),
				),
				self_admin_url( 'update.php' )
			);
		}

		$checked_display = ! empty( $release['checked_at'] )
			? date_i18n( 'd M Y, h:i A', strtotime( $release['checked_at'] ) )
			: current_time( 'd M Y, h:i A' );

		return array(
			'ok'               => true,
			'installed'        => OPENHIRE_VERSION,
			'latest'           => $release['version'],
			'update_available' => $update_available,
			'message'          => $update_available
				? ( $has_asset
					? sprintf( 'Update available: v%s is ready to install.', $release['version'] )
					: sprintf( 'v%s is released on GitHub, but no plugin .zip asset is attached yet.', $release['version'] ) )
				: sprintf( 'You are running the latest version (v%s).', OPENHIRE_VERSION ),
			'checked_at'       => $checked_display,
			'notes'            => wp_strip_all_tags( substr( (string) $release['notes'], 0, 1200 ) ),
			'release_url'      => $release['release_url'],
			'upgrade_url'      => $upgrade_url,
			'has_asset'        => $has_asset,
		);
	}

	/**
	 * Inject available GitHub release into WordPress update_plugins transient.
	 *
	 * @param object $transient Update plugins transient object.
	 * @return object
	 */
	public static function inject_update( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		$release = self::fetch_latest_release( false );
		if ( is_wp_error( $release ) || empty( $release['download_url'] ) ) {
			return $transient;
		}

		$basename = self::plugin_basename();

		if ( version_compare( $release['version'], OPENHIRE_VERSION, '>' ) ) {
			$item              = new stdClass();
			$item->slug        = 'openhire';
			$item->plugin      = $basename;
			$item->new_version = $release['version'];
			$item->url         = $release['release_url'];
			$item->package     = $release['download_url'];
			$item->tested      = '6.8';
			$item->requires    = '5.8';
			$item->requires_php = '7.4';

			$transient->response[ $basename ] = $item;
		} else {
			unset( $transient->response[ $basename ] );
		}

		return $transient;
	}

	/**
	 * Populate WordPress's native "View version X.Y.Z details" modal.
	 *
	 * @param false|object|array<string, mixed> $result Existing result.
	 * @param string                            $action API action.
	 * @param object                            $args   Request args.
	 * @return false|object|array<string, mixed>
	 */
	public static function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'openhire' !== $args->slug ) {
			return $result;
		}

		$release = self::fetch_latest_release( false );
		if ( is_wp_error( $release ) ) {
			return $result;
		}

		$brand = OpenHire_Branding::get_settings();
		$info  = new stdClass();

		$info->name          = $brand['app_name'] . ' – Recruitment & Resume Manager';
		$info->slug          = 'openhire';
		$info->version       = $release['version'];
		$info->author        = '<a href="https://github.com/' . esc_attr( OPENHIRE_GITHUB_REPO ) . '">OpenHire Contributors</a>';
		$info->homepage      = 'https://github.com/' . OPENHIRE_GITHUB_REPO;
		$info->requires      = '5.8';
		$info->requires_php  = '7.4';
		$info->last_updated  = $release['published_at'];
		$info->download_link = $release['download_url'];
		$info->sections      = array(
			'description' => '<p>Open-source, white-label WordPress recruitment plugin with vacancy management, customizable careers board, private resume uploads, inbuilt PDF/DOCX/DOC viewer, and local zero-AI bulk CV parsing.</p>',
			'changelog'   => '<pre>' . esc_html( $release['notes'] ? $release['notes'] : 'See GitHub release page for details.' ) . '</pre>',
		);

		return $info;
	}

	/**
	 * Ensure the installed folder stays named "openhire" and preserve active state.
	 *
	 * @param bool|WP_Error        $response   Install response.
	 * @param array<string, mixed> $hook_extra Extra hook arguments.
	 * @param array<string, mixed> $result     Install result paths.
	 * @return bool|WP_Error
	 */
	public static function after_install( $response, $hook_extra, $result ) {
		if ( is_wp_error( $response ) || empty( $hook_extra['plugin'] ) || self::plugin_basename() !== $hook_extra['plugin'] ) {
			return $response;
		}

		global $wp_filesystem;
		$target_dir = WP_PLUGIN_DIR . '/openhire';

		if ( ! empty( $result['destination'] ) && untrailingslashit( $result['destination'] ) !== untrailingslashit( $target_dir ) ) {
			if ( $wp_filesystem && $wp_filesystem->move( $result['destination'], $target_dir, true ) ) {
				$result['destination'] = $target_dir;
			}
		}

		delete_transient( self::CACHE_KEY );
		return $response;
	}
}
