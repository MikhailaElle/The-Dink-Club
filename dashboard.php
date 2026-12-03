
<?php
//havent checked if this is correct yet

//session_start() is a built-in PHP function
//starts the session to remember the logged-in user
session_start();

//checks if the user is logged in
if(!isset($_SESSION['USER_ID'])){
    header("Location: login.php");
    exit();
}

//admins and venue managers have their own dashboards, so they are sent there
if($_SESSION['ROLE']=='ADMIN'){
    header("Location: admin.php");
    exit();
}

if($_SESSION['ROLE']=='VENUE_MANAGER'){
    header("Location: manager.php");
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

//moves finished bookings and open-play sessions to the history
updatePastRecords($conn);

//gets the user's first name from the USERS table
$sql="SELECT FIRST_NAME FROM F_USERS WHERE USER_ID='{$_SESSION['USER_ID']}'";

$result=sqlsrv_query($conn,$sql);

//checks whether SQL Server successfully executed the query
if($result==false){
    die(print_r(sqlsrv_errors(),true));
}

//retrieves the user's information
$user=sqlsrv_fetch_array($result,SQLSRV_FETCH_ASSOC);

//releases the resources used by the SQL query
sqlsrv_free_stmt($result);

//gets the user's first name
$firstname=$user['FIRST_NAME'];

//gets the user's role
$role=$_SESSION['ROLE'];


//gets the member's next 3 upcoming court bookings (pending or confirmed)
$upcomingBookingSQL="SELECT TOP 3
                        B.BOOKING_DATE,
                        B.START_TIME,
                        B.END_TIME,
                        B.BOOKING_STATUS,
                        C.COURT_NAME,
                        V.VENUE_NAME
                     FROM F_COURT_BOOKINGS B
                     INNER JOIN F_COURTS C ON B.COURT_ID=C.COURT_ID
                     INNER JOIN F_VENUES V ON C.VENUE_ID=V.VENUE_ID
                     WHERE B.USER_ID='{$_SESSION['USER_ID']}'
                     AND B.BOOKING_STATUS IN ('PENDING','CONFIRMED')
                     ORDER BY B.BOOKING_DATE, B.START_TIME";

$upcomingBookingResult=sqlsrv_query($conn,$upcomingBookingSQL);

if($upcomingBookingResult==false){
    die(print_r(sqlsrv_errors(),true));
}

$activities=[];

while($row=sqlsrv_fetch_array($upcomingBookingResult,SQLSRV_FETCH_ASSOC)){
    $row['TYPE']="Court Booking";
    $row['STATUS']=$row['BOOKING_STATUS'];
    $row['THE_DATE']=$row['BOOKING_DATE'];
    $activities[]=$row;
}

sqlsrv_free_stmt($upcomingBookingResult);


//gets the member's next 3 upcoming open-play sessions that they joined
$upcomingPlaySQL="SELECT TOP 3
                    S.SESSION_DATE,
                    S.START_TIME,
                    S.END_TIME,
                    C.COURT_NAME,
                    V.VENUE_NAME
                  FROM F_OPEN_PLAY_PARTICIPANTS P
                  INNER JOIN F_OPEN_PLAY_SESSIONS S ON P.SESSION_ID=S.SESSION_ID
                  INNER JOIN F_VENUES V ON S.VENUE_ID=V.VENUE_ID
                  LEFT JOIN F_COURTS C ON S.COURT_ID=C.COURT_ID
                  WHERE P.USER_ID='{$_SESSION['USER_ID']}' AND P.JOIN_STATUS='JOINED'
                  AND S.SESSION_STATUS IN ('OPEN','FULL')
                  ORDER BY S.SESSION_DATE, S.START_TIME";

$upcomingPlayResult=sqlsrv_query($conn,$upcomingPlaySQL);

if($upcomingPlayResult==false){
    die(print_r(sqlsrv_errors(),true));
}

while($row=sqlsrv_fetch_array($upcomingPlayResult,SQLSRV_FETCH_ASSOC)){
    $row['TYPE']="Open Play";
    $row['STATUS']="JOINED";
    $row['THE_DATE']=$row['SESSION_DATE'];
    $activities[]=$row;
}

sqlsrv_free_stmt($upcomingPlayResult);

//puts bookings and open plays together, the nearest one first
usort($activities,function($a,$b){
    $first=$a['THE_DATE']->format('Y-m-d')." ".$a['START_TIME']->format('H:i');
    $second=$b['THE_DATE']->format('Y-m-d')." ".$b['START_TIME']->format('H:i');
    return strcmp($first,$second);
});

//shows only the next 4 activities
$activities=array_slice($activities,0,4);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard | The Dink Club</title>

    <!--Bootstrap CSS-->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!--Google Fonts-->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!--CSS-->
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="dashboardstyle.css?v=3">
</head>

<body>

    <!--HEADER-->
    <header>
        <div class="logo">
            <h1>THE DINK CLUB</h1>
            <p>WOMEN'S PICKLEBALL SOCIETY</p>
        </div>

        <nav>
            <a href="dashboard.php" class="active">Dashboard</a>
            <a href="privatevenues.php">Venues</a>
            <a href="community.php">Community</a>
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


    <!--MAIN DASHBOARD-->
    <main class="dashboardcontainer">

        <!--WELCOME SECTION-->
        <section class="dashboardwelcome">

            <div>
                <p class="dashboardlabel">MEMBER DASHBOARD</p>

                <h1>Welcome back, <?php echo htmlspecialchars($firstname); ?>!</h1>

                <p>
                    Your next game is just around the corner.
                    Let's get back on the court!
                </p>
            </div>

            <div class="welcomeimage">
                <img src="images/dashboard-background.jpeg" alt="Women playing pickleball">
            </div>

        </section>


        <!--QUICK ACTIONS-->
        <section class="dashboardactions">

            <h2>What would you like to do?</h2>

            <div class="actioncards">

                <div class="actioncard">
                    <h3>Book a Court</h3>
                    <p>Find a venue and reserve your preferred playing schedule.</p>
                    <a href="bookcourt.php">Book Now</a>
                </div>

                <div class="actioncard">
                    <h3>Join Open Play</h3>
                    <p>Meet other members and join an upcoming pickleball game.</p>
                    <a href="openplay.php">Explore Games</a>
                </div>

                <div class="actioncard">
                    <h3>Explore Venues</h3>
                    <p>Discover courts where you can play and connect with others.</p>
                    <a href="privatevenues.php">View Venues</a>
                </div>

            </div>

        </section>


        <!--MEMBER ACTIVITY-->
        <section class="dashboardactivity">

            <div class="activityheading">
                <div>
                    <p class="dashboardlabel">YOUR ACTIVITIES</p>
                    <h2>My Pickleball Activities</h2>
                </div>

                <a href="mybookings.php">View All</a>
            </div>

            <?php if(count($activities)>0){ ?>

                <!--Upcoming bookings and open plays-->
                <div class="activitylist">

                    <?php foreach($activities as $activity){ ?>

                        <div class="activityitem">

                            <div>
                                <h3><?php echo htmlspecialchars($activity['VENUE_NAME']); ?></h3>

                                <p>
                                    <?php echo htmlspecialchars($activity['COURT_NAME'] ?? 'Court not specified'); ?>
                                    |
                                    <?php echo $activity['THE_DATE']->format('M d, Y'); ?>
                                    |
                                    <?php echo $activity['START_TIME']->format('h:i A')." - ".$activity['END_TIME']->format('h:i A'); ?>
                                </p>
                            </div>

                            <span class="activitytag">
                                <?php echo htmlspecialchars($activity['TYPE']); ?>
                                -
                                <?php echo htmlspecialchars($activity['STATUS']); ?>
                            </span>

                        </div>

                    <?php } ?>

                </div>

            <?php } else { ?>

                <div class="activityempty">
                    <h3>Ready for your next game?</h3>

                    <p>
                        Your upcoming court bookings and open-play sessions
                        will appear here once you join or reserve a game.
                    </p>

                    <a href="bookcourt.php">Find Your Next Game</a>
                </div>

            <?php } ?>

        </section>


        <!--COMMUNITY SECTION-->
        <section class="dashboardcommunity">

            <div>
                <p class="dashboardlabel">THE DINK CLUB COMMUNITY</p>

                <h2>More than just a game.</h2>

                <p>
                    Meet fellow players, share experiences, and
                    build friendships both on and off the court.
                </p>

                <a href="community.php">Meet the Community</a>
            </div>

        </section>

    </main>


    <!--FOOTER-->
    <footer>
        <p>The Dink Club | EST. 2026</p>
        <p>A community on and off the court.</p>
    </footer>

</body>
</html>
