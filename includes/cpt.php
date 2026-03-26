<?php
/**
 * Custom Post Type and Taxonomy registration for Iron Skillet Menu.
 *
 * @package IronSkilletMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'ism_register_cpt' );
add_action( 'init', 'ism_register_taxonomy' );

/**
 * Register the ism_menu_item custom post type.
 */
function ism_register_cpt(): void {
	$labels = [
		'name'               => __( 'Menu Items', 'iron-skillet-menu' ),
		'singular_name'      => __( 'Menu Item', 'iron-skillet-menu' ),
		'add_new'            => __( 'Add New', 'iron-skillet-menu' ),
		'add_new_item'       => __( 'Add New Menu Item', 'iron-skillet-menu' ),
		'edit_item'          => __( 'Edit Menu Item', 'iron-skillet-menu' ),
		'new_item'           => __( 'New Menu Item', 'iron-skillet-menu' ),
		'view_item'          => __( 'View Menu Item', 'iron-skillet-menu' ),
		'search_items'       => __( 'Search Menu Items', 'iron-skillet-menu' ),
		'not_found'          => __( 'No menu items found.', 'iron-skillet-menu' ),
		'not_found_in_trash' => __( 'No menu items found in trash.', 'iron-skillet-menu' ),
		'menu_name'          => __( 'Menu Items', 'iron-skillet-menu' ),
		'all_items'          => __( 'All Menu Items', 'iron-skillet-menu' ),
	];

	register_post_type(
		'ism_menu_item',
		[
			'labels'      => $labels,
			'public'      => true,
			'has_archive' => false,
			'supports'    => [ 'title', 'editor', 'thumbnail' ],
			'show_in_rest' => true,
			'menu_icon'   => 'dashicons-food',
			'rewrite'     => [ 'slug' => 'menu-item' ],
		]
	);
}

/**
 * Register the ism_menu_category taxonomy.
 */
function ism_register_taxonomy(): void {
	$labels = [
		'name'              => __( 'Menu Categories', 'iron-skillet-menu' ),
		'singular_name'     => __( 'Menu Category', 'iron-skillet-menu' ),
		'search_items'      => __( 'Search Menu Categories', 'iron-skillet-menu' ),
		'all_items'         => __( 'All Menu Categories', 'iron-skillet-menu' ),
		'parent_item'       => __( 'Parent Menu Category', 'iron-skillet-menu' ),
		'parent_item_colon' => __( 'Parent Menu Category:', 'iron-skillet-menu' ),
		'edit_item'         => __( 'Edit Menu Category', 'iron-skillet-menu' ),
		'update_item'       => __( 'Update Menu Category', 'iron-skillet-menu' ),
		'add_new_item'      => __( 'Add New Menu Category', 'iron-skillet-menu' ),
		'new_item_name'     => __( 'New Menu Category Name', 'iron-skillet-menu' ),
		'menu_name'         => __( 'Menu Categories', 'iron-skillet-menu' ),
	];

	register_taxonomy(
		'ism_menu_category',
		'ism_menu_item',
		[
			'labels'       => $labels,
			'hierarchical' => true,
			'public'       => true,
			'show_in_rest' => true,
			'rewrite'      => [ 'slug' => 'menu-category' ],
		]
	);
}
