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
   FIXED WORKS
========================================================= */

$fixed_works = [
    "Structure Installation",
    "Panel Fitting",
    "Wiring & Inverter Installation",
    "Released Order",
    "Generation Meter Fitting and Net Metering"
];

/* =========================================================
   SEARCH CLIENT
========================================================= */

$search = trim($_GET['search'] ?? '');

$stmt = mysqli_prepare($conn, "
    SELECT
        id,
        cust_name,
        cust_phone,
        cust_email
    FROM tbl_solar_client
    WHERE added_by = 'admin'
    AND (
        cust_name LIKE ?
        OR cust_phone LIKE ?
        OR cust_email LIKE ?
    )
    ORDER BY cust_name ASC
");

if (!$stmt) {
    die("Client Query Error: " . mysqli_error($conn));
}

$search_value = "%" . $search . "%";

mysqli_stmt_bind_param(
    $stmt,
    "sss",
    $search_value,
    $search_value,
    $search_value
);

mysqli_stmt_execute($stmt);

$clients = mysqli_stmt_get_result($stmt);

$client_pending = [];

/* =========================================================
   FETCH CLIENT-WISE PENDING WORK
========================================================= */

while ($client = mysqli_fetch_assoc($clients)) {

    $client_id = (int)$client['id'];

    /* FETCH EXISTING WORK RECORDS */

    $work_stmt = mysqli_prepare($conn, "
        SELECT *
        FROM tbl_solar_pending_work
        WHERE client_id = ?
    ");

    if (!$work_stmt) {
        die("Pending Work Query Error: " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param($work_stmt, "i", $client_id);

    mysqli_stmt_execute($work_stmt);

    $result = mysqli_stmt_get_result($work_stmt);

    $existing = [];

    while ($record = mysqli_fetch_assoc($result)) {
        $existing[] = $record;
    }

    mysqli_stmt_close($work_stmt);

    $pending_list = [];
    $matched_descriptions = [];

    /* =====================================================
       FIXED 5 WORK POINTS
    ===================================================== */

    foreach ($fixed_works as $work_name) {

        $found = null;

        foreach ($existing as $record) {

            if ($record['work_description'] === $work_name) {
                $found = $record;
                break;
            }
        }

        if ($found) {

            $matched_descriptions[] = $work_name;

            // Skip completed work
            if ($found['status'] === 'Completed') {
                continue;
            }

            $pending_list[] = [
                'id' => $found['id'],
                'work_description' => $work_name,
                'assigned_to' => $found['assigned_to'],
                'due_date' => $found['due_date'],
                'status' => $found['status'],
                'fixed' => true
            ];
        } else {

            // Virtual pending work (not saved in database)
            $pending_list[] = [
                'id' => 0,
                'work_description' => $work_name,
                'assigned_to' => '',
                'due_date' => '',
                'status' => 'Pending',
                'fixed' => true
            ];
        }
    }

    /* =====================================================
       OLD MANUALLY ADDED PENDING WORK
    ===================================================== */

    foreach ($existing as $record) {

        if (in_array($record['work_description'], $matched_descriptions)) {
            continue;
        }

        if ($record['status'] === 'Completed') {
            continue;
        }

        $pending_list[] = [
            'id' => $record['id'],
            'work_description' => $record['work_description'],
            'assigned_to' => $record['assigned_to'],
            'due_date' => $record['due_date'],
            'status' => $record['status'],
            'fixed' => false
        ];
    }

    /* =====================================================
       ADD ONLY CLIENTS HAVING PENDING WORK
    ===================================================== */

    if (!empty($pending_list)) {

        $client_pending[] = [
            'id' => $client_id,
            'name' => $client['cust_name'],
            'phone' => $client['cust_phone'],
            'email' => $client['cust_email'],
            'works' => $pending_list
        ];
    }
}

$totalClients = count($client_pending);

$totalPendingWorks = 0;

foreach ($client_pending as $client) {
    $totalPendingWorks += count($client['works']);
}

/* =========================================================
   HEADER
========================================================= */

include('header.php');
?>

<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">


<section id="solar-main-content">
    <section class="outer-wrapper">

        <div class="solar-view-table-page">

            <!-- PAGE HEADER -->

            <div class="solar-table-header">

                <h1>☀️ All Pending Work</h1>

                <p>
                    View and manage all pending Solar client work

                    <span class="record-count">
                        <?= $totalClients; ?> Clients
                    </span>

                    <span class="record-count">
                        <?= $totalPendingWorks; ?> Pending Works
                    </span>
                </p>

            </div>



            <!-- SEARCH -->

            <div class="solar-table-top-section">

                <form method="GET" class="table-search-wrapper">

                    <input
                        type="text"
                        name="search"
                        id="txt_searchall"
                        class="table-record-search"
                        placeholder="🔍 Search Solar Client..."
                        value="<?= e($search); ?>">

                </form>

            </div>

            <!-- MAIN CLIENT TABLE -->

            <div class="actual-table-wrapper">

                <table class="solar-actual-table">

                    <thead>
                        <tr>
                            <th>Sr. No.</th>
                            <th>Client Name</th>
                            <th>Phone</th>
                            <th>Email</th>
                            <th>Pending Work</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (!empty($client_pending)): ?>

                            <?php foreach ($client_pending as $index => $client): ?>

                                <?php
                                $collapse_id = "clientWork" . $client['id'];
                                ?>

                                <!-- CLIENT ROW -->

                                <tr class="data-row">

                                    <td class="inquiry-sr">
                                        <?= $index + 1; ?>
                                    </td>

                                    <td class="table-name-column">
                                        <?= e($client['name']); ?>
                                    </td>

                                    <td class="inquiry-phone">
                                        <?= e($client['phone']); ?>
                                    </td>

                                    <td>
                                        <?= e($client['email'] ?: '-'); ?>
                                    </td>

                                    <td>
                                        <span class="pending-badge">
                                            <?= count($client['works']); ?> Pending
                                        </span>
                                    </td>

                                    <td>
                                        <button
                                            class="record-action-btn"
                                            type="button"
                                            data-work-target="#<?= e($collapse_id); ?>"
                                            aria-expanded="false">
                                            <i class="bi bi-eye"></i>
                                            <span>View Pending Work</span>
                                        </button>
                                    </td>

                                </tr>

                                <!-- CLIENT WORK DETAILS TABLE -->

                                <tr class="pending-work-row"
                                    id="<?= e($collapse_id); ?>"
                                    style="display: none;">

                                    <td colspan="6">

                                        <div class="pending-work-inner">

                                            <div class="pending-work-heading">
                                                <span><i class="bi bi-list-check"></i>
                                                    Pending Work Details -
                                                    <?= e($client['name']); ?>
                                                </span>
                                            </div>

                                            <div class="solar-pending-work-table-wrapper">

                                                <table class="solar-pending-work-table">

                                                    <thead>
                                                        <tr>
                                                            <th>Sr. No.</th>
                                                            <th>Work Description</th>
                                                            <th>Assigned To</th>
                                                            <th>Service Date</th>
                                                            <th>Status</th>
                                                            <th>Action</th>
                                                        </tr>
                                                    </thead>

                                                    <tbody>

                                                        <?php foreach ($client['works'] as $i => $work): ?>

                                                            <tr>

                                                                <td>
                                                                    <?= $i + 1; ?>
                                                                </td>

                                                                <td class="pending-work-description">
                                                                    <?= e($work['work_description']); ?>
                                                                </td>

                                                                <td>
                                                                    <?= e($work['assigned_to'] ?: '-'); ?>
                                                                </td>

                                                                <td>
                                                                    <?= e($work['due_date'] ?: '-'); ?>
                                                                </td>

                                                                <td>
                                                                    <span class="pending-status-badge">
                                                                        <?= e($work['status']); ?>
                                                                    </span>
                                                                </td>

                                                                <!-- <td>

                                                                    <?php if ($work['fixed']): ?>

                                                                        <a
                                                                            href="solar-update-pending-work.php?client_id=<?= (int)$client['id']; ?>&work=<?= urlencode($work['work_description']); ?>"
                                                                            class="primary2">
                                                                            <i class="bi bi-pencil-square"></i>
                                                                            Update
                                                                        </a>

                                                                    <?php else: ?>

                                                                        <a
                                                                            href="solar-update-pending-work.php?work_id=<?= (int)$work['id']; ?>"
                                                                            class="update-pending-btn">
                                                                            <i class="bi bi-pencil-square"></i>
                                                                            Update
                                                                        </a>

                                                                    <?php endif; ?>

                                                                </td> -->


                                                                <td>

                                                                    <?php if ($work['fixed']): ?>

                                                                        <button
                                                                            type="button"
                                                                            class="update-pending-btn"
                                                                            onclick="window.location.href='solar-update-pending-work.php?client_id=<?= (int)$client['id']; ?>&work=<?= urlencode($work['work_description']); ?>'">

                                                                            <i class="bi bi-pencil-square"></i>
                                                                            Update
                                                                        </button>

                                                                    <?php else: ?>

                                                                        <button
                                                                            type="button"
                                                                            class="update-pending-btn"
                                                                            onclick="window.location.href='solar-update-pending-work.php?work_id=<?= (int)$work['id']; ?>'">

                                                                            <i class="bi bi-pencil-square"></i>
                                                                            Update
                                                                        </button>

                                                                    <?php endif; ?>

                                                                </td>

                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6" class="pending-empty">
                                    <i class="bi bi-inbox" style="font-size:25px;"></i>
                                    <br>
                                    No Pending Work Found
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

<!-- FOOTER SCRIPTS -->

<script src="js/bootstrap.js"></script>
<script src="js/jquery.dcjqaccordion.2.7.js"></script>
<script src="js/scripts.js"></script>
<script src="js/jquery.slimscroll.js"></script>
<script src="js/jquery.nicescroll.js"></script>
<script src="js/jquery.scrollTo.js"></script>
<script src="js/search.js"></script>
<script>
    document.addEventListener('click', function(e) {
        const button = e.target.closest(
            '.record-action-btn[data-work-target]'
        );

        if (!button) return;

        const targetSelector = button.getAttribute('data-work-target');
        const workRow = document.querySelector(targetSelector);

        if (!workRow) return;

        // Remember whether the clicked record was already open.
        const isOpen = workRow.style.display === 'table-row';

        // Close every pending-work table and reset each button.
        document
            .querySelectorAll('.record-action-btn[data-work-target]')
            .forEach(function(otherButton) {
                const otherRow = document.querySelector(
                    otherButton.getAttribute('data-work-target')
                );

                if (otherRow) {
                    otherRow.style.display = 'none';
                }

                otherButton.setAttribute('aria-expanded', 'false');

                const text = otherButton.querySelector('span');
                if (text) text.textContent = 'View Pending Work';

                const icon = otherButton.querySelector('i');
                if (icon) icon.className = 'bi bi-eye';
            });

        // Open the clicked record unless it was already open.
        if (!isOpen) {
            workRow.style.display = 'table-row';
            button.setAttribute('aria-expanded', 'true');

            const text = button.querySelector('span');
            if (text) text.textContent = 'Hide Pending Work';

            const icon = button.querySelector('i');
            if (icon) icon.className = 'bi bi-eye-slash';
        }
    });
</script>
</body>

</html>

<?php
mysqli_stmt_close($stmt);
mysqli_close($conn);
?>