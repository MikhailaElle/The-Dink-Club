<?php
//rankings.php  (NEW FILE)
//ranks the players by the number of games they played
//
//HOW THE RANKING WORKS:
//games played = completed court bookings + completed open plays that the player joined
//a booking is only COMPLETED after the venue manager confirmed it and the time is over
//(see playhistory.php), so every game in the ranking is connected to a real booking or open play
//players with the same number of games share the same rank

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

//moves finished bookings and open plays to the history, so the ranking is always up to date
updatePastRecords($conn);

//gets the ID of the logged-in user
$userID=$_SESSION['USER_ID'];

//the ranking can be shown for all time or only for this month (rankings.php?period=month)
$period=(isset($_GET['period']) && $_GET['period']=="month") ? "month" : "all";

//the date filters are fixed texts (not typed by the user), so they are safe to put in the query
$bookingFilter="";
$sessionFilter="";

if($period=="month"){
    $bookingFilter="AND BOOKING_DATE >= DATEADD(month, DATEDIFF(month, 0, GETDATE()), 0)";
    $sessionFilter="AND S.SESSION_DATE >= DATEADD(month, DATEDIFF(month, 0, GETDATE()), 0)";
}

//counts the games of every player and gives them a rank
//open plays hosted by the player are left out because the hosted game is already counted
//through the player's own court booking
$rankingSQL="SELECT T.*,
                    RANK() OVER (ORDER BY T.TOTAL_GAMES DESC) AS RANK_NO
             FROM (
                 SELECT U.USER_ID,
                        U.FIRST_NAME,
                        U.LAST_NAME,
                        U.USERNAME,
                        PP.SKILL_LEVEL,
                        PP.PROFILE_PHOTO,
                        ISNULL(B.TOTAL,0) AS BOOKING_GAMES,
                        ISNULL(O.TOTAL,0) AS OPEN_PLAY_GAMES,
                        ISNULL(B.TOTAL,0)+ISNULL(O.TOTAL,0) AS TOTAL_GAMES
                 FROM F_USERS U
                 LEFT JOIN F_PLAYER_PROFILES PP ON PP.USER_ID=U.USER_ID
                 LEFT JOIN (SELECT USER_ID, COUNT(*) AS TOTAL
                            FROM F_COURT_BOOKINGS
                            WHERE BOOKING_STATUS='COMPLETED' $bookingFilter
                            GROUP BY USER_ID) B ON B.USER_ID=U.USER_ID
                 LEFT JOIN (SELECT P.USER_ID, COUNT(*) AS TOTAL
                            FROM F_OPEN_PLAY_PARTICIPANTS P
                            INNER JOIN F_OPEN_PLAY_SESSIONS S ON S.SESSION_ID=P.SESSION_ID
                            WHERE P.JOIN_STATUS='JOINED'
                            AND S.SESSION_STATUS='COMPLETED'
                            AND S.CREATED_BY<>P.USER_ID $sessionFilter
                            GROUP BY P.USER_ID) O ON O.USER_ID=U.USER_ID
                 WHERE U.ROLE='PLAYER'
                 AND ISNULL(B.TOTAL,0)+ISNULL(O.TOTAL,0)>0
             ) T
             ORDER BY RANK_NO, T.FIRST_NAME, T.LAST_NAME";

$rankingResult=sqlsrv_query($conn,$rankingSQL);

if($rankingResult==false){
    die(print_r(sqlsrv_errors(),true));
}

$ranking=[];
$myRow=null;

while($row=sqlsrv_fetch_array($rankingResult,SQLSRV_FETCH_ASSOC)){

    $ranking[]=$row;

    //remembers the row of the logged-in player
    if((int)$row['USER_ID']===(int)$userID){
        $myRow=$row;
    }
}

sqlsrv_free_stmt($rankingResult);

//only the top 20 are shown in the table
$topRanking=array_slice($ranking,0,20);

//checks if the logged-in player is already inside the top 20
$inTop=false;

foreach($topRanking as $row){
    if((int)$row['USER_ID']===(int)$userID){
        $inTop=true;
    }
}
?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Rankings | The Dink Club</title>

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

        <h1>Rankings</h1>

        <p class="subtitle">
            Players are ranked by the number of games they have played.
        </p>

        <!--Choose all time or this month-->
        <div class="periodtabs">
            <a href="rankings.php" class="<?php echo $period=='all' ? 'activetab' : ''; ?>">All Time</a>
            <a href="rankings.php?period=month" class="<?php echo $period=='month' ? 'activetab' : ''; ?>">This Month</a>
        </div>


        <section class="profilesection">

            <?php if(count($topRanking)>0){ ?>

                <div class="table-responsive">

                    <table class="rankingtable">

                        <thead>
                            <tr>
                                <th>Rank</th>
                                <th>Player</th>
                                <th>Skill Level</th>
                                <th>Court Bookings</th>
                                <th>Open Plays</th>
                                <th>Games</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach($topRanking as $row){ ?>

                                <tr class="<?php echo ((int)$row['USER_ID']===(int)$userID) ? 'myrank' : ''; ?>">

                                    <td>
                                        <span class="rankbadge rank-<?php echo (int)$row['RANK_NO']<=3 ? (int)$row['RANK_NO'] : 'other'; ?>">
                                            <?php echo (int)$row['RANK_NO']; ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="rankplayer">

                                            <?php echo avatarHtml($row['PROFILE_PHOTO'] ?? "",$row['FIRST_NAME'],$row['LAST_NAME'],"friendavatar"); ?>

                                            <div class="friendinfo">
                                                <a href="viewprofile.php?id=<?php echo (int)$row['USER_ID']; ?>">
                                                    <?php echo htmlspecialchars($row['FIRST_NAME']." ".$row['LAST_NAME']); ?>
                                                    <?php if((int)$row['USER_ID']===(int)$userID){ echo "(You)"; } ?>
                                                </a>
                                                <span>@<?php echo htmlspecialchars($row['USERNAME']); ?></span>
                                            </div>

                                        </div>
                                    </td>

                                    <td><?php echo htmlspecialchars($row['SKILL_LEVEL'] ?? 'Not specified'); ?></td>
                                    <td><?php echo (int)$row['BOOKING_GAMES']; ?></td>
                                    <td><?php echo (int)$row['OPEN_PLAY_GAMES']; ?></td>
                                    <td><strong><?php echo (int)$row['TOTAL_GAMES']; ?></strong></td>

                                </tr>

                            <?php } ?>

                        </tbody>

                    </table>

                </div>

                <!--Shows the logged-in player's own rank if they are not in the top 20-->
                <?php if($myRow && !$inTop){ ?>

                    <p class="accountnote">
                        Your rank: <strong>#<?php echo (int)$myRow['RANK_NO']; ?></strong>
                        with <?php echo (int)$myRow['TOTAL_GAMES']; ?> game<?php echo (int)$myRow['TOTAL_GAMES']==1 ? '' : 's'; ?>.
                    </p>

                <?php } elseif(!$myRow){ ?>

                    <p class="accountnote">
                        You are not ranked yet. Play your first game to join the ranking!
                    </p>

                <?php } ?>

            <?php } else { ?>

                <p class="accountnote">
                    No games have been played <?php echo $period=='month' ? 'this month' : 'yet'; ?>.
                    Rankings appear once players finish confirmed court bookings or open plays.
                </p>

            <?php } ?>

        </section>


        <p class="accountnote">
            How it works: each completed court booking and each open play you joined counts as one game.
            A booking counts after the venue has confirmed it and the time is over.
            Players with the same number of games share the same rank.
            See your own games in your <a href="playhistory.php">Play History</a>.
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