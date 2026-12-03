<?php
//playhistory.php  (NEW FILE)
//shows every game the logged-in player has already played
//
//HOW IT IS CONNECTED TO THE BOOKINGS:
//1. the player books a court (status PENDING)
//2. the VENUE MANAGER confirms it in manager.php (status CONFIRMED)
//3. when the booked time is over, updatePastRecords() in functions.php changes it
//   to COMPLETED automatically (nobody has to do anything)
//4. COMPLETED bookings appear here as played games
//open plays work the same way: when a session the player joined is over, it becomes COMPLETED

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

//moves finished bookings and open plays to the history, so this page is always up to date
updatePastRecords($conn);

//gets the ID of the logged-in user
$userID=$_SESSION['USER_ID'];


//gets the games the player already played:
//1. court bookings that were confirmed and are now COMPLETED
//2. open plays that the player joined and are now COMPLETED
//   (open plays hosted by the player are left out, because the hosted game is
//    already counted through the player's own court booking)
$historySQL="SELECT 'Court Booking' AS KIND,
                    B.BOOKING_DATE AS THE_DATE,
                    B.START_TIME,
                    B.END_TIME,
                    V.VENUE_NAME,
                    C.COURT_NAME
             FROM F_COURT_BOOKINGS B
             INNER JOIN F_COURTS C ON B.COURT_ID=C.COURT_ID
             INNER JOIN F_VENUES V ON C.VENUE_ID=V.VENUE_ID
             WHERE B.USER_ID='$userID' AND B.BOOKING_STATUS='COMPLETED'

             UNION ALL

             SELECT 'Open Play',
                    S.SESSION_DATE,
                    S.START_TIME,
                    S.END_TIME,
                    V.VENUE_NAME,
                    C.COURT_NAME
             FROM F_OPEN_PLAY_PARTICIPANTS P
             INNER JOIN F_OPEN_PLAY_SESSIONS S ON P.SESSION_ID=S.SESSION_ID
             INNER JOIN F_VENUES V ON S.VENUE_ID=V.VENUE_ID
             LEFT JOIN F_COURTS C ON S.COURT_ID=C.COURT_ID
             WHERE P.USER_ID='$userID' AND P.JOIN_STATUS='JOINED'
             AND S.SESSION_STATUS='COMPLETED'
             AND S.CREATED_BY<>P.USER_ID

             ORDER BY THE_DATE DESC, START_TIME DESC";

$historyResult=sqlsrv_query($conn,$historySQL);

if($historyResult==false){
    die(print_r(sqlsrv_errors(),true));
}

$games=[];

//counters for the summary
$bookingGames=0;
$openPlayGames=0;
$venuesVisited=[];

while($game=sqlsrv_fetch_array($historyResult,SQLSRV_FETCH_ASSOC)){

    $games[]=$game;

    if($game['KIND']=="Court Booking"){
        $bookingGames++;
    } else {
        $openPlayGames++;
    }

    $venuesVisited[$game['VENUE_NAME']]=true;
}

sqlsrv_free_stmt($historyResult);

$totalGames=count($games);
?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Play History | The Dink Club</title>

    <!--Bootstrap 5.2.3 CSS-->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!--Bootstrap Icons-->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!--Google Fonts-->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!--CSS files-->
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="profilestyle.css">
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
            <a href="mybookings.php">My Bookings</a>
            <a href="profile.php" class="active">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>


    <!--Main Content-->
    <main class="profilecontainer">

        <p class="backlink">
            <a href="profile.php"><i class="bi bi-arrow-left"></i> Back to Profile</a>
        </p>

        <h1>Play History</h1>

        <p class="subtitle">
            Every game you have played, from court bookings and open plays.
        </p>


        <!--Summary-->
        <section class="statsrow">

            <div class="statbox">
                <span class="statnumber"><?php echo $totalGames; ?></span>
                <span class="statlabel">Games Played</span>
            </div>

            <div class="statbox">
                <span class="statnumber"><?php echo $bookingGames; ?></span>
                <span class="statlabel">Court Bookings</span>
            </div>

            <div class="statbox">
                <span class="statnumber"><?php echo $openPlayGames; ?></span>
                <span class="statlabel">Open Plays</span>
            </div>

            <div class="statbox">
                <span class="statnumber"><?php echo count($venuesVisited); ?></span>
                <span class="statlabel">Venues Visited</span>
            </div>

        </section>


        <!--List of games-->
        <section class="profilesection">

            <h2>Your Games</h2>

            <?php if($totalGames>0){ ?>

                <div class="historylist">

                    <?php foreach($games as $game){ ?>

                        <div class="historyitem">

                            <div class="historydate">
                                <span class="historyday"><?php echo $game['THE_DATE']->format('d'); ?></span>
                                <span class="historymonth"><?php echo $game['THE_DATE']->format('M Y'); ?></span>
                            </div>

                            <div class="historyinfo">

                                <strong><?php echo htmlspecialchars($game['VENUE_NAME']); ?></strong>

                                <span>
                                    <?php echo htmlspecialchars($game['COURT_NAME'] ?? 'Court not specified'); ?>
                                    |
                                    <?php echo $game['START_TIME']->format('h:i A')." - ".$game['END_TIME']->format('h:i A'); ?>
                                </span>

                            </div>

                            <span class="historytag <?php echo $game['KIND']=='Open Play' ? 'tag-openplay' : 'tag-booking'; ?>">
                                <?php echo htmlspecialchars($game['KIND']); ?>
                            </span>

                        </div>

                    <?php } ?>

                </div>

            <?php } else { ?>

                <p class="accountnote">
                    You have not played a game yet. Your games appear here after the booked time is over
                    and the venue has confirmed your booking.
                    <a href="bookcourt.php">Book a court</a> or
                    <a href="openplay.php">join an open play</a> to get started!
                </p>

            <?php } ?>

        </section>


        <p class="accountnote">
            Court bookings count once the venue has confirmed them and the time is over.
            Cancelled, declined or expired requests stay in
            <a href="mybookings.php">My Bookings</a> and are not counted as games.
            See how you compare with other players in the
            <a href="rankings.php">Rankings</a>.
        </p>

    </main>


    <!--Footer-->
    <footer>
        <p>The Dink Club | EST. 2026</p>
    </footer>

    <!--Bootstrap JavaScript-->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>