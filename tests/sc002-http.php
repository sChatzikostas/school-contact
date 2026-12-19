<?php
if ( 'isolated-sc002' !== getenv( 'SC002_TEST_ONLY' ) ) { fwrite( STDERR, "Use only the isolated SC-002 Compose environment.\n" ); exit( 1 ); }
$_SERVER['HTTP_HOST'] = 'localhost';
require '/var/www/html/wp-load.php';
require_once WP_PLUGIN_DIR . '/school-contact/school-contact.php';
update_option( 'active_plugins', array( 'school-contact/school-contact.php' ) );
update_option( SC21_OPTION, sc21_defaults() );

function verify_sc002_http( bool $condition, string $message ): void {
	if ( ! $condition ) { fwrite( STDERR, "FAIL: $message\n" ); exit( 1 ); }
	echo "PASS: $message\n";
}
function request_sc002( string $path, ?array $post = null, array $headers = array() ): array {
	global $jar;
	$curl = curl_init( 'http://localhost' . $path );
	curl_setopt_array( $curl, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_TIMEOUT => 30 ) );
	if ( $headers ) { curl_setopt( $curl, CURLOPT_HTTPHEADER, $headers ); }
	if ( null !== $post ) { curl_setopt( $curl, CURLOPT_POSTFIELDS, $post ); }
	$response = curl_exec( $curl );
	verify_sc002_http( false !== $response, 'HTTP transport: ' . curl_error( $curl ) );
	$size = curl_getinfo( $curl, CURLINFO_HEADER_SIZE );
	$status = curl_getinfo( $curl, CURLINFO_HTTP_CODE );
	curl_close( $curl );
	return array( $status, substr( $response, 0, $size ), substr( $response, $size ) );
}

$jar = tempnam( sys_get_temp_dir(), 'sc002-cookie-' );
request_sc002( '/wp-login.php' );
list( $status ) = request_sc002( '/wp-login.php', array( 'log' => 'sc002_admin', 'pwd' => 'sc002-synthetic-password', 'wp-submit' => 'Log In', 'testcookie' => '1' ) );
verify_sc002_http( 302 === $status, 'synthetic administrator login' );
list( $status, , $page ) = request_sc002( '/wp-admin/admin.php?page=sc21-school-communication&tab=settings' );
verify_sc002_http( 200 === $status && false !== strpos( $page, 'sc21-general-settings-form' ), 'settings form rendered' );
$dom = new DOMDocument(); @$dom->loadHTML( $page );
$xpath = new DOMXPath( $dom );
$nonce = $xpath->query( '//form[@id="sc21-general-settings-form"]//input[@name="_wpnonce"]' )->item( 0 )->getAttribute( 'value' );
$token = $xpath->query( '//form[@id="sc21-general-settings-form"]//input[@name="sc21_snapshot"]' )->item( 0 )->getAttribute( 'value' );
$post = array( 'action' => 'sc21_save_general', '_wpnonce' => $nonce, 'sc21_snapshot' => $token, 'school_name' => 'Synthetic First', 'admin_email' => 'admin@example.test', 'principal_name' => 'Synthetic' );
list( , $headers ) = request_sc002( '/wp-admin/admin-post.php', $post );
verify_sc002_http( false !== strpos( $headers, 'general_saved' ), 'settings form saved' );
$post['school_name'] = 'Synthetic Stale';
list( , $headers ) = request_sc002( '/wp-admin/admin-post.php', $post );
verify_sc002_http( false !== strpos( $headers, 'persistence_conflict' ), 'stale settings form rejected' );
verify_sc002_http( 'Synthetic First' === sc21_option_snapshot()['options']['school_name'], 'stale form did not overwrite settings' );
list( , , $page ) = request_sc002( '/wp-admin/admin.php?page=sc21-school-communication&tab=settings' );
$dom = new DOMDocument(); @$dom->loadHTML( $page ); $xpath = new DOMXPath( $dom );
$post['_wpnonce'] = $xpath->query( '//form[@id="sc21-general-settings-form"]//input[@name="_wpnonce"]' )->item( 0 )->getAttribute( 'value' );
$post['sc21_snapshot'] = $xpath->query( '//form[@id="sc21-general-settings-form"]//input[@name="sc21_snapshot"]' )->item( 0 )->getAttribute( 'value' );
$before_veto = sc21_option_snapshot()['raw'];
list( , $headers ) = request_sc002( '/wp-admin/admin-post.php', $post, array( 'X-SC002-Veto: 1' ) );
verify_sc002_http( false !== strpos( $headers, 'persistence_error' ) && false === strpos( $headers, 'general_saved' ), 'settings filter veto reports error, not success' );
verify_sc002_http( $before_veto === sc21_option_snapshot()['raw'], 'settings filter veto preserves database value' );

list( , , $staff_page ) = request_sc002( '/wp-admin/admin.php?page=sc21-school-communication&tab=staff&sc21_action=add' );
$dom = new DOMDocument(); @$dom->loadHTML( $staff_page ); $xpath = new DOMXPath( $dom );
$form = $xpath->query( '//form[@id="sc21-staff-save-new"]' )->item( 0 );
verify_sc002_http( null !== $form, 'staff form rendered' );
$staff_nonce = $xpath->query( './/input[@name="_wpnonce"]', $form )->item( 0 )->getAttribute( 'value' );
$staff_token = $xpath->query( './/input[@name="sc21_snapshot"]', $form )->item( 0 )->getAttribute( 'value' );
$staff_post = array( 'action' => 'sc21_save_staff', '_wpnonce' => $staff_nonce, 'sc21_snapshot' => $staff_token, 'staff_id' => '', 'full_name' => 'Synthetic Staff', 'category' => 'classroom', 'specialty' => 'Teacher', 'classroom' => '', 'official_email' => 'staff@example.test', 'alternative_email' => '', 'active' => '1' );
list( , $headers ) = request_sc002( '/wp-admin/admin-post.php', $staff_post );
verify_sc002_http( false !== strpos( $headers, 'staff_added' ), 'staff creation form saved' );
list( , $headers ) = request_sc002( '/wp-admin/admin-post.php', $staff_post );
verify_sc002_http( false !== strpos( $headers, 'persistence_conflict' ), 'stale staff creation form rejected' );
verify_sc002_http( 1 === count( sc21_option_snapshot()['options']['staff'] ), 'stale staff submission did not duplicate record' );

list( , , $staff_page ) = request_sc002( '/wp-admin/admin.php?page=sc21-school-communication&tab=staff' );
$dom = new DOMDocument(); @$dom->loadHTML( $staff_page ); $xpath = new DOMXPath( $dom );
$bulk_form = $xpath->query( '//form[@id="sc21-bulk-deactivate-form"]' )->item( 0 );
$bulk_nonce = $xpath->query( './/input[@name="_wpnonce"]', $bulk_form )->item( 0 )->getAttribute( 'value' );
$bulk_token = $xpath->query( './/input[@name="sc21_snapshot"]', $bulk_form )->item( 0 )->getAttribute( 'value' );
$staff_id = sc21_option_snapshot()['options']['staff'][0]['id'];
$bulk = array( 'action' => 'sc21_bulk_deactivate_staff', '_wpnonce' => $bulk_nonce, 'sc21_snapshot' => $bulk_token, 'staff_ids[0]' => $staff_id );
list( , $headers ) = request_sc002( '/wp-admin/admin-post.php', $bulk );
verify_sc002_http( false !== strpos( $headers, 'staff_bulk_deactivated' ), 'bulk staff deactivation saved' );
list( , $headers ) = request_sc002( '/wp-admin/admin-post.php', $bulk );
verify_sc002_http( false !== strpos( $headers, 'persistence_conflict' ), 'stale bulk no-change request rejected' );

// Render both forms before either independent request reaches the write boundary.
list( , , $settings_page ) = request_sc002( '/wp-admin/admin.php?page=sc21-school-communication&tab=settings' );
$dom = new DOMDocument(); @$dom->loadHTML( $settings_page ); $xpath = new DOMXPath( $dom );
$settings_nonce = $xpath->query( '//form[@id="sc21-general-settings-form"]//input[@name="_wpnonce"]' )->item( 0 )->getAttribute( 'value' );
$settings_token = $xpath->query( '//form[@id="sc21-general-settings-form"]//input[@name="sc21_snapshot"]' )->item( 0 )->getAttribute( 'value' );
list( , , $staff_page ) = request_sc002( '/wp-admin/admin.php?page=sc21-school-communication&tab=staff&sc21_action=add' );
$dom = new DOMDocument(); @$dom->loadHTML( $staff_page ); $xpath = new DOMXPath( $dom );
$form = $xpath->query( '//form[@id="sc21-staff-save-new"]' )->item( 0 );
$staff_nonce = $xpath->query( './/input[@name="_wpnonce"]', $form )->item( 0 )->getAttribute( 'value' );
$staff_token = $xpath->query( './/input[@name="sc21_snapshot"]', $form )->item( 0 )->getAttribute( 'value' );
$before_race = sc21_option_snapshot()['options'];
$posts = array(
	'a' => array( 'action' => 'sc21_save_general', '_wpnonce' => $settings_nonce, 'sc21_snapshot' => $settings_token, 'school_name' => 'Concurrent School', 'admin_email' => 'admin@example.test', 'principal_name' => 'Synthetic' ),
	'b' => array( 'action' => 'sc21_save_staff', '_wpnonce' => $staff_nonce, 'sc21_snapshot' => $staff_token, 'staff_id' => '', 'full_name' => 'Concurrent Staff', 'category' => 'classroom', 'specialty' => 'Teacher', 'classroom' => '', 'official_email' => 'staff2@example.test', 'alternative_email' => '', 'active' => '1' ),
);
$barrier = strtolower( bin2hex( random_bytes( 6 ) ) );
$multi = curl_multi_init(); $handles = array();
foreach ( $posts as $id => $fields ) {
	$handle = curl_init( 'http://localhost/wp-admin/admin-post.php' );
	curl_setopt_array( $handle, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => array( 'X-SC002-Barrier: ' . $barrier . ':' . $id ), CURLOPT_POSTFIELDS => $fields ) );
	curl_multi_add_handle( $multi, $handle ); $handles[] = $handle;
}
do { $result = curl_multi_exec( $multi, $running ); if ( $running ) { curl_multi_select( $multi, 1 ); } } while ( $running && CURLM_OK === $result );
$replies = array();
foreach ( $handles as $handle ) {
	$replies[] = curl_multi_getcontent( $handle );
	verify_sc002_http( 302 === curl_getinfo( $handle, CURLINFO_HTTP_CODE ), 'parallel admin request completed' );
	curl_multi_remove_handle( $multi, $handle ); curl_close( $handle );
}
curl_multi_close( $multi );
verify_sc002_http( 1 === count( array_filter( $replies, static function ( $reply ) { return false !== strpos( $reply, 'persistence_conflict' ); } ) ), 'parallel settings/staff forms produce one conflict' );
verify_sc002_http( file_exists( '/tmp/sc002-http-' . $barrier . '-a' ) && file_exists( '/tmp/sc002-http-' . $barrier . '-b' ), 'both admin requests reached the write barrier' );
$settings_won = false !== strpos( $replies[0], 'general_saved' );
$staff_won = false !== strpos( $replies[1], 'staff_added' );
verify_sc002_http( $settings_won !== $staff_won, 'exactly one admin mutation reported success' );
$after_race = sc21_option_snapshot()['options'];
if ( $staff_won ) {
	$added = array_pop( $after_race['staff'] );
	verify_sc002_http( 'Concurrent Staff' === ( $added['full_name'] ?? '' ) && 'staff2@example.test' === ( $added['official_email'] ?? '' ), 'winning staff record persisted once' );
}
if ( $settings_won ) { $before_race['school_name'] = 'Concurrent School'; }
verify_sc002_http( $before_race === $after_race, 'admin race persisted only the winner and preserved unrelated data' );
unlink( '/tmp/sc002-http-' . $barrier . '-a' ); unlink( '/tmp/sc002-http-' . $barrier . '-b' );

list( $status, , $page ) = request_sc002( '/wp-admin/admin.php?page=sc21-school-communication&tab=staff' );
verify_sc002_http( 200 === $status && preg_match( '/window\.sc21ExcelPreview = (\{[^;]+\});/', $page, $match ) === 1, 'import request nonces rendered' );
$config = json_decode( $match[1], true );
verify_sc002_http( sc21_excel_load_dependencies(), 'Excel dependencies available' );
$book = sc21_create_staff_template_workbook();
$sheet = $book->getSheetByName( 'Προσωπικό' );
$sheet->setCellValue( 'A5', 'Synthetic Import' );
$sheet->setCellValue( 'B5', 'Υπεύθυνοι τμημάτων' );
$sheet->setCellValue( 'C5', 'Teacher' );
$sheet->setCellValue( 'E5', 'synthetic@example.test' );
$sheet->setCellValue( 'G5', 'Διαθέσιμος' );
$file = tempnam( sys_get_temp_dir(), 'sc002-xlsx-' ) . '.xlsx';
( new \PhpOffice\PhpSpreadsheet\Writer\Xlsx( $book ) )->save( $file );
$upload = static function () use ( $file ) { return new CURLFile( $file, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'synthetic.xlsx' ); };
list( $status, , $body ) = request_sc002( '/wp-admin/admin-ajax.php', array( 'action' => 'sc21_validate_staff_upload', '_ajax_nonce' => $config['nonce'], 'sc21_staff_workbook' => $upload() ), array( 'X-SC002-DB-Failure: 1' ) );
$error = json_decode( $body, true );
verify_sc002_http( 500 === $status && 'persistence' === ( $error['data']['code'] ?? '' ) && sc21_excel_upload_error_message( 'persistence' ) === ( $error['data']['message'] ?? '' ), 'preview database failure returns localized HTTP 500' );
verify_sc002_http( false === strpos( $body, 'sc002_synthetic_missing_table' ) && false === strpos( $body, 'SELECT ' ), 'preview error hides database details' );
$bad_file = tempnam( sys_get_temp_dir(), 'sc002-invalid-' ); file_put_contents( $bad_file, 'not a workbook' );
list( $status, , $body ) = request_sc002( '/wp-admin/admin-ajax.php', array( 'action' => 'sc21_validate_staff_upload', '_ajax_nonce' => $config['nonce'], 'sc21_staff_workbook' => new CURLFile( $bad_file, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'invalid.xlsx' ) ) );
$error = json_decode( $body, true );
verify_sc002_http( 422 === $status && 'persistence' !== ( $error['data']['code'] ?? '' ), 'invalid workbook still returns validation error' );
unlink( $bad_file );
list( $status, , $body ) = request_sc002( '/wp-admin/admin-ajax.php', array( 'action' => 'sc21_validate_staff_upload', '_ajax_nonce' => $config['nonce'], 'sc21_staff_workbook' => $upload() ) );
$preview = json_decode( $body, true );
verify_sc002_http( 200 === $status && ! empty( $preview['success'] ) && isset( $preview['data']['plans']['append']['token'] ), 'real Excel preview succeeded' );
$preview_token = $preview['data']['plans']['append']['token'];
$before_import = sc21_option_snapshot();
list( $status, , $body ) = request_sc002( '/wp-admin/admin-ajax.php', array( 'action' => 'sc21_execute_staff_import', '_ajax_nonce' => $config['executeNonce'], 'sc21_import_mode' => 'append', 'sc21_import_token' => $preview_token, 'sc21_replace_confirm' => '0', 'sc21_staff_workbook' => $upload() ), array( 'X-SC002-Veto: 1' ) );
$error = json_decode( $body, true );
verify_sc002_http( 500 === $status && empty( $error['success'] ) && 'persistence' === ( $error['data']['code'] ?? '' ) && ! isset( $error['data']['counts'] ), 'import filter veto returns error without successful counts' );
verify_sc002_http( $before_import['raw'] === sc21_option_snapshot()['raw'], 'import veto preserves exact database value' );
list( $status, , $body ) = request_sc002( '/wp-admin/admin-ajax.php', array( 'action' => 'sc21_execute_staff_import', '_ajax_nonce' => $config['executeNonce'], 'sc21_import_mode' => 'append', 'sc21_import_token' => $preview_token, 'sc21_replace_confirm' => '0', 'sc21_staff_workbook' => $upload() ), array( 'X-SC002-Staff-Transform: 1' ) );
$error = json_decode( $body, true );
verify_sc002_http( 500 === $status && 'persistence' === ( $error['data']['code'] ?? '' ) && ! isset( $error['data']['counts'] ), 'filter altering planned import returns error without false counts' );
verify_sc002_http( $before_import['raw'] === sc21_option_snapshot()['raw'], 'altered import plan is not persisted' );
$barrier = strtolower( bin2hex( random_bytes( 6 ) ) );
$multi = curl_multi_init(); $handles = array();
foreach ( array( 'a', 'b' ) as $id ) {
	$handle = curl_init( 'http://localhost/wp-admin/admin-ajax.php' );
	curl_setopt_array( $handle, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => array( 'X-SC002-Barrier: ' . $barrier . ':' . $id ), CURLOPT_POSTFIELDS => array( 'action' => 'sc21_execute_staff_import', '_ajax_nonce' => $config['executeNonce'], 'sc21_import_mode' => 'append', 'sc21_import_token' => $preview_token, 'sc21_replace_confirm' => '0', 'sc21_staff_workbook' => $upload() ) ) );
	curl_multi_add_handle( $multi, $handle ); $handles[] = $handle;
}
do { $result = curl_multi_exec( $multi, $running ); if ( $running ) { curl_multi_select( $multi, 1 ); } } while ( $running && CURLM_OK === $result );
$statuses = array(); $answers = array();
foreach ( $handles as $handle ) {
	$body = curl_multi_getcontent( $handle );
	$statuses[] = curl_getinfo( $handle, CURLINFO_HTTP_CODE );
	$answers[] = json_decode( $body, true );
	verify_sc002_http( '' === curl_error( $handle ) && is_array( json_decode( $body, true ) ), 'parallel import request completed' );
	curl_multi_remove_handle( $multi, $handle ); curl_close( $handle );
}
curl_multi_close( $multi ); sort( $statuses );
verify_sc002_http( array( 200, 409 ) === $statuses, 'parallel imports produce one success and one conflict' );
verify_sc002_http( file_exists( '/tmp/sc002-http-' . $barrier . '-a' ) && file_exists( '/tmp/sc002-http-' . $barrier . '-b' ), 'both imports reached the database-write barrier' );
$successes = array_filter( $answers, static function ( $answer ) { return ! empty( $answer['success'] ) && 1 === ( $answer['data']['counts']['new'] ?? null ); } );
$conflicts = array_filter( $answers, static function ( $answer ) { return empty( $answer['success'] ) && 'stale_preview' === ( $answer['data']['code'] ?? '' ) && ! isset( $answer['data']['counts'] ); } );
verify_sc002_http( 1 === count( $successes ) && 1 === count( $conflicts ), 'one import reports its counts and one reports conflict' );
$after_import = sc21_option_snapshot()['options'];
$imported = array_pop( $after_import['staff'] );
verify_sc002_http( 'Synthetic Import' === ( $imported['full_name'] ?? '' ) && 'synthetic@example.test' === ( $imported['official_email'] ?? '' ), 'winning imported record persisted' );
verify_sc002_http( $before_import['options'] === $after_import, 'losing import added no duplicate and unrelated data stayed unchanged' );
unlink( '/tmp/sc002-http-' . $barrier . '-a' ); unlink( '/tmp/sc002-http-' . $barrier . '-b' );

// Exercise the remaining staff mutation handlers using their rendered tokens.
$staff_id = sc21_option_snapshot()['options']['staff'][0]['id'];
list( , , $edit_page ) = request_sc002( '/wp-admin/admin.php?page=sc21-school-communication&tab=staff&sc21_action=edit&staff_id=' . rawurlencode( $staff_id ) );
$dom = new DOMDocument(); @$dom->loadHTML( $edit_page ); $xpath = new DOMXPath( $dom );
$form = $xpath->query( '//form[@id="sc21-staff-save-' . $staff_id . '"]' )->item( 0 );
verify_sc002_http( null !== $form, 'staff edit form rendered' );
$edit = array( 'action' => 'sc21_save_staff', '_wpnonce' => $xpath->query( './/input[@name="_wpnonce"]', $form )->item( 0 )->getAttribute( 'value' ), 'sc21_snapshot' => $xpath->query( './/input[@name="sc21_snapshot"]', $form )->item( 0 )->getAttribute( 'value' ), 'staff_id' => $staff_id, 'full_name' => 'Synthetic Edited', 'category' => 'classroom', 'specialty' => 'Teacher', 'classroom' => '', 'official_email' => 'staff@example.test', 'alternative_email' => '', 'active' => '1' );
list( , $headers ) = request_sc002( '/wp-admin/admin-post.php', $edit );
verify_sc002_http( false !== strpos( $headers, 'staff_updated' ), 'staff edit saved' );
list( , $headers ) = request_sc002( '/wp-admin/admin-post.php', $edit );
verify_sc002_http( false !== strpos( $headers, 'persistence_conflict' ), 'stale staff edit rejected' );

list( , , $staff_page ) = request_sc002( '/wp-admin/admin.php?page=sc21-school-communication&tab=staff' );
$dom = new DOMDocument(); @$dom->loadHTML( $staff_page ); $xpath = new DOMXPath( $dom );
$form = $xpath->query( '//form[input[@name="action" and @value="sc21_toggle_staff"] and input[@name="staff_id" and @value="' . $staff_id . '"]]' )->item( 0 );
verify_sc002_http( null !== $form, 'staff quick toggle rendered' );
$toggle = array( 'action' => 'sc21_toggle_staff', '_wpnonce' => $xpath->query( './/input[@name="_wpnonce"]', $form )->item( 0 )->getAttribute( 'value' ), 'sc21_snapshot' => $xpath->query( './/input[@name="sc21_snapshot"]', $form )->item( 0 )->getAttribute( 'value' ), 'staff_id' => $staff_id, 'active' => '0' );
list( , $headers ) = request_sc002( '/wp-admin/admin-post.php', $toggle );
verify_sc002_http( false !== strpos( $headers, 'staff_unavailable' ), 'staff quick toggle saved' );

list( , , $edit_page ) = request_sc002( '/wp-admin/admin.php?page=sc21-school-communication&tab=staff&sc21_action=edit&staff_id=' . rawurlencode( $staff_id ) );
$dom = new DOMDocument(); @$dom->loadHTML( $edit_page ); $xpath = new DOMXPath( $dom );
$form = $xpath->query( '//form[input[@name="action" and @value="sc21_delete_staff"]]' )->item( 0 );
$delete = array( 'action' => 'sc21_delete_staff', '_wpnonce' => $xpath->query( './/input[@name="_wpnonce"]', $form )->item( 0 )->getAttribute( 'value' ), 'sc21_snapshot' => $xpath->query( './/input[@name="sc21_snapshot"]', $form )->item( 0 )->getAttribute( 'value' ), 'staff_id' => $staff_id );
list( , $headers ) = request_sc002( '/wp-admin/admin-post.php', $delete );
verify_sc002_http( false !== strpos( $headers, 'staff_deleted' ), 'staff deletion saved' );

verify_sc002_http( wp_mail( 'capture@example.test', 'SC002 synthetic', 'Synthetic captured message' ), 'synthetic mail sent to local Mailpit' );
$mail_curl = curl_init( 'http://mailpit:8025/api/v1/messages' );
curl_setopt( $mail_curl, CURLOPT_RETURNTRANSFER, true );
$mail_response = curl_exec( $mail_curl );
curl_close( $mail_curl );
$messages = json_decode( $mail_response, true );
verify_sc002_http( is_array( $messages ) && ! empty( $messages['messages'] ), 'Mailpit captured synthetic mail' );
unlink( $jar ); unlink( $file );
echo "SC-002 HTTP checks passed.\n";
