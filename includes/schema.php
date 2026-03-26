<?php
/**
 * Schema.org JSON-LD output for Iron Skillet Menu items.
 *
 * @package IronSkilletMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_head', 'ism_output_single_item_schema', 5 );

/**
 * Output JSON-LD schema on single ism_menu_item pages.
 */
function ism_output_single_item_schema(): void {
	if ( ! is_singular( 'ism_menu_item' ) ) {
		return;
	}

	$post_id = get_the_ID();
	if ( ! $post_id ) {
		return;
	}

	ism_output_item_schema( $post_id );
}

/**
 * Map dietary flag keys to schema.org diet URIs.
 *
 * @return array<string, string>
 */
function ism_get_schema_diet_map(): array {
	return [
		'vegetarian'  => 'https://schema.org/VegetarianDiet',
		'vegan'       => 'https://schema.org/VeganDiet',
		'gluten-free' => 'https://schema.org/GlutenFreeDiet',
		'kosher'      => 'https://schema.org/KosherDiet',
		'halal'       => 'https://schema.org/HalalDiet',
	];
}

/**
 * Build and echo the JSON-LD schema block for a single menu item post.
 *
 * @param int $post_id The post ID to output schema for.
 */
function ism_output_item_schema( int $post_id ): void {
	$post = get_post( $post_id );
	if ( ! $post || 'ism_menu_item' !== $post->post_type ) {
		return;
	}

	$title      = get_the_title( $post_id );
	$description = wp_strip_all_tags( get_the_excerpt( $post ) );
	$price      = get_post_meta( $post_id, 'ism_price', true );
	$sale_price = get_post_meta( $post_id, 'ism_sale_price', true );
	$flags      = get_post_meta( $post_id, 'ism_dietary_flags', true );

	if ( ! is_array( $flags ) ) {
		$flags = [];
	}

	// Determine the offered price (sale takes precedence).
	$offer_price = ( '' !== $sale_price && false !== $sale_price && (float) $sale_price < (float) $price )
		? (float) $sale_price
		: (float) $price;

	// Build suitable diets array using schema.org URIs.
	$diet_map       = ism_get_schema_diet_map();
	$suitable_diets = [];
	foreach ( $flags as $flag ) {
		if ( isset( $diet_map[ $flag ] ) ) {
			$suitable_diets[] = $diet_map[ $flag ];
		}
	}

	$schema = [
		'@context' => 'https://schema.org',
		'@type'    => 'MenuItem',
		'name'     => $title,
	];

	if ( $description ) {
		$schema['description'] = $description;
	}

	if ( $offer_price > 0 ) {
		$schema['offers'] = [
			'@type'         => 'Offer',
			'price'         => number_format( $offer_price, 2, '.', '' ),
			'priceCurrency' => 'USD',
		];
	}

	if ( ! empty( $suitable_diets ) ) {
		$schema['suitableForDiet'] = $suitable_diets;
	}

	// Add thumbnail image if present.
	$thumbnail_url = get_the_post_thumbnail_url( $post_id, 'full' );
	if ( $thumbnail_url ) {
		$schema['image'] = $thumbnail_url;
	}

	echo '<script type="application/ld+json">'
		. wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT )
		. '</script>' . "\n";
}
