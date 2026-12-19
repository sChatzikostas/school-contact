<?php
/** Atomic persistence for the shared SchoolContact option. */
defined( 'ABSPATH' ) || exit;

/** Read the database directly so the value and its concurrency token agree. */
function sc21_option_snapshot() {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", SC21_OPTION ), ARRAY_A );
	if ( '' !== $wpdb->last_error ) {
		return new WP_Error( 'persistence' );
	}
	$exists = is_array( $row );
	$raw = $exists ? $row['option_value'] : null;
	$snapshot = array(
		'exists' => $exists,
		'raw' => $raw,
		'autoload' => $exists ? $row['autoload'] : null,
		'token' => hash( 'sha256', $exists ? "1\0" . $raw : "0\0" ),
	);
	$value = sc21_snapshot_value( $snapshot, array(), true );
	$snapshot['options'] = wp_parse_args( is_array( $value ) ? $value : array(), sc21_defaults() );
	return $snapshot;
}

/** Apply the same read filters as get_option() to the authoritative value. */
function sc21_snapshot_value( array $snapshot, $default, bool $passed_default ) {
	$pre = apply_filters( 'pre_option_' . SC21_OPTION, false, SC21_OPTION, $default );
	$pre = apply_filters( 'pre_option', $pre, SC21_OPTION, $default );
	if ( false !== $pre ) { return $pre; }
	if ( ! $snapshot['exists'] ) {
		return apply_filters( 'default_option_' . SC21_OPTION, $default, SC21_OPTION, $passed_default );
	}
	return apply_filters( 'option_' . SC21_OPTION, maybe_unserialize( $snapshot['raw'] ), SC21_OPTION );
}

/** Clear the caches maintained by the Options API after a successful write. */
function sc21_option_invalidate_cache(): void {
	$notoptions = wp_cache_get( 'notoptions', 'options' );
	if ( is_array( $notoptions ) && isset( $notoptions[ SC21_OPTION ] ) ) {
		unset( $notoptions[ SC21_OPTION ] );
		wp_cache_set( 'notoptions', $notoptions, 'options' );
	}
	wp_cache_delete( SC21_OPTION, 'options' );
	wp_cache_delete( 'alloptions', 'options' );
}

/**
 * Persist against the exact database value read in $snapshot.
 * Returns saved, unchanged, conflict, or error.
 */
function sc21_option_check_snapshot( array $snapshot ): string {
	$current = sc21_option_snapshot();
	if ( is_wp_error( $current ) ) { return 'error'; }
	return hash_equals( $snapshot['token'], $current['token'] ) ? 'unchanged' : 'conflict';
}

/** A rejected mutation still needs a current-snapshot check. */
function sc21_option_rejected( array $snapshot ): string {
	$status = sc21_option_check_snapshot( $snapshot );
	return 'unchanged' === $status ? 'error' : $status;
}

function sc21_option_compare_and_swap( array $snapshot, array $options, bool $update_filters = true, ?callable $validate = null ): string {
	global $wpdb;
	$options = wp_parse_args( $options, sc21_defaults() );
	if ( $update_filters && $snapshot['exists'] && $options === sc21_snapshot_value( $snapshot, array(), true ) ) {
		return sc21_option_check_snapshot( $snapshot );
	}
	$options = sanitize_option( SC21_OPTION, $options );
	$old = sc21_snapshot_value( $snapshot, false, false );
	if ( $update_filters ) {
		$options = apply_filters( 'pre_update_option_' . SC21_OPTION, $options, $old, SC21_OPTION );
		$options = apply_filters( 'pre_update_option', $options, SC21_OPTION, $old );
	}
	$serialized = maybe_serialize( $options );

	// update_option() returns false if sanitization or a filter restores the
	// old value. The original request was a change, so do not report success.
	if ( $update_filters && ( $options === $old || $serialized === maybe_serialize( $old ) || ( $snapshot['exists'] && $serialized === $snapshot['raw'] ) ) ) {
		return sc21_option_rejected( $snapshot );
	}

	if ( ! $snapshot['exists'] ) {
		if ( $update_filters ) { $options = sanitize_option( SC21_OPTION, $options ); }
		$serialized = maybe_serialize( $options );
		if ( $update_filters && ( $options === $old || $serialized === maybe_serialize( $old ) ) ) {
			return sc21_option_rejected( $snapshot );
		}
		if ( null !== $validate && ! $validate( $options ) ) { return sc21_option_rejected( $snapshot ); }
		do_action( 'add_option', SC21_OPTION, $options );
		$autoload = function_exists( 'wp_determine_option_autoload_value' ) ? wp_determine_option_autoload_value( SC21_OPTION, $options, $serialized, false ) : 'no';
		$previous_suppression = $wpdb->suppress_errors( true );
		$result = $wpdb->insert( $wpdb->options, array( 'option_name' => SC21_OPTION, 'option_value' => $serialized, 'autoload' => $autoload ) );
		if ( false === $result ) {
			// MySQL/MariaDB diagnostic code 1062 identifies duplicate keys independently of locale.
			$diagnostics = $wpdb->get_results( 'SHOW WARNINGS', ARRAY_A );
			$wpdb->suppress_errors( $previous_suppression );
			foreach ( (array) $diagnostics as $diagnostic ) {
				if ( isset( $diagnostic['Code'] ) && 1062 === (int) $diagnostic['Code'] ) { return 'conflict'; }
			}
			return 'error';
		}
		$wpdb->suppress_errors( $previous_suppression );
		sc21_option_invalidate_cache();
		do_action( 'add_option_' . SC21_OPTION, SC21_OPTION, $options );
		do_action( 'added_option', SC21_OPTION, $options );
		return 'saved';
	}

	if ( null !== $validate && ! $validate( $options ) ) { return sc21_option_rejected( $snapshot ); }
	do_action( 'update_option', SC21_OPTION, $old, $options );
	$autoload = $snapshot['autoload'];
	$previous_suppression = $wpdb->suppress_errors( true );
	if ( function_exists( 'wp_determine_option_autoload_value' ) && in_array( $autoload, array( 'auto', 'auto-on', 'auto-off' ), true ) ) {
		$new_autoload = wp_determine_option_autoload_value( SC21_OPTION, $options, $serialized, null );
		$result = $wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->options} SET option_value = %s, autoload = %s WHERE option_name = %s AND BINARY option_value = BINARY %s AND autoload = %s",
			$serialized, $new_autoload, SC21_OPTION, $snapshot['raw'], $autoload
		) );
	} else {
		$result = $wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s",
			$serialized, SC21_OPTION, $snapshot['raw']
		) );
	}
	$wpdb->suppress_errors( $previous_suppression );
	if ( false === $result ) { return 'error'; }
	if ( 0 === $result ) { return 'conflict'; }
	sc21_option_invalidate_cache();
	do_action( 'update_option_' . SC21_OPTION, $old, $options, SC21_OPTION );
	do_action( 'updated_option', SC21_OPTION, $old, $options );
	return 'saved';
}
