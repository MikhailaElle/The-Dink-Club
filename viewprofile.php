<?php
//viewprofile.php  (NEW FILE)
//shows the profile of another player (opened from the Community page)
//the member can add the player as a friend from here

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

//loads the shared helper functions (functions.php) and the friend functions (friendfunctions.php)
require_once "functions.php";
require_once "friendfunctions.php";

//gets the ID of the logged-in user
$userID=$_SESSION['USER_ID'];

//gets the ID of the player whose profile is opened (viewprofile.php?id=...)
if(!isset($_GET['id']) || !ctype_digit($_GET['id'])){
    header("Location: community.php");
    exit();
}

$viewID=(int)$_GET['id'];

//variables for messages
$error="";
$success="";

//processes the friend buttons (add friend, cancel, accept, decline, unfriend)
$friendResult=handleFriendAction($conn,$userID);

if($friendResult!==null){

    if($friendResult[0]=="success"){
        $success=$friendResult[1];
    } else {
        $error=$friendResult[1];
    }
}

//gets the information of the player (only players can be viewed)
$profileSQL="SELECT
                U.USER_ID,
                U.FIRST_NAME,
                U.LAST_NAME,
                U.USERNAME,
                P.PHONE_NUMBER,
                P.LOCATION,
                P.SKILL_LEVEL,
                P.BIO,
                P.PROFILE_PHOTO
             FROM F_USERS U
             LEFT JOIN F_PLAYER_PROFILES P
             ON U.USER_ID=P.USER_ID
             WHERE U.USER_ID='$viewID' AND U.ROLE='PLAYER'";

$profileResult=sqlsrv_query($conn,$profileSQL);

if($profileResult==false){
    die(print_r(sqlsrv_errors(),true));
}

$player=sqlsrv_fetch_array($profileResult,SQLSRV_FETCH_ASSOC);

sqlsrv_free_stmt($profileResult);

//checks if the logged-in member is looking at their own profile
$isMe=($viewID===(int)$userID);

//only players can add friends
$canAddFriends=($_SESSION['ROLE']=="PLAYER");

$state="none";
$friendCount=0;

if($player){

    //how the logged-in member and this player are connected
    $state=getFriendshipState($conn,$userID,$viewID);

    //counts the friends of this player
    $countResult=sqlsrv_query(
        $conn,
         "SELECT COUNT(*) AS TOTAL
         FROM F_FRIENDSHIPS
         WHERE STATUS='ACCEPTED' AND (REQUESTER_ID='$viewID' OR ADDRESSEE_ID='$viewID')"
    );

    if($countResult==false){
        die(print_r(sqlsrv_errors(),true));
    }

    $countRow=sqlsrv_fetch_array($countResult,SQLSRV_FETCH_ASSOC);
    $friendCount=(int)$countRow['TOTAL'];

    sqlsrv_free_stmt($countResult);
}
?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Player Profile | The Dink Club</title>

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
    <main class="profilecontainer">

        <p class="backlink">
            <a href="community.php"><i class="bi bi-arrow-left"></i> Back to Community</a>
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


        <?php if(!$player){ ?>

            <!--The player does not exist-->
            <section class="profilesection">
                <h2>Player Not Found</h2>
                <p class="accountnote">
                    This player could not be found. Please go back to the Community page.
                </p>
            </section>

        <?php } else { ?>

            <!--Player Profile-->
            <section class="profilesection">

                <div class="viewheader">

                    <?php echo avatarHtml($player['PROFILE_PHOTO'] ?? "",$player['FIRST_NAME'],$player['LAST_NAME'],"friendavatar bigavatar"); ?>

                    <div>
                        <h2 class="viewname">
                            <?php echo htmlspecialchars($player['FIRST_NAME']." ".$player['LAST_NAME']); ?>
                        </h2>

                        <p class="viewusername">
                            @<?php echo htmlspecialchars($player['USERNAME']); ?>
                            &middot;
                            <?php echo $friendCount; ?> friend<?php echo $friendCount==1 ? "" : "s"; ?>
                        </p>
                    </div>

                </div>


                <!--Friend buttons: they change depending on how the two members are connected-->
                <div class="friendbuttons">

                    <?php if($isMe){ ?>

                        <p class="accountnote">This is your profile.</p>

                        <a href="profile.php" class="friendbutton">Edit My Profile</a>

                    <?php } elseif($canAddFriends){ ?>

                        <form action="viewprofile.php?id=<?php echo $viewID; ?>" method="POST" class="friendactions">

                            <input type="hidden" name="other_id" value="<?php echo $viewID; ?>">

                            <?php if($state=="none"){ ?>

                                <button type="submit" name="friend_action" value="send" class="friendbutton">
                                    <i class="bi bi-person-plus"></i> Add Friend
                                </button>

                            <?php } elseif($state=="sent"){ ?>

                                <span class="friendstatus">Friend request sent</span>

                                <button type="submit" name="friend_action" value="cancel" class="friendbutton friendbutton-outline">
                                    Cancel Request
                                </button>

                            <?php } elseif($state=="received"){ ?>

                                <span class="friendstatus">Sent you a friend request</span>

                                <button type="submit" name="friend_action" value="accept" class="friendbutton">
                                    Accept
                                </button>

                                <button type="submit" name="friend_action" value="decline" class="friendbutton friendbutton-outline">
                                    Decline
                                </button>

                            <?php } else { ?>

                                <span class="friendstatus"><i class="bi bi-check-circle"></i> Friends</span>

                                <button type="submit" name="friend_action" value="unfriend" class="friendbutton friendbutton-outline"
                                    onclick="return confirm('Remove this member from your friends?');">
                                    Unfriend
                                </button>

                            <?php } ?>

                        </form>

                    <?php } ?>

                </div>


                <!--Player information-->
                <div class="profiledetails">

                    <p>
                        <strong>Skill Level:</strong>
                        <?php echo htmlspecialchars(($player['SKILL_LEVEL'] ?? "")!="" ? $player['SKILL_LEVEL'] : "Not specified"); ?>
                    </p>

                    <p>
                        <strong>Location:</strong>
                        <?php echo htmlspecialchars(($player['LOCATION'] ?? "")!="" ? $player['LOCATION'] : "Not specified"); ?>
                    </p>

                    <p>
                        <strong>About Me:</strong>
                        <?php echo htmlspecialchars(($player['BIO'] ?? "")!="" ? $player['BIO'] : "Not specified"); ?>
                    </p>

                    <!--The phone number is private: only the player and their friends can see it-->
                    <?php if($isMe || $state=="friends"){ ?>

                        <p>
                            <strong>Phone Number:</strong>
                            <?php echo htmlspecialchars(($player['PHONE_NUMBER'] ?? "")!="" ? $player['PHONE_NUMBER'] : "Not specified"); ?>
                        </p>

                    <?php } ?>

                </div>

                <?php if(!$isMe && $state!="friends"){ ?>
                    <p class="accountnote">
                        The phone number is only visible to friends.
                    </p>
                <?php } ?>

            </section>

        <?php } ?>

    </main>


    <!--Footer-->
    <footer>
        <p>The Dink Club | EST. 2026</p>
    </footer>

    <!--Bootstrap JavaScript-->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>