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
