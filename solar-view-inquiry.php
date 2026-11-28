<?php

session_start();

// =========================================================
// LOGIN CHECK
// =========================================================

if (!isset($_SESSION['email']) || !isset($_SESSION['role'])) {

    $_SESSION['msg'] = "You must log in first";

    header('Location: login.php');
    exit();
}

// =========================================================
// LOGOUT
// =========================================================

if (isset($_GET['logout'])) {

    session_destroy();

    header('Location: login.php');
    exit();
}

// =========================================================
// DATABASE & HEADER
// =========================================================

require_once 'db_connect.php';

mysqli_set_charset($conn, "utf8mb4");

include 'header.php';


// =========================================================
// SEARCH LOGIC - DATABASE SEARCH
// =========================================================

$search = trim($_GET['search'] ?? '');

$where = "WHERE re_followup_date IS NULL
          AND visit_date IS NULL";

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


// =========================================================
// TOTAL RECORDS
// =========================================================

$count_sql = "
    SELECT COUNT(*) AS total
    FROM tbl_solar_inquiry
    $where
";

$count_stmt = mysqli_prepare($conn, $count_sql);

if (!$count_stmt) {
    die("Count Query Failed: " . mysqli_error($conn));
}

if ($types !== '') {
    mysqli_stmt_bind_param($count_stmt, $types, ...$params);
}

mysqli_stmt_execute($count_stmt);

$count_result = mysqli_stmt_get_result($count_stmt);

$count_row = mysqli_fetch_assoc($count_result);

$total_records = (int)($count_row['total'] ?? 0);


// =========================================================
// GET INQUIRIES
// =========================================================

$sql = "
    SELECT
        id,
        name,
        phone,
        email,
        address,
        message,
        inq_date
    FROM tbl_solar_inquiry
    $where
    ORDER BY id DESC
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die("Inquiry Query Failed: " . mysqli_error($conn));
}

if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);


// =========================================================
// ESCAPE FUNCTION
// =========================================================

function e($value)
{

    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!-- =====================================================
     MAIN CONTENT
===================================================== -->

<section id="solar-main-content">

    <section class="outer-wrapper">

        <div class="solar-view-table-page">

            <!-- PAGE HEADER -->

            <div class="solar-table-header">

                <h1>
                    📋 View Inquiries
                </h1>

                <p>

                    Showing all new inquiry records

                    <span class="record-count">
                        <?= $total_records; ?> Records
                    </span>

                </p>

            </div>


            <!-- =================================================
                 MAIN CARD
            ================================================== -->

            <div class="solar-table-card">


                <!-- =================================================
                     SEARCH - SAME AS REFERENCE
                ================================================== -->

                <div class="solar-table-top-section">

                    <div class="table-search-wrapper">

                        <span class="table-search-icon">
                            🔍
                        </span>

                        <input
                            type="text"
                            id="txt_searchall"
                            class="table-record-search"
                            placeholder="Search by name, phone or message..."
                            autocomplete="off">

                    </div>

                </div>


                <!-- =================================================
                     TABLE
                ================================================== -->

                <div
                    class="actual-table-wrapper refollowup-table-wrapper"
                    id="scrollable-content">

                    <table
                        class="solar-actual-table"
                        id="payments-table">

                        <!-- TABLE HEADER -->

                        <thead>

                            <tr>

                                <th>SR. NO.</th>

                                <th>NAME</th>

                                <th>PHONE</th>

                                <th>EMAIL</th>

                                <th>ADDRESS</th>

                                <th>MESSAGE</th>

                                <th>INQUIRY DATE</th>

                                <th>ACTION</th>

                            </tr>

                        </thead>


                        <!-- TABLE BODY -->

                        <tbody>

                            <?php

                            $sr_no = 1;

                            if ($result && mysqli_num_rows($result) > 0) {

                                while ($row = mysqli_fetch_assoc($result)) {

                                    $id = (int)$row['id'];


                                    // =================================
                                    // CHECK SOLAR QUOTATION
                                    // =================================

                                    $qStmt = mysqli_prepare(
                                        $conn,
                                        "SELECT id
                                     FROM tbl_solar_quotation
                                     WHERE inquiry_id = ?
                                     LIMIT 1"
                                    );

                                    mysqli_stmt_bind_param(
                                        $qStmt,
                                        "i",
                                        $id
                                    );

                                    mysqli_stmt_execute($qStmt);

                                    $qRes = mysqli_stmt_get_result($qStmt);

                                    $quotation = mysqli_fetch_assoc($qRes);

                            ?>

                                    <tr class="data-row">


                                        <!-- SERIAL NUMBER -->

                                        <td class="inquiry-sr">

                                            <?= $sr_no++; ?>

                                        </td>


                                        <!-- NAME -->

                                        <td class="table-name-column">

                                            <?= e($row['name']); ?>

                                        </td>


                                        <!-- PHONE -->

                                        <td class="inquiry-phone">

                                            <?= e($row['phone']); ?>

                                        </td>


                                        <!-- EMAIL -->

                                        <td>

                                            <?= e($row['email']); ?>

                                        </td>


                                        <!-- ADDRESS -->

                                        <td>

                                            <?= e($row['address']); ?>

                                        </td>


                                        <!-- MESSAGE -->

                                        <td class="table-message-column">

                                            <?= e($row['message']); ?>

                                        </td>


                                        <!-- INQUIRY DATE -->

                                        <td class="table-date-column">

                                            <?= e($row['inq_date']); ?>

                                        </td>


                                        <!-- ACTION -->

                                        <!-- <td class="table-action-cell">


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
                                    > -->


                                        <!-- <button
                                            type="button"
                                            class="primary1"
                                        >
                                        <a
                                            href="solar-update-inquiry.php?id=<?= $id; ?>&type=refollowup"
                                        >
                                            Re-Followup
                                        </a>
                                    </button>


                                         <button
                                            type="button"
                                            class="primary2"
                                        >

                                        <a
                                            href="solar-update-inquiry.php?id=<?= $id; ?>&type=visit"
                                            
                                        >
                                            Visit
                                        </a>
                                    </button> -->

                                        <!-- <button
                                            type="button"
                                            class="primary5"
                                        >

                                        <a
                                            href="solar-update-inquiry.php?id=<?= $id; ?>&type=service"
                                        >
                                            Service
                                        </a>
                                    </button>

                                        
                                         <button
                                            type="button"
                                            class="primary4"
                                        >
                                        <a
                                            href="solar-update-inquiry.php?id=<?= $id; ?>&type=schedule"
                                        >
                                            Schedule
                                        </a>
                                    </button> -->


                                        <!-- SEND QUOTATION -->
                                        <!-- <button
                                            type="button"
                                            class="primary1"
                                        >

                                        <a
                                            href="solar-add-quotation.php?inquiry_id=<?= $id; ?>"
                                        >
                                            Add Quotation
                                        </a></button> -->


                                        <!-- FABRICATION -->
                                        <!-- <button
                                            type="button"
                                            class="primary2"
                                        >

                                        <a
                                            href="solar-fabrication_quotation.php?inquiry_id=<?= $id; ?>"
                                        >
                                            Fabrication
                                        </a></button> -->


                                        <!-- VIEW QUOTATION -->

                                        <!-- <?php if ($quotation) { ?>
                                            <button
                                            type="button"
                                            class="primary1"
                                        >

                                            <a
                                                href="solar-view-quotations.php">
                                        
                                         View Quotation
                                            </a></button>

                                        <?php } else { ?>

                                            <span class="quotation-not-added">
                                                Quotation Not Added
                                            </span>

                                        <?php } ?> -->


                                        <!-- DELETE -->
                                        <!-- <button
                                            type="button"
                                            class="primary3"
                                        >

                                        <a
                                            href="solar-delete-inquiry.php?id=<?= $id; ?>"
                                            onclick="return confirm('Are you sure you want to delete this inquiry?');"
                                        >
                                            Delete
                                        </a></button>

                                    </div>

                                </td> -->
                                        <td class="table-action-cell">

                                            <button
                                                type="button"
                                                class="record-action-btn"
                                                onclick="toggleActions(this)">
                                                Actions
                                            </button>

                                            <div class="action-sub-buttons" style="display:none;">

                                                <!-- RE-FOLLOWUP -->
                                                <a
                                                    class="action-item primary1"
                                                    href="solar-update-inquiry.php?id=<?= $id; ?>&type=refollowup">
                                                    Re-Followup
                                                </a>


                                                <!-- VISIT -->
                                                <a
                                                    class="action-item primary2"
                                                    href="solar-update-inquiry.php?id=<?= $id; ?>&type=visit">
                                                    Visit
                                                </a>


                                                <!-- SERVICE -->
                                                <a
                                                    class="action-item primary5"
                                                    href="solar-update-inquiry.php?id=<?= $id; ?>&type=service">
                                                    Service
                                                </a>


                                                <!-- SCHEDULE -->
                                                <a
                                                    class="action-item primary4"
                                                    href="solar-update-inquiry.php?id=<?= $id; ?>&type=schedule">
                                                    Schedule
                                                </a>


                                                <!-- ADD QUOTATION -->
                                                <a
                                                    class="action-item primary1"
                                                    href="solar-add-quotation.php?inquiry_id=<?= $id; ?>">
                                                    Add Quotation
                                                </a>


                                                <!-- FABRICATION -->
                                                <a
                                                    class="action-item primary2"
                                                    href="solar-fabrication_quotation.php?inquiry_id=<?= $id; ?>">
                                                    Fabrication
                                                </a>


                                                <!-- VIEW QUOTATION -->
                                                <?php if ($quotation) { ?>

                                                    <a
                                                        class="action-item primary6"
                                                        href="solar-view-quotations.php">
                                                        View Quotation
                                                    </a>

                                                <?php } else { ?>

                                                    <span class="quotation-not-added">
                                                        Quotation Not Added
                                                    </span>

                                                <?php } ?>


                                                <!-- DELETE -->
                                                <a
                                                    class="action-item primary3"
                                                    href="solar-delete-inquiry.php?id=<?= $id; ?>"
                                                    onclick="return confirm('Are you sure you want to delete this inquiry?');">
                                                    Delete
                                                </a>

                                            </div>

                                        </td>

                                    </tr>


                                <?php

                                }
                            } else {

                                ?>

                                <tr class="no-data-row">

                                    <td colspan="8" class="no-inquiry">

                                        No Inquiry Found.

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


<!-- =====================================================
     BOTTOM HORIZONTAL SCROLL
===================================================== -->

<div class="scroll-sync-wrapper">

    <div class="dummy-scrollbar"></div>

</div>


<!-- =====================================================
     JAVASCRIPT
===================================================== -->

<script>
    /* =========================================================
   ACTION MENU (Updated to open drop menu to above the table layout)
========================================================= */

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

    /* =========================================================
       CLOSE ACTION MENU ON OUTSIDE CLICK
    ========================================================= */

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


    /* =========================================================
       SEARCH - EXACT REFERENCE LOGIC
    ========================================================= */

    const searchInput =
        document.getElementById('txt_searchall');

    if (searchInput) {

        searchInput.addEventListener(
            'keyup',
            function() {

                const searchValue =
                    this.value
                    .toLowerCase()
                    .trim();


                const rows =
                    document.querySelectorAll(
                        '#payments-table tbody tr.data-row'
                    );


                rows.forEach(function(row) {

                    const rowText =
                        row.textContent
                        .toLowerCase();


                    if (
                        rowText.includes(searchValue)
                    ) {

                        row.style.display = '';

                    } else {

                        row.style.display = 'none';

                    }

                });

            }
        );

    }


    /* =========================================================
       SYNCHRONIZED BOTTOM SCROLLBAR
    ========================================================= */

    const dummyScroll =
        document.querySelector(
            '.scroll-sync-wrapper'
        );

    const realScroll =
        document.querySelector(
            '#scrollable-content'
        );


    if (dummyScroll && realScroll) {


        // DUMMY SCROLLBAR TO TABLE

        dummyScroll.addEventListener(
            'scroll',
            function() {

                realScroll.scrollLeft =
                    dummyScroll.scrollLeft;

            }
        );


        // TABLE TO DUMMY SCROLLBAR

        realScroll.addEventListener(
            'scroll',
            function() {

                dummyScroll.scrollLeft =
                    realScroll.scrollLeft;

            }
        );

    }


    /* =========================================================
       CLOSE MENU ON ESC
    ========================================================= */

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


<!-- =====================================================
     EXISTING JAVASCRIPT FILES
===================================================== -->

<script src="js/bootstrap.js"></script>

<script src="js/jquery.dcjqaccordion.2.7.js"></script>

<script src="js/scripts.js"></script>

<script src="js/jquery.slimscroll.js"></script>

<script src="js/jquery.nicescroll.js"></script>

<script src="js/jquery.scrollTo.js"></script>

<script src="js/search.js"></script>


</body>

</html>