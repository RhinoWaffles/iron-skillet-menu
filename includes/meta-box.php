<?php
/**
 * Admin meta box for Iron Skillet Menu item details.
 *
 * @package IronSkilletMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'add_meta_boxes', 'ism_add_meta_box' );
add_action( 'save_post_ism_menu_item', 'ism_save_meta_box', 10, 2 );
add_action( 'admin_enqueue_scripts', 'ism_enqueue_meta_box_styles' );

/**
 * Enqueue admin styles on menu item edit screens.
 *
 * @param string $hook Current admin page hook.
 */
function ism_enqueue_meta_box_styles( string $hook ): void {
	global $post;

	if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
		return;
	}

	if ( ! isset( $post ) || 'ism_menu_item' !== $post->post_type ) {
		return;
	}

	wp_enqueue_style(
		'ism-admin',
		ISM_PLUGIN_URL . 'admin/admin.css',
		[],
		ISM_VERSION
	);
}

/**
 * Register the "Menu Item Details" meta box.
 */
function ism_add_meta_box(): void {
	add_meta_box(
		'ism_menu_item_details',
		__( 'Menu Item Details', 'iron-skillet-menu' ),
		'ism_render_meta_box',
		'ism_menu_item',
		'normal',
		'high'
	);
}

/**
 * Render the meta box HTML.
 *
 * @param WP_Post $post The current post object.
 */
function ism_render_meta_box( WP_Post $post ): void {
	wp_nonce_field( 'ism_save_meta_box', 'ism_meta_box_nonce' );

	$price            = get_post_meta( $post->ID, 'ism_price', true );
	$sale_price       = get_post_meta( $post->ID, 'ism_sale_price', true );
	$is_featured      = (bool) get_post_meta( $post->ID, 'ism_is_featured', true );
	$calories         = get_post_meta( $post->ID, 'ism_calories', true );
	$allergens        = get_post_meta( $post->ID, 'ism_allergens', true );
	$nutritional_info = get_post_meta( $post->ID, 'ism_nutritional_info', true );
	$dietary_flags    = get_post_meta( $post->ID, 'ism_dietary_flags', true );

	if ( ! is_array( $dietary_flags ) ) {
		$dietary_flags = [];
	}

	$all_flags = ism_get_dietary_flags();
	?>
	<div class="ism-meta-box">

		<div class="ism-field-row">
			<div class="ism-field">
				<label for="ism_price"><?php esc_html_e( 'Price ($)', 'iron-skillet-menu' ); ?></label>
				<input
					type="number"
					id="ism_price"
					name="ism_price"
					value="<?php echo esc_attr( $price ); ?>"
					step="0.01"
					min="0"
					placeholder="0.00"
				/>
			</div>
			<div class="ism-field">
				<label for="ism_sale_price"><?php esc_html_e( 'Sale Price ($)', 'iron-skillet-menu' ); ?></label>
				<input
					type="number"
					id="ism_sale_price"
					name="ism_sale_price"
					value="<?php echo esc_attr( $sale_price ); ?>"
					step="0.01"
					min="0"
					placeholder="0.00"
				/>
				<p class="description"><?php esc_html_e( 'Leave blank if not on sale.', 'iron-skillet-menu' ); ?></p>
			</div>
			<div class="ism-field ism-field-featured">
				<label class="ism-featured-label">
					<input
						type="checkbox"
						name="ism_is_featured"
						value="1"
						<?php checked( $is_featured ); ?>
					/>
					<?php esc_html_e( 'Mark as Featured / Special', 'iron-skillet-menu' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'Displays a "Special" badge on the menu.', 'iron-skillet-menu' ); ?></p>
			</div>
		</div>

		<div class="ism-field">
			<label><?php esc_html_e( 'Dietary Flags', 'iron-skillet-menu' ); ?></label>
			<div class="ism-dietary-flags-grid">
				<?php foreach ( $all_flags as $key => $label ) : ?>
					<label class="ism-flag-label">
						<input
							type="checkbox"
							name="ism_dietary_flags[]"
							value="<?php echo esc_attr( $key ); ?>"
							<?php checked( in_array( $key, $dietary_flags, true ) ); ?>
						/>
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="ism-field-row">
			<div class="ism-field">
				<label for="ism_calories"><?php esc_html_e( 'Calories', 'iron-skillet-menu' ); ?></label>
				<input
					type="number"
					id="ism_calories"
					name="ism_calories"
					value="<?php echo esc_attr( $calories ); ?>"
					min="0"
					step="1"
					placeholder="e.g. 850"
				/>
			</div>
			<div class="ism-field">
				<label for="ism_allergens"><?php esc_html_e( 'Allergens', 'iron-skillet-menu' ); ?></label>
				<input
					type="text"
					id="ism_allergens"
					name="ism_allergens"
					value="<?php echo esc_attr( $allergens ); ?>"
					placeholder="<?php esc_attr_e( 'e.g. contains nuts, dairy', 'iron-skillet-menu' ); ?>"
				/>
			</div>
		</div>

		<div class="ism-field">
			<label for="ism_nutritional_info"><?php esc_html_e( 'Nutritional Info', 'iron-skillet-menu' ); ?></label>
			<textarea
				id="ism_nutritional_info"
				name="ism_nutritional_info"
				rows="4"
				placeholder="<?php esc_attr_e( 'Extended nutritional details...', 'iron-skillet-menu' ); ?>"
			><?php echo esc_textarea( $nutritional_info ); ?></textarea>
		</div>

	</div>
	<?php
}

/**
 * Save meta box data on post save.
 *
 * @param int     $post_id The post ID.
 * @param WP_Post $post    The post object.
 */
function ism_save_meta_box( int $post_id, WP_Post $post ): void {
	// 1. Bail immediately on autosave — the meta box form is not submitted during
	//    WordPress heartbeat/autosave requests, so there is nothing to save.
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	// 2. Verify this is an ism_menu_item post. The dynamic hook
	//    save_post_ism_menu_item already scopes execution to this CPT, but an
	//    explicit check using the $post object we already have is a defensive
	//    guard against edge cases (e.g. programmatic saves from other plugins).
	if ( 'ism_menu_item' !== $post->post_type ) {
		return;
	}

	// 3. Verify nonce. Use wp_verify_nonce() — NOT check_admin_referer() — inside
	//    save_post hooks. check_admin_referer() calls wp_die() on failure, which
	//    is appropriate for admin page form handlers but breaks the save_post
	//    pipeline by killing the request instead of returning gracefully.
	if (
		! isset( $_POST['ism_meta_box_nonce'] ) ||
		! wp_verify_nonce( wp_unslash( $_POST['ism_meta_box_nonce'] ), 'ism_save_meta_box' )
	) {
		return;
	}

	// 4. Capability check.
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// Price.
	if ( array_key_exists( 'ism_price', $_POST ) ) {
		$price = '' !== $_POST['ism_price'] ? (float) $_POST['ism_price'] : '';
		if ( '' !== $price ) {
			update_post_meta( $post_id, 'ism_price', $price );
		} else {
			delete_post_meta( $post_id, 'ism_price' );
		}
	}

	// Sale Price.
	if ( array_key_exists( 'ism_sale_price', $_POST ) && '' !== $_POST['ism_sale_price'] ) {
		update_post_meta( $post_id, 'ism_sale_price', (float) $_POST['ism_sale_price'] );
	} else {
		delete_post_meta( $post_id, 'ism_sale_price' );
	}

	// Featured.
	$is_featured = isset( $_POST['ism_is_featured'] ) && '1' === $_POST['ism_is_featured'];
	update_post_meta( $post_id, 'ism_is_featured', $is_featured );

	// Dietary Flags — whitelist against known keys.
	$allowed_flags = array_keys( ism_get_dietary_flags() );
	$raw_flags     = isset( $_POST['ism_dietary_flags'] ) ? (array) $_POST['ism_dietary_flags'] : [];
	$clean_flags   = array_values( array_intersect( $raw_flags, $allowed_flags ) );
	update_post_meta( $post_id, 'ism_dietary_flags', $clean_flags );

	// Calories.
	if ( array_key_exists( 'ism_calories', $_POST ) && '' !== $_POST['ism_calories'] ) {
		update_post_meta( $post_id, 'ism_calories', absint( $_POST['ism_calories'] ) );
	} else {
		delete_post_meta( $post_id, 'ism_calories' );
	}

	// Allergens.
	if ( array_key_exists( 'ism_allergens', $_POST ) ) {
		update_post_meta(
			$post_id,
			'ism_allergens',
			sanitize_text_field( wp_unslash( $_POST['ism_allergens'] ) )
		);
	}

	// Nutritional Info.
	if ( array_key_exists( 'ism_nutritional_info', $_POST ) ) {
		update_post_meta(
			$post_id,
			'ism_nutritional_info',
			sanitize_textarea_field( wp_unslash( $_POST['ism_nutritional_info'] ) )
		);
	}
}
