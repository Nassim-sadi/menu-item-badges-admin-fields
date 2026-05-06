<?php
/**
 * Plugin Name: Menu Item Badges (Admin Fields)
 * Description: Add eye-catching badges like "NEW", "SALE" or "HOT" to individual WordPress menu items — directly from the Menus screen.
 * Version: 1.0.0
 * Author: nassimstudio
 * License: GPLv2 or later
 * Text Domain: menu-item-badges-admin-fields
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Menu_Item_Badges_Admin {
	const META_TEXT  = '_mib_badge_text';
	const META_COLOR = '_mib_badge_color';

	/** @var array */
	private $badge_colors = array();

	public function __construct() {
		// Admin UI fields in menu editor
		add_action( 'wp_nav_menu_item_custom_fields', array( $this, 'render_fields' ), 10, 4 );

		// Save fields
		add_action( 'wp_update_nav_menu_item', array( $this, 'save_fields' ), 10, 3 );

		// Load saved meta into $item object
		add_filter( 'wp_setup_nav_menu_item', array( $this, 'load_fields' ) );

		// Frontend: build dynamic CSS for colors & output badge
		add_filter( 'wp_nav_menu_objects', array( $this, 'collect_badge_data' ), 10, 2 );
		add_filter( 'nav_menu_item_title', array( $this, 'append_badge_to_title' ), 10, 4 );

		// Frontend CSS
		add_action( 'wp_footer', array( $this, 'output_frontend_css' ) );
	}

	public function render_fields( $item_id, $item, $depth, $args ) {
		wp_nonce_field( 'mib_save_badge', 'mib_badge_nonce' );

		$text  = isset( $item->mib_badge_text ) ? $item->mib_badge_text : '';
		$color = isset( $item->mib_badge_color ) ? $item->mib_badge_color : '';
		?>
		<p class="description description-wide mib-field">
			<label for="edit-menu-item-mib-badge-text-<?php echo esc_attr( $item_id ); ?>">
				<?php esc_html_e( 'Badge (Text)', 'menu-item-badges-admin-fields' ); ?><br>
				<input
					type="text"
					id="edit-menu-item-mib-badge-text-<?php echo esc_attr( $item_id ); ?>"
					class="widefat code edit-menu-item-custom"
					name="menu-item-mib-badge-text[<?php echo esc_attr( $item_id ); ?>]"
					value="<?php echo esc_attr( $text ); ?>"
					placeholder="e.g. NEW / SALE / HOT"
				/>
			</label>
		</p>

		<p class="description description-wide mib-field">
			<label for="edit-menu-item-mib-badge-color-<?php echo esc_attr( $item_id ); ?>">
				<?php esc_html_e( 'Badge Color (optional, Hex)', 'menu-item-badges-admin-fields' ); ?><br>
				<input
					type="text"
					id="edit-menu-item-mib-badge-color-<?php echo esc_attr( $item_id ); ?>"
					class="widefat code edit-menu-item-custom"
					name="menu-item-mib-badge-color[<?php echo esc_attr( $item_id ); ?>]"
					value="<?php echo esc_attr( $color ); ?>"
					placeholder="#e74c3c"
				/>
				<span style="display:block; margin-top:6px; opacity:.8;">
					Examples: <code>#2ecc71</code> (green), <code>#e74c3c</code> (red)
				</span>
			</label>
		</p>
		<?php
	}

	public function save_fields( $menu_id, $menu_item_db_id, $args ) {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		if ( ! isset( $_POST['mib_badge_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mib_badge_nonce'] ) ), 'mib_save_badge' ) ) {
			return;
		}

		$text  = isset( $_POST['menu-item-mib-badge-text'][ $menu_item_db_id ] ) ? $_POST['menu-item-mib-badge-text'][ $menu_item_db_id ] : '';
		$color = isset( $_POST['menu-item-mib-badge-color'][ $menu_item_db_id ] ) ? $_POST['menu-item-mib-badge-color'][ $menu_item_db_id ] : '';

		$text  = sanitize_text_field( wp_unslash( $text ) );
		$color = sanitize_text_field( wp_unslash( $color ) );

		if ( $color !== '' && ! preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color ) ) {
			$color = '';
		}

		if ( $text === '' ) {
			delete_post_meta( $menu_item_db_id, self::META_TEXT );
			delete_post_meta( $menu_item_db_id, self::META_COLOR );
			return;
		}

		update_post_meta( $menu_item_db_id, self::META_TEXT, $text );

		if ( $color !== '' ) {
			update_post_meta( $menu_item_db_id, self::META_COLOR, $color );
		} else {
			delete_post_meta( $menu_item_db_id, self::META_COLOR );
		}
	}

	public function load_fields( $item ) {
		$item->mib_badge_text  = get_post_meta( $item->ID, self::META_TEXT, true );
		$item->mib_badge_color = get_post_meta( $item->ID, self::META_COLOR, true );
		return $item;
	}

	/**
	 * Collect badge color data from menu items.
	 */
	public function collect_badge_data( $items, $args ) {
		foreach ( $items as $item ) {
			$color = get_post_meta( $item->ID, self::META_COLOR, true );
			$color = is_string( $color ) ? trim( $color ) : '';

			if ( $color !== '' ) {
				$this->badge_colors[ $item->ID ] = $color;
			}
		}

		return $items;
	}

	public function append_badge_to_title( $title, $item, $args, $depth ) {
		$text = isset( $item->mib_badge_text ) ? trim( (string) $item->mib_badge_text ) : '';
		if ( $text === '' ) {
			return $title;
		}

		$color = isset( $item->mib_badge_color ) ? trim( (string) $item->mib_badge_color ) : '';
		$style = '';

		if ( $color !== '' && preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color ) ) {
			$style = ' style="background:' . esc_attr( $color ) . ' !important;"';
		}

		$badge_class = 'mib-badge mib-badge--' . intval( $item->ID );
		$badge       = ' <span class="' . esc_attr( $badge_class ) . '"' . $style . '>' . esc_html( $text ) . '</span>';

		return $title . $badge;
	}

	public function output_frontend_css() {
		$css =
			'.mib-badge{' .
				'display:inline-block;' .
				'margin-left:.5em;' .
				'padding:.15em .45em;' .
				'border-radius:999px;' .
				'font-size:.75em;' .
				'line-height:1.2;' .
				'background:#2ecc71;' .
				'color:#fff;' .
				'text-transform:uppercase;' .
				'white-space:nowrap;' .
				'vertical-align:middle;' .
			'}';

		foreach ( $this->badge_colors as $item_id => $color ) {
			if ( preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color ) ) {
				$css .= '.mib-badge--' . intval( $item_id ) . '{background:' . esc_attr( $color ) . ' !important;}';
			}
		}

		echo '<style type="text/css">' . $css . '</style>';
	}
}

new Menu_Item_Badges_Admin();
