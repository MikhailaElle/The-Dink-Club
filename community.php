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

//gets the ID of the logged-in user
$userID=$_SESSION['USER_ID'];


//gets the registered members and their player information
$memberSQL="SELECT
                U.USER_ID,
                U.FIRST_NAME,
                U.LAST_NAME,
                U.USERNAME,
                P.LOCATION,
                P.SKILL_LEVEL,
                P.BIO,
                P.PROFILE_PHOTO
            FROM F_USERS U
            LEFT JOIN F_PLAYER_PROFILES P
            ON U.USER_ID=P.USER_ID
            WHERE U.ROLE='PLAYER'
            ORDER BY U.FIRST_NAME";

$memberResult=sqlsrv_query($conn,$memberSQL);

if($memberResult==false){
    die(print_r(sqlsrv_errors(),true));
}

//stores the members in an array
$members=[];

while($member=sqlsrv_fetch_array($memberResult,SQLSRV_FETCH_ASSOC)){
    $members[]=$member;
}

sqlsrv_free_stmt($memberResult);


//gets upcoming open-play sessions
$communitySQL="SELECT
                    S.SESSION_ID,
                    S.SESSION_DATE,
                    S.START_TIME,
                    S.END_TIME,
                    S.MAX_PLAYERS,
                    S.DESCRIPTION,
                    S.PRICE,
                    S.SKILL_LEVEL,
                    V.VENUE_NAME,
                    C.COURT_NAME,
                    (SELECT COUNT(*)
                     FROM F_OPEN_PLAY_PARTICIPANTS P
                     WHERE P.SESSION_ID=S.SESSION_ID
                     AND P.JOIN_STATUS='JOINED') AS TOTAL_PLAYERS
               FROM F_OPEN_PLAY_SESSIONS S
               INNER JOIN F_VENUES V
               ON S.VENUE_ID=V.VENUE_ID
               LEFT JOIN F_COURTS C
               ON S.COURT_ID=C.COURT_ID
               WHERE S.SESSION_DATE >= CAST(GETDATE() AS DATE)
               AND S.SESSION_STATUS IN ('OPEN','FULL')
               ORDER BY S.SESSION_DATE, S.START_TIME";

$communityResult=sqlsrv_query($conn,$communitySQL);

if($communityResult==false){
    die(print_r(sqlsrv_errors(),true));
}

//stores upcoming sessions in an array
$communitySessions=[];

while($session=sqlsrv_fetch_array($communityResult,SQLSRV_FETCH_ASSOC)){
    $communitySessions[]=$session;
}

sqlsrv_free_stmt($communityResult);
?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Community | The Dink Club</title>

    <!--Bootstrap 5.2.3 CSS-->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!--Google Fonts-->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!--CSS files-->
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="communitystyle.css">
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
            <a href="community.php" class="active">Community</a>
            <a href="openplay.php">Open Play</a>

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
    <main class="communitycontainer">

        <section class="communityintro">

            <h1>Our Community</h1>

            <p>
                More than just a game. Meet fellow players,
                discover new connections, and enjoy pickleball together.
            </p>

        </section>


        <!--Members Section-->
        <section class="communitysection">

            <div class="sectionheading">
                <h2>Meet Our Members</h2>
                <p>Get to know the players in The Dink Club.</p>
            </div>

            <div class="memberlist">

                <?php if(count($members)>0){ ?>

                    <?php foreach($members as $member){ ?>

                        <div class="membercard">

                            <?php echo avatarHtml($member['PROFILE_PHOTO'] ?? "",$member['FIRST_NAME'],$member['LAST_NAME'],"membericon"); ?>

                            <h3>
                                <?php
                                echo htmlspecialchars(
                                    $member['FIRST_NAME']." ".$member['LAST_NAME']
                                );
                                ?>
                            </h3>

                            <p class="username">
                                @<?php echo htmlspecialchars($member['USERNAME']); ?>
                            </p>

                            <p>
                                <strong>Skill Level:</strong>
                                <?php
                                echo htmlspecialchars(
                                    $member['SKILL_LEVEL'] ?? 'Not specified'
                                );
                                ?>
                            </p>

                            <p>
                                <strong>Location:</strong>
                                <?php
                                echo htmlspecialchars(
                                    $member['LOCATION'] ?? 'Not specified'
                                );
                                ?>
                            </p>

                            <?php if(!empty($member['BIO'])){ ?>

                                <p class="memberbio">
                                    <?php echo htmlspecialchars($member['BIO']); ?>
                                </p>

                            <?php } ?>

                            <!--Opens the profile of the member, where they can be added as a friend (NEW)-->
                            <a href="viewprofile.php?id=<?php echo (int)$member['USER_ID']; ?>" class="communitybutton">
                                View Profile
                            </a>

                        </div>

                    <?php } ?>

                <?php } else { ?>

                    <div class="communityempty">
                        <p>No members to display yet.</p>
                    </div>

                <?php } ?>

            </div>

        </section>


        <!--Upcoming Activities Section-->
        <section class="communitysection">

            <div class="sectionheading">
                <h2>Upcoming Community Games</h2>
                <p>Find a game and meet other members on the court.</p>
            </div>

            <div class="communitysessionlist">

                <?php if(count($communitySessions)>0){ ?>

                    <?php foreach($communitySessions as $session){ ?>

                        <?php
                        $sessionDate=$session['SESSION_DATE']->format('F d, Y');
                        $startTime=$session['START_TIME']->format('h:i A');
                        $endTime=$session['END_TIME']->format('h:i A');

                        $totalPlayers=(int)$session['TOTAL_PLAYERS'];
                        $maxPlayers=(int)$session['MAX_PLAYERS'];
                        $availableSlots=$maxPlayers-$totalPlayers;
                        ?>

                        <div class="communitysessioncard">

                            <h3>
                                <?php echo htmlspecialchars($session['VENUE_NAME']); ?>
                            </h3>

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
                                $price=(float)($session['PRICE'] ?? 0);
                                echo $price>0 ? "₱".number_format($price,2)." per player" : "Free";
                                ?>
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

                            <a href="openplay.php" class="communitybutton">
                                View Open Play
                            </a>

                        </div>

                    <?php } ?>

                <?php } else { ?>

                    <div class="communityempty">
                        <p>No upcoming community games yet. Check back later!</p>
                    </div>

                <?php } ?>

            </div>

        </section>

    </main>


    <!--Footer-->
    <footer>
        <p>The Dink Club | EST. 2026</p>
    </footer>

    <!--Bootstrap JavaScript-->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>