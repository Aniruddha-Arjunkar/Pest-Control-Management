<?php
use setasign\Fpdi\Fpdi;

session_start();

/* =========================================
   LOGIN CHECK
========================================= */
if (!isset($_SESSION['email']) || !isset($_SESSION['role'])) {
    $_SESSION['msg'] = "You must log in first";
    header("Location: login.php");
    exit();
}

/* =========================================
   DATABASE CONNECTION
========================================= */
require_once 'db_connect.php';
mysqli_set_charset($conn, "utf8mb4");

/* =========================================
   VALIDATION
========================================= */
if (!isset($_GET['id']) || (int)$_GET['id'] <= 0) {
    die('Quotation ID missing or invalid');
}

$id = (int)$_GET['id'];

/* =========================================
   FETCH SOLAR QUOTATION
========================================= */
$stmt = mysqli_prepare(
    $conn,
    "SELECT * FROM tbl_solar_quotation WHERE id = ?"
);

if (!$stmt) {
    die("Database Error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

if (!$result || mysqli_num_rows($result) == 0) {
    die('Solar Quotation not found');
}

$q = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

/* =========================================
   LOAD FPDI + FPDF
========================================= */
require __DIR__ . '/vendor/autoload.php';



/* =========================================
   HELPER FUNCTIONS
========================================= */

// Get safe database value
function qValue($data, $key, $default = '')
{
    return isset($data[$key]) && $data[$key] !== null
        ? trim((string)$data[$key])
        : $default;
}

// Format currency
function qMoney($data, $key)
{
    return number_format(
        (float)($data[$key] ?? 0),
        2,
        '.',
        ','
    );
}


// ==========================================
// PDF CELL HELPER FUNCTION
// ==========================================
function pdfCell(
    $pdf,
    $x,
    $y,
    $width,
    $height,
    $text,
    $align = 'C',
    $font = 'Helvetica',
    $style = '',
    $fontSize = 10
) {
    $pdf->SetFont($font, $style, $fontSize);
    $pdf->SetXY($x, $y);

    $pdf->Cell(
        $width,
        $height,
        (string)$text,
        0,
        0,
        $align
    );
}

// Center text horizontally and vertically
function pdfCenteredCell(
    $pdf,
    $x,
    $centerY,
    $width,
    $height,
    $text,
    $fontSize = 10,
    $style = ''
) {
    $pdf->SetFont('Times', $style, $fontSize);

    $pdf->SetXY(
        $x,
        $centerY - ($height / 2)
    );

    $pdf->Cell(
        $width,
        $height,
        (string)$text,
        0,
        0,
        'C'
    );
}

// Multiline text centered vertically
function pdfMultiCell(
    $pdf,
    $x,
    $centerY,
    $width,
    $rowHeight,
    $text,
    $fontSize = 9
) {
    $text = trim((string)$text);

    if ($text === '') {
        return;
    }

    $pdf->SetFont('Times', '', $fontSize);

    $lineHeight = 4;

    $words = preg_split('/\s+/', $text);

    $lines = [];
    $currentLine = '';

    foreach ($words as $word) {

        $testLine = ($currentLine === '')
            ? $word
            : $currentLine . ' ' . $word;

        if ($pdf->GetStringWidth($testLine) > $width) {

            if ($currentLine !== '') {
                $lines[] = $currentLine;
            }

            $currentLine = $word;

        } else {

            $currentLine = $testLine;

        }
    }

    if ($currentLine !== '') {
        $lines[] = $currentLine;
    }

    $textHeight = count($lines) * $lineHeight;

    $startY = $centerY - ($textHeight / 2);

    $pdf->SetXY($x, $startY);

    $pdf->MultiCell(
        $width,
        $lineHeight,
        implode("\n", $lines),
        0,
        'C'
    );
}



/* =========================================
   INIT PDF
========================================= */
$pdf = new Fpdi();

$template = __DIR__ . '/templates/Shul Ventures Quotation Sample 6.pdf';

if (!file_exists($template)) {
    die("Quotation PDF template not found");
}

$pageCount = $pdf->setSourceFile($template);

if ($pageCount < 6) {
    die("PDF template must contain at least 6 pages");
}

/* =========================================
   PAGE 1 - CLIENT DETAILS
========================================= */
$pdf->AddPage();

$tpl = $pdf->importPage(1);
$pdf->useTemplate($tpl, 0, 0, 210);

$pdf->SetFont('Times', '', 11);

// Ref No
$pdf->SetXY(28, 31);
$pdf->Write(6, $q['ref_no'] ?? '');

// Date
$pdf->SetXY(180, 31);

$quotationDate = !empty($q['quotation_date'])
    ? date('d/m/Y', strtotime($q['quotation_date']))
    : '';

$pdf->Write(6, $quotationDate);

// Client details
$toX = 20;
$toY = 48;
$currentY = $toY;

// To
$pdf->SetFont('Times', '', 11);
$pdf->SetXY($toX, $currentY);
$pdf->Write(6, "");
$currentY += 5;

// Client Name
$pdf->SetFont('Times', 'B', 11);
$pdf->SetXY($toX, $currentY);
$pdf->Write(6, strtoupper($q['client_name'] ?? ''));
$currentY += 5;

// Address
$pdf->SetFont('Times', '', 11);
$pdf->SetXY($toX, $currentY);

$pdf->MultiCell(
    70,
    4.5,
    strtoupper($q['client_address'] ?? '')
);

$currentY = $pdf->GetY();

// Mobile
$pdf->SetXY($toX, $currentY);

$pdf->MultiCell(
    70,
    5,
    "Mo. No. " . ($q['client_phone'] ?? '')
);

$currentY = $pdf->GetY();

// Connection No (optional)
if (!empty($q['connection_no'])) {

    $pdf->SetXY($toX, $currentY);

    $pdf->MultiCell(
        70,
        5,
        "CON. NO. " . $q['connection_no']
    );

    $currentY = $pdf->GetY() + 2;
}

// Property Type
$pdf->SetFont('Times', 'B', 11);
$pdf->SetXY($toX, $currentY);

$pdf->Write(
    6,
    strtoupper($q['property_type'] ?? '')
);

// Subject
$pdf->SetFont('Times', 'BU', 11);
$pdf->SetXY(30, 88.8);

$pdf->MultiCell(
    170,
    6,
    $q['subject'] ?? ''
);

// Plant Capacity
$pdf->SetFont('Times', 'BU', 10);
$pdf->SetXY(81, 120);

$bodyText = ($q['plant_capacity_kw'] ?? '') . "   ";

$pdf->MultiCell(170, 6, $bodyText);


/* =====================================================
   PAGE 2 - SUMMARY OF PROPOSAL
===================================================== */

$tpl2 = $pdf->importPage(2);
$size = $pdf->getTemplateSize($tpl2);

$pdf->AddPage(
    $size['orientation'],
    [$size['width'], $size['height']]
);

$pdf->useTemplate(
    $tpl2,
    0,
    0,
    $size['width'],
    $size['height']
);
/* =====================================================
   PAGE 2A - SUMMARY TABLE
===================================================== */

/*
 * Original template:
 *
 * Description column: X 12.7 to 105.0
 * Detail column:      X 105.0 to 197.5
 */

$summaryDetailX = 105.0;
$summaryDetailWidth = 92.5;

$summaryRows = [
    1 => 48.7,
    2 => 55.5,
    3 => 62.4,
    4 => 69.3,
    5 => 76.2,
    6 => 83.1,
    7 => 90.0,
    8 => 96.8
];

$summaryData = [

    1 => qValue($q, 'plant_capacity_kw') . ' KWp',

    2 => qValue($q, 'system_type'),

    3 => qValue($q, 'monthly_generation', '0') . ' Units',

    4 => qValue($q, 'yearly_generation', '0') . ' Units',

    5 => 'Included',

    6 => 'INR ' . qMoney($q, 'total_amount'),

    7 => 'INR ' . qMoney($q, 'annual_saving'),

    8 => qValue($q, 'payback_years', '0') . ' Years'

];

foreach ($summaryData as $row => $value) {

    $style = in_array($row, [6, 7], true) ? 'BU' : '';

    pdfCenteredCell(
        $pdf,
        $summaryDetailX,
        $summaryRows[$row],
        $summaryDetailWidth,
        6,
        $value,
        10,
        $style
    );
}

/* =====================================================
   PAGE 2B - COMPONENT TABLE
===================================================== */

/*
 * Actual component table boundaries:
 *
 * ITEM            : 12.7 - 55.0
 * SPECIFICATIONS  : 55.0 - 125.6
 * MAKE            : 125.6 - 158.7
 * QTY/STANDARDS   : 158.7 - 197.5
 */

$componentX = [

    1 => 12.7,
    2 => 55.0,
    3 => 125.6,
    4 => 158.7

];

$componentWidth = [

    1 => 42.3,
    2 => 70.6,
    3 => 33.1,
    4 => 38.8

];

/*
 * Vertical centers of component rows.
 */

$componentCenter = [

    1 => 136.8,  // Panels

    2 => 145.2,  // Inverter

    3 => 160.4,  // DC Cable

    4 => 179.6,  // AC Cable

    5 => 192.2,  // Mounting Structure

    6 => 207.3,  // DC Junction Box

    7 => 226.7,  // AC Distribution Board

    8 => 243.0,  // Earthing

    9 => 256.3   // Net Meter

];

/*
 * COMPONENT MAKE / QTY HELPER
 */

function writeComponentValue(
    $pdf,
    $row,
    $column,
    $text,
    $componentX,
    $componentWidth,
    $componentCenter,
    $fontSize = 9
) {

    pdfCenteredCell(
        $pdf,
        $componentX[$column],
        $componentCenter[$row],
        $componentWidth[$column],
        6,
        $text,
        $fontSize,
        'B'
    );
}

/*
 * COMPONENT SPECIFICATION HELPER
 */

function writeComponentSpec(
    $pdf,
    $row,
    $text,
    $componentX,
    $componentWidth,
    $componentCenter,
    $rowHeight = 8
) {

    if (trim((string)$text) === '') {
        return;
    }

    pdfMultiCell(
        $pdf,
        $componentX[2] + 2,
        $componentCenter[$row],
        $componentWidth[2] - 4,
        $rowHeight,
        $text,
        9
    );
}

/* ---------------- PANELS ---------------- */

writeComponentSpec(
    $pdf,
    1,
    qValue($q, 'panel_spec'),
    $componentX,
    $componentWidth,
    $componentCenter,
    8
);

writeComponentValue(
    $pdf,
    1,
    3,
    qValue($q, 'panel_make'),
    $componentX,
    $componentWidth,
    $componentCenter
);

writeComponentValue(
    $pdf,
    1,
    4,
    qValue($q, 'panel_qty'),
    $componentX,
    $componentWidth,
    $componentCenter
);

/* ---------------- INVERTER ---------------- */

writeComponentSpec(
    $pdf,
    2,
    qValue($q, 'inverter_spec'),
    $componentX,
    $componentWidth,
    $componentCenter,
    8
);

writeComponentValue(
    $pdf,
    2,
    3,
    qValue($q, 'inverter_make'),
    $componentX,
    $componentWidth,
    $componentCenter
);

writeComponentValue(
    $pdf,
    2,
    4,
    qValue($q, 'inverter_qty'),
    $componentX,
    $componentWidth,
    $componentCenter
);

/* ---------------- DC CABLE ---------------- */

writeComponentValue(
    $pdf,
    3,
    3,
    qValue($q, 'cable_make'),
    $componentX,
    $componentWidth,
    $componentCenter
);

/* ---------------- AC CABLE ---------------- */

writeComponentValue(
    $pdf,
    4,
    3,
    qValue($q, 'cable_make'),
    $componentX,
    $componentWidth,
    $componentCenter
);

/* ---------------- MOUNTING STRUCTURE ---------------- */

writeComponentValue(
    $pdf,
    5,
    3,
    qValue($q, 'mounting_make'),
    $componentX,
    $componentWidth,
    $componentCenter
);

/* ---------------- DC JUNCTION BOX ---------------- */

writeComponentValue(
    $pdf,
    6,
    3,
    qValue($q, 'dc_jb_make'),
    $componentX,
    $componentWidth,
    $componentCenter
);

/* ---------------- AC DISTRIBUTION BOARD ---------------- */

writeComponentValue(
    $pdf,
    7,
    3,
    qValue($q, 'acdb_make'),
    $componentX,
    $componentWidth,
    $componentCenter
);

/* ---------------- EARTHING ---------------- */

writeComponentValue(
    $pdf,
    8,
    3,
    qValue($q, 'earthing_make'),
    $componentX,
    $componentWidth,
    $componentCenter
);

writeComponentValue(
    $pdf,
    8,
    4,
    qValue($q, 'earthing_qty'),
    $componentX,
    $componentWidth,
    $componentCenter
);

/* ---------------- NET METER ---------------- */

writeComponentValue(
    $pdf,
    9,
    3,
    qValue($q, 'net_meter_make'),
    $componentX,
    $componentWidth,
    $componentCenter
);

writeComponentValue(
    $pdf,
    9,
    4,
    qValue($q, 'net_meter_qty'),
    $componentX,
    $componentWidth,
    $componentCenter
);

/* =====================================================
   PAGE 3 - PRICE SUMMARY
===================================================== */

$pdf->AddPage('P', 'A4');

$tpl3 = $pdf->importPage(3);

$pdf->useTemplate($tpl3, 0, 0, 210, 297);

/* =====================================================
   PAGE 3A - PLANT CAPACITY
===================================================== */

pdfCell(
    $pdf,
    83,
    44.0,
    12,
    6,
    qValue($q, 'plant_capacity_kw'),
    'C',
    'Helvetica',
    'B',
    10
);

/* =====================================================
   PAGE 3B - PRICE TABLE
===================================================== */

/*
 * Actual Amount column:
 * X = approximately 152.4 mm
 * Width = approximately 45.1 mm
 */

$priceX = 152.4;
$priceWidth = 45.1;

$priceCenter = [

    1 => 47.3,  // Supply installation

    2 => 53.6,  // GST 5%

    3 => 60.0,  // Net Metering

    4 => 66.3,  // Total

    5 => 72.7,  // Load Expansion

    6 => 79.0,  // Structure 18% GST

    7 => 85.4,  // Government Subsidy

    8 => 91.7   // Actual Project Cost

];

/* SUPPLY & INSTALLATION */

pdfCenteredCell(
    $pdf,
    $priceX,
    $priceCenter[1],
    $priceWidth,
    6,
    'INR ' . qMoney($q, 'supply_installation_amount'),
    10,
    'B'
);

/* GST @ 5% */

pdfCenteredCell(
    $pdf,
    $priceX,
    $priceCenter[2],
    $priceWidth,
    6,
    'INR ' . qMoney($q, 'gst_5_amount'),
    10,
    'B'
);

/*
 * Net Metering, Load Expansion and Structure GST
 * are left blank because corresponding database
 * field names were not supplied in the original code.
 */

/* TOTAL */

pdfCenteredCell(
    $pdf,
    $priceX,
    $priceCenter[4],
    $priceWidth,
    6,
    'INR ' . qMoney($q, 'commercial_total'),
    10,
    'B'
);

/* GOVERNMENT SUBSIDY */

$subsidyAmount = (float)($q['govt_subsidy_amount'] ?? 0);

$isResidential = (
    stripos(
        qValue($q, 'property_type'),
        'residential'
    ) !== false
);

if ($isResidential && $subsidyAmount > 0) {

    $subsidyText = 'INR ' . qMoney(
        $q,
        'govt_subsidy_amount'
    );

} else {

    $subsidyText = 'NA';

}

pdfCenteredCell(
    $pdf,
    $priceX,
    $priceCenter[7],
    $priceWidth,
    6,
    $subsidyText,
    10,
    'B'
);

/* ACTUAL PROJECT COST */

pdfCenteredCell(
    $pdf,
    $priceX,
    $priceCenter[8],
    $priceWidth,
    6,
    'INR ' . qMoney($q, 'actual_project_cost'),
    10,
    'B'
);

/* =====================================================
   PAGE 4 - SERVICE SUPPORT / WARRANTY / TERMS
===================================================== */

$pdf->AddPage('P', 'A4');

$tpl4 = $pdf->importPage(4);

$pdf->useTemplate($tpl4, 0, 0, 210, 297);

/* =====================================================
   PAGE 5 - DEFINITIONS / NET METERING
===================================================== */

$pdf->AddPage('P', 'A4');

$tpl5 = $pdf->importPage(5);

$pdf->useTemplate($tpl5, 0, 0, 210, 297);

/* =====================================================
   PAGE 6 - DOCUMENTS / BANK DETAILS
===================================================== */

$pdf->AddPage('P', 'A4');

$tpl6 = $pdf->importPage(6);

$pdf->useTemplate($tpl6, 0, 0, 210, 297);

/* =====================================================
   8. SAVE GENERATED PDF
===================================================== */

$outDir = __DIR__ . '/upload-solar-quotations/';

if (!is_dir($outDir)) {

    if (!mkdir($outDir, 0755, true)) {
        die("Unable to create quotation upload folder");
    }

}

/* =====================================================
   SAFE FILE NAME
===================================================== */

$clientName = qValue(
    $q,
    'client_name',
    'Client'
);

$clientNameSafe = preg_replace(
    '/[^A-Za-z0-9_-]/',
    '_',
    $clientName
);

$fileName = 'Solar_Quotation_' .
    $clientNameSafe .
    '_' .
    $id .
    '.pdf';

$outPath = $outDir . $fileName;

/* =====================================================
   9. GENERATE PDF
===================================================== */

try {

    $pdf->Output('F', $outPath);

} catch (\Throwable $e) {

    die(
        "PDF Generation Error: " .
        htmlspecialchars($e->getMessage())
    );

}

if (!file_exists($outPath) || filesize($outPath) === 0) {
    die("PDF generation failed");
}

/* =====================================================
   10. UPDATE PDF PATH IN DATABASE
===================================================== */

$fileUrl = 'upload-solar-quotations/' . $fileName;

$updateStmt = mysqli_prepare(
    $conn,
    "UPDATE tbl_solar_quotation
     SET pdf_file = ?
     WHERE id = ?"
);

if (!$updateStmt) {

    die(
        "Update Prepare Error: " .
        mysqli_error($conn)
    );

}

mysqli_stmt_bind_param(
    $updateStmt,
    "si",
    $fileUrl,
    $id
);

if (!mysqli_stmt_execute($updateStmt)) {

    die(
        "PDF Path Update Error: " .
        mysqli_stmt_error($updateStmt)
    );

}

mysqli_stmt_close($updateStmt);

/* =====================================================
   11. REDIRECT
===================================================== */

header("Location: solar-view-quotations.php");

exit();

?>