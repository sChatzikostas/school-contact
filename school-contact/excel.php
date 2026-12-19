<?php

defined( 'ABSPATH' ) || exit;

const SC21_EXCEL_UPLOAD_MAX_BYTES          = 2097152;
const SC21_EXCEL_UPLOAD_MAX_ROWS           = 500;
const SC21_EXCEL_UPLOAD_MAX_ARCHIVE_ENTRIES = 100;
const SC21_EXCEL_UPLOAD_MAX_UNCOMPRESSED_BYTES = 16777216;
const SC21_EXCEL_UPLOAD_MAX_XML_PART_BYTES = 4194304;

/**
 * Returns an administrator-safe, actionable message for an upload failure.
 */
function sc21_excel_upload_error_message( string $error ): string {
	$errors = array(
		'missing_file'         => __( 'Επιλέξτε ένα αρχείο Excel για έλεγχο.', 'school-contact' ),
		'upload_error'         => __( 'Η μεταφόρτωση του αρχείου δεν ολοκληρώθηκε. Ελέγξτε το μέγεθος του αρχείου και δοκιμάστε ξανά.', 'school-contact' ),
		'upload_size'          => __( 'Το αρχείο Excel υπερβαίνει το μέγιστο επιτρεπόμενο μέγεθος των 2 MiB.', 'school-contact' ),
		'invalid_upload'       => __( 'Επιλέξτε ένα έγκυρο αρχείο XLSX που μεταφορτώθηκε από αυτή τη φόρμα.', 'school-contact' ),
		'invalid_package'      => __( 'Το αρχείο δεν είναι έγκυρο βιβλίο εργασίας XLSX. Χρησιμοποιήστε το πρότυπο ή μια εξαγωγή SchoolContact.', 'school-contact' ),
		'unsafe_package'       => __( 'Το αρχείο Excel περιέχει μη ασφαλή ή υπερβολικά δεδομένα και δεν μπορεί να ελεγχθεί.', 'school-contact' ),
		'worksheet_dimensions' => __( 'Το φύλλο Προσωπικό υπερβαίνει το όριο των 500 γραμμών δεδομένων.', 'school-contact' ),
		'row_limit'            => __( 'Το αρχείο Excel περιέχει περισσότερες από 500 συμπληρωμένες εγγραφές προσωπικού.', 'school-contact' ),
		'formula_cell'         => __( 'Το αρχείο Excel περιέχει τύπο σε πεδίο προσωπικού. Χρησιμοποιήστε μόνο τιμές κειμένου.', 'school-contact' ),
		'unsupported_schema'   => __( 'Το αρχείο δεν ακολουθεί το εγκεκριμένο πρότυπο προσωπικού SchoolContact.', 'school-contact' ),
		'unreadable_workbook'  => __( 'Το αρχείο Excel δεν ήταν δυνατό να αναγνωστεί με ασφάλεια.', 'school-contact' ),
		'persistence'          => __( 'Δεν ήταν δυνατή η ανάγνωση των δεδομένων. Δοκιμάστε ξανά.', 'school-contact' ),
		'runtime'              => __( 'Η λειτουργία Excel δεν είναι διαθέσιμη στο περιβάλλον του διακομιστή.', 'school-contact' ),
	);

	return $errors[ $error ] ?? __( 'Ο έλεγχος του αρχείου Excel δεν ολοκληρώθηκε.', 'school-contact' );
}

/**
 * Returns a localized explanation when the optional Excel runtime cannot run.
 */
function sc21_excel_dependency_error(): string {
	if ( PHP_VERSION_ID < 80200 ) {
		return __( 'Η λειτουργία Excel απαιτεί PHP 8.2 ή νεότερη έκδοση.', 'school-contact' );
	}

	foreach ( array( 'ctype', 'dom', 'fileinfo', 'filter', 'gd', 'iconv', 'libxml', 'mbstring', 'simplexml', 'xml', 'xmlreader', 'xmlwriter', 'zip', 'zlib' ) as $extension ) {
		if ( ! extension_loaded( $extension ) ) {
			return __( 'Η λειτουργία Excel δεν είναι διαθέσιμη επειδή λείπει απαραίτητη επέκταση PHP. Επικοινωνήστε με τον διαχειριστή του συστήματος.', 'school-contact' );
		}
	}

	if ( ! is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
		return __( 'Η λειτουργία Excel δεν είναι διαθέσιμη επειδή λείπουν τα απαραίτητα αρχεία της προσθήκης.', 'school-contact' );
	}

	return '';
}

function sc21_excel_is_available(): bool {
	return '' === sc21_excel_dependency_error();
}

/**
 * Loads Composer only for an Excel operation, after validating its PHP runtime.
 */
function sc21_excel_load_dependencies(): bool {
	static $loaded = false;

	if ( $loaded ) {
		return true;
	}

	if ( ! sc21_excel_is_available() ) {
		return false;
	}

	require_once __DIR__ . '/vendor/autoload.php';
	$loaded = class_exists( 'PhpOffice\\PhpSpreadsheet\\Spreadsheet' );

	return $loaded;
}

/**
 * Returns a bounded, safe upload descriptor or a localized WP_Error code.
 *
 * @return array{name: string, tmp_name: string, size: int}|WP_Error
 */
function sc21_excel_uploaded_file() {
	if ( ! isset( $_FILES['sc21_staff_workbook'] ) || ! is_array( $_FILES['sc21_staff_workbook'] ) ) {
		return new WP_Error( 'missing_file' );
	}

	$file = $_FILES['sc21_staff_workbook'];
	if ( ! isset( $file['error'], $file['name'], $file['tmp_name'], $file['size'] ) || ! is_int( $file['error'] ) || ! is_string( $file['name'] ) || ! is_string( $file['tmp_name'] ) || ! is_int( $file['size'] ) ) {
		return new WP_Error( 'invalid_upload' );
	}
	if ( UPLOAD_ERR_OK !== $file['error'] ) {
		return new WP_Error( 'upload_error' );
	}
	if ( $file['size'] < 1 || $file['size'] > SC21_EXCEL_UPLOAD_MAX_BYTES ) {
		return new WP_Error( 'upload_size' );
	}
	if ( 'xlsx' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return new WP_Error( 'invalid_upload' );
	}

	$finfo = function_exists( 'finfo_open' ) ? finfo_open( FILEINFO_MIME_TYPE ) : false;
	$mime  = false !== $finfo ? finfo_file( $finfo, $file['tmp_name'] ) : false;
	if ( false !== $finfo ) {
		finfo_close( $finfo );
	}
	if ( is_string( $mime ) && ! in_array( $mime, array( 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream' ), true ) ) {
		return new WP_Error( 'invalid_upload' );
	}

	return array( 'name' => $file['name'], 'tmp_name' => $file['tmp_name'], 'size' => $file['size'] );
}

function sc21_excel_column_number( string $column ): int {
	$number = 0;
	foreach ( str_split( $column ) as $letter ) {
		$number = ( $number * 26 ) + ( ord( $letter ) - 64 );
	}
	return $number;
}

/**
 * Inspects package structure before PhpSpreadsheet parses any workbook XML.
 *
 * @return string Empty when safe; otherwise a localized-error code.
 */
function sc21_excel_preflight_xlsx( string $path ): string {
	$archive = new \ZipArchive();
	if ( true !== $archive->open( $path, \ZipArchive::RDONLY ) ) {
		return 'invalid_package';
	}

	try {
		if ( $archive->numFiles < 3 || $archive->numFiles > SC21_EXCEL_UPLOAD_MAX_ARCHIVE_ENTRIES || false === $archive->locateName( '[Content_Types].xml' ) || false === $archive->locateName( 'xl/workbook.xml' ) ) {
			return 'invalid_package';
		}

		$total_size = 0;
		for ( $index = 0; $index < $archive->numFiles; $index++ ) {
			$stat = $archive->statIndex( $index );
			if ( ! is_array( $stat ) || ! isset( $stat['name'], $stat['size'], $stat['comp_size'] ) || ! is_string( $stat['name'] ) ) {
				return 'invalid_package';
			}
			$name = $stat['name'];
			$size = (int) $stat['size'];
			$compressed = (int) $stat['comp_size'];
			if ( '' === $name || str_starts_with( $name, '/' ) || str_contains( $name, '\\' ) || preg_match( '#(?:^|/)\.\.(?:/|$)#', $name ) || $size < 0 || $size > SC21_EXCEL_UPLOAD_MAX_XML_PART_BYTES ) {
				return 'unsafe_package';
			}
			$total_size += $size;
			if ( $total_size > SC21_EXCEL_UPLOAD_MAX_UNCOMPRESSED_BYTES || ( $size > 0 && ( 0 === $compressed || $size > ( $compressed * 100 ) ) ) ) {
				return 'unsafe_package';
			}
			if ( str_ends_with( strtolower( $name ), 'vbaproject.bin' ) || str_contains( strtolower( $name ), 'externallinks/' ) ) {
				return 'unsafe_package';
			}
			if ( str_ends_with( strtolower( $name ), '.xml' ) || str_ends_with( strtolower( $name ), '.rels' ) ) {
				$xml = $archive->getFromIndex( $index );
				if ( ! is_string( $xml ) || preg_match( '/<!DOCTYPE|<!ENTITY|<\?xml-stylesheet|TargetMode\s*=\s*["\']External["\']/i', $xml ) ) {
					return 'unsafe_package';
				}
				if ( str_starts_with( $name, 'xl/worksheets/' ) && preg_match( '/<dimension[^>]*\bref="([A-Z]+\d+(?::[A-Z]+\d+)?)"/i', $xml, $matches ) ) {
					$end = substr( $matches[1], strrpos( $matches[1], ':' ) + 1 );
					if ( ! preg_match( '/^([A-Z]+)(\d+)$/i', $end, $dimension ) || (int) $dimension[2] > ( SC21_EXCEL_UPLOAD_MAX_ROWS + 4 ) || sc21_excel_column_number( strtoupper( $dimension[1] ) ) > 16 ) {
						return 'worksheet_dimensions';
					}
				}
			}
		}

		$content_types = $archive->getFromName( '[Content_Types].xml' );
		if ( ! is_string( $content_types ) || ! str_contains( $content_types, 'spreadsheetml.sheet.main+xml' ) || str_contains( $content_types, 'macroEnabled' ) ) {
			return 'invalid_package';
		}
	} finally {
		$archive->close();
	}

	return '';
}

function sc21_excel_cell_text( \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, string $coordinate ): string {
	$value = $sheet->getCell( $coordinate )->getValue();
	return is_scalar( $value ) ? (string) $value : '';
}

/**
 * Reads the approved SchoolContact workbook schema without making any changes.
 *
 * @return array{records: array<int, array<string, string|int>>, origin: string}|WP_Error
 */
function sc21_inspect_staff_workbook( string $path ) {
	$preflight_error = sc21_excel_preflight_xlsx( $path );
	if ( '' !== $preflight_error ) {
		return new WP_Error( $preflight_error );
	}

	$spreadsheet = null;
	try {
		$reader = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();
		$reader->setReadDataOnly( true );
		$reader->setReadEmptyCells( false );
		$reader->setIncludeCharts( false );
		$reader->setLoadSheetsOnly( array( 'Προσωπικό', 'Λίστες' ) );
		$spreadsheet = $reader->load( $path );
		$staff = $spreadsheet->getSheetByName( 'Προσωπικό' );
		$lists = $spreadsheet->getSheetByName( 'Λίστες' );
		if ( ! $staff || ! $lists ) {
			return new WP_Error( 'unsupported_schema' );
		}

		$expected_headers = array( 'Ονοματεπώνυμο *', 'Κατηγορία *', 'Ειδικότητα *', 'Τμήμα', 'Υπηρεσιακό email', 'Εναλλακτικό email', 'Διαθεσιμότητα' );
		foreach ( $expected_headers as $offset => $header ) {
			if ( $header !== sc21_excel_cell_text( $staff, \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $offset + 1 ) . '4' ) ) {
				return new WP_Error( 'unsupported_schema' );
			}
		}
		$uuid_header = sc21_excel_cell_text( $staff, 'H4' );
		if ( '' !== $uuid_header && '_sc21_uuid' !== $uuid_header ) {
			return new WP_Error( 'unsupported_schema' );
		}
		if ( 'SC21_TEMPLATE_VERSION' !== sc21_excel_cell_text( $lists, 'D1' ) || '1' !== sc21_excel_cell_text( $lists, 'E1' ) ) {
			return new WP_Error( 'unsupported_schema' );
		}

		$origin_label = sc21_excel_cell_text( $lists, 'D2' );
		$origin = 'SC21_WORKBOOK_ORIGIN' === $origin_label ? sc21_excel_cell_text( $lists, 'E2' ) : '';
		if ( '' !== $origin_label && 'SC21_WORKBOOK_ORIGIN' !== $origin_label ) {
			return new WP_Error( 'unsupported_schema' );
		}
		if ( $staff->getHighestRow() > ( SC21_EXCEL_UPLOAD_MAX_ROWS + 4 ) ) {
			return new WP_Error( 'worksheet_dimensions' );
		}

		$records = array();
		$columns = array( 'full_name', 'category', 'specialty', 'classroom', 'official_email', 'alternative_email', 'availability', 'uuid' );
		for ( $row = 5; $row <= $staff->getHighestDataRow(); $row++ ) {
			$record = array( 'source_row' => $row );
			$blank = true;
			foreach ( $columns as $offset => $field ) {
				$coordinate = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $offset + 1 ) . $row;
				$cell = $staff->getCell( $coordinate );
				if ( \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_FORMULA === $cell->getDataType() ) {
					return new WP_Error( 'formula_cell' );
				}
				$value = $cell->getValue();
				$record[ $field ] = is_scalar( $value ) ? (string) $value : '';
				if ( '' !== trim( $record[ $field ] ) ) {
					$blank = false;
				}
			}
			if ( $blank ) {
				continue;
			}
			$records[] = $record;
			if ( count( $records ) > SC21_EXCEL_UPLOAD_MAX_ROWS ) {
				return new WP_Error( 'row_limit' );
			}
		}
	} catch ( \Throwable $error ) {
		return new WP_Error( 'unreadable_workbook' );
	} finally {
		if ( $spreadsheet instanceof \PhpOffice\PhpSpreadsheet\Spreadsheet ) {
			$spreadsheet->disconnectWorksheets();
		}
	}

	return array( 'records' => $records, 'origin' => $origin );
}

/**
 * Validates workbook rows using the existing staff-editor business rules.
 *
 * @param array<int, array<string, string|int>> $records
 * @return array{total: int, valid: int, invalid: int, errors: int, records: array<int, array<string, mixed>>}
 */
function sc21_validate_staff_import_records( array $records ): array {
	$categories = array_flip( sc21_categories() );
	$available  = __( 'Διαθέσιμος', 'school-contact' );
	$unavailable = __( 'Μη διαθέσιμος', 'school-contact' );
	$seen_uuids = array();
	$preview    = array();
	$valid      = 0;
	$errors     = 0;

	foreach ( $records as $record ) {
		$row_errors = array();
		$add_error  = static function ( string $field, string $message ) use ( &$row_errors, &$errors ): void {
			$row_errors[] = array( 'field' => $field, 'message' => $message );
			$errors++;
		};
		$values = array();
		foreach ( array( 'full_name', 'category', 'specialty', 'classroom', 'official_email', 'alternative_email', 'availability', 'uuid' ) as $field ) {
			$values[ $field ] = isset( $record[ $field ] ) && is_string( $record[ $field ] ) ? $record[ $field ] : '';
		}

		$name      = trim( sanitize_text_field( $values['full_name'] ) );
		$specialty = trim( sanitize_text_field( $values['specialty'] ) );
		$classroom = trim( sanitize_text_field( $values['classroom'] ) );
		$official  = trim( $values['official_email'] );
		$alternate = trim( $values['alternative_email'] );

		if ( '' === $name ) {
			$add_error( __( 'Ονοματεπώνυμο', 'school-contact' ), __( 'Συμπληρώστε το ονοματεπώνυμο.', 'school-contact' ) );
		} elseif ( sc21_text_length( $name ) > 120 ) {
			$add_error( __( 'Ονοματεπώνυμο', 'school-contact' ), __( 'Το ονοματεπώνυμο μπορεί να έχει έως 120 χαρακτήρες.', 'school-contact' ) );
		}
		if ( ! array_key_exists( $values['category'], $categories ) ) {
			$add_error( __( 'Κατηγορία', 'school-contact' ), __( 'Επιλέξτε μία από τις υποστηριζόμενες κατηγορίες SchoolContact.', 'school-contact' ) );
		}
		if ( '' === $specialty ) {
			$add_error( __( 'Ειδικότητα', 'school-contact' ), __( 'Συμπληρώστε την ειδικότητα.', 'school-contact' ) );
		} elseif ( sc21_text_length( $specialty ) > 120 ) {
			$add_error( __( 'Ειδικότητα', 'school-contact' ), __( 'Η ειδικότητα μπορεί να έχει έως 120 χαρακτήρες.', 'school-contact' ) );
		}
		if ( sc21_text_length( $classroom ) > 80 ) {
			$add_error( __( 'Τμήμα', 'school-contact' ), __( 'Το τμήμα μπορεί να έχει έως 80 χαρακτήρες.', 'school-contact' ) );
		}
		if ( '' !== $official && ! is_email( $official ) ) {
			$add_error( __( 'Υπηρεσιακό email', 'school-contact' ), __( 'Εισαγάγετε μια έγκυρη διεύθυνση email ή αφήστε το πεδίο κενό.', 'school-contact' ) );
		}
		if ( '' !== $alternate && ! is_email( $alternate ) ) {
			$add_error( __( 'Εναλλακτικό email', 'school-contact' ), __( 'Εισαγάγετε μια έγκυρη διεύθυνση email ή αφήστε το πεδίο κενό.', 'school-contact' ) );
		}
		if ( $available !== $values['availability'] && $unavailable !== $values['availability'] ) {
			$add_error( __( 'Διαθεσιμότητα', 'school-contact' ), __( 'Επιλέξτε Διαθέσιμος ή Μη διαθέσιμος.', 'school-contact' ) );
		}

		if ( '' !== $values['uuid'] ) {
			if ( ! preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $values['uuid'] ) ) {
				$add_error( __( 'Αναγνωριστικό εγγραφής', 'school-contact' ), __( 'Το κρυφό αναγνωριστικό εγγραφής δεν έχει έγκυρη μορφή UUID.', 'school-contact' ) );
			} elseif ( isset( $seen_uuids[ strtolower( $values['uuid'] ) ] ) ) {
				$add_error( __( 'Αναγνωριστικό εγγραφής', 'school-contact' ), __( 'Το ίδιο αναγνωριστικό εγγραφής εμφανίζεται περισσότερες από μία φορές στο αρχείο.', 'school-contact' ) );
			} else {
				$seen_uuids[ strtolower( $values['uuid'] ) ] = true;
			}
		}

		if ( $available === $values['availability'] && empty( sc21_staff_addresses( array( 'official_email' => $official, 'alternative_email' => $alternate ) ) ) ) {
			$add_error( __( 'Email παραληπτών', 'school-contact' ), __( 'Ένα διαθέσιμο μέλος προσωπικού χρειάζεται τουλάχιστον μία έγκυρη διεύθυνση email.', 'school-contact' ) );
		}

		$is_valid = empty( $row_errors );
		if ( $is_valid ) {
			$valid++;
		}
		$preview[] = array(
			'source_row'        => isset( $record['source_row'] ) ? (int) $record['source_row'] : 0,
			'full_name'         => $values['full_name'],
			'category'          => $values['category'],
			'specialty'         => $values['specialty'],
			'classroom'         => $values['classroom'],
			'official_email'    => $values['official_email'],
			'alternative_email' => $values['alternative_email'],
			'availability'      => $values['availability'],
			'valid'             => $is_valid,
			'errors'            => $row_errors,
		);
	}

	return array(
		'total'   => count( $preview ),
		'valid'   => $valid,
		'invalid' => count( $preview ) - $valid,
		'errors'  => $errors,
		'records' => $preview,
	);
}

/**
 * Produces a stable fingerprint for the authoritative staff registry. It is an
 * optimistic stale-preview guard, not a compare-and-swap lock.
 */
function sc21_staff_registry_fingerprint( array $staff ): string {
	return hash( 'sha256', wp_json_encode( array_values( $staff ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ?: '' );
}

function sc21_staff_import_origin_matches( string $origin ): bool {
	return '' !== $origin && hash_equals( sc21_staff_export_origin_marker(), $origin );
}

/**
 * Adds identity-only errors to an otherwise validated workbook preview.
 *
 * @param array<int, array<string, string|int>> $source_records
 * @param array<string, mixed> $validation
 * @param array<int, array<string, mixed>> $staff
 * @return array<string, mixed>
 */
function sc21_validate_staff_import_identity( array $source_records, array $validation, string $origin, array $staff ): array {
	$known = array();
	foreach ( $staff as $saved ) {
		if ( is_array( $saved ) && isset( $saved['id'] ) && is_string( $saved['id'] ) ) {
			$known[ strtolower( $saved['id'] ) ] = true;
		}
	}
	$has_uuid = false;
	foreach ( $source_records as $source ) {
		if ( ! empty( $source['uuid'] ) ) {
			$has_uuid = true;
			break;
		}
	}

	foreach ( $validation['records'] as $index => &$record ) {
		$uuid = isset( $source_records[ $index ]['uuid'] ) && is_string( $source_records[ $index ]['uuid'] ) ? trim( $source_records[ $index ]['uuid'] ) : '';
		$record['_sc21_uuid'] = $uuid;
		if ( '' === $uuid ) {
			continue;
		}
		$message = '';
		if ( ! sc21_staff_import_origin_matches( $origin ) ) {
			$message = __( 'Το αρχείο περιέχει αναγνωριστικά εγγραφών, αλλά δεν προέρχεται από αυτή την εγκατάσταση SchoolContact. Για νέες εγγραφές χρησιμοποιήστε νέο κενό πρότυπο.', 'school-contact' );
		} elseif ( ! isset( $known[ strtolower( $uuid ) ] ) ) {
			$message = __( 'Το κρυφό αναγνωριστικό δεν αντιστοιχεί σε τρέχουσα εγγραφή προσωπικού. Ανανεώστε την εξαγωγή ή χρησιμοποιήστε νέο κενό πρότυπο για νέες εγγραφές.', 'school-contact' );
		}
		if ( '' !== $message ) {
			$record['errors'][] = array( 'field' => __( 'Αναγνωριστικό εγγραφής', 'school-contact' ), 'message' => $message );
			$record['valid'] = false;
		}
	}
	unset( $record );

	$validation['valid'] = 0;
	$validation['errors'] = 0;
	foreach ( $validation['records'] as $record ) {
		if ( ! empty( $record['valid'] ) ) {
			$validation['valid']++;
		}
		$validation['errors'] += count( $record['errors'] ?? array() );
	}
	$validation['invalid'] = $validation['total'] - $validation['valid'];
	$validation['has_uuid'] = $has_uuid;
	return $validation;
}

/** @return array<string, mixed> */
function sc21_staff_from_import_record( array $record, string $id ): array {
	$categories = array_flip( sc21_categories() );
	return array(
		'id'                => $id,
		'full_name'         => trim( sanitize_text_field( (string) $record['full_name'] ) ),
		'specialty'         => trim( sanitize_text_field( (string) $record['specialty'] ) ),
		'category'          => $categories[ (string) $record['category'] ] ?? '',
		'classroom'         => trim( sanitize_text_field( (string) $record['classroom'] ) ),
		'official_email'    => sanitize_email( trim( (string) $record['official_email'] ) ),
		'alternative_email' => sanitize_email( trim( (string) $record['alternative_email'] ) ),
		'active'            => __( 'Διαθέσιμος', 'school-contact' ) === (string) $record['availability'],
	);
}

/**
 * Compares the persisted staff schema deliberately. Values remain strings;
 * this avoids PHP's loose scalar coercion (for example, "00123" !== "123").
 *
 * @return array<string, string|bool>
 */
function sc21_staff_comparable_record( array $record ): array {
	return array(
		'id'                => isset( $record['id'] ) ? (string) $record['id'] : '',
		'full_name'         => isset( $record['full_name'] ) ? (string) $record['full_name'] : '',
		'specialty'         => isset( $record['specialty'] ) ? (string) $record['specialty'] : '',
		'category'          => isset( $record['category'] ) ? (string) $record['category'] : '',
		'classroom'         => isset( $record['classroom'] ) ? (string) $record['classroom'] : '',
		'official_email'    => isset( $record['official_email'] ) ? (string) $record['official_email'] : '',
		'alternative_email' => isset( $record['alternative_email'] ) ? (string) $record['alternative_email'] : '',
		'active'            => ! empty( $record['active'] ),
	);
}

function sc21_staff_records_equal( array $left, array $right ): bool {
	return sc21_staff_comparable_record( $left ) === sc21_staff_comparable_record( $right );
}

function sc21_staff_registries_equal( array $left, array $right ): bool {
	if ( count( $left ) !== count( $right ) ) { return false; }
	foreach ( $left as $index => $record ) {
		if ( ! isset( $right[ $index ] ) || ! is_array( $record ) || ! is_array( $right[ $index ] ) || ! sc21_staff_records_equal( $record, $right[ $index ] ) ) { return false; }
	}
	return true;
}

/**
 * Builds the exact resulting registry and summary for one import mode.
 * Call only after field and identity validation.
 *
 * @return array<string, mixed>|WP_Error
 */
function sc21_plan_staff_import( array $records, array $staff, string $mode ) {
	if ( ! in_array( $mode, array( 'append', 'merge', 'replace' ), true ) ) {
		return new WP_Error( 'invalid_mode' );
	}
	if ( ! $records ) {
		return new WP_Error( 'empty_workbook' );
	}
	$existing = array();
	foreach ( $staff as $record ) {
		if ( is_array( $record ) && isset( $record['id'] ) && is_string( $record['id'] ) ) {
			$existing[ strtolower( $record['id'] ) ] = $record;
		}
	}
	$result = 'replace' === $mode ? array() : array_values( $staff );
	$seen = array();
	$counts = array( 'current' => count( $staff ), 'workbook' => count( $records ), 'new' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'deleted' => 0 );

	foreach ( $records as $record ) {
		$uuid = isset( $record['_sc21_uuid'] ) ? strtolower( (string) $record['_sc21_uuid'] ) : '';
		if ( '' === $uuid ) {
			$new = sc21_staff_from_import_record( $record, wp_generate_uuid4() );
			$result[] = $new;
			$counts['new']++;
			continue;
		}
		if ( ! isset( $existing[ $uuid ] ) ) {
			return new WP_Error( 'identity_conflict' );
		}
		$seen[ $uuid ] = true;
		$current = $existing[ $uuid ];
		$replacement = sc21_staff_from_import_record( $record, (string) $current['id'] );
		$changed = ! sc21_staff_records_equal( $replacement, $current );
		if ( 'append' === $mode ) {
			$counts['skipped']++;
			continue;
		}
		if ( 'merge' === $mode ) {
			foreach ( $result as $key => $saved ) {
				if ( is_array( $saved ) && $uuid === strtolower( (string) ( $saved['id'] ?? '' ) ) ) {
					if ( $changed ) { $result[ $key ] = $replacement; $counts['updated']++; } else { $counts['unchanged']++; }
					break;
				}
			}
			continue;
		}
		$result[] = $replacement;
		if ( $changed ) { $counts['updated']++; } else { $counts['unchanged']++; }
	}
	if ( 'replace' === $mode ) {
		$counts['deleted'] = count( $staff ) - count( $seen );
	}
	$counts['result'] = count( $result );
	return array( 'mode' => $mode, 'counts' => $counts, 'registry' => $result );
}

function sc21_staff_import_preview_token( string $file_hash, string $fingerprint, string $mode ): string {
	$payload = array( 'h' => $file_hash, 'f' => $fingerprint, 'm' => $mode, 'u' => get_current_user_id(), 's' => wp_get_session_token(), 'e' => time() + 600 );
	$encoded = rtrim( strtr( base64_encode( wp_json_encode( $payload ) ?: '' ), '+/', '-_' ), '=' );
	return $encoded . '.' . hash_hmac( 'sha256', $encoded, wp_salt( 'auth' ) );
}

function sc21_verify_staff_import_preview_token( string $token, string $file_hash, string $fingerprint, string $mode ): bool {
	$parts = explode( '.', $token, 2 );
	if ( 2 !== count( $parts ) || ! hash_equals( hash_hmac( 'sha256', $parts[0], wp_salt( 'auth' ) ), $parts[1] ) ) { return false; }
	$encoded = strtr( $parts[0], '-_', '+/' );
	$json = base64_decode( $encoded . str_repeat( '=', ( 4 - ( strlen( $encoded ) % 4 ) ) % 4 ), true );
	$payload = is_string( $json ) ? json_decode( $json, true ) : null;
	return is_array( $payload ) && isset( $payload['h'], $payload['f'], $payload['m'], $payload['u'], $payload['s'], $payload['e'] ) && time() <= (int) $payload['e'] && get_current_user_id() === (int) $payload['u'] && hash_equals( wp_get_session_token(), (string) $payload['s'] ) && hash_equals( $file_hash, (string) $payload['h'] ) && hash_equals( $fingerprint, (string) $payload['f'] ) && $mode === $payload['m'];
}

/** @return array<string, mixed>|WP_Error */
function sc21_prepare_staff_import( string $path, string $mode, bool $with_tokens = false ) {
	$inspection = sc21_inspect_staff_workbook( $path );
	if ( is_wp_error( $inspection ) ) { return $inspection; }
	$snapshot = sc21_option_snapshot();
	if ( is_wp_error( $snapshot ) ) { return $snapshot; }
	$options = $snapshot['options'];
	$staff = array_values( array_filter( $options['staff'] ?? array(), 'is_array' ) );
	$validation = sc21_validate_staff_import_identity( $inspection['records'], sc21_validate_staff_import_records( $inspection['records'] ), (string) $inspection['origin'], $staff );
	if ( $validation['invalid'] || ! $validation['total'] ) { return array( 'validation' => $validation ); }
	$plans = array();
	$fingerprint = sc21_staff_registry_fingerprint( $staff );
	$file_hash = hash_file( 'sha256', $path );
	foreach ( array( 'append', 'merge', 'replace' ) as $mode_name ) {
		$plan = sc21_plan_staff_import( $validation['records'], $staff, $mode_name );
		if ( is_wp_error( $plan ) ) { return $plan; }
		$plans[ $mode_name ] = array( 'counts' => $plan['counts'] );
		if ( $with_tokens && is_string( $file_hash ) ) { $plans[ $mode_name ]['token'] = sc21_staff_import_preview_token( $file_hash, $fingerprint, $mode_name ); }
	}
	return array( 'validation' => $validation, 'plans' => $plans, 'fingerprint' => $fingerprint );
}

/**
 * Validates an uploaded workbook and returns an ephemeral JSON preview.
 */
function sc21_validate_staff_upload_ajax(): void {
	nocache_headers();
	sc21_require_admin();
	check_ajax_referer( 'sc21_validate_staff_upload' );
	if ( ! sc21_excel_load_dependencies() ) {
		wp_send_json_error( array( 'code' => 'runtime', 'message' => sc21_excel_upload_error_message( 'runtime' ) ), 503 );
	}

	$file = sc21_excel_uploaded_file();
	if ( is_wp_error( $file ) ) {
		wp_send_json_error( array( 'code' => $file->get_error_code(), 'message' => sc21_excel_upload_error_message( $file->get_error_code() ) ), 422 );
	}

	try {
		$preview = sc21_prepare_staff_import( $file['tmp_name'], 'append', true );
	} finally {
		if ( is_file( $file['tmp_name'] ) ) {
			@unlink( $file['tmp_name'] );
		}
	}
	if ( is_wp_error( $preview ) ) {
		$code = $preview->get_error_code();
		wp_send_json_error( array( 'code' => $code, 'message' => sc21_excel_upload_error_message( $code ) ), 'persistence' === $code ? 500 : 422 );
	}

	$response = $preview['validation'];
	if ( isset( $preview['plans'] ) ) {
		$response['plans'] = $preview['plans'];
	}
	wp_send_json_success( $response );
}

/** Executes one fully revalidated, token-bound staff import. */
function sc21_execute_staff_import_ajax(): void {
	nocache_headers();
	sc21_require_admin();
	check_ajax_referer( 'sc21_execute_staff_import' );
	$mode = isset( $_POST['sc21_import_mode'] ) && is_string( $_POST['sc21_import_mode'] ) ? sanitize_key( wp_unslash( $_POST['sc21_import_mode'] ) ) : '';
	$token = isset( $_POST['sc21_import_token'] ) && is_string( $_POST['sc21_import_token'] ) ? wp_unslash( $_POST['sc21_import_token'] ) : '';
	$replace_confirmed = isset( $_POST['sc21_replace_confirm'] ) && '1' === $_POST['sc21_replace_confirm'];
	if ( ! in_array( $mode, array( 'append', 'merge', 'replace' ), true ) || ( 'replace' === $mode && ! $replace_confirmed ) ) {
		wp_send_json_error( array( 'code' => 'confirmation', 'message' => __( 'Επιλέξτε έγκυρο τρόπο εισαγωγής και επιβεβαιώστε την αντικατάσταση μητρώου.', 'school-contact' ) ), 422 );
	}
	if ( ! sc21_excel_load_dependencies() ) {
		wp_send_json_error( array( 'code' => 'runtime', 'message' => sc21_excel_upload_error_message( 'runtime' ) ), 503 );
	}
	$file = sc21_excel_uploaded_file();
	if ( is_wp_error( $file ) ) {
		wp_send_json_error( array( 'code' => $file->get_error_code(), 'message' => sc21_excel_upload_error_message( $file->get_error_code() ) ), 422 );
	}
	try {
		$file_hash = hash_file( 'sha256', $file['tmp_name'] );
		$snapshot = sc21_option_snapshot();
		if ( is_wp_error( $snapshot ) ) {
			wp_send_json_error( array( 'code' => 'persistence', 'message' => __( 'Η ανάγνωση των δεδομένων απέτυχε.', 'school-contact' ) ), 500 );
		}
		$options = $snapshot['options'];
		$staff = array_values( array_filter( $options['staff'] ?? array(), 'is_array' ) );
		$fingerprint = sc21_staff_registry_fingerprint( $staff );
		if ( ! is_string( $file_hash ) || ! sc21_verify_staff_import_preview_token( $token, $file_hash, $fingerprint, $mode ) ) {
			wp_send_json_error( array( 'code' => 'stale_preview', 'message' => __( 'Η προεπισκόπηση δεν είναι πλέον έγκυρη. Ελέγξτε ξανά το αρχείο πριν από την εισαγωγή.', 'school-contact' ) ), 409 );
		}
		$inspection = sc21_inspect_staff_workbook( $file['tmp_name'] );
		if ( is_wp_error( $inspection ) ) {
			wp_send_json_error( array( 'code' => $inspection->get_error_code(), 'message' => sc21_excel_upload_error_message( $inspection->get_error_code() ) ), 422 );
		}
		$validation = sc21_validate_staff_import_identity( $inspection['records'], sc21_validate_staff_import_records( $inspection['records'] ), (string) $inspection['origin'], $staff );
		if ( ! $validation['total'] || $validation['invalid'] ) {
			wp_send_json_error( array( 'code' => 'validation', 'message' => __( 'Το αρχείο περιέχει σφάλματα ή δεν έχει εγγραφές. Κάντε νέα προεπισκόπηση.', 'school-contact' ) ), 422 );
		}
		$plan = sc21_plan_staff_import( $validation['records'], $staff, $mode );
		if ( is_wp_error( $plan ) ) {
			wp_send_json_error( array( 'code' => $plan->get_error_code(), 'message' => __( 'Δεν ήταν δυνατή η προετοιμασία της εισαγωγής. Κάντε νέα προεπισκόπηση.', 'school-contact' ) ), 422 );
		}
		$counts = $plan['counts'];
		if ( ! sc21_staff_registries_equal( $plan['registry'], $staff ) ) {
			$options['staff'] = $plan['registry'];
			$result = sc21_option_compare_and_swap( $snapshot, $options, true, static function ( $filtered ) use ( $plan ): bool {
				return is_array( $filtered ) && isset( $filtered['staff'] ) && $filtered['staff'] === $plan['registry'];
			} );
		} else {
			$result = sc21_option_check_snapshot( $snapshot );
		}
		if ( 'conflict' === $result ) {
			wp_send_json_error( array( 'code' => 'stale_preview', 'message' => __( 'Τα δεδομένα άλλαξαν. Κάντε νέα προεπισκόπηση πριν από την εισαγωγή.', 'school-contact' ) ), 409 );
		}
		if ( 'error' === $result ) {
			wp_send_json_error( array( 'code' => 'persistence', 'message' => __( 'Η εισαγωγή δεν αποθηκεύτηκε. Δεν εμφανίστηκε επιτυχής ολοκλήρωση.', 'school-contact' ) ), 500 );
		}
		wp_send_json_success( array( 'mode' => $mode, 'counts' => $counts, 'message' => __( 'Η εισαγωγή προσωπικού ολοκληρώθηκε.', 'school-contact' ) ) );
	} finally {
		if ( is_file( $file['tmp_name'] ) ) { @unlink( $file['tmp_name'] ); }
	}
}

function sc21_inspect_staff_upload(): void {
	sc21_require_admin();
	check_admin_referer( 'sc21_inspect_staff_upload' );
	if ( ! sc21_excel_load_dependencies() ) {
		sc21_staff_redirect( 'excel_import_error', array( 'sc21_excel_error' => 'runtime' ) );
	}

	$file = sc21_excel_uploaded_file();
	if ( is_wp_error( $file ) ) {
		sc21_staff_redirect( 'excel_import_error', array( 'sc21_excel_error' => $file->get_error_code() ) );
	}

	try {
		$inspection = sc21_inspect_staff_workbook( $file['tmp_name'] );
	} finally {
		if ( is_file( $file['tmp_name'] ) ) {
			@unlink( $file['tmp_name'] );
		}
	}
	if ( is_wp_error( $inspection ) ) {
		sc21_staff_redirect( 'excel_import_error', array( 'sc21_excel_error' => $inspection->get_error_code() ) );
	}

	sc21_staff_redirect( 'excel_inspected', array( 'sc21_import_count' => count( $inspection['records'] ) ) );
}

/**
 * Builds the versioned, blank staff-import workbook shared by the future export workflow.
 *
 * @return \PhpOffice\PhpSpreadsheet\Spreadsheet
 */
function sc21_create_staff_template_workbook() {
	$spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
	$staff       = $spreadsheet->getActiveSheet();
	$staff->setTitle( 'Προσωπικό' );
	$staff->setShowGridlines( false );
	$staff->mergeCells( 'A1:G1' );
	$staff->setCellValue( 'A1', 'SchoolContact — Πρότυπο Προσωπικού' );
	$staff->mergeCells( 'A2:G2' );
	$staff->setCellValue( 'A2', '* Υποχρεωτικά πεδία: Ονοματεπώνυμο, Κατηγορία και Ειδικότητα.' );

	$headers = array( 'Ονοματεπώνυμο *', 'Κατηγορία *', 'Ειδικότητα *', 'Τμήμα', 'Υπηρεσιακό email', 'Εναλλακτικό email', 'Διαθεσιμότητα' );
	foreach ( $headers as $index => $header ) {
		$staff->setCellValueExplicit( \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $index + 1 ) . '4', $header, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
	}

	$staff->getStyle( 'A1:G1' )->applyFromArray(
		array(
			'font'      => array( 'name' => 'Aptos', 'size' => 16, 'bold' => true, 'color' => array( 'rgb' => 'FFFFFF' ) ),
			'fill'      => array( 'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'color' => array( 'rgb' => '1F4E78' ) ),
			'alignment' => array( 'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER ),
		)
	);
	$staff->getRowDimension( 1 )->setRowHeight( 26 );
	$staff->getStyle( 'A2:G2' )->applyFromArray(
		array(
			'font'      => array( 'name' => 'Aptos', 'size' => 10, 'italic' => true, 'color' => array( 'rgb' => '7A271A' ) ),
			'fill'      => array( 'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'color' => array( 'rgb' => 'FFF4E5' ) ),
			'alignment' => array( 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER ),
		)
	);
	$staff->getRowDimension( 2 )->setRowHeight( 20 );
	$staff->getStyle( 'A4:G4' )->applyFromArray(
		array(
			'font'      => array( 'name' => 'Aptos', 'size' => 11, 'bold' => true, 'color' => array( 'rgb' => 'FFFFFF' ) ),
			'fill'      => array( 'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'color' => array( 'rgb' => '2F75B5' ) ),
			'alignment' => array( 'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER, 'wrapText' => true ),
			'borders'   => array( 'bottom' => array( 'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM, 'color' => array( 'rgb' => '1F4E78' ) ) ),
		)
	);
	$staff->getRowDimension( 4 )->setRowHeight( 30 );
	$staff->getStyle( 'A5:G104' )->getNumberFormat()->setFormatCode( \PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT );
	$staff->getStyle( 'A5:G104' )->getAlignment()->setVertical( \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER );
	$staff->getStyle( 'A5:G104' )->getBorders()->getAllBorders()->setBorderStyle( \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_HAIR )->setColor( new \PhpOffice\PhpSpreadsheet\Style\Color( 'FFD9E2F3' ) );
	$staff->getStyle( 'A5:G104' )->getFill()->setFillType( \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID )->getStartColor()->setRGB( 'FFFFFF' );
	for ( $row = 6; $row <= 104; $row += 2 ) {
		$staff->getStyle( 'A' . $row . ':G' . $row )->getFill()->setFillType( \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID )->getStartColor()->setRGB( 'F3F8FC' );
	}
	foreach ( array( 'A' => 28, 'B' => 32, 'C' => 26, 'D' => 18, 'E' => 32, 'F' => 32, 'G' => 20 ) as $column => $width ) {
		$staff->getColumnDimension( $column )->setWidth( $width );
	}
	$staff->freezePane( 'A5' );
	$staff->setAutoFilter( 'A4:G104' );
	$staff->getSheetView()->setZoomScale( 90 );
	$staff->setSelectedCell( 'A5' );

	$instructions = $spreadsheet->createSheet();
	$instructions->setTitle( 'Οδηγίες' );
	$instructions->setShowGridlines( false );
	$instructions->mergeCells( 'A1:F1' );
	$instructions->setCellValue( 'A1', 'Οδηγίες συμπλήρωσης προτύπου προσωπικού' );
	$instructions->getStyle( 'A1:F1' )->applyFromArray(
		array(
			'font'      => array( 'name' => 'Aptos', 'size' => 15, 'bold' => true, 'color' => array( 'rgb' => 'FFFFFF' ) ),
			'fill'      => array( 'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'color' => array( 'rgb' => '1F4E78' ) ),
			'alignment' => array( 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER ),
		)
	);
	$instructions->getRowDimension( 1 )->setRowHeight( 26 );
	$instruction_rows = array(
		3  => '1. Συμπληρώστε μία γραμμή για κάθε μέλος προσωπικού στο φύλλο «Προσωπικό».',
		4  => '2. Τα υποχρεωτικά πεδία είναι: Ονοματεπώνυμο, Κατηγορία και Ειδικότητα.',
		5  => '3. Επιλέξτε Κατηγορία και Διαθεσιμότητα από τις αναπτυσσόμενες λίστες. Η Διαθεσιμότητα είναι υποχρεωτική για κάθε συμπληρωμένη γραμμή. Οι εντελώς κενές γραμμές θα αγνοηθούν.',
		6  => '4. Το Τμήμα είναι προαιρετικό ελεύθερο κείμενο.',
		7  => '5. Για «Διαθέσιμος» απαιτείται τουλάχιστον ένα έγκυρο υπηρεσιακό ή εναλλακτικό email.',
		8  => '6. Τα πεδία email είναι προαιρετικά, αλλά όταν συμπληρώνονται πρέπει να είναι έγκυρες διευθύνσεις.',
		9  => '7. Μην αλλάζετε τις επικεφαλίδες, τις λίστες επιλογών ή τα κρυφά τεχνικά φύλλα.',
		11 => 'Σημείωση: Το παρόν πρότυπο δεν περιέχει πραγματικά δεδομένα προσωπικού.',
	);
	foreach ( $instruction_rows as $row => $text ) {
		$instructions->mergeCells( 'A' . $row . ':F' . $row );
		$instructions->setCellValueExplicit( 'A' . $row, $text, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
		$instructions->getStyle( 'A' . $row )->getAlignment()->setWrapText( 11 !== $row );
	}
	$instructions->getStyle( 'A3:F9' )->getFont()->setName( 'Aptos' )->setSize( 11 );
	$instructions->getStyle( 'A11:F11' )->applyFromArray(
		array(
			'font' => array( 'italic' => true, 'color' => array( 'rgb' => '666666' ) ),
			'fill' => array( 'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'color' => array( 'rgb' => 'F3F6F8' ) ),
		)
	);
	$instructions->getColumnDimension( 'A' )->setWidth( 20 );
	foreach ( array( 'B', 'C', 'D', 'E', 'F' ) as $column ) {
		$instructions->getColumnDimension( $column )->setWidth( 18 );
	}
	foreach ( range( 3, 9 ) as $row ) {
		$instructions->getRowDimension( $row )->setRowHeight( 26 );
	}
	$instructions->getRowDimension( 5 )->setRowHeight( 42 );
	$instructions->getRowDimension( 11 )->setRowHeight( 22 );

	$lists = $spreadsheet->createSheet();
	$lists->setTitle( 'Λίστες' );
	$categories   = array_values( sc21_categories() );
	$availability = array( __( 'Διαθέσιμος', 'school-contact' ), __( 'Μη διαθέσιμος', 'school-contact' ) );
	foreach ( $categories as $row => $label ) {
		$lists->setCellValueExplicit( 'A' . ( $row + 1 ), $label, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
	}
	foreach ( $availability as $row => $label ) {
		$lists->setCellValueExplicit( 'B' . ( $row + 1 ), $label, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
	}
	$lists->setCellValueExplicit( 'D1', 'SC21_TEMPLATE_VERSION', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
	$lists->setCellValueExplicit( 'E1', '1', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
	$spreadsheet->addDefinedName( \PhpOffice\PhpSpreadsheet\DefinedName::createInstance( 'SC21_Categories', $lists, '$A$1:$A$3' ) );
	$spreadsheet->addDefinedName( \PhpOffice\PhpSpreadsheet\DefinedName::createInstance( 'SC21_Availability', $lists, '$B$1:$B$2' ) );
	$lists->setSheetState( \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_HIDDEN );

	$category_validation = $staff->getDataValidation( 'B5:B104' );
	$category_validation->setType( \PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST );
	$category_validation->setErrorStyle( \PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP );
	$category_validation->setAllowBlank( false );
	$category_validation->setShowInputMessage( true );
	$category_validation->setShowErrorMessage( true );
	$category_validation->setShowDropDown( true );
	$category_validation->setErrorTitle( __( 'Μη έγκυρη κατηγορία', 'school-contact' ) );
	$category_validation->setError( __( 'Επιλέξτε κατηγορία από τη λίστα.', 'school-contact' ) );
	$category_validation->setPromptTitle( __( 'Κατηγορία', 'school-contact' ) );
	$category_validation->setPrompt( __( 'Επιλέξτε μία από τις διαθέσιμες κατηγορίες.', 'school-contact' ) );
	$category_validation->setFormula1( '=SC21_Categories' );
	$availability_validation = $staff->getDataValidation( 'G5:G104' );
	$availability_validation->setType( \PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST );
	$availability_validation->setErrorStyle( \PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP );
	$availability_validation->setAllowBlank( true );
	$availability_validation->setShowInputMessage( true );
	$availability_validation->setShowErrorMessage( true );
	$availability_validation->setShowDropDown( true );
	$availability_validation->setErrorTitle( __( 'Μη έγκυρη διαθεσιμότητα', 'school-contact' ) );
	$availability_validation->setError( __( 'Επιλέξτε τιμή από τη λίστα.', 'school-contact' ) );
	$availability_validation->setPromptTitle( __( 'Διαθεσιμότητα', 'school-contact' ) );
	$availability_validation->setPrompt( __( 'Επιλέξτε Διαθέσιμος ή Μη διαθέσιμος.', 'school-contact' ) );
	$availability_validation->setFormula1( '=SC21_Availability' );

	$spreadsheet->setActiveSheetIndex( 0 );
	$spreadsheet->getProperties()
		->setCreator( 'SchoolContact' )
		->setTitle( 'SchoolContact — Πρότυπο Προσωπικού' )
		->setDescription( 'Πρότυπο εισαγωγής προσωπικού SchoolContact' )
		->setKeywords( 'SchoolContact, προσωπικό, πρότυπο' );

	return $spreadsheet;
}

/**
 * Returns an opaque, installation-local marker for a staff export workbook.
 *
 * The value deliberately cannot be used to recover a WordPress salt. It is
 * stable while the site's canonical URL and salts remain unchanged.
 */
function sc21_staff_export_origin_marker(): string {
	return hash_hmac( 'sha256', 'school-contact-staff-export-v1|' . home_url( '/' ), wp_salt( 'auth' ) );
}

/**
 * Adds exported staff values and private identity metadata to the shared
 * template workbook. The seven administrator-facing columns remain unchanged.
 *
 * @param array<int, array<string, mixed>> $staff_records
 * @return \PhpOffice\PhpSpreadsheet\Spreadsheet
 */
function sc21_create_staff_export_workbook( array $staff_records ) {
	$spreadsheet = sc21_create_staff_template_workbook();
	$staff       = $spreadsheet->getSheetByName( 'Προσωπικό' );
	$lists       = $spreadsheet->getSheetByName( 'Λίστες' );

	if ( ! $staff || ! $lists ) {
		throw new \RuntimeException( 'The SchoolContact staff workbook structure is unavailable.' );
	}

	$last_row = max( 104, 4 + count( $staff_records ) );
	$staff->setCellValueExplicit( 'H4', '_sc21_uuid', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
	$staff->getStyle( 'H4' )->applyFromArray( $staff->getStyle( 'G4' )->exportArray() );
	$staff->getColumnDimension( 'H' )->setVisible( false );
	$staff->getStyle( 'H5:H' . $last_row )->getNumberFormat()->setFormatCode( \PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT );

	if ( $last_row > 104 ) {
		$staff->getStyle( 'A105:G' . $last_row )->getNumberFormat()->setFormatCode( \PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT );
		$staff->getStyle( 'A105:G' . $last_row )->getAlignment()->setVertical( \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER );
		$staff->getStyle( 'A105:G' . $last_row )->getBorders()->getAllBorders()->setBorderStyle( \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_HAIR )->setColor( new \PhpOffice\PhpSpreadsheet\Style\Color( 'FFD9E2F3' ) );
		$staff->getStyle( 'A105:G' . $last_row )->getFill()->setFillType( \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID )->getStartColor()->setRGB( 'FFFFFF' );
		for ( $row = 106; $row <= $last_row; $row += 2 ) {
			$staff->getStyle( 'A' . $row . ':G' . $row )->getFill()->setFillType( \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID )->getStartColor()->setRGB( 'F3F8FC' );
		}
	}

	$category_labels = sc21_categories();
	$available_label = __( 'Διαθέσιμος', 'school-contact' );
	$unavailable_label = __( 'Μη διαθέσιμος', 'school-contact' );
	foreach ( $staff_records as $index => $record ) {
		$row = $index + 5;
		$values = array(
			(string) ( $record['full_name'] ?? '' ),
			(string) ( $category_labels[ $record['category'] ?? '' ] ?? '' ),
			(string) ( $record['specialty'] ?? '' ),
			(string) ( $record['classroom'] ?? '' ),
			(string) ( $record['official_email'] ?? '' ),
			(string) ( $record['alternative_email'] ?? '' ),
			! empty( $record['active'] ) ? $available_label : $unavailable_label,
			(string) ( $record['id'] ?? '' ),
		);
		foreach ( $values as $column => $value ) {
			$staff->setCellValueExplicit( \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $column + 1 ) . $row, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
		}
	}

	$staff->setAutoFilter( 'A4:H' . $last_row );
	$category_validation = $staff->getDataValidation( 'B5:B' . $last_row );
	$category_validation->setType( \PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST );
	$category_validation->setErrorStyle( \PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP );
	$category_validation->setAllowBlank( false );
	$category_validation->setShowInputMessage( true );
	$category_validation->setShowErrorMessage( true );
	$category_validation->setShowDropDown( true );
	$category_validation->setErrorTitle( __( 'Μη έγκυρη κατηγορία', 'school-contact' ) );
	$category_validation->setError( __( 'Επιλέξτε κατηγορία από τη λίστα.', 'school-contact' ) );
	$category_validation->setPromptTitle( __( 'Κατηγορία', 'school-contact' ) );
	$category_validation->setPrompt( __( 'Επιλέξτε μία από τις διαθέσιμες κατηγορίες.', 'school-contact' ) );
	$category_validation->setFormula1( '=SC21_Categories' );
	$availability_validation = $staff->getDataValidation( 'G5:G' . $last_row );
	$availability_validation->setType( \PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST );
	$availability_validation->setErrorStyle( \PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP );
	$availability_validation->setAllowBlank( true );
	$availability_validation->setShowInputMessage( true );
	$availability_validation->setShowErrorMessage( true );
	$availability_validation->setShowDropDown( true );
	$availability_validation->setErrorTitle( __( 'Μη έγκυρη διαθεσιμότητα', 'school-contact' ) );
	$availability_validation->setError( __( 'Επιλέξτε τιμή από τη λίστα.', 'school-contact' ) );
	$availability_validation->setPromptTitle( __( 'Διαθεσιμότητα', 'school-contact' ) );
	$availability_validation->setPrompt( __( 'Επιλέξτε Διαθέσιμος ή Μη διαθέσιμος.', 'school-contact' ) );
	$availability_validation->setFormula1( '=SC21_Availability' );

	$staff->setCellValue( 'A1', 'SchoolContact — Προσωπικό' );
	$instructions = $spreadsheet->getSheetByName( 'Οδηγίες' );
	if ( $instructions ) {
		$instructions->setCellValue( 'A1', 'Οδηγίες επεξεργασίας προσωπικού' );
		$instructions->setCellValueExplicit( 'A11', 'Το αρχείο περιέχει δεδομένα προσωπικού της σχολικής μονάδας. Διαχειριστείτε το με εμπιστευτικότητα και μην τροποποιείτε τα κρυφά αναγνωριστικά.', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
	}
	$lists->setCellValueExplicit( 'D2', 'SC21_WORKBOOK_ORIGIN', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
	$lists->setCellValueExplicit( 'E2', sc21_staff_export_origin_marker(), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
	$lists->setCellValueExplicit( 'D3', 'SC21_WORKBOOK_TYPE', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
	$lists->setCellValueExplicit( 'E3', 'staff_export', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
	$spreadsheet->addDefinedName( \PhpOffice\PhpSpreadsheet\DefinedName::createInstance( 'SC21_WorkbookOrigin', $lists, '$E$2' ) );
	$spreadsheet->getProperties()
		->setTitle( 'SchoolContact — Προσωπικό' )
		->setDescription( 'Εξαγωγή προσωπικού SchoolContact' )
		->setKeywords( 'SchoolContact, προσωπικό, εξαγωγή' );
	$spreadsheet->setActiveSheetIndex( 0 );
	$staff->setSelectedCell( 'A5' );

	return $spreadsheet;
}

/**
 * Resolves a selected export against the current authoritative staff registry.
 *
 * @return array<int, array<string, mixed>>
 */
function sc21_selected_staff_for_export(): array {
	$submitted_ids = isset( $_GET['staff_ids'] ) && is_array( $_GET['staff_ids'] ) ? wp_unslash( $_GET['staff_ids'] ) : array();
	if ( ! $submitted_ids ) {
		wp_die( esc_html__( 'Επιλέξτε τουλάχιστον μία έγκυρη εγγραφή προσωπικού για εξαγωγή.', 'school-contact' ), esc_html__( 'Σφάλμα Excel', 'school-contact' ), array( 'response' => 400 ) );
	}

	$ids = array();
	foreach ( $submitted_ids as $submitted_id ) {
		if ( ! is_string( $submitted_id ) || ! preg_match( '/^[a-f0-9-]{36}$/i', $submitted_id ) ) {
			wp_die( esc_html__( 'Η επιλογή προσωπικού δεν είναι έγκυρη.', 'school-contact' ), esc_html__( 'Σφάλμα Excel', 'school-contact' ), array( 'response' => 400 ) );
		}
		$ids[ strtolower( $submitted_id ) ] = true;
	}

	$options = sc21_get_options();
	$records = array();
	foreach ( $options['staff'] as $staff ) {
		if ( ! is_array( $staff ) || ! isset( $staff['id'] ) || ! is_string( $staff['id'] ) ) {
			continue;
		}
		$records[ strtolower( $staff['id'] ) ] = $staff;
	}
	if ( count( $records ) < count( $ids ) || array_diff_key( $ids, $records ) ) {
		wp_die( esc_html__( 'Μία ή περισσότερες επιλεγμένες εγγραφές δεν υπάρχουν πλέον. Ενημερώστε τη λίστα και δοκιμάστε ξανά.', 'school-contact' ), esc_html__( 'Σφάλμα Excel', 'school-contact' ), array( 'response' => 400 ) );
	}

	return array_values( array_intersect_key( $records, $ids ) );
}

/**
 * Sends an already-built workbook directly to the browser without a file on disk.
 *
 * @param \PhpOffice\PhpSpreadsheet\Spreadsheet $spreadsheet
 */
function sc21_download_staff_workbook( $spreadsheet, string $filename ): void {
	if ( headers_sent() ) {
		$spreadsheet->disconnectWorksheets();
		wp_die( esc_html__( 'Δεν ήταν δυνατή η λήψη του αρχείου Excel.', 'school-contact' ), esc_html__( 'Σφάλμα Excel', 'school-contact' ), array( 'response' => 500 ) );
	}

	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}

	$writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx( $spreadsheet );
	nocache_headers();
	header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode( $filename ) );
	header( 'Content-Transfer-Encoding: binary' );

	try {
		$writer->save( 'php://output' );
	} finally {
		$spreadsheet->disconnectWorksheets();
	}

	exit;
}

function sc21_download_staff_template(): void {
	sc21_require_admin();
	check_admin_referer( 'sc21_download_staff_template' );

	if ( ! sc21_excel_load_dependencies() ) {
		wp_die( esc_html( sc21_excel_dependency_error() ), esc_html__( 'Το Excel δεν είναι διαθέσιμο', 'school-contact' ), array( 'response' => 503 ) );
	}

	try {
		$spreadsheet = sc21_create_staff_template_workbook();
	} catch ( \Throwable $error ) {
		wp_die( esc_html__( 'Δεν ήταν δυνατή η δημιουργία του προτύπου Excel. Δοκιμάστε ξανά.', 'school-contact' ), esc_html__( 'Σφάλμα Excel', 'school-contact' ), array( 'response' => 500 ) );
	}

	sc21_download_staff_workbook( $spreadsheet, 'SchoolContact_Πρότυπο_Προσωπικού.xlsx' );
}

function sc21_download_staff_export(): void {
	sc21_require_admin();
	check_admin_referer( 'sc21_download_staff_export' );

	if ( ! sc21_excel_load_dependencies() ) {
		wp_die( esc_html( sc21_excel_dependency_error() ), esc_html__( 'Το Excel δεν είναι διαθέσιμο', 'school-contact' ), array( 'response' => 503 ) );
	}

	$options = sc21_get_options();
	$records = array_values( array_filter( $options['staff'], 'is_array' ) );
	if ( ! $records ) {
		wp_die( esc_html__( 'Δεν υπάρχει προσωπικό για εξαγωγή.', 'school-contact' ), esc_html__( 'Σφάλμα Excel', 'school-contact' ), array( 'response' => 400 ) );
	}

	try {
		$spreadsheet = sc21_create_staff_export_workbook( $records );
	} catch ( \Throwable $error ) {
		wp_die( esc_html__( 'Δεν ήταν δυνατή η δημιουργία του αρχείου Excel. Δοκιμάστε ξανά.', 'school-contact' ), esc_html__( 'Σφάλμα Excel', 'school-contact' ), array( 'response' => 500 ) );
	}

	sc21_download_staff_workbook( $spreadsheet, 'SchoolContact_Προσωπικό_' . wp_date( 'Y-m-d' ) . '.xlsx' );
}

function sc21_download_selected_staff_export(): void {
	sc21_require_admin();
	check_admin_referer( 'sc21_download_selected_staff_export' );

	if ( ! sc21_excel_load_dependencies() ) {
		wp_die( esc_html( sc21_excel_dependency_error() ), esc_html__( 'Το Excel δεν είναι διαθέσιμο', 'school-contact' ), array( 'response' => 503 ) );
	}

	$records = sc21_selected_staff_for_export();
	try {
		$spreadsheet = sc21_create_staff_export_workbook( $records );
	} catch ( \Throwable $error ) {
		wp_die( esc_html__( 'Δεν ήταν δυνατή η δημιουργία του αρχείου Excel. Δοκιμάστε ξανά.', 'school-contact' ), esc_html__( 'Σφάλμα Excel', 'school-contact' ), array( 'response' => 500 ) );
	}

	sc21_download_staff_workbook( $spreadsheet, 'SchoolContact_Προσωπικό_' . wp_date( 'Y-m-d' ) . '.xlsx' );
}
