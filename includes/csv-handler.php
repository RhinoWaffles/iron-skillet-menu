<?php
/**
 * CSV Import and Export logic for Iron Skillet Menu.
 *
 * @package IronSkilletMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// -------------------------------------------------------------------------
// IMPORT
// -------------------------------------------------------------------------

/**
 * Returns the list of importable field keys and their human-readable labels.
 *
 * @return array<string, string>
 */
function ism_get_csv_field_options(): array {
	return [
		'name'          => __( 'Item Name', 'iron-skillet-menu' ),
		'category'      => __( 'Category', 'iron-skillet-menu' ),
		'price'         => __( 'Price', 'iron-skillet-menu' ),
		'sale_price'    => __( 'Sale Price', 'iron-skillet-menu' ),
		'description'   => __( 'Description', 'iron-skillet-menu' ),
		'calories'      => __( 'Calories', 'iron-skillet-menu' ),
		'allergens'     => __( 'Allergens', 'iron-skillet-menu' ),
		'featured'      => __( 'Featured (yes/no)', 'iron-skillet-menu' ),
		'dietary_flags' => __( 'Dietary Flags (comma-separated)', 'iron-skillet-menu' ),
	];
}

/**
 * Parse an uploaded CSV file and store the data in a transient.
 * Returns an array with 'key' and 'data' on success, or WP_Error on failure.
 *
 * @param array $file $_FILES array entry.
 * @return array|WP_Error
 */
function ism_handle_csv_upload( array $file ): array|WP_Error {
	if ( ! isset( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return new WP_Error( 'upload_error', __( 'File upload failed.', 'iron-skillet-menu' ) );
	}

	$ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
	if ( 'csv' !== $ext ) {
		return new WP_Error( 'bad_file', __( 'Only .csv files are accepted.', 'iron-skillet-menu' ) );
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$raw = file_get_contents( $file['tmp_name'] );
	if ( false === $raw ) {
		return new WP_Error( 'read_error', __( 'Could not read the uploaded file.', 'iron-skillet-menu' ) );
	}

	// Detect and strip BOM.
	if ( str_starts_with( $raw, "\xEF\xBB\xBF" ) ) {
		$raw = substr( $raw, 3 );
	}

	$lines = str_getcsv( $raw, "\n" );
	$rows  = [];
	foreach ( $lines as $line ) {
		if ( '' === trim( $line ) ) {
			continue;
		}
		$rows[] = str_getcsv( $line );
	}

	if ( count( $rows ) < 2 ) {
		return new WP_Error( 'empty_csv', __( 'The CSV file is empty or has no data rows.', 'iron-skillet-menu' ) );
	}

	$key = 'ism_csv_' . wp_generate_uuid4();
	set_transient( $key, $rows, HOUR_IN_SECONDS );

	return [
		'key'  => $key,
		'data' => $rows,
	];
}

/**
 * Try to auto-detect a field mapping from CSV header names.
 *
 * @param array $headers Array of CSV column header strings.
 * @return array<int, string> Column index => field key (or empty string).
 */
function ism_auto_detect_column_map( array $headers ): array {
	$map = [];

	$synonyms = [
		'name'          => [ 'item name', 'name', 'title', 'item' ],
		'category'      => [ 'category', 'cat', 'section', 'group' ],
		'price'         => [ 'price', 'regular price', 'cost' ],
		'sale_price'    => [ 'sale price', 'sale', 'special price', 'discount price' ],
		'description'   => [ 'description', 'desc', 'details', 'about' ],
		'calories'      => [ 'calories', 'cals', 'kcal', 'cal' ],
		'allergens'     => [ 'allergens', 'allergen', 'allergy', 'allergies' ],
		'featured'      => [ 'featured', 'special', 'is featured', 'feature' ],
		'dietary_flags' => [ 'dietary flags', 'dietary', 'diet', 'flags', 'dietary info' ],
	];

	foreach ( $headers as $idx => $header ) {
		$lower      = strtolower( trim( $header ) );
		$map[ $idx ] = '';

		foreach ( $synonyms as $field => $aliases ) {
			if ( in_array( $lower, $aliases, true ) ) {
				$map[ $idx ] = $field;
				break;
			}
		}
	}

	return $map;
}

/**
 * Process a full CSV import.
 *
 * @param array  $rows               Parsed CSV rows (first row = headers).
 * @param array  $column_map         Map of column_index => field_key.
 * @param string $duplicate_handling 'skip' or 'overwrite'.
 * @return array{ imported: int, skipped: int, errors: string[] }
 */
function ism_process_import( array $rows, array $column_map, string $duplicate_handling ): array {
	$results = [
		'imported' => 0,
		'skipped'  => 0,
		'errors'   => [],
	];

	// Skip the header row.
	$data_rows = array_slice( $rows, 1 );

	// Flip so we can look up by field key.
	$field_to_col = [];
	foreach ( $column_map as $col_idx => $field_key ) {
		$col_idx   = (int) $col_idx;
		$field_key = sanitize_key( $field_key );
		if ( $field_key && 'ignore' !== $field_key ) {
			$field_to_col[ $field_key ] = $col_idx;
		}
	}

	if ( ! isset( $field_to_col['name'] ) ) {
		$results['errors'][] = __( 'Import requires an "Item Name" column to be mapped.', 'iron-skillet-menu' );
		return $results;
	}

	$row_number = 2; // Starts at 2 because row 1 is headers.
	foreach ( $data_rows as $row ) {
		if ( empty( array_filter( $row ) ) ) {
			$row_number++;
			continue;
		}

		$result = ism_import_single_row( $row, $field_to_col, $duplicate_handling );

		if ( true === $result ) {
			$results['imported']++;
		} elseif ( 'skipped' === $result ) {
			$results['skipped']++;
		} else {
			/* translators: 1: row number, 2: error message */
			$results['errors'][] = sprintf( __( 'Row %1$d: %2$s', 'iron-skillet-menu' ), $row_number, $result );
		}

		$row_number++;
	}

	return $results;
}

/**
 * Import a single CSV row into a menu item post.
 *
 * @param array  $row                The CSV row array.
 * @param array  $field_to_col       Map of field_key => column_index.
 * @param string $duplicate_handling 'skip' or 'overwrite'.
 * @return true|string true on success, 'skipped' if skipped, error string on failure.
 */
function ism_import_single_row( array $row, array $field_to_col, string $duplicate_handling ): mixed {
	/**
	 * Helper to get a cell value from the row.
	 *
	 * @param string $field Field key.
	 * @return string
	 */
	$get = static function ( string $field ) use ( $row, $field_to_col ): string {
		if ( ! isset( $field_to_col[ $field ] ) ) {
			return '';
		}
		return trim( $row[ $field_to_col[ $field ] ] ?? '' );
	};

	$name = $get( 'name' );
	if ( '' === $name ) {
		return __( 'Item name is empty.', 'iron-skillet-menu' );
	}

	// Check for an existing post with this title.
	$existing = get_page_by_title( $name, OBJECT, 'ism_menu_item' );

	if ( $existing ) {
		if ( 'skip' === $duplicate_handling ) {
			return 'skipped';
		}
		// Overwrite: update the existing post.
		$post_id = $existing->ID;
		wp_update_post( [
			'ID'           => $post_id,
			'post_title'   => $name,
			'post_content' => $get( 'description' ),
			'post_status'  => 'publish',
		] );
	} else {
		// Insert new post.
		$post_id = wp_insert_post( [
			'post_type'    => 'ism_menu_item',
			'post_title'   => $name,
			'post_content' => $get( 'description' ),
			'post_status'  => 'publish',
		] );

		if ( is_wp_error( $post_id ) ) {
			return $post_id->get_error_message();
		}
	}

	// Assign category.
	$category_name = $get( 'category' );
	if ( $category_name ) {
		$term = ism_get_or_create_term( $category_name );
		if ( ! is_wp_error( $term ) ) {
			wp_set_object_terms( $post_id, $term['term_id'], 'ism_menu_category' );
		}
	}

	// Meta fields.
	$price = $get( 'price' );
	if ( '' !== $price ) {
		update_post_meta( $post_id, 'ism_price', (float) $price );
	}

	$sale_price = $get( 'sale_price' );
	if ( '' !== $sale_price ) {
		update_post_meta( $post_id, 'ism_sale_price', (float) $sale_price );
	} else {
		delete_post_meta( $post_id, 'ism_sale_price' );
	}

	$calories = $get( 'calories' );
	if ( '' !== $calories ) {
		update_post_meta( $post_id, 'ism_calories', absint( $calories ) );
	}

	$allergens = $get( 'allergens' );
	if ( '' !== $allergens ) {
		update_post_meta( $post_id, 'ism_allergens', sanitize_text_field( $allergens ) );
	}

	// Featured: treat "yes", "1", "true" as true.
	$featured_raw = strtolower( $get( 'featured' ) );
	$is_featured  = in_array( $featured_raw, [ 'yes', '1', 'true' ], true );
	update_post_meta( $post_id, 'ism_is_featured', $is_featured );

	// Dietary flags: comma-separated values.
	$flags_raw    = $get( 'dietary_flags' );
	$valid_flags  = array_keys( ism_get_dietary_flags() );
	$parsed_flags = [];
	if ( '' !== $flags_raw ) {
		$raw_items = array_map( 'trim', explode( ',', strtolower( $flags_raw ) ) );
		foreach ( $raw_items as $item ) {
			// Normalize common variants.
			$item = str_replace( [ ' ', '_' ], '-', $item );
			if ( in_array( $item, $valid_flags, true ) ) {
				$parsed_flags[] = $item;
			}
		}
	}
	update_post_meta( $post_id, 'ism_dietary_flags', $parsed_flags );

	return true;
}

/**
 * Find an existing term by name or create it.
 *
 * @param string $name Term name.
 * @return array|WP_Error Term array or WP_Error.
 */
function ism_get_or_create_term( string $name ): array|WP_Error {
	$existing = get_term_by( 'name', $name, 'ism_menu_category' );
	if ( $existing ) {
		return [ 'term_id' => $existing->term_id ];
	}

	$result = wp_insert_term( $name, 'ism_menu_category' );
	return $result;
}

/**
 * Count categories that would be created during an import.
 *
 * @param array $rows       Parsed CSV rows (first = headers).
 * @param array $field_to_col Map of field_key => column_index.
 * @return array{ items: int, categories_new: int }
 */
function ism_get_import_preview_counts( array $rows, array $field_to_col ): array {
	$item_count   = 0;
	$new_cats     = [];
	$data_rows    = array_slice( $rows, 1 );

	$cat_col = $field_to_col['category'] ?? null;

	foreach ( $data_rows as $row ) {
		if ( empty( array_filter( $row ) ) ) {
			continue;
		}

		$name = trim( $row[ $field_to_col['name'] ] ?? '' );
		if ( '' === $name ) {
			continue;
		}

		$item_count++;

		if ( null !== $cat_col ) {
			$cat_name = trim( $row[ $cat_col ] ?? '' );
			if ( $cat_name && ! get_term_by( 'name', $cat_name, 'ism_menu_category' ) ) {
				$new_cats[ $cat_name ] = true;
			}
		}
	}

	return [
		'items'          => $item_count,
		'categories_new' => count( $new_cats ),
	];
}

// -------------------------------------------------------------------------
// EXPORT
// -------------------------------------------------------------------------

/**
 * Generate and stream a CSV export of menu items.
 * Sends headers and exits — call only before any output.
 *
 * @param string $category_slug Limit to a category slug, or '' for all.
 * @param bool   $featured_only Only export featured items.
 */
function ism_export_csv( string $category_slug = '', bool $featured_only = false ): void {
	$query_args = [
		'post_type'      => 'ism_menu_item',
		'posts_per_page' => -1,
		'post_status'    => 'publish',
		'orderby'        => 'title',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	];

	if ( $category_slug ) {
		$query_args['tax_query'] = [
			[
				'taxonomy' => 'ism_menu_category',
				'field'    => 'slug',
				'terms'    => $category_slug,
			],
		];
	}

	if ( $featured_only ) {
		$query_args['meta_query'] = [
			[
				'key'   => 'ism_is_featured',
				'value' => '1',
			],
		];
	}

	$items = get_posts( $query_args );

	$filename = 'iron-skillet-menu-export-' . gmdate( 'Y-m-d' ) . '.csv';

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	header( 'Pragma: no-cache' );
	header( 'Expires: 0' );

	$output = fopen( 'php://output', 'w' );

	// BOM for Excel UTF-8 compatibility.
	fputs( $output, "\xEF\xBB\xBF" );

	// Header row.
	fputcsv( $output, [
		'Item Name',
		'Category',
		'Price',
		'Sale Price',
		'Description',
		'Calories',
		'Allergens',
		'Featured',
		'Dietary Flags',
	] );

	foreach ( $items as $item ) {
		$post_id    = $item->ID;
		$price      = get_post_meta( $post_id, 'ism_price', true );
		$sale_price = get_post_meta( $post_id, 'ism_sale_price', true );
		$is_featured = (bool) get_post_meta( $post_id, 'ism_is_featured', true );
		$calories   = get_post_meta( $post_id, 'ism_calories', true );
		$allergens  = get_post_meta( $post_id, 'ism_allergens', true );
		$flags      = get_post_meta( $post_id, 'ism_dietary_flags', true );

		if ( ! is_array( $flags ) ) {
			$flags = [];
		}

		// Primary category name.
		$terms         = get_the_terms( $post_id, 'ism_menu_category' );
		$category_name = ( ! empty( $terms ) && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';

		fputcsv( $output, [
			get_the_title( $post_id ),
			$category_name,
			'' !== $price ? number_format( (float) $price, 2, '.', '' ) : '',
			'' !== $sale_price ? number_format( (float) $sale_price, 2, '.', '' ) : '',
			wp_strip_all_tags( $item->post_content ),
			'' !== $calories ? (int) $calories : '',
			$allergens,
			$is_featured ? 'yes' : 'no',
			implode( ', ', $flags ),
		] );
	}

	fclose( $output );
	exit;
}
