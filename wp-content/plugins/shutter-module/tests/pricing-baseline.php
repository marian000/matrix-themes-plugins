<?php
/**
 * Pricing Regression Test Baseline
 *
 * Tests the pricing calculation engine against known configurations.
 * Uses ONLY global defaults from get_post_meta(1, ...) to make tests reproducible.
 *
 * Run via browser: /wp-content/plugins/shutter-module/tests/pricing-baseline.php
 * Run via CLI:     php pricing-baseline.php
 *
 * @since 1.0.0
 * @package ShutterModule
 */

// -----------------------------------------------------------------------
// 1. Bootstrap WordPress
// -----------------------------------------------------------------------
$is_cli = ( php_sapi_name() === 'cli' );

$path = preg_replace( '/wp-content(?!.*wp-content).*/', '', __DIR__ );
require_once $path . 'wp-load.php';

// Only allow admin (or CLI) to run tests
if ( ! $is_cli && ! current_user_can( 'manage_options' ) ) {
	die( 'Admin access required' );
}

// -----------------------------------------------------------------------
// 2. Helper functions (copied from ajax-prod.php)
// -----------------------------------------------------------------------

/**
 * Calculate per-section SQM for Blackout Blind (frametype 171).
 *
 * @since 1.0.0
 * @param array $products Product configuration array.
 * @return array Array of SQM values per section.
 */
function test_blackoutSqms( $products ) {
	$layout_test = $products['property_layoutcode'];
	$arrLay      = str_split( $layout_test );
	$t = 0;
	$b = 0;
	$c = 0;
	$width  = floatval( $products['property_width'] );
	$height = floatval( $products['property_height'] );
	$current_point = 0;
	$last_point    = 0;
	$panels        = array();
	$count_layout  = 0;

	foreach ( $arrLay as $k => $l ) {
		$count_layout++;
		if ( $l === 'T' || $l === 't' ) {
			$t++;
			$current_point = $products[ 'property_t' . $t ];
			$panels[]      = $current_point - $last_point;
			$last_point    = $current_point;
		}
		if ( $l === 'b' || $l === 'B' ) {
			$b++;
			$current_point = $products[ 'property_bp' . $b ];
			$panels[]      = $current_point - $last_point;
			$last_point    = $current_point;
		}
		if ( $l === 'C' || $l === 'c' ) {
			$c++;
			$current_point = $products[ 'property_c' . $c ];
			$panels[]      = $current_point - $last_point;
			$last_point    = $current_point;
		}
		if ( $count_layout == strlen( $layout_test ) ) {
			$panels[] = $width - $current_point;
		}
	}

	$sqm_array = array();
	foreach ( $panels as $k => $w ) {
		$sqm_array[] = number_format( ( ( $w * $height ) / 1000000 ), 2 );
	}
	return $sqm_array;
}

/**
 * Count L + R characters in layout code to get panel count.
 *
 * @since 1.0.0
 * @param string $layout_code The layout code string.
 * @return int Number of panels (L + R count).
 */
function test_nrPanelsCount( $layout_code ) {
	$freq = array( 'l' => 0, 'r' => 0 );
	$word = $layout_code;
	$len  = strlen( $word );
	for ( $i = 0; $i < $len; $i++ ) {
		$letter = strtolower( $word[ $i ] );
		if ( array_key_exists( $letter, $freq ) ) {
			$freq[ $letter ]++;
		}
	}
	return $freq['l'] + $freq['r'];
}

/**
 * Calculate actual width of each panel from layout + post positions.
 *
 * @since 1.0.0
 * @param string $layout_code The layout code.
 * @param int    $width       Total width in mm.
 * @param array  $products    Product configuration array.
 * @return array Array of panel widths in mm.
 */
function test_calculatePanelsWidth( $layout_code, $width, $products ) {
	$panels       = array();
	$layout_test  = $layout_code;
	$arrLay       = str_split( $layout_test );
	$t = 0;
	$b = 0;
	$c = 0;
	$current_point = 0;
	$last_point    = 0;
	$count_layout  = 0;

	foreach ( $arrLay as $k => $let ) {
		$count_layout++;
		if ( $let === 'T' || $let === 't' ) {
			$t++;
			$current_point = $products[ 'property_t' . $t ];
			$panels[]      = $current_point - $last_point;
			$last_point    = $current_point;
		}
		if ( $let === 'b' || $let === 'B' ) {
			$b++;
			$current_point = $products[ 'property_bp' . $b ];
			$panels[]      = $current_point - $last_point;
			$last_point    = $current_point;
		}
		if ( $let === 'C' || $let === 'c' ) {
			$c++;
			$current_point = $products[ 'property_c' . $c ];
			$panels[]      = $current_point - $last_point;
			$last_point    = $current_point;
		}
		if ( $count_layout == strlen( $layout_test ) ) {
			$panels[] = $width - $current_point;
		}
	}
	return $panels;
}

/**
 * Count T characters in layout code.
 *
 * @since 1.0.0
 * @param string $layout_code The layout code.
 * @return int Number of T-posts.
 */
function test_countT( $layout_code ) {
	$t_count = 0;
	$layout_characters = str_split( $layout_code );
	foreach ( $layout_characters as $char ) {
		if ( strtoupper( $char ) === 'T' ) {
			$t_count++;
		}
	}
	return $t_count;
}

/**
 * Count active midrails/dividers. Returns 1-5.
 *
 * @since 1.0.0
 * @param mixed $mid1 Midrail height 1.
 * @param mixed $mid2 Midrail height 2.
 * @param mixed $dvd1 Divider 1.
 * @param mixed $dvd2 Divider 2.
 * @return int Count between 1 and 5.
 */
function test_midrailDividerCounter( $mid1, $mid2, $dvd1, $dvd2 ) {
	$count = 1;
	if ( ! empty( $mid1 ) && $mid1 > 1 ) $count++;
	if ( ! empty( $mid2 ) && $mid2 > 1 ) $count++;
	if ( ! empty( $dvd1 ) && $dvd1 > 1 ) $count++;
	if ( ! empty( $dvd2 ) && $dvd2 > 1 ) $count++;
	return $count;
}

/**
 * Get global rate value from post_meta(1, ...).
 *
 * @since 1.0.0
 * @param string $key Meta key name.
 * @return float Rate value.
 */
function test_getRate( $key ) {
	return floatval( get_post_meta( 1, $key, true ) );
}

// -----------------------------------------------------------------------
// 3. Frame types array (from ajax-prod.php line 39)
// -----------------------------------------------------------------------
$framesType = array(
	289 => 60, 303 => 36, 323 => 46, 321 => 51, 330 => 72, 318 => 60,
	322 => 87, 352 => 60, 331 => 51, 320 => 46, 325 => 46, 326 => 46,
	327 => 46, 328 => 46, 324 => 46, 304 => 46, 329 => 49, 307 => 46,
	310 => 64, 313 => 77, 333 => 60, 306 => 51, 309 => 64, 312 => 77,
	305 => 46, 308 => 64, 311 => 77, 332 => 60, 142 => 36, 314 => 46,
	315 => 46, 316 => 60, 317 => 60, 300 => 50, 302 => 50, 301 => 50,
	351 => 60, 319 => 100, 420 => 76,
);

// This copy must stay equal to the production map (includes/pricing-maps.php).
// Any difference is listed in the output.
$frames_map_mismatch = array();
if ( ! function_exists( 'horeka_get_frames_type_map' ) ) {
	$frames_map_mismatch['-'] = 'check skipped: horeka_get_frames_type_map() not loaded (plugin inactive?)';
} else {
	$frames_map_production = horeka_get_frames_type_map();
	foreach ( $frames_map_production + $framesType as $fid => $unused ) {
		$test_depth = isset( $framesType[ $fid ] ) ? $framesType[ $fid ] : 'missing';
		$prod_depth = isset( $frames_map_production[ $fid ] ) ? $frames_map_production[ $fid ] : 'missing';
		if ( $test_depth !== $prod_depth ) {
			$frames_map_mismatch[ $fid ] = "test {$test_depth}, production {$prod_depth}";
		}
	}
}

// Material ID => meta key mapping
$materials_map = array(
	187 => 'Earth',
	188 => 'Ecowood',
	137 => 'Green',
	5   => 'EcowoodPlus',
	138 => 'BiowoodPlus',
	6   => 'Biowood',
	147 => 'Basswood',
	139 => 'BasswoodPlus',
);

// Color IDs for 20% surcharge
$colors_20pct = array(
	264, 265, 266, 267, 268, 269, 270, 271, 272, 273,
	128, 257, 127, 126, 220, 130, 253, 131, 129, 254,
	132, 255, 134, 122, 123, 133, 256, 166, 124, 125, 111,
);

// Color IDs for 10% surcharge
$colors_10pct = array( 262, 263, 274 );

// Solid style IDs
$solid_styles = array( 221, 227, 226, 222, 228, 230, 231, 232, 38, 39, 42, 43 );

// Solid styles that also get ringpull
$ringpull_styles = array( 221, 227, 226, 222, 228, 230, 231, 232 );

// Stained Basswood USD color IDs (14.57%)
$stained_basswood_colors = array(
	128, 257, 127, 126, 220, 130, 253, 131, 129, 254,
	132, 255, 134, 122, 123, 133, 256, 166, 124, 125,
);

// Brushed BiowoodPlus USD color IDs (35.64%)
$brushed_biowoodplus_colors = array(
	264, 265, 266, 267, 268, 269, 270, 271, 272, 273,
	128, 257, 127, 126, 220, 130, 253, 131, 129, 254,
	132, 255, 134, 122, 123, 133, 256, 166, 124, 125, 111,
);

// Painted Earth USD color IDs (6.87%)
$painted_earth_colors = array( 258, 259, 260, 261, 262, 263 );

// -----------------------------------------------------------------------
// 4. Standalone pricing calculation function (GBP)
//    Mirrors ajax-prod.php logic exactly -- NO database writes.
//    Uses ONLY get_post_meta(1, ...) for rates (global defaults).
// -----------------------------------------------------------------------

/**
 * Calculate GBP price for a product configuration.
 *
 * Mirrors the exact calculation flow in ajax-prod.php using only global
 * default rates from post_meta(1, ...) for reproducibility.
 *
 * @since 1.0.0
 * @param array $products      Product configuration array.
 * @param float $discount_custom Custom discount percentage (0 = none).
 * @param float $sea_delivery  SeaDelivery fixed amount (0 = none).
 * @param array $framesType    Frame type depth mapping.
 * @return array Breakdown of price calculation with 'total', 'basic', 'breakdown'.
 */
function calculate_gbp_price( $products, $discount_custom, $sea_delivery, $framesType ) {
	global $solid_styles, $ringpull_styles, $colors_20pct, $colors_10pct, $materials_map;

	$sum   = 0;
	$basic = 0;
	$breakdown = array();

	// -- Phase 1: SQM --
	$sqm_value = round( floatval( $products['property_total'] ), 2 );
	$sqm_value_blackout = 0;

	if ( intval( $products['property_frametype'] ) === 171 ) {
		$sqm_parts = test_blackoutSqms( $products );
		foreach ( $sqm_parts as $sqm ) {
			$sqm_value_blackout += ( $sqm < 1 ) ? 1 : floatval( number_format( $sqm, 2 ) );
		}
		$breakdown['sqm_blackout'] = $sqm_value_blackout;
	} elseif ( $sqm_value < 0.5 ) {
		$sqm_value = 0.5;
	}

	$breakdown['sqm'] = $sqm_value;

	// -- Phase 2: Base material price --
	$material_id  = intval( $products['property_material'] );
	$material_key = isset( $materials_map[ $material_id ] ) ? $materials_map[ $material_id ] : '';
	$rate         = test_getRate( $material_key );

	$sum   = $sqm_value * $rate;
	$basic = $sqm_value * $rate;

	$breakdown['material_rate'] = $rate;
	$breakdown['base_price']    = $sum;

	// Earth ALU discount (before discount_custom)
	if ( $material_id === 187 ) {
		$discount_rate = 0;
		if ( intval( $products['property_style'] ) === 27 ) {
			$discount_rate = 5.45;
		} elseif ( intval( $products['property_style'] ) === 28 ) {
			$discount_rate = 3.45;
		}
		if ( $discount_rate > 0 ) {
			$sum   -= ( $rate * $discount_rate ) / 100;
			$basic -= ( $basic * $discount_rate ) / 100;
			$breakdown['alu_discount'] = $discount_rate;
		}
	}

	// -- Phase 3: Custom discount --
	if ( ! empty( $discount_custom ) || $discount_custom > 0 ) {
		$discount_amount = floatval( number_format( ( ( $discount_custom * $basic ) / 100 ), 2, '.', '' ) );
		$sum   = $sum - $discount_amount;
		$basic = $sum;
		$breakdown['custom_discount']        = $discount_custom;
		$breakdown['custom_discount_amount'] = $discount_amount;
	}

	// -- Phase 4: Style surcharges --
	$style = intval( $products['property_style'] );

	// Solid
	if ( in_array( $style, $solid_styles, true ) ) {
		$solid_rate = test_getRate( 'Solid' );
		$sum += ( $solid_rate * $basic ) / 100;
		$breakdown['solid'] = $solid_rate;
	}
	// Shaped
	if ( $style === 33 || $style === 43 ) {
		$shaped_rate = test_getRate( 'Shaped' );
		$sum += ( $shaped_rate * $basic ) / 100;
		$breakdown['shaped'] = $shaped_rate;
	}
	// French Door
	if ( $style === 34 ) {
		$fd_rate = test_getRate( 'French_Door' );
		$sum += $fd_rate;
		$breakdown['french_door'] = $fd_rate;
	}
	// Tracked
	$width_track = intval( $products['property_width'] );
	if ( $style === 35 || $style === 39 || $style === 41 ) {
		$tracked_rate = test_getRate( 'Tracked' );
		$sum += $tracked_rate * ( $width_track / 1000 );
		$breakdown['tracked'] = $tracked_rate;
	}
	// TrackedByPass
	if ( $style === 37 || $style === 38 || $style === 40 ) {
		$tbp_rate = test_getRate( 'TrackedByPass' );
		$sum += $tbp_rate * ( $width_track / 1000 );
		$breakdown['tracked_bypass'] = $tbp_rate;

		// Extra tracks (3+)
		$tracks_number = intval( $products['property_tracksnumber'] ?? 0 );
		if ( $tracks_number >= 3 ) {
			// Fallback: hardcoded 71 when no user meta (global fallback path)
			$extra_track_rate = test_getRate( 'Tracked' );
			if ( empty( $extra_track_rate ) ) {
				$extra_track_rate = 71;
			}
			$sum += $extra_track_rate * ( $tracks_number - 2 ) * ( $width_track / 1000 );
			$breakdown['extra_tracks'] = $tracks_number - 2;
		}
	}

	// -- Phase 5: Option surcharges --

	// Light blocks
	if ( ( $products['property_lightblocks'] ?? '' ) === 'Yes' ) {
		$lb_rate = test_getRate( 'Light_block' );
		$sum += ( $lb_rate * $basic ) / 100;
		$breakdown['light_block'] = $lb_rate;
	}

	// Arched
	if ( $style === 36 || $style === 42 ) {
		$arched_rate = test_getRate( 'Arched' );
		$sum += ( $arched_rate * $basic ) / 100;
		$breakdown['arched'] = $arched_rate;
	}

	// Combi
	if ( $style === 229 || $style === 233 || $style === 40 || $style === 41 ) {
		$combi_rate = test_getRate( 'Combi' );
		$sum += ( $combi_rate * $basic ) / 100;
		$breakdown['combi'] = $combi_rate;
	}

	// Inside fit
	if ( intval( $products['property_fit'] ?? 0 ) === 56 ) {
		$inside_rate = test_getRate( 'Inside' );
		$sum += ( $inside_rate * $basic ) / 100;
		$breakdown['inside'] = $inside_rate;
	}

	// Frame type surcharges
	$frametype = intval( $products['property_frametype'] );

	if ( $frametype === 171 ) {
		$p4028x_rate = test_getRate( 'P4028X' );
		$sum += ( $p4028x_rate * $basic ) / 100;
		$breakdown['P4028X'] = $p4028x_rate;

		$bb_colour = $products['property_blackoutblindcolour'] ?? '';
		if ( ! empty( $bb_colour ) && $bb_colour != 390 ) {
			$bb_rate = test_getRate( 'blackoutblind' );
			$sum += $bb_rate * $sqm_value_blackout;
			$breakdown['blackoutblind'] = $bb_rate;
		}

		if ( ! empty( $products['property_tposttype'] ) ) {
			$tp_bb_rate = test_getRate( 'tposttype_blackout' );
			$sum += ( $tp_bb_rate * $basic ) / 100;
			$breakdown['tposttype_blackout'] = $tp_bb_rate;
		}

		if ( ! empty( $products['bay-post-type'] ) ) {
			$bp_bb_rate = test_getRate( 'bposttype_blackout' );
			$sum += ( $bp_bb_rate * $basic ) / 100;
			$breakdown['bposttype_blackout'] = $bp_bb_rate;
		}
	}

	if ( $frametype === 322 ) {
		$p4008t_rate = test_getRate( 'P4008T' );
		$sum += ( $p4008t_rate * $basic ) / 100;
		$breakdown['P4008T'] = $p4008t_rate;
	}
	if ( $frametype === 353 ) {
		$f4008t_rate = test_getRate( '4008T' );
		$sum += ( $f4008t_rate * $basic ) / 100;
		$breakdown['4008T'] = $f4008t_rate;
	}
	if ( $frametype === 319 ) {
		$p4008w_rate = test_getRate( 'P4008W' );
		$sum += ( $p4008w_rate * $basic ) / 100;
		$breakdown['P4008W'] = $p4008w_rate;
	}

	// Flat Louver (Basswood/BasswoodPlus only)
	if ( ( $material_id === 139 || $material_id === 147 ) && intval( $products['property_bladesize'] ?? 0 ) === 52 ) {
		$fl_rate = test_getRate( 'Flat_Louver' );
		$sum += ( $fl_rate * $basic ) / 100;
		$breakdown['flat_louver'] = $fl_rate;
	}

	// -- Phase 6: Buildout --
	$builtout = intval( $products['property_builtout'] ?? 0 );
	if ( strlen( (string) $builtout ) > 0 && ! empty( $builtout ) ) {
		$frdepth = isset( $framesType[ $frametype ] ) ? $framesType[ $frametype ] : 0;
		$sum_build_frame = $frdepth + $builtout;
		if ( $sum_build_frame <= 100 ) {
			$bo_rate = test_getRate( 'Buildout' );
			$sum += ( $bo_rate * $basic ) / 100;
			$breakdown['buildout']       = $bo_rate;
			$breakdown['buildout_total'] = $sum_build_frame;
		} elseif ( $sum_build_frame > 100 ) {
			$sum += ( 20 * $basic ) / 100;
			$breakdown['buildout']       = 20;
			$breakdown['buildout_total'] = $sum_build_frame;
			$breakdown['buildout_hardcoded'] = true;
		}
	}

	// Concealed Rod
	if ( intval( $products['property_controltype'] ?? 0 ) === 403 ) {
		$cr_rate = test_getRate( 'Concealed_Rod' );
		$sum += ( $cr_rate * $basic ) / 100;
		$breakdown['concealed_rod'] = $cr_rate;
	}

	// Hidden Rod with Locking System
	if ( intval( $products['property_controltype'] ?? 0 ) === 387 ) {
		$hr_rate = test_getRate( 'Hidden_Rod_with_Locking_System' );
		// Note: in global fallback path, uses $result * $sqm_value (not % of basic)
		$sum += $hr_rate * $sqm_value;
		$breakdown['hidden_rod'] = $hr_rate;
	}

	// Stainless Steel hinge
	if ( intval( $products['property_hingecolour'] ?? 0 ) === 93 ) {
		$ss_rate = test_getRate( 'Stainless_Steel' );
		$sum += ( $ss_rate * $basic ) / 100;
		$breakdown['stainless_steel'] = $ss_rate;
	}

	// Hidden hinge
	if ( intval( $products['property_hingecolour'] ?? 0 ) === 186 ) {
		$hid_rate = test_getRate( 'Hidden' );
		$sum += ( $hid_rate * $basic ) / 100;
		$breakdown['hidden_hinge'] = $hid_rate;
	}

	// -- Phase 7: Post surcharges --

	// Bay angle
	$bayangle_keys = array();
	for ( $n = 1; $n <= 15; $n++ ) {
		$bayangle_keys[] = 'property_ba' . $n;
	}
	foreach ( $bayangle_keys as $ba_key ) {
		if ( ! empty( $products[ $ba_key ] ) && ( $products['bay-post-type'] ?? '' ) === 'normal' ) {
			$ba_val = intval( $products[ $ba_key ] );
			if ( $ba_val !== 90 && $ba_val !== 135 ) {
				$ba_rate = test_getRate( 'Bay_Angle' );
				$sum += ( $ba_rate * $basic ) / 100;
				$breakdown['bay_angle'] = $ba_rate;
				break;
			}
		}
	}

	// B-post flexible
	if ( ( $products['bay-post-type'] ?? '' ) === 'flexible' ) {
		$bf_rate = test_getRate( 'B_typeFlexible' );
		$sum += ( $bf_rate * $basic ) / 100;
		$breakdown['b_type_flexible'] = $bf_rate;
	}

	// B-post buildout
	for ( $n = 1; $n <= 15; $n++ ) {
		$bb_key = 'property_b_buildout' . $n;
		if ( ! empty( $products[ $bb_key ] ) ) {
			$bb_rate = test_getRate( 'B_Buildout' );
			$sum += ( $bb_rate * $basic ) / 100;
			$breakdown['b_buildout'] = $bb_rate;
			break;
		}
	}

	// G-post
	if ( ! empty( $products['property_g1'] ) ) {
		// Global fallback is hardcoded 3% (not from meta)
		$sum += ( 3 * $basic ) / 100;
		$breakdown['g_post'] = 3;
	}

	// T-post buildout
	for ( $n = 1; $n <= 15; $n++ ) {
		$tb_key = 'property_t_buildout' . $n;
		if ( ! empty( $products[ $tb_key ] ) ) {
			$tb_rate = test_getRate( 'T_Buildout' );
			$sum += ( $tb_rate * $basic ) / 100;
			$breakdown['t_buildout'] = $tb_rate;
			break;
		}
	}

	// T-post adjustable
	if ( ( $products['t-post-type'] ?? '' ) === 'adjustable' ) {
		$ta_rate = test_getRate( 'T_typeAdjustable' );
		$sum += ( $ta_rate * $basic ) / 100;
		$breakdown['t_type_adjustable'] = $ta_rate;
	}

	// C-post buildout
	for ( $n = 1; $n <= 15; $n++ ) {
		$cb_key = 'property_c_buildout' . $n;
		if ( ! empty( $products[ $cb_key ] ) ) {
			$cb_rate = test_getRate( 'C_Buildout' );
			$sum += ( $cb_rate * $basic ) / 100;
			$breakdown['c_buildout'] = $cb_rate;
			break;
		}
	}

	// -- Phase 8: Colors --
	$colour = intval( $products['property_shuttercolour'] ?? 0 );
	if ( in_array( $colour, $colors_20pct, true ) ) {
		$clr_rate = test_getRate( 'Colors' );
		$sum += ( $clr_rate * $basic ) / 100;
		$breakdown['colors_20pct'] = $clr_rate;
	}
	if ( in_array( $colour, $colors_10pct, true ) ) {
		$sum += ( 10 * $basic ) / 100;
		$breakdown['colors_10pct'] = 10;
	}

	// -- Phase 9: Accessories --

	// Ringpull (Solid styles only)
	if ( in_array( $style, $ringpull_styles, true ) ) {
		$rp = $products['property_ringpull'] ?? '';
		if ( ! empty( $rp ) && $rp !== 'No' ) {
			$rp_rate   = test_getRate( 'Ringpull' );
			$rp_volume = intval( $products['property_ringpull_volume'] ?? 0 );
			$sum += $rp_rate * $rp_volume;
			$breakdown['ringpull'] = $rp_rate;
			$breakdown['ringpull_volume'] = $rp_volume;
		}
	}

	// Central Lock
	$horizontal_mult = 1;
	if ( ( $products['property_horizontaltpost'] ?? '' ) === 'Yes' ) {
		$horizontal_mult = 2;
	}
	$layout_code = $products['property_layoutcode'] ?? '';
	$t_count = test_countT( $layout_code );
	if ( ( $products['property_central_lock'] ?? '' ) === 'Yes' ) {
		$t_count_add = ( $t_count > 0 ) ? $t_count : 1;
		$cl_rate = test_getRate( 'Central_Lock' );
		$sum += $cl_rate * $t_count_add * $horizontal_mult;
		$breakdown['central_lock'] = $cl_rate;
	}

	// Lock
	$locks = $products['property_locks'] ?? '';
	if ( ! empty( $locks ) && $locks === 'Yes' ) {
		if ( $material_id === 6 || $material_id === 138 ) {
			// Biowood/BiowoodPlus: hardcoded 58
			$sum += 58 * $horizontal_mult;
			$breakdown['lock_biowood'] = 58;
		} else {
			$lock_position = $products['property_lock_position'] ?? '';
			if ( ! empty( $lock_position ) ) {
				if ( $lock_position === 'Central Lock' ) {
					$sum += test_getRate( 'Central_Lock' ) * $horizontal_mult;
					$breakdown['lock_central'] = test_getRate( 'Central_Lock' );
				}
				if ( $lock_position === 'Top & Bottom Lock' ) {
					$sum += test_getRate( 'Top_Bottom_Lock' ) * $horizontal_mult;
					$breakdown['lock_top_bottom'] = test_getRate( 'Top_Bottom_Lock' );
				}
			} else {
				$lock_rate = test_getRate( 'Lock' );
				$sum += $lock_rate * 2 * $horizontal_mult;
				$breakdown['lock'] = $lock_rate;
			}
		}
	}

	// Panel width < 200mm
	if ( $layout_code === 'B' || $layout_code === 'T' || $layout_code === 'C' ) {
		$panels_width = test_calculatePanelsWidth( $layout_code, $width_track, $products );
		$panel_price  = test_getRate( 'panel_width_price' );
		foreach ( $panels_width as $panel_w ) {
			if ( $panel_w < 200 ) {
				$sum += $panel_price;
				$breakdown['panel_under_200mm'] = ( $breakdown['panel_under_200mm'] ?? 0 ) + 1;
			}
		}
	} else {
		$nr_panels = test_nrPanelsCount( $layout_code );
		if ( $nr_panels > 0 && ( $width_track / $nr_panels ) < 200 ) {
			$panel_price = test_getRate( 'panel_width_price' );
			$sum += $nr_panels * $panel_price;
			$breakdown['panel_under_200mm'] = $nr_panels;
		}
	}

	// Louver Lock (controltype 387)
	if ( intval( $products['property_controltype'] ?? 0 ) === 387 ) {
		$nrPanels = test_nrPanelsCount( $layout_code );
		$midCount = test_midrailDividerCounter(
			$products['property_midrailheight'] ?? 0,
			$products['property_midrailheight2'] ?? 0,
			$products['property_midraildivider1'] ?? 0,
			$products['property_midraildivider2'] ?? 0
		);
		$ll_rate = test_getRate( 'Louver_lock' );
		$sum += $ll_rate * $nrPanels * $midCount;
		$breakdown['louver_lock']  = $ll_rate;
		$breakdown['louver_panels'] = $nrPanels;
		$breakdown['louver_mid']    = $midCount;
	}

	// Spare Louvres
	$spare = $products['property_sparelouvres'] ?? '';
	if ( ! empty( $spare ) && $spare === 'Yes' ) {
		$sl_rate = test_getRate( 'Spare_Louvres' );
		$panels_lr = intval( $products['panels_left_right'] ?? 0 );
		$sum += $panels_lr * $sl_rate;
		$breakdown['spare_louvres'] = $sl_rate;
	}

	// SeaDelivery
	if ( $sea_delivery > 0 ) {
		$sum += $sea_delivery;
		$breakdown['sea_delivery'] = $sea_delivery;
	}

	// -- Phase 10: Sections (multi-window) --
	$nr_sections = intval( $products['property_nr_sections'] ?? 0 );
	if ( $nr_sections > 0 ) {
		for ( $sec_i = 1; $sec_i <= $nr_sections; $sec_i++ ) {
			$sec_tb_key = 'property_t_buildout1_' . $sec_i;
			if ( ! empty( $products[ $sec_tb_key ] ) ) {
				$sec_tb_rate = test_getRate( 'T_Buildout' );
				$sum += ( $sec_tb_rate * $basic ) / 100;
				$breakdown['section_t_buildout'] = ( $breakdown['section_t_buildout'] ?? 0 ) + 1;
				break;
			}

			$sec_tpt_key = 't-post-type' . $sec_i;
			if ( ! empty( $products[ $sec_tpt_key ] ) && $products[ $sec_tpt_key ] === 'adjustable' ) {
				$sec_ta_rate = test_getRate( 'T_typeAdjustable' );
				$sum += ( $sec_ta_rate * $basic ) / 100;
				$breakdown['section_t_adjustable'] = ( $breakdown['section_t_adjustable'] ?? 0 ) + 1;
			}

			if ( ! empty( $products['property_g1'] ) ) {
				$sum += ( 3 * $basic ) / 100;
				$breakdown['section_g_post'] = ( $breakdown['section_g_post'] ?? 0 ) + 1;
			}
		}
	}

	// -- Phase 11: Motorized --
	if ( ( $products['property_motorized'] ?? '' ) === 'Yes' ) {
		$nr_motors  = intval( $products['property_nrMotors'] ?? 0 );
		$nr_remotes = intval( $products['property_nrRemotes'] ?? 0 );
		$motor_price  = test_getRate( 'motor' );
		$remote_price = test_getRate( 'remote' );
		$sum += $nr_motors * $motor_price + $nr_remotes * $remote_price;
		$breakdown['motors']  = $nr_motors;
		$breakdown['remotes'] = $nr_remotes;
	}

	return array(
		'total'     => round( $sum, 2 ),
		'basic'     => round( $basic, 2 ),
		'breakdown' => $breakdown,
	);
}

/**
 * Calculate USD price for a product configuration.
 *
 * Mirrors the exact USD calculation in ajax-prod.php using only global
 * default rates (post_meta 1, dolar suffix).
 *
 * @since 1.0.0
 * @param array $products      Product configuration array.
 * @param array $framesType    Frame type depth mapping.
 * @return array Breakdown with 'total', 'basic', 'breakdown'.
 */
function calculate_usd_price( $products, $framesType ) {
	global $solid_styles, $stained_basswood_colors, $brushed_biowoodplus_colors, $painted_earth_colors, $materials_map;

	$sum   = 0;
	$basic = 0;
	$breakdown = array();

	// SQM
	$sqm_value = round( floatval( $products['property_total'] ), 2 );
	$sqm_value_blackout = 0;

	if ( intval( $products['property_frametype'] ) === 171 ) {
		$sqm_parts = test_blackoutSqms( $products );
		foreach ( $sqm_parts as $sqm ) {
			$sqm_value_blackout += ( $sqm < 1 ) ? 1 : floatval( number_format( $sqm, 2 ) );
		}
	} elseif ( $sqm_value < 0.5 ) {
		$sqm_value = 0.5;
	}

	// Base material price (USD)
	$material_id  = intval( $products['property_material'] );
	$material_key = isset( $materials_map[ $material_id ] ) ? $materials_map[ $material_id ] : '';
	$rate         = test_getRate( $material_key . '-dolar' );

	$sum   = $sqm_value * $rate;
	$basic = $sum;

	$breakdown['material_rate_usd'] = $rate;
	$breakdown['base_price_usd']    = $sum;

	$style = intval( $products['property_style'] );
	$width_track = intval( $products['property_width'] );

	// Flat Louver (before styles in USD)
	if ( ( $material_id === 139 || $material_id === 147 ) && intval( $products['property_bladesize'] ?? 0 ) === 52 ) {
		$fl_rate = test_getRate( 'Flat_Louver-dolar' );
		$sum += ( $fl_rate * $basic ) / 100;
		$breakdown['flat_louver_usd'] = $fl_rate;
	}

	// Solid
	if ( in_array( $style, $solid_styles, true ) ) {
		$val = test_getRate( 'Solid-dolar' );
		$sum += ( $val * $basic ) / 100;
	}
	// Shaped
	if ( $style === 33 || $style === 43 ) {
		$val = test_getRate( 'Shaped-dolar' );
		$sum += ( $val * $basic ) / 100;
	}
	// French Door
	if ( $style === 34 ) {
		$sum += test_getRate( 'French_Door-dolar' );
	}
	// Tracked (USD only style 35, not 39 or 41)
	if ( $style === 35 ) {
		$val = test_getRate( 'Tracked-dolar' );
		$sum += ( $val * $basic ) / 100;
	}
	// TrackedByPass (USD only style 37)
	if ( $style === 37 ) {
		$val = test_getRate( 'TrackedByPass-dolar' );
		$sum += ( $val * $basic ) / 100;
	}
	// Arched
	if ( $style === 36 || $style === 42 ) {
		$val = test_getRate( 'Arched-dolar' );
		$sum += ( $val * $basic ) / 100;
	}
	// Combi (USD only style 229, 233 -- not 40, 41)
	if ( $style === 229 || $style === 233 ) {
		$val = test_getRate( 'Combi-dolar' );
		$sum += ( $val * $basic ) / 100;
	}

	// Frame type surcharges
	$frametype = intval( $products['property_frametype'] );
	if ( $frametype === 171 ) {
		$val = test_getRate( 'P4028X-dolar' );
		$sum += ( $val * $basic ) / 100;

		$bb_val = test_getRate( 'blackoutblind-dolar' );
		if ( ! empty( $bb_val ) || $bb_val > 0 ) {
			$sum += $bb_val * $sqm_value_blackout;
		}

		if ( ! empty( $products['property_tposttype'] ) ) {
			$tp_val = test_getRate( 'tposttype_blackout-dolar' );
			if ( ! empty( $tp_val ) || $tp_val > 0 ) {
				$sum += ( $tp_val * $basic ) / 100;
			}
		}

		if ( ! empty( $products['bay-post-type'] ) ) {
			$bp_val = test_getRate( 'bposttype_blackout-dolar' );
			if ( ! empty( $bp_val ) || $bp_val > 0 ) {
				$sum += ( $bp_val * $basic ) / 100;
			}
		}
	}
	if ( $frametype === 322 ) {
		$val = test_getRate( 'P4008T-dolar' );
		$sum += ( $val * $basic ) / 100;
	}
	if ( $frametype === 353 ) {
		$val = test_getRate( '4008T-dolar' );
		$sum += ( $val * $basic ) / 100;
	}
	if ( $frametype === 319 ) {
		$val = test_getRate( 'P4008W-dolar' );
		$sum += ( $val * $basic ) / 100;
	}

	// Buildout
	$builtout = intval( $products['property_builtout'] ?? 0 );
	if ( strlen( (string) $builtout ) > 0 && ! empty( $builtout ) ) {
		$frdepth = isset( $framesType[ $frametype ] ) ? $framesType[ $frametype ] : 0;
		$sum_build_frame = $frdepth + $builtout;
		if ( $sum_build_frame <= 100 ) {
			$val = test_getRate( 'Buildout-dolar' );
			if ( ! empty( $val ) || $val > 0 ) {
				$sum += ( $val * $basic ) / 100;
			}
		} elseif ( $sum_build_frame > 100 ) {
			$sum += ( 20 * $basic ) / 100;
		}
	}

	// Concealed Rod
	if ( intval( $products['property_controltype'] ?? 0 ) === 403 ) {
		$val = test_getRate( 'Concealed_Rod-dolar' );
		$sum += ( $basic * $val ) / 100;
	}

	// Hidden Rod (USD path)
	if ( intval( $products['property_controltype'] ?? 0 ) === 387 ) {
		$val = test_getRate( 'Hidden_Rod_with_Locking_System-dolar' );
		$sum += $val * $sqm_value;
	}

	// Stainless Steel hinge
	if ( intval( $products['property_hingecolour'] ?? 0 ) === 93 ) {
		$val = test_getRate( 'Stainless_Steel-dolar' );
		$sum += ( $val * $basic ) / 100;
	}
	// Hidden hinge
	if ( intval( $products['property_hingecolour'] ?? 0 ) === 186 ) {
		$val = test_getRate( 'Hidden-dolar' );
		$sum += ( $val * $basic ) / 100;
	}

	// Bay angle
	for ( $n = 1; $n <= 15; $n++ ) {
		$ba_key = 'property_ba' . $n;
		if ( ! empty( $products[ $ba_key ] ) && ( $products['bay-post-type'] ?? '' ) === 'normal' ) {
			$ba_val = intval( $products[ $ba_key ] );
			if ( $ba_val !== 90 && $ba_val !== 135 ) {
				$val = test_getRate( 'Bay_Angle-dolar' );
				$sum += ( $val * $basic ) / 100;
				break;
			}
		}
	}

	// B-post flexible
	if ( ( $products['bay-post-type'] ?? '' ) === 'flexible' ) {
		$val = test_getRate( 'B_typeFlexible-dolar' );
		$sum += ( $val * $basic ) / 100;
	}

	// B-post buildout
	for ( $n = 1; $n <= 15; $n++ ) {
		if ( ! empty( $products[ 'property_b_buildout' . $n ] ) ) {
			$val = test_getRate( 'B_Buildout-dolar' );
			$sum += ( $val * $basic ) / 100;
			break;
		}
	}

	// T-post buildout
	for ( $n = 1; $n <= 15; $n++ ) {
		if ( ! empty( $products[ 'property_t_buildout' . $n ] ) ) {
			$val = test_getRate( 'T_Buildout-dolar' );
			$sum += ( $val * $basic ) / 100;
			break;
		}
	}

	// Sections T_Buildout
	if ( intval( $products['property_nr_sections'] ?? 0 ) > 0 ) {
		for ( $i = 1; $i <= 10; $i++ ) {
			$sec_tb_key = 'property_t_buildout1_' . $i;
			if ( ! empty( $products[ $sec_tb_key ] ) ) {
				$val = test_getRate( 'T_Buildout-dolar' );
				$sum += ( $val * $basic ) / 100;
				break;
			}
		}
	}

	// C-post buildout
	for ( $n = 1; $n <= 15; $n++ ) {
		if ( ! empty( $products[ 'property_c_buildout' . $n ] ) ) {
			$val = test_getRate( 'C_Buildout-dolar' );
			$sum += ( $val * $basic ) / 100;
			break;
		}
	}

	// USD-specific color surcharges
	$colour = intval( $products['property_shuttercolour'] ?? 0 );

	// Stained Basswood 14.57%
	if ( $material_id === 139 || $material_id === 147 ) {
		if ( in_array( $colour, $stained_basswood_colors, true ) ) {
			$sum += ( 14.57 * $basic ) / 100;
			$breakdown['stained_basswood'] = 14.57;
		}
	}
	// Brushed BiowoodPlus 35.64%
	if ( $material_id === 138 ) {
		if ( in_array( $colour, $brushed_biowoodplus_colors, true ) ) {
			$sum += ( 35.64 * $basic ) / 100;
			$breakdown['brushed_biowoodplus'] = 35.64;
		}
	}
	// Painted Earth 6.87%
	if ( $material_id === 187 ) {
		if ( in_array( $colour, $painted_earth_colors, true ) ) {
			$sum += ( 6.87 * $basic ) / 100;
			$breakdown['painted_earth'] = 6.87;
		}
	}

	// Ringpull
	$rp = $products['property_ringpull'] ?? '';
	if ( ! empty( $rp ) && $rp !== 'No' ) {
		$val = test_getRate( 'Ringpull-dolar' );
		$sum += $val * intval( $products['property_ringpull_volume'] ?? 0 );
	}

	// Lock (USD simplified -- no Biowood/position split)
	if ( ! empty( $products['property_locks'] ) && $products['property_locks'] === 'Yes' ) {
		$val = test_getRate( 'Lock-dolar' );
		$sum += $val * 2;
	}

	// Spare Louvres
	if ( ! empty( $products['property_sparelouvres'] ) && $products['property_sparelouvres'] === 'Yes' ) {
		$val = test_getRate( 'Spare_Louvres-dolar' );
		$sum += intval( $products['panels_left_right'] ?? 0 ) * $val;
	}

	// Panel width < 200mm
	$layout_code = $products['property_layoutcode'] ?? '';
	if ( $layout_code === 'B' || $layout_code === 'T' || $layout_code === 'C' ) {
		$panels_width = test_calculatePanelsWidth( $layout_code, $width_track, $products );
		$panel_price  = test_getRate( 'dolar_price-panel_width_price' );
		foreach ( $panels_width as $panel_w ) {
			if ( $panel_w < 200 ) {
				$sum += $panel_price;
			}
		}
	} else {
		$nr_panels = test_nrPanelsCount( $layout_code );
		if ( $nr_panels > 0 && ( $width_track / $nr_panels ) < 200 ) {
			$sum += $nr_panels * test_getRate( 'dolar_price-panel_width_price' );
		}
	}

	// Motorized
	if ( ( $products['property_motorized'] ?? '' ) === 'Yes' ) {
		$nr_motors  = intval( $products['property_nrMotors'] ?? 0 );
		$nr_remotes = intval( $products['property_nrRemotes'] ?? 0 );
		$sum += $nr_motors * test_getRate( 'motor-dolar' );
		$sum += $nr_remotes * test_getRate( 'remote-dolar' );
	}

	return array(
		'total'     => round( $sum, 2 ),
		'basic'     => round( $basic, 2 ),
		'breakdown' => $breakdown,
	);
}

// -----------------------------------------------------------------------
// 5. Default product configuration (base template)
// -----------------------------------------------------------------------

/**
 * Returns a base product configuration with sensible defaults.
 *
 * @since 1.0.0
 * @return array Default product configuration.
 */
function get_default_product() {
	return array(
		'page_title'                  => 'Shutter-Test',
		'property_room_other'         => 'Test Room',
		'property_width'              => 1000,
		'property_height'             => 1000,
		'property_total'              => 1.0,
		'property_material'           => 137,
		'property_style'              => 0,
		'property_frametype'          => 289,
		'property_layoutcode'         => 'LR',
		'property_builtout'           => 0,
		'property_bladesize'          => 0,
		'property_fit'                => 0,
		'property_hingecolour'        => 0,
		'property_controltype'        => 0,
		'property_shuttercolour'      => 0,
		'property_shuttercolour_other' => '',
		'property_lightblocks'        => '',
		'property_locks'              => '',
		'property_lock_position'      => '',
		'property_central_lock'       => '',
		'property_ringpull'           => '',
		'property_ringpull_volume'    => 0,
		'property_sparelouvres'       => '',
		'property_motorized'          => '',
		'property_horizontaltpost'    => '',
		'property_tracksnumber'       => 0,
		'property_nr_sections'        => 0,
		'property_midrailheight'      => 0,
		'property_midrailheight2'     => 0,
		'property_midraildivider1'    => 0,
		'property_midraildivider2'    => 0,
		'property_solidpanelheight'   => 0,
		'panels_left_right'           => 0,
		'property_g1'                 => '',
		'property_nrMotors'           => 0,
		'property_nrRemotes'          => 0,
		'bay-post-type'               => '',
		't-post-type'                 => '',
		'property_tposttype'          => '',
		'property_blackoutblindcolour' => '',
		'quantity'                    => 1,
		'customer_id'                 => 0,
		'order_edit'                  => 0,
		'product_id'                  => 0,
		'edit_customer'               => 0,
	);
}

// -----------------------------------------------------------------------
// 6. Test case definitions (20+ cases)
// -----------------------------------------------------------------------

$test_cases = array(

	// ===================================================================
	// GROUP 1: Basic materials (8 tests -- one per material, 1 SQM)
	// ===================================================================
	array(
		'name'     => 'Earth basic 1sqm',
		'group'    => 'Basic Materials',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 187,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Ecowood basic 1sqm',
		'group'    => 'Basic Materials',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 188,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green basic 1sqm',
		'group'    => 'Basic Materials',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'EcowoodPlus basic 1sqm',
		'group'    => 'Basic Materials',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 5,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'BiowoodPlus basic 1sqm',
		'group'    => 'Basic Materials',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 138,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Biowood basic 1sqm',
		'group'    => 'Basic Materials',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 6,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Basswood basic 1sqm',
		'group'    => 'Basic Materials',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 147,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'BasswoodPlus basic 1sqm',
		'group'    => 'Basic Materials',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 139,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),

	// ===================================================================
	// GROUP 2: SQM edge cases
	// ===================================================================
	array(
		'name'     => 'Green minimum 0.5sqm (below threshold)',
		'group'    => 'SQM Edge Cases',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_total'    => 0.3,
			'property_width'    => 500,
			'property_height'   => 600,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green large 3sqm',
		'group'    => 'SQM Edge Cases',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_total'    => 3.0,
			'property_width'    => 2000,
			'property_height'   => 1500,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),

	// ===================================================================
	// GROUP 3: Earth ALU discounts
	// ===================================================================
	array(
		'name'     => 'Earth + ALU Panel Only (style 27) -5.45%',
		'group'    => 'ALU Discounts',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 187,
			'property_style'    => 27,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Earth + ALU Fixed (style 28) -3.45%',
		'group'    => 'ALU Discounts',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 187,
			'property_style'    => 28,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),

	// ===================================================================
	// GROUP 4: Style surcharges
	// ===================================================================
	array(
		'name'     => 'Green + Solid (style 221)',
		'group'    => 'Style Surcharges',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_style'    => 221,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Solid variant (style 230)',
		'group'    => 'Style Surcharges',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_style'    => 230,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Shaped (style 33)',
		'group'    => 'Style Surcharges',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_style'    => 33,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + French Door (style 34)',
		'group'    => 'Style Surcharges',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_style'    => 34,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Tracked (style 35) 2m wide',
		'group'    => 'Style Surcharges',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_style'    => 35,
			'property_total'    => 2.0,
			'property_width'    => 2000,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + TrackedByPass (style 37)',
		'group'    => 'Style Surcharges',
		'products' => array_merge( get_default_product(), array(
			'property_material'     => 137,
			'property_style'        => 37,
			'property_total'        => 1.5,
			'property_width'        => 1500,
			'property_tracksnumber' => 2,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + TrackedByPass (style 37) + 4 tracks',
		'group'    => 'Style Surcharges',
		'products' => array_merge( get_default_product(), array(
			'property_material'     => 137,
			'property_style'        => 37,
			'property_total'        => 1.5,
			'property_width'        => 1500,
			'property_tracksnumber' => 4,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Arched (style 36)',
		'group'    => 'Style Surcharges',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_style'    => 36,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Combi (style 229)',
		'group'    => 'Style Surcharges',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_style'    => 229,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),

	// ===================================================================
	// GROUP 5: Custom discount
	// ===================================================================
	array(
		'name'     => 'Green + 10% custom discount',
		'group'    => 'Discount',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_total'    => 1.0,
		) ),
		'discount' => 10,
		'sea'      => 0,
	),

	// ===================================================================
	// GROUP 6: Option surcharges
	// ===================================================================
	array(
		'name'     => 'Basswood + Flat Louver (bladesize 52)',
		'group'    => 'Options',
		'products' => array_merge( get_default_product(), array(
			'property_material'  => 147,
			'property_bladesize' => 52,
			'property_total'     => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Inside fit (fit 56)',
		'group'    => 'Options',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_fit'      => 56,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Stainless Steel hinge (93)',
		'group'    => 'Options',
		'products' => array_merge( get_default_product(), array(
			'property_material'    => 137,
			'property_hingecolour' => 93,
			'property_total'       => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Hidden hinge (186)',
		'group'    => 'Options',
		'products' => array_merge( get_default_product(), array(
			'property_material'    => 137,
			'property_hingecolour' => 186,
			'property_total'       => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Concealed Rod (403)',
		'group'    => 'Options',
		'products' => array_merge( get_default_product(), array(
			'property_material'    => 137,
			'property_controltype' => 403,
			'property_total'       => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Hidden Rod (387) + Louver Lock',
		'group'    => 'Options',
		'products' => array_merge( get_default_product(), array(
			'property_material'       => 137,
			'property_controltype'    => 387,
			'property_total'          => 1.0,
			'property_layoutcode'     => 'LR',
			'property_midrailheight'  => 500,
			'property_midrailheight2' => 0,
			'property_midraildivider1' => 0,
			'property_midraildivider2' => 0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Light Blocks',
		'group'    => 'Options',
		'products' => array_merge( get_default_product(), array(
			'property_material'    => 137,
			'property_lightblocks' => 'Yes',
			'property_total'       => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),

	// ===================================================================
	// GROUP 7: Buildout
	// ===================================================================
	array(
		'name'     => 'Green + buildout 30mm (frame 289=60mm, total=90 <=100)',
		'group'    => 'Buildout',
		'products' => array_merge( get_default_product(), array(
			'property_material'  => 137,
			'property_builtout'  => 30,
			'property_frametype' => 289,
			'property_total'     => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + buildout 50mm (frame 289=60mm, total=110 >100)',
		'group'    => 'Buildout',
		'products' => array_merge( get_default_product(), array(
			'property_material'  => 137,
			'property_builtout'  => 50,
			'property_frametype' => 289,
			'property_total'     => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),

	// ===================================================================
	// GROUP 8: Colors
	// ===================================================================
	array(
		'name'     => 'Green + custom color 20% (colour 264)',
		'group'    => 'Colors',
		'products' => array_merge( get_default_product(), array(
			'property_material'      => 137,
			'property_shuttercolour' => 264,
			'property_total'         => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + color 10% (colour 262)',
		'group'    => 'Colors',
		'products' => array_merge( get_default_product(), array(
			'property_material'      => 137,
			'property_shuttercolour' => 262,
			'property_total'         => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),

	// ===================================================================
	// GROUP 9: Accessories
	// ===================================================================
	array(
		'name'     => 'Green + Solid + Ringpull x3',
		'group'    => 'Accessories',
		'products' => array_merge( get_default_product(), array(
			'property_material'       => 137,
			'property_style'          => 221,
			'property_ringpull'       => 'Yes',
			'property_ringpull_volume' => 3,
			'property_total'          => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Biowood + Lock (hardcoded 58)',
		'group'    => 'Accessories',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 6,
			'property_locks'    => 'Yes',
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Lock (non-Biowood)',
		'group'    => 'Accessories',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_locks'    => 'Yes',
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + Spare Louvres (4 panels)',
		'group'    => 'Accessories',
		'products' => array_merge( get_default_product(), array(
			'property_material'    => 137,
			'property_sparelouvres' => 'Yes',
			'panels_left_right'    => 4,
			'property_total'       => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),

	// ===================================================================
	// GROUP 10: SeaDelivery
	// ===================================================================
	array(
		'name'     => 'Green + SeaDelivery',
		'group'    => 'SeaDelivery',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 137,
			'property_total'    => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 25.0,
	),

	// ===================================================================
	// GROUP 11: Post surcharges
	// ===================================================================
	array(
		'name'     => 'Green + G-post (3% hardcoded)',
		'group'    => 'Post Surcharges',
		'products' => array_merge( get_default_product(), array(
			'property_material'   => 137,
			'property_total'      => 1.0,
			'property_layoutcode' => 'LRTLR',
			'property_g1'         => 500,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + T-post buildout',
		'group'    => 'Post Surcharges',
		'products' => array_merge( get_default_product(), array(
			'property_material'      => 137,
			'property_total'         => 1.0,
			'property_layoutcode'    => 'LRTLR',
			'property_t_buildout1'   => 20,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + T-post adjustable',
		'group'    => 'Post Surcharges',
		'products' => array_merge( get_default_product(), array(
			'property_material'   => 137,
			'property_total'      => 1.0,
			'property_layoutcode' => 'LRTLR',
			't-post-type'         => 'adjustable',
		) ),
		'discount' => 0,
		'sea'      => 0,
	),

	// ===================================================================
	// GROUP 12: Complex combination
	// ===================================================================
	array(
		'name'     => 'Green + Solid + Inside + Buildout<=100 + Color20% + Lock',
		'group'    => 'Complex',
		'products' => array_merge( get_default_product(), array(
			'property_material'      => 137,
			'property_style'         => 221,
			'property_fit'           => 56,
			'property_builtout'      => 30,
			'property_frametype'     => 289,
			'property_shuttercolour' => 264,
			'property_locks'         => 'Yes',
			'property_total'         => 1.5,
			'property_width'         => 1500,
			'property_height'        => 1000,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Earth + ALU Panel + Discount 5% + SeaDelivery',
		'group'    => 'Complex',
		'products' => array_merge( get_default_product(), array(
			'property_material' => 187,
			'property_style'    => 27,
			'property_total'    => 2.0,
			'property_width'    => 2000,
			'property_height'   => 1000,
		) ),
		'discount' => 5,
		'sea'      => 25.0,
	),

	// ===================================================================
	// GROUP 13: Frame type surcharges
	// ===================================================================
	array(
		'name'     => 'Green + P4008T frametype (322)',
		'group'    => 'Frame Type',
		'products' => array_merge( get_default_product(), array(
			'property_material'  => 137,
			'property_frametype' => 322,
			'property_total'     => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
	array(
		'name'     => 'Green + P4008W frametype (319)',
		'group'    => 'Frame Type',
		'products' => array_merge( get_default_product(), array(
			'property_material'  => 137,
			'property_frametype' => 319,
			'property_total'     => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),

	// ===================================================================
	// GROUP 14: Motorized
	// ===================================================================
	array(
		'name'     => 'Green + Motorized (2 motors, 1 remote)',
		'group'    => 'Motorized',
		'products' => array_merge( get_default_product(), array(
			'property_material'  => 137,
			'property_motorized' => 'Yes',
			'property_nrMotors'  => 2,
			'property_nrRemotes' => 1,
			'property_total'     => 1.0,
		) ),
		'discount' => 0,
		'sea'      => 0,
	),
);

// -----------------------------------------------------------------------
// 7. Run tests and collect results
// -----------------------------------------------------------------------

$results      = array();
$pass_count   = 0;
$fail_count   = 0;
$total_tests  = count( $test_cases );

// Load all global rates for the summary
$rate_keys = array(
	'Earth', 'Ecowood', 'Green', 'EcowoodPlus', 'BiowoodPlus', 'Biowood',
	'Basswood', 'BasswoodPlus', 'Solid', 'Shaped', 'French_Door', 'Tracked',
	'TrackedByPass', 'Light_block', 'Arched', 'Combi', 'Inside', 'P4028X',
	'blackoutblind', 'P4008T', '4008T', 'P4008W', 'Buildout', 'Concealed_Rod',
	'Hidden_Rod_with_Locking_System', 'Stainless_Steel', 'Hidden', 'Bay_Angle',
	'B_typeFlexible', 'B_Buildout', 'G_post', 'T_Buildout', 'T_typeAdjustable',
	'C_Buildout', 'Colors', 'Ringpull', 'Lock', 'Louver_lock', 'Spare_Louvres',
	'SeaDelivery', 'Flat_Louver', 'Central_Lock', 'Top_Bottom_Lock',
	'panel_width_price', 'motor', 'remote', 'train_price',
);

$global_rates = array();
foreach ( $rate_keys as $key ) {
	$global_rates[ $key ] = get_post_meta( 1, $key, true );
}

// Also get USD rates
$usd_rate_keys = array(
	'Earth-dolar', 'Ecowood-dolar', 'Green-dolar', 'EcowoodPlus-dolar',
	'BiowoodPlus-dolar', 'Biowood-dolar', 'Basswood-dolar', 'BasswoodPlus-dolar',
	'Solid-dolar', 'Shaped-dolar', 'French_Door-dolar', 'Tracked-dolar',
	'TrackedByPass-dolar', 'Arched-dolar', 'Combi-dolar', 'P4028X-dolar',
	'blackoutblind-dolar', 'P4008T-dolar', '4008T-dolar', 'P4008W-dolar',
	'Buildout-dolar', 'Concealed_Rod-dolar', 'Hidden_Rod_with_Locking_System-dolar',
	'Stainless_Steel-dolar', 'Hidden-dolar', 'Bay_Angle-dolar', 'B_typeFlexible-dolar',
	'B_Buildout-dolar', 'T_Buildout-dolar', 'C_Buildout-dolar',
	'Flat_Louver-dolar', 'Ringpull-dolar', 'Lock-dolar', 'Spare_Louvres-dolar',
	'dolar_price-panel_width_price', 'motor-dolar', 'remote-dolar',
);

foreach ( $usd_rate_keys as $key ) {
	$global_rates[ $key ] = get_post_meta( 1, $key, true );
}

// Load expected results from JSON if it exists
$json_file  = __DIR__ . '/pricing-test-data.json';
$expected   = array();
$mode       = 'BASELINE'; // BASELINE = capture, VERIFY = compare

if ( file_exists( $json_file ) ) {
	$json_content = file_get_contents( $json_file );
	$expected     = json_decode( $json_content, true );
	if ( is_array( $expected ) && ! empty( $expected['test_results'] ) ) {
		$mode = 'VERIFY';
	}
}

// Run each test case
foreach ( $test_cases as $idx => $test ) {
	$gbp_result = calculate_gbp_price(
		$test['products'],
		$test['discount'],
		$test['sea'],
		$framesType
	);

	$usd_result = calculate_usd_price(
		$test['products'],
		$framesType
	);

	$material_id  = intval( $test['products']['property_material'] );
	$material_name = isset( $materials_map[ $material_id ] ) ? $materials_map[ $material_id ] : 'Unknown';

	$status = 'BASELINE';
	if ( $mode === 'VERIFY' && isset( $expected['test_results'][ $idx ] ) ) {
		$exp_gbp = floatval( $expected['test_results'][ $idx ]['gbp_price'] );
		$exp_usd = floatval( $expected['test_results'][ $idx ]['usd_price'] );
		$gbp_match = ( abs( $gbp_result['total'] - $exp_gbp ) < 0.01 );
		$usd_match = ( abs( $usd_result['total'] - $exp_usd ) < 0.01 );
		if ( $gbp_match && $usd_match ) {
			$status = 'PASS';
			$pass_count++;
		} else {
			$status = 'FAIL';
			$fail_count++;
		}
	}

	$results[] = array(
		'name'          => $test['name'],
		'group'         => $test['group'],
		'material'      => $material_name,
		'sqm'           => $gbp_result['breakdown']['sqm'],
		'gbp_price'     => $gbp_result['total'],
		'usd_price'     => $usd_result['total'],
		'gbp_basic'     => $gbp_result['basic'],
		'gbp_breakdown' => $gbp_result['breakdown'],
		'usd_breakdown' => $usd_result['breakdown'],
		'status'        => $status,
		'expected_gbp'  => ( $mode === 'VERIFY' ) ? ( $expected['test_results'][ $idx ]['gbp_price'] ?? 'N/A' ) : 'N/A',
		'expected_usd'  => ( $mode === 'VERIFY' ) ? ( $expected['test_results'][ $idx ]['usd_price'] ?? 'N/A' ) : 'N/A',
	);
}

// -----------------------------------------------------------------------
// 8. Save baseline JSON (first run only, or explicit save)
// -----------------------------------------------------------------------

$save_baseline = ( $mode === 'BASELINE' ) || isset( $_GET['save'] );
if ( $save_baseline ) {
	$json_output = array(
		'generated'     => date( 'Y-m-d H:i:s' ),
		'description'   => 'Pricing regression test baseline -- expected GBP and USD prices',
		'global_rates'  => $global_rates,
		'test_results'  => array(),
	);
	foreach ( $results as $idx => $r ) {
		$json_output['test_results'][ $idx ] = array(
			'name'          => $r['name'],
			'group'         => $r['group'],
			'material'      => $r['material'],
			'sqm'           => $r['sqm'],
			'gbp_price'     => $r['gbp_price'],
			'usd_price'     => $r['usd_price'],
			'gbp_basic'     => $r['gbp_basic'],
			'gbp_breakdown' => $r['gbp_breakdown'],
			'usd_breakdown' => $r['usd_breakdown'],
		);
	}
	file_put_contents( $json_file, json_encode( $json_output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
}

// -----------------------------------------------------------------------
// 9. Output results
// -----------------------------------------------------------------------

if ( $is_cli ) {
	// CLI output
	echo "\n";
	echo "=================================================================\n";
	echo "  PRICING REGRESSION TEST BASELINE\n";
	echo "  Mode: {$mode} | Date: " . date( 'Y-m-d H:i:s' ) . "\n";
	echo "=================================================================\n\n";

	if ( $frames_map_mismatch ) {
		echo "FRAME DEPTH MAP MISMATCH (test copy vs includes/pricing-maps.php):\n";
		foreach ( $frames_map_mismatch as $fid => $msg ) {
			echo "  frame {$fid}: {$msg}\n";
		}
		echo "\n";
	}

	$current_group = '';
	foreach ( $results as $r ) {
		if ( $r['group'] !== $current_group ) {
			$current_group = $r['group'];
			echo "\n--- {$current_group} ---\n";
		}

		$gbp_str = number_format( $r['gbp_price'], 2 );
		$usd_str = number_format( $r['usd_price'], 2 );
		$status_str = $r['status'];

		if ( $r['status'] === 'FAIL' ) {
			$status_str = "FAIL (expected GBP: {$r['expected_gbp']}, USD: {$r['expected_usd']})";
		}

		printf(
			"  [%s] %-55s | GBP: %10s | USD: %10s\n",
			$status_str,
			$r['name'],
			$gbp_str,
			$usd_str
		);
	}

	echo "\n=================================================================\n";
	echo "  Total: {$total_tests} tests\n";
	if ( $mode === 'VERIFY' ) {
		echo "  Passed: {$pass_count} | Failed: {$fail_count}\n";
	} else {
		echo "  Baseline saved to: {$json_file}\n";
	}
	echo "=================================================================\n\n";

} else {
	// HTML output
	?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pricing Regression Test Baseline</title>
<style>
	body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; margin: 20px; background: #f5f5f5; color: #333; }
	h1 { color: #1a1a2e; border-bottom: 2px solid #16213e; padding-bottom: 10px; }
	h2 { color: #16213e; margin-top: 30px; }
	.meta { color: #666; font-size: 14px; margin-bottom: 20px; }
	table { border-collapse: collapse; width: 100%; margin-bottom: 30px; background: white; box-shadow: 0 1px 3px rgba(0,0,0,0.12); }
	th { background: #16213e; color: white; padding: 10px 12px; text-align: left; font-size: 13px; }
	td { padding: 8px 12px; border-bottom: 1px solid #e0e0e0; font-size: 13px; }
	tr:hover { background: #f8f9fa; }
	.group-header td { background: #e8eaf6; font-weight: bold; color: #1a237e; font-size: 14px; }
	.price { text-align: right; font-family: 'Courier New', monospace; }
	.status-baseline { color: #1565c0; font-weight: bold; }
	.status-pass { color: #2e7d32; font-weight: bold; }
	.status-fail { color: #c62828; font-weight: bold; background: #ffebee; }
	.summary { padding: 15px 20px; border-radius: 6px; margin: 20px 0; font-size: 15px; }
	.summary-baseline { background: #e3f2fd; border: 1px solid #90caf9; }
	.summary-pass { background: #e8f5e9; border: 1px solid #a5d6a7; }
	.summary-fail { background: #ffebee; border: 1px solid #ef9a9a; }
	.rates-table th { background: #37474f; font-size: 12px; }
	.rates-table td { font-size: 12px; font-family: 'Courier New', monospace; }
	details { margin: 10px 0; }
	summary { cursor: pointer; color: #1565c0; font-weight: bold; }
	.breakdown { font-size: 11px; color: #666; }
	.actions { margin: 20px 0; }
	.actions a { display: inline-block; padding: 8px 16px; background: #1565c0; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px; }
	.actions a:hover { background: #0d47a1; }
</style>
</head>
<body>

<h1>Pricing Regression Test Baseline</h1>
<div class="meta">
	<strong>Mode:</strong> <?php echo esc_html( $mode ); ?> |
	<strong>Date:</strong> <?php echo esc_html( date( 'Y-m-d H:i:s' ) ); ?> |
	<strong>Tests:</strong> <?php echo esc_html( $total_tests ); ?>
	<?php if ( $mode === 'VERIFY' ) : ?>
	| <strong>Passed:</strong> <?php echo esc_html( $pass_count ); ?>
	| <strong>Failed:</strong> <?php echo esc_html( $fail_count ); ?>
	<?php endif; ?>
</div>

<?php if ( $mode === 'BASELINE' ) : ?>
<div class="summary summary-baseline">
	Baseline captured. Expected values saved to <code>pricing-test-data.json</code>.
	Future runs will compare against these values.
</div>
<?php elseif ( $fail_count === 0 ) : ?>
<div class="summary summary-pass">
	All <?php echo esc_html( $total_tests ); ?> tests PASSED. Pricing calculations match the baseline.
</div>
<?php else : ?>
<div class="summary summary-fail">
	<?php echo esc_html( $fail_count ); ?> test(s) FAILED. Pricing calculations have diverged from the baseline.
</div>
<?php endif; ?>

<div class="actions">
	<a href="?save=1">Re-save Baseline</a>
</div>

<h2>Test Results</h2>
<table>
<thead>
<tr>
	<th>#</th>
	<th>Test Name</th>
	<th>Material</th>
	<th>SQM</th>
	<th>GBP Price</th>
	<th>USD Price</th>
	<th>Status</th>
	<?php if ( $mode === 'VERIFY' ) : ?>
	<th>Expected GBP</th>
	<th>Expected USD</th>
	<?php endif; ?>
</tr>
</thead>
<tbody>
<?php
$current_group = '';
foreach ( $results as $idx => $r ) :
	if ( $r['group'] !== $current_group ) :
		$current_group = $r['group'];
		$colspan = ( $mode === 'VERIFY' ) ? 9 : 7;
?>
<tr class="group-header"><td colspan="<?php echo $colspan; ?>"><?php echo esc_html( $current_group ); ?></td></tr>
<?php endif; ?>
<tr>
	<td><?php echo esc_html( $idx + 1 ); ?></td>
	<td>
		<?php echo esc_html( $r['name'] ); ?>
		<div class="breakdown">
			<?php
			$bd_parts = array();
			foreach ( $r['gbp_breakdown'] as $bk => $bv ) {
				if ( $bk === 'sqm' || $bk === 'sqm_blackout' ) continue;
				if ( is_bool( $bv ) ) $bv = $bv ? 'yes' : 'no';
				$bd_parts[] = $bk . '=' . $bv;
			}
			echo esc_html( implode( ', ', $bd_parts ) );
			?>
		</div>
	</td>
	<td><?php echo esc_html( $r['material'] ); ?></td>
	<td class="price"><?php echo esc_html( $r['sqm'] ); ?></td>
	<td class="price">&pound;<?php echo esc_html( number_format( $r['gbp_price'], 2 ) ); ?></td>
	<td class="price">$<?php echo esc_html( number_format( $r['usd_price'], 2 ) ); ?></td>
	<td class="status-<?php echo strtolower( $r['status'] ); ?>"><?php echo esc_html( $r['status'] ); ?></td>
	<?php if ( $mode === 'VERIFY' ) : ?>
	<td class="price">&pound;<?php echo esc_html( $r['expected_gbp'] ); ?></td>
	<td class="price">$<?php echo esc_html( $r['expected_usd'] ); ?></td>
	<?php endif; ?>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<h2>Global Rate Configuration (post_meta ID 1)</h2>
<details>
<summary>Click to expand GBP rates</summary>
<table class="rates-table">
<thead><tr><th>Meta Key</th><th>Value</th></tr></thead>
<tbody>
<?php foreach ( $rate_keys as $key ) : ?>
<tr>
	<td><?php echo esc_html( $key ); ?></td>
	<td><?php echo esc_html( $global_rates[ $key ] ); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</details>

<details>
<summary>Click to expand USD rates</summary>
<table class="rates-table">
<thead><tr><th>Meta Key</th><th>Value</th></tr></thead>
<tbody>
<?php foreach ( $usd_rate_keys as $key ) : ?>
<tr>
	<td><?php echo esc_html( $key ); ?></td>
	<td><?php echo esc_html( $global_rates[ $key ] ); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</details>

<h2>Frame Type Depths</h2>
<?php if ( $frames_map_mismatch ) : ?>
<p style="color:#c00; font-weight:bold;">Frame depth map differs from includes/pricing-maps.php:</p>
<ul>
<?php foreach ( $frames_map_mismatch as $fid => $msg ) : ?>
	<li><?php echo esc_html( "frame {$fid}: {$msg}" ); ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<details>
<summary>Click to expand</summary>
<table class="rates-table">
<thead><tr><th>Frame ID</th><th>Depth (mm)</th></tr></thead>
<tbody>
<?php foreach ( $framesType as $fid => $fdepth ) : ?>
<tr>
	<td><?php echo esc_html( $fid ); ?></td>
	<td><?php echo esc_html( $fdepth ); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</details>

<p style="color:#999; margin-top:40px; font-size:12px;">
	Generated by pricing-baseline.php | Shutter Module Regression Test Suite
</p>

</body>
</html>
<?php
}
