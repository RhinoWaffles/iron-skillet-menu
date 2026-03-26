<?php
/**
 * [restaurant_menu] shortcode for Iron Skillet Menu.
 *
 * @package IronSkilletMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_enqueue_scripts', 'ism_register_frontend_styles' );
add_shortcode( 'restaurant_menu', 'ism_render_shortcode' );

/**
 * Returns an array of dietary flag keys mapped to emoji icons.
 *
 * @return array<string, string>
 */
function ism_get_dietary_icons(): array {
	return [
		'vegetarian'  => '🌿',
		'vegan'       => '🌱',
		'gluten-free' => '🌾',
		'spicy'       => '🌶️',
		'kosher'      => '✡️',
		'halal'       => '☪️',
		'dairy-free'  => '🥛',
		'nut-free'    => '🥜',
	];
}

/**
 * Register frontend stylesheet for lazy enqueueing.
 */
function ism_register_frontend_styles(): void {
	wp_register_style(
		'ism-frontend',
		ISM_PLUGIN_URL . 'assets/ism-frontend.css',
		[],
		ISM_VERSION
	);
}

/**
 * Render the [restaurant_menu] shortcode.
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML output.
 */
function ism_render_shortcode( array $atts ): string {
	$atts = shortcode_atts(
		[
			'category'      => '',
			'layout'        => 'classic',
			'columns'       => 2,
			'show_icons'    => 'true',
			'featured_only' => 'false',
		],
		$atts,
		'restaurant_menu'
	);

	$layout = in_array( $atts['layout'], [ 'classic', 'image', 'grid' ], true )
		? $atts['layout']
		: 'classic';

	$columns = (int) $atts['columns'];
	if ( ! in_array( $columns, [ 1, 2, 3 ], true ) ) {
		$columns = 2;
	}

	$show_icons    = in_array( $atts['show_icons'], [ 'true', '1', 'yes' ], true );
	$featured_only = in_array( $atts['featured_only'], [ 'true', '1', 'yes' ], true );

	$query_args = [
		'post_type'      => 'ism_menu_item',
		'posts_per_page' => -1,
		'post_status'    => 'publish',
		'orderby'        => 'title',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	];

	if ( $atts['category'] ) {
		$query_args['tax_query'] = [
			[
				'taxonomy' => 'ism_menu_category',
				'field'    => 'slug',
				'terms'    => sanitize_key( $atts['category'] ),
			],
		];
	}

	if ( $featured_only ) {
		$query_args['meta_query'] = [
			[
				'key'     => 'ism_is_featured',
				'value'   => '1',
				'compare' => '=',
			],
		];
	}

	$query = new WP_Query( $query_args );

	if ( ! $query->have_posts() ) {
		return '<p class="ism-no-items">' . esc_html__( 'No menu items found.', 'iron-skillet-menu' ) . '</p>';
	}

	// Group posts by their first category term.
	$grouped     = [];
	$term_order  = [];
	$uncategorized_ids = [];

	while ( $query->have_posts() ) {
		$query->the_post();
		$post_id    = get_the_ID();
		$post_terms = get_the_terms( $post_id, 'ism_menu_category' );

		if ( ! empty( $post_terms ) && ! is_wp_error( $post_terms ) ) {
			// Use the first term as primary category grouping.
			$primary = $post_terms[0];
			if ( ! isset( $grouped[ $primary->term_id ] ) ) {
				$grouped[ $primary->term_id ]    = [];
				$term_order[ $primary->term_id ] = $primary;
			}
			$grouped[ $primary->term_id ][] = $post_id;
		} else {
			$uncategorized_ids[] = $post_id;
		}
	}
	wp_reset_postdata();

	// Append uncategorized items.
	if ( $uncategorized_ids ) {
		$grouped[0]   = $uncategorized_ids;
		$term_order[0] = (object) [
			'term_id' => 0,
			'name'    => __( 'Other', 'iron-skillet-menu' ),
		];
	}

	// Enqueue frontend styles now that we know the shortcode rendered.
	wp_enqueue_style( 'ism-frontend' );

	// Collect all item IDs for schema output.
	$all_ids = [];
	foreach ( $grouped as $ids ) {
		foreach ( $ids as $id ) {
			if ( ! in_array( $id, $all_ids, true ) ) {
				$all_ids[] = $id;
			}
		}
	}

	ob_start();

	// Output JSON-LD schema for each item.
	foreach ( $all_ids as $item_id ) {
		ism_output_item_schema( $item_id );
	}

	$wrapper_classes = implode( ' ', [
		'ism-menu',
		'ism-layout-' . esc_attr( $layout ),
		'ism-columns-' . $columns,
	] );

	echo '<div class="' . esc_attr( $wrapper_classes ) . '">';

	foreach ( $term_order as $term_id => $term ) {
		if ( empty( $grouped[ $term_id ] ) ) {
			continue;
		}

		echo '<div class="ism-category">';
		echo '<h2 class="ism-category-name">' . esc_html( $term->name ) . '</h2>';
		echo '<div class="ism-items">';

		foreach ( $grouped[ $term_id ] as $item_id ) {
			ism_render_menu_item( $item_id, $layout, $show_icons );
		}

		echo '</div>';
		echo '</div>';
	}

	echo '</div>';

	return ob_get_clean();
}

/**
 * Render a single menu item card.
 *
 * @param int    $item_id    Post ID.
 * @param string $layout     Layout style (classic, image, grid).
 * @param bool   $show_icons Whether to show dietary icons.
 */
function ism_render_menu_item( int $item_id, string $layout, bool $show_icons ): void {
	$post        = get_post( $item_id );
	$title       = get_the_title( $item_id );
	$excerpt     = wp_trim_words( get_the_excerpt( $post ), 20 );
	$price       = get_post_meta( $item_id, 'ism_price', true );
	$sale_price  = get_post_meta( $item_id, 'ism_sale_price', true );
	$is_featured = (bool) get_post_meta( $item_id, 'ism_is_featured', true );
	$flags       = get_post_meta( $item_id, 'ism_dietary_flags', true );

	if ( ! is_array( $flags ) ) {
		$flags = [];
	}

	$has_thumbnail = has_post_thumbnail( $item_id );
	$show_thumbnail = $has_thumbnail && in_array( $layout, [ 'image', 'grid' ], true );

	$item_classes = [ 'ism-item' ];
	if ( $is_featured ) {
		$item_classes[] = 'ism-item--featured';
	}
	if ( $show_thumbnail ) {
		$item_classes[] = 'ism-item--has-thumbnail';
	}

	echo '<div class="' . esc_attr( implode( ' ', $item_classes ) ) . '">';

	if ( $show_thumbnail ) {
		echo '<div class="ism-item__thumbnail">';
		echo get_the_post_thumbnail( $item_id, 'medium', [ 'class' => 'ism-thumbnail-img', 'loading' => 'lazy' ] );
		echo '</div>';
	}

	echo '<div class="ism-item__content">';

	// Header: title + featured badge.
	echo '<div class="ism-item__header">';
	echo '<h3 class="ism-item__title">' . esc_html( $title ) . '</h3>';
	if ( $is_featured ) {
		echo '<span class="ism-badge ism-badge--special">' . esc_html__( 'Special', 'iron-skillet-menu' ) . '</span>';
	}
	echo '</div>';

	// Description excerpt.
	if ( $excerpt ) {
		echo '<p class="ism-item__description">' . esc_html( $excerpt ) . '</p>';
	}

	// Footer: price + dietary icons.
	echo '<div class="ism-item__footer">';

	// Price.
	echo '<div class="ism-item__price">';
	$has_sale = $sale_price !== '' && $sale_price !== false && null !== $sale_price && (float) $sale_price < (float) $price;
	if ( $has_sale ) {
		echo '<span class="ism-price ism-price--sale">$' . esc_html( number_format( (float) $sale_price, 2 ) ) . '</span>';
		echo '<span class="ism-price ism-price--regular ism-price--struck">$' . esc_html( number_format( (float) $price, 2 ) ) . '</span>';
	} elseif ( '' !== $price && false !== $price ) {
		echo '<span class="ism-price ism-price--regular">$' . esc_html( number_format( (float) $price, 2 ) ) . '</span>';
	}
	echo '</div>';

	// Dietary icons.
	if ( $show_icons && ! empty( $flags ) ) {
		$icons      = ism_get_dietary_icons();
		$flag_labels = ism_get_dietary_flags();

		echo '<div class="ism-item__dietary">';
		foreach ( $flags as $flag ) {
			if ( ! isset( $icons[ $flag ] ) ) {
				continue;
			}
			$label = $flag_labels[ $flag ] ?? $flag;
			printf(
				'<span class="ism-dietary-icon" title="%s" aria-label="%s" role="img">%s</span>',
				esc_attr( $label ),
				esc_attr( $label ),
				esc_html( $icons[ $flag ] )
			);
		}
		echo '</div>';
	}

	echo '</div>'; // .ism-item__footer
	echo '</div>'; // .ism-item__content
	echo '</div>'; // .ism-item
}
