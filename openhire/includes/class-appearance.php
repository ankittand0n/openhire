<?php
/**
 * Appearance & theme-color customization helper for OpenHire POC.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenHire_Appearance {

	const OPTION_KEY = 'openhire_appearance';

	/**
	 * Default Your Organisation palette.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'mode'            => 'theme', // 'theme' (auto-match) or 'custom'
			'primary_color'   => '#0f2747',
			'primary_dark'    => '#1a3b68',
			'button_bg'       => '#b3261e',
			'button_hover'    => '#921e17',
			'button_text'     => '#ffffff',
			'highlight_color' => '#c9a227',
			'surface_color'   => '#ffffff',
			'text_color'      => '#1e293b',
			'muted_color'     => '#64748b',
			'border_color'    => '#e2e8f0',
			'border_radius'   => '12', // px
			'apply_to_admin'  => 1,
		);
	}

	/**
	 * Built-in quick presets for the settings UI.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function presets() {
		return array(
			'classic'     => array(
				'label'           => 'Classic Navy',
				'primary_color'   => '#0f2747',
				'primary_dark'    => '#1a3b68',
				'button_bg'       => '#b3261e',
				'button_hover'    => '#921e17',
				'button_text'     => '#ffffff',
				'highlight_color' => '#c9a227',
			),
			'royal'      => array(
				'label'           => 'Royal Blue',
				'primary_color'   => '#1e3a8a',
				'primary_dark'    => '#1d4ed8',
				'button_bg'       => '#2563eb',
				'button_hover'    => '#1d4ed8',
				'button_text'     => '#ffffff',
				'highlight_color' => '#f59e0b',
			),
			'emerald'    => array(
				'label'           => 'Emerald',
				'primary_color'   => '#064e3b',
				'primary_dark'    => '#047857',
				'button_bg'       => '#059669',
				'button_hover'    => '#047857',
				'button_text'     => '#ffffff',
				'highlight_color' => '#d97706',
			),
			'terracotta' => array(
				'label'           => 'Warm Maroon',
				'primary_color'   => '#4a1d1f',
				'primary_dark'    => '#7c2d12',
				'button_bg'       => '#c2410c',
				'button_hover'    => '#9a3412',
				'button_text'     => '#ffffff',
				'highlight_color' => '#eab308',
			),
			'slate'      => array(
				'label'           => 'Minimal Slate',
				'primary_color'   => '#0f172a',
				'primary_dark'    => '#334155',
				'button_bg'       => '#0f172a',
				'button_hover'    => '#1e293b',
				'button_text'     => '#ffffff',
				'highlight_color' => '#94a3b8',
			),
		);
	}

	/**
	 * Color option keys sanitized as hex.
	 *
	 * @return string[]
	 */
	public static function color_keys() {
		return array(
			'primary_color',
			'primary_dark',
			'button_bg',
			'button_hover',
			'button_text',
			'highlight_color',
			'surface_color',
			'text_color',
			'muted_color',
			'border_color',
		);
	}

	/**
	 * Get merged appearance settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$defaults = self::defaults();
		$saved    = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = wp_parse_args( $saved, $defaults );

		if ( ! in_array( $settings['mode'], array( 'theme', 'custom' ), true ) ) {
			$settings['mode'] = 'theme';
		}

		foreach ( self::color_keys() as $key ) {
			$clean            = sanitize_hex_color( (string) $settings[ $key ] );
			$settings[ $key ] = $clean ? $clean : $defaults[ $key ];
		}

		$radius                    = (string) absint( $settings['border_radius'] );
		$settings['border_radius'] = in_array( $radius, array( '4', '8', '12', '16' ), true ) ? $radius : '12';
		$settings['apply_to_admin'] = empty( $settings['apply_to_admin'] ) ? 0 : 1;

		return $settings;
	}

	/**
	 * Sanitize and save appearance settings from POST input.
	 *
	 * @param array<string, mixed> $raw Raw input array.
	 * @return array<string, mixed> Saved settings.
	 */
	public static function save_settings( $raw ) {
		$defaults = self::defaults();
		$clean    = array();

		$mode          = isset( $raw['mode'] ) ? sanitize_key( wp_unslash( $raw['mode'] ) ) : 'theme';
		$clean['mode'] = in_array( $mode, array( 'theme', 'custom' ), true ) ? $mode : 'theme';

		foreach ( self::color_keys() as $key ) {
			$value         = isset( $raw[ $key ] ) ? sanitize_hex_color( wp_unslash( (string) $raw[ $key ] ) ) : '';
			$clean[ $key ] = $value ? $value : $defaults[ $key ];
		}

		$radius                 = isset( $raw['border_radius'] ) ? (string) absint( $raw['border_radius'] ) : '12';
		$clean['border_radius'] = in_array( $radius, array( '4', '8', '12', '16' ), true ) ? $radius : '12';
		$clean['apply_to_admin'] = ! empty( $raw['apply_to_admin'] ) ? 1 : 0;

		update_option( self::OPTION_KEY, $clean );
		return $clean;
	}

	/**
	 * Best-effort extraction of active WordPress theme colors (block themes / theme.json).
	 *
	 * @return array<string, string>
	 */
	public static function detect_theme_colors() {
		$defaults = self::defaults();
		$detected = array(
			'primary_color'   => $defaults['primary_color'],
			'primary_dark'    => $defaults['primary_dark'],
			'button_bg'       => $defaults['button_bg'],
			'button_hover'    => $defaults['button_hover'],
			'button_text'     => $defaults['button_text'],
			'highlight_color' => $defaults['highlight_color'],
			'surface_color'   => '#ffffff',
			'text_color'      => '#1e293b',
			'muted_color'     => '#64748b',
			'border_color'    => '#e2e8f0',
		);

		$palette_map = array();

		if ( function_exists( 'wp_get_global_settings' ) ) {
			$theme_palette = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
			if ( is_array( $theme_palette ) ) {
				foreach ( $theme_palette as $entry ) {
					if ( ! empty( $entry['slug'] ) && ! empty( $entry['color'] ) ) {
						$hex = sanitize_hex_color( $entry['color'] );
						if ( $hex ) {
							$palette_map[ strtolower( (string) $entry['slug'] ) ] = $hex;
						}
					}
				}
			}

			$styles_bg = wp_get_global_styles( array( 'color', 'background' ) );
			$styles_tx = wp_get_global_styles( array( 'color', 'text' ) );
			$btn_bg    = wp_get_global_styles( array( 'elements', 'button', 'color', 'background' ) );
			$btn_tx    = wp_get_global_styles( array( 'elements', 'button', 'color', 'text' ) );

			if ( is_string( $styles_bg ) && sanitize_hex_color( $styles_bg ) ) {
				$detected['surface_color'] = sanitize_hex_color( $styles_bg );
			}
			if ( is_string( $styles_tx ) && sanitize_hex_color( $styles_tx ) ) {
				$detected['text_color'] = sanitize_hex_color( $styles_tx );
			}
			if ( is_string( $btn_bg ) && sanitize_hex_color( $btn_bg ) ) {
				$detected['button_bg']    = sanitize_hex_color( $btn_bg );
				$detected['button_hover'] = self::adjust_brightness( $detected['button_bg'], -16 );
			}
			if ( is_string( $btn_tx ) && sanitize_hex_color( $btn_tx ) ) {
				$detected['button_text'] = sanitize_hex_color( $btn_tx );
			}
		}

		// Map common theme.json palette slugs.
		$primary_slugs   = array( 'primary', 'brand', 'accent-1', 'accent', 'contrast' );
		$secondary_slugs = array( 'secondary', 'accent-2', 'accent-3', 'tertiary', 'accent' );
		$surface_slugs   = array( 'base', 'background', 'white' );
		$text_slugs      = array( 'contrast', 'foreground', 'dark', 'black' );

		foreach ( $primary_slugs as $slug ) {
			if ( isset( $palette_map[ $slug ] ) ) {
				$detected['primary_color'] = $palette_map[ $slug ];
				$detected['primary_dark']  = self::adjust_brightness( $palette_map[ $slug ], -18 );
				break;
			}
		}

		foreach ( $secondary_slugs as $slug ) {
			if ( isset( $palette_map[ $slug ] ) ) {
				if ( $detected['button_bg'] === $defaults['button_bg'] ) {
					$detected['button_bg']    = $palette_map[ $slug ];
					$detected['button_hover'] = self::adjust_brightness( $palette_map[ $slug ], -16 );
				}
				$detected['highlight_color'] = $palette_map[ $slug ];
				break;
			}
		}

		if ( $detected['button_bg'] === $defaults['button_bg'] && $detected['primary_color'] !== $defaults['primary_color'] ) {
			$detected['button_bg']    = $detected['primary_color'];
			$detected['button_hover'] = self::adjust_brightness( $detected['primary_color'], -16 );
		}

		foreach ( $surface_slugs as $slug ) {
			if ( isset( $palette_map[ $slug ] ) ) {
				$detected['surface_color'] = $palette_map[ $slug ];
				break;
			}
		}

		foreach ( $text_slugs as $slug ) {
			if ( isset( $palette_map[ $slug ] ) ) {
				$detected['text_color'] = $palette_map[ $slug ];
				break;
			}
		}

		// Classic theme fallback: header/accent theme mods if set.
		if ( empty( $palette_map ) ) {
			$custom_accent = get_theme_mod( 'accent_color', '' );
			if ( empty( $custom_accent ) ) {
				$custom_accent = get_theme_mod( 'primary_color', '' );
			}
			$hex = sanitize_hex_color( (string) $custom_accent );
			if ( $hex ) {
				$detected['primary_color']   = $hex;
				$detected['primary_dark']    = self::adjust_brightness( $hex, -18 );
				$detected['button_bg']       = $hex;
				$detected['button_hover']    = self::adjust_brightness( $hex, -16 );
				$detected['highlight_color'] = self::adjust_brightness( $hex, 28 );
			}
		}

		return $detected;
	}

	/**
	 * Resolve effective colors based on mode and optional shortcode overrides.
	 *
	 * @param array<string, string> $overrides Optional overrides (mode, primary, button, button_text, highlight, radius).
	 * @param string                $context   'frontend' or 'admin'.
	 * @return array<string, mixed>
	 */
	public static function get_effective_colors( $overrides = array(), $context = 'frontend' ) {
		$settings = self::get_settings();
		$defaults = self::defaults();

		if ( 'admin' === $context && empty( $settings['apply_to_admin'] ) ) {
			return $defaults;
		}

		$mode = ! empty( $overrides['mode'] ) && in_array( $overrides['mode'], array( 'theme', 'custom' ), true )
			? $overrides['mode']
			: $settings['mode'];

		$colors = ( 'theme' === $mode ) ? self::detect_theme_colors() : $settings;
		$colors['border_radius'] = $settings['border_radius'];
		$colors['mode']          = $mode;

		// Optional shortcode attribute overrides.
		$map = array(
			'primary'     => 'primary_color',
			'button'      => 'button_bg',
			'button_text' => 'button_text',
			'highlight'   => 'highlight_color',
		);

		foreach ( $map as $att => $key ) {
			if ( ! empty( $overrides[ $att ] ) ) {
				$hex = sanitize_hex_color( $overrides[ $att ] );
				if ( $hex ) {
					$colors[ $key ] = $hex;
					if ( 'primary' === $att ) {
						$colors['primary_dark'] = self::adjust_brightness( $hex, -18 );
					}
					if ( 'button' === $att ) {
						$colors['button_hover'] = self::adjust_brightness( $hex, -16 );
					}
				}
			}
		}

		if ( ! empty( $overrides['radius'] ) && in_array( (string) absint( $overrides['radius'] ), array( '4', '8', '12', '16' ), true ) ) {
			$colors['border_radius'] = (string) absint( $overrides['radius'] );
		}

		return $colors;
	}

	/**
	 * Build inline CSS custom-property string for a container element.
	 *
	 * @param array<string, mixed> $colors Effective colors from get_effective_colors().
	 * @param string               $context 'frontend' or 'admin'.
	 * @return string
	 */
	public static function build_inline_style( $colors, $context = 'frontend' ) {
		$radius = absint( isset( $colors['border_radius'] ) ? $colors['border_radius'] : 12 );
		$vars   = array(
			'--oh-primary'       => $colors['primary_color'],
			'--oh-primary-dark'  => $colors['primary_dark'],
			'--oh-button-bg'     => $colors['button_bg'],
			'--oh-button-hover'  => $colors['button_hover'],
			'--oh-button-text'   => $colors['button_text'],
			'--oh-highlight'     => $colors['highlight_color'],
			'--oh-surface'       => $colors['surface_color'],
			'--oh-text'          => $colors['text_color'],
			'--oh-muted'         => $colors['muted_color'],
			'--oh-border'        => $colors['border_color'],
			'--oh-primary-soft'  => self::hex_to_rgba( $colors['primary_color'], 0.1 ),
			'--oh-button-soft'   => self::hex_to_rgba( $colors['button_bg'], 0.1 ),
			'--oh-highlight-bg'  => self::hex_to_rgba( $colors['highlight_color'], 0.2 ),
			'--oh-radius'        => $radius . 'px',
			'--oh-radius-sm'     => max( 4, $radius - 4 ) . 'px',
		);

		$parts = array();
		foreach ( $vars as $name => $val ) {
			$parts[] = $name . ':' . $val;
		}

		return implode( ';', $parts ) . ';';
	}

	/**
	 * Convert hex color to rgba() string for soft tint backgrounds.
	 *
	 * @param string $hex   Hex color.
	 * @param float  $alpha Alpha 0..1.
	 * @return string
	 */
	public static function hex_to_rgba( $hex, $alpha ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return 'rgba(15, 39, 71, ' . floatval( $alpha ) . ')';
		}

		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );

		return sprintf( 'rgba(%d, %d, %d, %.2f)', $r, $g, $b, max( 0, min( 1, (float) $alpha ) ) );
	}

	/**
	 * Lighten or darken a hex color by a percentage delta (-100..100).
	 *
	 * @param string $hex     Hex color.
	 * @param int    $percent Negative to darken, positive to lighten.
	 * @return string
	 */
	public static function adjust_brightness( $hex, $percent ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#0f2747';
		}

		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );

		$factor = 1 + ( (int) $percent / 100 );
		$r      = max( 0, min( 255, (int) round( $r * $factor ) ) );
		$g      = max( 0, min( 255, (int) round( $g * $factor ) ) );
		$b      = max( 0, min( 255, (int) round( $b * $factor ) ) );

		return sprintf( '#%02x%02x%02x', $r, $g, $b );
	}
}
