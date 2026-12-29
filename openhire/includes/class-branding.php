<?php
/**
 * User-configurable branding & white-label settings for OpenHire.
 *
 * Lets any organisation rename the plugin UI, sidebar label, logo monogram,
 * careers heading, departments, and role levels without editing code.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenHire_Branding {

	const OPTION_KEY = 'openhire_branding';

	/**
	 * Default general-purpose branding (pulls site title dynamically from WordPress).
	 *
	 * @return array<string, string>
	 */
	public static function defaults() {
		$site_name = trim( (string) get_bloginfo( 'name' ) );
		if ( '' === $site_name ) {
			$site_name = 'Our Organisation';
		}

		return array(
			'app_name'        => 'OpenHire',
			'org_name'        => $site_name,
			'monogram'        => 'OH',
			'logo_url'        => '',
			'careers_title'   => 'Careers at ' . $site_name,
			'careers_sub'     => 'Explore open roles and submit your resume directly to our hiring team.',
			'departments'     => "Engineering\nProduct\nDesign\nSales\nMarketing\nOperations\nFinance\nHuman Resources\nSupport\nEducation / Training\nOther",
			'categories'      => "Full-Time\nSenior\nMid-Level\nJunior / Entry\nIntern\nManager / Lead\nExecutive\nSupport\nOther",
		);
	}

	/**
	 * Read saved branding settings merged with defaults.
	 *
	 * @return array<string, string>
	 */
	public static function get_settings() {
		$defaults = self::defaults();
		$saved    = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = wp_parse_args( $saved, $defaults );

		$settings['app_name']      = '' !== trim( (string) $settings['app_name'] ) ? (string) $settings['app_name'] : $defaults['app_name'];
		$settings['org_name']      = '' !== trim( (string) $settings['org_name'] ) ? (string) $settings['org_name'] : $defaults['org_name'];
		$settings['monogram']      = self::derive_monogram( (string) $settings['monogram'], $settings['app_name'] );
		$settings['logo_url']      = esc_url_raw( (string) $settings['logo_url'] );
		$settings['careers_title'] = '' !== trim( (string) $settings['careers_title'] ) ? (string) $settings['careers_title'] : ( 'Careers at ' . $settings['org_name'] );
		$settings['careers_sub']   = '' !== trim( (string) $settings['careers_sub'] ) ? (string) $settings['careers_sub'] : $defaults['careers_sub'];
		$settings['departments']   = '' !== trim( (string) $settings['departments'] ) ? (string) $settings['departments'] : $defaults['departments'];
		$settings['categories']    = '' !== trim( (string) $settings['categories'] ) ? (string) $settings['categories'] : $defaults['categories'];

		return $settings;
	}

	/**
	 * Sanitize and persist branding settings.
	 *
	 * @param array<string, mixed> $raw Raw POST array.
	 * @return array<string, string>
	 */
	public static function save_settings( $raw ) {
		$defaults = self::defaults();

		$app_name      = isset( $raw['app_name'] ) ? sanitize_text_field( wp_unslash( (string) $raw['app_name'] ) ) : '';
		$org_name      = isset( $raw['org_name'] ) ? sanitize_text_field( wp_unslash( (string) $raw['org_name'] ) ) : '';
		$monogram      = isset( $raw['monogram'] ) ? sanitize_text_field( wp_unslash( (string) $raw['monogram'] ) ) : '';
		$logo_url      = isset( $raw['logo_url'] ) ? esc_url_raw( wp_unslash( (string) $raw['logo_url'] ) ) : '';
		$careers_title = isset( $raw['careers_title'] ) ? sanitize_text_field( wp_unslash( (string) $raw['careers_title'] ) ) : '';
		$careers_sub   = isset( $raw['careers_sub'] ) ? sanitize_textarea_field( wp_unslash( (string) $raw['careers_sub'] ) ) : '';
		$departments   = isset( $raw['departments'] ) ? sanitize_textarea_field( wp_unslash( (string) $raw['departments'] ) ) : '';
		$categories    = isset( $raw['categories'] ) ? sanitize_textarea_field( wp_unslash( (string) $raw['categories'] ) ) : '';

		if ( '' === $app_name ) {
			$app_name = $defaults['app_name'];
		}
		if ( '' === $org_name ) {
			$org_name = $defaults['org_name'];
		}

		$clean = array(
			'app_name'      => substr( $app_name, 0, 60 ),
			'org_name'      => substr( $org_name, 0, 120 ),
			'monogram'      => self::derive_monogram( $monogram, $app_name ),
			'logo_url'      => $logo_url,
			'careers_title' => '' !== $careers_title ? substr( $careers_title, 0, 120 ) : ( 'Careers at ' . $org_name ),
			'careers_sub'   => '' !== $careers_sub ? substr( $careers_sub, 0, 260 ) : $defaults['careers_sub'],
			'departments'   => '' !== trim( $departments ) ? $departments : $defaults['departments'],
			'categories'    => '' !== trim( $categories ) ? $categories : $defaults['categories'],
		);

		update_option( self::OPTION_KEY, $clean );
		return $clean;
	}

	/**
	 * Convert a newline/comma-separated list option into a clean array.
	 *
	 * @param string $key 'departments' or 'categories'.
	 * @return string[]
	 */
	public static function get_list( $key ) {
		$settings = self::get_settings();
		$raw      = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
		$parts    = preg_split( '/[\r\n,]+/', (string) $raw );
		$items    = array();

		if ( is_array( $parts ) ) {
			foreach ( $parts as $item ) {
				$clean = trim( sanitize_text_field( $item ) );
				if ( '' !== $clean && ! in_array( $clean, $items, true ) ) {
					$items[] = $clean;
				}
			}
		}

		return ! empty( $items ) ? $items : array( 'General' );
	}

	/**
	 * Build a 1–3 character monogram from explicit input or app name initials.
	 *
	 * @param string $custom   User-supplied monogram.
	 * @param string $app_name App name fallback.
	 * @return string
	 */
	public static function derive_monogram( $custom, $app_name ) {
		$clean = strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', $custom ) );
		if ( '' !== $clean ) {
			return substr( $clean, 0, 3 );
		}

		$words = preg_split( '/\s+/', trim( (string) $app_name ) );
		if ( is_array( $words ) && count( $words ) >= 2 ) {
			return strtoupper( substr( $words[0], 0, 1 ) . substr( $words[1], 0, 1 ) );
		}
		return strtoupper( substr( (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $app_name ), 0, 2 ) ?: 'OH' );
	}
}
