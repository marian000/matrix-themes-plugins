<?php
/**
 * Commercial invoice CSV of a container: reading it, and matching its lines with the order items
 * shown in Container Orders Prices. Plan: docs/container-prices-p1-p5-plan.md.
 *
 * Invoice layout (one row per line): order name on the first row of each order, then
 *   NO      the item's position among the order's items that are not battens (Other Colour and POS
 *           count; checked on container 290: LF026402 items 5-6 after two battens are NO 3-4, as the
 *           old Prices $k counter); the sections of an Individual Bay share one NO or have one NO each (both seen), a repair keeps
 *           the NO of the original order;
 *   material  "Batten", "Bo blinds", an accessory name (S/S hinge, Custom color, Motor...) or the material;
 *   amount  USD.
 * Battens and accessories have no NO.
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Empty bucket: the invoice lines of one order, LF or LFR.
 *
 * @return array{lines: array, battens: array, extras: array, total: float}
 */
function matrix_container_invoice_bucket_new()
{
	return array(
		'lines'   => array(), // NO => amount (sections and Bo blinds of one NO summed)
		'repeats' => array(), // NO => rows, when one NO has several rows other than Bo blinds (Individual Bay sections sharing a NO)
		'battens' => array(), // amounts, in invoice order
		'extras'  => array(), // array('label' => , 'qty' => , 'amount' => ) for lines without NO
		'total'   => 0.0,     // every amount of the order, once
	);
}

/**
 * Reads the invoice CSV. Needs the helpers of ajax/csv-container-common.php.
 *
 * @param resource $handle          Open CSV file.
 * @param callable $resolve_order_id Order number digits => order post ID, or '' when not found.
 * @return array{invoice: array, legacy: array, lfs: array, lfrs: array}
 *   invoice: array('version' => 2, 'orders' => array(order ID => array('LF' => bucket, 'LFR' => bucket)),
 *                  'unknown' => list of array('name', 'type', 'total', 'lines')) for csv_invoice_lines;
 *   legacy:  the csv_orders_invoice_array layout (order ID => key => amount), corrected;
 *   lfs / lfrs: order ID => array('total' => amount), as before.
 */
function matrix_container_invoice_parse($handle, $resolve_order_id)
{
	$invoice = array('version' => 2, 'orders' => array(), 'unknown' => array());
	$legacy = array();
	$lfs = array();
	$lfrs = array();

	$row = 0;
	$columns = 0;
	$order_id = '';
	$type = 'LF';
	$unknown_key = null;
	$counters = array(); // "order ID|type" => array(battens, extras), kept when an order comes back in a later block
	$last_no = null;

	// no escape character (RFC 4180, quotes are doubled): see csv-container-compare-invoice.php
	while (($data = fgetcsv($handle, 0, ',', '"', '')) !== false) {
		if ($row++ === 0) {
			$columns = count($data);
			continue;
		}
		// a comma in the order name without quotes around it splits the name into two cells
		$data = matrix_csv_container_join_name($data, $columns, 10);
		$data = array_pad($data, 12, '');
		if (trim(implode('', array_map('strval', $data))) === '') {
			continue; // blank line
		}
		if (strtolower(trim((string) $data[10])) === 'amount' || $data[2] == 'Total') {
			continue;
		}

		$amount = matrix_csv_container_number($data[10]);
		$no = trim((string) $data[1]);
		$label = trim((string) $data[2]);

		if (trim((string) $data[0]) !== '') {
			$name = trim((string) $data[0]);
			list($number, $is_repair) = matrix_csv_container_parse_name($name);
			$order_id = call_user_func($resolve_order_id, $number);
			$type = $is_repair ? 'LFR' : 'LF';
			$last_no = null;
			$unknown_key = null;
			if ($order_id === '' || $order_id === null) {
				$order_id = '';
				$unknown_key = count($invoice['unknown']);
				$invoice['unknown'][$unknown_key] = array('name' => $name, 'type' => $type, 'total' => 0.0, 'lines' => 0);
			}
		}

		$counter_key = $order_id . '|' . $type;
		if (!isset($counters[$counter_key])) {
			$counters[$counter_key] = array('batten' => 0, 'extra' => 0);
		}
		$counter = &$counters[$counter_key];

		// totals per order, every amount once (also for an order not found on the site, under '')
		if ($type === 'LFR') {
			$lfrs[$order_id]['total'] = floatval($lfrs[$order_id]['total'] ?? 0) + $amount;
		} else {
			$lfs[$order_id]['total'] = floatval($lfs[$order_id]['total'] ?? 0) + $amount;
		}

		if ($order_id === '') {
			if ($unknown_key === null) {
				// lines before the first order name
				$unknown_key = count($invoice['unknown']);
				$invoice['unknown'][$unknown_key] = array('name' => '', 'type' => $type, 'total' => 0.0, 'lines' => 0);
			}
			$invoice['unknown'][$unknown_key]['total'] += $amount;
			$invoice['unknown'][$unknown_key]['lines']++;
			$legacy_key = $no !== '' ? $no : 'extra-' . (++$counter['extra']);
			$legacy[''][$legacy_key] = floatval($legacy[''][$legacy_key] ?? 0) + $amount;
			unset($counter);
			continue;
		}

		if (!isset($invoice['orders'][$order_id][$type])) {
			$invoice['orders'][$order_id][$type] = matrix_container_invoice_bucket_new();
		}
		$bucket = &$invoice['orders'][$order_id][$type];
		$bucket['total'] += $amount;

		if ($label === 'Batten') {
			$bucket['battens'][] = $amount;
			$counter['batten']++;
			$legacy[$order_id]['batten-' . $counter['batten']] = floatval($legacy[$order_id]['batten-' . $counter['batten']] ?? 0) + $amount;
		} elseif ($no !== '') {
			if (array_key_exists($no, $bucket['lines']) && $label !== 'Bo blinds') {
				$bucket['repeats'][$no] = intval($bucket['repeats'][$no] ?? 1) + 1;
			}
			$bucket['lines'][$no] = floatval($bucket['lines'][$no] ?? 0) + $amount;
			$legacy[$order_id][$no] = floatval($legacy[$order_id][$no] ?? 0) + $amount;
			$last_no = $no;
		} elseif ($label === 'Bo blinds' && $last_no !== null) {
			// blackout blind of the item above it
			$bucket['lines'][$last_no] += $amount;
			$legacy[$order_id][$last_no] = floatval($legacy[$order_id][$last_no] ?? 0) + $amount;
		} elseif ($amount != 0) {
			// accessory line (S/S hinge, Additional Louvers, Custom color, Motor...); "...frame" lines have no amount
			// quantity in the qty column, or in the sqm column in some files (289: Additional Louvers)
			$qty = trim((string) $data[6]) !== '' ? trim((string) $data[6]) : trim((string) $data[8]);
			$bucket['extras'][] = array('label' => $label, 'qty' => $qty, 'amount' => $amount);
			$counter['extra']++;
			$legacy[$order_id]['extra-' . $counter['extra']] = floatval($legacy[$order_id]['extra-' . $counter['extra']] ?? 0) + $amount;
		}
		unset($bucket, $counter);
	}

	return array('invoice' => $invoice, 'legacy' => $legacy, 'lfs' => $lfs, 'lfrs' => $lfrs);
}

/**
 * Invoice of a container as matrix_container_invoice_parse() stores it. A container read before
 * csv_invoice_lines existed is rebuilt from the old meta: its order totals (csv_LFs_array /
 * csv_LFRs_array) were right, its lines were not (sections, accessories and battens overwrote each
 * other under one key), so line matching is approximate until the invoice is read again.
 *
 * @param int $container_id Container post ID.
 * @return array array('read' => bool, 'legacy' => bool, 'orders' => ..., 'unknown' => ...).
 */
function matrix_container_invoice_get($container_id)
{
	$empty = array('read' => false, 'legacy' => false, 'orders' => array(), 'unknown' => array());

	$stored = get_post_meta($container_id, 'csv_invoice_lines', true);
	if (is_array($stored) && (int) ($stored['version'] ?? 0) === 2) {
		$orders = is_array($stored['orders'] ?? null) ? $stored['orders'] : array();
		$unknown = is_array($stored['unknown'] ?? null) ? $stored['unknown'] : array();
		return array(
			// a file with no line read counts as not read, as for the CSV box and Containers Info
			'read'    => !empty($orders) || !empty($unknown),
			'legacy'  => false,
			'orders'  => $orders,
			'unknown' => $unknown,
		);
	}

	$old = get_post_meta($container_id, 'csv_orders_invoice_array', true);
	if (!is_array($old) || empty($old)) {
		return $empty;
	}
	$lfs = get_post_meta($container_id, 'csv_LFs_array', true);
	$lfrs = get_post_meta($container_id, 'csv_LFRs_array', true);
	$lfs = is_array($lfs) ? $lfs : array();
	$lfrs = is_array($lfrs) ? $lfrs : array();

	$orders = array();
	foreach ($old as $order_id => $values) {
		if (!is_numeric($order_id) || (int) $order_id <= 0) {
			continue;
		}
		$lines = array();
		$battens = array();
		foreach ((array) $values as $key => $value) {
			$key = (string) $key;
			if (strpos($key, 'batten-') === 0) {
				$battens[(int) substr($key, 7)] = floatval($value);
			} elseif ($key !== '' && strpos($key, 'extra-') !== 0) {
				$lines[$key] = floatval($value);
			}
		}
		ksort($battens);
		$battens = array_values($battens);

		foreach (array('LF' => $lfs, 'LFR' => $lfrs) as $type => $totals) {
			if (isset($totals[$order_id])) {
				$orders[$order_id][$type] = array(
					'lines'   => $lines,
					'battens' => $battens,
					'extras'  => array(),
					'total'   => floatval($totals[$order_id]['total'] ?? 0),
				);
			}
		}
		if (!isset($orders[$order_id])) {
			$orders[$order_id]['LF'] = array(
				'lines'   => $lines,
				'battens' => $battens,
				'extras'  => array(),
				'total'   => array_sum($lines) + array_sum($battens),
			);
		}
	}

	$unknown = array();
	$unknown_total = floatval($lfs['']['total'] ?? 0) + floatval($lfrs['']['total'] ?? 0);
	if (isset($old['']) || $unknown_total != 0) {
		$unknown[] = array(
			'name'  => '',
			'type'  => '',
			'total' => $unknown_total,
			'lines' => count((array) ($old[''] ?? array())),
		);
	}

	return array('read' => true, 'legacy' => true, 'orders' => $orders, 'unknown' => $unknown);
}

/**
 * The invoice lines of one order, LF or LFR, or null when the invoice has none.
 *
 * @param array  $invoice  From matrix_container_invoice_get().
 * @param int    $order_id Order post ID (for a repair: the original order).
 * @param string $type     'LF' or 'LFR'.
 * @return array|null
 */
function matrix_container_invoice_bucket($invoice, $order_id, $type)
{
	return $invoice['orders'][$order_id][$type] ?? null;
}

/**
 * Order items as Container Orders Prices shows them, with the rules of Container Orders
 * (views/container-orders.php, matrix_container_orders_row_totals()):
 *   - a repair shows only the items in its warranty list (all items when the list is missing);
 *     an item under warranty is $0, one without warranty is paid;
 *   - awning: USD and SQM from the order item (final_price_china, awning_sqm);
 *   - POS (categories 20 and 34): kept only to name an invoice line, not shown and not counted;
 *   - Other Colour (337, 72951): fixed $100;
 *   - otherwise the USD price saved on the product (dolar_price); none saved: usd = null (no fallback
 *     calculation, an amount at today's rates would not be what the factory invoiced).
 *
 * @param WC_Order $order     The order (for a repair: the original order).
 * @param int|null $repair_id Repair post ID, null for an order.
 * @param array    $atributes attributes_array of post 1 (option ID => name).
 * @return array List of items: pos (string: '1', '2'... or 'B1', 'B2'... for battens), item_id, product_id, kind, qty, usd (unit, null = not saved), paid, sqm (unit), labels.
 */
function matrix_container_prices_items($order, $repair_id, $atributes)
{
	$warranty = array();
	if ($repair_id) {
		$warranty = get_post_meta($repair_id, 'warranty', true);
		if (!is_array($warranty)) {
			$warranty = array();
		}
	}

	$items = array();
	$pos = 0;
	$split_pos = 0;
	$batten_pos = 0;
	foreach ($order->get_items() as $item_id => $item) {
		$product_id = (int) $item->get_product_id();
		$awning_price = $item->get_meta('final_price_uk', true);
		$is_batten = !in_array($product_id, array(337, 72951), true)
			&& ($awning_price === '' || $awning_price === null)
			&& get_post_meta($product_id, 'shutter_category', true) === 'Batten';
		// invoice NO: position among the items that are not battens (battens are listed without NO). The
		// sections of an Individual Bay have one NO in some invoices (289: LF026297 1,1,1,1) and one NO each
		// in others (290: LF026387 1-12 for 4 items of 3 sections): both numberings are kept, see
		// matrix_container_prices_match().
		$span = 1;
		$split_start = 0;
		if ($is_batten) {
			$batten_pos++;
			$position = 'B' . $batten_pos;
		} else {
			$pos++;
			$position = (string) $pos;
			if (!in_array($product_id, array(337, 72951), true) && ($awning_price === '' || $awning_price === null)) {
				$span = max(1, intval(get_post_meta($product_id, 'property_nr_sections', true)));
			}
			$split_start = $split_pos + 1;
			$split_pos += $span;
		}
		if ($repair_id && $warranty && !isset($warranty[$item_id])) {
			continue; // not part of this repair
		}
		$qty = (float) $item->get_quantity();

		$entry = array(
			'pos'        => $position,
			'pos_split'  => $split_start, // first NO when each section has its own NO
			'span'       => $span,        // sections (1 for any other item)
			'item_id'    => $item_id,
			'product_id' => $product_id,
			'kind'       => 'shutter',
			'qty'        => $qty,
			'usd'        => null,
			'paid'       => !$repair_id || !$warranty || (($warranty[$item_id] ?? '') === 'No'),
			'sqm'        => 0.0,
			'material'   => '',
			'width'      => '',
			'height'     => '',
			'depth'      => '',
			'frame'      => '',
			'rate_key'   => '',
		);

		if ($product_id && function_exists('matrix_is_pos_product') && matrix_is_pos_product($product_id)) {
			$entry['kind'] = 'pos';
			$entry['material'] = get_the_title($product_id);
			$items[] = $entry;
			continue;
		}

		$material_name = (string) ($atributes[get_post_meta($product_id, 'property_material', true)] ?? '');
		$entry['material'] = $material_name;
		$entry['rate_key'] = str_replace(' ', '', $material_name) . '-dolar';
		$entry['width'] = (string) get_post_meta($product_id, 'property_width', true);
		$entry['height'] = (string) get_post_meta($product_id, 'property_height', true);
		$entry['depth'] = (string) get_post_meta($product_id, 'property_depth', true);
		$entry['frame'] = (string) ($atributes[get_post_meta($product_id, 'property_frametype', true)] ?? '');
		$entry['sqm'] = floatval(get_post_meta($product_id, 'property_total', true));

		$dolar_price = get_post_meta($product_id, 'dolar_price', true);
		$entry['usd'] = ($dolar_price === '' || $dolar_price === null || !is_numeric($dolar_price)) ? null : floatval($dolar_price);

		if (in_array($product_id, array(337, 72951), true)) {
			$entry['kind'] = 'other_colour';
			$entry['material'] = get_the_title($product_id);
			$entry['usd'] = 100.0;
			$entry['rate_key'] = '';
		} elseif ($awning_price !== '' && $awning_price !== null) {
			$entry['kind'] = 'awning';
			$entry['material'] = $item->get_name();
			$entry['sqm'] = floatval($item->get_meta('awning_sqm', true));
			$china = $item->get_meta('final_price_china', true);
			$entry['usd'] = ($china === '' || $china === null || !is_numeric($china)) ? null : floatval($china);
			$entry['rate_key'] = '';
		} elseif ($is_batten) {
			$entry['kind'] = 'batten';
		} else {
			$sections = intval(get_post_meta($product_id, 'property_nr_sections', true));
			if ($sections > 0) {
				$entry['kind'] = 'individual';
				$widths = array();
				$sqm = 0.0;
				for ($sec = 1; $sec <= $sections; $sec++) {
					$widths[] = (string) get_post_meta($product_id, 'property_width' . $sec, true);
					$sqm += floatval(get_post_meta($product_id, 'property_total_section' . $sec, true));
				}
				$entry['material'] .= ' Idv ×' . $sections;
				$entry['width'] = implode(' / ', $widths);
				if ($entry['sqm'] <= 0) {
					$entry['sqm'] = $sqm;
				}
			}
		}

		$items[] = $entry;
	}

	return $items;
}

/**
 * Matches the items of one order with its invoice lines: an item by its position (NO), battens in
 * order with the invoice battens, Other Colour with a "Custom color" line. What is left of the invoice
 * comes back as lines without an item. When the order has an Individual Bay, both numberings are tried
 * (one NO per item, one NO per section) and the one leaving fewer invoice lines unmatched is used.
 *
 * @param array      $items  From matrix_container_prices_items().
 * @param array|null $bucket From matrix_container_invoice_bucket(), null when the order is not in the invoice.
 * @return array array('items' => items with 'csv' (amount or null), 'unmatched' => list of array('no', 'label', 'amount')); labels are plain text.
 */
function matrix_container_prices_match($items, $bucket)
{
	$per_item = matrix_container_prices_match_numbering($items, $bucket, false);
	if ($bucket === null) {
		return $per_item;
	}

	// One NO per section only when the order has an Individual Bay (for a repair: also one left out of the
	// repair, which still moves the numbers after it) and the invoice does not repeat a NO: a repeated NO
	// means the sections share it (invoice 289). Invoices read before the parser kept repeats cannot tell.
	$has_sections = false;
	foreach ($items as $item) {
		if ($item['kind'] !== 'batten' && (string) $item['pos_split'] !== (string) $item['pos']) {
			$has_sections = true;
			break;
		}
		if (($item['span'] ?? 1) > 1) {
			$has_sections = true;
			break;
		}
	}
	if (!$has_sections || !empty($bucket['repeats'])) {
		return $per_item;
	}

	$per_section = matrix_container_prices_match_numbering($items, $bucket, true);
	// every Individual Bay must find all of its section lines, and the per-section numbering must leave fewer
	// numbered lines unmatched (POS lines are unmatched on purpose and not counted)
	if (!$per_section['complete_sections']) {
		return $per_item;
	}
	if ($per_section['unmatched_numbered'] < $per_item['unmatched_numbered']) {
		return $per_section;
	}
	return $per_item;
}

/**
 * One matching pass of matrix_container_prices_match().
 *
 * @param array      $items       Items.
 * @param array|null $bucket      Invoice lines of the order.
 * @param bool       $per_section true: each section of an Individual Bay has its own NO (the item reads the sum of them).
 * @return array Same as matrix_container_prices_match().
 */
function matrix_container_prices_match_numbering($items, $bucket, $per_section)
{
	$used_lines = array();
	$used_extras = array(); // extra index => units used
	$batten_i = 0;
	$pos_names = array();
	$complete_sections = true;

	foreach ($items as $index => $item) {
		$items[$index]['csv'] = null;
		$keys = array((string) $item['pos']);
		if ($per_section && $item['kind'] !== 'batten') {
			$first = (int) $item['pos_split'];
			$last = $first + (int) $item['span'] - 1;
			$keys = array_map('strval', range($first, $last));
			$items[$index]['pos'] = $last > $first ? $first . '-' . $last : (string) $first;
		}
		if ($item['kind'] === 'pos') {
			$pos_names[$keys[0]] = $item['material'];
			continue;
		}
		if ($bucket === null) {
			continue;
		}
		if ($item['kind'] === 'batten') {
			if (array_key_exists($batten_i, $bucket['battens'])) {
				$items[$index]['csv'] = floatval($bucket['battens'][$batten_i]);
				$batten_i++;
			}
			continue;
		}
		// Other Colour: the invoice's "Custom color" line first (it may be written for several units)
		if ($item['kind'] === 'other_colour') {
			foreach ($bucket['extras'] as $e => $extra) {
				if (!preg_match('/colou?r/i', (string) $extra['label'])) {
					continue;
				}
				$units = max(1, intval($extra['qty'] ?? ''));
				$used = intval($used_extras[$e] ?? 0);
				if ($used < $units) {
					$take = min($units - $used, max(1, (int) round(floatval($item['qty'] ?? 1))));
					$items[$index]['csv'] = floatval($extra['amount']) / $units * $take;
					$used_extras[$e] = $used + $take;
					break;
				}
			}
			if ($items[$index]['csv'] !== null) {
				continue;
			}
		}
		$found = 0;
		$sum = 0.0;
		foreach ($keys as $key) {
			if (array_key_exists($key, $bucket['lines']) && !isset($used_lines[$key])) {
				$sum += floatval($bucket['lines'][$key]);
				$used_lines[$key] = true;
				$found++;
			}
		}
		// an Individual Bay with only some of its section lines: the per-section numbering does not fit
		// (none at all: shipped in another container)
		if ($per_section && $item['kind'] === 'individual' && $found > 0 && $found < count($keys)) {
			$complete_sections = false;
		}
		if ($found) {
			$items[$index]['csv'] = $sum;
		}
	}

	$unmatched = array();
	$unmatched_numbered = 0;
	if ($bucket !== null) {
		foreach ($bucket['lines'] as $no => $amount) {
			if (isset($used_lines[(string) $no])) {
				continue;
			}
			if (!isset($pos_names[(string) $no])) {
				$unmatched_numbered++;
			}
			$label = isset($pos_names[(string) $no]) ? 'POS: ' . $pos_names[(string) $no] : 'Invoice item ' . $no;
			$unmatched[] = array('no' => (string) $no, 'label' => $label, 'amount' => floatval($amount));
		}
		for ($b = $batten_i; $b < count($bucket['battens']); $b++) {
			$unmatched[] = array('no' => '', 'label' => 'Batten', 'amount' => floatval($bucket['battens'][$b]));
		}
		foreach ($bucket['extras'] as $e => $extra) {
			if (isset($used_extras[$e])) {
				$units = max(1, intval($extra['qty'] ?? ''));
				if ($used_extras[$e] >= $units) {
					continue;
				}
				// part of a "Custom color" line for more units than there are Other Colour items
				$left = $units - $used_extras[$e];
				$unmatched[] = array('no' => '', 'label' => $extra['label'] . ' ×' . $left, 'amount' => floatval($extra['amount']) / $units * $left);
				continue;
			}
			$qty = trim((string) ($extra['qty'] ?? ''));
			$unmatched[] = array('no' => '', 'label' => $extra['label'] . ($qty !== '' ? ' ×' . $qty : ''), 'amount' => floatval($extra['amount']));
		}
	}

	return array(
		'items'              => $items,
		'unmatched'          => $unmatched,
		'unmatched_numbered' => $unmatched_numbered,
		'complete_sections'  => $complete_sections,
	);
}
