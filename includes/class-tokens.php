<?php
/**
 * The design token registry.
 *
 * This is the single source of truth for everything that can be styled.
 * PHP reads it to emit CSS custom properties; the builder reads the same
 * registry over REST to generate its controls. Adding a new customisable
 * property means adding one row here — nothing else.
 *
 * An empty value means "inherit from the theme": the variable is simply not
 * emitted, so the theme's own cascade wins.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Tokens
 */
class SEOMAUME_Tokens {

	/**
	 * Devices the tokens can be overridden per.
	 *
	 * @return array
	 */
	public static function devices( $settings = null ) {
		$bp = self::breakpoints( $settings );

		return array(
			'base'            => array(
				'label' => __( 'Desktop', 'seomedseb-auto-mega-menu' ),
				'query' => '',
				'icon'  => 'desktop',
			),
			'widescreen'      => array(
				'label' => __( 'Widescreen', 'seomedseb-auto-mega-menu' ),
				'query' => '(min-width:' . $bp['widescreen'] . 'px)',
				'icon'  => 'desktop',
			),
			'laptop'          => array(
				'label' => __( 'Laptop', 'seomedseb-auto-mega-menu' ),
				'query' => '(max-width:' . $bp['laptop'] . 'px)',
				'icon'  => 'laptop',
			),
			'tabletLandscape' => array(
				'label' => __( 'Tablet landscape', 'seomedseb-auto-mega-menu' ),
				'query' => '(max-width:' . $bp['tabletLandscape'] . 'px)',
				'icon'  => 'tablet',
			),
			'tablet'          => array(
				'label' => __( 'Tablet', 'seomedseb-auto-mega-menu' ),
				'query' => '(max-width:' . $bp['tablet'] . 'px)',
				'icon'  => 'tablet',
			),
			'mobileLandscape' => array(
				'label' => __( 'Mobile landscape', 'seomedseb-auto-mega-menu' ),
				'query' => '(max-width:' . $bp['mobileLandscape'] . 'px)',
				'icon'  => 'smartphone',
			),
			'mobile'          => array(
				'label' => __( 'Mobile', 'seomedseb-auto-mega-menu' ),
				'query' => '(max-width:' . $bp['mobile'] . 'px)',
				'icon'  => 'smartphone',
			),
		);
	}

	/**
	 * Breakpoint pixel values.
	 *
	 * Defaults mirror Elementor's and Breakdance's own breakpoints so a menu
	 * behaves the same as the rest of a page built in either builder. The
	 * user can override them per menu.
	 *
	 * @param array|null $settings Menu settings.
	 * @return array
	 */
	public static function breakpoints( $settings = null ) {
		$defaults = array(
			'widescreen'      => 2400,
			'laptop'          => 1366,
			'tabletLandscape' => 1200,
			'tablet'          => 1024,
			'mobileLandscape' => 880,
			'mobile'          => 767,
		);

		if ( is_array( $settings ) && ! empty( $settings['breakpoints'] ) ) {
			foreach ( $defaults as $key => $value ) {
				if ( ! empty( $settings['breakpoints'][ $key ] ) ) {
					$defaults[ $key ] = (int) $settings['breakpoints'][ $key ];
				}
			}
		}

		/**
		 * Filter the breakpoint map.
		 *
		 * @param array $defaults Breakpoints.
		 */
		return apply_filters( 'seomaume_breakpoints', $defaults );
	}

	/**
	 * Caret / arrow indicator styles available per menu and per item.
	 *
	 * @return array
	 */
	public static function carets() {
		return array(
			'none'         => __( 'None', 'seomedseb-auto-mega-menu' ),
			'chevron'      => __( 'Chevron (thin)', 'seomedseb-auto-mega-menu' ),
			'chevron-wide' => __( 'Chevron, wide (shop style)', 'seomedseb-auto-mega-menu' ),
			'caret'        => __( 'Triangle (filled)', 'seomedseb-auto-mega-menu' ),
			'arrow'        => __( 'Arrow', 'seomedseb-auto-mega-menu' ),
			'plus'         => __( 'Plus / minus', 'seomedseb-auto-mega-menu' ),
			'circle'       => __( 'Chevron in a circle', 'seomedseb-auto-mega-menu' ),
			'circle-solid' => __( 'Chevron in a filled circle', 'seomedseb-auto-mega-menu' ),
			'custom'       => __( 'Custom SVG icon', 'seomedseb-auto-mega-menu' ),
		);
	}

	/**
	 * Token groups.
	 *
	 * Token schema:
	 *   var        CSS custom property name.
	 *   type       color | size | number | font | text | select | shadow | border | toggle.
	 *   unit       Appended when the value is numeric.
	 *   units      Allowed units for size fields (first is default).
	 *   label      UI label.
	 *   options    For select.
	 *   help       UI hint.
	 *
	 * @return array
	 */
	public static function groups() {
		$groups = array(

			/* ------------------------------------- Global typography & colour */
			'global' => array(
				'label'  => __( 'Global type and colours', 'seomedseb-auto-mega-menu' ),
				'help'   => __( 'Set it once here and it applies to the whole menu. The sections below inherit from this, so you only need to touch them where something should differ.', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'fontFamily'    => array( 'var' => '--mmf-font', 'type' => 'font', 'label' => __( 'Typeface (whole menu)', 'seomedseb-auto-mega-menu' ) ),
					'fontSize'      => array( 'var' => '--mmf-fs', 'type' => 'size', 'units' => array( 'px', 'rem', 'em' ), 'label' => __( 'Base size', 'seomedseb-auto-mega-menu' ) ),
					'fontWeight'    => array(
						'var'     => '--mmf-fw',
						'type'    => 'select',
						'label'   => __( 'Weight', 'seomedseb-auto-mega-menu' ),
						'options' => array( '300' => 'Light 300', '400' => 'Regular 400', '500' => 'Medium 500', '600' => 'SemiBold 600', '700' => 'Bold 700', '800' => 'ExtraBold 800' ),
					),
					'lineHeight'    => array( 'var' => '--mmf-lh', 'type' => 'number', 'label' => __( 'Line height', 'seomedseb-auto-mega-menu' ), 'step' => 0.05 ),
					'letterSpacing' => array( 'var' => '--mmf-ls', 'type' => 'size', 'units' => array( 'px', 'em' ), 'label' => __( 'Letter spacing', 'seomedseb-auto-mega-menu' ) ),
					'textTransform' => array(
						'var'     => '--mmf-tt',
						'type'    => 'select',
						'label'   => __( 'Letter case', 'seomedseb-auto-mega-menu' ),
						'options' => array( 'none' => __( 'As written', 'seomedseb-auto-mega-menu' ), 'uppercase' => 'UPPERCASE', 'lowercase' => 'lowercase', 'capitalize' => 'Capitalize' ),
					),
					'color'         => array( 'var' => '--mmf-color', 'type' => 'color', 'label' => __( 'Text colour (whole menu)', 'seomedseb-auto-mega-menu' ) ),
					'colorHover'    => array( 'var' => '--mmf-color-hover', 'type' => 'color', 'label' => __( 'Text colour on hover', 'seomedseb-auto-mega-menu' ) ),
					'accent'        => array( 'var' => '--mmf-accent', 'type' => 'color', 'label' => __( 'Accent colour', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Used for underlines, buttons, badges and active items when they have no colour of their own.', 'seomedseb-auto-mega-menu' ) ),
					'surface'       => array( 'var' => '--mmf-surface', 'type' => 'color', 'label' => __( 'Surface colour', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Background for panels and dropdowns when they have none of their own.', 'seomedseb-auto-mega-menu' ) ),
					'muted'         => array( 'var' => '--mmf-muted', 'type' => 'color', 'label' => __( 'Muted text', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Descriptions, counts and captions.', 'seomedseb-auto-mega-menu' ) ),
					'borderColor'   => array( 'var' => '--mmf-border-color', 'type' => 'color', 'label' => __( 'Rule colour', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ------------------------------------------------------ Top bar */
			'bar' => array(
				'label'  => __( 'Top-bar / header', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'background'   => array( 'var' => '--mmf-bar-bg', 'type' => 'color', 'label' => __( 'Background', 'seomedseb-auto-mega-menu' ) ),
					'backgroundHover' => array( 'var' => '--mmf-bar-bg-hover', 'type' => 'color', 'label' => __( 'Background on hover', 'seomedseb-auto-mega-menu' ) ),
					'color'        => array( 'var' => '--mmf-bar-c', 'type' => 'color', 'label' => __( 'Text colour (inherited by items)', 'seomedseb-auto-mega-menu' ) ),
					'height'       => array( 'var' => '--mmf-bar-h', 'type' => 'size', 'units' => array( 'px', 'rem', 'vh' ), 'label' => __( 'Height', 'seomedseb-auto-mega-menu' ) ),
					'maxWidth'     => array( 'var' => '--mmf-bar-max', 'type' => 'size', 'units' => array( 'px', '%', 'vw', 'none' ), 'label' => __( 'Max width', 'seomedseb-auto-mega-menu' ) ),
					'paddingX'     => array( 'var' => '--mmf-bar-px', 'type' => 'size', 'label' => __( 'Padding, horizontal', 'seomedseb-auto-mega-menu' ) ),
					'paddingY'     => array( 'var' => '--mmf-bar-py', 'type' => 'size', 'label' => __( 'Padding, vertical', 'seomedseb-auto-mega-menu' ) ),
					'gap'          => array( 'var' => '--mmf-bar-gap', 'type' => 'size', 'label' => __( 'Space between items', 'seomedseb-auto-mega-menu' ) ),
					'minHeight'    => array( 'var' => '--mmf-bar-minh', 'type' => 'size', 'units' => array( 'px', 'rem', 'vh' ), 'label' => __( 'Min height', 'seomedseb-auto-mega-menu' ) ),
					'fade'         => array( 'var' => '--mmf-bar-fade', 'type' => 'number', 'label' => __( 'Fade at the edge when scrolling', 'seomedseb-auto-mega-menu' ), 'step' => 0.1, 'max' => 1 ),
					'bleed'        => array(
						'var'     => '--mmf-bar-bleed',
						'type'    => 'select',
						'label'   => __( 'Container', 'seomedseb-auto-mega-menu' ),
						'help'    => __( 'Full screen width lets the background reach the edge while the items stay in the container.', 'seomedseb-auto-mega-menu' ),
						'options' => array( '0' => __( 'Follows the container', 'seomedseb-auto-mega-menu' ), '1' => __( 'Background at full screen width', 'seomedseb-auto-mega-menu' ) ),
					),
					'alignItems'   => array(
						'var'     => '--mmf-bar-valign',
						'type'    => 'select',
						'label'   => __( 'Vertical alignment', 'seomedseb-auto-mega-menu' ),
						'options' => array(
							'center'     => __( 'Middle', 'seomedseb-auto-mega-menu' ),
							'flex-start' => __( 'Top', 'seomedseb-auto-mega-menu' ),
							'flex-end'   => __( 'Bottom', 'seomedseb-auto-mega-menu' ),
							'stretch'    => __( 'Fill the height', 'seomedseb-auto-mega-menu' ),
						),
					),
					'align'        => array(
						'var'     => '--mmf-bar-align',
						'type'    => 'select',
						'label'   => __( 'Horizontal alignment', 'seomedseb-auto-mega-menu' ),
						'options' => array(
							'flex-start'    => __( 'Left', 'seomedseb-auto-mega-menu' ),
							'center'        => __( 'Middle', 'seomedseb-auto-mega-menu' ),
							'flex-end'      => __( 'Right', 'seomedseb-auto-mega-menu' ),
							'space-between' => __( 'Space between', 'seomedseb-auto-mega-menu' ),
							'space-around'  => __( 'Space around', 'seomedseb-auto-mega-menu' ),
						),
					),
					'border'       => array( 'var' => '--mmf-bar-border', 'type' => 'border', 'label' => __( 'Border', 'seomedseb-auto-mega-menu' ) ),
					'borderRadius' => array( 'var' => '--mmf-bar-radius', 'type' => 'size', 'label' => __( 'Corner radius', 'seomedseb-auto-mega-menu' ) ),
					'shadow'       => array( 'var' => '--mmf-bar-shadow', 'type' => 'shadow', 'label' => __( 'Shadow', 'seomedseb-auto-mega-menu' ) ),
					'zIndex'       => array( 'var' => '--mmf-z-bar', 'type' => 'number', 'label' => __( 'Stacking (z-index)', 'seomedseb-auto-mega-menu' ), 'max' => 999999, 'help' => __( 'Raise it if something else in the theme sits over the bar.', 'seomedseb-auto-mega-menu' ) ),
					'blur'         => array( 'var' => '--mmf-bar-blur', 'type' => 'size', 'label' => __( 'Background blur', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Frosted glass. Needs a semi-transparent background.', 'seomedseb-auto-mega-menu' ) ),
					'separator'    => array( 'var' => '--mmf-bar-sep', 'type' => 'border', 'label' => __( 'Rule between items', 'seomedseb-auto-mega-menu' ) ),
					'separatorHeight' => array( 'var' => '--mmf-bar-sep-h', 'type' => 'size', 'units' => array( '%', 'px' ), 'label' => __( 'Rule height', 'seomedseb-auto-mega-menu' ) ),
					'stickyHeight' => array( 'var' => '--mmf-bar-h-sticky', 'type' => 'size', 'label' => __( 'Height when stuck', 'seomedseb-auto-mega-menu' ), 'help' => __( 'The bar can shrink as the page scrolls.', 'seomedseb-auto-mega-menu' ) ),
					'stickyBg'     => array( 'var' => '--mmf-bar-bg-sticky', 'type' => 'color', 'label' => __( 'Background when stuck', 'seomedseb-auto-mega-menu' ) ),
					'stickyShadow' => array( 'var' => '--mmf-bar-shadow-sticky', 'type' => 'shadow', 'label' => __( 'Shadow when stuck', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ------------------------------------------- Top level links */
			'top' => array(
				'label'  => __( 'Main categories (top level)', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'fontFamily'    => array( 'var' => '--mmf-top-ff', 'type' => 'font', 'label' => __( 'Typeface', 'seomedseb-auto-mega-menu' ) ),
					'fontSize'      => array( 'var' => '--mmf-top-fs', 'type' => 'size', 'units' => array( 'px', 'rem', 'em', 'clamp' ), 'label' => __( 'Font size', 'seomedseb-auto-mega-menu' ) ),
					'fontWeight'    => array(
						'var'     => '--mmf-top-fw',
						'type'    => 'select',
						'label'   => __( 'Weight', 'seomedseb-auto-mega-menu' ),
						'options' => array( '100' => 'Thin 100', '200' => 'ExtraLight 200', '300' => 'Light 300', '400' => 'Regular 400', '500' => 'Medium 500', '600' => 'SemiBold 600', '700' => 'Bold 700', '800' => 'ExtraBold 800', '900' => 'Black 900' ),
					),
					'fontStyle'     => array(
						'var'     => '--mmf-top-fst',
						'type'    => 'select',
						'label'   => __( 'Style', 'seomedseb-auto-mega-menu' ),
						'options' => array( 'normal' => __( 'Normal', 'seomedseb-auto-mega-menu' ), 'italic' => __( 'Italic', 'seomedseb-auto-mega-menu' ) ),
					),
					'lineHeight'    => array( 'var' => '--mmf-top-lh', 'type' => 'number', 'label' => __( 'Line height', 'seomedseb-auto-mega-menu' ), 'step' => 0.05 ),
					'letterSpacing' => array( 'var' => '--mmf-top-ls', 'type' => 'size', 'units' => array( 'px', 'em' ), 'label' => __( 'Letter spacing', 'seomedseb-auto-mega-menu' ) ),
					'textAlign'     => array(
						'var'     => '--mmf-top-ta',
						'type'    => 'select',
						'label'   => __( 'Text alignment', 'seomedseb-auto-mega-menu' ),
						'options' => array( 'left' => __( 'Left', 'seomedseb-auto-mega-menu' ), 'center' => __( 'Middle', 'seomedseb-auto-mega-menu' ), 'right' => __( 'Right', 'seomedseb-auto-mega-menu' ) ),
					),
					'justify'       => array(
						'var'     => '--mmf-top-justify',
						'type'    => 'select',
						'label'   => __( 'Content of the item', 'seomedseb-auto-mega-menu' ),
						'help'    => __( 'Where the icon, text and arrow sit inside the button.', 'seomedseb-auto-mega-menu' ),
						'options' => array(
							'flex-start'    => __( 'Left', 'seomedseb-auto-mega-menu' ),
							'center'        => __( 'Middle', 'seomedseb-auto-mega-menu' ),
							'flex-end'      => __( 'Right', 'seomedseb-auto-mega-menu' ),
							'space-between' => __( 'Space between', 'seomedseb-auto-mega-menu' ),
						),
					),
					'minWidth'      => array( 'var' => '--mmf-top-minw', 'type' => 'size', 'label' => __( 'Min width per item', 'seomedseb-auto-mega-menu' ) ),
					'textTransform' => array(
						'var'     => '--mmf-top-tt',
						'type'    => 'select',
						'label'   => __( 'Letter case', 'seomedseb-auto-mega-menu' ),
						'options' => array( 'none' => __( 'As written', 'seomedseb-auto-mega-menu' ), 'uppercase' => 'UPPERCASE', 'lowercase' => 'lowercase', 'capitalize' => 'Capitalize' ),
					),
					'color'         => array( 'var' => '--mmf-top-c', 'type' => 'color', 'label' => __( 'Text colour', 'seomedseb-auto-mega-menu' ) ),
					'colorHover'    => array( 'var' => '--mmf-top-ch', 'type' => 'color', 'label' => __( 'Text colour on hover', 'seomedseb-auto-mega-menu' ) ),
					'colorActive'   => array( 'var' => '--mmf-top-ca', 'type' => 'color', 'label' => __( 'Text colour on the current page', 'seomedseb-auto-mega-menu' ) ),
					'background'    => array( 'var' => '--mmf-top-bg', 'type' => 'color', 'label' => __( 'Background', 'seomedseb-auto-mega-menu' ) ),
					'backgroundHover' => array( 'var' => '--mmf-top-bgh', 'type' => 'color', 'label' => __( 'Background on hover', 'seomedseb-auto-mega-menu' ) ),
					'backgroundActive' => array( 'var' => '--mmf-top-bga', 'type' => 'color', 'label' => __( 'Background when active', 'seomedseb-auto-mega-menu' ) ),
					'paddingX'      => array( 'var' => '--mmf-top-px', 'type' => 'size', 'label' => __( 'Padding, horizontal', 'seomedseb-auto-mega-menu' ) ),
					'paddingY'      => array( 'var' => '--mmf-top-py', 'type' => 'size', 'label' => __( 'Padding, vertical', 'seomedseb-auto-mega-menu' ) ),
					'radius'        => array( 'var' => '--mmf-top-radius', 'type' => 'size', 'label' => __( 'Corner radius', 'seomedseb-auto-mega-menu' ) ),
					'border'        => array( 'var' => '--mmf-top-border', 'type' => 'border', 'label' => __( 'Border', 'seomedseb-auto-mega-menu' ) ),
					'borderHover'   => array( 'var' => '--mmf-top-border-h', 'type' => 'border', 'label' => __( 'Border on hover', 'seomedseb-auto-mega-menu' ) ),
					'iconGap'       => array( 'var' => '--mmf-top-icon-gap', 'type' => 'size', 'label' => __( 'Space to the icon or image', 'seomedseb-auto-mega-menu' ) ),
					'caretSize'     => array( 'var' => '--mmf-caret-size', 'type' => 'size', 'label' => __( 'Arrow size', 'seomedseb-auto-mega-menu' ) ),
					'caretColor'    => array( 'var' => '--mmf-caret-c', 'type' => 'color', 'label' => __( 'Arrow colour', 'seomedseb-auto-mega-menu' ) ),
					'caretColorHover' => array( 'var' => '--mmf-caret-ch', 'type' => 'color', 'label' => __( 'Arrow colour on hover', 'seomedseb-auto-mega-menu' ) ),
					'focusColor'    => array( 'var' => '--mmf-focus-color', 'type' => 'color', 'label' => __( 'Keyboard focus colour', 'seomedseb-auto-mega-menu' ), 'help' => __( 'The ring around an item when moving through the menu with the keyboard.', 'seomedseb-auto-mega-menu' ) ),
					'focusWidth'    => array( 'var' => '--mmf-focus-width', 'type' => 'size', 'label' => __( 'Keyboard focus thickness', 'seomedseb-auto-mega-menu' ) ),
					'caretStroke'   => array( 'var' => '--mmf-caret-stroke', 'type' => 'size', 'label' => __( 'Arrow thickness', 'seomedseb-auto-mega-menu' ) ),
					'caretGap'      => array( 'var' => '--mmf-caret-gap', 'type' => 'size', 'label' => __( 'Space to the arrow', 'seomedseb-auto-mega-menu' ) ),
					'caretBg'       => array( 'var' => '--mmf-caret-bg', 'type' => 'color', 'label' => __( 'Arrow circle background', 'seomedseb-auto-mega-menu' ) ),
					'caretBgHover'  => array( 'var' => '--mmf-caret-bgh', 'type' => 'color', 'label' => __( 'Arrow circle on hover', 'seomedseb-auto-mega-menu' ) ),
					'underlineColor'=> array( 'var' => '--mmf-top-ul-c', 'type' => 'color', 'label' => __( 'Underline colour', 'seomedseb-auto-mega-menu' ) ),
					'underlineSize' => array( 'var' => '--mmf-top-ul-h', 'type' => 'size', 'label' => __( 'Underline thickness', 'seomedseb-auto-mega-menu' ) ),
					'underlineOffset' => array( 'var' => '--mmf-top-ul-b', 'type' => 'size', 'label' => __( 'Underline offset', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* -------------------------------------------------- Mega panel */
			'panel' => array(
				'label'  => __( 'Mega panel', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'background'   => array( 'var' => '--mmf-panel-bg', 'type' => 'color', 'label' => __( 'Background', 'seomedseb-auto-mega-menu' ) ),
					'backgroundImage' => array( 'var' => '--mmf-panel-bgimg', 'type' => 'image', 'label' => __( 'Background image or watermark', 'seomedseb-auto-mega-menu' ) ),
					'bgSize'       => array(
						'var'     => '--mmf-panel-bgsize',
						'type'    => 'select',
						'label'   => __( 'Background size', 'seomedseb-auto-mega-menu' ),
						'options' => array( 'cover' => 'Cover', 'contain' => 'Contain', 'auto' => 'Auto', '50%' => '50%', '30%' => '30%' ),
					),
					'bgPosition'   => array(
						'var'     => '--mmf-panel-bgpos',
						'type'    => 'select',
						'label'   => __( 'Background position', 'seomedseb-auto-mega-menu' ),
						'options' => array(
							'center'       => __( 'Middle', 'seomedseb-auto-mega-menu' ),
							'right bottom' => __( 'Bottom right', 'seomedseb-auto-mega-menu' ),
							'right center' => __( 'Right', 'seomedseb-auto-mega-menu' ),
							'left bottom'  => __( 'Bottom left', 'seomedseb-auto-mega-menu' ),
							'right top'    => __( 'Top right', 'seomedseb-auto-mega-menu' ),
						),
					),
					'bgRepeat'     => array(
						'var'     => '--mmf-panel-bgrepeat',
						'type'    => 'select',
						'label'   => __( 'Background repeat', 'seomedseb-auto-mega-menu' ),
						'options' => array( 'no-repeat' => __( 'None', 'seomedseb-auto-mega-menu' ), 'repeat' => __( 'Tiled', 'seomedseb-auto-mega-menu' ) ),
					),
					'bgOpacity'    => array( 'var' => '--mmf-panel-bgop', 'type' => 'number', 'label' => __( 'Watermark: opacity', 'seomedseb-auto-mega-menu' ), 'step' => 0.05, 'max' => 1, 'help' => __( 'A low value leaves a quiet watermark behind the content.', 'seomedseb-auto-mega-menu' ) ),
					'color'        => array( 'var' => '--mmf-panel-c', 'type' => 'color', 'label' => __( 'Text colour', 'seomedseb-auto-mega-menu' ) ),
					'customWidth'  => array( 'var' => '--mmf-panel-w', 'type' => 'size', 'units' => array( 'px', '%', 'vw' ), 'label' => __( 'Custom width', 'seomedseb-auto-mega-menu' ) ),
					'minHeight'    => array( 'var' => '--mmf-panel-minh', 'type' => 'size', 'label' => __( 'Min height', 'seomedseb-auto-mega-menu' ) ),
					'maxHeight'    => array( 'var' => '--mmf-panel-maxh', 'type' => 'size', 'units' => array( 'px', 'vh', 'none' ), 'label' => __( 'Max height (scrolls)', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Empty means as tall as there is room for. The panel never runs past the screen whatever is set here: this is a ceiling, not a fixed height.', 'seomedseb-auto-mega-menu' ) ),
					'gapBottom'    => array( 'var' => '--mmf-panel-gap-bottom', 'type' => 'size', 'units' => array( 'px' ), 'label' => __( 'Space below the panel', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Space between the foot of the panel and the edge of the screen. Empty means 24px.', 'seomedseb-auto-mega-menu' ) ),
					'scrollThumb'  => array( 'var' => '--mmf-scroll-thumb', 'type' => 'color', 'label' => __( 'Scrollbar colour', 'seomedseb-auto-mega-menu' ) ),
					'scrollWidth'  => array( 'var' => '--mmf-scroll-width', 'type' => 'size', 'label' => __( 'Scrollbar width', 'seomedseb-auto-mega-menu' ) ),
					'scrollFade'   => array( 'var' => '--mmf-scroll-fade', 'type' => 'size', 'label' => __( 'Fade height when scrolling', 'seomedseb-auto-mega-menu' ), 'help' => __( 'The soft edge showing there is more below. Set to 0 to turn it off.', 'seomedseb-auto-mega-menu' ) ),
					'emptyThumb'   => array( 'var' => '--mmf-list-media-empty', 'type' => 'color', 'label' => __( 'Placeholder where an image is missing', 'seomedseb-auto-mega-menu' ), 'help' => __( 'The space is always kept so the text lines up. Give it a colour if empty slots should be visible.', 'seomedseb-auto-mega-menu' ) ),
					'padding'      => array( 'var' => '--mmf-panel-p', 'type' => 'size', 'label' => __( 'Padding', 'seomedseb-auto-mega-menu' ) ),
					'radius'       => array( 'var' => '--mmf-panel-radius', 'type' => 'size', 'label' => __( 'Corner radius', 'seomedseb-auto-mega-menu' ) ),
					'border'       => array( 'var' => '--mmf-panel-border', 'type' => 'border', 'label' => __( 'Border', 'seomedseb-auto-mega-menu' ) ),
					'shadow'       => array( 'var' => '--mmf-panel-shadow', 'type' => 'shadow', 'label' => __( 'Shadow', 'seomedseb-auto-mega-menu' ) ),
					'offset'       => array( 'var' => '--mmf-panel-offset', 'type' => 'size', 'label' => __( 'Distance from the bar', 'seomedseb-auto-mega-menu' ) ),
					'zIndex'       => array( 'var' => '--mmf-z-panel', 'type' => 'number', 'label' => __( 'Stacking (z-index)', 'seomedseb-auto-mega-menu' ), 'max' => 999999, 'help' => __( 'Raise it if a slider, chat bubble or pinned element sits over the panel.', 'seomedseb-auto-mega-menu' ) ),
					'columns'      => array( 'var' => '--mmf-panel-cols', 'type' => 'number', 'label' => __( 'Columns (long column style)', 'seomedseb-auto-mega-menu' ), 'max' => 8 ),
					'textAlign'    => array(
						'var'     => '--mmf-panel-ta',
						'type'    => 'select',
						'label'   => __( 'Alignment of all content', 'seomedseb-auto-mega-menu' ),
						'options' => array( 'left' => __( 'Left', 'seomedseb-auto-mega-menu' ), 'center' => __( 'Middle', 'seomedseb-auto-mega-menu' ), 'right' => __( 'Right', 'seomedseb-auto-mega-menu' ) ),
					),
					'colMin'       => array( 'var' => '--mmf-col-min', 'type' => 'size', 'units' => array( 'px', 'rem' ), 'label' => __( 'Minimum column width', 'seomedseb-auto-mega-menu' ), 'help' => __( 'The panel fits the number of columns to the space itself. This is the narrowest a column may get before one moves down instead.', 'seomedseb-auto-mega-menu' ) ),
					'columnGap'    => array( 'var' => '--mmf-col-gap', 'type' => 'size', 'label' => __( 'Column spacing', 'seomedseb-auto-mega-menu' ) ),
					'rowGap'       => array( 'var' => '--mmf-row-gap', 'type' => 'size', 'label' => __( 'Row spacing', 'seomedseb-auto-mega-menu' ) ),
					'rowGapEmpty'  => array( 'var' => '--mmf-row-gap-empty', 'type' => 'size', 'label' => __( 'Spacing after an empty category', 'seomedseb-auto-mega-menu' ), 'help' => __( 'A heading with nothing under it does not need the room a full column does.', 'seomedseb-auto-mega-menu' ) ),
					'divider'      => array( 'var' => '--mmf-col-divider', 'type' => 'border', 'label' => __( 'Divider between columns', 'seomedseb-auto-mega-menu' ) ),
					'dividerPad'   => array( 'var' => '--mmf-col-divider-pad', 'type' => 'size', 'label' => __( 'Space around the divider', 'seomedseb-auto-mega-menu' ) ),
					'innerMaxWidth'=> array( 'var' => '--mmf-panel-inner-max', 'type' => 'size', 'units' => array( 'px', '%', 'vw' ), 'label' => __( 'Max width of the content', 'seomedseb-auto-mega-menu' ), 'help' => __( 'At full width: how wide the content itself may become.', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ---------------------------------------------------- Headings */
			'heading' => array(
				'label'  => __( 'Headings in the panel', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'fontFamily'    => array( 'var' => '--mmf-h-ff', 'type' => 'font', 'label' => __( 'Typeface', 'seomedseb-auto-mega-menu' ) ),
					'imageSize'     => array( 'var' => '--mmf-h-img-w', 'type' => 'size', 'units' => array( 'px' ), 'label' => __( 'Heading image: size beside the text', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Empty matches the category thumbnails.', 'seomedseb-auto-mega-menu' ) ),
					'imageRatio'    => array(
						'var'     => '--mmf-h-img-ratio',
						'type'    => 'select',
						'label'   => __( 'Heading image: shape above the text', 'seomedseb-auto-mega-menu' ),
						'options' => array( '16 / 9' => __( 'Wide (16:9)', 'seomedseb-auto-mega-menu' ), '3 / 2' => __( 'Landscape (3:2)', 'seomedseb-auto-mega-menu' ), '4 / 3' => __( 'Landscape (4:3)', 'seomedseb-auto-mega-menu' ), '1 / 1' => __( 'Square (1:1)', 'seomedseb-auto-mega-menu' ) ),
					),
					'fontSize'      => array( 'var' => '--mmf-h-fs', 'type' => 'size', 'units' => array( 'px', 'rem', 'em' ), 'label' => __( 'Font size', 'seomedseb-auto-mega-menu' ) ),
					'fontWeight'    => array( 'var' => '--mmf-h-fw', 'type' => 'select', 'label' => __( 'Weight', 'seomedseb-auto-mega-menu' ), 'options' => array( '300' => '300', '400' => '400', '500' => '500', '600' => '600', '700' => '700', '800' => '800', '900' => '900' ) ),
					'color'         => array( 'var' => '--mmf-h-c', 'type' => 'color', 'label' => __( 'Colour', 'seomedseb-auto-mega-menu' ) ),
					'colorHover'    => array( 'var' => '--mmf-h-ch', 'type' => 'color', 'label' => __( 'Colour on hover', 'seomedseb-auto-mega-menu' ) ),
					'textTransform' => array( 'var' => '--mmf-h-tt', 'type' => 'select', 'label' => __( 'Case', 'seomedseb-auto-mega-menu' ), 'options' => array( 'none' => __( 'As written', 'seomedseb-auto-mega-menu' ), 'uppercase' => 'UPPERCASE', 'capitalize' => 'Capitalize' ) ),
					'letterSpacing' => array( 'var' => '--mmf-h-ls', 'type' => 'size', 'units' => array( 'px', 'em' ), 'label' => __( 'Letter spacing', 'seomedseb-auto-mega-menu' ) ),
					'textAlign'     => array(
						'var'     => '--mmf-h-ta',
						'type'    => 'select',
						'label'   => __( 'Text alignment', 'seomedseb-auto-mega-menu' ),
						'options' => array( 'left' => __( 'Left', 'seomedseb-auto-mega-menu' ), 'center' => __( 'Middle', 'seomedseb-auto-mega-menu' ), 'right' => __( 'Right', 'seomedseb-auto-mega-menu' ) ),
					),
					'marginBottom'  => array( 'var' => '--mmf-h-mb', 'type' => 'size', 'label' => __( 'Space below', 'seomedseb-auto-mega-menu' ) ),
					'borderBottom'  => array( 'var' => '--mmf-h-border', 'type' => 'border', 'label' => __( 'Rule under the heading', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Empty means no rule. Set a thickness and colour to show one.', 'seomedseb-auto-mega-menu' ) ),
					'ruleWidth'     => array(
						'var'     => '--mmf-h-rule-width',
						'type'    => 'select',
						'label'   => __( 'Rule width', 'seomedseb-auto-mega-menu' ),
						'options' => array(
							'auto'        => __( 'The whole column', 'seomedseb-auto-mega-menu' ),
							'fit-content' => __( 'Only as wide as the text', 'seomedseb-auto-mega-menu' ),
						),
					),
					'paddingBottom' => array( 'var' => '--mmf-h-pb', 'type' => 'size', 'label' => __( 'Space above the rule', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* --------------------------- Non-clickable section headings */
			'section' => array(
				'label'  => __( 'Section headings (not clickable)', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'fontFamily'    => array( 'var' => '--mmf-sec-ff', 'type' => 'font', 'label' => __( 'Typeface', 'seomedseb-auto-mega-menu' ) ),
					'fontSize'      => array( 'var' => '--mmf-sec-fs', 'type' => 'size', 'units' => array( 'px', 'rem', 'em' ), 'label' => __( 'Font size', 'seomedseb-auto-mega-menu' ) ),
					'fontWeight'    => array( 'var' => '--mmf-sec-fw', 'type' => 'select', 'label' => __( 'Weight', 'seomedseb-auto-mega-menu' ), 'options' => array( '400' => '400', '500' => '500', '600' => '600', '700' => '700', '800' => '800' ) ),
					'color'         => array( 'var' => '--mmf-sec-c', 'type' => 'color', 'label' => __( 'Colour', 'seomedseb-auto-mega-menu' ) ),
					'textTransform' => array( 'var' => '--mmf-sec-tt', 'type' => 'select', 'label' => __( 'Case', 'seomedseb-auto-mega-menu' ), 'options' => array( 'none' => __( 'As written', 'seomedseb-auto-mega-menu' ), 'uppercase' => 'UPPERCASE', 'capitalize' => 'Capitalize' ) ),
					'letterSpacing' => array( 'var' => '--mmf-sec-ls', 'type' => 'size', 'units' => array( 'px', 'em' ), 'label' => __( 'Letter spacing', 'seomedseb-auto-mega-menu' ) ),
					'textAlign'     => array(
						'var'     => '--mmf-sec-ta',
						'type'    => 'select',
						'label'   => __( 'Text alignment', 'seomedseb-auto-mega-menu' ),
						'options' => array( 'left' => __( 'Left', 'seomedseb-auto-mega-menu' ), 'center' => __( 'Middle', 'seomedseb-auto-mega-menu' ), 'right' => __( 'Right', 'seomedseb-auto-mega-menu' ) ),
					),
					'marginTop'     => array( 'var' => '--mmf-sec-mt', 'type' => 'size', 'label' => __( 'Space above', 'seomedseb-auto-mega-menu' ) ),
					'marginBottom'  => array( 'var' => '--mmf-sec-mb', 'type' => 'size', 'label' => __( 'Space below', 'seomedseb-auto-mega-menu' ) ),
					'borderBottom'  => array( 'var' => '--mmf-sec-border', 'type' => 'border', 'label' => __( 'Rule below', 'seomedseb-auto-mega-menu' ) ),
					'paddingBottom' => array( 'var' => '--mmf-sec-pb', 'type' => 'size', 'label' => __( 'Space above the rule', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ------------------------------------------------- Panel links */
			'link' => array(
				'label'  => __( 'Links in the panel (subcategories)', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'fontFamily'    => array( 'var' => '--mmf-l-ff', 'type' => 'font', 'label' => __( 'Typeface', 'seomedseb-auto-mega-menu' ) ),
					'fontSize'      => array( 'var' => '--mmf-l-fs', 'type' => 'size', 'units' => array( 'px', 'rem', 'em' ), 'label' => __( 'Font size', 'seomedseb-auto-mega-menu' ) ),
					'fontWeight'    => array( 'var' => '--mmf-l-fw', 'type' => 'select', 'label' => __( 'Weight', 'seomedseb-auto-mega-menu' ), 'options' => array( '300' => '300', '400' => '400', '500' => '500', '600' => '600', '700' => '700' ) ),
					'lineHeight'    => array( 'var' => '--mmf-l-lh', 'type' => 'number', 'label' => __( 'Line height', 'seomedseb-auto-mega-menu' ), 'step' => 0.05 ),
					'letterSpacing' => array( 'var' => '--mmf-l-ls', 'type' => 'size', 'units' => array( 'px', 'em' ), 'label' => __( 'Letter spacing', 'seomedseb-auto-mega-menu' ) ),
					'textTransform' => array( 'var' => '--mmf-l-tt', 'type' => 'select', 'label' => __( 'Case', 'seomedseb-auto-mega-menu' ), 'options' => array( 'none' => __( 'As written', 'seomedseb-auto-mega-menu' ), 'uppercase' => 'UPPERCASE', 'capitalize' => 'Capitalize' ) ),
					'color'         => array( 'var' => '--mmf-l-c', 'type' => 'color', 'label' => __( 'Colour', 'seomedseb-auto-mega-menu' ) ),
					'colorHover'    => array( 'var' => '--mmf-l-ch', 'type' => 'color', 'label' => __( 'Colour on hover', 'seomedseb-auto-mega-menu' ) ),
					'background'    => array( 'var' => '--mmf-l-bg', 'type' => 'color', 'label' => __( 'Background', 'seomedseb-auto-mega-menu' ) ),
					'backgroundHover' => array( 'var' => '--mmf-l-bgh', 'type' => 'color', 'label' => __( 'Background on hover', 'seomedseb-auto-mega-menu' ) ),
					'paddingY'      => array( 'var' => '--mmf-l-py', 'type' => 'size', 'label' => __( 'Padding, vertical', 'seomedseb-auto-mega-menu' ) ),
					'paddingX'      => array( 'var' => '--mmf-l-px', 'type' => 'size', 'label' => __( 'Padding, horizontal', 'seomedseb-auto-mega-menu' ) ),
					'radius'        => array( 'var' => '--mmf-l-radius', 'type' => 'size', 'label' => __( 'Corner radius', 'seomedseb-auto-mega-menu' ) ),
					'textAlign'     => array(
						'var'     => '--mmf-l-ta',
						'type'    => 'select',
						'label'   => __( 'Text alignment', 'seomedseb-auto-mega-menu' ),
						'options' => array( 'left' => __( 'Left', 'seomedseb-auto-mega-menu' ), 'center' => __( 'Middle', 'seomedseb-auto-mega-menu' ), 'right' => __( 'Right', 'seomedseb-auto-mega-menu' ) ),
					),
					'justify'       => array(
						'var'     => '--mmf-l-justify',
						'type'    => 'select',
						'label'   => __( 'Content of the link', 'seomedseb-auto-mega-menu' ),
						'options' => array(
							'flex-start'    => __( 'Left', 'seomedseb-auto-mega-menu' ),
							'center'        => __( 'Middle', 'seomedseb-auto-mega-menu' ),
							'flex-end'      => __( 'Right', 'seomedseb-auto-mega-menu' ),
							'space-between' => __( 'Space between', 'seomedseb-auto-mega-menu' ),
						),
					),
					'gap'           => array( 'var' => '--mmf-l-gap', 'type' => 'size', 'label' => __( 'Space to the image', 'seomedseb-auto-mega-menu' ) ),
					'divider'       => array( 'var' => '--mmf-l-divider', 'type' => 'border', 'label' => __( 'Divider between links', 'seomedseb-auto-mega-menu' ) ),
					'nestedIndent'  => array( 'var' => '--mmf-l-indent', 'type' => 'size', 'label' => __( 'Indent, level 3', 'seomedseb-auto-mega-menu' ) ),
					'nestedBorder'  => array( 'var' => '--mmf-l-nested-border', 'type' => 'border', 'label' => __( 'Rule at level 3', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ------------------------------------------------ Descriptions */
			'desc' => array(
				'label'  => __( 'Descriptions', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'fontSize'   => array( 'var' => '--mmf-desc-fs', 'type' => 'size', 'units' => array( 'px', 'rem', 'em' ), 'label' => __( 'Font size', 'seomedseb-auto-mega-menu' ) ),
					'fontWeight' => array( 'var' => '--mmf-desc-fw', 'type' => 'select', 'label' => __( 'Weight', 'seomedseb-auto-mega-menu' ), 'options' => array( '300' => '300', '400' => '400', '500' => '500', '600' => '600' ) ),
					'color'      => array( 'var' => '--mmf-desc-c', 'type' => 'color', 'label' => __( 'Colour', 'seomedseb-auto-mega-menu' ) ),
					'lineHeight' => array( 'var' => '--mmf-desc-lh', 'type' => 'number', 'label' => __( 'Line height', 'seomedseb-auto-mega-menu' ), 'step' => 0.05 ),
					'marginTop'  => array( 'var' => '--mmf-desc-mt', 'type' => 'size', 'label' => __( 'Space above', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ------------------------------------------------------ Images */
			'media' => array(
				'label'  => __( 'Images and logos', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'linkImageWidth'  => array( 'var' => '--mmf-img-w', 'type' => 'size', 'units' => array( 'px', 'rem', '%' ), 'label' => __( 'Width (link images)', 'seomedseb-auto-mega-menu' ) ),
					'linkImageHeight' => array( 'var' => '--mmf-img-h', 'type' => 'size', 'units' => array( 'px', 'rem', 'auto' ), 'label' => __( 'Height (link images)', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Empty means the height follows the shape below.', 'seomedseb-auto-mega-menu' ) ),
					'ratio'           => array(
						'var'     => '--mmf-img-ratio',
						'type'    => 'select',
						'label'   => __( 'Image format', 'seomedseb-auto-mega-menu' ),
						'help'    => __( 'Every link image is cropped to the same shape whatever the files are. Without it a tall photograph makes its row taller than the rest.', 'seomedseb-auto-mega-menu' ),
						'options' => array(
							''      => __( 'Square (1:1)', 'seomedseb-auto-mega-menu' ),
							'4/3'   => __( 'Landscape (4:3)', 'seomedseb-auto-mega-menu' ),
							'3/2'   => __( 'Landscape (3:2)', 'seomedseb-auto-mega-menu' ),
							'16/9'  => __( 'Bredformat (16:9)', 'seomedseb-auto-mega-menu' ),
							'3/4'   => __( 'Portrait (3:4)', 'seomedseb-auto-mega-menu' ),
							'2/3'   => __( 'Portrait (2:3)', 'seomedseb-auto-mega-menu' ),
						),
					),
					'radius'          => array( 'var' => '--mmf-img-radius', 'type' => 'size', 'units' => array( 'px', '%' ), 'label' => __( 'Corner radius', 'seomedseb-auto-mega-menu' ) ),
					'fit'             => array(
						'var'     => '--mmf-img-fit',
						'type'    => 'select',
						'label'   => __( 'Fit', 'seomedseb-auto-mega-menu' ),
						'options' => array( 'cover' => 'Cover', 'contain' => 'Contain', 'fill' => 'Fill', 'none' => 'None', 'scale-down' => 'Scale down' ),
					),
					'border'          => array( 'var' => '--mmf-img-border', 'type' => 'border', 'label' => __( 'Border', 'seomedseb-auto-mega-menu' ) ),
					'shadow'          => array( 'var' => '--mmf-img-shadow', 'type' => 'shadow', 'label' => __( 'Shadow', 'seomedseb-auto-mega-menu' ) ),
					'opacity'         => array( 'var' => '--mmf-img-op', 'type' => 'number', 'label' => __( 'Opacity', 'seomedseb-auto-mega-menu' ), 'step' => 0.05, 'max' => 1 ),
					'opacityHover'    => array( 'var' => '--mmf-img-op-h', 'type' => 'number', 'label' => __( 'Opacity on hover', 'seomedseb-auto-mega-menu' ), 'step' => 0.05, 'max' => 1 ),
					'scaleHover'      => array( 'var' => '--mmf-img-scale-h', 'type' => 'number', 'label' => __( 'Zoom on hover', 'seomedseb-auto-mega-menu' ), 'step' => 0.01, 'max' => 2 ),
					'grayscale'       => array( 'var' => '--mmf-img-gray', 'type' => 'number', 'label' => __( 'Greyscale (0-1)', 'seomedseb-auto-mega-menu' ), 'step' => 0.05, 'max' => 1 ),
					'grayscaleHover'  => array( 'var' => '--mmf-img-gray-h', 'type' => 'number', 'label' => __( 'Greyscale on hover', 'seomedseb-auto-mega-menu' ), 'step' => 0.05, 'max' => 1 ),
					'logoWidth'       => array( 'var' => '--mmf-logo-w', 'type' => 'size', 'units' => array( 'px', 'rem', '%' ), 'label' => __( 'Logo width', 'seomedseb-auto-mega-menu' ) ),
					'logoHeight'      => array( 'var' => '--mmf-logo-h', 'type' => 'size', 'units' => array( 'px', 'rem', 'auto' ), 'label' => __( 'Logo height', 'seomedseb-auto-mega-menu' ) ),
					'logoColor'       => array( 'var' => '--mmf-logo-c', 'type' => 'color', 'label' => __( 'SVG logo colour', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Works on inline SVG that uses currentColor.', 'seomedseb-auto-mega-menu' ) ),
					'logoColorHover'  => array( 'var' => '--mmf-logo-ch', 'type' => 'color', 'label' => __( 'SVG logo colour on hover', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ------------------------------------------------------- Icons */
			'icon' => array(
				'label'  => __( 'Icons', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'size'        => array( 'var' => '--mmf-icon-size', 'type' => 'size', 'units' => array( 'px', 'em', 'rem' ), 'label' => __( 'Size', 'seomedseb-auto-mega-menu' ) ),
					'stroke'      => array( 'var' => '--mmf-icon-stroke', 'type' => 'number', 'label' => __( 'Rule thickness', 'seomedseb-auto-mega-menu' ), 'step' => 0.1, 'max' => 4 ),
					'color'       => array( 'var' => '--mmf-icon-c', 'type' => 'color', 'label' => __( 'Colour', 'seomedseb-auto-mega-menu' ) ),
					'colorHover'  => array( 'var' => '--mmf-icon-ch', 'type' => 'color', 'label' => __( 'Colour on hover', 'seomedseb-auto-mega-menu' ) ),
					'gap'         => array( 'var' => '--mmf-icon-gap', 'type' => 'size', 'label' => __( 'Space to the text', 'seomedseb-auto-mega-menu' ) ),
					'opacity'     => array( 'var' => '--mmf-icon-op', 'type' => 'number', 'label' => __( 'Opacity', 'seomedseb-auto-mega-menu' ), 'step' => 0.05, 'max' => 1 ),
					'background'  => array( 'var' => '--mmf-icon-bg', 'type' => 'color', 'label' => __( 'Circle background', 'seomedseb-auto-mega-menu' ) ),
					'backgroundHover' => array( 'var' => '--mmf-icon-bgh', 'type' => 'color', 'label' => __( 'Circle background on hover', 'seomedseb-auto-mega-menu' ) ),
					'padding'     => array( 'var' => '--mmf-icon-p', 'type' => 'size', 'label' => __( 'Circle padding', 'seomedseb-auto-mega-menu' ) ),
					'radius'      => array( 'var' => '--mmf-icon-radius', 'type' => 'size', 'units' => array( 'px', '%' ), 'label' => __( 'Circle radius', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ------------------------------------------------------ Badges */
			'badge' => array(
				'label'  => __( 'Badges (e.g. "New")', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'fontSize'   => array( 'var' => '--mmf-badge-fs', 'type' => 'size', 'label' => __( 'Font size', 'seomedseb-auto-mega-menu' ) ),
					'fontWeight' => array( 'var' => '--mmf-badge-fw', 'type' => 'select', 'label' => __( 'Weight', 'seomedseb-auto-mega-menu' ), 'options' => array( '400' => '400', '500' => '500', '600' => '600', '700' => '700' ) ),
					'color'      => array( 'var' => '--mmf-badge-c', 'type' => 'color', 'label' => __( 'Text colour', 'seomedseb-auto-mega-menu' ) ),
					'background' => array( 'var' => '--mmf-badge-bg', 'type' => 'color', 'label' => __( 'Background', 'seomedseb-auto-mega-menu' ) ),
					'paddingX'   => array( 'var' => '--mmf-badge-px', 'type' => 'size', 'label' => __( 'Padding, horizontal', 'seomedseb-auto-mega-menu' ) ),
					'paddingY'   => array( 'var' => '--mmf-badge-py', 'type' => 'size', 'label' => __( 'Padding, vertical', 'seomedseb-auto-mega-menu' ) ),
					'radius'     => array( 'var' => '--mmf-badge-radius', 'type' => 'size', 'label' => __( 'Corner radius', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ----------------------------------------------------- Buttons */
			'button' => array(
				'label'  => __( 'Buttons', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'fontSize'   => array( 'var' => '--mmf-btn-fs', 'type' => 'size', 'label' => __( 'Font size', 'seomedseb-auto-mega-menu' ) ),
					'fontWeight' => array( 'var' => '--mmf-btn-fw', 'type' => 'select', 'label' => __( 'Weight', 'seomedseb-auto-mega-menu' ), 'options' => array( '400' => '400', '500' => '500', '600' => '600', '700' => '700' ) ),
					'color'      => array( 'var' => '--mmf-btn-c', 'type' => 'color', 'label' => __( 'Text colour', 'seomedseb-auto-mega-menu' ) ),
					'colorHover' => array( 'var' => '--mmf-btn-ch', 'type' => 'color', 'label' => __( 'Text colour on hover', 'seomedseb-auto-mega-menu' ) ),
					'background' => array( 'var' => '--mmf-btn-bg', 'type' => 'color', 'label' => __( 'Background', 'seomedseb-auto-mega-menu' ) ),
					'backgroundHover' => array( 'var' => '--mmf-btn-bgh', 'type' => 'color', 'label' => __( 'Background on hover', 'seomedseb-auto-mega-menu' ) ),
					'paddingX'   => array( 'var' => '--mmf-btn-px', 'type' => 'size', 'label' => __( 'Padding, horizontal', 'seomedseb-auto-mega-menu' ) ),
					'paddingY'   => array( 'var' => '--mmf-btn-py', 'type' => 'size', 'label' => __( 'Padding, vertical', 'seomedseb-auto-mega-menu' ) ),
					'width'      => array(
						'var'     => '--mmf-btn-w',
						'type'    => 'select',
						'label'   => __( 'Width in the drawer', 'seomedseb-auto-mega-menu' ),
						'help'    => __( 'Full width reads as part of the menu; fit to text reads as a button sitting in it.', 'seomedseb-auto-mega-menu' ),
						'options' => array(
							'100%' => __( 'Full width', 'seomedseb-auto-mega-menu' ),
							'auto' => __( 'Fit the text', 'seomedseb-auto-mega-menu' ),
						),
					),
					'radius'     => array( 'var' => '--mmf-btn-radius', 'type' => 'size', 'label' => __( 'Corner radius', 'seomedseb-auto-mega-menu' ) ),
					'border'     => array( 'var' => '--mmf-btn-border', 'type' => 'border', 'label' => __( 'Border', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ------------------------------------------ Classic dropdown */
			'sub' => array(
				'label'  => __( 'Regular dropdown / flyout', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'background' => array( 'var' => '--mmf-sub-bg', 'type' => 'color', 'label' => __( 'Background', 'seomedseb-auto-mega-menu' ) ),
					'minWidth'   => array( 'var' => '--mmf-sub-minw', 'type' => 'size', 'label' => __( 'Min width', 'seomedseb-auto-mega-menu' ) ),
					'maxHeight'  => array( 'var' => '--mmf-sub-maxh', 'type' => 'size', 'units' => array( 'px', 'vh', 'none' ), 'label' => __( 'Max height (scrolls)', 'seomedseb-auto-mega-menu' ) ),
					'padding'    => array( 'var' => '--mmf-sub-p', 'type' => 'size', 'label' => __( 'Padding', 'seomedseb-auto-mega-menu' ) ),
					'radius'     => array( 'var' => '--mmf-sub-radius', 'type' => 'size', 'label' => __( 'Corner radius', 'seomedseb-auto-mega-menu' ) ),
					'border'     => array( 'var' => '--mmf-sub-border', 'type' => 'border', 'label' => __( 'Border', 'seomedseb-auto-mega-menu' ) ),
					'shadow'     => array( 'var' => '--mmf-sub-shadow', 'type' => 'shadow', 'label' => __( 'Shadow', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* -------------------------------------------- Mobile / drawer */
			'drawer' => array(
				'label'  => __( 'Mobile menu', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'width'          => array( 'var' => '--mmf-drawer-w', 'type' => 'size', 'units' => array( 'vw', 'px', '%' ), 'label' => __( 'Width', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Applies when the menu comes in from the left or the right.', 'seomedseb-auto-mega-menu' ) ),
					'maxWidth'       => array( 'var' => '--mmf-drawer-maxw', 'type' => 'size', 'label' => __( 'Max width', 'seomedseb-auto-mega-menu' ) ),
					'height'         => array( 'var' => '--mmf-drawer-h', 'type' => 'size', 'units' => array( 'vh', 'px', '%' ), 'label' => __( 'Height', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Applies when the menu comes in from the top, the bottom or as a sheet.', 'seomedseb-auto-mega-menu' ) ),
					'radius'         => array( 'var' => '--mmf-drawer-radius', 'type' => 'size', 'label' => __( 'Rounded corners', 'seomedseb-auto-mega-menu' ) ),
					'background'     => array( 'var' => '--mmf-drawer-bg', 'type' => 'color', 'label' => __( 'Background', 'seomedseb-auto-mega-menu' ) ),
					'color'          => array( 'var' => '--mmf-drawer-c', 'type' => 'color', 'label' => __( 'Text colour', 'seomedseb-auto-mega-menu' ) ),
					'padding'        => array( 'var' => '--mmf-drawer-p', 'type' => 'size', 'label' => __( 'Padding', 'seomedseb-auto-mega-menu' ) ),
					'brandAlign'     => array(
						'var'     => '--mmf-drawer-brand-align',
						'type'    => 'select',
						'label'   => __( 'Logo position', 'seomedseb-auto-mega-menu' ),
						'help'    => __( 'Where the shop logo sits at the top of the mobile menu.', 'seomedseb-auto-mega-menu' ),
						'options' => array(
							''             => __( 'Left', 'seomedseb-auto-mega-menu' ),
							'center'       => __( 'Centred', 'seomedseb-auto-mega-menu' ),
							'flex-end'     => __( 'Right', 'seomedseb-auto-mega-menu' ),
						),
					),
					'itemPaddingY'   => array( 'var' => '--mmf-drawer-item-py', 'type' => 'size', 'label' => __( 'Item height', 'seomedseb-auto-mega-menu' ) ),
					'divider'        => array( 'var' => '--mmf-drawer-divider', 'type' => 'border', 'label' => __( 'Divider', 'seomedseb-auto-mega-menu' ) ),
					'indent'         => array( 'var' => '--mmf-drawer-indent', 'type' => 'size', 'label' => __( 'Indent per level', 'seomedseb-auto-mega-menu' ) ),
					'headerBg'       => array( 'var' => '--mmf-drawer-head-bg', 'type' => 'color', 'label' => __( 'Background of the top', 'seomedseb-auto-mega-menu' ) ),
					'fontWeight'     => array( 'var' => '--mmf-drawer-fw', 'type' => 'select', 'label' => __( 'Weight of the main items', 'seomedseb-auto-mega-menu' ), 'options' => array( '400' => '400', '500' => '500', '600' => '600', '700' => '700' ) ),
					'shadow'         => array( 'var' => '--mmf-drawer-shadow', 'type' => 'shadow', 'label' => __( 'Shadow', 'seomedseb-auto-mega-menu' ) ),
					'closeBg'        => array( 'var' => '--mmf-close-bg', 'type' => 'color', 'label' => __( 'Close button background', 'seomedseb-auto-mega-menu' ) ),
					'closeBgHover'   => array( 'var' => '--mmf-close-bg-hover', 'type' => 'color', 'label' => __( 'Close button on hover', 'seomedseb-auto-mega-menu' ) ),
					'closeRadius'    => array( 'var' => '--mmf-close-radius', 'type' => 'size', 'label' => __( 'Close button corners', 'seomedseb-auto-mega-menu' ) ),
					'toggleBg'       => array( 'var' => '--mmf-toggle-bg', 'type' => 'color', 'label' => __( 'Arrow button background', 'seomedseb-auto-mega-menu' ) ),
					'toggleBgOpen'   => array( 'var' => '--mmf-toggle-bg-open', 'type' => 'color', 'label' => __( 'Arrow button background when open', 'seomedseb-auto-mega-menu' ) ),
					'toggleColorOpen'=> array( 'var' => '--mmf-toggle-c-open', 'type' => 'color', 'label' => __( 'Arrow button colour when open', 'seomedseb-auto-mega-menu' ) ),
					'toggleRadius'   => array( 'var' => '--mmf-toggle-radius', 'type' => 'size', 'label' => __( 'Arrow button corners', 'seomedseb-auto-mega-menu' ) ),
					'logoWidth'      => array( 'var' => '--mmf-drawer-logo-w', 'type' => 'size', 'label' => __( 'Logo max width', 'seomedseb-auto-mega-menu' ) ),
					'logoHeight'     => array( 'var' => '--mmf-drawer-logo-h', 'type' => 'size', 'label' => __( 'Logo max height', 'seomedseb-auto-mega-menu' ) ),
					'brandSize'      => array( 'var' => '--mmf-drawer-brand-fs', 'type' => 'size', 'label' => __( 'Shop name size', 'seomedseb-auto-mega-menu' ) ),
					'brandWeight'    => array( 'var' => '--mmf-drawer-brand-fw', 'type' => 'select', 'label' => __( 'Shop name weight', 'seomedseb-auto-mega-menu' ), 'options' => array( '400' => '400', '500' => '500', '600' => '600', '700' => '700' ) ),
					'l1Size'         => array( 'var' => '--mmf-drawer-l1-fs', 'type' => 'size', 'label' => __( 'Level 1: size', 'seomedseb-auto-mega-menu' ) ),
					'l1Weight'       => array( 'var' => '--mmf-drawer-l1-fw', 'type' => 'select', 'label' => __( 'Level 1: weight', 'seomedseb-auto-mega-menu' ), 'options' => array( '400' => '400', '500' => '500', '600' => '600', '700' => '700', '800' => '800' ) ),
					'l1Spacing'      => array( 'var' => '--mmf-drawer-l1-ls', 'type' => 'size', 'units' => array( 'px', 'em' ), 'label' => __( 'Level 1: letter spacing', 'seomedseb-auto-mega-menu' ) ),
					'l1Case'         => array( 'var' => '--mmf-drawer-l1-tt', 'type' => 'select', 'label' => __( 'Level 1: case', 'seomedseb-auto-mega-menu' ), 'options' => array( 'uppercase' => 'UPPERCASE', 'none' => __( 'As written', 'seomedseb-auto-mega-menu' ) ) ),
					'l1PaddingY'     => array( 'var' => '--mmf-drawer-l1-py', 'type' => 'size', 'label' => __( 'Level 1: row height', 'seomedseb-auto-mega-menu' ) ),
					'l2Size'         => array( 'var' => '--mmf-drawer-l2-fs', 'type' => 'size', 'label' => __( 'Level 2: size', 'seomedseb-auto-mega-menu' ) ),
					'l2Weight'       => array( 'var' => '--mmf-drawer-l2-fw', 'type' => 'select', 'label' => __( 'Level 2: weight', 'seomedseb-auto-mega-menu' ), 'options' => array( '400' => '400', '500' => '500', '600' => '600', '700' => '700' ) ),
					'l3Size'         => array( 'var' => '--mmf-drawer-l3-fs', 'type' => 'size', 'label' => __( 'Level 3: size', 'seomedseb-auto-mega-menu' ) ),
					'backColor'      => array( 'var' => '--mmf-drill-back-c', 'type' => 'color', 'label' => __( 'Back link colour', 'seomedseb-auto-mega-menu' ) ),
					'drillTitleSize' => array( 'var' => '--mmf-drill-title-fs', 'type' => 'size', 'label' => __( 'Section heading size', 'seomedseb-auto-mega-menu' ) ),
					'drillTitleWeight'=> array( 'var' => '--mmf-drill-title-fw', 'type' => 'select', 'label' => __( 'Section heading weight', 'seomedseb-auto-mega-menu' ), 'options' => array( '500' => '500', '600' => '600', '700' => '700', '800' => '800' ) ),
					'drillTitleColor'=> array( 'var' => '--mmf-drill-title-c', 'type' => 'color', 'label' => __( 'Section heading colour', 'seomedseb-auto-mega-menu' ) ),
					'tail'           => array( 'var' => '--mmf-drawer-tail', 'type' => 'size', 'label' => __( 'Space below the last row', 'seomedseb-auto-mega-menu' ) ),
					'overlayColor'   => array( 'var' => '--mmf-overlay-bg', 'type' => 'color', 'label' => __( 'Overlay colour', 'seomedseb-auto-mega-menu' ) ),
					'overlayBlur'    => array( 'var' => '--mmf-overlay-blur', 'type' => 'size', 'label' => __( 'Overlay blur', 'seomedseb-auto-mega-menu' ) ),
					'zIndex'         => array( 'var' => '--mmf-z-drawer', 'type' => 'number', 'label' => __( 'Stacking (z-index)', 'seomedseb-auto-mega-menu' ), 'max' => 999999 ),
					'zIndexOverlay'  => array( 'var' => '--mmf-z-overlay', 'type' => 'number', 'label' => __( 'Overlay stacking', 'seomedseb-auto-mega-menu' ), 'max' => 999999 ),
					'fontSize'       => array( 'var' => '--mmf-drawer-fs', 'type' => 'size', 'units' => array( 'px', 'rem' ), 'label' => __( 'Font size', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ------------------------------------------- Panel sections */
			'psection' => array(
				'label'  => __( 'Sections in the panel', 'seomedseb-auto-mega-menu' ),
				'help'   => __( 'A panel can be split into sections stacked one above the other, for example the categories on top and your own blocks below.', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'fontFamily'    => array( 'var' => '--mmf-psection-ff', 'type' => 'font', 'label' => __( 'Typeface', 'seomedseb-auto-mega-menu' ) ),
					'fontSize'      => array( 'var' => '--mmf-psection-fs', 'type' => 'size', 'units' => array( 'px', 'rem', 'em' ), 'label' => __( 'Font size', 'seomedseb-auto-mega-menu' ) ),
					'fontWeight'    => array( 'var' => '--mmf-psection-fw', 'type' => 'select', 'label' => __( 'Weight', 'seomedseb-auto-mega-menu' ), 'options' => array( '400' => '400', '500' => '500', '600' => '600', '700' => '700', '800' => '800' ) ),
					'color'         => array( 'var' => '--mmf-psection-c', 'type' => 'color', 'label' => __( 'Colour', 'seomedseb-auto-mega-menu' ) ),
					'textTransform' => array( 'var' => '--mmf-psection-tt', 'type' => 'select', 'label' => __( 'Case', 'seomedseb-auto-mega-menu' ), 'options' => array( 'none' => __( 'As written', 'seomedseb-auto-mega-menu' ), 'uppercase' => 'UPPERCASE', 'capitalize' => 'Capitalize' ) ),
					'letterSpacing' => array( 'var' => '--mmf-psection-ls', 'type' => 'size', 'units' => array( 'px', 'em' ), 'label' => __( 'Letter spacing', 'seomedseb-auto-mega-menu' ) ),
					'titleMargin'   => array( 'var' => '--mmf-psection-title-mb', 'type' => 'size', 'label' => __( 'Space below the heading', 'seomedseb-auto-mega-menu' ) ),
					'gap'           => array( 'var' => '--mmf-psection-gap', 'type' => 'size', 'label' => __( 'Space between sections', 'seomedseb-auto-mega-menu' ) ),
					'border'        => array( 'var' => '--mmf-psection-border', 'type' => 'border', 'label' => __( 'Divider between sections', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ---------------------------------------------------- Dividers */
			'divider' => array(
				'label'  => __( 'Dividers and spacing', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'border'    => array( 'var' => '--mmf-hr-border', 'type' => 'border', 'label' => __( 'Rule', 'seomedseb-auto-mega-menu' ) ),
					'marginY'   => array( 'var' => '--mmf-hr-my', 'type' => 'size', 'label' => __( 'Space above and below', 'seomedseb-auto-mega-menu' ) ),
					'spacer'    => array( 'var' => '--mmf-spacer-h', 'type' => 'size', 'label' => __( 'Default spacer height', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* ----------------------------------------------------- Widgets */
			'widget' => array(
				'label'  => __( 'Widgets and search', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'inputBg'      => array( 'var' => '--mmf-input-bg', 'type' => 'color', 'label' => __( 'Field background', 'seomedseb-auto-mega-menu' ) ),
					'inputColor'   => array( 'var' => '--mmf-input-c', 'type' => 'color', 'label' => __( 'Field text colour', 'seomedseb-auto-mega-menu' ) ),
					'inputBorder'  => array( 'var' => '--mmf-input-border', 'type' => 'border', 'label' => __( 'Field border', 'seomedseb-auto-mega-menu' ) ),
					'inputRadius'  => array( 'var' => '--mmf-input-radius', 'type' => 'size', 'label' => __( 'Field radius', 'seomedseb-auto-mega-menu' ) ),
					'inputPaddingY'=> array( 'var' => '--mmf-input-py', 'type' => 'size', 'label' => __( 'Field height', 'seomedseb-auto-mega-menu' ) ),
					'cardBg'       => array( 'var' => '--mmf-card-bg', 'type' => 'color', 'label' => __( 'Promo card background', 'seomedseb-auto-mega-menu' ) ),
					'cardRadius'   => array( 'var' => '--mmf-card-radius', 'type' => 'size', 'label' => __( 'Promo card radius', 'seomedseb-auto-mega-menu' ) ),
					'cardPadding'  => array( 'var' => '--mmf-card-p', 'type' => 'size', 'label' => __( 'Promo card padding', 'seomedseb-auto-mega-menu' ) ),
				),
			),

			/* --------------------------------------------------- Hamburger */
			'burger' => array(
				'label'  => __( 'Hamburger icon', 'seomedseb-auto-mega-menu' ),
				'tokens' => array(
					'size'       => array( 'var' => '--mmf-burger-size', 'type' => 'size', 'label' => __( 'Size', 'seomedseb-auto-mega-menu' ) ),
					'weight'     => array( 'var' => '--mmf-burger-weight', 'type' => 'size', 'label' => __( 'Rule thickness', 'seomedseb-auto-mega-menu' ) ),
					'color'      => array( 'var' => '--mmf-burger-c', 'type' => 'color', 'label' => __( 'Colour', 'seomedseb-auto-mega-menu' ) ),
					'colorOpen'  => array( 'var' => '--mmf-burger-c-open', 'type' => 'color', 'label' => __( 'Colour when open', 'seomedseb-auto-mega-menu' ) ),
					'colorHover' => array( 'var' => '--mmf-burger-c-hover', 'type' => 'color', 'label' => __( 'Colour on hover', 'seomedseb-auto-mega-menu' ) ),
					'bgHover'    => array( 'var' => '--mmf-burger-bg-hover', 'type' => 'color', 'label' => __( 'Background on hover', 'seomedseb-auto-mega-menu' ) ),
					'bgOpen'     => array( 'var' => '--mmf-burger-bg-open', 'type' => 'color', 'label' => __( 'Background when open', 'seomedseb-auto-mega-menu' ) ),
					'halo'       => array( 'var' => '--mmf-burger-halo', 'type' => 'color', 'label' => __( 'Circle colour behind the icon', 'seomedseb-auto-mega-menu' ) ),
					'press'      => array( 'var' => '--mmf-burger-press', 'type' => 'number', 'label' => __( 'Press effect (scale)', 'seomedseb-auto-mega-menu' ), 'step' => 0.01, 'max' => 1 ),
					'duration'   => array( 'var' => '--mmf-burger-duration', 'type' => 'size', 'units' => array( 'ms' ), 'label' => __( 'Animation speed', 'seomedseb-auto-mega-menu' ), 'help' => __( 'Empty follows the mobile menu\'s speed.', 'seomedseb-auto-mega-menu' ) ),
					'easing'     => array(
						'var'     => '--mmf-burger-ease',
						'type'    => 'select',
						'label'   => __( 'Motion curve', 'seomedseb-auto-mega-menu' ),
						'options' => array(
							''                                     => __( 'Same as the mobile menu', 'seomedseb-auto-mega-menu' ),
							'cubic-bezier(.32,.72,0,1)'            => __( 'Soft', 'seomedseb-auto-mega-menu' ),
							'ease'                                 => __( 'Standard', 'seomedseb-auto-mega-menu' ),
							'linear'                               => __( 'Even', 'seomedseb-auto-mega-menu' ),
							'cubic-bezier(.68,-.55,.265,1.55)'     => __( 'Springy', 'seomedseb-auto-mega-menu' ),
						),
					),
					'radius'     => array( 'var' => '--mmf-burger-radius', 'type' => 'size', 'label' => __( 'Bar radius', 'seomedseb-auto-mega-menu' ) ),
					'gap'        => array( 'var' => '--mmf-burger-gap', 'type' => 'size', 'label' => __( 'Space between the bars', 'seomedseb-auto-mega-menu' ) ),
					'background' => array( 'var' => '--mmf-burger-bg', 'type' => 'color', 'label' => __( 'Button background', 'seomedseb-auto-mega-menu' ) ),
					'padding'    => array( 'var' => '--mmf-burger-p', 'type' => 'size', 'label' => __( 'Button padding', 'seomedseb-auto-mega-menu' ) ),
					'boxRadius'  => array( 'var' => '--mmf-burger-box-radius', 'type' => 'size', 'label' => __( 'Button radius', 'seomedseb-auto-mega-menu' ) ),
				),
			),
		);

		/**
		 * Filter the token registry. Add your own groups/tokens here and they
		 * appear in the builder UI automatically.
		 *
		 * @param array $groups Token groups.
		 */
		return apply_filters( 'seomaume_tokens', $groups );
	}

	/**
	 * Flat list: 'group.key' => token definition.
	 *
	 * @return array
	 */
	public static function flat() {
		static $flat = null;

		if ( null !== $flat ) {
			return $flat;
		}

		$flat = array();

		foreach ( self::groups() as $group_key => $group ) {
			foreach ( $group['tokens'] as $token_key => $token ) {
				$flat[ $group_key . '.' . $token_key ] = $token;
			}
		}

		return $flat;
	}
}
