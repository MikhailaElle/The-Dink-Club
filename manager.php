<?php
session_start();

// Only VENUE_MANAGER accounts can access this page
if (!isset($_SESSION['USER_ID']) || $_SESSION['ROLE'] != 'VENUE_MANAGER') {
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

// Loads the shared helper functions (functions.php)
require_once "functions.php";

// Moves finished bookings to the history (COMPLETED / EXPIRED) so the courts are open again
updatePastRecords($conn);

$userID=$_SESSION['USER_ID'];
$message="";

// Add a court to an assigned venue
if (isset($_POST['add_court'])) {

    $venueID=$_POST['venue_id'];
    $courtName=trim($_POST['court_name']);
    $hourlyRate=$_POST['hourly_rate'];

    // Check that this venue belongs to the logged-in manager
    $sqlCheck="
        SELECT VENUE_ID
        FROM F_VENUE_MANAGERS
        WHERE USER_ID='$userID' AND VENUE_ID='$venueID'
    ";

    $resultCheck=sqlsrv_query($conn,$sqlCheck);

    if ($resultCheck === false || !sqlsrv_fetch_array($resultCheck,SQLSRV_FETCH_ASSOC)) {
        $message="You are not allowed to manage this venue.";
    }
    else {

        $sqlAdd="
            INSERT INTO F_COURTS
            (VENUE_ID,COURT_NAME,HOURLY_RATE,IS_ACTIVE)
            VALUES ('$venueID','$courtName','$hourlyRate',1)
        ";

        $resultAdd=sqlsrv_query($conn,$sqlAdd);

        if ($resultAdd === false) {
            // shows the real database error, so it is easier to find the problem
            // (you can remove the details later and keep only the first sentence)
            $databaseErrors=sqlsrv_errors();
            $message="Unable to add court. ".($databaseErrors ? $databaseErrors[0]['message'] : "");
        }
        else {
            $message="Court added successfully!";
        }
    }
}

// Register another venue under the same manager account (NEW)
// One account can manage many venues, because the link is saved in F_VENUE_MANAGERS
// The new venue is PENDING until the Admin approves it (the same as in registervenue.php)
if (isset($_POST['add_venue'])) {

    $newVenueName=trim($_POST['venue_name']);
    $newCity=trim($_POST['city']);
    $newDescription=trim($_POST['description']);
    $newWebsite=trim($_POST['website']);
    $newWebsiteScheme=parse_url($newWebsite,PHP_URL_SCHEME);

    if ($newVenueName=="" || $newCity=="") {
        $message="Please enter the venue name and the city.";
    }
    elseif (strlen($newVenueName)>150 || strlen($newCity)>100 || strlen($newDescription)>500) {
        $message="One or more venue fields are too long.";
    }
    elseif ($newWebsite!="" && (filter_var($newWebsite,FILTER_VALIDATE_URL)===false || !in_array($newWebsiteScheme,['http','https']))) {
        $message="Please enter a valid website link that starts with http:// or https://";
    }
    else {

        // a venue name can only be used once
        $sqlNameCheck="SELECT VENUE_ID FROM F_VENUES WHERE VENUE_NAME='$newVenueName'";
        $resultNameCheck=sqlsrv_query($conn,$sqlNameCheck);

        if ($resultNameCheck !== false && sqlsrv_fetch_array($resultNameCheck,SQLSRV_FETCH_ASSOC)) {
            $message="A venue with this name is already registered.";
        }
        else {

            // two tables are updated, so a transaction is used (if one fails, nothing is saved)
            sqlsrv_begin_transaction($conn);

            $sqlNewVenue="
                INSERT INTO F_VENUES (VENUE_NAME,CITY,DESCRIPTION,WEBSITE_URL,IS_ACTIVE,VENUE_STATUS)
                OUTPUT INSERTED.VENUE_ID
                VALUES ('$newVenueName','$newCity',".($newDescription=="" ? "NULL" : "'$newDescription'").",".($newWebsite=="" ? "NULL" : "'$newWebsite'").",0,'PENDING')
            ";

            $resultNewVenue=sqlsrv_query($conn,$sqlNewVenue);

            $newVenueRow=($resultNewVenue!==false) ? sqlsrv_fetch_array($resultNewVenue,SQLSRV_FETCH_ASSOC) : false;

            $newLink=false;

            if ($newVenueRow) {
                $sqlNewLink="INSERT INTO F_VENUE_MANAGERS (USER_ID,VENUE_ID) VALUES ('$userID','{$newVenueRow['VENUE_ID']}')";
                $newLink=sqlsrv_query($conn,$sqlNewLink);
            }

            if ($newLink) {
                sqlsrv_commit($conn);
                $message="Venue submitted! It is now waiting for the Admin's approval.";
            }
            else {
                sqlsrv_rollback($conn);
                $message="Unable to register the venue. Please try again.";
            }
        }
    }
}

// Rename a court and/or change its hourly rate (NEW)
if (isset($_POST['edit_court'])) {

    $courtID=$_POST['court_id'];
    $newCourtName=trim($_POST['court_name']);
    $newRate=$_POST['hourly_rate'];

    if (!ctype_digit($courtID) || $newCourtName=="" || !is_numeric($newRate) || $newRate<0) {
        $message="Please enter a court name and a valid hourly rate.";
    }
    elseif (strlen($newCourtName)>100) {
        $message="The court name is too long (100 characters maximum).";
    }
    else {

        // The court must belong to a venue assigned to this manager
        $sqlEditCourt="
            UPDATE C
            SET C.COURT_NAME='$newCourtName', C.HOURLY_RATE='$newRate'
            FROM F_COURTS C
            INNER JOIN F_VENUE_MANAGERS VM ON C.VENUE_ID=VM.VENUE_ID
            WHERE C.COURT_ID='$courtID' AND VM.USER_ID='$userID'
        ";

        $resultEditCourt=sqlsrv_query($conn,$sqlEditCourt);

        if ($resultEditCourt !== false && sqlsrv_rows_affected($resultEditCourt) > 0) {
            $message="Court updated successfully!";
        }
        else {
            $databaseErrors=sqlsrv_errors();
            $message="Unable to update the court. ".($databaseErrors ? $databaseErrors[0]['message'] : "");
        }
    }
}

// Delete a court (NEW)
// A court can only be deleted if it has never been booked and never used for an open play,
// so the booking history is never lost. If it has been used, deactivate it instead.
if (isset($_POST['delete_court'])) {

    $courtID=$_POST['court_id'];

    if (!ctype_digit($courtID)) {
        $message="Invalid court selected.";
    }
    else {

        // One statement checks everything: the court belongs to this manager's venue
        // and it has no bookings and no open-play sessions
        $sqlDeleteCourt="
            DELETE C
            FROM F_COURTS C
            INNER JOIN F_VENUE_MANAGERS VM ON C.VENUE_ID=VM.VENUE_ID
            WHERE C.COURT_ID='$courtID' AND VM.USER_ID='$userID'
            AND NOT EXISTS (SELECT 1 FROM F_COURT_BOOKINGS B WHERE B.COURT_ID=C.COURT_ID)
            AND NOT EXISTS (SELECT 1 FROM F_OPEN_PLAY_SESSIONS S WHERE S.COURT_ID=C.COURT_ID)
        ";

        $resultDeleteCourt=sqlsrv_query($conn,$sqlDeleteCourt);

        if ($resultDeleteCourt !== false && sqlsrv_rows_affected($resultDeleteCourt) > 0) {
            $message="Court deleted.";
        }
        else {
            $message="This court cannot be deleted because it has bookings or open-play sessions. Please deactivate it instead.";
        }
    }
}

// Activate or deactivate a court (NEW)
// A deactivated court no longer appears when players book a court
if (isset($_POST['toggle_court'])) {

    $courtID=$_POST['court_id'];
    $makeActive=($_POST['make_active']=='1') ? 1 : 0;

    // The court must belong to a venue assigned to this manager
    $sqlToggle="
        UPDATE C
        SET C.IS_ACTIVE='$makeActive'
        FROM F_COURTS C
        INNER JOIN F_VENUE_MANAGERS VM ON C.VENUE_ID=VM.VENUE_ID
        WHERE C.COURT_ID='$courtID' AND VM.USER_ID='$userID'
    ";

    $resultToggle=sqlsrv_query($conn,$sqlToggle);

    if ($resultToggle !== false && sqlsrv_rows_affected($resultToggle) > 0) {
        $message=$makeActive ? "Court activated." : "Court deactivated.";
    }
    else {
        $message="Unable to update the court.";
    }
}

// Upload or change the venue photo (NEW)
if (isset($_POST['upload_photo'])) {

    $venueID=$_POST['venue_id'];

    // Check that this venue belongs to the logged-in manager
    $sqlCheck="
        SELECT VENUE_ID
        FROM F_VENUE_MANAGERS
        WHERE USER_ID='$userID' AND VENUE_ID='$venueID'
    ";

    $resultCheck=sqlsrv_query($conn,$sqlCheck);

    if ($resultCheck === false || !sqlsrv_fetch_array($resultCheck,SQLSRV_FETCH_ASSOC)) {
        $message="You are not allowed to manage this venue.";
    }
    elseif (!isset($_FILES['venue_photo']) || $_FILES['venue_photo']['error'] !== UPLOAD_ERR_OK) {
        $message="Please choose a photo to upload.";
    }
    else {

        $file=$_FILES['venue_photo'];

        // Only real JPG, PNG or WEBP images are accepted
        $allowedTypes=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];

        // getimagesize() reads the real file, so a renamed non-image file is rejected
        $imageInfo=@getimagesize($file['tmp_name']);

        if ($imageInfo === false || !isset($allowedTypes[$imageInfo['mime']])) {
            $message="Please upload a JPG, PNG or WEBP image.";
        }
        elseif ($file['size'] > 3*1024*1024) {
            $message="The photo must be 3 MB or smaller.";
        }
        else {

            // Creates a new file name so uploaded photos never replace each other
            $newName="venue-".(int)$venueID."-".time().".".$allowedTypes[$imageInfo['mime']];

            // The photo is saved inside the images folder
            if (move_uploaded_file($file['tmp_name'],__DIR__."/images/".$newName)) {

                $photoPath="images/".$newName;
                $sqlPhoto="UPDATE F_VENUES SET IMAGE_PATH='$photoPath' WHERE VENUE_ID='$venueID'";
                $resultPhoto=sqlsrv_query($conn,$sqlPhoto);

                if ($resultPhoto === false) {
                    $message="The photo was uploaded but could not be saved.";
                }
                else {
                    $message="Venue photo updated successfully!";
                }
            }
            else {
                $message="Unable to save the photo. Please check the images folder.";
            }
        }
    }
}

// Confirm, decline or cancel a booking (NEW)
// PENDING -> CONFIRMED (confirm) or DECLINED (decline)
// CONFIRMED -> CANCELLED (cancel)
if (isset($_POST['booking_action'])) {

    $bookingID=$_POST['booking_id'];
    $action=$_POST['booking_action'];

    // Each action: [new status, status the booking must have right now]
    $actions=[
        'confirm'=>['CONFIRMED','PENDING'],
        'decline'=>['DECLINED','PENDING'],
        'cancel'=>['CANCELLED','CONFIRMED']
    ];

    if (!ctype_digit($bookingID) || !isset($actions[$action])) {
        $message="Invalid booking action.";
    }
    else {

        $newStatus=$actions[$action][0];
        $requiredStatus=$actions[$action][1];

        // The booking must belong to a court of a venue assigned to this manager
        $sqlBookingAction="
            UPDATE B
            SET B.BOOKING_STATUS='$newStatus'
            FROM F_COURT_BOOKINGS B
            INNER JOIN F_COURTS C ON B.COURT_ID=C.COURT_ID
            INNER JOIN F_VENUE_MANAGERS VM ON C.VENUE_ID=VM.VENUE_ID
            WHERE B.BOOKING_ID='$bookingID' AND VM.USER_ID='$userID' AND B.BOOKING_STATUS='$requiredStatus'
        ";

        $resultAction=sqlsrv_query($conn,$sqlBookingAction);

        if ($resultAction !== false && sqlsrv_rows_affected($resultAction) > 0) {

            // A declined/cancelled booking can no longer host an open play, so that session is cancelled too
            if ($newStatus != 'CONFIRMED') {
                cancelLinkedSession($conn,$bookingID);
            }

            $message="Booking updated: ".$newStatus.".";
        }
        else {
            $message="This booking can no longer be updated.";
        }
    }
}

// Get the manager's assigned venues
// (all venues are shown, including the ones still waiting for the admin's approval)
$sqlMyVenues="
    SELECT V.VENUE_ID,V.VENUE_NAME,V.CITY,V.DESCRIPTION,V.IMAGE_PATH,V.IS_ACTIVE,V.VENUE_STATUS
    FROM F_VENUES V
    INNER JOIN F_VENUE_MANAGERS VM ON V.VENUE_ID=VM.VENUE_ID
    WHERE VM.USER_ID='$userID'
";

$resultMyVenues=sqlsrv_query($conn,$sqlMyVenues);

$myVenues=[];

while ($venue=sqlsrv_fetch_array($resultMyVenues,SQLSRV_FETCH_ASSOC)) {
    $myVenues[]=$venue;
}

// Get courts belonging to the manager's assigned venues
// (active and inactive courts are shown so a court can be activated again)
// TOTAL_USES counts the bookings and open plays of the court (a court with uses cannot be deleted)
$sqlMyCourts="
    SELECT C.COURT_ID,C.COURT_NAME,C.HOURLY_RATE,C.IS_ACTIVE,V.VENUE_NAME,
           (SELECT COUNT(*) FROM F_COURT_BOOKINGS B WHERE B.COURT_ID=C.COURT_ID)
         + (SELECT COUNT(*) FROM F_OPEN_PLAY_SESSIONS S WHERE S.COURT_ID=C.COURT_ID) AS TOTAL_USES
    FROM F_COURTS C
    INNER JOIN F_VENUES V ON C.VENUE_ID=V.VENUE_ID
    INNER JOIN F_VENUE_MANAGERS VM ON V.VENUE_ID=VM.VENUE_ID
    WHERE VM.USER_ID='$userID'
    ORDER BY V.VENUE_NAME,C.COURT_NAME
";

$resultMyCourts=sqlsrv_query($conn,$sqlMyCourts);

// Get bookings for the manager's assigned venues
$sqlMyBookings="
    SELECT B.BOOKING_ID,B.BOOKING_DATE,B.START_TIME,B.END_TIME,
           B.BOOKING_STATUS,U.FIRST_NAME,U.LAST_NAME,
           C.COURT_NAME,V.VENUE_NAME
    FROM F_COURT_BOOKINGS B
    INNER JOIN F_COURTS C ON B.COURT_ID=C.COURT_ID
    INNER JOIN F_VENUES V ON C.VENUE_ID=V.VENUE_ID
    INNER JOIN F_VENUE_MANAGERS VM ON V.VENUE_ID=VM.VENUE_ID
    INNER JOIN F_USERS U ON B.USER_ID=U.USER_ID
    WHERE VM.USER_ID='$userID'
    ORDER BY B.BOOKING_DATE DESC,B.START_TIME DESC
";

$resultMyBookings=sqlsrv_query($conn,$sqlMyBookings);

// Separates the bookings into groups so the manager can track them easily
// PENDING = waiting for the manager, CONFIRMED = upcoming games, the rest = history
$pendingBookings=[];
$confirmedBookings=[];
$historyBookings=[];

while ($booking=sqlsrv_fetch_array($resultMyBookings,SQLSRV_FETCH_ASSOC)) {

    if ($booking['BOOKING_STATUS']=='PENDING') {
        $pendingBookings[]=$booking;
    }
    elseif ($booking['BOOKING_STATUS']=='CONFIRMED') {
        $confirmedBookings[]=$booking;
    }
    else {
        $historyBookings[]=$booking;
    }
}

// The nearest bookings are shown first for pending and confirmed bookings
$pendingBookings=array_reverse($pendingBookings);
$confirmedBookings=array_reverse($confirmedBookings);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Venue Manager | The Dink Club</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="managerstyle.css">
</head>

<body>

<nav class="navbar navbar-expand-lg admin-nav">
    <div class="container">
        <a class="navbar-brand" href="manager.php">THE DINK CLUB</a>

        <div class="navbar-nav ms-auto">
            <a class="nav-link active" href="manager.php">Dashboard</a>
            <a class="nav-link" href="manageropenplay.php">Open Play</a>
            <a class="nav-link" href="logout.php">Log Out</a>
        </div>
    </div>
</nav>

<div class="container admin-container">

    <div class="admin-heading">
        <p class="small-label">VENUE MANAGEMENT</p>
        <h1>Welcome, Venue Manager!</h1>
        <p>Manage your assigned venues, courts, and bookings.</p>
    </div>

    <?php if (!empty($message)) { ?>
        <div class="alert alert-info">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php } ?>

    <!--Venue status messages (VENUE_STATUS: PENDING, ACTIVE or INACTIVE)-->
    <?php foreach ($myVenues as $venue) { ?>

        <?php if ($venue['VENUE_STATUS']=='PENDING') { ?>
            <div class="alert alert-warning">
                <strong><?php echo htmlspecialchars($venue['VENUE_NAME']); ?></strong>
                is waiting for the Admin's approval. You can already add courts and a photo,
                but players will only see it and book its courts after it is approved.
            </div>
        <?php } elseif ($venue['VENUE_STATUS']=='INACTIVE') { ?>
            <div class="alert alert-danger">
                <strong><?php echo htmlspecialchars($venue['VENUE_NAME']); ?></strong>
                has been deactivated by the Admin. Players can no longer see it or book its courts.
                Your existing bookings stay in the lists below. Please contact the Admin.
            </div>
        <?php } ?>

    <?php } ?>

    <!--SUMMARY (NEW)-->
    <div class="row g-4 mb-2">

        <div class="col-md-4">
            <div class="manager-card">
                <p>Pending Requests</p>
                <h2 class="summarynumber"><?php echo count($pendingBookings); ?></h2>
            </div>
        </div>

        <div class="col-md-4">
            <div class="manager-card">
                <p>Upcoming Confirmed Bookings</p>
                <h2 class="summarynumber"><?php echo count($confirmedBookings); ?></h2>
            </div>
        </div>

        <div class="col-md-4">
            <div class="manager-card">
                <p>Past Bookings (History)</p>
                <h2 class="summarynumber"><?php echo count($historyBookings); ?></h2>
            </div>
        </div>

    </div>

    <h3 class="section-heading mt-5">My Assigned Venues</h3>

    <div class="row g-4">

        <?php if (count($myVenues)==0) { ?>
            <div class="col-12">
                <p>No venue has been assigned to your account yet.</p>
            </div>
        <?php } ?>

        <?php foreach ($myVenues as $venue) { ?>
            <div class="col-md-6">
                <div class="manager-card">

                    <?php if (!empty($venue['IMAGE_PATH'])) { ?>
                        <img src="<?php echo htmlspecialchars($venue['IMAGE_PATH']); ?>"
                             class="venuephoto" alt="Venue photo">
                    <?php } ?>

                    <h4><?php echo htmlspecialchars($venue['VENUE_NAME']); ?></h4>

                    <?php if ($venue['VENUE_STATUS']=='ACTIVE') { ?>
                        <span class="pill pill-green">Approved - visible to players</span>
                    <?php } elseif ($venue['VENUE_STATUS']=='PENDING') { ?>
                        <span class="pill pill-pink">Pending approval</span>
                    <?php } else { ?>
                        <span class="pill pill-gray">Deactivated by the Admin</span>
                    <?php } ?>

                    <p class="mt-2"><?php echo htmlspecialchars($venue['CITY'] ?? ''); ?></p>
                    <p><?php echo htmlspecialchars($venue['DESCRIPTION'] ?? ''); ?></p>
                </div>
            </div>
        <?php } ?>

    </div>

    <!--REGISTER ANOTHER VENUE (NEW)-->
    <div class="manager-section">
        <h3 class="section-heading">Register Another Venue</h3>

        <div class="manager-card">

            <p>
                Do you manage more than one venue? Add it here using the same account.
                The Admin has to approve it before players can see it.
            </p>

            <form method="POST">

                <label class="form-label">Venue Name</label>
                <input type="text" name="venue_name" class="form-control mb-3"
                    maxlength="150" required>

                <label class="form-label">City</label>
                <input type="text" name="city" class="form-control mb-3"
                    maxlength="100" placeholder="Example: Imus, Cavite" required>

                <label class="form-label">Description (optional)</label>
                <textarea name="description" class="form-control mb-3"
                    rows="3" maxlength="500"></textarea>

                <label class="form-label">Website or Facebook Page (optional)</label>
                <input type="url" name="website" class="form-control mb-3"
                    placeholder="https://">

                <button type="submit" name="add_venue" class="btn admin-button">
                    Submit Venue for Approval
                </button>

            </form>

        </div>
    </div>

    <!--CHANGE VENUE PHOTO (NEW)-->
    <?php if (count($myVenues)>0) { ?>
    <div class="manager-section">
        <h3 class="section-heading">Change Venue Photo</h3>

        <div class="manager-card">

            <!--enctype is needed so the photo can be uploaded-->
            <form method="POST" enctype="multipart/form-data">

                <?php if (count($myVenues)==1) { ?>

                    <!--only one venue, so there is nothing to choose-->
                    <label class="form-label">Venue</label>
                    <p class="singlevenue"><?php echo htmlspecialchars($myVenues[0]['VENUE_NAME']); ?></p>
                    <input type="hidden" name="venue_id" value="<?php echo $myVenues[0]['VENUE_ID']; ?>">

                <?php } else { ?>

                    <label class="form-label">Select Venue</label>

                    <select name="venue_id" class="form-select mb-3" required>
                        <?php foreach ($myVenues as $venue) { ?>
                            <option value="<?php echo $venue['VENUE_ID']; ?>">
                                <?php echo htmlspecialchars($venue['VENUE_NAME']); ?>
                            </option>
                        <?php } ?>
                    </select>

                <?php } ?>

                <label class="form-label">Photo (JPG, PNG or WEBP, up to 3 MB)</label>
                <input type="file" name="venue_photo"
                    class="form-control mb-3"
                    accept="image/jpeg,image/png,image/webp" required>

                <button type="submit" name="upload_photo"
                    class="btn admin-button">
                    Upload Photo
                </button>

            </form>

        </div>
    </div>
    <?php } ?>

    <div class="manager-section">
        <h3 class="section-heading">Add a Court</h3>

        <div class="manager-card">

            <?php if (count($myVenues)>0) { ?>

                <form method="POST">

                    <?php if (count($myVenues)==1) { ?>

                        <!--only one venue, so there is nothing to choose-->
                        <label class="form-label">Venue</label>
                        <p class="singlevenue"><?php echo htmlspecialchars($myVenues[0]['VENUE_NAME']); ?></p>
                        <input type="hidden" name="venue_id" value="<?php echo $myVenues[0]['VENUE_ID']; ?>">

                    <?php } else { ?>

                        <label class="form-label">Select Venue</label>

                        <select name="venue_id" class="form-select mb-3" required>
                            <?php foreach ($myVenues as $venue) { ?>
                                <option value="<?php echo $venue['VENUE_ID']; ?>">
                                    <?php echo htmlspecialchars($venue['VENUE_NAME']); ?>
                                </option>
                            <?php } ?>
                        </select>

                    <?php } ?>

                    <label class="form-label">Court Name</label>
                    <input type="text" name="court_name"
                        class="form-control mb-3" required>

                    <label class="form-label">Hourly Rate</label>
                    <input type="number" name="hourly_rate"
                        class="form-control mb-3" min="0" step="0.01" required>

                    <button type="submit" name="add_court"
                        class="btn admin-button">
                        Add Court
                    </button>

                </form>

            <?php } else { ?>
                <p>Please contact the Admin to assign a venue to your account.</p>
            <?php } ?>

        </div>
    </div>

    <div class="manager-section">
        <h3 class="section-heading">My Courts</h3>

        <div class="table-responsive">
            <table class="table admin-table">
                <thead>
                    <tr>
                        <th>Court</th>
                        <th>Venue</th>
                        <th>Hourly Rate</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>
                    <?php while ($court=sqlsrv_fetch_array($resultMyCourts,SQLSRV_FETCH_ASSOC)) { ?>
                        <tr>
                            <td><?php echo htmlspecialchars($court['COURT_NAME']); ?></td>
                            <td><?php echo htmlspecialchars($court['VENUE_NAME']); ?></td>
                            <td>₱<?php echo number_format((float)$court['HOURLY_RATE'],2); ?></td>
                            <td><?php echo $court['IS_ACTIVE'] ? 'Active' : 'Inactive'; ?></td>

                            <!--Activate/deactivate, edit and delete the court (NEW)-->
                            <td>
                                <div class="actioncell">

                                    <!--Activate or deactivate-->
                                    <form method="POST">
                                        <input type="hidden" name="court_id"
                                            value="<?php echo $court['COURT_ID']; ?>">

                                        <input type="hidden" name="make_active"
                                            value="<?php echo $court['IS_ACTIVE'] ? '0' : '1'; ?>">

                                        <button type="submit" name="toggle_court"
                                            class="btn admin-button btn-sm">
                                            <?php echo $court['IS_ACTIVE'] ? 'Deactivate' : 'Activate'; ?>
                                        </button>
                                    </form>

                                    <!--Rename the court or change its rate-->
                                    <details class="editdetails">

                                        <summary>Edit</summary>

                                        <form method="POST" class="mt-2">

                                            <input type="hidden" name="court_id"
                                                value="<?php echo $court['COURT_ID']; ?>">

                                            <label class="form-label">Court Name</label>
                                            <input type="text" name="court_name" class="form-control mb-2"
                                                maxlength="100"
                                                value="<?php echo htmlspecialchars($court['COURT_NAME']); ?>" required>

                                            <label class="form-label">Hourly Rate</label>
                                            <input type="number" name="hourly_rate" class="form-control mb-2"
                                                min="0" step="0.01"
                                                value="<?php echo htmlspecialchars((string)$court['HOURLY_RATE']); ?>" required>

                                            <button type="submit" name="edit_court"
                                                class="btn admin-button btn-sm">
                                                Save
                                            </button>

                                        </form>

                                    </details>

                                    <!--Delete is only possible if the court was never booked or used for open play-->
                                    <?php if ((int)$court['TOTAL_USES']==0) { ?>

                                        <form method="POST"
                                              onsubmit="return confirm('Delete this court permanently?');">

                                            <input type="hidden" name="court_id"
                                                value="<?php echo $court['COURT_ID']; ?>">

                                            <button type="submit" name="delete_court"
                                                class="btn admin-button-outline btn-sm">
                                                Delete
                                            </button>

                                        </form>

                                    <?php } else { ?>

                                        <span class="courtnote">Has bookings, so it can only be deactivated</span>

                                    <?php } ?>

                                </div>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

    <!--COURT BOOKINGS: shown in 3 groups (Pending, Upcoming, History)-->
    <?php
    $bookingGroups=[
        "Pending Booking Requests"=>$pendingBookings,
        "Upcoming Confirmed Bookings"=>$confirmedBookings,
        "Booking History"=>$historyBookings
    ];
    ?>

    <?php foreach ($bookingGroups as $groupTitle=>$groupBookings) { ?>

    <div class="manager-section">
        <h3 class="section-heading"><?php echo $groupTitle; ?></h3>

        <div class="table-responsive">
            <table class="table admin-table">
                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>Player</th>
                        <th>Venue</th>
                        <th>Court</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($groupBookings)==0) { ?>
                        <tr>
                            <td colspan="8" class="text-center">Nothing to show here yet.</td>
                        </tr>
                    <?php } ?>

                    <?php foreach ($groupBookings as $booking) { ?>

                        <tr>
                            <td><?php echo $booking['BOOKING_ID']; ?></td>

                            <td>
                                <?php echo htmlspecialchars($booking['FIRST_NAME']." ".$booking['LAST_NAME']); ?>
                            </td>

                            <td><?php echo htmlspecialchars($booking['VENUE_NAME']); ?></td>

                            <td><?php echo htmlspecialchars($booking['COURT_NAME']); ?></td>

                            <td>
                                <?php echo $booking['BOOKING_DATE']->format('M d, Y'); ?>
                            </td>

                            <td>
                                <?php
                                echo $booking['START_TIME']->format('h:i A');
                                echo " - ";
                                echo $booking['END_TIME']->format('h:i A');
                                ?>
                            </td>

                            <td><?php echo htmlspecialchars($booking['BOOKING_STATUS']); ?></td>

                            <!--Buttons depend on the booking status (NEW)-->
                            <td>
                                <?php if ($booking['BOOKING_STATUS']=='PENDING') { ?>

                                    <form method="POST" class="actionform">
                                        <input type="hidden" name="booking_id"
                                            value="<?php echo $booking['BOOKING_ID']; ?>">

                                        <button type="submit" name="booking_action" value="confirm"
                                            class="btn admin-button btn-sm">
                                            Confirm
                                        </button>

                                        <button type="submit" name="booking_action" value="decline"
                                            class="btn admin-button-outline btn-sm"
                                            onclick="return confirm('Decline this booking request?');">
                                            Decline
                                        </button>
                                    </form>

                                <?php } elseif ($booking['BOOKING_STATUS']=='CONFIRMED') { ?>

                                    <form method="POST" class="actionform">
                                        <input type="hidden" name="booking_id"
                                            value="<?php echo $booking['BOOKING_ID']; ?>">

                                        <button type="submit" name="booking_action" value="cancel"
                                            class="btn admin-button-outline btn-sm"
                                            onclick="return confirm('Cancel this confirmed booking? The player will see it as cancelled.');">
                                            Cancel
                                        </button>
                                    </form>

                                <?php } else { ?>
                                    -
                                <?php } ?>
                            </td>
                        </tr>

                    <?php } ?>

                </tbody>
            </table>
        </div>
    </div>

    <?php } ?>

</div>

</body>
</html>