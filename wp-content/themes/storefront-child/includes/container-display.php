<?php
/**
 * Display helpers for the container edit screen (Container Orders and Container Orders Prices boxes).
 *
 * Output only: nothing here changes a calculation or a saved value. Plan: docs/container-edit-page-redesign-plan.md.
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Severity of a site vs CSV difference, for display: match (0 at the displayed precision),
 * minor (up to $1.00 / 0.05 m2) or major. Visual triage only; any nonzero difference stays visible.
 *
 * @param float  $diff Difference as computed by the view (site - CSV).
 * @param string $unit 'usd' or 'sqm'.
 * @return string CSS class: diff-match, diff-minor or diff-major.
 */
function matrix_container_diff_severity($diff, $unit = 'usd')
{
	$minor_max = ($unit === 'sqm') ? 0.05 : 1.00;
	$abs = abs(round(floatval($diff), 2));

	if ($abs == 0) {
		return 'diff-match';
	}
	return ($abs <= $minor_max) ? 'diff-minor' : 'diff-major';
}

/**
 * Money for display: $1,234.50, -$0.31 written with a minus sign, +$0.08 when signed.
 *
 * @param float $value  Amount.
 * @param bool  $signed Show + for a positive amount (differences).
 * @return string
 */
function matrix_container_money($value, $signed = false)
{
	$value = round(floatval($value), 2);
	$text = '$' . number_format(abs($value), 2, '.', ',');

	if ($value < 0) {
		return '&minus;' . $text;
	}
	if ($signed && $value > 0) {
		return '+' . $text;
	}
	return $text;
}

/**
 * Signed number for display (SQM differences): +0.08, -0.31 written with a minus sign, 0.00.
 *
 * @param float $value    Number.
 * @param int   $decimals Decimals shown.
 * @return string
 */
function matrix_container_signed_number($value, $decimals = 2)
{
	$value = round(floatval($value), $decimals);
	$text = number_format(abs($value), $decimals, '.', ',');

	if ($value < 0) {
		return '&minus;' . $text;
	}
	if ($value > 0) {
		return '+' . $text;
	}
	return $text;
}

/**
 * CSV amount cell content: the value read from the invoice CSV as before, or a dash when the CSV has no line for it.
 *
 * @param mixed $value Value from csv_orders_invoice_array, null when missing.
 * @return string HTML.
 */
function matrix_container_csv_amount($value)
{
	if ($value === null || $value === '') {
		return '<span class="matrix-no-csv" title="No line for this item in the invoice CSV">&mdash;</span>';
	}
	return '$' . esc_html($value);
}

/**
 * Order status badge, WooCommerce style.
 *
 * @param string $status Status slug without wc- (pending, inproduction, ...).
 * @return string HTML.
 */
function matrix_container_status_badge($status)
{
	$status = (string) $status;
	if ($status === '') {
		return '';
	}
	$name = function_exists('wc_get_order_status_name') ? wc_get_order_status_name($status) : $status;

	return '<span class="matrix-status matrix-status-' . esc_attr(sanitize_html_class($status)) . '">' . esc_html($name) . '</span>';
}

/**
 * Whether the CSV has a value for this cell (a line was read for the item / order).
 *
 * @param mixed $value Value from a csv_orders_* array, null when missing.
 * @return bool
 */
function matrix_container_has_csv($value)
{
	if (is_array($value)) {
		return !empty($value);
	}
	return $value !== null && $value !== '';
}

/**
 * Class of a difference cell: its severity, or diff-nocsv when there is nothing to compare with
 * (the computed difference is then the full site amount, not a discrepancy).
 *
 * @param float  $diff    Difference as computed by the view.
 * @param bool   $has_csv Whether the CSV has a line for it.
 * @param string $unit    'usd' or 'sqm'.
 * @return string
 */
function matrix_container_diff_class($diff, $has_csv, $unit = 'usd')
{
	return $has_csv ? matrix_container_diff_severity($diff, $unit) : 'diff-nocsv';
}

/**
 * Text of a $ difference cell: the signed amount, or "No CSV" when there is nothing to compare with.
 *
 * @param float $diff    Difference as computed by the view.
 * @param bool  $has_csv Whether the CSV has a line for it.
 * @return string HTML.
 */
function matrix_container_diff_money($diff, $has_csv)
{
	if (!$has_csv) {
		return '<span class="matrix-no-csv">No CSV</span>';
	}
	return matrix_container_money($diff, true);
}

/**
 * Row classes for Container Orders Prices so that the items of one order share a background and the
 * orders alternate (white / grey), instead of a zebra per row. Call it for every row, in output order,
 * with the key of the order the row belongs to; the first row of each order also gets matrix-group-start.
 *
 * @param string $key Group key (container order or repair post ID; "extra-<order ID>" for CSV-only orders).
 * @return string CSS classes.
 */
function matrix_container_group_row_class($key)
{
	static $last_key = null;
	static $odd = false;

	$key = (string) $key;
	$start = false;
	if ($key !== $last_key) {
		$odd = !$odd;
		$last_key = $key;
		$start = true;
	}

	return ($odd ? 'matrix-group-odd' : 'matrix-group-even') . ($start ? ' matrix-group-start' : '');
}

/**
 * State of one container CSV for display: no file, uploaded but not read, read, or read from a file that is
 * no longer linked (containers reset before the invoice reset also deleted the figures).
 *
 * @param int    $container_id Container post ID.
 * @param string $path_key     Meta key of the uploaded file path.
 * @param array  $data_keys    Meta keys of the figures read from it.
 * @return array{state: string, label: string, file: string}
 */
function matrix_container_csv_state($container_id, $path_key, $data_keys)
{
	$path = (string) get_post_meta($container_id, $path_key, true);
	$has_data = false;
	foreach ($data_keys as $data_key) {
		$data = get_post_meta($container_id, $data_key, true);
		if (is_array($data) && !empty($data)) {
			$has_data = true;
			break;
		}
	}

	if ($has_data && $path !== '') {
		return array('state' => 'read', 'label' => 'Read', 'file' => basename($path));
	}
	if ($has_data) {
		return array('state' => 'stale', 'label' => 'Figures from a previous file', 'file' => '');
	}
	if ($path !== '') {
		return array('state' => 'uploaded', 'label' => 'Uploaded, not read', 'file' => basename($path));
	}
	return array('state' => 'none', 'label' => 'No file', 'file' => '');
}

/**
 * Summary panel under the title of the container edit screen (styles of the report pages, mx-report-styles.php).
 * The figures are filled in by js/container-admin.js from the data-* attributes of the Container Orders and
 * Container Orders Prices tables, so nothing is computed twice; GBP is only there for users who may see it.
 *
 * @param WP_Post $post Post being edited.
 */
function matrix_container_summary_render($post)
{
	if (!$post || $post->post_type !== 'container' || $post->post_status === 'auto-draft') {
		return;
	}

	$packing = matrix_container_csv_state($post->ID, 'csv_upload_path', array('csv_orders_array', 'csv_orders_array_repair'));
	$invoice = matrix_container_csv_state($post->ID, 'csv_upload_path_invoice', array('csv_orders_invoice_array'));
	$deliveries_start = (string) get_post_meta($post->ID, 'delivereis_start', true);
	$show_gbp = !current_user_can('china_admin');

	include get_stylesheet_directory() . '/includes/templates/mx-report-styles.php';
	?>
	<div class="mx-gp matrix-container-summary" id="matrix-container-summary">
		<div class="mx-gp-summary">
			<section class="mx-gp-card">
				<header class="mx-gp-card-head">
					<h2>Container</h2>
					<span><?php echo $deliveries_start !== '' ? 'Deliveries start: ' . esc_html($deliveries_start) : 'Deliveries start not set'; ?></span>
				</header>
				<div class="mx-gp-kpis">
					<div class="mx-gp-kpi is-key">
						<div class="mx-gp-kpi-label">Orders</div>
						<div class="mx-gp-kpi-value" data-kpi="orders">-</div>
					</div>
					<div class="mx-gp-kpi">
						<div class="mx-gp-kpi-label">Repairs</div>
						<div class="mx-gp-kpi-value" data-kpi="repairs">-</div>
					</div>
					<div class="mx-gp-kpi">
						<div class="mx-gp-kpi-label">SQM <span class="matrix-kpi-note">site / packing list</span></div>
						<div class="mx-gp-kpi-value" data-kpi="sqm">-</div>
					</div>
					<div class="mx-gp-kpi">
						<div class="mx-gp-kpi-label"><?php echo $show_gbp ? 'Total $ / £' : 'Total $'; ?> <span class="matrix-kpi-note">Container Orders</span></div>
						<div class="mx-gp-kpi-value" data-kpi="totals">-</div>
					</div>
				</div>
			</section>

			<section class="mx-gp-card">
				<header class="mx-gp-card-head">
					<h2>Invoice check</h2>
					<span>Container Orders Prices, site against the invoice CSV</span>
				</header>
				<div class="mx-gp-kpis">
					<div class="mx-gp-kpi is-key">
						<div class="mx-gp-kpi-label">Full payment (site)</div>
						<div class="mx-gp-kpi-value" data-kpi="payment">-</div>
					</div>
					<div class="mx-gp-kpi">
						<div class="mx-gp-kpi-label">Invoice CSV</div>
						<div class="mx-gp-kpi-value" data-kpi="payment-csv">-</div>
					</div>
					<div class="mx-gp-kpi">
						<div class="mx-gp-kpi-label">Difference <span class="matrix-kpi-note">site &minus; CSV</span></div>
						<div class="mx-gp-kpi-value" data-kpi="payment-diff">-</div>
					</div>
					<div class="mx-gp-kpi">
						<div class="mx-gp-kpi-label">Orders with a difference</div>
						<div class="mx-gp-kpi-value" data-kpi="diff-orders">-</div>
					</div>
				</div>
			</section>
		</div>

		<section class="mx-gp-card">
			<div class="mx-gp-card-body mx-gp-toolbar matrix-summary-bar">
				<div class="matrix-csv-states">
					<?php foreach (array('Packing list' => $packing, 'Invoice' => $invoice) as $csv_name => $csv_state) { ?>
						<span class="matrix-csv-state is-<?php echo esc_attr($csv_state['state']); ?>"<?php echo $csv_state['file'] !== '' ? ' title="' . esc_attr($csv_state['file']) . '"' : ''; ?>>
							<span class="matrix-csv-state-dot" aria-hidden="true"></span>
							<strong><?php echo esc_html($csv_name); ?>:</strong> <?php echo esc_html($csv_state['label']); ?>
						</span>
					<?php } ?>
				</div>
				<div class="matrix-summary-links">
					<a class="mx-gp-ghost" href="#cintainer-orders"><span class="dashicons dashicons-list-view" aria-hidden="true"></span>Container Orders</a>
					<a class="mx-gp-ghost" href="#cintainer-orders-prices"><span class="dashicons dashicons-money-alt" aria-hidden="true"></span>Container Orders Prices</a>
				</div>
			</div>
		</section>
	</div>
	<?php
}

add_action('edit_form_after_title', 'matrix_container_summary_render');
