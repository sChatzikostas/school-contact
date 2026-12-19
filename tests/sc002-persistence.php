<?php
if ( 'isolated-sc002' !== getenv( 'SC002_TEST_ONLY' ) ) { fwrite( STDERR, "Use only the isolated SC-002 Compose environment.\n" ); exit( 1 ); }
$_SERVER['HTTP_HOST'] = 'localhost';
require '/var/www/html/wp-load.php';
require_once WP_PLUGIN_DIR . '/school-contact/school-contact.php';

function check_sc002( bool $ok, string $message ): void {
	if ( ! $ok ) { fwrite( STDERR, "FAIL: $message\n" ); exit( 1 ); }
	echo "PASS: $message\n";
}
function parallel_sc002( string $a, string $b ): array {
	$barrier = sys_get_temp_dir() . '/sc002-' . uniqid();
	$processes = array();
	foreach ( array( 'a' => $a, 'b' => $b ) as $id => $kind ) {
		$pipes = array();
		$process = proc_open( array( PHP_BINARY, '/sc002-tests/sc002-worker.php', $barrier, $id, $kind ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
		check_sc002( is_resource( $process ), 'worker started' );
		$processes[ $id ] = array( $process, $pipes );
	}
	$deadline = microtime( true ) + 15;
	while ( ( ! file_exists( $barrier . '-a.ready' ) || ! file_exists( $barrier . '-b.ready' ) ) && microtime( true ) < $deadline ) { usleep( 10000 ); }
	check_sc002( file_exists( $barrier . '-a.ready' ) && file_exists( $barrier . '-b.ready' ), 'independent requests reached barrier after reading' );
	touch( $barrier . '.go' );
	$results = array();
	foreach ( $processes as $id => $pair ) {
		list( $process, $pipes ) = $pair;
		$stdout = stream_get_contents( $pipes[1] );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] ); fclose( $pipes[2] );
		check_sc002( 0 === proc_close( $process ), 'worker exited successfully: ' . $stderr );
		$results[ $id ] = $stdout;
	}
	foreach ( array( '-a.ready', '-b.ready', '.go' ) as $suffix ) { unlink( $barrier . $suffix ); }
	return $results;
}
function verify_parallel_sc002( string $a, string $b, string $message ): void {
	$before = sc21_option_snapshot()['options'];
	$results = parallel_sc002( $a, $b );
	$statuses = array_values( $results ); sort( $statuses );
	check_sc002( array( 'conflict', 'saved' ) === $statuses, $message . ': one winner' );
	$winner = 'saved' === $results['a'] ? 'a' : 'b';
	$kind = 'a' === $winner ? $a : $b;
	if ( 'settings' === $kind ) {
		$before['school_name'] = 'Synthetic school ' . $winner;
	} else {
		$before['staff'][] = array( 'id' => $winner, 'full_name' => 'Synthetic ' . $winner );
	}
	check_sc002( $before === sc21_option_snapshot()['options'], $message . ': only winning change persisted; unrelated values preserved' );
}

global $wpdb;
$wpdb->suppress_errors( true );
delete_option( SC21_OPTION );
$missing = sc21_option_snapshot();
check_sc002( ! $missing['exists'], 'missing snapshot' );
check_sc002( 'saved' === sc21_option_compare_and_swap( $missing, sc21_defaults() ), 'create missing option' );
check_sc002( 'conflict' === sc21_option_compare_and_swap( $missing, sc21_defaults() ), 'concurrent creation conflict' );
$snapshot = sc21_option_snapshot();
check_sc002( 'unchanged' === sc21_option_compare_and_swap( $snapshot, $snapshot['options'] ), 'unchanged value' );
$changed = $snapshot['options']; $changed['school_name'] = 'A';
check_sc002( 'saved' === sc21_option_compare_and_swap( $snapshot, $changed ), 'first update succeeds' );
check_sc002( 'conflict' === sc21_option_compare_and_swap( $snapshot, $snapshot['options'] ), 'stale unchanged submission rejected' );
check_sc002( 'A' === get_option( SC21_OPTION )['school_name'], 'Options API sees successful write' );
verify_parallel_sc002( 'settings', 'staff', 'parallel settings/staff mutations' );
verify_parallel_sc002( 'staff', 'staff', 'parallel registry mutations' );
$snapshot = sc21_option_snapshot();
$raw = $snapshot['raw'];
$wpdb->query( 'SET TRANSACTION READ ONLY' );
$wpdb->query( 'START TRANSACTION' );
$changed = $snapshot['options']; $changed['school_name'] = 'Failure';
check_sc002( 'error' === sc21_option_compare_and_swap( $snapshot, $changed ), 'database failure is distinct' );
$wpdb->query( 'ROLLBACK' );
check_sc002( $raw === sc21_option_snapshot()['raw'], 'failed write leaves value intact' );
$snapshot = sc21_option_snapshot();
$changed = $snapshot['options']; $changed['school_name'] = 'Recovered';
check_sc002( 'saved' === sc21_option_compare_and_swap( $snapshot, $changed ), 'deliberate reload and retry succeeds' );
check_sc002( 'Recovered' === get_option( SC21_OPTION )['school_name'], 'cache sees recovered value' );
$snapshot = sc21_option_snapshot();
$changed = $snapshot['options']; $changed['school_name'] = 'Should conflict';
$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s", str_replace( 'Recovered', 'recovered', $snapshot['raw'] ), SC21_OPTION ) );
check_sc002( 'conflict' === sc21_option_compare_and_swap( $snapshot, $changed ), 'comparison is case-sensitive for serialized values' );
$snapshot = sc21_option_snapshot();
$changed = $snapshot['options']; $changed['school_name'] = 'Should also conflict';
$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s", $snapshot['raw'] . ' ', SC21_OPTION ) );
check_sc002( 'conflict' === sc21_option_compare_and_swap( $snapshot, $changed ), 'comparison distinguishes trailing bytes' );
delete_option( SC21_OPTION );
verify_parallel_sc002( 'settings', 'staff', 'parallel missing-option creation' );
$events = array();
add_action( 'update_option', static function ( $name ) use ( &$events ) { if ( SC21_OPTION === $name ) { $events[] = 'before'; } } );
add_action( 'update_option_' . SC21_OPTION, static function () use ( &$events ) { $events[] = 'specific'; } );
add_action( 'updated_option', static function ( $name ) use ( &$events ) { if ( SC21_OPTION === $name ) { $events[] = 'after'; } } );
$filter = static function ( $value ) { $value['school_name'] = 'Filtered'; return $value; };
add_filter( 'pre_update_option_' . SC21_OPTION, $filter );
$snapshot = sc21_option_snapshot();
$changed = $snapshot['options']; $changed['school_name'] = 'Before filter';
check_sc002( 'saved' === sc21_option_compare_and_swap( $snapshot, $changed ), 'filtered update succeeds' );
remove_filter( 'pre_update_option_' . SC21_OPTION, $filter );
check_sc002( array( 'before', 'specific', 'after' ) === $events, 'update hooks run in WordPress order' );
check_sc002( 'Filtered' === get_option( SC21_OPTION )['school_name'], 'filtered value and option cache agree' );
$read_filter = static function ( $value ) { $value['school_name'] = 'Read filter'; return $value; };
add_filter( 'option_' . SC21_OPTION, $read_filter );
check_sc002( 'Read filter' === sc21_option_snapshot()['options']['school_name'], 'snapshot applies option read filter' );
remove_filter( 'option_' . SC21_OPTION, $read_filter );
$snapshot = sc21_option_snapshot();
$events = array();
$counter = 0;
$no_op_filter = static function ( $value ) use ( &$counter ) { $counter++; $value['school_name'] = 'Should not write'; return $value; };
add_filter( 'pre_update_option_' . SC21_OPTION, $no_op_filter );
check_sc002( 'unchanged' === sc21_option_compare_and_swap( $snapshot, $snapshot['options'] ), 'unchanged save bypasses update filters' );
check_sc002( 0 === $counter && array() === $events, 'unchanged save fires no update hooks' );
remove_filter( 'pre_update_option_' . SC21_OPTION, $no_op_filter );
delete_option( SC21_OPTION );
wp_cache_flush();
get_option( SC21_OPTION );
$notoptions = wp_cache_get( 'notoptions', 'options' );
check_sc002( isset( $notoptions[ SC21_OPTION ] ), 'missing option warms notoptions cache' );
$snapshot = sc21_option_snapshot();
check_sc002( 'saved' === sc21_option_compare_and_swap( $snapshot, sc21_defaults() ), 'create clears missing-option cache' );
$notoptions = wp_cache_get( 'notoptions', 'options' );
check_sc002( ! isset( $notoptions[ SC21_OPTION ] ) && is_array( get_option( SC21_OPTION ) ), 'Options API sees new option after notoptions invalidation' );
foreach ( array( 'yes', 'no' ) as $autoload ) {
	$wpdb->update( $wpdb->options, array( 'autoload' => $autoload ), array( 'option_name' => SC21_OPTION ) );
	wp_cache_flush(); get_option( SC21_OPTION );
	$alloptions = wp_cache_get( 'alloptions', 'options' );
	if ( 'yes' === $autoload ) {
		check_sc002( isset( $alloptions[ SC21_OPTION ] ), 'autoloaded option warms alloptions cache' );
	} else {
		check_sc002( false !== wp_cache_get( SC21_OPTION, 'options' ), 'non-autoloaded option warms individual cache' );
	}
	$snapshot = sc21_option_snapshot(); $changed = $snapshot['options']; $changed['school_name'] = 'Cache ' . $autoload;
	check_sc002( 'saved' === sc21_option_compare_and_swap( $snapshot, $changed ), 'write succeeds with ' . $autoload . ' cache warm' );
	check_sc002( 'Cache ' . $autoload === get_option( SC21_OPTION )['school_name'], 'Options API reloads ' . $autoload . ' cache correctly' );
}
$wpdb->update( $wpdb->options, array( 'autoload' => 'auto-off' ), array( 'option_name' => SC21_OPTION ) );
wp_cache_flush(); get_option( SC21_OPTION );
$autoload_filter = static function ( $decision, $option ) { return SC21_OPTION === $option ? true : $decision; };
add_filter( 'wp_default_autoload_value', $autoload_filter, 10, 2 );
$snapshot = sc21_option_snapshot(); $changed = $snapshot['options']; $changed['school_name'] = 'Auto on';
check_sc002( 'saved' === sc21_option_compare_and_swap( $snapshot, $changed ), 'automatic autoload transition succeeds' );
remove_filter( 'wp_default_autoload_value', $autoload_filter, 10 );
$snapshot = sc21_option_snapshot();
check_sc002( 'auto-on' === $snapshot['autoload'] && 'Auto on' === get_option( SC21_OPTION )['school_name'], 'autoload transition and option cache agree' );
delete_option( SC21_OPTION );
$counter = 0;
$activation_filter = static function ( $value ) use ( &$counter ) { $counter++; return $value; };
add_filter( 'pre_update_option_' . SC21_OPTION, $activation_filter );
sc21_activate();
check_sc002( 0 === $counter && sc21_option_snapshot()['exists'], 'activation initializes without update filters' );
$raw = sc21_option_snapshot()['raw'];
sc21_activate();
check_sc002( $raw === sc21_option_snapshot()['raw'], 'repeat activation preserves the existing value' );
remove_filter( 'pre_update_option_' . SC21_OPTION, $activation_filter );

$snapshot_a = sc21_option_snapshot();
$value_b = $snapshot_a['options']; $value_b['school_name'] = 'B';
check_sc002( 'saved' === sc21_option_compare_and_swap( $snapshot_a, $value_b ), 'A to B saved' );
$snapshot_b = sc21_option_snapshot();
check_sc002( 'saved' === sc21_option_compare_and_swap( $snapshot_b, $snapshot_a['options'] ), 'B to A saved' );
$value_c = $snapshot_a['options']; $value_c['school_name'] = 'C';
check_sc002( 'saved' === sc21_option_compare_and_swap( $snapshot_a, $value_c ), 'A-to-B-to-A snapshot is current under approved policy' );
check_sc002( $value_c === sc21_option_snapshot()['options'], 'A-to-B-to-A accepted mutation persisted' );

$veto = static function ( $new, $old ) { return $old; };
foreach ( array( false, true ) as $use_read_filter ) {
	$read = static function ( $value ) { $value['school_name'] = 'Filtered view'; return $value; };
	if ( $use_read_filter ) { add_filter( 'option_' . SC21_OPTION, $read ); }
	$snapshot = sc21_option_snapshot(); $raw = $snapshot['raw'];
	$change = $snapshot['options']; $change['school_name'] = 'Vetoed change';
	add_filter( 'pre_update_option_' . SC21_OPTION, $veto, 10, 2 );
	check_sc002( 'error' === sc21_option_compare_and_swap( $snapshot, $change ), 'filter veto rejects mutation' . ( $use_read_filter ? ' with read filter' : '' ) );
	remove_filter( 'pre_update_option_' . SC21_OPTION, $veto, 10 );
	check_sc002( $raw === sc21_option_snapshot()['raw'], 'filter veto preserves exact database bytes' );
	if ( $use_read_filter ) { remove_filter( 'option_' . SC21_OPTION, $read ); }
}
$snapshot = sc21_option_snapshot(); $raw = $snapshot['raw'];
$sanitize = static function () use ( $snapshot ) { return maybe_unserialize( $snapshot['raw'] ); };
add_filter( 'sanitize_option_' . SC21_OPTION, $sanitize );
$change = $snapshot['options']; $change['school_name'] = 'Sanitized away';
check_sc002( 'error' === sc21_option_compare_and_swap( $snapshot, $change ), 'sanitization veto rejects mutation' );
remove_filter( 'sanitize_option_' . SC21_OPTION, $sanitize );
check_sc002( $raw === sc21_option_snapshot()['raw'], 'sanitization veto preserves database bytes' );

$stale = sc21_option_snapshot(); $new = $stale['options']; $new['school_name'] = 'Newer';
check_sc002( 'saved' === sc21_option_compare_and_swap( $stale, $new ), 'prepare stale veto snapshot' );
add_filter( 'pre_update_option_' . SC21_OPTION, $veto, 10, 2 );
$change = $stale['options']; $change['school_name'] = 'Old edit';
check_sc002( 'conflict' === sc21_option_compare_and_swap( $stale, $change ), 'stale filter veto is reported as conflict' );
remove_filter( 'pre_update_option_' . SC21_OPTION, $veto, 10 );
delete_option( SC21_OPTION );
$missing = sc21_option_snapshot();
add_filter( 'pre_update_option_' . SC21_OPTION, $veto, 10, 2 );
check_sc002( 'error' === sc21_option_compare_and_swap( $missing, sc21_defaults() ), 'missing-option filter veto reports error' );
remove_filter( 'pre_update_option_' . SC21_OPTION, $veto, 10 );
check_sc002( ! sc21_option_snapshot()['exists'], 'missing-option filter veto does not create row' );
$sanitize_calls = 0;
$second_sanitize_veto = static function ( $value ) use ( &$sanitize_calls ) { $sanitize_calls++; return 2 === $sanitize_calls ? false : $value; };
add_filter( 'sanitize_option_' . SC21_OPTION, $second_sanitize_veto );
check_sc002( 'error' === sc21_option_compare_and_swap( $missing, sc21_defaults() ), 'missing-option second sanitization veto reports error' );
remove_filter( 'sanitize_option_' . SC21_OPTION, $second_sanitize_veto );
check_sc002( 2 === $sanitize_calls && ! sc21_option_snapshot()['exists'], 'second sanitization veto leaves option missing' );
$validate_staff = static function ( $value ): bool { return is_array( $value ) && array( 'planned' ) === ( $value['staff'] ?? null ); };
$transform_setting = static function ( $value ) { $value['principal_name'] = 'Allowed transformation'; return $value; };
add_filter( 'pre_update_option_' . SC21_OPTION, $transform_setting );
$value = sc21_defaults(); $value['staff'] = array( 'planned' );
check_sc002( 'saved' === sc21_option_compare_and_swap( $missing, $value, true, $validate_staff ), 'unrelated permitted filter transformation succeeds' );
remove_filter( 'pre_update_option_' . SC21_OPTION, $transform_setting );
$result = sc21_option_snapshot()['options'];
check_sc002( 'Allowed transformation' === $result['principal_name'] && array( 'planned' ) === $result['staff'], 'permitted filter transformation persists without changing plan' );
echo "SC-002 persistence checks passed.\n";
