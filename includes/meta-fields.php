<?php
/**
 * Custom meta field registration for Iron Skillet Menu.
 *
 * @package IronSkilletMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'ism_register_meta_fields' );

/**
 * Returns the list of valid dietary flag keys and their labels.
 * Used across meta box, shortcode, schema, and CSV handler.
 *
 * @return array<string, string>
 */
function ism_get_dietary_flags(): array {
	return [
		'vegetarian'  => __( 'Vegetarian', 'iron-skillet-menu' ),
		'vegan'       => __( 'Vegan', 'iron-skillet-menu' ),
		'gluten-free' => __( 'Gluten-Free', 'iron-skillet-menu' ),
		'spicy'       => __( 'Spicy', 'iron-skillet-menu' ),
		'kosher'      => __( 'Kosher', 'iron-skillet-menu' ),
		'halal'       => __( 'Halal', 'iron-skillet-menu' ),
		'dairy-free'  => __( 'Dairy-Free', 'iron-skillet-menu' ),
		'nut-free'    => __( 'Nut-Free', 'iron-skillet-menu' ),
	];
}

/**
 * Register all post meta fields for ism_menu_item.
 */
function ism_register_meta_fields(): void {
	$auth_cb = static fn() => current_user_can( 'edit_posts' );

	register_post_meta(
		'ism_menu_item',
		'ism_price',
		[
			'type'              => 'number',
			'description'       => __( 'Regular price of the menu item.', 'iron-skillet-menu' ),
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'floatval',
			'auth_callback'     => $auth_cb,
		]
	);

	register_post_meta(
		'ism_menu_item',
		'ism_sale_price',
		[
			'type'              => 'number',
			'description'       => __( 'Optional sale or special price.', 'iron-skillet-menu' ),
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'floatval',
			'auth_callback'     => $auth_cb,
		]
	);

	register_post_meta(
		'ism_menu_item',
		'ism_is_featured',
		[
			'type'              => 'boolean',
			'description'       => __( 'Whether this item is featured/a special.', 'iron-skillet-menu' ),
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'rest_sanitize_boolean',
			'auth_callback'     => $auth_cb,
		]
	);

	register_post_meta(
		'ism_menu_item',
		'ism_calories',
		[
			'type'              => 'integer',
			'description'       => __( 'Calorie count for the menu item.', 'iron-skillet-menu' ),
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'absint',
			'auth_callback'     => $auth_cb,
		]
	);

	register_post_meta(
		'ism_menu_item',
		'ism_allergens',
		[
			'type'              => 'string',
			'description'       => __( 'Free-text allergen information.', 'iron-skillet-menu' ),
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_text_field',
			'auth_callback'     => $auth_cb,
		]
	);

	register_post_meta(
		'ism_menu_item',
		'ism_nutritional_info',
		[
			'type'              => 'string',
			'description'       => __( 'Extended nutritional details.', 'iron-skillet-menu' ),
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_textarea_field',
			'auth_callback'     => $auth_cb,
		]
	);

	register_post_meta(
		'ism_menu_item',
		'ism_dietary_flags',
		[
			'type'         => 'array',
			'description'  => __( 'Dietary classification flags.', 'iron-skillet-menu' ),
			'single'       => true,
			'show_in_rest' => [
				'schema' => [
					'type'  => 'array',
					'items' => [ 'type' => 'string' ],
				],
			],
			'auth_callback' => $auth_cb,
		]
	);
}
