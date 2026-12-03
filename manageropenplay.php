<?php
//manageropenplay.php  (NEW FILE)
//lets a venue manager create, edit and cancel open-play sessions for their own venues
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

// Moves finished bookings and open-play sessions to the history
updatePastRecords($conn);

$userID=$_SESSION['USER_ID'];
$message="";

// Keeps the values in the form if there is an error
$formVenue="";
$formCourt="";
$formDate="";
$formStart="";
$formEnd="";
$formMax="8";
$formDescription="";
$formPrice="0";
$formLevel="All Levels";


// CREATE a new open-play session
if (isset($_POST['create_session'])) {

    $formVenue=$_POST['venue_id'];
    $formCourt=$_POST['court_id'];
    $formDate=$_POST['session_date'];
    $formStart=$_POST['start_time'];
    $formEnd=$_POST['end_time'];
    $formMax=$_POST['max_players'];
    $formDescription=trim($_POST['description']);

    //price per player and the level of the open play (NEW)
    $formPrice=$_POST['price'];
    $formLevel=$_POST['skill_level'];

    // Checks that all required fields are filled in
    if ($formVenue=="" || $formCourt=="" || $formDate=="" || $formStart=="" || $formEnd=="") {
        $message="Please complete all the required fields.";
    }
    elseif (!ctype_digit($formVenue) || !ctype_digit($formCourt) || !ctype_digit($formMax)) {
        $message="Invalid venue, court or number of players.";
    }
    elseif ((int)$formMax < 2 || (int)$formMax > 50) {
        $message="The number of players must be from 2 to 50.";
    }
    elseif (!is_numeric($formPrice) || $formPrice < 0 || $formPrice > 100000) {
        $message="Please enter a valid price (0 or more).";
    }
    elseif (!in_array($formLevel,['All Levels','Beginner','Intermediate','Advanced'])) {
        $message="Please choose a valid level.";
    }
    elseif (!isValidDate($formDate) || $formDate < date('Y-m-d')) {
        $message="Please select a valid date that is not in the past.";
    }
    elseif (strtotime($formEnd) <= strtotime($formStart)) {
        $message="The end time must be later than the start time.";
    }
    elseif (isInThePast($formDate,$formStart)) {
        $message="The selected start time has already passed.";
    }
    elseif (strlen($formDescription) > 250) {
        $message="The description is too long (250 characters maximum).";
    }
    else {

        // The court must belong to the selected venue, the venue must belong to this manager
        // and the court must be active
        $sqlCheck="
            SELECT C.COURT_ID
            FROM F_COURTS C
            INNER JOIN F_VENUE_MANAGERS VM ON C.VENUE_ID=VM.VENUE_ID
            WHERE C.COURT_ID='$formCourt' AND C.VENUE_ID='$formVenue' AND VM.USER_ID='$userID' AND C.IS_ACTIVE=1
        ";

        $resultCheck=sqlsrv_query($conn,$sqlCheck);

        if ($resultCheck === false || !sqlsrv_fetch_array($resultCheck,SQLSRV_FETCH_ASSOC)) {
            $message="You are not allowed to use this court.";
        }
        // The court cannot already have a booking or another open play at that time
        elseif (courtHasBookingConflict($conn,$formCourt,$formDate,$formStart,$formEnd)) {
            $message="This court already has a pending or confirmed booking during that time.";
        }
        elseif (courtHasSessionConflict($conn,$formCourt,$formDate,$formStart,$formEnd)) {
            $message="This court already has an open-play session during that time.";
        }
        else {

            $sqlCreate="
                INSERT INTO F_OPEN_PLAY_SESSIONS
                (VENUE_ID,COURT_ID,CREATED_BY,SESSION_DATE,START_TIME,END_TIME,
                 MAX_PLAYERS,DESCRIPTION,PRICE,SKILL_LEVEL,SESSION_STATUS,DATE_CREATED)
                VALUES ('$formVenue','$formCourt','$userID','$formDate','$formStart','$formEnd','$formMax',".($formDescription=="" ? "NULL" : "'$formDescription'").",'$formPrice','$formLevel','OPEN',GETDATE())
            ";

            $resultCreate=sqlsrv_query($conn,$sqlCreate);

            if ($resultCreate === false) {
                $message="Unable to create the open-play session.";
            }
            else {
                $message="Open-play session created successfully!";

                // Clears the form after saving
                $formVenue="";
                $formCourt="";
                $formDate="";
                $formStart="";
                $formEnd="";
                $formMax="8";
                $formDescription="";
                $formPrice="0";
                $formLevel="All Levels";
            }
        }
    }
}


// EDIT the maximum number of players and the description of a session
if (isset($_POST['edit_session'])) {

    $sessionID=$_POST['session_id'];
    $maxPlayers=$_POST['max_players'];
    $description=trim($_POST['description']);

    //price per player and the level of the open play (NEW)
    $price=$_POST['price'];
    $skillLevel=$_POST['skill_level'];

    if (!ctype_digit($sessionID) || !ctype_digit($maxPlayers) || (int)$maxPlayers < 2 || (int)$maxPlayers > 50) {
        $message="The number of players must be from 2 to 50.";
    }
    elseif (!is_numeric($price) || $price < 0 || $price > 100000) {
        $message="Please enter a valid price (0 or more).";
    }
    elseif (!in_array($skillLevel,['All Levels','Beginner','Intermediate','Advanced'])) {
        $message="Please choose a valid level.";
    }
    elseif (strlen($description) > 250) {
        $message="The description is too long (250 characters maximum).";
    }
    else {

        // Only sessions of this manager's venues can be edited
        // The new maximum cannot be lower than the players who already joined
        $sqlEdit="
            UPDATE S
            SET S.MAX_PLAYERS='$maxPlayers', S.DESCRIPTION=".($description=="" ? "NULL" : "'$description'").", S.PRICE='$price', S.SKILL_LEVEL='$skillLevel'
            FROM F_OPEN_PLAY_SESSIONS S
            INNER JOIN F_VENUE_MANAGERS VM ON S.VENUE_ID=VM.VENUE_ID
            WHERE S.SESSION_ID='$sessionID' AND VM.USER_ID='$userID'
            AND S.SESSION_STATUS IN ('OPEN','FULL')
            AND '$maxPlayers' >= (SELECT COUNT(*)
                      FROM F_OPEN_PLAY_PARTICIPANTS P
                      WHERE P.SESSION_ID=S.SESSION_ID AND P.JOIN_STATUS='JOINED')
        ";

        $resultEdit=sqlsrv_query($conn,$sqlEdit);

        if ($resultEdit !== false && sqlsrv_rows_affected($resultEdit) > 0) {
            $message="Open-play session updated.";
        }
        else {
            $message="Unable to update this session. The maximum cannot be lower than the number of players who already joined.";
        }
    }
}


// CANCEL a session
if (isset($_POST['cancel_session'])) {

    $sessionID=$_POST['session_id'];

    if (!ctype_digit($sessionID)) {
        $message="Invalid session selected.";
    }
    else {

        $sqlCancel="
            UPDATE S
            SET S.SESSION_STATUS='CANCELLED'
            FROM F_OPEN_PLAY_SESSIONS S
            INNER JOIN F_VENUE_MANAGERS VM ON S.VENUE_ID=VM.VENUE_ID
            WHERE S.SESSION_ID='$sessionID' AND VM.USER_ID='$userID'
            AND S.SESSION_STATUS IN ('OPEN','FULL')
        ";

        $resultCancel=sqlsrv_query($conn,$sqlCancel);

        if ($resultCancel !== false && sqlsrv_rows_affected($resultCancel) > 0) {
            $message="Open-play session cancelled. The court is open again for booking.";
        }
        else {
            $message="Unable to cancel this session.";
        }
    }
}


// Get the manager's active venues (for the form)
$sqlVenues="
    SELECT V.VENUE_ID,V.VENUE_NAME
    FROM F_VENUES V
    INNER JOIN F_VENUE_MANAGERS VM ON V.VENUE_ID=VM.VENUE_ID
    WHERE VM.USER_ID='$userID' AND V.IS_ACTIVE=1
    ORDER BY V.VENUE_NAME
";

$resultVenues=sqlsrv_query($conn,$sqlVenues);

$myVenues=[];

while ($venue=sqlsrv_fetch_array($resultVenues,SQLSRV_FETCH_ASSOC)) {
    $myVenues[]=$venue;
}

// Get the active courts of those venues (for the form)
$sqlCourts="
    SELECT C.COURT_ID,C.VENUE_ID,C.COURT_NAME
    FROM F_COURTS C
    INNER JOIN F_VENUE_MANAGERS VM ON C.VENUE_ID=VM.VENUE_ID
    INNER JOIN F_VENUES V ON C.VENUE_ID=V.VENUE_ID
    WHERE VM.USER_ID='$userID' AND C.IS_ACTIVE=1 AND V.IS_ACTIVE=1
    ORDER BY C.VENUE_ID,C.COURT_NAME
";

$resultCourts=sqlsrv_query($conn,$sqlCourts);

$myCourts=[];

while ($court=sqlsrv_fetch_array($resultCourts,SQLSRV_FETCH_ASSOC)) {
    $myCourts[]=$court;
}

// Get all open-play sessions of the manager's venues
$sqlSessions="
    SELECT S.SESSION_ID,S.SESSION_DATE,S.START_TIME,S.END_TIME,
           S.MAX_PLAYERS,S.DESCRIPTION,S.PRICE,S.SKILL_LEVEL,S.SESSION_STATUS,
           V.VENUE_NAME,C.COURT_NAME,
           U.FIRST_NAME,U.LAST_NAME,
           (SELECT COUNT(*)
            FROM F_OPEN_PLAY_PARTICIPANTS P
            WHERE P.SESSION_ID=S.SESSION_ID
            AND P.JOIN_STATUS='JOINED') AS TOTAL_PLAYERS
    FROM F_OPEN_PLAY_SESSIONS S
    INNER JOIN F_VENUE_MANAGERS VM ON S.VENUE_ID=VM.VENUE_ID
    INNER JOIN F_VENUES V ON S.VENUE_ID=V.VENUE_ID
    LEFT JOIN F_COURTS C ON S.COURT_ID=C.COURT_ID
    INNER JOIN F_USERS U ON S.CREATED_BY=U.USER_ID
    WHERE VM.USER_ID='$userID'
    ORDER BY S.SESSION_DATE DESC,S.START_TIME DESC
";

$resultSessions=sqlsrv_query($conn,$sqlSessions);

if ($resultSessions === false) {
    die(print_r(sqlsrv_errors(), true));
}

// Separates the upcoming sessions (OPEN/FULL) from the history (COMPLETED/CANCELLED)
$upcomingSessions=[];
$historySessions=[];

while ($session=sqlsrv_fetch_array($resultSessions,SQLSRV_FETCH_ASSOC)) {

    if (in_array($session['SESSION_STATUS'],['OPEN','FULL'])) {
        $upcomingSessions[]=$session;
    }
    else {
        $historySessions[]=$session;
    }
}

// The nearest session is shown first
$upcomingSessions=array_reverse($upcomingSessions);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Open Play | The Dink Club</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="managerstyle.css">
</head>

<body>

<nav class="navbar navbar-expand-lg admin-nav">
    <div class="container">
        <a class="navbar-brand" href="manager.php">THE DINK CLUB</a>

        <div class="navbar-nav ms-auto">
            <a class="nav-link" href="manager.php">Dashboard</a>
            <a class="nav-link active" href="manageropenplay.php">Open Play</a>
            <a class="nav-link" href="logout.php">Log Out</a>
        </div>
    </div>
</nav>

<div class="container admin-container">

    <div class="admin-heading">
        <p class="small-label">VENUE MANAGEMENT</p>
        <h1>Manage Open Play</h1>
        <p>Create and edit open-play sessions. A court used for open play cannot be booked by players at that time.</p>
    </div>

    <?php if (!empty($message)) { ?>
        <div class="alert alert-info">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php } ?>

    <!--CREATE OPEN PLAY-->
    <h3 class="section-heading">Create an Open Play</h3>

    <div class="manager-card">

        <?php if (count($myCourts)>0) { ?>

            <form method="POST">

                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="form-label">Venue</label>

                        <select name="venue_id" id="venue_id" class="form-select" required>
                            <option value="">Choose a venue</option>

                            <?php foreach ($myVenues as $venue) { ?>
                                <option value="<?php echo $venue['VENUE_ID']; ?>"
                                    <?php if ($formVenue==$venue['VENUE_ID']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($venue['VENUE_NAME']); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Court</label>

                        <select name="court_id" id="court_id" class="form-select" required>
                            <option value="">Choose a court</option>

                            <?php foreach ($myCourts as $court) { ?>
                                <option value="<?php echo $court['COURT_ID']; ?>"
                                    data-venue="<?php echo $court['VENUE_ID']; ?>"
                                    <?php if ($formCourt==$court['COURT_ID']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($court['COURT_NAME']); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Date</label>
                        <input type="date" name="session_date" class="form-control"
                            min="<?php echo date('Y-m-d'); ?>"
                            value="<?php echo htmlspecialchars($formDate); ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Start Time</label>
                        <input type="time" name="start_time" class="form-control"
                            value="<?php echo htmlspecialchars($formStart); ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">End Time</label>
                        <input type="time" name="end_time" class="form-control"
                            value="<?php echo htmlspecialchars($formEnd); ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Maximum Players</label>
                        <input type="number" name="max_players" class="form-control"
                            min="2" max="50"
                            value="<?php echo htmlspecialchars($formMax); ?>" required>
                    </div>

                    <div class="col-md-8">
                        <label class="form-label">Description (optional)</label>
                        <input type="text" name="description" class="form-control"
                            maxlength="250" placeholder="Example: All levels welcome, bring your own paddle!"
                            value="<?php echo htmlspecialchars($formDescription); ?>">
                    </div>

                    <!--Level and price per player (NEW)-->
                    <div class="col-md-4">
                        <label class="form-label">Level</label>

                        <select name="skill_level" class="form-select">
                            <?php foreach (['All Levels','Beginner','Intermediate','Advanced'] as $levelOption) { ?>
                                <option value="<?php echo $levelOption; ?>"
                                    <?php if ($formLevel==$levelOption) echo 'selected'; ?>>
                                    <?php echo $levelOption; ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Price per player (₱, 0 = free)</label>
                        <input type="number" name="price" class="form-control"
                            min="0" max="100000" step="0.01"
                            value="<?php echo htmlspecialchars($formPrice); ?>" required>
                    </div>

                </div>

                <button type="submit" name="create_session" class="btn admin-button mt-4">
                    Create Open Play
                </button>

            </form>

        <?php } else { ?>
            <p>
                You need an approved venue with at least one active court before you can create an open play.
                You can add courts in your <a href="manager.php">dashboard</a>.
            </p>
        <?php } ?>

    </div>


    <!--UPCOMING AND HISTORY-->
    <?php
    $sessionGroups=[
        "Upcoming Open Plays"=>$upcomingSessions,
        "Open Play History"=>$historySessions
    ];
    ?>

    <?php foreach ($sessionGroups as $groupTitle=>$groupSessions) { ?>

    <div class="manager-section">
        <h3 class="section-heading"><?php echo $groupTitle; ?></h3>

        <div class="table-responsive">
            <table class="table admin-table">
                <thead>
                    <tr>
                        <th>Venue</th>
                        <th>Court</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Organizer</th>
                        <th>Level / Price</th>
                        <th>Players</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($groupSessions)==0) { ?>
                        <tr>
                            <td colspan="9" class="text-center">Nothing to show here yet.</td>
                        </tr>
                    <?php } ?>

                    <?php foreach ($groupSessions as $session) { ?>

                        <tr>
                            <td><?php echo htmlspecialchars($session['VENUE_NAME']); ?></td>
                            <td><?php echo htmlspecialchars($session['COURT_NAME'] ?? 'Not specified'); ?></td>
                            <td><?php echo $session['SESSION_DATE']->format('M d, Y'); ?></td>

                            <td>
                                <?php
                                echo $session['START_TIME']->format('h:i A');
                                echo " - ";
                                echo $session['END_TIME']->format('h:i A');
                                ?>
                            </td>

                            <td><?php echo htmlspecialchars($session['FIRST_NAME']." ".$session['LAST_NAME']); ?></td>

                            <!--Level and price per player (NEW)-->
                            <td>
                                <?php
                                echo htmlspecialchars($session['SKILL_LEVEL'] ?? 'All Levels');
                                echo "<br>";
                                $sessionPrice=(float)($session['PRICE'] ?? 0);
                                echo $sessionPrice>0 ? "₱".number_format($sessionPrice,2) : "Free";
                                ?>
                            </td>

                            <td><?php echo (int)$session['TOTAL_PLAYERS']." / ".(int)$session['MAX_PLAYERS']; ?></td>

                            <td><?php echo htmlspecialchars($session['SESSION_STATUS']); ?></td>

                            <td>
                                <?php if (in_array($session['SESSION_STATUS'],['OPEN','FULL'])) { ?>

                                    <!--Edit and cancel only for upcoming sessions-->
                                    <details class="editdetails">

                                        <summary>Edit</summary>

                                        <form method="POST" class="mt-2">

                                            <input type="hidden" name="session_id"
                                                value="<?php echo (int)$session['SESSION_ID']; ?>">

                                            <label class="form-label">Maximum Players</label>
                                            <input type="number" name="max_players" class="form-control mb-2"
                                                min="2" max="50"
                                                value="<?php echo (int)$session['MAX_PLAYERS']; ?>" required>

                                            <label class="form-label">Level</label>
                                            <select name="skill_level" class="form-select mb-2">
                                                <?php foreach (['All Levels','Beginner','Intermediate','Advanced'] as $levelOption) { ?>
                                                    <option value="<?php echo $levelOption; ?>"
                                                        <?php if (($session['SKILL_LEVEL'] ?? 'All Levels')==$levelOption) echo 'selected'; ?>>
                                                        <?php echo $levelOption; ?>
                                                    </option>
                                                <?php } ?>
                                            </select>

                                            <label class="form-label">Price per player (₱)</label>
                                            <input type="number" name="price" class="form-control mb-2"
                                                min="0" max="100000" step="0.01"
                                                value="<?php echo htmlspecialchars((string)($session['PRICE'] ?? 0)); ?>" required>

                                            <label class="form-label">Description</label>
                                            <input type="text" name="description" class="form-control mb-2"
                                                maxlength="250"
                                                value="<?php echo htmlspecialchars($session['DESCRIPTION'] ?? ''); ?>">

                                            <button type="submit" name="edit_session"
                                                class="btn admin-button btn-sm">
                                                Save
                                            </button>

                                        </form>

                                    </details>

                                    <form method="POST" class="mt-2"
                                          onsubmit="return confirm('Cancel this open-play session?');">

                                        <input type="hidden" name="session_id"
                                            value="<?php echo (int)$session['SESSION_ID']; ?>">

                                        <button type="submit" name="cancel_session"
                                            class="btn admin-button-outline btn-sm">
                                            Cancel Session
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


<!--JavaScript for showing only the courts of the selected venue-->
<script>

    //gets the venue and court dropdowns
    const venueDropdown = document.getElementById("venue_id");
    const courtDropdown = document.getElementById("court_id");

    function filterCourts(){

        //checks that the form is displayed (it is hidden when there are no courts yet)
        if(!venueDropdown || !courtDropdown){
            return;
        }

        const selectedVenue = venueDropdown.value;

        //shows only the courts that belong to the selected venue
        courtDropdown.querySelectorAll("option[data-venue]").forEach(function(option){
            option.hidden = (option.getAttribute("data-venue") !== selectedVenue);
        });

        //resets the court if it does not belong to the selected venue
        if(courtDropdown.selectedOptions.length > 0){

            const selectedOption = courtDropdown.selectedOptions[0];

            if(selectedOption.hasAttribute("data-venue") &&
               selectedOption.getAttribute("data-venue") !== selectedVenue){
                courtDropdown.value = "";
            }
        }
    }

    if(venueDropdown){
        venueDropdown.addEventListener("change",filterCourts);
    }

    filterCourts();

</script>

</body>
</html>