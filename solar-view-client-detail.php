<?php
session_start();

/* =========================================================
   LOGIN CHECK
========================================================= */
if (!isset($_SESSION['email']) || !isset($_SESSION['role'])) {
    $_SESSION['msg'] = "You must log in first";
    header("Location: login.php");
    exit();
}

/* =========================================================
   LOGOUT
========================================================= */
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: login.php");
    exit();
}

/* =========================================================
   DATABASE
========================================================= */
require_once 'db_connect.php';
mysqli_set_charset($conn, "utf8mb4");

/* =========================================================
   HELPER
========================================================= */
function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =========================================================
   CLIENT ID
========================================================= */
$client_id = (int)($_GET['client_id'] ?? 0);

$allowed_return_pages = [
    'solar-view-client.php',
    'solar-view-gst-client.php',
    'solar-view-payment.php',
    'solar-view-vendor-client.php'
];

$return_to = $_GET['return_to'] ?? 'solar-view-client.php';

if (!in_array($return_to, $allowed_return_pages, true)) {
    $return_to = 'solar-view-client.php';
}

if ($client_id <= 0) {
    die("Invalid Client ID");
}

/* =========================================================
   FETCH SOLAR CLIENT
========================================================= */
$clientStmt = mysqli_prepare(
    $conn,
    "SELECT * FROM tbl_solar_client WHERE id = ? LIMIT 1"
);

mysqli_stmt_bind_param($clientStmt, "i", $client_id);
mysqli_stmt_execute($clientStmt);

$client = mysqli_fetch_assoc(mysqli_stmt_get_result($clientStmt));

mysqli_stmt_close($clientStmt);

if (!$client) {
    die("Solar Client Not Found");
}

/* =========================================================
   PAYMENT SUMMARY
========================================================= */
$paymentStmt = mysqli_prepare(
    $conn,
    "SELECT
        SUM(paid_amount) AS total_paid,
        MAX(due_date) AS last_due_date
     FROM tbl_solar_payment
     WHERE client_id = ?"
);

mysqli_stmt_bind_param($paymentStmt, "i", $client_id);
mysqli_stmt_execute($paymentStmt);

$payment_summary = mysqli_fetch_assoc(
    mysqli_stmt_get_result($paymentStmt)
);

mysqli_stmt_close($paymentStmt);

/* =========================================================
   PAYMENT CALCULATION
========================================================= */
$base_input = (float)($client['total_amount'] ?? 0);
$gst_rate = (float)($client['gst_rate'] ?? 18);

if (!in_array($gst_rate, [5.0, 18.0], true)) {
    $gst_rate = 18.0;
}

$gst_amount = 0;
$grand_total = $base_input;
$base_amount = $base_input;

if ((int)($client['apply_gst'] ?? 0) === 1) {

    if (($client['gst_type'] ?? 'exclusive') === 'inclusive') {

        $grand_total = $base_input;

        $base_amount = round(
            $grand_total / (1 + ($gst_rate / 100)),
            2
        );

        $gst_amount = round(
            $grand_total - $base_amount,
            2
        );
    } else {

        $base_amount = $base_input;

        $gst_amount = round(
            $base_amount * $gst_rate / 100,
            2
        );

        $grand_total = round(
            $base_amount + $gst_amount,
            2
        );
    }
}

$total_paid = (float)($payment_summary['total_paid'] ?? 0);
$balance = round($grand_total - $total_paid, 2);

$is_trader = (($client['added_by'] ?? '') === 'trader');

/* =========================================================
   FETCH PAYMENT HISTORY
========================================================= */
$paymentHistoryStmt = mysqli_prepare(
    $conn,
    "SELECT *
     FROM tbl_solar_payment
     WHERE client_id = ?
     ORDER BY payment_date DESC, id DESC"
);

mysqli_stmt_bind_param($paymentHistoryStmt, "i", $client_id);
mysqli_stmt_execute($paymentHistoryStmt);

$payments = mysqli_stmt_get_result($paymentHistoryStmt);

/* =========================================================
   FETCH INVOICE
========================================================= */
$invoiceStmt = mysqli_prepare(
    $conn,
    "SELECT gst_invoice_no, created_at, pdf_file
     FROM tbl_solar_invoice
     WHERE client_id = ?
     ORDER BY id DESC
     LIMIT 1"
);

if (!$invoiceStmt) {
    die("Invoice Query Error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($invoiceStmt, "i", $client_id);
mysqli_stmt_execute($invoiceStmt);

$invoice = mysqli_fetch_assoc(
    mysqli_stmt_get_result($invoiceStmt)
);

/* =========================================================
   DOCUMENTS
========================================================= */
$documents = !empty($client['documents'])
    ? json_decode($client['documents'], true)
    : [];

if (!is_array($documents)) {
    $documents = [];
}

/* =========================================================
   FIXED PENDING WORKS
========================================================= */
$fixed_works = [
    "Structure Installation",
    "Panel Fitting",
    "Wiring & Inverter Installation",
    "Released Order",
    "Generation Meter Fitting and Net Metering"
];

/* =========================================================
   HEADER
========================================================= */
include('header.php');
?>
<style>
    /* Solar client detail page */
    .solar-view-table-page .solar-detail-page-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 22px;
    }

    .solar-view-table-page .solar-detail-page-head .solar-table-header {
        margin-bottom: 0;
    }

    .solar-detail-back {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 42px;
        padding: 0 16px;
        border: 1px solid #bbf7d0;
        border-radius: 10px;
        background: #fff;
        color: #166534;
        font-size: 14px;
        font-weight: 700;
        text-decoration: none;
        white-space: nowrap;
        box-shadow: 0 3px 10px rgba(22, 101, 52, 0.08);
        transition: background 0.2s ease, transform 0.2s ease;
    }

    .solar-detail-back:hover {
        background: #f0fdf4;
        color: #14532d;
        transform: translateY(-1px);
    }

    .solar-view-table-page .solar-table-card {
        padding: 0;
        margin-bottom: 16px;
        overflow: hidden;
    }

    .solar-accordion-heading {
        margin: 0;
    }

    .solar-accordion-trigger {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        width: 100%;
        min-height: 62px;
        padding: 16px 20px;
        border: 0;
        background: linear-gradient(110deg, #f0fdf4, #ffffff);
        color: #14532d;
        text-align: left;
        cursor: pointer;
    }

    .solar-accordion-trigger:hover {
        background: #f0fdf4;
    }

    .solar-accordion-trigger:focus-visible,
    .solar-detail-back:focus-visible {
        outline: 3px solid rgba(22, 163, 74, 0.35);
        outline-offset: 2px;
    }

    .solar-accordion-title {
        font-size: 18px;
        font-weight: 750;
    }

    .solar-accordion-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 30px;
        height: 30px;
        flex: 0 0 30px;
        border-radius: 50%;
        background: #dcfce7;
        color: #15803d;
        font-size: 20px;
        transition: transform 0.2s ease;
    }

    .solar-accordion-trigger[aria-expanded="true"] .solar-accordion-icon {
        transform: rotate(180deg);
    }

    .solar-view-table-page .details-card-body {
        padding: 20px;
        margin: 0;
        border-top: 1px solid #e5f3e8;
    }

    .solar-view-table-page .details-card-body[hidden] {
        display: none !important;
    }

    /* Keep action buttons consistently sized and aligned */
    .solar-view-table-page .record-action-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        min-height: 38px;
        margin: 0 8px 10px 0;
        vertical-align: middle;
    }

    @media (max-width: 640px) {
        .solar-view-table-page .solar-detail-page-head {
            align-items: stretch;
            flex-direction: column;
        }

        .solar-detail-back {
            align-self: flex-start;
        }

        .solar-accordion-trigger {
            min-height: 56px;
            padding: 14px 16px;
        }

        .solar-accordion-title {
            font-size: 16px;
        }

        .solar-view-table-page .details-card-body {
            padding: 16px;
        }
    }

    #uploadPopup {
        display: none;
        position: fixed !important;
        inset: 0;
        width: 100vw;
        height: 100vh;
        background: rgba(0, 0, 0, 0.7);
        z-index: 999999 !important;
        justify-content: center;
        align-items: center;
        padding: 20px;
        box-sizing: border-box;
    }

    #uploadPopup.active {
        display: flex !important;
    }

    #uploadPopup .popup-box {
        background: #fff;
        width: 100%;
        max-width: 480px;
        padding: 30px;
        border-radius: 12px;
        position: relative;
        margin: auto;
    }

    /* Client, service, trader, and GST information fields */
.solar-view-table-page .client-info-body > p,
.solar-view-table-page .service-info-body > p,
.solar-view-table-page .gst-info-body > p {
    display: inline-block;
    vertical-align: top;
    box-sizing: border-box;
    width: calc(50% - 10px);
    min-height: 76px;
    margin: 5px 8px 8px 0;
    padding: 14px 16px;
    border: 1px solid #dcfce7;
    border-left: 4px solid #22a153;
    border-radius: 11px;
    background: linear-gradient(135deg, #f7fef8, #ffffff);
    color: #334155;
    font-size: 14px;
    font-weight: 500;
    line-height: 1.55;
    overflow-wrap: anywhere;
}

.solar-view-table-page .client-info-body > p > strong,
.solar-view-table-page .service-info-body > p > strong,
.solar-view-table-page .gst-info-body > p > strong {
    display: block;
    margin-bottom: 5px;
    color: #166534;
    font-size: 13px;
    font-weight: 800;
    letter-spacing: 0.045em;
    text-transform: uppercase;
}

/* Let address fields use the full row */
.solar-view-table-page .client-info-body > p:last-of-type,
.solar-view-table-page .gst-info-body > p:nth-last-of-type(-n + 2),
.solar-view-table-page .service-info-body > p:nth-of-type(5),
.solar-view-table-page .service-info-body > p:nth-of-type(6) {
    width: calc(100% - 8px);
}

/* Payment summary boxes above the payment history table */
.solar-view-table-page .payment-info-body > .row.mb-3 {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 12px;
    margin: 0 0 20px;
}

.solar-view-table-page .payment-info-body > .row.mb-3 > div {
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 7px;
    box-sizing: border-box;
    width: auto;
    max-width: none;
    min-height: 92px;
    margin: 0;
    padding: 16px;
    border: 1px solid #dcfce7;
    border-left: 4px solid #22a153;
    border-radius: 12px;
    background: #f7fef8;
    color: #14532d;
    font-size: 21px;
    font-weight: 750;
}

.solar-view-table-page .payment-info-body > .row.mb-3 > div > strong {
    color: #64748b;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.045em;
    text-transform: uppercase;
}

@media (max-width: 640px) {
    .solar-view-table-page .client-info-body > p,
    .solar-view-table-page .service-info-body > p,
    .solar-view-table-page .gst-info-body > p {
        width: 100%;
        min-height: 0;
        margin-right: 0;
    }

    .solar-view-table-page .client-info-body > p:last-of-type,
    .solar-view-table-page .gst-info-body > p:nth-last-of-type(-n + 2),
    .solar-view-table-page .service-info-body > p:nth-of-type(5),
    .solar-view-table-page .service-info-body > p:nth-of-type(6) {
        width: 100%;
    }

    .solar-view-table-page .payment-info-body > .row.mb-3 {
        grid-template-columns: 1fr;
    }
}


/* Solar document upload popup */
#uploadPopup {
    background: rgba(15, 23, 42, 0.68);
    backdrop-filter: blur(4px);
}

#uploadPopup .popup-box {
    width: min(100%, 480px);
    padding: 28px;
    border: 1px solid #dcfce7;
    border-top: 5px solid #16a34a;
    border-radius: 18px;
    background: #ffffff;
    box-shadow: 0 24px 70px rgba(15, 23, 42, 0.25);
}

#uploadPopup .popup-box h2 {
    margin: 0;
    color: #14532d;
    font-size: 23px;
    font-weight: 800;
}

#uploadPopup .popup-box .subtitle {
    margin: 8px 0 22px;
    color: #64748b;
    font-size: 14px;
}

#uploadPopup #uploadForm {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

#uploadPopup .input-label {
    color: #334155;
    font-size: 13px;
    font-weight: 750;
}

#uploadPopup .file-input {
    width: 100%;
    padding: 12px;
    border: 1px dashed #86efac;
    border-radius: 10px;
    background: #f7fef8;
    color: #475569;
    font-size: 13px;
}

#uploadPopup .upload-btn,
#uploadPopup .close-btn {
    width: 100%;
    min-height: 43px;
    margin-top: 10px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 750;
    cursor: pointer;
    transition: transform 0.2s ease, background 0.2s ease;
}

#uploadPopup .upload-btn {
    border: 0;
    background: linear-gradient(110deg, #15803d, #22a34a);
    color: #ffffff;
    box-shadow: 0 5px 14px rgba(22, 163, 74, 0.2);
}

#uploadPopup .upload-btn:hover {
    background: linear-gradient(110deg, #166534, #15803d);
    transform: translateY(-1px);
}

#uploadPopup .close-btn {
    border: 1px solid #dbe4e8;
    background: #ffffff;
    color: #475569;
}

#uploadPopup .close-btn:hover {
    background: #f8fafc;
}

.view-document-btn{
     margin-left: 10px !important;

}
</style>

<section id="solar-main-content">
    <section class="outer-wrapper">

        <div class="solar-view-table-page">

            <!-- PAGE HEADER -->
            <div class="solar-detail-page-head">
                <div class="solar-table-header">
                    <h1>☀️ Solar Client Details</h1>

                    <p>
                        View and manage Solar client information
                        <span class="record-count">
                            Client ID: <?= $client_id; ?>
                        </span>
                    </p>
                </div>

                <a href="<?= e($return_to); ?>" class="solar-detail-back">
                    <span aria-hidden="true">←</span>
                    Back
                </a>
            </div>

            <!-- CLIENT DETAILS -->
            <div class="solar-table-card">

                <div class="solar-table-header">
                    <h1>Client Details</h1>
                </div>

                <div class="details-card-body client-info-body">

                    <p><strong>Name:</strong> <?= e($client['cust_name']); ?></p>

                    <p><strong>Phone:</strong> <?= e($client['cust_phone']); ?></p>

                    <p><strong>Email:</strong> <?= e($client['cust_email']); ?></p>

                    <p>
                        <strong>Address:</strong>
                        <?= nl2br(e($client['cust_address'])); ?>
                    </p>

                    <a href="solar-update-client.php?client_id=<?= (int)$client['id']; ?>"
                        class="record-action-btn primary1">
                        Update Client
                    </a>

                    <button
                        type="button"
                        class="record-action-btn primary2"
                        onclick="openUploadPopup()">
                        <i class="fa-solid fa-file-upload"></i>
                        Upload Docs
                    </button>

                    <button
                        type="button"
                        class="record-action-btn primary4"
                        id="toggleDocumentsButton">

                        Uploaded Documents
                        <i class="fas fa-chevron-down" id="toggleIcon"></i>

                    </button>

                    <!-- DOCUMENT LIST -->
                    <div class="mt-3" id="documents-list">

                        <div id="documentsContent" style="display:none;">

                            <?php if (empty($documents)) { ?>

                                <p class="text-muted">
                                    No Documents Uploaded
                                </p>

                            <?php } else { ?>

                                <ul class="list-group list-group-flush">

                                    <?php foreach ($documents as $doc) {

                                        $fileName = basename($doc);

                                        $filePath = "uploads/client_docs/" . rawurlencode($fileName);

                                        $displayName = $fileName;

                                        if (strpos($displayName, '_') !== false) {
                                            $displayName = substr(
                                                $displayName,
                                                strpos($displayName, '_') + 1
                                            );
                                        }
                                    ?>

                                        <li class="list-group-item d-flex justify-content-between align-items-center">

                                            <?= e($displayName); ?>

                                            <a
                                                href="<?= e($filePath); ?>"
                                                target="_blank"
                                                class="record-action-btn view-document-btn primary2">

                                                View

                                            </a>

                                        </li>

                                    <?php } ?>

                                </ul>

                            <?php } ?>

                        </div>

                    </div>

                    <!-- GST INVOICE BUTTONS -->
                    <?php if ((int)($client['apply_gst'] ?? 0) === 1) { ?>

                        <?php if ($invoice) { ?>

                            <?php if (
                                !empty($invoice['pdf_file']) &&
                                file_exists($invoice['pdf_file'])
                            ) { ?>

                                <button
                                    type="button"
                                    class="record-action-btn primary1"
                                    onclick="window.open('<?= e($invoice['pdf_file']); ?>', '_blank')">

                                    <i class="bi bi-eye"></i>
                                    View Invoice

                                </button>

                            <?php } else { ?>

                                <a
                                    href="solar-generate-invoice.php?client_id=<?= $client_id; ?>&created_at=<?= urlencode($invoice['created_at']); ?>"
                                    class="record-action-btn primary2">

                                    <i class="bi bi-receipt"></i>
                                    Generate Invoice

                                </a>

                            <?php } ?>

                        <?php } else { ?>

                            <a
                                href="solar-add-invoice.php?client_id=<?= $client_id; ?>"
                                class="record-action-btn primary2">

                                <i class="bi bi-receipt"></i>
                                Generate Invoice

                            </a>

                        <?php } ?>

                    <?php } ?>

                </div>

            </div>

            <!-- SERVICE / TRADER DETAILS -->
            <div class="solar-table-card">

                <div class="solar-table-header">

                    <h1>
                        <?= $is_trader ? 'Trader Details' : 'Service Details'; ?>
                    </h1>

                </div>

                <div class="details-card-body service-info-body">

                    <?php if ($is_trader) { ?>

                        <p>
                            <strong>Description:</strong><br>
                            <?= nl2br(e($client['service_covered'] ?? '')); ?>
                        </p>

                        <p>
                            <strong>Terms &amp; Conditions:</strong><br>
                            <?= nl2br(e($client['service_term_condition'] ?? '')); ?>
                        </p>

                        <p>
                            <strong>Amount:</strong>
                            ₹<?= number_format((float)($client['total_amount'] ?? 0), 2); ?>
                        </p>

                    <?php } else { ?>

                        <p>
                            <strong>Service:</strong>
                            <?= e($client['service'] ?? ''); ?>
                        </p>

                        <p>
                            <strong>Service Date:</strong>
                            <?= e($client['service_date'] ?? ''); ?>
                        </p>

                        <p>
                            <strong>Warranty:</strong>
                            <?= e($client['warranty'] ?? ''); ?>
                        </p>

                        <p>
                            <strong>Technician Name:</strong>
                            <?= e($client['technical_name'] ?? ''); ?>
                        </p>

                        <p>
                            <strong>Service Covered:</strong><br>
                            <?= nl2br(e($client['service_covered'] ?? '')); ?>
                        </p>

                        <p>
                            <strong>Terms &amp; Conditions:</strong><br>
                            <?= nl2br(e($client['service_term_condition'] ?? '')); ?>
                        </p>

                        <p>
                            <strong>Consumer No:</strong>
                            <?= e($client['consumer_no'] ?? ''); ?>
                        </p>

                        <p>
                            <strong>Subdivision:</strong>
                            <?= e($client['subdivision'] ?? ''); ?>
                        </p>

                        

                    <?php } ?>

                </div>

            </div>

            <!-- PENDING WORK DETAILS -->
            <div class="solar-table-card">

                <div class="solar-table-header">
                    <h2>Pending Work</h2>
                </div>

                <div class="details-card-body ">

                    <div class="actual-table-wrapper mt-3">

                        <table class="solar-actual-table">

                            <thead>
                                <tr>
                                    <th>Sr.No.</th>
                                    <th>Work Description</th>
                                    <th>Assigned To</th>
                                    <th>Service Date</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php

                                $count = 1;

                                foreach ($fixed_works as $work_name) {

                                    $stmt = mysqli_prepare($conn, "
                            SELECT *
                            FROM tbl_solar_pending_work
                            WHERE client_id = ?
                            AND work_description = ?
                            LIMIT 1
                        ");

                                    mysqli_stmt_bind_param(
                                        $stmt,
                                        "is",
                                        $client_id,
                                        $work_name
                                    );

                                    mysqli_stmt_execute($stmt);

                                    $result = mysqli_stmt_get_result($stmt);
                                    $row = mysqli_fetch_assoc($result);

                                    mysqli_stmt_close($stmt);

                                    $assigned_to = $row['assigned_to'] ?? '';
                                    $service_date = $row['due_date'] ?? '';
                                    $status = $row['status'] ?? 'Pending';

                                ?>

                                    <tr class="data-row">

                                        <td><?= $count++; ?></td>

                                        <td><?= e($work_name); ?></td>

                                        <td>
                                            <?= e($assigned_to ?: '-'); ?>
                                        </td>

                                        <td>
                                            <?= e($service_date ?: '-'); ?>
                                        </td>

                                        <td>

                                            <?php if ($status === 'Completed') { ?>

                                                <span class="badge badge-success">
                                                    Completed
                                                </span>

                                            <?php } else { ?>

                                                <span class="badge badge-warning">
                                                    Pending
                                                </span>

                                            <?php } ?>

                                        </td>

                                        <td>

                                            <a
                                                href="solar-update-pending-work.php?client_id=<?= $client_id; ?>&work=<?= urlencode($work_name); ?>"
                                                class="record-action-btn primary2">
                                                Update
                                            </a>

                                        </td>

                                    </tr>

                                <?php } ?>

                            </tbody>

                        </table>

                    </div>

                </div>

            </div>

            <!-- GST DETAILS -->
            <?php if ((int)($client['apply_gst'] ?? 0) === 1) { ?>

                <div class="solar-table-card gst-info-body">

                    <div class="solar-table-header">
                        <h1>GST Details</h1>
                    </div>

                    <div class="details-card-body">

                        <p>
                            <strong>GST Applied:</strong>
                            Yes (<?= rtrim(rtrim(number_format($gst_rate, 2, '.', ''), '0'), '.'); ?>%)
                        </p>

                        <p>
                            <strong>GST Type:</strong>
                            <?= ($client['gst_type'] ?? '') === 'inclusive'
                                ? 'Inclusive - GST Included'
                                : 'Exclusive - GST Extra'; ?>
                        </p>

                        <p>
                            <strong>GST Amount:</strong>
                            ₹<?= number_format($gst_amount, 2); ?>
                        </p>

                        <p>
                            <strong>GST Number (GSTIN):</strong>
                            <?= e($client['gst_number'] ?: 'Not Added'); ?>
                        </p>

                        <p>
                            <strong>Billing Address:</strong><br>
                            <?= nl2br(e($client['billing_address'] ?? '')); ?>
                        </p>

                        <p>
                            <strong>Shipping Address:</strong><br>
                            <?= nl2br(e($client['shipping_address'] ?? '')); ?>
                        </p>

                    </div>

                </div>

            <?php } ?>

            <!-- PAYMENT DETAILS -->
            <div class="solar-table-card">

                <div class="solar-table-header">
                    <h1>Payment Details</h1>
                </div>

                <div class="details-card-body payment-info-body">

                    <div class="row mb-3">

                        <div class="col-md-4 mb-3">
                            <strong>Base Amount:</strong>
                            ₹<?= number_format($base_amount, 2); ?>
                        </div>

                        <?php if ((int)($client['apply_gst'] ?? 0) === 1) { ?>

                            <div class="col-md-4 mb-3">

                                <strong>
                                    GST (<?= rtrim(rtrim(number_format($gst_rate, 2, '.', ''), '0'), '.'); ?>%):
                                </strong>

                                ₹<?= number_format($gst_amount, 2); ?>

                            </div>

                        <?php } ?>

                        <div class="col-md-4 mb-3">
                            <strong>Grand Total:</strong>
                            ₹<?= number_format($grand_total, 2); ?>
                        </div>

                        <div class="col-md-4 mb-3">
                            <strong>Total Paid:</strong>
                            ₹<?= number_format($total_paid, 2); ?>
                        </div>

                        <div class="col-md-4 mb-3">
                            <strong>Balance:</strong>
                            ₹<?= number_format($balance, 2); ?>
                        </div>

                    </div>

                    <!-- PAYMENT HISTORY -->
                    <div class="actual-table-wrapper">

                        <table class="solar-actual-table">

                            <thead>
                                <tr>
                                    <th>Sr.No.</th>
                                    <th>Payment Date</th>
                                    <th>Paid Amount</th>
                                    <th>Payment Gateway</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php

                                $serial_no = 1;
                                $rows_shown = 0;

                                if (mysqli_num_rows($payments) > 0) {

                                    while ($row = mysqli_fetch_assoc($payments)) {

                                        if (
                                            !isset($row['paid_amount']) ||
                                            (float)$row['paid_amount'] <= 0
                                        ) {
                                            continue;
                                        }

                                        $rows_shown++;

                                ?>

                                        <tr class="data-row">

                                            <td><?= $serial_no++; ?></td>

                                            <td><?= e($row['payment_date']); ?></td>

                                            <td>
                                                ₹<?= number_format((float)$row['paid_amount'], 2); ?>
                                            </td>

                                            <td><?= e($row['payment_gateway']); ?></td>

                                        </tr>

                                <?php
                                    }

                                    if ($rows_shown === 0) {
                                        echo '<tr><td colspan="4" style="text-align:center;">No Payment Records Found</td></tr>';
                                    }
                                } else {

                                    echo '<tr><td colspan="4" style="text-align:center;">No Payment Records Found</td></tr>';
                                }
                                ?>

                            </tbody>

                        </table>

                    </div>

                </div>

            </div>

        </div>

        <!-- UPLOAD DOCUMENT POPUP -->
        <div id="uploadPopup" class="popup-overlay">

            <div class="popup-box">

                <h2>Upload Solar Documents</h2>

                <p class="subtitle">
                    Select document file and upload
                </p>

                <form
                    id="uploadForm"
                    action="solar-upload-client-docs.php?id=<?= $client_id; ?>"
                    method="POST"
                    enctype="multipart/form-data">

                    <label class="input-label">
                        Upload Document
                    </label>

                    <input
                        type="file"
                        name="documents[]"
                        multiple
                        class="file-input"
                        required>

                    <input
                        type="hidden"
                        name="client_id"
                        value="<?= $client_id; ?>">

                    <button type="submit" class="upload-btn">
                        Upload
                    </button>

                </form>

                <button
                    type="button"
                    class="close-btn"
                    onclick="closeUploadPopup()">
                    Close
                </button>

            </div>

        </div>

        <!-- JAVASCRIPT -->
        <script>
            document.addEventListener("DOMContentLoaded", function() {

                // UPLOAD POPUP
                const uploadPopup = document.getElementById("uploadPopup");

                window.openUploadPopup = function() {
                    if (uploadPopup) {
                        uploadPopup.classList.add("active");
                    }
                };

                window.closeUploadPopup = function() {
                    if (uploadPopup) {
                        uploadPopup.classList.remove("active");
                    }
                };

                // CLOSE POPUP ON OUTSIDE CLICK
                if (uploadPopup) {
                    uploadPopup.addEventListener("click", function(e) {
                        if (e.target === uploadPopup) {
                            window.closeUploadPopup();
                        }
                    });
                }

                // CLOSE POPUP WITH ESCAPE
                document.addEventListener("keydown", function(e) {
                    if (e.key === "Escape") {
                        window.closeUploadPopup();
                    }
                });

                // DOCUMENT TOGGLE
                const toggleButton = document.getElementById("toggleDocumentsButton");
                const documentsContent = document.getElementById("documentsContent");
                const toggleIcon = document.getElementById("toggleIcon");

                if (toggleButton && documentsContent) {

                    toggleButton.addEventListener("click", function() {

                        const isHidden = window.getComputedStyle(documentsContent).display === "none";

                        documentsContent.style.display = isHidden ? "block" : "none";

                        if (toggleIcon) {
                            toggleIcon.classList.toggle("fa-chevron-down", !isHidden);
                            toggleIcon.classList.toggle("fa-chevron-up", isHidden);
                        }

                    });
                }

            });

            
                document.addEventListener("DOMContentLoaded", function() {
                    const cards = document.querySelectorAll(
                        ".solar-view-table-page > .solar-table-card"
                    );

                    cards.forEach(function(card, index) {
                        const heading = card.querySelector(".solar-table-header");
                        const panel = card.querySelector(".details-card-body");
                        const originalTitle = heading ?
                            heading.querySelector("h1, h2, h3") :
                            null;

                        if (!heading || !panel || !originalTitle) {
                            return;
                        }

                        const panelId = "solar-detail-panel-" + (index + 1);
                        const buttonId = "solar-detail-toggle-" + (index + 1);
                        const isOpenByDefault = index === 0;

                        const button = document.createElement("button");
                        button.type = "button";
                        button.className = "solar-accordion-trigger";
                        button.id = buttonId;
                        button.setAttribute("aria-controls", panelId);
                        button.setAttribute("aria-expanded", String(isOpenByDefault));

                        const title = document.createElement("span");
                        title.className = "solar-accordion-title";
                        title.textContent = originalTitle.textContent.trim();

                        const icon = document.createElement("span");
                        icon.className = "solar-accordion-icon";
                        icon.setAttribute("aria-hidden", "true");
                        icon.textContent = "⌄";

                        button.append(title, icon);
                        heading.classList.add("solar-accordion-heading");
                        heading.replaceChildren(button);

                        panel.id = panelId;
                        panel.setAttribute("role", "region");
                        panel.setAttribute("aria-labelledby", buttonId);
                        panel.hidden = !isOpenByDefault;

                        button.addEventListener("click", function() {
                            const shouldOpen = button.getAttribute("aria-expanded") !== "true";

                            cards.forEach(function(otherCard) {
                                const otherButton = otherCard.querySelector(
                                    ".solar-accordion-trigger"
                                );
                                const otherPanel = otherCard.querySelector(
                                    ".details-card-body"
                                );

                                if (!otherButton || !otherPanel) {
                                    return;
                                }

                                const isCurrentCard = otherCard === card;
                                const open = isCurrentCard && shouldOpen;

                                otherButton.setAttribute("aria-expanded", String(open));
                                otherPanel.hidden = !open;
                            });
                        });
                    });
                });
        
        </script>

        <!-- FOOTER SCRIPTS -->
        <script src="js/bootstrap.js"></script>
        <script src="js/jquery.dcjqaccordion.2.7.js"></script>
        <script src="js/scripts.js"></script>
        <script src="js/jquery.slimscroll.js"></script>
        <script src="js/jquery.nicescroll.js"></script>
        <script src="js/jquery.scrollTo.js"></script>
        <script src="js/search.js"></script>

    </section>
</section>

</body>

</html>

<?php

mysqli_stmt_close($paymentHistoryStmt);
mysqli_stmt_close($invoiceStmt);

mysqli_close($conn);

?>