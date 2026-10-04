<?php
/**
 * Elementor widget. Works in free Elementor and Elementor Pro (incl. Theme
 * Builder headers), and re-inits the JS after each editor render.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Elementor_Widget
 */
class SEOMAUME_Elementor_Widget extends \Elementor\Widget_Base {

	/**
	 * Widget slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'seomaume_menu';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Mega Menu', 'seomedseb-auto-mega-menu' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-nav-menu';
	}

	/**
	 * Categories.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'general', 'theme-elements' );
	}

	/**
	 * Search keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'menu', 'mega', 'nav', 'header', 'woocommerce' );
	}

	/**
	 * Frontend deps.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		return array( 'seomaume' );
	}

	/**
	 * Frontend deps.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		return array( 'seomaume' );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'content',
			array( 'label' => __( 'Menu', 'seomedseb-auto-mega-menu' ) )
		);

		$menus = SEOMAUME_Post_Type::all();

		$this->add_control(
			'menu_id',
			array(
				'label'   => __( 'Choose a mega menu', 'seomedseb-auto-mega-menu' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => $menus ? $menus : array( 0 => __( 'Ingen menuer endnu', 'seomedseb-auto-mega-menu' ) ),
				'default' => $menus ? array_key_first( $menus ) : 0,
			)
		);

		$this->add_control(
			'edit_link',
			array(
				'type'            => \Elementor\Controls_Manager::RAW_HTML,
				'raw'             => sprintf(
					'<a href="%s" target="_blank">%s</a>',
					esc_url( admin_url( 'admin.php?page=seomaume' ) ),
					esc_html__( 'Rediger menuer →', 'seomedseb-auto-mega-menu' )
				),
				'content_classes' => 'elementor-descriptor',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render.
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$id       = isset( $settings['menu_id'] ) ? (int) $settings['menu_id'] : 0;

		if ( ! $id ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<div class="elementor-alert">' . esc_html__( 'Choose a mega menu.', 'seomedseb-auto-mega-menu' ) . '</div>';
			}
			return;
		}

		echo wp_kses( SEOMAUME_Renderer::render_id( $id ), SEOMAUME_Kses::allowed() );

		// The inline CSS normally prints in wp_footer, which the editor skips.
		if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			SEOMAUME_Assets::add_inline_css( SEOMAUME_Css::build( SEOMAUME_Data::get( $id ) ) );
			SEOMAUME_Assets::add_init_script();
		}
	}
}
