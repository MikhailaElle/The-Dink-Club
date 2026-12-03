<?php
//starts the session to identify the logged-in user
session_start();

//checks if the user is logged in
if(!isset($_SESSION['USER_ID'])){
    header("Location: login.php");
    exit();
}

//variables for the database details
$serverName="LAPTOP-CO3KIA2N\SQLEXPRESS";
$connectionOptions=[
    "Database"=>"DLSU",
    "Uid"=>"",
    "PWD"=>""
];

//connection to the database
$conn=sqlsrv_connect($serverName,$connectionOptions);

if($conn==false){
    die(print_r(sqlsrv_errors(),true));
}

//loads the shared helper functions (functions.php)
require_once "functions.php";

//moves finished bookings to the history (status becomes COMPLETED or EXPIRED)
updatePastRecords($conn);

//gets the ID of the logged-in member
$userID=$_SESSION['USER_ID'];

//variables for messages
$error="";
$success="";

//processes the cancellation button
if(isset($_POST['cancel'])){

    $bookingID=$_POST['booking_id'];

    if(!ctype_digit($bookingID)){

        $error="Invalid booking selected.";

    } else {

        //cancels only the logged-in member's pending or confirmed booking
        $cancelSQL="UPDATE F_COURT_BOOKINGS
                    SET BOOKING_STATUS='CANCELLED'
                    WHERE BOOKING_ID='$bookingID'
                    AND USER_ID='$userID'
                    AND BOOKING_STATUS IN ('PENDING','CONFIRMED')
                    AND BOOKING_DATE >= CAST(GETDATE() AS DATE)";

        $cancelResult=sqlsrv_query($conn,$cancelSQL);

        if($cancelResult==false){
            die(print_r(sqlsrv_errors(),true));
        }

        if(sqlsrv_rows_affected($cancelResult)>0){

            //also cancels the open-play session hosted from this booking (if there is one)
            cancelLinkedSession($conn,$bookingID);

            $success="Your booking has been cancelled.";
        } else {
            $error="This booking cannot be cancelled.";
        }

        sqlsrv_free_stmt($cancelResult);
    }
}


//processes the "Host an Open Play" button
//a member can open one of their CONFIRMED bookings so other members can join the game
//the court and time are taken from the booking, so no one else can book it
if(isset($_POST['host'])){

    $bookingID=$_POST['booking_id'];
    $maxPlayers=$_POST['max_players'];
    $description=trim($_POST['description']);

    //price per player and the level of the open play (NEW)
    $price=$_POST['price'];
    $skillLevel=$_POST['skill_level'];

    if(!ctype_digit($bookingID) || !ctype_digit($maxPlayers)){

        $error="Invalid booking or number of players.";

    } else if((int)$maxPlayers<2 || (int)$maxPlayers>50){

        $error="The number of players must be from 2 to 50.";

    } else if(!is_numeric($price) || $price<0 || $price>100000){

        $error="Please enter a valid price (0 or more).";

    } else if(!in_array($skillLevel,['All Levels','Beginner','Intermediate','Advanced'])){

        $error="Please choose a valid level.";

    } else if(strlen($description)>250){

        $error="The description is too long (250 characters maximum).";

    } else {

        //checks if this booking already has an open-play session
        $existsSQL="SELECT S.SESSION_ID
                    FROM F_OPEN_PLAY_SESSIONS S
                    INNER JOIN F_COURT_BOOKINGS B
                        ON S.COURT_ID=B.COURT_ID
                        AND S.SESSION_DATE=B.BOOKING_DATE
                        AND S.START_TIME=B.START_TIME
                        AND S.END_TIME=B.END_TIME
                        AND S.CREATED_BY=B.USER_ID
                    WHERE B.BOOKING_ID='$bookingID' AND B.USER_ID='$userID'
                    AND S.SESSION_STATUS IN ('OPEN','FULL')";

        $existsResult=sqlsrv_query($conn,$existsSQL);

        if($existsResult==false){
            die(print_r(sqlsrv_errors(),true));
        }

        $alreadyHosted=sqlsrv_fetch_array($existsResult,SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($existsResult);

        if($alreadyHosted){

            $error="This booking is already open for open play.";

        } else {

            //starts a transaction because two tables are updated
            sqlsrv_begin_transaction($conn);

            //creates the session using the court, date and time of the confirmed booking
            //OUTPUT INSERTED.SESSION_ID returns the ID of the new session
            $hostSQL="INSERT INTO F_OPEN_PLAY_SESSIONS
                        (VENUE_ID, COURT_ID, CREATED_BY, SESSION_DATE, START_TIME,
                         END_TIME, MAX_PLAYERS, DESCRIPTION, PRICE, SKILL_LEVEL, SESSION_STATUS, DATE_CREATED)
                      OUTPUT INSERTED.SESSION_ID
                      SELECT C.VENUE_ID, B.COURT_ID, B.USER_ID, B.BOOKING_DATE, B.START_TIME,
                             B.END_TIME, '$maxPlayers', ".($description=="" ? "NULL" : "'$description'").", '$price', '$skillLevel', 'OPEN', GETDATE()
                      FROM F_COURT_BOOKINGS B
                      INNER JOIN F_COURTS C ON B.COURT_ID=C.COURT_ID
                      WHERE B.BOOKING_ID='$bookingID' AND B.USER_ID='$userID'
                      AND B.BOOKING_STATUS='CONFIRMED'";

            $hostResult=sqlsrv_query($conn,$hostSQL);

            if($hostResult==false){
                sqlsrv_rollback($conn);
                die(print_r(sqlsrv_errors(),true));
            }

            $newSession=sqlsrv_fetch_array($hostResult,SQLSRV_FETCH_ASSOC);
            sqlsrv_free_stmt($hostResult);

            if(!$newSession){

                //nothing was inserted, so the booking is not confirmed or is not theirs
                sqlsrv_rollback($conn);
                $error="Only your confirmed bookings can be opened for open play.";

            } else {

                //the host automatically joins their own session
                $hostJoinSQL="INSERT INTO F_OPEN_PLAY_PARTICIPANTS
                              (SESSION_ID, USER_ID, JOIN_STATUS, DATE_JOINED)
                              VALUES ('{$newSession['SESSION_ID']}', '$userID', 'JOINED', GETDATE())";

                $hostJoinResult=sqlsrv_query($conn,$hostJoinSQL);

                if($hostJoinResult==false){
                    sqlsrv_rollback($conn);
                    die(print_r(sqlsrv_errors(),true));
                }

                sqlsrv_free_stmt($hostJoinResult);

                //saves both records permanently
                sqlsrv_commit($conn);

                $success="Your booking is now open for open play! Other members can join it.";
            }
        }
    }
}


//gets the bookings made by the logged-in member
$bookingSQL="SELECT
                B.BOOKING_ID,
                B.BOOKING_DATE,
                B.START_TIME,
                B.END_TIME,
                B.BOOKING_STATUS,
                B.DATE_CREATED,
                C.COURT_NAME,
                V.VENUE_NAME,
                V.CITY,
                (SELECT COUNT(*)
                 FROM F_OPEN_PLAY_SESSIONS S
                 WHERE S.COURT_ID=B.COURT_ID
                 AND S.SESSION_DATE=B.BOOKING_DATE
                 AND S.START_TIME=B.START_TIME
                 AND S.END_TIME=B.END_TIME
                 AND S.CREATED_BY=B.USER_ID
                 AND S.SESSION_STATUS IN ('OPEN','FULL')) AS HAS_SESSION
             FROM F_COURT_BOOKINGS B
             INNER JOIN F_COURTS C ON B.COURT_ID=C.COURT_ID
             INNER JOIN F_VENUES V ON C.VENUE_ID=V.VENUE_ID
             WHERE B.USER_ID='$userID'
             ORDER BY B.BOOKING_DATE DESC, B.START_TIME DESC";

$bookingResult=sqlsrv_query($conn,$bookingSQL);

if($bookingResult==false){
    die(print_r(sqlsrv_errors(),true));
}

//stores the booking records in an array
$bookings=[];

while($booking=sqlsrv_fetch_array($bookingResult,SQLSRV_FETCH_ASSOC)){
    $bookings[]=$booking;
}

sqlsrv_free_stmt($bookingResult);

//separates the bookings into UPCOMING (pending/confirmed) and HISTORY (everything else)
//finished bookings were already changed to COMPLETED/EXPIRED by updatePastRecords()
$upcomingBookings=[];
$historyBookings=[];

foreach($bookings as $booking){

    if(in_array($booking['BOOKING_STATUS'],['PENDING','CONFIRMED'])){
        $upcomingBookings[]=$booking;
    } else {
        $historyBookings[]=$booking;
    }
}

//shows the nearest upcoming booking first
$upcomingBookings=array_reverse($upcomingBookings);


//gets the open-play sessions joined by the logged-in member
$joinedSQL="SELECT
                S.SESSION_ID,
                S.SESSION_DATE,
                S.START_TIME,
                S.END_TIME,
                S.SESSION_STATUS,
                V.VENUE_NAME,
                V.CITY,
                C.COURT_NAME
            FROM F_OPEN_PLAY_PARTICIPANTS P
            INNER JOIN F_OPEN_PLAY_SESSIONS S ON P.SESSION_ID=S.SESSION_ID
            INNER JOIN F_VENUES V ON S.VENUE_ID=V.VENUE_ID
            LEFT JOIN F_COURTS C ON S.COURT_ID=C.COURT_ID
            WHERE P.USER_ID='$userID' AND P.JOIN_STATUS='JOINED'
            ORDER BY S.SESSION_DATE DESC, S.START_TIME DESC";

$joinedResult=sqlsrv_query($conn,$joinedSQL);

if($joinedResult==false){
    die(print_r(sqlsrv_errors(),true));
}

$upcomingSessions=[];
$historySessions=[];

while($joined=sqlsrv_fetch_array($joinedResult,SQLSRV_FETCH_ASSOC)){

    if(in_array($joined['SESSION_STATUS'],['OPEN','FULL'])){
        $upcomingSessions[]=$joined;
    } else {
        $historySessions[]=$joined;
    }
}

sqlsrv_free_stmt($joinedResult);

//shows the nearest upcoming session first
$upcomingSessions=array_reverse($upcomingSessions);
?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Bookings | The Dink Club</title>

    <!--Bootstrap 5.2.3 CSS-->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!--Google Fonts-->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!--CSS files-->
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="mybookingsstyle.css">
</head>

<body>

    <!--Header-->
    <header>
        <div class="logo">
            <h1>THE DINK CLUB</h1>
            <p>WOMEN'S PICKLEBALL SOCIETY</p>
        </div>

        <nav>
            <a href="dashboard.php">Dashboard</a>
            <a href="privatevenues.php">Venues</a>
            <a href="community.php">Community</a>
            <a href="openplay.php">Open Play</a>

            <!--BOOK A COURT DROPDOWN-->
            <div class="nav-dropdown">

                <?php if(basename($_SERVER['PHP_SELF']) == "mybookings.php") { ?>

                    <a href="mybookings.php" class="dropdown-toggle active">
                        My Bookings
                    </a>

                    <div class="dropdown-content">
                        <a href="bookcourt.php">Book a Court</a>
                    </div>

                <?php } else { ?>

                    <a href="bookcourt.php" class="dropdown-toggle active">
                        Book a Court
                    </a>

                    <div class="dropdown-content">
                        <a href="mybookings.php">My Bookings</a>
                    </div>

                <?php } ?>

            </div>

            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>


    <!--Main Content-->
    <main class="mybookingscontainer">

        <h1>My Bookings</h1>

        <p class="subtitle">
            Keep track of your court reservations.
            Your finished games are saved in your
            <a href="playhistory.php">Play History</a>.
        </p>

        <!--Success message-->
        <?php if($success!=""){ ?>
            <div class="alert alert-success">
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php } ?>

        <!--Error message-->
        <?php if($error!=""){ ?>
            <div class="alert alert-danger">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php } ?>


        <?php if(count($bookings)==0){ ?>

            <!--No bookings yet-->
            <div class="bookinglist">

                <div class="emptybookings">
                    <h2>No Bookings Yet</h2>
                    <p>You haven't made any court reservations.</p>

                    <a href="bookcourt.php" class="bookbutton">
                        Book a Court
                    </a>
                </div>

            </div>

        <?php } ?>


        <?php
        //the bookings are shown in two groups: the upcoming ones and the history
        $bookingGroups=[
            "Upcoming Bookings"=>$upcomingBookings,
            "Booking History"=>$historyBookings
        ];
        ?>

        <?php foreach($bookingGroups as $groupTitle=>$groupBookings){ ?>

            <?php if(count($groupBookings)>0){ ?>

                <h2 class="bookinggroupheading"><?php echo $groupTitle; ?></h2>

                <div class="bookinglist">

                    <?php foreach($groupBookings as $booking){ ?>

                        <?php
                        $bookingDate=$booking['BOOKING_DATE']->format('F d, Y');
                        $startTime=$booking['START_TIME']->format('h:i A');
                        $endTime=$booking['END_TIME']->format('h:i A');
                        $status=$booking['BOOKING_STATUS'];
                        ?>

                        <div class="bookingcard">

                            <div class="bookingcardheader">
                                <h2><?php echo htmlspecialchars($booking['VENUE_NAME']); ?></h2>

                                <!--the status class changes the color of the badge-->
                                <span class="bookingstatus status-<?php echo strtolower($status); ?>">
                                    <?php echo htmlspecialchars($status); ?>
                                </span>
                            </div>

                            <p>
                                <strong>Court:</strong>
                                <?php echo htmlspecialchars($booking['COURT_NAME']); ?>
                            </p>

                            <p>
                                <strong>City:</strong>
                                <?php echo htmlspecialchars($booking['CITY']); ?>
                            </p>

                            <p>
                                <strong>Date:</strong>
                                <?php echo $bookingDate; ?>
                            </p>

                            <p>
                                <strong>Time:</strong>
                                <?php echo $startTime." - ".$endTime; ?>
                            </p>

                            <?php if(in_array($status,['PENDING','CONFIRMED'])){ ?>

                                <?php if($status=='PENDING'){ ?>
                                    <p class="bookingnote">Waiting for the venue to confirm your request.</p>
                                <?php } ?>

                                <?php if($status=='CONFIRMED' && (int)$booking['HAS_SESSION']>0){ ?>

                                    <p class="bookingnote">This booking is open for open play. Other members can join.</p>

                                <?php } elseif($status=='CONFIRMED'){ ?>

                                    <!--Host an open play using this confirmed booking-->
                                    <details class="hostdetails">

                                        <summary>Host an Open Play</summary>

                                        <form action="mybookings.php" method="POST">

                                            <input type="hidden" name="booking_id"
                                                value="<?php echo (int)$booking['BOOKING_ID']; ?>">

                                            <label class="form-label">Maximum Players (including you)</label>
                                            <input type="number" name="max_players" class="form-control mb-2"
                                                min="2" max="50" value="8" required>

                                            <label class="form-label">Level</label>
                                            <select name="skill_level" class="form-select mb-2">
                                                <option value="All Levels">All Levels</option>
                                                <option value="Beginner">Beginner</option>
                                                <option value="Intermediate">Intermediate</option>
                                                <option value="Advanced">Advanced</option>
                                            </select>

                                            <label class="form-label">Price per player (₱, 0 = free)</label>
                                            <input type="number" name="price" class="form-control mb-2"
                                                min="0" max="100000" step="0.01" value="0" required>

                                            <label class="form-label">Description (optional)</label>
                                            <input type="text" name="description" class="form-control mb-2"
                                                maxlength="250" placeholder="Example: All levels welcome!">

                                            <button type="submit" name="host" class="hostbutton">
                                                Open for Open Play
                                            </button>

                                        </form>

                                    </details>

                                <?php } ?>

                                <form action="mybookings.php" method="POST"
                                      onsubmit="return confirm('Are you sure you want to cancel this booking?');">

                                    <input type="hidden" name="booking_id"
                                        value="<?php echo (int)$booking['BOOKING_ID']; ?>">

                                    <button type="submit" name="cancel" class="cancelbutton">
                                        Cancel Booking
                                    </button>

                                </form>

                            <?php } ?>

                        </div>

                    <?php } ?>

                </div>

            <?php } ?>

        <?php } ?>


        <!--MY OPEN PLAY SESSIONS (upcoming and history)-->