<?php
session_start();

// Only ADMIN accounts can access this page
if (!isset($_SESSION['USER_ID']) || $_SESSION['ROLE'] != 'ADMIN') {
    header("Location: login.php");
    exit();
}

// Database connection
$serverName="LAPTOP-CO3KIA2N\SQLEXPRESS";
$connectionOptions=[
    "Database"=>"DLSU",
    "Uid"=>"",
    "PWD"=>""
];

$conn=sqlsrv_connect($serverName,$connectionOptions);

if ($conn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$message="";

// Add a new venue
// every venue needs a venue manager, so the admin has to choose one (NEW)
// the venue is ACTIVE right away because the admin is the one who approves venues
if (isset($_POST['add_venue'])) {

    $venueName=trim($_POST['venue_name']);
    //the F_VENUES table stores the location in the CITY column
    $address=trim($_POST['address']);
    $description=trim($_POST['description']);
    $website=trim($_POST['website']);
    $managerID=isset($_POST['manager_id']) ? $_POST['manager_id'] : "";

    if ($managerID=="" || !ctype_digit($managerID)) {
        $message="Please choose a venue manager for this venue.";
    }
    else {

        // the chosen account must really be a venue manager
        $sqlManagerCheck="SELECT USER_ID FROM F_USERS WHERE USER_ID='$managerID' AND ROLE='VENUE_MANAGER'";
        $resultManagerCheck=sqlsrv_query($conn,$sqlManagerCheck);

        // a venue name can only be used once
        $sqlNameCheck="SELECT VENUE_ID FROM F_VENUES WHERE VENUE_NAME='$venueName'";
        $resultNameCheck=sqlsrv_query($conn,$sqlNameCheck);

        if ($resultManagerCheck === false || !sqlsrv_fetch_array($resultManagerCheck,SQLSRV_FETCH_ASSOC)) {
            $message="The selected account is not a venue manager.";
        }
        elseif ($resultNameCheck !== false && sqlsrv_fetch_array($resultNameCheck,SQLSRV_FETCH_ASSOC)) {
            $message="A venue with this name already exists.";
        }
        else {

            // two tables are updated (venue and manager link), so a transaction is used
            // if one of them fails, nothing is saved
            sqlsrv_begin_transaction($conn);

            $descriptionValue=$description=="" ? "NULL" : "'$description'";
            $websiteValue=$website=="" ? "NULL" : "'$website'";
            $sqlAddVenue="
                INSERT INTO F_VENUES
                (VENUE_NAME,CITY,DESCRIPTION,WEBSITE_URL,IS_ACTIVE,VENUE_STATUS)
                OUTPUT INSERTED.VENUE_ID
                VALUES ('$venueName','$address',$descriptionValue,$websiteValue,1,'ACTIVE')
            ";

            $resultAddVenue=sqlsrv_query($conn,$sqlAddVenue);

            $newVenueRow=($resultAddVenue!==false) ? sqlsrv_fetch_array($resultAddVenue,SQLSRV_FETCH_ASSOC) : false;

            // links the new venue to the chosen venue manager
            $linked=false;

            if ($newVenueRow) {
                $sqlLink="INSERT INTO F_VENUE_MANAGERS (USER_ID,VENUE_ID) VALUES ('$managerID','{$newVenueRow['VENUE_ID']}')";
                $linked=sqlsrv_query($conn,$sqlLink);
            }

            if ($linked) {
                sqlsrv_commit($conn);
                $message="Venue added successfully and assigned to its venue manager!";
            }
            else {
                sqlsrv_rollback($conn);
                $message="Unable to add venue. Please check the required fields.";
            }
        }
    }
}

// Add a court to a venue
if (isset($_POST['add_court'])) {

    $venueID=$_POST['venue_id'];
    $courtName=trim($_POST['court_name']);
    $hourlyRate=$_POST['hourly_rate'];

    $sqlAddCourt="
        INSERT INTO F_COURTS
        (VENUE_ID,COURT_NAME,HOURLY_RATE,IS_ACTIVE)
        VALUES ('$venueID','$courtName','$hourlyRate',1)
    ";

    $resultAddCourt=sqlsrv_query($conn,$sqlAddCourt);

    if ($resultAddCourt === false) {
        $message="Unable to add court. Please check the information.";
    }
    else {
        $message="Court added successfully!";
    }
}

// Approve, deactivate or reactivate a venue (NEW)
// VENUE_STATUS has 3 values:
//   PENDING  = registered by a venue manager, waiting for approval
//   ACTIVE   = approved, shown to players and can be booked
//   INACTIVE = deactivated by the admin, hidden from players
// IS_ACTIVE is kept in sync (1 for ACTIVE, 0 for the others) because the other pages use it
if (isset($_POST['change_status'])) {

    $venueID=$_POST['venue_id'];
    $newStatus=$_POST['new_status'];

    if (!in_array($newStatus,['ACTIVE','INACTIVE'])) {
        $message="Invalid status.";
    }
    else {

        $isActive=($newStatus=='ACTIVE') ? 1 : 0;

        $sqlChangeStatus="UPDATE F_VENUES SET VENUE_STATUS='$newStatus', IS_ACTIVE='$isActive' WHERE VENUE_ID='$venueID'";

        $resultChangeStatus=sqlsrv_query($conn,$sqlChangeStatus);

        if ($resultChangeStatus === false) {
            $message="Unable to update the venue.";
        }
        else {
            $message=($newStatus=='ACTIVE') ? "Venue is now active and visible to players." : "Venue deactivated.";
        }
    }
}

// Get venues
// the venues waiting for approval (PENDING) are shown first
// MANAGER_NAME is the venue manager assigned to the venue
$sqlVenues="
    SELECT V.VENUE_ID,V.VENUE_NAME,V.CITY,V.DESCRIPTION,V.WEBSITE_URL,V.IS_ACTIVE,V.VENUE_STATUS,
           (SELECT TOP 1 U.FIRST_NAME+' '+U.LAST_NAME
            FROM F_VENUE_MANAGERS VM
            INNER JOIN F_USERS U ON VM.USER_ID=U.USER_ID
            WHERE VM.VENUE_ID=V.VENUE_ID) AS MANAGER_NAME
    FROM F_VENUES V
    ORDER BY CASE V.VENUE_STATUS WHEN 'PENDING' THEN 0 WHEN 'ACTIVE' THEN 1 ELSE 2 END, V.VENUE_ID DESC
";

$resultVenues=sqlsrv_query($conn,$sqlVenues);

// Get the venue managers (for the "Add New Venue" form)
$sqlManagers="
    SELECT USER_ID,FIRST_NAME,LAST_NAME,EMAIL
    FROM F_USERS
    WHERE ROLE='VENUE_MANAGER'
    ORDER BY FIRST_NAME,LAST_NAME
";

$resultManagers=sqlsrv_query($conn,$sqlManagers);

$managerList=[];

while ($managerRow=sqlsrv_fetch_array($resultManagers,SQLSRV_FETCH_ASSOC)) {
    $managerList[]=$managerRow;
}

// Get courts and their venue names
$sqlCourts="
    SELECT C.COURT_ID,C.COURT_NAME,C.HOURLY_RATE,C.IS_ACTIVE,
           V.VENUE_NAME
    FROM F_COURTS C
    INNER JOIN F_VENUES V ON C.VENUE_ID=V.VENUE_ID
    ORDER BY V.VENUE_NAME,C.COURT_NAME
";

$resultCourts=sqlsrv_query($conn,$sqlCourts);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Venues | The Dink Club</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="adminvenuesstyle.css">
</head>

<body>

<nav class="navbar navbar-expand-lg admin-nav">
    <div class="container">
        <a class="navbar-brand" href="admin.php">THE DINK CLUB</a>

        <div class="navbar-nav ms-auto">
            <a class="nav-link" href="admin.php">Dashboard</a>
            <a class="nav-link" href="adminusers.php">Users</a>
            <a class="nav-link active" href="adminvenues.php">Venues</a>
            <a class="nav-link" href="logout.php">Log Out</a>
        </div>
    </div>
</nav>

<div class="container admin-container">

    <div class="admin-heading">
        <p class="small-label">ADMINISTRATION</p>
        <h1>Manage Venues</h1>
        <p>Add venues and their available courts.</p>
    </div>

    <?php if (!empty($message)) { ?>
        <div class="alert alert-info">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php } ?>

    <div class="row g-4">

        <div class="col-lg-6">
            <div class="admin-form-card">
                <h3>Add New Venue</h3>

                <form method="POST">

                    <label class="form-label">Venue Name</label>
                    <input type="text" name="venue_name"
                        class="form-control mb-3" required>

                    <label class="form-label">City</label>
                    <input type="text" name="address"
                        class="form-control mb-3" required>

                    <label class="form-label">Description</label>
                    <textarea name="description"
                        class="form-control mb-3" rows="3"></textarea>

                    <label class="form-label">Website URL</label>
                    <input type="url" name="website"
                        class="form-control mb-3">

                    <!--Every venue needs a venue manager (NEW)-->
                    <label class="form-label">Venue Manager</label>

                    <?php if (count($managerList)==0) { ?>

                        <p class="text-muted">
                            There are no venue managers yet. A venue manager is created when the owner
                            uses "Register Your Venue", or when you change a user's role to
                            Venue Manager in the Users page.
                        </p>

                    <?php } else { ?>

                        <select name="manager_id" class="form-select mb-3" required>
                            <option value="">Choose a venue manager</option>

                            <?php foreach ($managerList as $manager) { ?>
                                <option value="<?php echo $manager['USER_ID']; ?>">
                                    <?php echo htmlspecialchars($manager['FIRST_NAME']." ".$manager['LAST_NAME']." (".$manager['EMAIL'].")"); ?>
                                </option>
                            <?php } ?>
                        </select>

                    <?php } ?>

                    <button type="submit" name="add_venue"
                        class="btn admin-button"
                        <?php if (count($managerList)==0) echo 'disabled'; ?>>
                        Add Venue
                    </button>

                </form>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="admin-form-card">
                <h3>Add Court</h3>

                <form method="POST">

                    <label class="form-label">Select Venue</label>

                    <select name="venue_id" class="form-select mb-3" required>
                        <option value="">Choose a venue</option>

                        <?php
                        $venueOptions=sqlsrv_query(
                            $conn,
                            "SELECT VENUE_ID,VENUE_NAME FROM F_VENUES WHERE IS_ACTIVE=1 ORDER BY VENUE_NAME"
                        );

                        while ($venue=sqlsrv_fetch_array($venueOptions,SQLSRV_FETCH_ASSOC)) {
                        ?>
                            <option value="<?php echo $venue['VENUE_ID']; ?>">
                                <?php echo htmlspecialchars($venue['VENUE_NAME']); ?>
                            </option>
                        <?php } ?>

                    </select>

                    <label class="form-label">Court Name</label>
                    <input type="text" name="court_name"
                        class="form-control mb-3" required>

                    <label class="form-label">Hourly Rate</label>
                    <input type="number" name="hourly_rate"
                        class="form-control mb-3"
                        min="0" step="0.01" required>

                    <button type="submit" name="add_court"
                        class="btn admin-button">
                        Add Court
                    </button>

                </form>
            </div>
        </div>

    </div>

    <div class="admin-list-section">
        <h3>Existing Venues</h3>

        <div class="table-responsive">
            <table class="table admin-table">
                <thead>
                    <tr>
                        <th>Venue ID</th>
                        <th>Venue Name</th>
                        <th>City</th>
                        <th>Venue Manager</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>
                    <?php while ($venue=sqlsrv_fetch_array($resultVenues,SQLSRV_FETCH_ASSOC)) { ?>
                        <tr>
                            <td><?php echo $venue['VENUE_ID']; ?></td>
                            <td><?php echo htmlspecialchars($venue['VENUE_NAME']); ?></td>
                            <td><?php echo htmlspecialchars($venue['CITY'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($venue['MANAGER_NAME'] ?? 'None'); ?></td>
                            <td>
                                <?php
                                if ($venue['VENUE_STATUS']=='PENDING') {
                                    echo 'Pending approval';
                                } elseif ($venue['VENUE_STATUS']=='ACTIVE') {
                                    echo 'Active';
                                } else {
                                    echo 'Inactive (deactivated)';
                                }
                                ?>
                            </td>

                            <!--Approve, deactivate or reactivate the venue (NEW)-->
                            <td>
                                <form method="POST">
                                    <input type="hidden" name="venue_id"
                                        value="<?php echo $venue['VENUE_ID']; ?>">

                                    <!--ACTIVE venues can be deactivated, the others can be approved/reactivated-->
                                    <input type="hidden" name="new_status"
                                        value="<?php echo $venue['VENUE_STATUS']=='ACTIVE' ? 'INACTIVE' : 'ACTIVE'; ?>">

                                    <button type="submit" name="change_status"
                                        class="btn admin-button btn-sm">
                                        <?php
                                        if ($venue['VENUE_STATUS']=='PENDING') {
                                            echo 'Approve';
                                        } elseif ($venue['VENUE_STATUS']=='ACTIVE') {
                                            echo 'Deactivate';
                                        } else {
                                            echo 'Reactivate';
                                        }
                                        ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="admin-list-section">
        <h3>Existing Courts</h3>

        <div class="table-responsive">
            <table class="table admin-table">
                <thead>
                    <tr>
                        <th>Court ID</th>
                        <th>Court Name</th>
                        <th>Venue</th>
                        <th>Hourly Rate</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                    <?php while ($court=sqlsrv_fetch_array($resultCourts,SQLSRV_FETCH_ASSOC)) { ?>
                        <tr>
                            <td><?php echo $court['COURT_ID']; ?></td>
                            <td><?php echo htmlspecialchars($court['COURT_NAME']); ?></td>
                            <td><?php echo htmlspecialchars($court['VENUE_NAME']); ?></td>
                            <td>₱<?php echo number_format((float)$court['HOURLY_RATE'],2); ?></td>
                            <td><?php echo $court['IS_ACTIVE'] ? 'Active' : 'Inactive'; ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

</body>
</html>