<?php
ob_start();

session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);

/* =========================================================
   LOGIN CHECK
========================================================= */
if (!isset($_SESSION['email']) || !isset($_SESSION['role'])) {
    $_SESSION['msg'] = "You must log in first";
    header("Location: login.php");
    exit();
}

require_once 'db_connect.php';
mysqli_set_charset($conn, "utf8mb4");

function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =========================================================
   GET CLIENT ID
========================================================= */
$client_id = (int)($_GET['client_id'] ?? 0);

if ($client_id <= 0) {
    die("Invalid Client ID");
}

/* =========================================================
   FETCH SOLAR CLIENT DETAILS
========================================================= */
$stmt = mysqli_prepare(
    $conn,
    "SELECT * FROM tbl_solar_client WHERE id = ? LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $client_id);
mysqli_stmt_execute($stmt);

$client_result = mysqli_stmt_get_result($stmt);
$client = mysqli_fetch_assoc($client_result);

mysqli_stmt_close($stmt);

if (!$client) {
    die("Client Not Found");
}

/* =========================================================
   TRADING HISTORY - GROUP WISE
   Existing trading tables and logic retained
========================================================= */
$trading_stmt = mysqli_prepare($conn, "
    SELECT
        g.id AS group_id,
        g.client_id,
        g.trading_date,
        COUNT(t.Id) AS total_items,

        COALESCE(
            GROUP_CONCAT(
                t.item_name
                ORDER BY t.Id ASC
                SEPARATOR ', '
            ), ''
        ) AS item_names,

        COALESCE(SUM(t.base_amount), 0) AS base_amount,
        COALESCE(SUM(t.gst_amount), 0) AS gst_amount,
        COALESCE(SUM(t.grand_total), 0) AS grand_total,

        COALESCE(p.paid_amount, 0) AS paid_amount,

        (
            COALESCE(SUM(t.grand_total), 0)
            - COALESCE(p.paid_amount, 0)
        ) AS balance

    FROM tbl_solar_trading_groups g

    LEFT JOIN tbl_solar_trading_history t
        ON t.group_id = g.id
        AND t.client_id = g.client_id

    LEFT JOIN (
        SELECT
            group_id,
            client_id,
            SUM(paid_amount) AS paid_amount
        FROM tbl_solar_payment
        WHERE group_id IS NOT NULL
        GROUP BY group_id, client_id
    ) p
        ON p.group_id = g.id
        AND p.client_id = g.client_id

    WHERE g.client_id = ?

    GROUP BY
        g.id,
        g.client_id,
        g.trading_date,
        p.paid_amount

    ORDER BY g.trading_date DESC, g.id DESC
");

mysqli_stmt_bind_param($trading_stmt, "i", $client_id);
mysqli_stmt_execute($trading_stmt);

$trading_history = mysqli_stmt_get_result($trading_stmt);

/* =========================================================
   TOTAL TRADING SUMMARY
   Existing calculation retained
========================================================= */
$total_stmt = mysqli_prepare($conn, "
    SELECT
        COALESCE(SUM(t.grand_total), 0) AS total_trading,
        COALESCE(SUM(COALESCE(p.paid_amount, 0)), 0) AS total_paid

    FROM tbl_solar_trading_history t

    LEFT JOIN (
        SELECT
            trading_history_id,
            SUM(COALESCE(paid_amount, 0)) AS paid_amount
        FROM tbl_solar_payment
        GROUP BY trading_history_id
    ) p ON p.trading_history_id = t.Id

    WHERE t.client_id = ?
");

mysqli_stmt_bind_param($total_stmt, "i", $client_id);
mysqli_stmt_execute($total_stmt);

$summary_result = mysqli_stmt_get_result($total_stmt);
$summary = mysqli_fetch_assoc($summary_result);

$total_due = (float)$summary['total_trading'] - (float)$summary['total_paid'];

/* =========================================================
   FETCH SOLAR GENERATED INVOICES
========================================================= */
$invoice_stmt = mysqli_prepare($conn, "
    SELECT
        i.gst_invoice_no,
        i.client_id,
        i.cust_name,
        i.cust_phone,
        i.invoice_date,
        i.pdf_file,
        i.created_at,
        c.added_by,
        COUNT(i.id) AS total_items,

        GROUP_CONCAT(
            i.item_name
            ORDER BY i.id ASC
            SEPARATOR ', '
        ) AS item_names

    FROM tbl_solar_invoice i

    LEFT JOIN tbl_solar_client c
        ON c.id = i.client_id

    WHERE i.client_id = ?

    GROUP BY
        i.gst_invoice_no,
        i.client_id,
        i.created_at,
        i.cust_name,
        i.cust_phone,
        i.invoice_date,
        i.pdf_file,
        c.added_by

    ORDER BY i.created_at DESC
");

mysqli_stmt_bind_param($invoice_stmt, "i", $client_id);
mysqli_stmt_execute($invoice_stmt);

$client_invoices = mysqli_stmt_get_result($invoice_stmt);

include('header.php');
?>

<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">

<style>
    .client-detail {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px;
    }

    .detail-box {
        background: #f8f9fc;
        border: 1px solid #e3e6f0;
        border-radius: 8px;
        padding: 18px;
    }

    .detail-box p {
        margin-bottom: 18px;
        overflow-wrap: anywhere;
    }

    .detail-box p:last-child {
        margin-bottom: 0;
    }

    .detail-box strong {
        display: inline-block;
        margin-bottom: 5px;
    }

    .detail-value {
        color: #555;
    }

    .section-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
    }

    .summary-box {
        background: #f8f9fc;
        border: 1px solid #e3e6f0;
        border-radius: 8px;
        padding: 15px;
        height: 100%;
    }

    .summary-box strong {
        display: block;
        margin-bottom: 8px;
    }

    .summary-box p {
        margin: 0;
        font-size: 17px;
        font-weight: 600;
    }

    .action-menu {
        min-width: 190px;
    }

    .action-menu form {
        margin: 0;
    }

    .action-menu .dropdown-item {
        padding: 9px 14px;
    }

    @media(max-width: 767px) {
        .client-detail {
            grid-template-columns: 1fr;
        }

        .section-heading {
            align-items: flex-start;
        }
    }

    /* Trader detail page layout */
    .solar-trader-detail-page {
        /* width: min(100% - 32px, 1320px); */
        /* margin: 20px auto; */
        /* padding: clamp(16px, 2.4vw, 30px);
        border: 1px solid #e2f1e6;
        border-radius: 20px; */
        /* background: linear-gradient(135deg,
                #e5f2e7 0%,
                #dff0e3 50%,
                #e7f4eb 100%); */
    }

    /* Page title and Back button */
    .solar-trader-detail-page>.solar-table-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        margin-bottom: 24px;
        padding: 22px 24px;
        border: 1px solid #e3f1e6;
        border-radius: 16px;
        background: #fff;
        box-shadow: 0 8px 24px rgba(22, 101, 52, 0.07);
    }

    .solar-trader-detail-page>.solar-table-header h2 {
        margin: 0;
        color: #14532d;
        font-size: clamp(22px, 2.5vw, 29px);
        font-weight: 800;
    }

    .solar-trader-detail-page>.solar-table-header p {
        margin: 7px 0 0;
        color: #64748b;
        font-size: 14px;
    }

    .solar-trader-detail-page .action-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 40px;
        padding: 9px 16px;
        border: 1px solid transparent;
        border-radius: 10px;
        background: linear-gradient(120deg, #15803d, #22a34a);
        color: #fff !important;
        font-size: 13px;
        font-weight: 750;
        line-height: 1.2;
        text-decoration: none !important;
        white-space: nowrap;
        box-shadow: 0 4px 12px rgba(22, 163, 74, 0.18);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .solar-trader-detail-page .action-btn:hover {
        color: #fff !important;
        transform: translateY(-1px);
        box-shadow: 0 7px 16px rgba(22, 163, 74, 0.24);
    }

    /* Client information card */
    .solar-trader-detail-page .inquiry-card {
        margin-bottom: 22px !important;
        overflow: hidden;
        border: 1px solid #e0eee4;
        border-radius: 16px;
        background: #fff;
        box-shadow: 0 8px 24px rgba(15, 42, 25, 0.07);
    }

    .solar-trader-detail-page .refollowup-header {
        display: flex;
        align-items: center;
        min-height: 62px;
        padding: 15px 22px;
        border: 0;
        background: linear-gradient(110deg, #166534, #15803d 55%, #22a34a);
        border-radius: 10px;
    }

    .solar-trader-detail-page .refollowup-title {
        display: flex;
        align-items: center;
        gap: 0px;
        margin: 0;
        color: #fff;
        font-size: 20px;
        font-weight: 750;
    }

    .solar-trader-detail-page .p-3 {
        padding: clamp(16px, 2vw, 24px) !important;
    }

    .solar-trader-detail-page .client-detail {
        gap: 16px;
    }

    .solar-trader-detail-page .detail-box {
        padding: 10px 18px;
        border: 1px solid #e1f0e5;
        border-radius: 14px;
        background: linear-gradient(145deg, #f7fdf8, #fff);
    }

    .solar-trader-detail-page .detail-box p {
        margin: 0;
        padding: 13px 2px;
        border-bottom: 1px solid #e8f2ea;
        color: #334155;
        font-size: 14px;
        line-height: 1.55;
    }

    .solar-trader-detail-page .detail-box p:last-child {
        border-bottom: 0;
    }

    .solar-trader-detail-page .detail-box strong {
        color: #166534;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 0.045em;
        text-transform: uppercase;
    }

    .solar-trader-detail-page .detail-value {
        color: #334155;
        font-size: 14px;
        overflow-wrap: anywhere;
    }

    .solar-trader-detail-page .client-detail+.action-btn {
        margin-top: 18px !important;
    }

    /* Trading History and Generated Invoices headings */
    .solar-trader-detail-page .inquiry-page-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        margin: 26px 2px 14px;
    }

    .solar-trader-detail-page .inquiry-page-header h3 {
        margin: 0;
        color: #14532d;
        font-size: 21px;
        font-weight: 800;
    }

    .solar-trader-detail-page .inquiry-page-header p {
        margin: 5px 0 0;
        color: #64748b;
        font-size: 13px;
    }

    /* Trading and invoice tables */
    .solar-trader-detail-page .inquiry-table-wrapper {
        width: 100%;
        overflow-x: auto;
        border: 1px solid #e0eee4;
        border-radius: 12px;
    }

    .solar-trader-detail-page .inquiry-table thead th {
        padding: 13px 11px;
        background: #15803d;
        color: #fff;
        font-size: 12px;
        font-weight: 750;
        text-align: center;
        white-space: nowrap;
    }

    .solar-trader-detail-page .inquiry-table tbody td {
        padding: 12px 10px;
        color: #334155;
        font-size: 13px;
        vertical-align: middle;
    }

    .solar-trader-detail-page .inquiry-table tbody tr:nth-child(even) td {
        background: #f5fbf6;
    }

    .solar-trader-detail-page .inquiry-table tbody tr:hover td {
        background: #ecf8ef;
    }

    .solar-trader-detail-page .inquiry-table tbody td strong {
        color: #14532d;
    }

    /* Trading item details modal: isolated Solar styles */
    .solar-trader-detail-page .solar-trading-modal {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 12000;
        align-items: center;
        justify-content: center;
        overflow-y: auto;
        padding: clamp(12px, 3vw, 34px);
        background: rgba(10, 30, 17, 0.68);
        backdrop-filter: blur(7px);
    }

    .solar-trader-detail-page .solar-trading-modal.is-open {
        display: flex !important;
    }

    .solar-trading-modal__dialog {
        width: min(1220px, 90%);
        max-height: calc(100vh - 48px);
        animation: solar-trading-modal-enter 0.22s ease-out;
    }

    .solar-trading-modal__surface {
        display: flex;
        flex-direction: column;
        max-height: calc(100vh - 48px);
        overflow: hidden;
        border: 1px solid rgba(220, 252, 231, 0.9);
        border-radius: 22px;
        background: #fff;
        box-shadow: 0 30px 90px rgba(2, 20, 8, 0.32);
    }

    .solar-trading-modal__header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        padding: 22px 26px;
        background:
            radial-gradient(circle at 85% 0%, rgba(134, 239, 172, 0.3), transparent 32%),
            linear-gradient(120deg, #14532d, #15803d 55%, #16a34a);
        color: #fff;
    }

    .solar-trading-modal__heading {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
    }

    .solar-trading-modal__icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 48px;
        height: 48px;
        flex: 0 0 48px;
        border: 1px solid rgba(255, 255, 255, 0.25);
        border-radius: 15px;
        background: rgba(255, 255, 255, 0.14);
        color: #fff;
        font-size: 22px;
    }

    .solar-trading-modal__eyebrow {
        display: block;
        margin-bottom: 4px;
        color: rgba(236, 253, 243, 0.82);
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 0.14em;
        text-transform: uppercase;
    }

    .solar-trading-modal__title {
        margin: 0;
        color: #fff;
        font-size: clamp(19px, 2.4vw, 25px);
        font-weight: 800;
        line-height: 1.2;
    }

    .solar-trading-modal__date {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        margin-top: 7px;
        padding: 5px 10px;
        border: 1px solid rgba(255, 255, 255, 0.22);
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.12);
        color: #f0fdf4;
        font-size: 12px;
        font-weight: 650;
    }

    .solar-trading-modal__close {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 40px;
        height: 40px;
        flex: 0 0 40px;
        border: 1px solid rgba(255, 255, 255, 0.28);
        border-radius: 12px;
        background: rgba(255, 255, 255, 0.13);
        color: #fff;
        font-size: 24px;
        font-weight: 700;
        cursor: pointer;
        transition: transform 0.2s ease, background 0.2s ease;
    }

    .solar-trading-modal__close:hover {
        transform: rotate(90deg);
        background: rgba(255, 255, 255, 0.24);
    }

    .solar-trading-modal__close:focus-visible {
        outline: 3px solid rgba(220, 252, 231, 0.75);
        outline-offset: 3px;
    }

    .solar-trading-modal__body {
        min-height: 140px;
        padding: 18px 20px 20px;
        background: linear-gradient(180deg, #fbfefb, #fff 45%);
    }

    .solar-trading-modal__intro {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 14px;
        color: #64748b;
        font-size: 13px;
    }

    .solar-trading-modal__hint {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 6px 10px;
        border: 1px solid #dceee1;
        border-radius: 999px;
        background: #f5fbf6;
        color: #3f6f4d;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }

    .solar-trading-modal__table-wrap {
        max-height: min(58vh, 560px);
        overflow: auto;
        border: 1px solid #dcebe0;
        border-radius: 14px;
        background: #fff;
        scrollbar-color: #86c99a #f2f8f3;
        scrollbar-width: thin;
    }

    .solar-trading-modal__table {
        width: 100%;
        min-width: 1050px;
        border-collapse: separate;
        border-spacing: 0;
    }

    .solar-trading-modal__table th {
        position: sticky;
        top: 0;
        z-index: 1;
        padding: 13px 12px;
        border-bottom: 1px solid #dcebe0;
        background: #edf8f0;
        color: #14532d;
        font-size: 13px;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-align: left;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .solar-trading-modal__table td {
        padding: 13px 12px;
        border-bottom: 1px solid #edf2ee;
        color: #334155;
        font-size: 14px;
        line-height: 1.45;
        vertical-align: middle;
    }

    .solar-trading-modal__table tbody tr:nth-child(even) td {
        background: #f9fcfa;
    }

    .solar-trading-modal__table tbody tr:hover td {
        background: #eff9f1;
    }

    .solar-trading-modal__table tbody tr:last-child td {
        border-bottom: 0;
    }

    .solar-trading-modal__table td:first-child,
    .solar-trading-modal__table th:first-child {
        text-align: center;
    }

    .solar-trading-modal__table td:nth-child(4),
    .solar-trading-modal__table td:nth-child(5),
    .solar-trading-modal__table td:nth-child(6),
    .solar-trading-modal__table td:nth-child(8),
    .solar-trading-modal__table td:nth-child(9) {
        white-space: nowrap;
    }

    .solar-trading-modal__table td:nth-child(9) {
        color: #14532d;
        font-weight: 800;
    }

    .solar-trading-modal__table td:last-child {
        min-width: 180px;
        color: #64748b;
    }

    @keyframes solar-trading-modal-enter {
        from { opacity: 0; transform: translateY(10px) scale(0.985); }
        to { opacity: 1; transform: translateY(0) scale(1); }
    }

    body.solar-trading-modal-open {
        overflow: hidden;
    }

    /* Keyboard focus */
    .solar-trader-detail-page .action-btn:focus-visible {
        outline: 3px solid rgba(34, 163, 74, 0.35);
        outline-offset: 3px;
    }

    @media (max-width: 767px) {
        .solar-trader-detail-page {
            width: calc(100% - 20px);
            margin: 10px auto;
            padding: 12px;
            border-radius: 15px;
        }

        .solar-trader-detail-page>.solar-table-header,
        .solar-trader-detail-page .inquiry-page-header {
            align-items: flex-start;
            flex-direction: column;
        }

        .solar-trader-detail-page>.solar-table-header {
            padding: 18px;
        }

        .solar-trader-detail-page .client-detail {
            grid-template-columns: 1fr;
        }

        .solar-trader-detail-page .inquiry-page-header .action-btn {
            align-self: flex-start;
        }

        .solar-trading-modal__header {
            padding: 17px 16px;
        }

        .solar-trading-modal__icon {
            width: 42px;
            height: 42px;
            flex-basis: 42px;
            border-radius: 13px;
        }

        .solar-trading-modal__body {
            padding: 15px 14px 16px;
        }

        .solar-trading-modal__intro {
            align-items: flex-start;
            flex-direction: column;
        }

        .solar-trading-modal__table-wrap {
            max-height: 58vh;
        }
    }

    .solar-trader-detail-page .icon-client-info {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 44px;
        width: fit-content;
        height: fit-content;
        box-sizing: border-box;
        /* border: 2px solid #fff; */
        border-radius: 50%;
        font-size: 30px;
        /* Sets the Bootstrap icon glyph size */
        line-height: 1;
    }
</style>

<section id="solar-main-content">
    <section class="outer-wrapper">

        <div class="solar-view-table-page solar-trader-detail-page">
            <div class="solar-table-header">

                <div>
                    <h2>Client Details</h2>
                    <p>Client information, trading history and invoices</p>
                </div>

                <a href="javascript:history.back()" class="record-action-btn">
                    <i class="fa fa-arrow-left"></i> Back
                </a>

            </div>

            <!-- =================================================
         CLIENT DETAILS
    ================================================== -->
            <div class="inquiry-card mb-4">

                <div class="refollowup-header">
                    <h3 class="refollowup-title">
                        <i class="bi bi-person-circle icon-client-info"></i>
                        Client Information
                    </h3>
                </div>

                <div class="p-3">

                    <div class="client-detail">

                        <div class="detail-box">

                            <p>
                                <strong>Client Name:</strong><br>
                                <span class="detail-value"><?= e($client['cust_name']); ?></span>
                            </p>

                            <p>
                                <strong>Email:</strong><br>
                                <span class="detail-value"><?= e($client['cust_email'] ?: '-'); ?></span>
                            </p>

                            <p>
                                <strong>GST Number:</strong><br>
                                <span class="detail-value"><?= e($client['gst_number'] ?: 'Not Added'); ?></span>
                            </p>

                            <p>
                                <strong>Client Type:</strong><br>
                                <span class="detail-value"><?= e(ucfirst($client['added_by'] ?? '-')); ?></span>
                            </p>

                        </div>

                        <div class="detail-box">

                            <p>
                                <strong>Phone:</strong><br>
                                <span class="detail-value"><?= e($client['cust_phone']); ?></span>
                            </p>

                            <p>
                                <strong>Address:</strong><br>
                                <span class="detail-value"><?= nl2br(e($client['cust_address'])); ?></span>
                            </p>

                            <p>
                                <strong>Billing Address:</strong><br>
                                <span class="detail-value"><?= nl2br(e($client['billing_address'] ?? '')); ?></span>
                            </p>

                            <p>
                                <strong>Shipping Address:</strong><br>
                                <span class="detail-value"><?= nl2br(e($client['shipping_address'] ?? '')); ?></span>
                            </p>

                        </div>

                    </div>

                    <a
                        href="solar-update-client.php?client_id=<?= $client_id; ?>"
                        class="action-btn record-action-btn">
                        <i class="bi bi-pencil-square"></i>
                        Update Client
                    </a>

                </div>

            </div>

            <!-- =================================================
         TRADING HISTORY
    ======================================================= -->

            <div class="inquiry-page-header">

                <div>
                    <h3>Trading History</h3>
                    <p>All trading records of this client</p>
                </div>

                <a
                    href="solar-add-trading.php?client_id=<?= $client_id; ?>"
                    class="action-btn record-action-btn">
                    <i class="bi bi-plus-circle"></i>
                    Add Trading
                </a>

            </div>

            <div class="inquiry-card mb-4">

                <div class="inquiry-table-wrapper">

                    <table class="inquiry-table">

                        <thead>
                            <tr>
                                <th>Sr. No.</th>
                                <th>Date</th>
                                <th>Item Name</th>
                                <th>Total Amount</th>
                                <th>Paid Amount</th>
                                <th>Balance</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (mysqli_num_rows($trading_history) > 0): ?>

                                <?php $i = mysqli_num_rows($trading_history); ?>

                                <?php while ($row = mysqli_fetch_assoc($trading_history)): ?>

                                    <tr>

                                        <td class="inquiry-sr"><?= $i++; ?></td>

                                        <td>
                                            <?= !empty($row['trading_date'])
                                                ? date('d-m-Y', strtotime($row['trading_date']))
                                                : '-'; ?>
                                        </td>

                                        <td class="inquiry-name">
                                            <strong>
                                                <?= e(explode(',', $row['item_names'])[0] ?? ''); ?>
                                            </strong>

                                            <?php if ($row['total_items'] > 1): ?>
                                                <br>
                                                <small class="text-muted">
                                                    + <?= (int)$row['total_items'] - 1; ?> More Items
                                                </small>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <strong>
                                                ₹<?= number_format((float)$row['grand_total'], 2); ?>
                                            </strong>
                                        </td>

                                        <td>
                                            <strong class="text-success">
                                                ₹<?= number_format((float)$row['paid_amount'], 2); ?>
                                            </strong>
                                        </td>

                                        <td>
                                            <strong class="<?= $row['balance'] > 0 ? 'text-danger' : 'text-success'; ?>">
                                                ₹<?= number_format((float)$row['balance'], 2); ?>
                                            </strong>
                                        </td>

                                        <td class="table-action-cell">

                                            <div class="dropdown">

                                                <button
                                                    class="record-action-btn primary2 dropdown-toggle"
                                                    type="button"
                                                >
                                                    <!-- <i class="bi bi-three-dots"></i> -->
                                                    Action
                                                </button>

                                                <div class="action-sub-buttons dropdown-menu action-menu">

                                                    <!-- VIEW ITEMS -->
                                                    <button
                                                        type="button"
                                                        class="action-item primary1"
                                                        data-trading-modal="#tradingModal<?= (int)$row['group_id']; ?>">
                                                        <i class="bi bi-eye"></i>
                                                        View Items
                                                    </button>

                                                    <!-- EDIT TRADING -->
                                                    <a
                                                        class="action-item primary2"
                                                        href="solar-add-trading.php?group_id=<?= (int)$row['group_id']; ?>&client_id=<?= $client_id; ?>">
                                                        <i class="bi bi-pencil-square text-primary"></i>
                                                        Edit Item
                                                    </a>

                                                    <!-- GENERATE INVOICE -->
                                                    <a
                                                        class="action-item primary5"
                                                        href="solar-add-invoice.php?client_id=<?= $client_id; ?>&group_id=<?= (int)$row['group_id']; ?>">
                                                        <i class="bi bi-receipt text-success"></i>
                                                        Generate Invoice
                                                    </a>

                                                    <div class="dropdown-divider"></div>

                                                    <!-- DELETE TRADING -->
                                                    <form
                                                        action="solar-add-trading-code.php"
                                                        method="POST"
                                                        onsubmit="return confirm('Are you sure you want to delete this complete trading group?');">

                                                        <input
                                                            type="hidden"
                                                            name="group_id"
                                                            value="<?= (int)$row['group_id']; ?>">

                                                        <input
                                                            type="hidden"
                                                            name="client_id"
                                                            value="<?= $client_id; ?>">

                                                        <button
                                                            type="submit"
                                                            name="delete_trading_group"
                                                            value="1"
                                                            class="action-item primary3">
                                                            <i class="bi bi-trash"></i>
                                                            Delete Trading
                                                        </button>

                                                    </form>

                                                </div>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="7" class="text-center">
                                        No Trading History Found
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

            <!-- =============================================================================
                 TRADING ITEM MODALS (It should open when user clicks on "View Items" button)
           ====================================================================================== -->
            <?php
            $modalStmt = mysqli_prepare($conn, "
        SELECT id, trading_date
        FROM tbl_solar_trading_groups
        WHERE client_id = ?
        ORDER BY trading_date DESC, id DESC
    ");

            mysqli_stmt_bind_param($modalStmt, "i", $client_id);
            mysqli_stmt_execute($modalStmt);

            $modalGroups = mysqli_stmt_get_result($modalStmt);
            ?>

            <?php while ($modal = mysqli_fetch_assoc($modalGroups)): ?>

                <div
                    class="solar-trading-modal"
                    id="tradingModal<?= (int)$modal['id']; ?>"
                    tabindex="-1"
                    role="dialog"
                    aria-hidden="true"
                    aria-modal="true"
                    aria-labelledby="tradingModalTitle<?= (int)$modal['id']; ?>">

                    <div class="solar-trading-modal__dialog" role="document">

                        <div class="solar-trading-modal__surface">

                            <div class="solar-trading-modal__header">

                                <div class="solar-trading-modal__heading">
                                    <span class="solar-trading-modal__icon" aria-hidden="true">
                                        <i class="bi bi-box-seam"></i>
                                    </span>
                                    <div>
                                        <span class="solar-trading-modal__eyebrow">Trading record</span>
                                        <h2
                                            class="solar-trading-modal__title"
                                            id="tradingModalTitle<?= (int)$modal['id']; ?>">
                                            Trading Items
                                        </h2>
                                        <span class="solar-trading-modal__date">
                                            <i class="bi bi-calendar3" aria-hidden="true"></i>
                                            <?= date('d-m-Y', strtotime($modal['trading_date'])); ?>
                                        </span>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    class="solar-trading-modal__close"
                                    data-close-trading-modal
                                    aria-label="Close trading details">
                                    <span aria-hidden="true">&times;</span>
                                </button>

                            </div>

                            <div class="solar-trading-modal__body">

                                <?php
                                $detailStmt = mysqli_prepare($conn, "
                            SELECT *
                            FROM tbl_solar_trading_history
                            WHERE group_id = ?
                            AND client_id = ?
                            ORDER BY Id ASC
                        ");

                                mysqli_stmt_bind_param(
                                    $detailStmt,
                                    "ii",
                                    $modal['id'],
                                    $client_id
                                );

                                mysqli_stmt_execute($detailStmt);
                                $details = mysqli_stmt_get_result($detailStmt);
                                ?>

                                <div class="solar-trading-modal__intro">
                                    <span>Itemized pricing, tax, and total for this record.</span>
                                    <span class="solar-trading-modal__hint">
                                        <i class="bi bi-currency-rupee" aria-hidden="true"></i>
                                        Amounts in INR
                                    </span>
                                </div>

                                <div class="solar-trading-modal__table-wrap">

                                    <table
                                        class="solar-trading-modal__table"
                                        aria-labelledby="tradingModalTitle<?= (int)$modal['id']; ?>">

                                        <thead>
                                            <tr>
                                                <th>Sr.</th>
                                                <th>Item Name</th>
                                                <th>HSN</th>
                                                <th>Qty</th>
                                                <th>Rate</th>
                                                <th>GST</th>
                                                <th>GST Type</th>
                                                <th>GST Amount</th>
                                                <th>Total</th>
                                                <th>Description</th>
                                            </tr>
                                        </thead>

                                        <tbody>

                                            <?php $sr = 1; ?>

                                            <?php while ($item = mysqli_fetch_assoc($details)): ?>

                                                <tr>
                                                    <td><?= $sr++; ?></td>
                                                    <td><?= e($item['item_name']); ?></td>
                                                    <td><?= e($item['hsn_code']); ?></td>
                                                    <td><?= number_format((float)$item['qty'], 2); ?></td>
                                                    <td>₹<?= number_format((float)$item['amount'], 2); ?></td>
                                                    <td><?= number_format((float)$item['gst_rate'], 2); ?>%</td>
                                                    <td><?= e(ucfirst($item['gst_type'])); ?></td>
                                                    <td>₹<?= number_format((float)$item['gst_amount'], 2); ?></td>
                                                    <td>
                                                        <strong>
                                                            ₹<?= number_format((float)$item['grand_total'], 2); ?>
                                                        </strong>
                                                    </td>
                                                    <td><?= e($item['description']); ?></td>
                                                </tr>

                                            <?php endwhile; ?>

                                            <?php mysqli_stmt_close($detailStmt); ?>

                                        </tbody>

                                    </table>

                                </div>

                            </div>

                            <!-- <div class="modal-footer">

                                <button
                                    type="button"
                                    class="action-btn primary2"
                                    data-dismiss="modal">
                                    Close
                                </button>

                            </div> -->

                        </div>

                    </div>

                </div>

            <?php endwhile; ?>

            <?php mysqli_stmt_close($modalStmt); ?>

            <!-- =================================================
         GENERATED INVOICES
    ================================================== -->
            <div class="inquiry-page-header">

                <div>
                    <h3>Generated Invoices</h3>
                    <p>All invoices generated for this client</p>
                </div>

            </div>

            <div class="inquiry-card mb-4">

                <div class="inquiry-table-wrapper">

                    <table class="inquiry-table">

                        <thead>
                            <tr>
                                <th>Sr. No.</th>
                                <th>Invoice No.</th>
                                <th>Client Name</th>
                                <th>Phone</th>
                                <th>Invoice Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (mysqli_num_rows($client_invoices) > 0): ?>

                                <?php $sr = 1; ?>

                                <?php while ($invoice = mysqli_fetch_assoc($client_invoices)): ?>

                                    <tr>

                                        <td class="inquiry-sr"><?= $sr++; ?></td>

                                        <td>
                                            <strong><?= e($invoice['gst_invoice_no']); ?></strong>
                                        </td>

                                        <td class="inquiry-name">
                                            <?= e($invoice['cust_name']); ?>
                                        </td>

                                        <td><?= e($invoice['cust_phone']); ?></td>

                                        <td>
                                            <?= !empty($invoice['invoice_date'])
                                                ? date('d-m-Y', strtotime($invoice['invoice_date']))
                                                : '-'; ?>
                                        </td>

                                        <td class="table-action-cell">

                                            <?php
                                            $pdfPath = $invoice['pdf_file'] ?? '';

                                            if (!empty($pdfPath) && file_exists($pdfPath)):
                                            ?>

                                                <div class="dropdown">

                                                    <button
                                                        class="record-action-btn primary2 dropdown-toggle"
                                                        type="button"
                                                        data-toggle="dropdown">
                                                        Action
                                                    </button>

                                                    <div class="action-sub-buttons dropdown-menu action-menu">

                                                        <!-- VIEW PDF -->
                                                        <a
                                                            class="action-item primary1"
                                                            href="solar-generate-invoice.php?client_id=<?= (int)$invoice['client_id']; ?>&created_at=<?= urlencode($invoice['created_at']); ?>"
                                                            target="_blank">
                                                            <i class="bi bi-file-earmark-pdf text-success"></i>
                                                            View Invoice
                                                        </a>

                                                        <!-- EDIT INVOICE -->
                                                        <a
                                                            class="action-item primary2"
                                                            href="solar-add-invoice.php?client_id=<?= (int)$invoice['client_id']; ?>&edit=1">
                                                            <i class="bi bi-pencil-square text-primary"></i>
                                                            Edit Invoice
                                                        </a>

                                                        <!-- SEND INVOICE -->
                                                        <a
                                                            class="action-item primary4"
                                                            href="send-invoice-email.php?client_id=<?= (int)$invoice['client_id']; ?>&created_at=<?= urlencode($invoice['created_at']); ?>"
                                                            onclick="return confirm('Send invoice to client email?');">
                                                            <i class="bi bi-envelope text-dark"></i>
                                                            Send Invoice
                                                        </a>

                                                        <div class="dropdown-divider"></div>

                                                        <!-- DELETE INVOICE -->
                                                        <form
                                                            action="solar-save-invoice.php"
                                                            method="POST"
                                                            onsubmit="return confirm('Are you sure you want to delete this invoice?');">

                                                            <input type="hidden" name="action" value="delete">

                                                            <input
                                                                type="hidden"
                                                                name="client_id"
                                                                value="<?= (int)$invoice['client_id']; ?>">

                                                            <input
                                                                type="hidden"
                                                                name="created_at"
                                                                value="<?= e($invoice['created_at']); ?>">

                                                            <button
                                                                type="submit"
                                                                class="action-item primary5">
                                                                <i class="bi bi-trash"></i>
                                                                Delete Invoice
                                                            </button>

                                                        </form>

                                                    </div>

                                                </div>

                                            <?php else: ?>

                                                <span class="text-danger">
                                                    PDF Not Available
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="6" class="text-center">
                                        No Invoices Generated For This Client
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    </section>
</section>

<?php
mysqli_stmt_close($invoice_stmt);
mysqli_stmt_close($total_stmt);
mysqli_stmt_close($trading_stmt);

mysqli_close($conn);
?>

<!-- FOOTER SCRIPTS -->
<script>
/* =========================================================
 ACTION MENU (Updated to open drop menu to above the table layout)
========================================================= */

    let activeActionMenu = null;


    function toggleActions(button) {

        // const menu = button.parentElement.querySelector(
        //     '.action-sub-buttons'
        // );

        // Close previously opened dropdown
        const menu = activeActionMenu &&
            activeActionMenu._triggerButton === button ?
            activeActionMenu :
            button.parentElement.querySelector('.action-sub-buttons');

        if (!menu) return;

        if (activeActionMenu) {
            const isSameMenu = activeActionMenu === menu;
            closeActionMenu();

            if (isSameMenu) {
                return;
            }
        }

        // Remember the original parent
        menu._originalParent = menu.parentElement;
        menu._triggerButton = button;

        // Move dropdown outside the table
        document.body.appendChild(menu);

        menu.style.display = 'flex';
        menu.style.visibility = 'hidden';

        activeActionMenu = menu;

        // Get button position
        const rect = button.getBoundingClientRect();

        // Calculate dropdown dimensions
        const menuWidth = menu.offsetWidth;
        const menuHeight = menu.offsetHeight;

        const viewportWidth = window.innerWidth;
        const viewportHeight = window.innerHeight;

        // Horizontal positioning
        let left = rect.right - menuWidth;

        if (left < 10) {
            left = 10;
        }

        if (left + menuWidth > viewportWidth - 10) {
            left = viewportWidth - menuWidth - 10;
        }

        // Vertical positioning - ALWAYS BELOW BUTTON

        const availableHeight = viewportHeight - rect.bottom - 17;

        // Set maximum dropdown height dynamically
        menu.style.maxHeight = Math.max(100, availableHeight) + 'px';

        // Always position below the button
        let top = rect.bottom + 7;


        // Apply position
        menu.style.left = left + 'px';
        menu.style.top = top + 'px';

        menu.style.visibility = 'visible';

        // Apply position
        menu.style.left = left + 'px';
        menu.style.top = top + 'px';

        menu.style.visibility = 'visible';
    }

    // =========================================
    // CLOSE DROPDOWN  (Implemented Later)
    // =========================================

    function closeActionMenu() {

        if (!activeActionMenu) return;

        const menu = activeActionMenu;

        // Restore dropdown to original table cell
        menu._originalParent.appendChild(menu);

        menu.style.display = 'none';
        menu.style.visibility = '';

        menu.style.left = '';
        menu.style.top = '';

        activeActionMenu = null;
    }

    document.addEventListener('click', function (event) {
    const button = event.target.closest(
        '.record-action-btn.dropdown-toggle'
    );

    if (!button) return;

    event.preventDefault();
    toggleActions(button);
});


    // =========================================
    // CLOSE ON OUTSIDE CLICK
    // =========================================

    document.addEventListener('click', function(event) {

        if (!activeActionMenu) return;

        if (
            !activeActionMenu.contains(event.target) &&
            !event.target.closest('.record-action-btn')
        ) {
            closeActionMenu();
        }

    });

    // =========================================
    // CLOSE DROPDOWN WHEN PAGE/TABLE SCROLLS
    // BUT ALLOW INTERNAL DROPDOWN SCROLLING
    // =========================================

    window.addEventListener('scroll', function(event) {

        if (!activeActionMenu) return;

        // Don't close when scrolling inside dropdown
        if (activeActionMenu.contains(event.target)) {
            return;
        }

        // Close when scrolling the page or table
        closeActionMenu();

    }, true);

    window.addEventListener('resize', closeActionMenu);


// Trading item detail modals. The selected trigger points to the
// matching trading group modal through its data-trading-modal value.

    function openTradingModal(modal, trigger) {
        if (!modal) return;

        const actionToggle = activeActionMenu && activeActionMenu._triggerButton;
        modal._returnFocusElement = actionToggle || trigger;

        closeActionMenu();

        document.querySelectorAll('.solar-trading-modal.is-open').forEach(function (openModal) {
            openModal.classList.remove('is-open');
            openModal.setAttribute('aria-hidden', 'true');
        });

        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('solar-trading-modal-open');

        const closeButton = modal.querySelector('[data-close-trading-modal]');
        if (closeButton) closeButton.focus();
    }

    function closeTradingModal(modal) {
        if (!modal) return;

        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');

        if (!document.querySelector('.solar-trading-modal.is-open')) {
            document.body.classList.remove('solar-trading-modal-open');
        }

        if (modal._returnFocusElement) {
            modal._returnFocusElement.focus();
        }
    }

    document.addEventListener('click', function (event) {
        const openTrigger = event.target.closest('[data-trading-modal]');

        if (openTrigger) {
            event.preventDefault();
            const selector = openTrigger.getAttribute('data-trading-modal');
            const modal = selector ? document.querySelector(selector) : null;
            openTradingModal(modal, openTrigger);
            return;
        }

        const closeTrigger = event.target.closest('[data-close-trading-modal]');
        if (closeTrigger) {
            closeTradingModal(closeTrigger.closest('.solar-trading-modal'));
            return;
        }

        if (event.target.classList.contains('solar-trading-modal')) {
            closeTradingModal(event.target);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;

        const openModal = document.querySelector('.solar-trading-modal.is-open');
        if (openModal) closeTradingModal(openModal);
    });
</script>
<script src="js/jquery-3.3.1.js"></script>
<script src="js/bootstrap.js"></script>
<script src="js/jquery.dcjqaccordion.2.7.js"></script>
<script src="js/scripts.js"></script>
<script src="js/jquery.slimscroll.js"></script>
<script src="js/jquery.nicescroll.js"></script>
<script src="js/jquery.scrollTo.js"></script>
<script src="js/search.js"></script>

</body>

</html>

<?php
ob_end_flush();
?>
