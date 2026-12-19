<?php
/** Test-only synchronization point for concurrent import HTTP requests. */
add_filter( 'pre_update_option_sc21_options', static function ( $value, $old ) {
	if ( '1' === ( $_SERVER['HTTP_X_SC002_VETO'] ?? '' ) ) { return $old; }
	if ( '1' === ( $_SERVER['HTTP_X_SC002_STAFF_TRANSFORM'] ?? '' ) ) {
		$value['staff'] = $old['staff'];
		$value['principal_name'] = 'Synthetic transformation';
		return $value;
	}
	$header = $_SERVER['HTTP_X_SC002_BARRIER'] ?? '';
	if ( ! preg_match( '/^([a-z0-9]+):([ab])$/', $header, $match ) ) { return $value; }
	$prefix = sys_get_temp_dir() . '/sc002-http-' . $match[1];
	file_put_contents( $prefix . '-' . $match[2], 'ready' );
	$other = $prefix . '-' . ( 'a' === $match[2] ? 'b' : 'a' );
	$deadline = microtime( true ) + 20;
	while ( ! file_exists( $other ) && microtime( true ) < $deadline ) { usleep( 10000 ); }
	if ( ! file_exists( $other ) ) { wp_die( 'Test barrier timed out', 500 ); }
	return $value;
}, 10, 2 );

add_filter( 'query', static function ( $query ) {
	if ( '1' === ( $_SERVER['HTTP_X_SC002_DB_FAILURE'] ?? '' ) && false !== strpos( $query, 'SELECT option_value, autoload FROM' ) ) {
		global $wpdb;
		$wpdb->suppress_errors( true );
		return 'SELECT * FROM sc002_synthetic_missing_table';
	}
	return $query;
} );
