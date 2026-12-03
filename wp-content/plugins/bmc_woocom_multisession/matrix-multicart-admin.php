<?php
/**
 * Matrix: migration and maintenance tools for the cart list table (Tools > Multicart storage).
 *
 * Moves the per-user list of carts between the serialized user meta row (_woocom_multisession) and the
 * table of Matrix_Multicart_Store, checks that both hold the same carts, and switches the storage mode.
 * The data methods do not need the admin page, so they can be called from a script or a test.
 *
 * Loaded from matrix-multicart-store.php, in wp-admin only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Matrix_Multicart_Tools {

	const PAGE          = 'matrix-multicart';
	const NONCE         = '_matrix_multicart_nonce';
	const BATCH         = 200;
	const REPORT_LIMIT  = 50;
	const PRUNE_OPTION  = 'matrix_multicart_prune_empty_auto';
	const EXPIRE_OPTION = 'matrix_multicart_last_expire';

	/**
	 * Raw _woocom_multisession value per user, in one query instead of one per user.
	 * A user with more than one row gets the first one, the row get_user_meta() returns.
	 *
	 * @return array user_id => serialized meta value
	 */
	private static function meta_values() {
		global $wpdb;

		$results = $wpdb->get_results(
			$wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", Matrix_Multicart_Store::META_KEY ),
			ARRAY_A
		);

		$values = array();
		foreach ( (array) $results as $row ) {
			$user_id = (int) $row['user_id'];
			if ( $user_id > 0 && ! array_key_exists( $user_id, $values ) ) {
				$values[ $user_id ] = $row['meta_value'];
			}
		}

		return $values;
	}

	/**
	 * Insert table rows in multi-row statements: one query per cart is too slow for lists of 400 carts.
	 *
	 * @param array $rows Each row: user_id, cart_id, name, type, mode, last_used, created_at.
	 * @return int Number of statements that failed.
	 */
	private static function insert_rows( $rows ) {
		global $wpdb;

		$table  = Matrix_Multicart_Store::table();
		$failed = 0;

		foreach ( array_chunk( $rows, self::BATCH ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $row ) {
				foreach ( $row as $value ) {
					$values[] = $value;
				}
			}

			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '(%d, %d, %s, %s, %s, %d, %s)' ) );
			$result       = $wpdb->query(
				$wpdb->prepare( "INSERT INTO {$table} (user_id, cart_id, name, type, mode, last_used, created_at) VALUES {$placeholders}", $values )
			);

			if ( false === $result ) {
				$failed++;
			}
		}

		return $failed;
	}

	/**
	 * Copy every user's list from user meta into the table.
	 *
	 * User meta is the source of truth here, so with $apply the whole table is emptied and filled again
	 * from the lists. It refuses when user meta looks like the older copy: users whose meta holds only the
	 * header (as written in table mode) while the table still has their carts.
	 *
	 * @param bool $apply False only reports.
	 * @return array Report, or array( 'error' => string ).
	 */
	public static function sync_from_meta( $apply ) {
		global $wpdb;

		$apply = (bool) $apply;

		// Outside meta mode the table is the newer copy; copying user meta over it would lose carts.
		if ( $apply && 'meta' !== Matrix_Multicart_Store::mode() ) {
			return array( 'error' => 'migration only runs in meta mode; in dual and table mode the table is the source of truth' );
		}
		if ( $apply && ! Matrix_Multicart_Store::table_exists() ) {
			return array( 'error' => 'the table ' . Matrix_Multicart_Store::table() . ' does not exist; create it first' );
		}

		// In meta mode the table is only a copy. Empty it first, so rows left by an earlier migration for users
		// whose list has since gone (or became unreadable) do not come back to life when the mode is switched.
		if ( $apply ) {
			$header_only = array();
			foreach ( self::meta_values() as $user_id => $raw ) {
				$session = maybe_unserialize( $raw );
				if ( is_array( $session ) && ( ! isset( $session['carts'] ) || ! is_array( $session['carts'] ) ) ) {
					$header_only[] = (int) $user_id;
				}
			}

			// A header without a list is what table mode leaves behind. If those users still have rows, the mode
			// option was changed behind this page's back and the table is the only copy of their lists.
			$stranded = 0;
			foreach ( array_chunk( $header_only, 200 ) as $chunk ) {
				$stranded += (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Matrix_Multicart_Store::table() . ' WHERE user_id IN (' . implode( ',', $chunk ) . ')' );
			}
			if ( $stranded > 0 ) {
				return array( 'error' => 'not migrated: ' . $stranded . ' cart(s) exist only in the table (their users have no list in user meta). Run "Rebuild user meta from table" first, then migrate.' );
			}

			$wpdb->query( 'DELETE FROM ' . Matrix_Multicart_Store::table() );
		}

		$now    = time();
		$owners = array();
		$report = array(
			'applied'                  => $apply,
			'users'                    => 0,
			'carts'                    => 0,
			'unreadable_user_ids'      => array(),
			'header_only'              => 0,
			'invalid_ids'              => 0,
			'undated'                  => 0,
			'auto_named'               => 0,
			'cart_ids_equal_real_user' => array(),
			'shared_cart_ids'          => array(),
			'shared_cart_ids_total'    => 0,
			'insert_failed'            => 0,
		);

		foreach ( self::meta_values() as $user_id => $raw ) {
			$session = maybe_unserialize( $raw );

			if ( ! is_array( $session ) ) {
				$report['unreadable_user_ids'][] = $user_id;
				continue;
			}
			if ( ! isset( $session['carts'] ) || ! is_array( $session['carts'] ) ) {
				$report['header_only']++;
				continue;
			}

			$rows = array();
			foreach ( $session['carts'] as $cart_id => $cart ) {
				if ( ! Matrix_Multicart_Store::valid_id( $cart_id ) ) {
					$report['invalid_ids']++;
					continue;
				}

				$cart_id   = (int) $cart_id;
				$cart      = Matrix_Multicart_Store::normalize_cart( $cart );
				$last_used = $cart['time'];

				// The cart id is time() at creation, so it dates a cart that was never stamped.
				$plausible = $cart_id > 1000000000 && $cart_id <= $now;
				if ( 0 === $last_used ) {
					if ( $plausible ) {
						$last_used = $cart_id;
					} else {
						$report['undated']++;
					}
				}

				if ( $plausible ) {
					$created = $cart_id;
				} elseif ( $last_used > 0 ) {
					$created = $last_used;
				} else {
					$created = $now;
				}

				if ( 0 === strpos( $cart['name'], 'Order #' ) ) {
					$report['auto_named']++;
				}

				$owners[ $cart_id ][] = $user_id;
				$rows[]               = array( $user_id, $cart_id, $cart['name'], $cart['type'], $cart['mode'], $last_used, gmdate( 'Y-m-d H:i:s', $created ) );
			}

			$report['users']++;
			$report['carts'] += count( $rows );

			if ( $apply ) {
				Matrix_Multicart_Store::delete_all( $user_id );
				$report['insert_failed'] += self::insert_rows( $rows );
			}
		}

		// A cart id is also used as a fake user id, so one that matches a real user mixes cart data with that user's meta.
		$real_users = array_flip( array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->users}" ) ) );

		foreach ( $owners as $cart_id => $user_ids ) {
			if ( isset( $real_users[ $cart_id ] ) ) {
				$report['cart_ids_equal_real_user'][] = $cart_id;
			}

			// The same id in two lists means two users share one cart's contents.
			if ( count( $user_ids ) > 1 ) {
				$report['shared_cart_ids_total']++;
				if ( count( $report['shared_cart_ids'] ) < self::REPORT_LIMIT ) {
					$report['shared_cart_ids'][ $cart_id ] = $user_ids;
				}
			}
		}

		return $report;
	}

	/**
	 * Compare, per user, the carts listed in user meta with the rows in the table.
	 * Only counts are compared; that is the success criterion of the migration.
	 *
	 * @return array Report, or array( 'error' => string ).
	 */
	public static function verify() {
		global $wpdb;

		if ( ! Matrix_Multicart_Store::table_exists() ) {
			return array( 'error' => 'the table ' . Matrix_Multicart_Store::table() . ' does not exist; create it first' );
		}

		$table  = Matrix_Multicart_Store::table();
		$values = self::meta_values();
		$report = array(
			'users_checked'            => 0,
			'skipped_unreadable'       => 0,
			'skipped_header_only'      => 0,
			'mismatch_total'           => 0,
			'mismatches'               => array(),
			'table_users_without_meta' => 0,
		);

		foreach ( $values as $user_id => $raw ) {
			$session = maybe_unserialize( $raw );

			if ( ! is_array( $session ) ) {
				$report['skipped_unreadable']++;
				continue;
			}
			if ( ! isset( $session['carts'] ) || ! is_array( $session['carts'] ) ) {
				$report['skipped_header_only']++;
				continue;
			}

			$in_meta = 0;
			foreach ( $session['carts'] as $cart_id => $cart ) {
				if ( Matrix_Multicart_Store::valid_id( $cart_id ) ) {
					$in_meta++;
				}
			}

			$in_table = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id ) );

			$report['users_checked']++;

			if ( $in_meta !== $in_table ) {
				$report['mismatch_total']++;
				if ( count( $report['mismatches'] ) < self::REPORT_LIMIT ) {
					$report['mismatches'][] = array(
						'user_id' => $user_id,
						'meta'    => $in_meta,
						'table'   => $in_table,
					);
				}
			}
		}

		// Not a mismatch (normal in table mode), but in meta mode these are rows the migration did not replace.
		foreach ( (array) $wpdb->get_col( "SELECT DISTINCT user_id FROM {$table}" ) as $user_id ) {
			if ( ! array_key_exists( (int) $user_id, $values ) ) {
				$report['table_users_without_meta']++;
			}
		}

		return $report;
	}

	/**
	 * Write the full list back into user meta from the table: the way back from table mode to a mode
	 * in which user meta holds the list.
	 *
	 * The table wins for every user, also for a user without table rows, whose list becomes empty.
	 *
	 * @return int|array Number of users written, or array( 'error' => string ).
	 */
	public static function rebuild_meta() {
		global $wpdb;

		// Without the table every user would read as "no carts" and lose the list in user meta.
		if ( ! Matrix_Multicart_Store::table_exists() ) {
			return array( 'error' => 'the table ' . Matrix_Multicart_Store::table() . ' does not exist; nothing to rebuild from' );
		}

		$table    = Matrix_Multicart_Store::table();
		$values   = self::meta_values();
		$user_ids = array_keys( $values );

		foreach ( (array) $wpdb->get_col( "SELECT DISTINCT user_id FROM {$table}" ) as $user_id ) {
			$user_ids[] = (int) $user_id;
		}

		$written = 0;

		foreach ( array_unique( $user_ids ) as $user_id ) {
			if ( $user_id < 1 ) {
				continue;
			}

			$session = array_key_exists( $user_id, $values ) ? maybe_unserialize( $values[ $user_id ] ) : false;
			if ( ! is_array( $session ) ) {
				$session = array(
					'customer_id' => 0,
					'key'         => '',
					'modified'    => time(),
				);
			}

			$session['carts'] = Matrix_Multicart_Store::rows( $user_id, true );

			// update_user_meta() unslashes; the value comes straight from the database.
			update_user_meta( $user_id, Matrix_Multicart_Store::META_KEY, wp_slash( $session ) );
			$written++;
		}

		return $written;
	}

	/**
	 * Remove the list from the user meta rows that still carry one. In table mode it is a stale copy
	 * that is loaded with the user on every request.
	 *
	 * @return int|array Number of rows shrunk, or array( 'error' => string ).
	 */
	public static function shrink_meta() {
		if ( 'table' !== Matrix_Multicart_Store::mode() ) {
			return array( 'error' => 'user meta is only shrunk in table mode; in meta and dual mode the list in user meta is in use' );
		}
		if ( ! Matrix_Multicart_Store::table_exists() ) {
			return array( 'error' => 'the table ' . Matrix_Multicart_Store::table() . ' does not exist' );
		}

		$shrunk = 0;

		foreach ( self::meta_values() as $user_id => $raw ) {
			$session = maybe_unserialize( $raw );
			if ( ! is_array( $session ) || ! array_key_exists( 'carts', $session ) ) {
				continue;
			}

			unset( $session['carts'] );

			update_user_meta( $user_id, Matrix_Multicart_Store::META_KEY, wp_slash( $session ) );
			$shrunk++;
		}

		return $shrunk;
	}

	/**
	 * Switch the storage mode, first bringing the storage the new mode reads from up to date.
	 *
	 * @param string $mode meta, dual or table.
	 * @return array Report: from, to, switched, the reports of the steps that ran, error when not switched.
	 */
	public static function set_mode( $mode ) {
		$mode   = is_string( $mode ) ? $mode : '';
		$from   = Matrix_Multicart_Store::mode();
		$report = array(
			'from'     => $from,
			'to'       => $mode,
			'switched' => false,
		);

		if ( ! in_array( $mode, array( 'meta', 'dual', 'table' ), true ) ) {
			$report['error'] = 'unknown mode; use meta, dual or table';

			return $report;
		}
		if ( $mode === $from ) {
			$report['note'] = 'already in this mode';

			return $report;
		}

		// With per-user sync off the plugin keeps the list in a cookie and transients, which the table never sees.
		if ( 'meta' !== $mode && ! in_array( get_option( 'bmc_woocom_multisession_sync_per_user', 'no' ), array( 'yes', 'true', 'on', '1', 1, true ), true ) ) {
			$report['error'] = 'not switched: the plugin option "sync per user" is off; table storage only works with it on';

			return $report;
		}

		if ( 'meta' === $from ) {
			if ( ! Matrix_Multicart_Store::table_exists() ) {
				$report['error'] = 'the table ' . Matrix_Multicart_Store::table() . ' does not exist; create it first';

				return $report;
			}

			// Lists kept changing in user meta after the last migration.
			$report['sync'] = self::sync_from_meta( true );
			if ( isset( $report['sync']['error'] ) ) {
				$report['error'] = $report['sync']['error'];

				return $report;
			}

			$report['verify'] = self::verify();
			if ( isset( $report['verify']['error'] ) ) {
				$report['error'] = $report['verify']['error'];

				return $report;
			}
			if ( $report['verify']['mismatch_total'] > 0 ) {
				$report['error'] = 'not switched: the table does not match user meta for ' . $report['verify']['mismatch_total'] . ' user(s)';

				return $report;
			}
		} elseif ( 'meta' === $mode || 'dual' === $mode ) {
			// The new mode keeps the full list in user meta, so it has to be there before the switch.
			$rebuilt = self::rebuild_meta();
			if ( is_array( $rebuilt ) ) {
				$report['rebuild_meta'] = $rebuilt;
				$report['error']        = isset( $rebuilt['error'] ) ? $rebuilt['error'] : 'user meta could not be rebuilt';

				return $report;
			}

			$report['rebuild_meta'] = array( 'users_written' => $rebuilt );

			// The lists are about to be read from user meta (or kept there for rollback): they must all be back.
			$report['verify'] = self::verify();
			if ( isset( $report['verify']['error'] ) || $report['verify']['mismatch_total'] > 0 || $report['verify']['skipped_header_only'] > 0 ) {
				$report['error'] = 'not switched: user meta does not match the table after the rebuild';

				return $report;
			}
		}

		update_option( Matrix_Multicart_Store::MODE_OPTION, $mode );
		Matrix_Multicart_Store::schedule();

		$report['switched'] = true;

		return $report;
	}

	/**
	 * Where the lists are right now, for the admin page.
	 */
	public static function status() {
		global $wpdb;

		$table  = Matrix_Multicart_Store::table();
		$status = array(
			'mode'         => Matrix_Multicart_Store::mode(),
			'table'        => $table,
			'table_exists' => Matrix_Multicart_Store::table_exists(),
			'table_rows'   => 0,
			'table_users'  => 0,
			'meta_rows'    => 0,
			'meta_bytes'   => 0,
			'last_expire'  => get_option( self::EXPIRE_OPTION, false ),
		);

		if ( $status['table_exists'] ) {
			$status['table_rows']  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
			$status['table_users'] = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT user_id) FROM {$table}" );
		}

		$meta = $wpdb->get_row(
			$wpdb->prepare( "SELECT COUNT(*) AS meta_rows, SUM(LENGTH(meta_value)) AS meta_bytes FROM {$wpdb->usermeta} WHERE meta_key = %s", Matrix_Multicart_Store::META_KEY ),
			ARRAY_A
		);
		if ( is_array( $meta ) ) {
			$status['meta_rows']  = (int) $meta['meta_rows'];
			$status['meta_bytes'] = (int) $meta['meta_bytes'];
		}

		return $status;
	}

	public static function menu() {
		add_management_page( 'Multicart storage', 'Multicart storage', 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Run the action of a submitted form.
	 *
	 * @return array|null array( 'label' => string, 'report' => mixed ), null when nothing was submitted.
	 */
	private static function handle() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] || ! isset( $_POST['matrix_multicart_action'] ) ) {
			return null;
		}

		$labels = array(
			'create_table'   => 'Create table',
			'dry_run'        => 'Migration dry run',
			'migrate'        => 'Migrate now',
			'verify'         => 'Verify',
			'set_mode'       => 'Switch mode',
			'rebuild'        => 'Rebuild user meta from table',
			'shrink'         => 'Shrink user meta',
			'expire_preview' => 'Expiry preview',
			'expire_run'     => 'Run expiry now',
			'prune_option'   => 'Save expiry setting',
		);
		$action = sanitize_key( wp_unslash( $_POST['matrix_multicart_action'] ) );

		if ( ! isset( $labels[ $action ] ) ) {
			return null;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( 'You are not allowed to change the multicart storage.' ) );
		}

		check_admin_referer( 'matrix_multicart_' . $action, self::NONCE );

		// The bulk actions unserialize and rewrite a few hundred user meta rows.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 );
		}

		switch ( $action ) {
			case 'create_table':
				$report = array( 'table_exists' => Matrix_Multicart_Store::create_table() );
				break;

			case 'dry_run':
				$report = self::sync_from_meta( false );
				break;

			case 'migrate':
				$report = self::sync_from_meta( true );
				break;

			case 'verify':
				$report = self::verify();
				break;

			case 'set_mode':
				$report = self::set_mode( isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '' );
				break;

			case 'rebuild':
				// In meta mode user meta is the live list and the table may be empty or old.
				if ( 'meta' === Matrix_Multicart_Store::mode() && ( ! isset( $_POST['confirm'] ) || 'yes' !== $_POST['confirm'] ) ) {
					$report = array( 'error' => 'not run: in meta mode the confirmation box has to be ticked' );
					break;
				}

				$written = self::rebuild_meta();
				$report  = is_array( $written ) ? $written : array( 'users_written' => $written );
				break;

			case 'shrink':
				$shrunk = self::shrink_meta();
				$report = is_array( $shrunk ) ? $shrunk : array( 'rows_shrunk' => $shrunk );
				break;

			case 'expire_preview':
				$report = Matrix_Multicart_Store::expire( false );
				break;

			case 'expire_run':
				$report = Matrix_Multicart_Store::expire( true );
				break;

			default:
				$value = isset( $_POST['prune_empty_auto'] ) && 'yes' === $_POST['prune_empty_auto'] ? 'yes' : 'no';
				update_option( self::PRUNE_OPTION, $value, false );
				$report = array( self::PRUNE_OPTION => $value );
				break;
		}

		return array(
			'label'  => $labels[ $action ],
			'report' => $report,
		);
	}

	/**
	 * Opening tag and hidden fields of an action form. Every action has its own nonce.
	 */
	private static function form_open( $action ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'tools.php?page=' . self::PAGE ) ); ?>" style="margin: 0 0 16px;">
			<?php wp_nonce_field( 'matrix_multicart_' . $action, self::NONCE ); ?>
			<input type="hidden" name="matrix_multicart_action" value="<?php echo esc_attr( $action ); ?>">
		<?php
	}

	/**
	 * A form that is only a button, with the text that says what the button does.
	 */
	private static function button_form( $action, $label, $text = '', $is_warning = false, $disabled = false ) {
		self::form_open( $action );
		?>
			<button type="submit" class="button" <?php disabled( $disabled ); ?>><?php echo esc_html( $label ); ?></button>
			<?php if ( '' !== $text ) : ?>
				<span class="description">
					<?php if ( $is_warning ) : ?>
						<strong>Warning:</strong>
					<?php endif; ?>
					<?php echo esc_html( $text ); ?>
				</span>
			<?php endif; ?>
		</form>
		<?php
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( 'You are not allowed to change the multicart storage.' ) );
		}

		$result = self::handle();
		$status = self::status();
		$mode   = $status['mode'];
		$prune  = 'yes' === get_option( self::PRUNE_OPTION, 'no' );
		$json   = '';

		if ( null !== $result ) {
			$json = wp_json_encode( $result['report'], JSON_PRETTY_PRINT );
			if ( false === $json ) {
				$json = 'The report could not be encoded.';
			}
		}

		$last_expire = false === $status['last_expire'] ? 'never' : wp_json_encode( $status['last_expire'] );
		$rows        = array(
			'Storage mode'                  => $mode,
			'Table'                         => $status['table'] . ( $status['table_exists'] ? '' : ' (does not exist)' ),
			'Carts in the table'            => number_format_i18n( $status['table_rows'] ),
			'Users with carts in the table' => number_format_i18n( $status['table_users'] ),
			'_woocom_multisession rows'     => number_format_i18n( $status['meta_rows'] ),
			'Size of those rows'            => number_format_i18n( $status['meta_bytes'] ) . ' bytes',
			'Last scheduled expiry'         => $last_expire,
			'Carts expire when unused for'  => Matrix_Multicart_Store::expire_months() . ' months (0 = never)',
			'Remove empty "Order #N" carts' => $prune ? 'yes' : 'no',
		);
		?>
		<div class="wrap">
			<h1>Multicart storage</h1>

			<?php if ( null !== $result ) : ?>
				<?php if ( is_array( $result['report'] ) && isset( $result['report']['error'] ) ) : ?>
					<div class="notice notice-error inline"><p><?php echo esc_html( $result['label'] . ': ' . $result['report']['error'] ); ?></p></div>
				<?php else : ?>
					<div class="notice notice-success inline"><p><?php echo esc_html( $result['label'] . ': done. Read the report below.' ); ?></p></div>
				<?php endif; ?>
				<h2><?php echo esc_html( 'Report: ' . $result['label'] ); ?></h2>
				<pre style="background: #fff; border: 1px solid #c3c4c7; padding: 10px; max-height: 480px; overflow: auto;"><?php echo esc_html( $json ); ?></pre>
			<?php endif; ?>

			<h2>Status</h2>
			<table class="widefat striped" style="max-width: 760px;">
				<tbody>
					<?php foreach ( $rows as $label => $value ) : ?>
						<tr>
							<th scope="row" style="width: 280px;"><?php echo esc_html( $label ); ?></th>
							<td><?php echo esc_html( $value ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h2>Storage modes</h2>
			<p style="max-width: 760px;">
				Each user has a list of carts (unfinished orders). In <strong>meta</strong> mode, the plugin default, the whole list is one
				serialized user meta row (<code>_woocom_multisession</code>) and the table is not used. In <strong>dual</strong> mode the list is
				read from and written to the table, and a full copy is kept in user meta, so going back to meta loses nothing. In
				<strong>table</strong> mode only the table holds the list; user meta keeps a small header (selected cart, modified time), and going
				back needs the list rebuilt from the table. Cart contents (the items) are not stored in either place and are not moved by this page.
			</p>

			<h2>Migration</h2>
			<?php
			self::button_form( 'create_table', 'Create table', 'Creates the table if it is missing. Existing rows are kept.' );
			self::button_form( 'dry_run', 'Migration dry run', 'Reads every list in user meta and reports what would be copied. Changes nothing.' );
			self::button_form(
				'migrate',
				'Migrate now',
				'the whole table is emptied and filled again from the lists in user meta. Refused when carts exist only in the table. Meta mode only.',
				true,
				'meta' !== $mode
			);
			self::button_form( 'verify', 'Verify', 'Compares the number of carts per user in user meta and in the table. Changes nothing.' );
			?>

			<h2>Switch mode</h2>
			<?php self::form_open( 'set_mode' ); ?>
				<label for="matrix-multicart-mode">New mode</label>
				<select name="mode" id="matrix-multicart-mode">
					<?php foreach ( array( 'meta', 'dual', 'table' ) as $option ) : ?>
						<option value="<?php echo esc_attr( $option ); ?>" <?php selected( $option, $mode ); ?>><?php echo esc_html( $option ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button button-primary">Switch mode</button>
				<p class="description" style="max-width: 760px;">
					<strong>Warning:</strong> leaving meta mode first runs the migration, which empties the table and fills it again from the lists
					in user meta, and switches only if the counts then match. Dual and table mode need the plugin option "sync per user" to be on.
					Going to meta from dual or table, or to dual from table, first
					overwrites the cart list in every user's <code>_woocom_multisession</code> row with the rows from the table. Carts created by
					users while the switch runs can be missing from the list afterwards, so switch when the site is quiet.
				</p>
			</form>

			<h2>User meta</h2>
			<?php self::form_open( 'rebuild' ); ?>
				<button type="submit" class="button">Rebuild user meta from table</button>
				<span class="description">
					<strong>Warning:</strong> overwrites the cart list in the <code>_woocom_multisession</code> row of every user with that user's
					rows from the table. A user with no rows in the table ends up with an empty list.
				</span>
				<?php if ( 'meta' === $mode ) : ?>
					<p>
						<label>
							<input type="checkbox" name="confirm" value="yes">
							<?php echo esc_html( 'The site is in meta mode, where user meta is the live list. I want to replace it with the ' . number_format_i18n( $status['table_rows'] ) . ' cart(s) now in the table; carts that are not in the table disappear from the users\' lists.' ); ?>
						</label>
					</p>
				<?php endif; ?>
			</form>
			<?php
			self::button_form(
				'shrink',
				'Shrink user meta',
				'deletes the cart list from every user\'s _woocom_multisession row and leaves the header. After that the table is the only copy of the lists. Table mode only.',
				true,
				'table' !== $mode
			);
			?>

			<h2>Expiry</h2>
			<?php
			self::button_form( 'expire_preview', 'Expiry preview', 'Counts the carts the next run would remove (at most 300 per rule). Changes nothing. Dual or table mode.', false, 'meta' === $mode );
			self::button_form(
				'expire_run',
				'Run expiry now',
				'permanently deletes the expired carts from the table (at most 300 per rule in one run) together with their stored contents, the items in those carts. This cannot be undone. Table mode only.',
				true,
				'table' !== $mode
			);
			self::form_open( 'prune_option' );
			?>
				<label>
					<input type="checkbox" name="prune_empty_auto" value="yes" <?php checked( $prune ); ?>>
					Expiry also removes carts still named "Order #N" that hold no items and were not used for a day
				</label>
				<button type="submit" class="button">Save</button>
			</form>
		</div>
		<?php
	}
}

add_action( 'admin_menu', array( 'Matrix_Multicart_Tools', 'menu' ) );
