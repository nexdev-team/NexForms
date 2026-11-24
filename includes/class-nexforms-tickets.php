<?php
/**
 * Ticket numbers: one counter per prefix (e.g. SUP-00042, RET-00007). Only the counters are stored,
 * never the submissions.
 *
 * Counters live in their own small table ({prefix}nexforms_counters). Up to 0.1.9 they were WordPress
 * options, which database-cleaning plugins can delete as "orphaned", restarting the numbering at 1.
 */

defined( 'ABSPATH' ) || exit;

final class NexForms_Tickets {

	private const LEGACY_OPTION_PREFIX = 'nexforms_ticket_seq_';
	private const DIGITS               = 5;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'nexforms_counters';
	}

	/** Create the table (idempotent) and carry over counters stored as options by 0.1.7–0.1.9. */
	public static function install(): void {
		global $wpdb;
		$t     = self::table();
		$quiet = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$t} ( prefix VARCHAR(32) NOT NULL, value BIGINT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (prefix) ) " . $wpdb->get_charset_collate() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$legacy = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::LEGACY_OPTION_PREFIX ) . '%' ) );
		foreach ( (array) $legacy as $row ) {
			$prefix = NexForms_Schema::ticket_prefix( substr( $row->option_name, strlen( self::LEGACY_OPTION_PREFIX ) ) );
			if ( '' !== $prefix ) {
				self::raise_to( $prefix, (int) $row->option_value );
			}
			delete_option( $row->option_name );
		}
		$wpdb->suppress_errors( $quiet );
	}

	/** Prefix for this submission: from the chosen field's option, else the form's prefix. */
	public static function prefix_for( array $form, array $params ): string {
		$s     = $form['settings'];
		$field = (string) $s['ticket_field'];
		if ( '' !== $field && ! empty( $s['ticket_map'] ) ) {
			$picked = $params[ $field ] ?? '';
			if ( is_string( $picked ) && isset( $s['ticket_map'][ $picked ] ) ) {
				return (string) $s['ticket_map'][ $picked ];
			}
		}
		return (string) $s['ticket_prefix'];
	}

	/** Next code for a prefix, e.g. "SUP-00042". Atomic on MySQL/MariaDB. */
	public static function next( string $prefix ): string {
		$prefix = NexForms_Schema::ticket_prefix( $prefix ) ?: 'SUP';
		return $prefix . '-' . str_pad( (string) self::increment( $prefix ), self::DIGITS, '0', STR_PAD_LEFT );
	}

	private static function increment( string $prefix ): int {
		global $wpdb;
		$t     = self::table();
		$quiet = $wpdb->suppress_errors( true );

		for ( $try = 0; $try < 2; $try++ ) {
			// One atomic statement: creates the row at 1 or adds 1, and hands the new value back through
			// LAST_INSERT_ID (per connection). The table has no AUTO_INCREMENT column, so nothing overrides it.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$ok = $wpdb->query( $wpdb->prepare( "INSERT INTO {$t} (prefix, value) VALUES (%s, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE value = LAST_INSERT_ID(value + 1)", $prefix ) );
			if ( false !== $ok ) {
				$n = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( $n > 0 ) {
					$wpdb->suppress_errors( $quiet );
					return $n;
				}
				break; // Statement ran but no value came back (unusual proxy setups): use the plain path.
			}
			if ( ! self::table_exists() ) {
				self::install(); // Table removed (e.g. by a cleanup tool): recreate it and try again.
				continue;
			}
			break; // Database without this syntax (e.g. SQLite in tests).
		}

		// Plain path: add 1, create the row if missing, then read.
		if ( ! self::table_exists() ) {
			self::install();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET value = value + 1 WHERE prefix = %s", $prefix ) ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert( $t, array( 'prefix' => $prefix, 'value' => 1 ), array( '%s', '%d' ) );
		}
		$wpdb->suppress_errors( $quiet );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT value FROM {$t} WHERE prefix = %s", $prefix ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	private static function table_exists(): bool {
		global $wpdb;
		return self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Make sure the next ticket for a prefix is higher than $last (never lowers a counter). */
	public static function raise_to( string $prefix, int $last ): void {
		global $wpdb;
		$prefix = NexForms_Schema::ticket_prefix( $prefix );
		if ( '' === $prefix || $last < 0 ) {
			return;
		}
		$t       = self::table();
		$current = (int) $wpdb->get_var( $wpdb->prepare( "SELECT value FROM {$t} WHERE prefix = %s", $prefix ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $last > $current ) {
			$wpdb->replace( $t, array( 'prefix' => $prefix, 'value' => $last ), array( '%s', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/** Set the last issued number exactly (admin correction). The next ticket is $last + 1. */
	public static function set_last( string $prefix, int $last ): void {
		global $wpdb;
		$prefix = NexForms_Schema::ticket_prefix( $prefix );
		if ( '' === $prefix ) {
			return;
		}
		if ( ! self::table_exists() ) {
			self::install();
		}
		$wpdb->replace( self::table(), array( 'prefix' => $prefix, 'value' => max( 0, $last ) ), array( '%s', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Current counters (last issued number per prefix): [ 'SUP' => 42, 'RET' => 7 ]. */
	public static function counters(): array {
		global $wpdb;
		if ( ! self::table_exists() ) {
			return array();
		}
		$rows = $wpdb->get_results( 'SELECT prefix, value FROM ' . self::table() . ' ORDER BY prefix' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r->prefix ] = (int) $r->value;
		}
		return $out;
	}
}
