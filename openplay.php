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

//checks if database connection is successful
if($conn==false){
    die(print_r(sqlsrv_errors(),true));
}

//loads the shared helper functions (functions.php)
require_once "functions.php";

//moves finished open-play sessions to the history so they no longer appear here
updatePastRecords($conn);

//gets the ID of the logged-in member
$userID=$_SESSION['USER_ID'];

//variables for the messages
$error="";
$success="";

//the action will only be processed after clicking a button
if(isset($_POST['join'])){

    $sessionID=$_POST['session_id'];

    //checks if the session ID is valid
    if(!ctype_digit($sessionID)){
        $error="Invalid session selected.";
    } else {

        //checks if the session exists and is still open
        $checkSQL="SELECT SESSION_ID, MAX_PLAYERS
                   FROM F_OPEN_PLAY_SESSIONS
                   WHERE SESSION_ID='$sessionID' AND SESSION_STATUS='OPEN'
                   AND SESSION_DATE >= CAST(GETDATE() AS DATE)";

        $checkResult=sqlsrv_query($conn,$checkSQL);

        if($checkResult==false){
            die(print_r(sqlsrv_errors(),true));
        }

        $session=sqlsrv_fetch_array($checkResult,SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($checkResult);

        if(!$session){

            $error="This session is no longer available.";

        } else {

            //checks if the member has already joined this session
            $duplicateSQL="SELECT SESSION_ID
                           FROM F_OPEN_PLAY_PARTICIPANTS
                           WHERE SESSION_ID='$sessionID' AND USER_ID='$userID'
                           AND JOIN_STATUS='JOINED'";

            $duplicateResult=sqlsrv_query($conn,$duplicateSQL);

            if($duplicateResult==false){
                die(print_r(sqlsrv_errors(),true));
            }

            $duplicate=sqlsrv_fetch_array(
                $duplicateResult,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($duplicateResult);

            if($duplicate){

                $error="You have already joined this session.";

            } else {

                //counts the current participants
                $countSQL="SELECT COUNT(*) AS TOTAL
                           FROM F_OPEN_PLAY_PARTICIPANTS
                           WHERE SESSION_ID='$sessionID' AND JOIN_STATUS='JOINED'";

                $countResult=sqlsrv_query($conn,$countSQL);

                if($countResult==false){
                    die(print_r(sqlsrv_errors(),true));
                }

                $count=sqlsrv_fetch_array($countResult,SQLSRV_FETCH_ASSOC);
                sqlsrv_free_stmt($countResult);

                if($count['TOTAL'] >= $session['MAX_PLAYERS']){

                    $error="Sorry, this session is already full.";

                } else {

                    //checks if the member previously cancelled their participation
                    $oldSQL="SELECT SESSION_ID
                             FROM F_OPEN_PLAY_PARTICIPANTS
                             WHERE SESSION_ID='$sessionID' AND USER_ID='$userID'";

                    $oldResult=sqlsrv_query($conn,$oldSQL);

                    if($oldResult==false){
                        die(print_r(sqlsrv_errors(),true));
                    }

                    $oldParticipant=sqlsrv_fetch_array(
                        $oldResult,
                        SQLSRV_FETCH_ASSOC
                    );

                    sqlsrv_free_stmt($oldResult);

                    if($oldParticipant){

                        //reactivates the previous participation record
                        $joinSQL="UPDATE F_OPEN_PLAY_PARTICIPANTS
                                  SET JOIN_STATUS='JOINED',
                                      DATE_JOINED=GETDATE()
                                  WHERE SESSION_ID='$sessionID' AND USER_ID='$userID'";

                    } else {

                        //adds a new participant to the session
                        $joinSQL="INSERT INTO F_OPEN_PLAY_PARTICIPANTS
                                  (SESSION_ID, USER_ID, JOIN_STATUS, DATE_JOINED)
                                  VALUES ('$sessionID', '$userID', 'JOINED', GETDATE())";
                    }

                    $joinResult=sqlsrv_query($conn,$joinSQL);

                    if($joinResult){

                        $success="You have successfully joined the open-play session!";
                        sqlsrv_free_stmt($joinResult);

                    } else {

                        die(print_r(sqlsrv_errors(),true));

                    }
                }
            }
        }
    }
}


//processes the leave session button
if(isset($_POST['leave'])){

    $sessionID=$_POST['session_id'];

    if(!ctype_digit($sessionID)){

        $error="Invalid session selected.";

    } else {

        //changes the participation status to CANCELLED
        //the host (creator) of the session cannot leave it, they have to cancel the booking instead
        $leaveSQL="UPDATE F_OPEN_PLAY_PARTICIPANTS
                   SET JOIN_STATUS='CANCELLED'
                   WHERE SESSION_ID='$sessionID' AND USER_ID='$userID' AND JOIN_STATUS='JOINED'
                   AND NOT EXISTS (SELECT 1
                                   FROM F_OPEN_PLAY_SESSIONS S
                                   WHERE S.SESSION_ID=F_OPEN_PLAY_PARTICIPANTS.SESSION_ID
                                   AND S.CREATED_BY='$userID')";

        $leaveResult=sqlsrv_query($conn,$leaveSQL);

        if($leaveResult){

            if(sqlsrv_rows_affected($leaveResult)>0){
                $success="You have left the open-play session.";
            } else {
                $error="You cannot leave a session that you are hosting.";
            }

            sqlsrv_free_stmt($leaveResult);

        } else {

            die(print_r(sqlsrv_errors(),true));

        }
    }
}


//venue chosen from the Venues page (openplay.php?venue=...), empty means show all venues
$venueFilter="";

if(isset($_GET['venue'])){
    $venueFilter=trim($_GET['venue']);
}

//gets all upcoming open-play sessions
$sessionSQL="SELECT
                S.SESSION_ID,
                S.SESSION_DATE,
                S.START_TIME,
                S.END_TIME,
                S.MAX_PLAYERS,
                S.DESCRIPTION,
                S.SESSION_STATUS,
                S.CREATED_BY,
                S.PRICE,
                S.SKILL_LEVEL,
                V.VENUE_NAME,
                C.COURT_NAME,
                U.FIRST_NAME,
                U.LAST_NAME,
                (SELECT COUNT(*)
                 FROM F_OPEN_PLAY_PARTICIPANTS P
                 WHERE P.SESSION_ID=S.SESSION_ID
                 AND P.JOIN_STATUS='JOINED') AS TOTAL_PLAYERS,
                (SELECT COUNT(*)
                 FROM F_OPEN_PLAY_PARTICIPANTS P
                 WHERE P.SESSION_ID=S.SESSION_ID
                 AND P.USER_ID='$userID'
                 AND P.JOIN_STATUS='JOINED') AS ALREADY_JOINED
             FROM F_OPEN_PLAY_SESSIONS S
             INNER JOIN F_VENUES V ON S.VENUE_ID=V.VENUE_ID
             LEFT JOIN F_COURTS C ON S.COURT_ID=C.COURT_ID
             INNER JOIN F_USERS U ON S.CREATED_BY=U.USER_ID
             WHERE S.SESSION_DATE >= CAST(GETDATE() AS DATE)
             AND S.SESSION_STATUS IN ('OPEN','FULL')
             AND ('$venueFilter'='' OR V.VENUE_NAME='$venueFilter')
             ORDER BY S.SESSION_DATE, S.START_TIME";

$sessionResult=sqlsrv_query($conn,$sessionSQL);

if($sessionResult==false){
    die(print_r(sqlsrv_errors(),true));
}

//stores the sessions in an array
$sessions=[];

while($session=sqlsrv_fetch_array($sessionResult,SQLSRV_FETCH_ASSOC)){
    $sessions[]=$session;
}

sqlsrv_free_stmt($sessionResult);
?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Open Play | The Dink Club</title>

    <!--Bootstrap 5.2.3 CSS-->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!--Google Fonts-->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!--CSS files-->
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="openplaystyle.css">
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
            <a href="openplay.php" class="active">Open Play</a>

            <!--BOOK A COURT DROPDOWN-->
            <div class="nav-dropdown">
                <a href="bookcourt.php" class="dropdown-toggle">Book a Court</a>

                <div class="dropdown-content">
                    <a href="mybookings.php">My Bookings</a>
                </div>
            </div>

            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>


    <!--Main Content-->
    <main class="openplaycontainer">

        <h1>Find Your Next Game</h1>

        <p class="subtitle">
            Meet other members and enjoy a game together.
        </p>

        <!--Shows which venue is being displayed when coming from the Venues page-->
        <?php if($venueFilter!=""){ ?>
            <p class="venuefilternote">
                Showing open plays at <strong><?php echo htmlspecialchars($venueFilter); ?></strong>.
                <a href="openplay.php">Show all venues</a>
            </p>
        <?php } ?>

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


        <div class="sessionlist">

            <?php if(count($sessions)>0){ ?>

                <?php foreach($sessions as $session){ ?>

                    <?php
                    $totalPlayers=(int)$session['TOTAL_PLAYERS'];
                    $maxPlayers=(int)$session['MAX_PLAYERS'];
                    $availableSlots=$maxPlayers-$totalPlayers;

                    $sessionDate=$session['SESSION_DATE']->format('F d, Y');
                    $startTime=$session['START_TIME']->format('h:i A');
                    $endTime=$session['END_TIME']->format('h:i A');

                    $alreadyJoined=((int)$session['ALREADY_JOINED']>0);

                    //checks if the logged-in member is the one who created (hosts) this session
                    $isHost=((int)$session['CREATED_BY']===(int)$userID);
                    ?>

                    <div class="sessioncard">

                        <div class="sessioncardheader">
                            <h2><?php echo htmlspecialchars($session['VENUE_NAME']); ?></h2>

                            <?php if($availableSlots<=0){ ?>
                                <span class="badge bg-secondary">FULL</span>
                            <?php } else { ?>
                                <span class="badge bg-success">OPEN</span>
                            <?php } ?>
                        </div>

                        <p>
                            <strong>Court:</strong>
                            <?php echo htmlspecialchars($session['COURT_NAME'] ?? 'Not specified'); ?>
                        </p>

                        <p>
                            <strong>Date:</strong>
                            <?php echo $sessionDate; ?>
                        </p>

                        <p>
                            <strong>Time:</strong>
                            <?php echo $startTime." - ".$endTime; ?>
                        </p>

                        <p>
                            <strong>Level:</strong>
                            <?php echo htmlspecialchars($session['SKILL_LEVEL'] ?? 'All Levels'); ?>
                        </p>

                        <p>
                            <strong>Price:</strong>
                            <?php
                            //shows the price per player, or Free when the price is 0
                            $price=(float)($session['PRICE'] ?? 0);
                            echo $price>0 ? "₱".number_format($price,2)." per player" : "Free";
                            ?>
                        </p>

                        <p>
                            <strong>Organizer:</strong>
                            <?php echo htmlspecialchars($session['FIRST_NAME']." ".$session['LAST_NAME']); ?>
                        </p>

                        <p>
                            <strong>Players:</strong>
                            <?php echo $totalPlayers." / ".$maxPlayers; ?>
                        </p>

                        <p>
                            <strong>Available Slots:</strong>
                            <?php echo max(0,$availableSlots); ?>
                        </p>

                        <?php if(!empty($session['DESCRIPTION'])){ ?>
                            <p>
                                <?php echo htmlspecialchars($session['DESCRIPTION']); ?>
                            </p>
                        <?php } ?>

                        <!--Join or leave session-->
                        <form action="openplay.php" method="POST">

                            <input type="hidden" name="session_id"
                                value="<?php echo (int)$session['SESSION_ID']; ?>">

                            <?php if($isHost){ ?>

                                <p class="hostnote">You are hosting this session.</p>

                            <?php } elseif($alreadyJoined){ ?>

                                <button type="submit" name="leave" class="leavebutton">
                                    Leave Session
                                </button>

                            <?php } elseif($availableSlots>0){ ?>

                                <button type="submit" name="join" class="joinbutton">
                                    Join Session
                                </button>

                            <?php } else { ?>

                                <button type="button" class="fullbutton" disabled>
                                    Session Full
                                </button>

                            <?php } ?>

                        </form>

                    </div>

                <?php } ?>

            <?php } else { ?>

                <div class="emptymessage">
                    <h2>No Open Play Sessions Yet</h2>
                    <p>There are currently no upcoming sessions. Please check again later!</p>
                </div>

            <?php } ?>

        </div>

    </main>


    <!--Footer-->
    <footer>
        <p>The Dink Club | EST. 2026</p>
    </footer>

    <!--Bootstrap JavaScript-->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>