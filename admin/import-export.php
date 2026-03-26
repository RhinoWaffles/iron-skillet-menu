<?php
/**
 * Admin Import/Export page for Iron Skillet Menu.
 *
 * Registered under Tools > ISM Import/Export.
 *
 * @package IronSkilletMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'ism_add_import_export_page' );
add_action( 'admin_init', 'ism_handle_early_export' );

/**
 * Register the Tools sub-menu page.
 */
function ism_add_import_export_page(): void {
	add_management_page(
		__( 'ISM Import / Export', 'iron-skillet-menu' ),
		__( 'ISM Import / Export', 'iron-skillet-menu' ),
		'manage_options',
		'ism-import-export',
		'ism_render_import_export_page'
	);
}

/**
 * Handle CSV export early (before any output) so we can send download headers.
 */
function ism_handle_early_export(): void {
	if ( ! isset( $_POST['ism_action'] ) || 'export' !== $_POST['ism_action'] ) {
		return;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( ! check_admin_referer( 'ism_export', 'ism_export_nonce' ) ) {
		return;
	}

	$category_slug = isset( $_POST['ism_export_category'] )
		? sanitize_key( $_POST['ism_export_category'] )
		: '';

	$featured_only = isset( $_POST['ism_export_featured'] ) && '1' === $_POST['ism_export_featured'];

	ism_export_csv( $category_slug, $featured_only );
	// ism_export_csv() exits after streaming.
}

/**
 * Render the full Import / Export admin page.
 */
function ism_render_import_export_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'iron-skillet-menu' ) );
	}

	wp_enqueue_style(
		'ism-admin',
		ISM_PLUGIN_URL . 'admin/admin.css',
		[],
		ISM_VERSION
	);

	$active_tab = isset( $_GET['tab'] ) && 'export' === $_GET['tab'] ? 'export' : 'import';

	// -----------------------------------------------------------------------
	// Handle import steps.
	// -----------------------------------------------------------------------
	$import_step    = 'upload'; // upload | map | results
	$csv_data       = null;
	$map_key        = '';
	$upload_error   = '';
	$import_results = null;

	if ( 'import' === $active_tab ) {

		// Step: file has been uploaded — store it and move to mapper.
		if ( isset( $_POST['ism_action'] ) && 'upload_csv' === $_POST['ism_action'] ) {
			if ( check_admin_referer( 'ism_upload_csv', 'ism_upload_nonce' ) ) {
				if ( ! empty( $_FILES['ism_csv']['tmp_name'] ) ) {
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
					$result = ism_handle_csv_upload( $_FILES['ism_csv'] );
					if ( is_wp_error( $result ) ) {
						$upload_error = $result->get_error_message();
						$import_step  = 'upload';
					} else {
						$map_key     = $result['key'];
						$csv_data    = $result['data'];
						$import_step = 'map';
					}
				} else {
					$upload_error = __( 'No file selected.', 'iron-skillet-menu' );
					$import_step  = 'upload';
				}
			}
		}

		// Step: user submitted the column mapping — run the import.
		if ( isset( $_POST['ism_action'] ) && 'do_import' === $_POST['ism_action'] ) {
			if ( check_admin_referer( 'ism_do_import', 'ism_import_nonce' ) ) {
				$map_key  = isset( $_POST['ism_map_key'] ) ? sanitize_text_field( wp_unslash( $_POST['ism_map_key'] ) ) : '';
				$csv_data = get_transient( $map_key );

				if ( false === $csv_data ) {
					$upload_error = __( 'Session expired. Please re-upload the CSV.', 'iron-skillet-menu' );
					$import_step  = 'upload';
				} else {
					// Sanitize the column map.
					$raw_map    = isset( $_POST['ism_col_map'] ) ? (array) $_POST['ism_col_map'] : [];
					$column_map = [];
					$valid_fields = array_keys( ism_get_csv_field_options() );
					foreach ( $raw_map as $col_idx => $field_key ) {
						$col_idx   = absint( $col_idx );
						$field_key = sanitize_key( $field_key );
						if ( '' === $field_key || in_array( $field_key, $valid_fields, true ) ) {
							$column_map[ $col_idx ] = $field_key;
						}
					}

					$duplicate_handling = isset( $_POST['ism_duplicate'] ) && 'overwrite' === $_POST['ism_duplicate']
						? 'overwrite'
						: 'skip';

					$import_results = ism_process_import( $csv_data, $column_map, $duplicate_handling );
					delete_transient( $map_key );
					$import_step = 'results';
				}
			}
		}

		// Step: retrieve existing CSV data from transient (re-show mapper after page reload).
		if ( 'map' !== $import_step && 'results' !== $import_step ) {
			$map_key_get = isset( $_GET['ism_map_key'] )
				? sanitize_text_field( wp_unslash( $_GET['ism_map_key'] ) )
				: '';

			if ( $map_key_get ) {
				$transient_data = get_transient( $map_key_get );
				if ( false !== $transient_data ) {
					$map_key     = $map_key_get;
					$csv_data    = $transient_data;
					$import_step = 'map';
				}
			}
		}
	}

	?>
	<div class="wrap ism-import-export-page">
		<h1><?php esc_html_e( 'ISM Import / Export', 'iron-skillet-menu' ); ?></h1>

		<nav class="nav-tab-wrapper">
			<a
				href="<?php echo esc_url( admin_url( 'tools.php?page=ism-import-export&tab=import' ) ); ?>"
				class="nav-tab <?php echo 'import' === $active_tab ? 'nav-tab-active' : ''; ?>"
			>
				<?php esc_html_e( 'Import', 'iron-skillet-menu' ); ?>
			</a>
			<a
				href="<?php echo esc_url( admin_url( 'tools.php?page=ism-import-export&tab=export' ) ); ?>"
				class="nav-tab <?php echo 'export' === $active_tab ? 'nav-tab-active' : ''; ?>"
			>
				<?php esc_html_e( 'Export', 'iron-skillet-menu' ); ?>
			</a>
		</nav>

		<div class="ism-tab-content">

			<?php if ( 'import' === $active_tab ) : ?>
				<?php ism_render_import_tab( $import_step, $csv_data, $map_key, $upload_error, $import_results ); ?>
			<?php else : ?>
				<?php ism_render_export_tab(); ?>
			<?php endif; ?>

		</div>
	</div>
	<?php
}

// -------------------------------------------------------------------------
// Import tab rendering
// -------------------------------------------------------------------------

/**
 * Render the Import tab content based on the current step.
 *
 * @param string     $step           Current step: upload|map|results.
 * @param array|null $csv_data       Parsed CSV rows.
 * @param string     $map_key        Transient key for stored CSV data.
 * @param string     $upload_error   Error message if upload failed.
 * @param array|null $import_results Results array from ism_process_import().
 */
function ism_render_import_tab(
	string $step,
	?array $csv_data,
	string $map_key,
	string $upload_error,
	?array $import_results
): void {
	if ( $upload_error ) {
		echo '<div class="notice notice-error"><p>' . esc_html( $upload_error ) . '</p></div>';
	}

	match ( $step ) {
		'map'     => ism_render_column_mapper( $csv_data, $map_key ),
		'results' => ism_render_import_results( $import_results ),
		default   => ism_render_upload_form(),
	};
}

/**
 * Render the initial CSV file upload form.
 */
function ism_render_upload_form(): void {
	?>
	<div class="ism-card">
		<h2><?php esc_html_e( 'Upload CSV File', 'iron-skillet-menu' ); ?></h2>
		<p><?php esc_html_e( 'Upload a CSV file to import menu items. After upload, you will map the columns to the correct fields.', 'iron-skillet-menu' ); ?></p>

		<p><strong><?php esc_html_e( 'Expected columns:', 'iron-skillet-menu' ); ?></strong><br>
		<code>Item Name, Category, Price, Sale Price, Description, Calories, Allergens, Featured, Dietary Flags</code></p>

		<form method="post" enctype="multipart/form-data">
			<?php wp_nonce_field( 'ism_upload_csv', 'ism_upload_nonce' ); ?>
			<input type="hidden" name="ism_action" value="upload_csv" />

			<table class="form-table">
				<tr>
					<th scope="row">
						<label for="ism_csv"><?php esc_html_e( 'CSV File', 'iron-skillet-menu' ); ?></label>
					</th>
					<td>
						<input type="file" id="ism_csv" name="ism_csv" accept=".csv" required />
						<p class="description"><?php esc_html_e( 'Maximum file size: 2MB. UTF-8 encoding recommended.', 'iron-skillet-menu' ); ?></p>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Upload and Continue', 'iron-skillet-menu' ), 'primary', 'submit', false ); ?>
		</form>
	</div>
	<?php
}

/**
 * Render the column mapper step.
 *
 * @param array  $csv_data Parsed CSV rows.
 * @param string $map_key  Transient key for this CSV session.
 */
function ism_render_column_mapper( array $csv_data, string $map_key ): void {
	$headers      = $csv_data[0] ?? [];
	$preview_rows = array_slice( $csv_data, 1, 3 );
	$auto_map     = ism_auto_detect_column_map( $headers );
	$field_opts   = ism_get_csv_field_options();

	// Build field_to_col from auto_map for preview count.
	$field_to_col_preview = [];
	foreach ( $auto_map as $col_idx => $field_key ) {
		if ( $field_key ) {
			$field_to_col_preview[ $field_key ] = $col_idx;
		}
	}
	$preview_counts = isset( $field_to_col_preview['name'] )
		? ism_get_import_preview_counts( $csv_data, $field_to_col_preview )
		: null;

	?>
	<div class="ism-card">
		<h2><?php esc_html_e( 'Map CSV Columns to Fields', 'iron-skillet-menu' ); ?></h2>
		<p><?php esc_html_e( 'Match each column in your CSV file to the corresponding menu item field. Columns you do not want to import can be left as "Ignore".', 'iron-skillet-menu' ); ?></p>

		<?php if ( $preview_counts ) : ?>
			<div class="ism-preview-summary notice notice-info inline">
				<p>
					<?php
					printf(
						/* translators: 1: item count, 2: new category count */
						esc_html__( 'Preview: %1$d items found. %2$d new categories will be created.', 'iron-skillet-menu' ),
						(int) $preview_counts['items'],
						(int) $preview_counts['categories_new']
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<form method="post">
			<?php wp_nonce_field( 'ism_do_import', 'ism_import_nonce' ); ?>
			<input type="hidden" name="ism_action" value="do_import" />
			<input type="hidden" name="ism_map_key" value="<?php echo esc_attr( $map_key ); ?>" />

			<div class="ism-mapper-table-wrap">
				<table class="ism-mapper-table widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'CSV Column', 'iron-skillet-menu' ); ?></th>
							<th><?php esc_html_e( 'Maps to Field', 'iron-skillet-menu' ); ?></th>
							<?php for ( $i = 0, $max = count( $preview_rows ); $i < $max; $i++ ) : ?>
								<th>
									<?php
									/* translators: %d: preview row number */
									printf( esc_html__( 'Preview Row %d', 'iron-skillet-menu' ), $i + 1 );
									?>
								</th>
							<?php endfor; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $headers as $col_idx => $header ) : ?>
							<tr>
								<td class="ism-col-name">
									<strong><?php echo esc_html( $header ); ?></strong>
									<small>(<?php
										/* translators: %d: column number */
										printf( esc_html__( 'Column %d', 'iron-skillet-menu' ), $col_idx + 1 );
									?>)</small>
								</td>
								<td class="ism-col-map">
									<select name="ism_col_map[<?php echo (int) $col_idx; ?>]" class="ism-field-select">
										<option value="">— <?php esc_html_e( 'Ignore', 'iron-skillet-menu' ); ?> —</option>
										<?php foreach ( $field_opts as $field_key => $field_label ) : ?>
											<option
												value="<?php echo esc_attr( $field_key ); ?>"
												<?php selected( $auto_map[ $col_idx ] ?? '', $field_key ); ?>
											>
												<?php echo esc_html( $field_label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
								<?php foreach ( $preview_rows as $preview_row ) : ?>
									<td class="ism-col-preview">
										<?php echo esc_html( $preview_row[ $col_idx ] ?? '' ); ?>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<h3><?php esc_html_e( 'Duplicate Handling', 'iron-skillet-menu' ); ?></h3>
			<p><?php esc_html_e( 'When an item with the same title already exists:', 'iron-skillet-menu' ); ?></p>
			<fieldset>
				<label>
					<input type="radio" name="ism_duplicate" value="skip" checked />
					<?php esc_html_e( 'Skip — leave existing item unchanged', 'iron-skillet-menu' ); ?>
				</label><br>
				<label>
					<input type="radio" name="ism_duplicate" value="overwrite" />
					<?php esc_html_e( 'Overwrite — update the existing item with CSV data', 'iron-skillet-menu' ); ?>
				</label>
			</fieldset>

			<div class="ism-form-actions">
				<?php submit_button( __( 'Import Items', 'iron-skillet-menu' ), 'primary', 'submit', false ); ?>
				<a
					href="<?php echo esc_url( admin_url( 'tools.php?page=ism-import-export&tab=import' ) ); ?>"
					class="button"
				>
					<?php esc_html_e( 'Cancel', 'iron-skillet-menu' ); ?>
				</a>
			</div>
		</form>
	</div>
	<?php
}

/**
 * Render the import results screen.
 *
 * @param array $results Results array from ism_process_import().
 */
function ism_render_import_results( array $results ): void {
	$has_errors = ! empty( $results['errors'] );
	?>
	<div class="ism-card">
		<h2><?php esc_html_e( 'Import Complete', 'iron-skillet-menu' ); ?></h2>

		<div class="ism-results-summary <?php echo $has_errors ? 'ism-has-errors' : 'ism-success'; ?>">
			<p>
				<?php
				printf(
					/* translators: 1: imported count, 2: skipped count */
					esc_html__( '%1$d items imported, %2$d skipped.', 'iron-skillet-menu' ),
					(int) $results['imported'],
					(int) $results['skipped']
				);
				?>
			</p>
			<?php if ( $has_errors ) : ?>
				<p><?php printf( esc_html__( '%d errors occurred:', 'iron-skillet-menu' ), count( $results['errors'] ) ); ?></p>
				<ul class="ism-error-list">
					<?php foreach ( $results['errors'] as $error ) : ?>
						<li><?php echo esc_html( $error ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>

		<div class="ism-form-actions">
			<a
				href="<?php echo esc_url( admin_url( 'edit.php?post_type=ism_menu_item' ) ); ?>"
				class="button button-primary"
			>
				<?php esc_html_e( 'View Menu Items', 'iron-skillet-menu' ); ?>
			</a>
			<a
				href="<?php echo esc_url( admin_url( 'tools.php?page=ism-import-export&tab=import' ) ); ?>"
				class="button"
			>
				<?php esc_html_e( 'Import Another File', 'iron-skillet-menu' ); ?>
			</a>
		</div>
	</div>
	<?php
}

// -------------------------------------------------------------------------
// Export tab rendering
// -------------------------------------------------------------------------

/**
 * Render the Export tab content.
 */
function ism_render_export_tab(): void {
	// Get all categories for the dropdown.
	$categories = get_terms( [
		'taxonomy'   => 'ism_menu_category',
		'hide_empty' => false,
	] );
	?>
	<div class="ism-card">
		<h2><?php esc_html_e( 'Export Menu Items to CSV', 'iron-skillet-menu' ); ?></h2>
		<p><?php esc_html_e( 'Download your menu items as a CSV file. You can filter by category or export featured items only.', 'iron-skillet-menu' ); ?></p>

		<form method="post">
			<?php wp_nonce_field( 'ism_export', 'ism_export_nonce' ); ?>
			<input type="hidden" name="ism_action" value="export" />

			<table class="form-table">
				<tr>
					<th scope="row">
						<label for="ism_export_category"><?php esc_html_e( 'Category', 'iron-skillet-menu' ); ?></label>
					</th>
					<td>
						<select id="ism_export_category" name="ism_export_category">
							<option value=""><?php esc_html_e( 'All Categories', 'iron-skillet-menu' ); ?></option>
							<?php if ( ! is_wp_error( $categories ) && $categories ) : ?>
								<?php foreach ( $categories as $term ) : ?>
									<option value="<?php echo esc_attr( $term->slug ); ?>">
										<?php echo esc_html( $term->name ); ?>
									</option>
								<?php endforeach; ?>
							<?php endif; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Filter', 'iron-skillet-menu' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="ism_export_featured" value="1" />
							<?php esc_html_e( 'Export featured items only', 'iron-skillet-menu' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Download CSV', 'iron-skillet-menu' ), 'primary', 'submit', false ); ?>
		</form>
	</div>

	<div class="ism-card">
		<h3><?php esc_html_e( 'CSV Column Format', 'iron-skillet-menu' ); ?></h3>
		<p><?php esc_html_e( 'The exported file will contain these columns:', 'iron-skillet-menu' ); ?></p>
		<code>Item Name, Category, Price, Sale Price, Description, Calories, Allergens, Featured, Dietary Flags</code>
		<p class="description"><?php esc_html_e( 'Dietary Flags are exported as a comma-separated string (e.g. "vegetarian, gluten-free"). Featured is exported as "yes" or "no".', 'iron-skillet-menu' ); ?></p>
	</div>
	<?php
}
