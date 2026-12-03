<?php
//the venue cards are loaded from the database, so only venues that registered
//through "Register Your Venue" and were approved by the admin are shown
//no login is needed for this page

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

    <title>Our Partner Venues | The Dink Club</title>

    <!--Bootstrap 5.2.3-->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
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
            <a href="home.html">Home</a>
            <a href="about.html">About</a>
            <a href="publicvenues.php" class="active">Venues</a>
            <a href="login.php" class="nav-button">Login</a>
            <a href="register.php">Create Account</a>
            <a href="registervenue.php">Register Your Venue</a>
        </nav>
    </header>


    <!--PAGE INTRODUCTION-->
    <main class="venuescontainer">

        <section class="venueshero">
            <p class="venueslabel">PLAY WITH THE DINK CLUB</p>

            <h1>Find Your Court.</h1>

            <p>
                Discover our partner pickleball venues and find
                the perfect place for your next game.
            </p>

            <p class="partnernotice">
                The venues featured here are independent partner
                locations and are not owned by The Dink Club.
            </p>
        </section>


        <!--VENUE LIST-->
        <section class="venuecollection">

            <div class="venueheading">
                <div>
                    <p class="venueslabel">OUR PARTNERS</p>
                    <h2>Featured Venues</h2>
                </div>

                <span><?php echo count($venues); ?> Partner Location<?php echo count($venues)==1 ? "" : "s"; ?></span>
            </div>


            <div class="row g-4">

                <!--PICKLE YARD SOMO-->
                <!--PICKLEPLANET-->
                <!--(the two comments above marked the original hard-coded venue cards.
                    The venue cards are now loaded from the database (F_VENUES),
                    so only venues that registered and were approved appear here)-->

                <?php if(count($venues)==0){ ?>

                    <div class="col-12">
                        <p>No partner venues are available yet. Please check again soon!</p>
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
                                    <p class="venuedescription">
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

                                <div class="venuebuttons">

                                    <a href="register.php" class="btn venuebutton">
                                        Create Account to Reserve
                                    </a>

                                    <a href="login.php" class="btn venueoutlinebutton">
                                        Join Open Play
                                    </a>

                                </div>

                            </div>
                        </div>

                    </div>

                <?php } ?>

            </div>

        </section>


        <!--CALL TO ACTION-->
        <section class="venuescta">

            <h2>Ready to Play?</h2>

            <p>
                Become a member of The Dink Club to reserve courts,
                join open-play sessions, and connect with other players.
            </p>

            <a href="register.php" class="btn venuebutton">
                Become a Member
            </a>

        </section>

    </main>


    <!--FOOTER-->
    <footer>
        <p>The Dink Club | EST. 2026</p>
        <p>A community on and off the court.</p>
    </footer>

    <!--Bootstrap JavaScript-->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>