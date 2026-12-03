<?php
/**
 * Matrix: table storage for the per-user list of carts ("unfinished orders").
 *
 * The plugin keeps the whole list in one serialized user meta row (_woocom_multisession) and mirrors it
 * into a cookie. A long list broke login (Set-Cookie over the 8 KB header limit) and every change rewrote
 * the whole list, so two simultaneous requests could lose a cart. This file keeps one row per cart instead.
 *
 * Storage mode, option matrix_multicart_storage:
 *   meta  - plugin default: list in user meta (this file only serves the read helper)
 *   dual  - table is read and written; the full list is also kept in user meta, so going back to "meta" is lossless
 *   table - table only; user meta keeps a small header (selected cart, modified time)
 *
 * Cart contents are not stored here. They stay where WooCommerce and the plugin put them: user meta rows
 * and a WooCommerce session row keyed by the cart id.
 *
 * Loaded from bmc_woocom_multisession.php, because the plugin reads the session before the theme is loaded.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Matrix_Multicart_Store {

	const META_KEY    = '_woocom_multisession';
	const MODE_OPTION = 'matrix_multicart_storage';
	const CRON_HOOK   = 'matrix_multicart_daily';

	/**
	 * Carts per user as last read from or written to the table in this request.
	 *
	 * @var array user_id => array( cart_id => cart )
	 */
	private static $rows = array();

	/**
	 * Carts deleted in this request: user_id => array( cart_id => true ). save() must not add them again.
	 *
	 * @var array
	 */
	private static $deleted = array();

	/**
	 * Ids handed out by new_id() in this request; they are not in the table until the session is saved.
	 *
	 * @var array
	 */
	private static $issued = array();

	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'matrix_multicart';
	}

	public static function mode() {
		$mode = get_option( self::MODE_OPTION, 'meta' );

		return ( 'dual' === $mode || 'table' === $mode ) ? $mode : 'meta';
	}

	public static function uses_table() {
		return 'meta' !== self::mode();
	}

	public static function create_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// cart_id is the plugin's cart id: also the fake user id and the WooCommerce session key of the cart.
		dbDelta(
			"CREATE TABLE {$table} (
			user_id bigint(20) unsigned NOT NULL,
			cart_id bigint(20) unsigned NOT NULL,
			name varchar(190) NOT NULL DEFAULT '',
			type varchar(40) NOT NULL DEFAULT '',
			mode varchar(10) NOT NULL DEFAULT 'cart',
			last_used int(10) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (user_id,cart_id),
			KEY cart_id (cart_id),
			KEY last_used (last_used)
			) {$charset};"
		);

		return self::table_exists();
	}

	public static function table_exists() {
		global $wpdb;

		$table = self::table();

		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
	}

	/**
	 * True for a cart id that fits the table: a positive integer, as an int or a digits-only string.
	 */
	public static function valid_id( $cart_id ) {
		if ( is_int( $cart_id ) ) {
			return $cart_id > 0;
		}

		return is_string( $cart_id ) && ctype_digit( $cart_id ) && (string) (int) $cart_id === $cart_id && (int) $cart_id > 0;
	}

	/**
	 * A cart in the shape the plugin uses, with every field present.
	 */
	public static function normalize_cart( $cart ) {
		$cart = is_array( $cart ) ? $cart : array();
		$mode = isset( $cart['mode'] ) && '' !== (string) $cart['mode'] ? (string) $cart['mode'] : 'cart';

		return array(
			'name' => self::cut( isset( $cart['name'] ) ? $cart['name'] : '', 190 ),
			'type' => self::cut( isset( $cart['type'] ) ? $cart['type'] : '', 40 ),
			'mode' => self::cut( $mode, 10 ),
			'time' => isset( $cart['time'] ) && is_numeric( $cart['time'] ) && $cart['time'] > 0 ? (int) $cart['time'] : 0,
		);
	}

	/**
	 * Cut a value to a column length without splitting a multibyte character.
	 */
	private static function cut( $value, $length ) {
		$value = is_scalar( $value ) ? (string) $value : '';

		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length ) : substr( $value, 0, $length );
	}

	/**
	 * Carts of one user from the table: cart_id => array( name, type, mode, time ), oldest id first.
	 */
	public static function rows( $user_id, $refresh = false ) {
		global $wpdb;

		$user_id = (int) $user_id;
		if ( $user_id < 1 ) {
			return array();
		}

		if ( $refresh || ! isset( self::$rows[ $user_id ] ) ) {
			self::$rows[ $user_id ] = self::fetch( $user_id );
		}
		if ( $refresh ) {
			unset( self::$deleted[ $user_id ] );
		}

		return self::$rows[ $user_id ];
	}

	/**
	 * Read one user's carts from the table, without touching what this request remembers having read.
	 */
	private static function fetch( $user_id ) {
		global $wpdb;

		$table   = self::table();
		$results = $wpdb->get_results(
			$wpdb->prepare( "SELECT cart_id, name, type, mode, last_used FROM {$table} WHERE user_id = %d ORDER BY cart_id ASC", $user_id ),
			ARRAY_A
		);

		$carts = array();
		foreach ( (array) $results as $row ) {
			$carts[ (int) $row['cart_id'] ] = array(
				'name' => (string) $row['name'],
				'type' => (string) $row['type'],
				'mode' => (string) $row['mode'],
				'time' => (int) $row['last_used'],
			);
		}

		return $carts;
	}

	/**
	 * Order the plugin's own lists (widget, admin bar menu) expect: it used to come sorted from the cookie.
	 * Most recently used first, or by name when the plugin's sort_carts option is off.
	 */
	private static function sort_carts( $carts ) {
		$by_time = ! in_array( get_option( 'bmc_woocom_multisession_sort_carts', 'yes' ), array( 'no', 'false', 'off', '0', '' ), true );

		uksort(
			$carts,
			function ( $a, $b ) use ( $carts, $by_time ) {
				if ( $by_time ) {
					if ( $carts[ $a ]['time'] !== $carts[ $b ]['time'] ) {
						return $carts[ $a ]['time'] > $carts[ $b ]['time'] ? -1 : 1;
					}

					return $a === $b ? 0 : ( $a > $b ? -1 : 1 );
				}

				$by_name = strcmp( $carts[ $a ]['name'], $carts[ $b ]['name'] );

				return 0 !== $by_name ? $by_name : ( $a === $b ? 0 : ( $a > $b ? -1 : 1 ) );
			}
		);

		return $carts;
	}

	/**
	 * The session as the plugin expects it from get_session(): header from user meta, carts from the table.
	 * False when the user has neither.
	 */
	public static function load( $user_id ) {
		$user_id = (int) $user_id;
		$header  = get_user_meta( $user_id, self::META_KEY, true );
		$carts   = self::rows( $user_id );

		if ( ! is_array( $header ) ) {
			if ( ! $carts ) {
				return false;
			}
			$header = array();
		}

		// cookie() replaces its defaults with this array; without customer_id the plugin's
		// customer_id() and get_carts() call each other endlessly.
		if ( ! isset( $header['customer_id'] ) ) {
			$header['customer_id'] = 0;
		}
		if ( ! isset( $header['key'] ) ) {
			$header['key'] = '';
		}

		$header['carts'] = self::sort_carts( $carts );

		// cookie() only takes a stored session that is newer than its own (empty) state.
		if ( empty( $header['modified'] ) ) {
			$header['modified'] = 1;
		}

		return $header;
	}

	/**
	 * The session for code that only reads it (templates): same keys as the old unserialized meta value,
	 * with customer_id and carts always present.
	 */
	public static function session( $user_id ) {
		$user_id = (int) $user_id;
		$session = self::uses_table() ? self::load( $user_id ) : get_user_meta( $user_id, self::META_KEY, true );

		if ( ! is_array( $session ) ) {
			$session = array();
		}
		if ( ! isset( $session['carts'] ) || ! is_array( $session['carts'] ) ) {
			$session['carts'] = array();
		}
		if ( ! isset( $session['customer_id'] ) ) {
			$session['customer_id'] = 0;
		}

		return $session;
	}

	/**
	 * Save a session handed over by the plugin's set_session().
	 *
	 * Carts are only added or updated, and only the fields that differ from what this request read.
	 * Nothing is deleted here: a request holding an old copy of the list must not remove a cart that
	 * another request created in the meantime. Deleting goes through delete().
	 */
	public static function save( $user_id, $session ) {
		global $wpdb;

		$user_id = (int) $user_id;
		if ( $user_id < 1 || ! is_array( $session ) ) {
			return false;
		}

		$table = self::table();
		$carts = isset( $session['carts'] ) && is_array( $session['carts'] ) ? $session['carts'] : array();
		$known = self::rows( $user_id );

		foreach ( $carts as $cart_id => $cart ) {
			if ( ! self::valid_id( $cart_id ) ) {
				continue;
			}

			$cart_id = (int) $cart_id;
			$cart    = self::normalize_cart( $cart );

			if ( isset( self::$deleted[ $user_id ][ $cart_id ] ) ) {
				continue;
			}

			if ( ! isset( $known[ $cart_id ] ) ) {
				$suppress = $wpdb->suppress_errors( true );
				$inserted = $wpdb->insert(
					$table,
					array(
						'user_id'    => $user_id,
						'cart_id'    => $cart_id,
						'name'       => $cart['name'],
						'type'       => $cart['type'],
						'mode'       => $cart['mode'],
						'last_used'  => $cart['time'],
						'created_at' => gmdate( 'Y-m-d H:i:s' ),
					),
					array( '%d', '%d', '%s', '%s', '%s', '%d', '%s' )
				);
				$wpdb->suppress_errors( $suppress );

				// Already there: another request of the same user inserted it first.
				if ( ! $inserted ) {
					$inserted = false !== $wpdb->update(
						$table,
						array(
							'name'      => $cart['name'],
							'type'      => $cart['type'],
							'mode'      => $cart['mode'],
							'last_used' => $cart['time'],
						),
						array(
							'user_id' => $user_id,
							'cart_id' => $cart_id,
						),
						array( '%s', '%s', '%s', '%d' ),
						array( '%d', '%d' )
					);
				}

				if ( $inserted ) {
					self::$rows[ $user_id ][ $cart_id ] = $cart;
				} else {
					error_log( 'Matrix multicart: cart ' . $cart_id . ' of user ' . $user_id . ' could not be written to ' . $table . ': ' . $wpdb->last_error );
				}
				continue;
			}

			$columns = array(
				'name' => 'name',
				'type' => 'type',
				'mode' => 'mode',
				'time' => 'last_used',
			);
			$changed = array();
			$formats = array();
			foreach ( $columns as $field => $column ) {
				if ( $known[ $cart_id ][ $field ] !== $cart[ $field ] ) {
					$changed[ $column ] = $cart[ $field ];
					$formats[]          = 'time' === $field ? '%d' : '%s';
				}
			}

			if ( $changed ) {
				$wpdb->update(
					$table,
					$changed,
					array(
						'user_id' => $user_id,
						'cart_id' => $cart_id,
					),
					$formats,
					array( '%d', '%d' )
				);
				self::$rows[ $user_id ][ $cart_id ] = $cart;
			}
		}

		$header = $session;
		unset( $header['carts'] );

		// In dual mode user meta keeps the full list, taken from the table so it includes other requests' carts.
		if ( 'dual' === self::mode() ) {
			$header['carts'] = self::fetch( $user_id );
		}

		update_user_meta( $user_id, self::META_KEY, $header );

		return true;
	}

	/**
	 * Remove one cart from a user's list. Cart contents are removed by the plugin's delete_cart().
	 */
	public static function delete( $user_id, $cart_id ) {
		global $wpdb;

		$user_id = (int) $user_id;
		if ( $user_id < 1 || ! self::valid_id( $cart_id ) ) {
			return false;
		}

		unset( self::$rows[ $user_id ][ (int) $cart_id ] );
		self::$deleted[ $user_id ][ (int) $cart_id ] = true;

		return false !== $wpdb->delete(
			self::table(),
			array(
				'user_id' => $user_id,
				'cart_id' => (int) $cart_id,
			),
			array( '%d', '%d' )
		);
	}

	public static function delete_all( $user_id ) {
		global $wpdb;

		$user_id = (int) $user_id;
		unset( self::$rows[ $user_id ], self::$deleted[ $user_id ] );

		return false !== $wpdb->delete( self::table(), array( 'user_id' => $user_id ), array( '%d' ) );
	}

	public static function count( $user_id ) {
		return count( self::rows( $user_id ) );
	}

	/**
	 * A cart id nobody uses yet. The plugin's own generator is time(), which two users can get in the same second;
	 * the id is also used as a fake user id, so it must not match a real user either.
	 */
	public static function new_id() {
		global $wpdb;

		$table = self::table();
		$id    = time();

		for ( $i = 0; $i < 100; $i++ ) {
			$taken = isset( self::$issued[ $id ] )
				|| $wpdb->get_var( $wpdb->prepare( "SELECT cart_id FROM {$table} WHERE cart_id = %d LIMIT 1", $id ) )
				|| $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID = %d", $id ) );

			if ( ! $taken ) {
				break;
			}
			$id++;
		}

		self::$issued[ $id ] = true;

		return $id;
	}

	/**
	 * True when the stored contents of a cart hold at least one item. Anything unreadable counts as items.
	 */
	public static function cart_has_items( $cart_id ) {
		global $wpdb;

		$cart_id  = (int) $cart_id;
		$sessions = $wpdb->prefix . 'woocommerce_sessions';
		$stored   = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_key AS source, meta_value AS value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key IN ( %s, %s, %s )",
				$cart_id,
				'_woocommerce_persistent_cart',
				'_woocommerce_persistent_cart_' . get_current_blog_id(),
				'_cart_bin'
			),
			ARRAY_A
		);

		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT session_value FROM {$sessions} WHERE session_key = %s", (string) $cart_id ) ) as $raw ) {
			$stored[] = array(
				'source' => 'session',
				'value'  => $raw,
			);
		}

		foreach ( $stored as $row ) {
			if ( null === $row['value'] || '' === $row['value'] ) {
				continue;
			}

			$value = maybe_unserialize( $row['value'] );
			if ( ! is_array( $value ) ) {
				return true;
			}

			// The storage bin is the item list itself. Persistent cart and session rows keep the items under
			// "cart"; WooCommerce sets it to null, or leaves it out, for an emptied cart.
			if ( '_cart_bin' === $row['source'] ) {
				$items = $value;
			} else {
				$items = isset( $value['cart'] ) ? maybe_unserialize( $value['cart'] ) : array();
			}

			if ( ! is_array( $items ) || $items ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * True when the contents of a cart changed after $since: the plugin stamps _cart_modified on the cart's
	 * fake user whenever its cart, address or other meta is written.
	 */
	public static function cart_changed_since( $cart_id, $since ) {
		global $wpdb;

		$modified = $wpdb->get_var(
			$wpdb->prepare( "SELECT MAX(meta_value + 0) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s", (int) $cart_id, '_cart_modified' )
		);

		return null !== $modified && (int) $modified > (int) $since;
	}

	/**
	 * Delete the stored contents of carts (fake user meta rows and WooCommerce session rows).
	 * Skips ids that are, or could be, a real user and ids still listed by any user.
	 *
	 * @return int[] The ids whose data was deleted.
	 */
	public static function delete_cart_data( $cart_ids ) {
		global $wpdb;

		$table    = self::table();
		$sessions = $wpdb->prefix . 'woocommerce_sessions';
		$max_real = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->users}" );
		$deleted  = array();

		foreach ( array_chunk( array_unique( array_map( 'intval', (array) $cart_ids ) ), 200 ) as $chunk ) {
			$list   = implode( ',', $chunk );
			$listed = array_map( 'intval', (array) $wpdb->get_col( "SELECT DISTINCT cart_id FROM {$table} WHERE cart_id IN ({$list})" ) );
			$safe   = array();

			foreach ( $chunk as $id ) {
				if ( $id > $max_real && ! in_array( $id, $listed, true ) ) {
					$safe[] = $id;
				}
			}
			if ( ! $safe ) {
				continue;
			}

			$list   = implode( ',', $safe );
			$quoted = "'" . implode( "','", $safe ) . "'";
			$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE user_id IN ({$list})" );
			$wpdb->query( "DELETE FROM {$sessions} WHERE session_key IN ({$quoted})" );

			foreach ( $safe as $id ) {
				wp_cache_delete( $id, 'user_meta' );
				$deleted[] = $id;
			}
		}

		return $deleted;
	}

	/**
	 * Months after which an unused cart expires. 0 turns expiry off.
	 */
	public static function expire_months() {
		return max( 0, (int) apply_filters( 'matrix_multicart_expire_months', 12 ) );
	}

	/**
	 * Remove old carts. Table mode only.
	 *
	 * Rule 1: carts not used for expire_months() months.
	 * Rule 2 (option matrix_multicart_prune_empty_auto = yes): carts still carrying exactly the automatic
	 *         name "Order #N", not used for a day and holding no items. My Orders hides these carts, so
	 *         users cannot delete them themselves.
	 * Carts without a last-used time are left alone by both rules, and so are carts whose contents changed
	 * after the rule's cutoff: last_used is only stamped when a cart is created or selected, so a cart that
	 * stayed selected for a long time can be in daily use with an old stamp.
	 * A user's selected cart is never removed.
	 *
	 * @param bool $apply False only counts.
	 * @param int  $limit Maximum carts removed per rule in one run.
	 */
	public static function expire( $apply, $limit = 300 ) {
		global $wpdb;

		$report = array(
			'applied'      => false,
			'months'       => self::expire_months(),
			'old'          => 0,
			'empty_auto'   => 0,
			'kept_current' => 0,
			'kept_active'  => 0,
			'data_deleted' => 0,
		);

		if ( ! self::uses_table() || ( $apply && 'table' !== self::mode() ) ) {
			$report['error'] = 'expiry only runs in table mode (a preview also works in dual mode)';

			return $report;
		}

		$table   = self::table();
		$limit   = max( 1, (int) $limit );
		$remove  = array();
		$kept    = array();
		$current = array();
		$rules   = array();

		$cutoffs = array(
			'old'        => strtotime( '-' . max( 1, $report['months'] ) . ' months' ),
			'empty_auto' => time() - DAY_IN_SECONDS,
		);

		if ( $report['months'] > 0 ) {
			$rules['old'] = $wpdb->prepare( "SELECT user_id, cart_id FROM {$table} WHERE last_used > 0 AND last_used < %d ORDER BY last_used ASC, cart_id ASC", strtotime( '-' . $report['months'] . ' months' ) );
		}
		if ( 'yes' === get_option( 'matrix_multicart_prune_empty_auto', 'no' ) ) {
			$rules['empty_auto'] = $wpdb->prepare( "SELECT user_id, cart_id, name FROM {$table} WHERE name LIKE %s AND last_used > 0 AND last_used < %d ORDER BY last_used ASC, cart_id ASC", 'Order #%', time() - DAY_IN_SECONDS );
		}

		foreach ( $rules as $rule => $sql ) {
			$found = 0;

			// Read in pages: carts that are kept (selected, or holding items) stay at the front of the result
			// on every run and would otherwise hide the removable ones behind them for good.
			for ( $page = 0; $page < 10 && $found < $limit; $page++ ) {
				$rows = (array) $wpdb->get_results( $sql . $wpdb->prepare( ' LIMIT %d OFFSET %d', $limit, $page * $limit ), ARRAY_A );

				foreach ( $rows as $row ) {
					$user_id = (int) $row['user_id'];
					$cart_id = (int) $row['cart_id'];
					$key     = $user_id . ':' . $cart_id;

					if ( isset( $remove[ $key ] ) || isset( $kept[ $key ] ) ) {
						continue;
					}

					// LIKE also matches a cart the user renamed to something starting with "Order #".
					if ( 'empty_auto' === $rule && ! preg_match( '/^Order #\d+$/', $row['name'] ) ) {
						continue;
					}

					if ( ! isset( $current[ $user_id ] ) ) {
						$header              = get_user_meta( $user_id, self::META_KEY, true );
						$current[ $user_id ] = is_array( $header ) && isset( $header['customer_id'] ) ? (int) $header['customer_id'] : 0;
					}
					if ( $current[ $user_id ] === $cart_id ) {
						$kept[ $key ] = true;
						$report['kept_current']++;
						continue;
					}
					if ( self::cart_changed_since( $cart_id, $cutoffs[ $rule ] ) ) {
						$kept[ $key ] = true;
						$report['kept_active']++;
						continue;
					}
					if ( 'empty_auto' === $rule && self::cart_has_items( $cart_id ) ) {
						continue;
					}

					$remove[ $key ] = array( $user_id, $cart_id );
					$report[ $rule ]++;

					if ( ++$found >= $limit ) {
						break;
					}
				}

				if ( count( $rows ) < $limit ) {
					break;
				}
			}
		}

		$cart_ids = array();
		if ( $apply ) {
			foreach ( $remove as $pair ) {
				self::delete( $pair[0], $pair[1] );
				$cart_ids[] = $pair[1];
			}
		}

		if ( $apply ) {
			$report['applied']      = true;
			$report['data_deleted'] = count( self::delete_cart_data( $cart_ids ) );
		}

		return $report;
	}

	/**
	 * Keep the daily expiry scheduled only while it can run.
	 */
	public static function schedule() {
		$scheduled = wp_next_scheduled( self::CRON_HOOK );

		if ( 'table' === self::mode() && self::expire_months() > 0 ) {
			if ( ! $scheduled ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
			}
		} elseif ( $scheduled ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	public static function cron() {
		$report         = self::expire( true );
		$report['time'] = gmdate( 'Y-m-d H:i:s' );

		update_option( 'matrix_multicart_last_expire', $report, false );
	}
}

add_action( 'init', array( 'Matrix_Multicart_Store', 'schedule' ) );
add_action( Matrix_Multicart_Store::CRON_HOOK, array( 'Matrix_Multicart_Store', 'cron' ) );

/**
 * The cart list of a user, for templates: array with customer_id (selected cart) and
 * carts[ cart_id ] = array( name, type, mode, time ). Works in every storage mode.
 */
function matrix_multicart_session( $user_id ) {
	return Matrix_Multicart_Store::session( $user_id );
}

if ( is_admin() && file_exists( __DIR__ . '/matrix-multicart-admin.php' ) ) {
	require_once __DIR__ . '/matrix-multicart-admin.php';
}
