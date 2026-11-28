<?php
session_start();

/* LOGIN CHECK */
if (!isset($_SESSION['email'])) {
    header("Location: login.php");
    exit();
}

/* LOGOUT */
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: login.php");
    exit();
}

require_once 'db_connect.php';
include 'header.php';

/* HTML ESCAPE */
function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* SEARCH */
$search = trim($_GET['search'] ?? '');

$where = "WHERE visit_date IS NOT NULL
AND service_date IS NULL";

if ($search !== '') {

    $sql = "SELECT id, name, phone, email, address, message, visit_date
    FROM tbl_solar_inquiry
    $where
    AND (
        name LIKE ?
        OR phone LIKE ?
        OR email LIKE ?
        OR address LIKE ?
        OR message LIKE ?
        )
    ORDER BY id DESC";

    $stmt = $conn->prepare($sql);

    $like = "%".$search."%";

    $stmt->bind_param("sssss", $like, $like, $like, $like, $like);

} else {

    $sql = "SELECT id, name, phone, email, address, message, visit_date
    FROM tbl_solar_inquiry
    $where
    ORDER BY id DESC";

    $stmt = $conn->prepare($sql);
}

$stmt->execute();
$result = $stmt->get_result();

/* TOTAL COUNT */
$count_sql = "SELECT COUNT(*) AS total
FROM tbl_solar_inquiry
$where";

$count_result = $conn->query($count_sql);
$total_count = $count_result->fetch_assoc()['total'] ?? 0;
?>

<section id="solar-main-content">
    <section class="outer-wrapper">

        <div class="solar-view-table-page">

            <!-- PAGE HEADER -->
            <div class="solar-table-header">

                <div>
                    <h1>☀️ Solar Visit Inquiries</h1>
                    <p>
                        Manage your Solar customer visit inquiries
                        <span class="record-count">
                            <?= e($total_count) ?> Records
                        </span>
                    </p>
                </div>

            </div>


            <!-- MAIN CARD -->
            <div class="solar-table-card">

                <!-- SEARCH AREA -->
                <div class="solar-table-top-section">

                    <form method="GET" class="table-search-wrapper">

                        <span class="table-search-icon">🔍</span>

                        <input
                        type="text"
                        name="search"
                        id="txt_searchall"
                        class="table-record-search"
                        placeholder="Search name, phone, email..."
                        value="<?= e($search) ?>"
                        >

                    </form>

                </div>


                <!-- TABLE -->
                <div class="actual-table-wrapper" id="scrollable-content">

                    <table class="solar-actual-table" id="payments-table">

                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Customer Name</th>
                                <th>Phone</th>
                                <th>Email</th>
                                <th>Address</th>
                                <th>Visit Message</th>
                                <th>Visit Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php
                            if ($result && $result->num_rows > 0) {

                                $i = 1;

                                while ($row = $result->fetch_assoc()) {

                                    $id = (int)$row['id'];
                                    ?>

                                    <tr class="data-row">

                                        <td class="inquiry-sr">
                                            <?= $i++ ?>
                                        </td>

                                        <td class="table-name-column">
                                            <?= e($row['name']) ?>
                                        </td>

                                        <td class="inquiry-phone">
                                            <?= e($row['phone']) ?>
                                        </td>

                                        <td>
                                            <?= e($row['email']) ?>
                                        </td>

                                        <td>
                                            <?= e($row['address']) ?>
                                        </td>

                                        <td class="table-message-column">
                                            <?= e($row['message']) ?>
                                        </td>

                                        <td class="table-date-column">
                                            <?= !empty($row['visit_date'])
                                            ? date('d-m-Y', strtotime($row['visit_date']))
                                            : '-' ?>
                                        </td>


                                        <!-- ACTION MENU -->
                                        <td class="table-action-cell">

                                            <button
                                            type="button"
                                            class="record-action-btn"
                                            onclick="toggleActions(this)">
                                            Action
                                        </button>

                                        <div class="action-sub-buttons" style="display:none;">

                                            <!-- 1. Edit Visit -->
                                            
                                                <a class="action-item primary2" href="solar-update-inquiry.php?id=<?= $id; ?>&type=visit">
                                                    Edit Visit
                                                </a>
                                            

                                            <!-- 2. Move to Service -->
                                            
                                                <a class="action-item primary5" href="solar-update-inquiry.php?id=<?= $id; ?>&type=service">
                                                    Move to Service
                                                </a>
                                            

                                            <!-- 3. Schedule -->
                                            
                                                <a class="action-item primary4" href="solar-update-inquiry.php?id=<?= $id; ?>&type=schedule">
                                                    Schedule
                                                </a>
                                            

                                            <!-- 4. Re-Followup -->
                                            
                                                <a class="action-item primary1" href="solar-update-inquiry.php?id=<?= $id; ?>&type=refollowup">
                                                    Re-Followup
                                                </a>
                                           

                                        </div>

                                    </td>

                                </tr>

                                <?php
                            }

                        } else {
                            ?>

                            <tr>
                                <td colspan="8" style="text-align:center;">
                                    No Solar visit inquiries found.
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


<!-- ACTION MENU SCRIPT -->
<script>
    // function toggleActions(button) {

    //     const currentCell = button.closest('.inquiry-action-cell');
    //     const currentMenu = currentCell.querySelector('.action-buttons');

    //     const isOpen = currentMenu.style.display === 'flex';

    //     document.querySelectorAll('.action-buttons').forEach(function(menu) {
    //         menu.style.display = 'none';
    //     });

    //     if (!isOpen) {
    //         currentMenu.style.display = 'flex';
    //     }
    // }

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

/* Close menu when clicking outside */
    document.addEventListener('click', function(event) {

        if (!event.target.closest('.inquiry-action-cell')) {

            document.querySelectorAll('.action-buttons').forEach(function(menu) {
                menu.style.display = 'none';
            });

        }

    });

/* Close menu on Escape */
    document.addEventListener('keydown', function(event) {

        if (event.key === 'Escape') {

            document.querySelectorAll('.action-buttons').forEach(function(menu) {
                menu.style.display = 'none';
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


<script src="js/bootstrap.js"></script>
<script src="js/jquery.dcjqaccordion.2.7.js"></script>
<script src="js/scripts.js"></script>
<script src="js/jquery.slimscroll.js"></script>
<script src="js/jquery.nicescroll.js"></script>
<script src="js/jquery.scrollTo.js"></script>
<script src="js/search.js"></script>

<?php
$stmt->close();
$conn->close();
?>