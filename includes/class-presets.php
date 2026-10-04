<?php
/**
 * Style presets.
 *
 * New menus start from a preset rather than from nothing, so the default
 * output looks finished on day one. Every value a preset sets is an ordinary
 * token the user can clear again to fall back to their theme.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Presets
 */
class SEOMAUME_Presets {

	/**
	 * All presets.
	 *
	 * @return array
	 */
	public static function all() {
		return apply_filters(
			'seomaume_presets',
			array(
				'modern'  => array(
					'label'       => __( 'Modern commerce', 'seomedseb-auto-mega-menu' ),
					'description' => __( 'A calm, airy storefront look. Soft edges, a quiet shadow, medium weight.', 'seomedseb-auto-mega-menu' ),
					'settings'    => self::modern(),
				),
				'minimal' => array(
					'label'       => __( 'Minimal', 'seomedseb-auto-mega-menu' ),
					'description' => __( 'Sharp edges, no shadow, a thin rule. For editorial pages.', 'seomedseb-auto-mega-menu' ),
					'settings'    => self::minimal(),
				),
				'webshop' => array(
					'label'       => __( 'Danish webshop', 'seomedseb-auto-mega-menu' ),
					'description' => __( 'A centred bar in capitals, a thin wide chevron and a full-width panel. The look most outdoor and fashion shops use.', 'seomedseb-auto-mega-menu' ),
					'settings'    => self::webshop(),
				),
				'bold'    => array(
					'label'       => __( 'Bold', 'seomedseb-auto-mega-menu' ),
					'description' => __( 'Heavy type and obvious hover surfaces.', 'seomedseb-auto-mega-menu' ),
					'settings'    => self::bold(),
				),
			)
		);
	}

	/**
	 * The default preset applied to a brand new menu.
	 *
	 * @return array
	 */
	public static function modern() {
		return array(
			'trigger'     => 'hover',
			'animation'   => 'fade-down',
			'duration'    => 200,
			'distance'    => 8,
			'easing'      => 'cubic-bezier(.16,1,.3,1)',
			'hoverDelay'  => 70,
			'closeDelay'  => 180,
			'underline'   => 'none',
			'caret'       => 'chevron',
			'imageHover'  => 'zoom',
			'barOverflow' => 'wrap',
			'mobile'      => array(
				'mode'      => 'drawer',
				'position'  => 'right',
				'nav'       => 'hybrid',
				'tap'       => 'expand',
				'animation' => 'slide',
				'duration'  => 260,
			),
			'hamburger'   => array( 'style' => 'squeeze', 'close' => 'plain', 'toggle' => 'bare' ),
			'style'       => array(

				// A contemporary storefront bar: quiet, roomy, one accent.
				'global'  => array(
					'lineHeight'  => 1.45,
					'color'       => '#16181d',
					'colorHover'  => '#000000',
					'accent'      => '#16181d',
					'surface'     => '#ffffff',
					'muted'       => '#6b7280',
					'borderColor' => 'rgba(22,24,29,.10)',
				),

				'bar'     => array(
					'background' => '#ffffff',
					'height'     => '72px',
					'maxWidth'   => '1440px',
					'paddingX'   => '24px',
					'gap'        => '2px',
					'align'      => 'flex-start',
					'alignItems' => 'center',
					'bleed'      => '1',
					'border'     => array( 'width' => 1, 'style' => 'solid', 'color' => 'rgba(22,24,29,.08)' ),
				),

				'top'     => array(
					'fontSize'        => '15px',
					'fontWeight'      => '500',
					'letterSpacing'   => '0px',
					'textTransform'   => 'none',
					'paddingX'        => '16px',
					'paddingY'        => '11px',
					'radius'          => '10px',
					'backgroundHover' => 'rgba(22,24,29,.05)',
					'caretSize'       => '8px',
					'caretStroke'     => '1.6px',
					'caretGap'        => '6px',
					'iconGap'         => '9px',
				),

				'panel'   => array(
					'width'         => 'auto',
					'background'    => '#ffffff',
					'padding'       => '40px',
					'radius'        => '0px',
					'offset'        => '0px',
					'columnGap'     => '40px',
					'rowGap'        => '40px',
					'innerMaxWidth' => '1440px',
					'maxHeight'     => '76vh',
					'border'        => '',
					'shadow'        => array( 'x' => 0, 'y' => 16, 'blur' => 40, 'spread' => -16, 'color' => 'rgba(16,24,40,.24)' ),
				),

				'heading' => array(
					'fontSize'      => '13px',
					'fontWeight'    => '600',
					'textTransform' => 'uppercase',
					'letterSpacing' => '0.06em',
					'color'         => '#6b7280',
					'marginBottom'  => '14px',
					'paddingBottom' => '0px',
					'borderBottom'  => '',
				),

				'link'    => array(
					'fontSize'        => '15px',
					'fontWeight'      => '400',
					'paddingY'        => '8px',
					'paddingX'        => '10px',
					'radius'          => '8px',
					'gap'             => '12px',
					'backgroundHover' => 'rgba(22,24,29,.045)',
				),

				'desc'    => array(
					'fontSize'   => '12px',
					'lineHeight' => 1.4,
				),

				'media'   => array(
					'linkImageWidth'  => '40px',
					'linkImageHeight' => '40px',
					'radius'          => '8px',
					'fit'             => 'cover',
					'scaleHover'      => 1.05,
				),

				'badge'   => array(
					'fontSize'   => '10px',
					'fontWeight' => '600',
					'paddingX'   => '7px',
					'paddingY'   => '3px',
					'radius'     => '999px',
				),

				'sub'     => array(
					'minWidth' => '260px',
					'padding'  => '8px',
					'radius'   => '14px',
					'border'   => '',
					'shadow'   => array( 'x' => 0, 'y' => 14, 'blur' => 36, 'spread' => -14, 'color' => 'rgba(16,24,40,.26)' ),
				),

				// The mobile drawer is a first-class surface, not a leftover.
				'drawer'  => array(
					'width'        => '100vw',
					'maxWidth'     => '100vw',
					'padding'      => '20px',
					'itemPaddingY' => '16px',
					'indent'       => '14px',
					'fontSize'     => '16px',
					'overlayColor' => 'rgba(16,24,40,.5)',
					'overlayBlur'  => '2px',
					'divider'      => array( 'width' => 1, 'style' => 'solid', 'color' => 'rgba(22,24,29,.08)' ),
				),

				'burger'  => array(
					'size'   => '22px',
					'weight' => '2px',
					'gap'    => '7px',
					'radius' => '2px',
					'padding'=> '10px',
				),

				'widget'  => array(
					'inputRadius'   => '10px',
					'inputPaddingY' => '12px',
					'cardRadius'    => '14px',
					'cardPadding'   => '20px',
				),
			),
		);
	}

	/**
	 * Centred, uppercase, full-width panels.
	 *
	 * @return array
	 */
	public static function webshop() {
		$s = self::modern();

		$s['caret']      = 'chevron-wide';
		$s['animation']  = 'fade-down';
		$s['underline']  = 'none';

		$s['style']['bar']['align']    = 'center';
		$s['style']['bar']['height']   = '76px';
		$s['style']['bar']['gap']      = '4px';
		$s['style']['bar']['maxWidth'] = '1400px';

		$s['style']['top']['fontSize']      = '17px';
		$s['style']['top']['fontWeight']    = '700';
		$s['style']['top']['textTransform'] = 'uppercase';
		$s['style']['top']['letterSpacing'] = '0.01em';
		$s['style']['top']['paddingX']      = '18px';
		$s['style']['top']['paddingY']      = '14px';
		$s['style']['top']['radius']        = '0px';
		$s['style']['top']['backgroundHover'] = 'transparent';
		$s['style']['top']['caretSize']     = '10px';
		$s['style']['top']['caretGap']      = '8px';
		$s['style']['top']['caretStroke']   = '2px';

		$s['style']['panel']['width']   = 'full';
		$s['style']['panel']['radius']  = '0px';
		$s['style']['panel']['padding'] = '40px';
		$s['style']['panel']['offset']  = '0px';
		$s['style']['panel']['innerMaxWidth'] = '1400px';
		$s['style']['panel']['shadow']  = array( 'x' => 0, 'y' => 14, 'blur' => 30, 'spread' => -8, 'color' => 'rgba(0,0,0,.14)' );

		$s['style']['heading']['fontWeight']    = '700';
		$s['style']['heading']['textTransform'] = 'uppercase';
		$s['style']['heading']['fontSize']      = '13px';
		$s['style']['heading']['letterSpacing'] = '0.04em';

		return $s;
	}

	/**
	 * Minimal preset.
	 *
	 * @return array
	 */
	public static function minimal() {
		$s = self::modern();

		$s['animation'] = 'fade';
		$s['underline'] = 'slide';
		$s['caret']     = 'none';

		$s['style']['top']['radius']          = '0px';
		$s['style']['top']['backgroundHover'] = 'transparent';
		$s['style']['panel']['radius']        = '0px';
		$s['style']['panel']['shadow']        = '';
		$s['style']['panel']['border']        = array( 'width' => 1, 'style' => 'solid', 'color' => 'rgba(0,0,0,.12)' );
		$s['style']['link']['radius']         = '0px';
		$s['style']['link']['backgroundHover'] = 'transparent';
		$s['style']['media']['radius']        = '0px';

		return $s;
	}

	/**
	 * Bold preset.
	 *
	 * @return array
	 */
	public static function bold() {
		$s = self::modern();

		$s['animation'] = 'slide-down';

		$s['style']['top']['fontSize']      = '16px';
		$s['style']['top']['fontWeight']    = '700';
		$s['style']['top']['textTransform'] = 'uppercase';
		$s['style']['top']['letterSpacing'] = '0.02em';
		$s['style']['heading']['fontWeight'] = '800';
		$s['style']['heading']['fontSize']   = '15px';
		$s['style']['link']['fontSize']      = '15px';

		return $s;
	}
}
