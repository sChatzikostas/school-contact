<?php

defined( 'ABSPATH' ) || exit;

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

function sc21_download_staff_template(): void {
	sc21_require_admin();
	check_admin_referer( 'sc21_download_staff_template' );

	if ( ! sc21_excel_load_dependencies() ) {
		wp_die( esc_html( sc21_excel_dependency_error() ), esc_html__( 'Το Excel δεν είναι διαθέσιμο', 'school-contact' ), array( 'response' => 503 ) );
	}

	try {
		$spreadsheet = sc21_create_staff_template_workbook();
		$writer      = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx( $spreadsheet );
	} catch ( \Throwable $error ) {
		wp_die( esc_html__( 'Δεν ήταν δυνατή η δημιουργία του προτύπου Excel. Δοκιμάστε ξανά.', 'school-contact' ), esc_html__( 'Σφάλμα Excel', 'school-contact' ), array( 'response' => 500 ) );
	}

	if ( headers_sent() ) {
		$spreadsheet->disconnectWorksheets();
		wp_die( esc_html__( 'Δεν ήταν δυνατή η λήψη του προτύπου Excel.', 'school-contact' ), esc_html__( 'Σφάλμα Excel', 'school-contact' ), array( 'response' => 500 ) );
	}

	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}

	$filename = 'SchoolContact_Πρότυπο_Προσωπικού.xlsx';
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
