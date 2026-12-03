<?php
//starts the session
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

//check if database connection is successful
if($conn==false){
    die(print_r(sqlsrv_errors(),true));
}

//gets the approved (active) venues from the database
//venues registered by venue managers appear here after the admin approves them
$venueSQL="SELECT
                V.VENUE_ID,
                V.VENUE_NAME,
                V.CITY,
                V.DESCRIPTION,
                V.WEBSITE_URL,
                V.IMAGE_PATH,
                (SELECT COUNT(*)
                 FROM F_COURTS C
                 WHERE C.VENUE_ID=V.VENUE_ID
                 AND C.IS_ACTIVE=1) AS TOTAL_COURTS
           FROM F_VENUES V
           WHERE V.IS_ACTIVE=1
           ORDER BY V.VENUE_NAME";

$venueResult=sqlsrv_query($conn,$venueSQL);

//checks whether SQL Server successfully executed the query
if($venueResult==false){
    die(print_r(sqlsrv_errors(),true));
}

//stores the venue records in an array
$venues=[];

while($venue=sqlsrv_fetch_array($venueResult,SQLSRV_FETCH_ASSOC)){
    $venues[]=$venue;
}

sqlsrv_free_stmt($venueResult);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Partner Venues | The Dink Club</title>

    <!--Bootstrap 5.3.3-->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!--Google Fonts-->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!--CSS-->
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="venuesstyle.css">
</head>

<body>

    <!--HEADER-->
    <header>
        <div class="logo">
            <h1>THE DINK CLUB</h1>
            <p>WOMEN'S PICKLEBALL SOCIETY</p>
        </div>

        <nav>
            <a href="dashboard.php">Dashboard</a>
            <a href="privatevenues.php" class="active">Venues</a>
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


    <!--MAIN CONTENT-->
    <main class="venuescontainer">

        <!--INTRODUCTION-->
        <section class="venueshero">
            <p class="venueslabel">MEMBER ACCESS</p>

            <h1>Find Your Next Court.</h1>

            <p>
                Choose one of our partner venues, select your preferred
                date, and start planning your next pickleball game.
            </p>

            <p class="partnernotice">
                The Dink Club works with independent partner venues.
                All reservations are subject to venue confirmation.
            </p>
        </section>


        <!--DATE SELECTION-->
        <section class="venuecalendar">

            <div>
                <p class="venueslabel">PLAN YOUR GAME</p>
                <h2>When would you like to play?</h2>

                <p>
                    Select your preferred date before choosing a venue.
                </p>
            </div>

            <form action="bookcourt.php" method="GET" class="row g-3 align-items-end">

                <div class="col-md-8">

                    <label for="booking_date" class="form-label">
                        Preferred Playing Date
                    </label>

                    <input type="date"
                           class="form-control"
                           id="booking_date"
                           name="booking_date"
                           min="<?php echo date('Y-m-d'); ?>"
                           required>

                </div>

                <div class="col-md-4">

                    <button type="submit" class="btn venuebutton w-100">
                        Find a Court
                    </button>

                </div>

            </form>

        </section>


        <!--VENUE LIST-->
        <section class="venuecollection">

            <div class="venueheading">
                <div>
                    <p class="venueslabel">OUR PARTNERS</p>
                    <h2>Available Partner Venues</h2>
                </div>

                <span><?php echo count($venues); ?> Location<?php echo count($venues)==1 ? "" : "s"; ?></span>
            </div>


            <div class="row g-4">


                <!--PICKLE YARD SOMO-->
                <!--PICKLEPLANET-->
                <!--(the two comments above marked the original hard-coded venue cards.
                    The venue cards are now loaded from the database (F_VENUES),
                    so these two venues and every newly approved venue appear automatically.
                    Add the two original venues to the database with database_updates.sql)-->

                <?php if(count($venues)==0){ ?>

                    <div class="col-12">
                        <p>No partner venues are available yet. Please check again later!</p>
                    </div>

                <?php } ?>

                <?php foreach($venues as $venue){ ?>

                    <!--VENUE CARD-->
                    <div class="col-md-6">

                        <div class="card venuecard h-100">

                            <!--uses the venue photo, or a default photo if none was uploaded yet-->
                            <img src="<?php echo htmlspecialchars(!empty($venue['IMAGE_PATH']) ? $venue['IMAGE_PATH'] : 'images/home-background.jpeg'); ?>"
                                 class="card-img-top venueimage"
                                 alt="<?php echo htmlspecialchars($venue['VENUE_NAME']); ?>">

                            <div class="card-body">

                                <span class="partnerbadge">PARTNER VENUE</span>

                                <h3 class="card-title"><?php echo htmlspecialchars($venue['VENUE_NAME']); ?></h3>

                                <p class="venuecategory">
                                    <?php echo (int)$venue['TOTAL_COURTS']; ?>
                                    Pickleball Court<?php echo ((int)$venue['TOTAL_COURTS']==1) ? "" : "s"; ?>
                                </p>

                                <p class="venueaddress">
                                    <?php echo htmlspecialchars($venue['CITY'] ?? ''); ?>
                                </p>

                                <?php if(!empty($venue['DESCRIPTION'])){ ?>
                                    <p class="venueaddress">
                                        <?php echo htmlspecialchars($venue['DESCRIPTION']); ?>
                                    </p>
                                <?php } ?>

                                <?php
                                //only shows the website link if it is a real http/https link
                                $website=$venue['WEBSITE_URL'] ?? "";
                                $websiteScheme=parse_url($website,PHP_URL_SCHEME);

                                if($website!="" && in_array($websiteScheme,['http','https'])){
                                ?>
                                    <a href="<?php echo htmlspecialchars($website); ?>"
                                       target="_blank"
                                       rel="noopener"
                                       class="venueexternallink">
                                        Visit Venue Page
                                    </a>
                                <?php } ?>

                                <form action="bookcourt.php" method="GET">

                                    <input type="hidden"
                                           name="venue_id"
                                           value="<?php echo (int)$venue['VENUE_ID']; ?>">

                                    <div class="mt-3">

                                        <label class="form-label">
                                            Preferred Date
                                        </label>

                                        <input type="date"
                                               name="booking_date"
                                               class="form-control"
                                               min="<?php echo date('Y-m-d'); ?>"
                                               required>

                                    </div>

                                    <button type="submit" class="btn venuebutton w-100 mt-3">
                                        Reserve This Venue
                                    </button>

                                </form>

                                <a href="openplay.php?venue=<?php echo urlencode($venue['VENUE_NAME']); ?>"
                                   class="btn venueoutlinebutton w-100 mt-2">
                                    Explore Open Play
                                </a>

                            </div>
                        </div>

                    </div>

                <?php } ?>

            </div>

        </section>


        <!--REMINDER-->
        <section class="venuescta">

            <h2>Let's Get You on the Court!</h2>

            <p>
                Choose your preferred venue and date to start
                your reservation request.
            </p>

            <p class="small">
                Please wait for confirmation. Submitting a request
                does not guarantee that a court has been reserved.
            </p>

        </section>

    </main>


    <!--FOOTER-->
    <footer>
        <p>The Dink Club | EST. 2026</p>
        <p>A community on and off the court.</p>
    </footer>

    <!--Bootstrap JavaScript-->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>