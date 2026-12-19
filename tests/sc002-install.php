<?php
if ( 'isolated-sc002' !== getenv( 'SC002_TEST_ONLY' ) ) { fwrite( STDERR, "Use only the isolated SC-002 Compose environment.\n" ); exit( 1 ); }
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
define( 'WP_INSTALLING', true );
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
wp_install( 'SC002 synthetic', 'sc002_admin', 'admin@example.test', false, '', 'sc002-synthetic-password' );
echo "WordPress installed with synthetic data.\n";
