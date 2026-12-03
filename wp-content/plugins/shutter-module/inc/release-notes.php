<?php
/**
 * Shutter Module > Release notes admin page.
 *
 * One card per release, newest first. The content lives in
 * inc/release-notes-data.php (shutter_release_notes_data()).
 * No JS and no external assets; the CSS is printed inline on this page only.
 *
 * @package Shutter_Module
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

require_once __DIR__ . '/release-notes-data.php';

if ( ! function_exists( 'shutter_release_notes_register_page' ) ) {
	/**
	 * Register the Release notes submenu under Shutter Module.
	 *
	 * Hooked late (710) so it comes after the theme's submenus, which are
	 * registered at priority 700, and is listed last.
	 *
	 * @return void
	 */
	function shutter_release_notes_register_page() {
		add_submenu_page(
			'shuttermodule',
			__( 'Release notes', 'textdomain' ),
			__( 'Release notes', 'textdomain' ),
			'manage_options',
			'shutter-release-notes',
			'shutter_release_notes_render_page'
		);
	}
}
add_action( 'admin_menu', 'shutter_release_notes_register_page', 710 );

if ( ! function_exists( 'shutter_release_notes_type_label' ) ) {
	/**
	 * Map an item type to its badge label and CSS modifier.
	 *
	 * @param string $type Item type: new, fix or change.
	 * @return array{0:string,1:string} Label and CSS modifier.
	 */
	function shutter_release_notes_type_label( $type ) {
		$types = array(
			'new'    => array( 'New', 'new' ),
			'fix'    => array( 'Fix', 'fix' ),
			'change' => array( 'Change', 'change' ),
		);

		$type = is_string( $type ) ? strtolower( $type ) : '';

		return isset( $types[ $type ] ) ? $types[ $type ] : $types['change'];
	}
}

if ( ! function_exists( 'shutter_release_notes_format_date' ) ) {
	/**
	 * Format a Y-m-d date as "26 November 2026".
	 *
	 * @param string $date Date in Y-m-d format.
	 * @return string Formatted date, or the input when it is not a valid Y-m-d date.
	 */
	function shutter_release_notes_format_date( $date ) {
		$date   = (string) $date;
		$parsed = DateTime::createFromFormat( '!Y-m-d', $date, new DateTimeZone( 'UTC' ) );

		if ( $parsed && $parsed->format( 'Y-m-d' ) === $date ) {
			return $parsed->format( 'j F Y' );
		}

		return $date;
	}
}

if ( ! function_exists( 'shutter_release_notes_sorted' ) ) {
	/**
	 * Return the releases sorted by date, newest first.
	 *
	 * @return array[] Releases.
	 */
	function shutter_release_notes_sorted() {
		$releases = shutter_release_notes_data();

		if ( ! is_array( $releases ) ) {
			return array();
		}

		$index = 0;
		foreach ( $releases as $key => $release ) {
			if ( ! is_array( $release ) ) {
				unset( $releases[ $key ] );
				continue;
			}
			$releases[ $key ]['_order'] = $index++;
		}

		usort(
			$releases,
			function ( $a, $b ) {
				$date_a = isset( $a['date'] ) ? (string) $a['date'] : '';
				$date_b = isset( $b['date'] ) ? (string) $b['date'] : '';

				if ( $date_a === $date_b ) {
					return $a['_order'] - $b['_order'];
				}

				return strcmp( $date_b, $date_a );
			}
		);

		return $releases;
	}
}

if ( ! function_exists( 'shutter_release_notes_print_styles' ) ) {
	/**
	 * Print the page CSS. Scoped with the .mrn- prefix.
	 *
	 * @return void
	 */
	function shutter_release_notes_print_styles() {
		?>
		<style>
			.mrn-wrap { max-width: 820px; }
			.mrn-wrap .mrn-header { margin: 8px 0 20px; }
			.mrn-wrap .mrn-title { font-size: 24px; font-weight: 600; line-height: 1.3; margin: 0 0 4px; padding: 0; color: #1d2327; }
			.mrn-wrap .mrn-subtitle { font-size: 14px; color: #646970; margin: 0; }
			.mrn-wrap .mrn-card { background: #fff; border: 1px solid #e2e4e7; border-radius: 10px; padding: 20px 24px 8px; margin: 0 0 16px; box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04); }
			.mrn-wrap .mrn-meta { font-size: 12px; color: #757575; margin: 0 0 6px; }
			.mrn-wrap .mrn-card-title { font-size: 17px; font-weight: 600; line-height: 1.4; color: #1d2327; margin: 0 0 4px; padding: 0; }
			.mrn-wrap .mrn-summary { font-size: 13px; line-height: 1.5; color: #3c434a; margin: 0 0 12px; }
			.mrn-wrap .mrn-items { list-style: none; margin: 0; padding: 0; }
			.mrn-wrap .mrn-item { display: flex; align-items: flex-start; gap: 14px; margin: 0; padding: 11px 0; border-top: 1px solid #eef0f2; }
			.mrn-wrap .mrn-badge { flex: 0 0 64px; box-sizing: border-box; text-align: center; font-size: 11px; font-weight: 600; line-height: 20px; border-radius: 999px; padding: 0 8px; }
			.mrn-wrap .mrn-badge-fix { background: #fdf3d8; color: #8a5a00; }
			.mrn-wrap .mrn-badge-new { background: #dcf5e3; color: #1a6b35; }
			.mrn-wrap .mrn-badge-change { background: #dfeafc; color: #1e4fa3; }
			.mrn-wrap .mrn-text { flex: 1 1 auto; font-size: 13px; line-height: 1.55; color: #2c3338; }
			.mrn-wrap .mrn-empty { font-size: 13px; color: #646970; }
		</style>
		<?php
	}
}

if ( ! function_exists( 'shutter_release_notes_render_page' ) ) {
	/**
	 * Render the Release notes page.
	 *
	 * @return void
	 */
	function shutter_release_notes_render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$releases = shutter_release_notes_sorted();

		shutter_release_notes_print_styles();
		?>
		<div class="wrap mrn-wrap">
			<div class="mrn-header">
				<h1 class="mrn-title"><?php echo esc_html__( 'Release notes', 'textdomain' ); ?></h1>
				<p class="mrn-subtitle"><?php echo esc_html__( 'What changed in each release, newest first.', 'textdomain' ); ?></p>
			</div>
			<hr class="wp-header-end" />
			<?php if ( empty( $releases ) ) : ?>
				<p class="mrn-empty"><?php echo esc_html__( 'No release notes yet.', 'textdomain' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $releases as $release ) : ?>
				<?php
				$date    = isset( $release['date'] ) ? (string) $release['date'] : '';
				$title   = isset( $release['title'] ) ? (string) $release['title'] : '';
				$summary = isset( $release['summary'] ) ? (string) $release['summary'] : '';
				$items   = ( isset( $release['items'] ) && is_array( $release['items'] ) ) ? $release['items'] : array();
				?>
				<div class="mrn-card">
					<p class="mrn-meta"><?php echo esc_html( shutter_release_notes_format_date( $date ) . ' · Release ' . $date ); ?></p>
					<h2 class="mrn-card-title"><?php echo esc_html( $title ); ?></h2>
					<?php if ( '' !== $summary ) : ?>
						<p class="mrn-summary"><?php echo esc_html( $summary ); ?></p>
					<?php endif; ?>
					<?php if ( ! empty( $items ) ) : ?>
						<ul class="mrn-items">
							<?php foreach ( $items as $item ) : ?>
								<?php
								$label = shutter_release_notes_type_label( isset( $item['type'] ) ? $item['type'] : '' );
								$text  = isset( $item['text'] ) ? (string) $item['text'] : '';
								?>
								<li class="mrn-item">
									<span class="mrn-badge mrn-badge-<?php echo esc_attr( $label[1] ); ?>"><?php echo esc_html( $label[0] ); ?></span>
									<span class="mrn-text"><?php echo esc_html( $text ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
