<?php
if ( 'isolated-sc002' !== getenv( 'SC002_TEST_ONLY' ) ) { fwrite( STDERR, "Use only the isolated SC-002 Compose environment.\n" ); exit( 1 ); }
$_SERVER['HTTP_HOST'] = 'localhost';
require '/var/www/html/wp-load.php';
require_once WP_PLUGIN_DIR . '/school-contact/school-contact.php';

list( , $barrier, $id, $kind ) = $argv;
$snapshot = sc21_option_snapshot();
if ( is_wp_error( $snapshot ) ) { exit( 2 ); }
$options = $snapshot['options'];
if ( 'settings' === $kind ) {
	$options['school_name'] = 'Synthetic school ' . $id;
} else {
	$options['staff'][] = array( 'id' => $id, 'full_name' => 'Synthetic ' . $id );
}
file_put_contents( $barrier . '-' . $id . '.ready', 'ready' );
$deadline = microtime( true ) + 15;
while ( ! file_exists( $barrier . '.go' ) && microtime( true ) < $deadline ) { usleep( 10000 ); }
if ( ! file_exists( $barrier . '.go' ) ) { exit( 3 ); }
echo sc21_option_compare_and_swap( $snapshot, $options );
