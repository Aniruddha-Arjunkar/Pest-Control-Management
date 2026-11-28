<?php

session_start();

/* =========================
   LOGIN CHECK
========================= */

if (!isset($_SESSION['email']) || !isset($_SESSION['role'])) {

    $_SESSION['msg'] = "You must log in first";

    header('location:login.php');
    exit();
}

/* =========================
   LOGOUT
========================= */

if (isset($_GET['logout'])) {

    session_destroy();

    header('location:login.php');
    exit();
}

/* =========================
   DATABASE & HEADER
========================= */

require_once 'db_connect.php';

include 'header.php';

/* =========================
   SEARCH LOGIC
========================= */

$search = trim($_GET['search'] ?? '');

$where = "
    WHERE re_followup_date IS NOT NULL
    AND visit_date IS NULL
    AND service_date IS NULL
";

$params = [];
$types = '';

if ($search !== '') {

    $where .= " AND (
        name LIKE ?
        OR phone LIKE ?
        OR email LIKE ?
        OR address LIKE ?
        OR message LIKE ?
    )";

    $searchValue = "%{$search}%";

    $params = [
        $searchValue,
        $searchValue,
        $searchValue,
        $searchValue,
        $searchValue
    ];

    $types = "sssss";
}

/* =========================
   TOTAL RECORDS
========================= */

$count_sql = "
    SELECT COUNT(*) AS total
    FROM tbl_solar_inquiry
    $where
";

$count_stmt = mysqli_prepare($conn, $count_sql);

if ($types !== '') {
    mysqli_stmt_bind_param($count_stmt, $types, ...$params);
}

mysqli_stmt_execute($count_stmt);

$count_result = mysqli_stmt_get_result($count_stmt);

$count_row = mysqli_fetch_assoc($count_result);

$total_records = (int)($count_row['total'] ?? 0);

mysqli_stmt_close($count_stmt);

/* =========================
   GET INQUIRIES
========================= */

$sql = "
    SELECT
        id,
        name,
        phone,
        email,
        address,
        message,
        re_followup_date
    FROM tbl_solar_inquiry
    $where
    ORDER BY id DESC
";

$stmt = mysqli_prepare($conn, $sql);

if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

/* =========================
   ESCAPE FUNCTION
========================= */

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!-- =========================================
     MAIN CONTENT
========================================= -->

<section id="solar-main-content">

    <section class="outer-wrapper">

        <div class="solar-view-table-page">

            <!-- PAGE HEADER -->

            <div class="solar-table-header">

                <h1>☀️ Solar Re-Followup</h1>

                <p>
                    Showing all solar re-followup inquiry records

                    <span class="record-count">
                        <?= $total_records; ?> Records
                    </span>
                </p>

            </div>

            <!-- MAIN CARD -->

            <div class="solar-table-card">

                <!-- TOP AREA -->

                <div class="solar-table-top-section">

                    <!-- SEARCH -->

                    <form method="GET" class="table-search-wrapper">

                        <span class="table-search-icon">
                            🔍
                        </span>

                        <input
                            type="text"
                            name="search"
                            id="txt_searchall"
                            class="table-record-search"
                            placeholder="Search by name, phone or email..."
                            value="<?= e($search); ?>"
                            autocomplete="off"
                        >

                    </form>

                </div>

                <!-- TABLE -->

                <div
                    class="actual-table-wrapper"
                    id="scrollable-content"
                >

                    <table
                        class="solar-actual-table"
                        id="payments-table"
                    >

                        <thead>

                            <tr>

                                <th>SR. NO.</th>
                                <th>NAME</th>
                                <th>PHONE</th>
                                <th>EMAIL</th>
                                <th>ADDRESS</th>
                                <th>MESSAGE</th>
                                <th>RE-FOLLOWUP DATE</th>
                                <th>ACTION</th>

                            </tr>

                        </thead>

                        <tbody>

                        <?php

                        $sr_no = 1;

                        if ($result && mysqli_num_rows($result) > 0) {

                            while ($row = mysqli_fetch_assoc($result)) {

                                $id = (int)$row['id'];

                        ?>

                            <tr class="data-row">

                                <td class="inquiry-sr">
                                    <?= $sr_no++; ?>
                                </td>

                                <td class="table-name-column">
                                    <?= e($row['name']); ?>
                                </td>

                                <td class="inquiry-phone">
                                    <?= e($row['phone']); ?>
                                </td>

                                <td>
                                    <?= e($row['email']); ?>
                                </td>

                                <td>
                                    <?= e($row['address']); ?>
                                </td>

                                <td class="table-message-column">
                                    <?= e($row['message']); ?>
                                </td>

                                <td class="table-date-column">
                                    <?= e($row['re_followup_date']); ?>
                                </td>

                                <!-- ACTION -->

                                <td class="table-action-cell">

                                    <button
                                        type="button"
                                        class="record-action-btn"
                                        onclick="toggleActions(this)"
                                    >
                                        Action
                                    </button>

                                    <div
                                        class="action-sub-buttons"
                                        style="display:none;"
                                    >

                                        <!-- RE-FOLLOWUP -->

                                        <button
                                            type="button"
                                            class="action-item primary1"
                                            onclick="window.location.href='solar-update-inquiry.php?id=<?= $id; ?>&type=refollowup'"
                                        >
                                            Re-Followup
                                        </button>

                                        <!-- VISIT -->

                                        <button
                                            type="button"
                                            class="action-item primary2"
                                            onclick="window.location.href='solar-update-inquiry.php?id=<?= $id; ?>&type=visit'"
                                        >
                                            Visit
                                        </button>

                                        <!-- SERVICE -->

                                        <button
                                            type="button"
                                            class="action-item primary5"
                                            onclick="window.location.href='solar-update-inquiry.php?id=<?= $id; ?>&type=service'"
                                        >
                                            Service
                                        </button>

                                        <!-- SCHEDULE -->

                                        <button
                                            type="button"
                                            class="action-item primary4"
                                            onclick="window.location.href='solar-update-inquiry.php?id=<?= $id; ?>&type=schedule'"
                                        >
                                            Schedule
                                        </button>

                                    </div>

                                </td>

                            </tr>

                        <?php

                            }

                        } else {

                        ?>

                            <tr class="no-data-row">

                                <td colspan="8" class="no-inquiry">
                                    No Solar Re-Followup Inquiry Found.
                                </td>

                            </tr>

                        <?php } ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    </section>

</section>


<!-- =========================================
     ACTION MENU JAVASCRIPT
========================================= -->

<script>

 let activeActionMenu = null;


    function toggleActions(button) {

        const menu = button.parentElement.querySelector(
            '.action-sub-buttons'
        );

        // Close previously opened dropdown
        if (activeActionMenu) {

            closeActionMenu();

            // Clicking the same button again closes it
            if (activeActionMenu === menu) {
                return;
            }
        }

        // Remember the original parent
        menu._originalParent = menu.parentElement;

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


// CLOSE MENU ON OUTSIDE CLICK

document.addEventListener('click', function(event) {

    if (!event.target.closest('.inquiry-action-cell')) {

        document.querySelectorAll('.action-buttons').forEach(function(menu) {
            menu.style.display = 'none';
        });

        document.querySelectorAll('.action-btn').forEach(function(button) {
            button.textContent = 'Action';
        });

    }

});


// ESC KEY

document.addEventListener('keydown', function(event) {

    if (event.key === 'Escape') {

        document.querySelectorAll('.action-buttons').forEach(function(menu) {
            menu.style.display = 'none';
        });

        document.querySelectorAll('.action-btn').forEach(function(button) {
            button.textContent = 'Action';
        });

    }

});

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

</script>


<!-- JAVASCRIPT FILES -->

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
mysqli_stmt_close($stmt);
mysqli_close($conn);
?>
