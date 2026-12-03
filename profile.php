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

//loads the shared helper functions (functions.php) and the friend functions (friendfunctions.php)
require_once "functions.php";
require_once "friendfunctions.php";

//gets the ID of the logged-in user
$userID=$_SESSION['USER_ID'];

//variables for messages
$error="";
$success="";

//tells the page to open the edit form again if there was an error while saving
$showEdit=false;

//processes the friend buttons (accept, decline, unfriend)
$friendResult=handleFriendAction($conn,$userID);

if($friendResult!==null){

    if($friendResult[0]=="success"){
        $success=$friendResult[1];
    } else {
        $error=$friendResult[1];
    }
}

//variables for the profile fields
$phoneNumber="";
$location="";
$skillLevel="";
$bio="";


//processes the profile update after clicking the button
if(isset($_POST['submit'])){

    //gets the values entered in the form
    $phoneNumber=trim($_POST['phone_number']);
    $location=trim($_POST['location']);
    $skillLevel=$_POST['skill_level'];
    $bio=trim($_POST['bio']);

    //checks the profile photo (optional) (NEW)
    //only real JPG, PNG or WEBP images up to 2 MB are accepted
    $photoError="";
    $newPhotoExtension="";
    $removePhoto=isset($_POST['remove_photo']);

    if(isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error']!==UPLOAD_ERR_NO_FILE){

        if($_FILES['profile_photo']['error']!==UPLOAD_ERR_OK){

            $photoError="The photo could not be uploaded. Please choose a smaller JPG, PNG or WEBP image.";

        } else {

            $allowedPhotoTypes=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];

            //getimagesize() reads the real file, so a renamed non-image file is rejected
            $photoInfo=@getimagesize($_FILES['profile_photo']['tmp_name']);

            if($photoInfo===false || !isset($allowedPhotoTypes[$photoInfo['mime']])){
                $photoError="Please upload a JPG, PNG or WEBP image.";
            } elseif($_FILES['profile_photo']['size']>2*1024*1024){
                $photoError="The photo must be 2 MB or smaller.";
            } else {
                $newPhotoExtension=$allowedPhotoTypes[$photoInfo['mime']];
            }
        }
    }

    //checks if the selected skill level is valid
    $allowedSkills=['Beginner','Intermediate','Advanced'];

    if(!in_array($skillLevel,$allowedSkills)){
        $error="Please select a valid skill level.";
    }

    else if($photoError!=""){

        $error=$photoError;

    }

    else if(strlen($phoneNumber)>20 || strlen($location)>100 || strlen($bio)>500){

        $error="One or more fields exceed their allowed length.";

    } else {

        //checks if the member already has a player profile
        $checkSQL="SELECT USER_ID
                   FROM F_PLAYER_PROFILES
                   WHERE USER_ID='$userID'";

        $checkResult=sqlsrv_query($conn,$checkSQL);

        if($checkResult==false){
            die(print_r(sqlsrv_errors(),true));
        }

        $existingProfile=sqlsrv_fetch_array(
            $checkResult,
            SQLSRV_FETCH_ASSOC
        );

        sqlsrv_free_stmt($checkResult);

        if($existingProfile){

            //updates the existing player profile
            $phoneValue=$phoneNumber=="" ? "NULL" : "'$phoneNumber'";
            $locationValue=$location=="" ? "NULL" : "'$location'";
            $skillValue=$skillLevel=="" ? "NULL" : "'$skillLevel'";
            $bioValue=$bio=="" ? "NULL" : "'$bio'";
            $profileSQL="UPDATE F_PLAYER_PROFILES
                         SET PHONE_NUMBER=$phoneValue,
                             LOCATION=$locationValue,
                             SKILL_LEVEL=$skillValue,
                             BIO=$bioValue
                         WHERE USER_ID='$userID'";

        } else {

            //creates a player profile if one does not exist yet
            $profileSQL="INSERT INTO F_PLAYER_PROFILES
                         (PHONE_NUMBER, LOCATION, SKILL_LEVEL, BIO, USER_ID)
                         VALUES ($phoneValue, $locationValue, $skillValue, $bioValue, '$userID')";
        }

        $profileResult=sqlsrv_query($conn,$profileSQL);

        if($profileResult){

            $success="Your profile has been successfully updated!";
            sqlsrv_free_stmt($profileResult);

            //saves, changes or removes the profile photo (NEW)
            if($newPhotoExtension!="" || $removePhoto){

                //gets the old photo so its file can be deleted
                $oldPhotoResult=sqlsrv_query(
                    $conn,
                     "SELECT PROFILE_PHOTO FROM F_PLAYER_PROFILES WHERE USER_ID='$userID'"
                );

                $oldPhotoRow=($oldPhotoResult!==false) ? sqlsrv_fetch_array($oldPhotoResult,SQLSRV_FETCH_ASSOC) : false;
                $oldPhoto=$oldPhotoRow ? ($oldPhotoRow['PROFILE_PHOTO'] ?? "") : "";

                $newPhotoPath=null;

                if($newPhotoExtension!=""){

                    //the photos are saved in images/profiles (the folder is created if it does not exist)
                    $photoFolder=__DIR__."/images/profiles/";

                    if(!is_dir($photoFolder)){
                        mkdir($photoFolder,0777,true);
                    }

                    $newPhotoName="player-".(int)$userID."-".time().".".$newPhotoExtension;

                    if(move_uploaded_file($_FILES['profile_photo']['tmp_name'],$photoFolder.$newPhotoName)){
                        $newPhotoPath="images/profiles/".$newPhotoName;
                    } else {
                        $error="Your profile was saved, but the photo could not be uploaded. Please check the images folder.";
                        $success="";
                    }
                }

                //saves the new path, or empties it when the photo is removed
                if($newPhotoPath!==null || ($removePhoto && $newPhotoExtension=="")){

                    $photoSaveResult=sqlsrv_query(
                        $conn,
                         "UPDATE F_PLAYER_PROFILES SET PROFILE_PHOTO=".($newPhotoPath===null ? "NULL" : "'$newPhotoPath'")." WHERE USER_ID='$userID'"
                    );

                    if($photoSaveResult!==false){

                        //deletes the old photo file
                        if($oldPhoto!="" && file_exists(__DIR__."/".$oldPhoto)){
                            unlink(__DIR__."/".$oldPhoto);
                        }

                    } else {
                        $error="Your profile was saved, but the photo could not be saved.";
                        $success="";
                    }
                }
            }

        } else {

            die(print_r(sqlsrv_errors(),true));

        }
    }
}


//gets the account and player profile information
$profileSQL="SELECT
                U.FIRST_NAME,
                U.MIDDLE_NAME,
                U.LAST_NAME,
                U.USERNAME,
                U.EMAIL,
                P.PHONE_NUMBER,
                P.LOCATION,
                P.SKILL_LEVEL,
                P.BIO,
                P.PROFILE_PHOTO
             FROM F_USERS U
             LEFT JOIN F_PLAYER_PROFILES P
             ON U.USER_ID=P.USER_ID
             WHERE U.USER_ID='$userID'";

$profileResult=sqlsrv_query($conn,$profileSQL);

if($profileResult==false){
    die(print_r(sqlsrv_errors(),true));
}

$profile=sqlsrv_fetch_array($profileResult,SQLSRV_FETCH_ASSOC);

sqlsrv_free_stmt($profileResult);

if(!$profile){
    die("User profile could not be found.");
}

//uses the saved information as the default form values
if(!isset($_POST['submit']) || $success!=""){

    $phoneNumber=$profile['PHONE_NUMBER'] ?? "";
    $location=$profile['LOCATION'] ?? "";
    $skillLevel=$profile['SKILL_LEVEL'] ?? "";
    $bio=$profile['BIO'] ?? "";
}

//if saving failed, the edit form stays open so the member can fix the answers
if(isset($_POST['submit']) && $error!=""){
    $showEdit=true;
}


//gets the friend requests received by the member (waiting for accept or decline)
$requestSQL="SELECT U.USER_ID, U.FIRST_NAME, U.LAST_NAME, U.USERNAME, PP.PROFILE_PHOTO
             FROM F_FRIENDSHIPS F
             INNER JOIN F_USERS U ON U.USER_ID=F.REQUESTER_ID
             LEFT JOIN F_PLAYER_PROFILES PP ON PP.USER_ID=U.USER_ID
             WHERE F.ADDRESSEE_ID='$userID' AND F.STATUS='PENDING'
             ORDER BY F.DATE_CREATED DESC";

$requestResult=sqlsrv_query($conn,$requestSQL);

if($requestResult==false){
    die(print_r(sqlsrv_errors(),true));
}

$friendRequests=[];

while($requestRow=sqlsrv_fetch_array($requestResult,SQLSRV_FETCH_ASSOC)){
    $friendRequests[]=$requestRow;
}

sqlsrv_free_stmt($requestResult);


//gets the member's friends (the other member of every ACCEPTED friendship)
$friendSQL="SELECT U.USER_ID, U.FIRST_NAME, U.LAST_NAME, U.USERNAME, PP.PROFILE_PHOTO
            FROM F_FRIENDSHIPS F
            INNER JOIN F_USERS U
                ON U.USER_ID=CASE WHEN F.REQUESTER_ID='$userID' THEN F.ADDRESSEE_ID ELSE F.REQUESTER_ID END
            LEFT JOIN F_PLAYER_PROFILES PP ON PP.USER_ID=U.USER_ID
            WHERE (F.REQUESTER_ID='$userID' OR F.ADDRESSEE_ID='$userID')
            AND F.STATUS='ACCEPTED'
            ORDER BY U.FIRST_NAME, U.LAST_NAME";

$friendListResult=sqlsrv_query($conn,$friendSQL);

if($friendListResult==false){
    die(print_r(sqlsrv_errors(),true));
}

$friends=[];

while($friendRow=sqlsrv_fetch_array($friendListResult,SQLSRV_FETCH_ASSOC)){
    $friends[]=$friendRow;
}

sqlsrv_free_stmt($friendListResult);
?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Profile | The Dink Club</title>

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

        <h1>My Profile</h1>

        <p class="subtitle">
            Manage your personal information and player details.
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


        <!--Account Information (the player information is part of it and is changed with the Edit button)-->
        <section class="profilesection">

            <div class="accountheader">

                <h2>Account Information</h2>

                <button type="button" id="editprofilebutton" class="editbutton">
                    <i class="bi bi-pencil"></i> Edit Profile
                </button>

            </div>


            <!--What the member sees normally-->
            <div id="profileview">

                <!--Profile photo (or initials if there is no photo yet)-->
                <div class="viewheader">

                    <?php echo avatarHtml($profile['PROFILE_PHOTO'] ?? "",$profile['FIRST_NAME'],$profile['LAST_NAME'],"friendavatar bigavatar"); ?>

                    <div>
                        <h2 class="viewname">
                            <?php echo htmlspecialchars($profile['FIRST_NAME']." ".$profile['LAST_NAME']); ?>
                        </h2>

                        <p class="viewusername">
                            @<?php echo htmlspecialchars($profile['USERNAME']); ?>
                        </p>
                    </div>

                </div>

                <div class="profiledetails">

                    <p>
                        <strong>Full Name:</strong>
                        <?php
                        echo htmlspecialchars(
                            $profile['FIRST_NAME']." ".
                            ($profile['MIDDLE_NAME'] ?? "")." ".
                            $profile['LAST_NAME']
                        );
                        ?>
                    </p>

                    <p>
                        <strong>Username:</strong>
                        <?php echo htmlspecialchars($profile['USERNAME']); ?>
                    </p>

                    <p>
                        <strong>Email:</strong>
                        <?php echo htmlspecialchars($profile['EMAIL']); ?>
                    </p>

                    <p>
                        <strong>Phone Number:</strong>
                        <?php echo htmlspecialchars(($profile['PHONE_NUMBER'] ?? "")!="" ? $profile['PHONE_NUMBER'] : "Not set yet"); ?>
                    </p>

                    <p>
                        <strong>Location:</strong>
                        <?php echo htmlspecialchars(($profile['LOCATION'] ?? "")!="" ? $profile['LOCATION'] : "Not set yet"); ?>
                    </p>

                    <p>
                        <strong>Skill Level:</strong>
                        <?php echo htmlspecialchars(($profile['SKILL_LEVEL'] ?? "")!="" ? $profile['SKILL_LEVEL'] : "Not set yet"); ?>
                    </p>

                    <p>
                        <strong>About Me:</strong>
                        <?php echo htmlspecialchars(($profile['BIO'] ?? "")!="" ? $profile['BIO'] : "Not set yet"); ?>
                    </p>

                </div>

                <p class="accountnote">
                    Your account information is displayed here.
                    To change your email or password, use the account settings feature when available.
                </p>

            </div>


            <!--Player Information (the form is now here, hidden until the member clicks Edit Profile)-->
            <form action="profile.php" method="POST" id="profileedit" enctype="multipart/form-data" style="display:none;">

                <!--Profile photo (optional)-->
                <div class="mb-3">
                    <label for="profile_photo" class="form-label">
                        Profile Photo
                    </label>

                    <input
                        type="file"
                        name="profile_photo"
                        id="profile_photo"
                        class="form-control"
                        accept="image/jpeg,image/png,image/webp"
                    >

                    <small class="photohint">JPG, PNG or WEBP, up to 2 MB.</small>

                    <?php if(!empty($profile['PROFILE_PHOTO'])){ ?>
                        <label class="removephoto">
                            <input type="checkbox" name="remove_photo" value="1">
                            Remove my current photo
                        </label>
                    <?php } ?>
                </div>


                <div class="mb-3">
                    <label for="phone_number" class="form-label">
                        Phone Number
                    </label>

                    <input
                        type="text"
                        name="phone_number"
                        id="phone_number"
                        class="form-control"
                        maxlength="20"
                        value="<?php echo htmlspecialchars($phoneNumber); ?>"
                        placeholder="Enter your phone number"
                    >
                </div>


                <div class="mb-3">
                    <label for="location" class="form-label">
                        Location
                    </label>

                    <input
                        type="text"
                        name="location"
                        id="location"
                        class="form-control"
                        maxlength="100"
                        value="<?php echo htmlspecialchars($location); ?>"
                        placeholder="Enter your location"
                    >
                </div>


                <div class="mb-3">
                    <label for="skill_level" class="form-label">
                        Skill Level
                    </label>

                    <select name="skill_level" id="skill_level" class="form-select" required>

                        <option value="">Select your skill level</option>

                        <option value="Beginner"
                            <?php if($skillLevel=="Beginner") echo "selected"; ?>>
                            Beginner
                        </option>

                        <option value="Intermediate"
                            <?php if($skillLevel=="Intermediate") echo "selected"; ?>>
                            Intermediate
                        </option>

                        <option value="Advanced"
                            <?php if($skillLevel=="Advanced") echo "selected"; ?>>
                            Advanced
                        </option>

                    </select>
                </div>


                <div class="mb-3">
                    <label for="bio" class="form-label">
                        About Me
                    </label>

                    <textarea
                        name="bio"
                        id="bio"
                        class="form-control"
                        rows="4"
                        maxlength="500"
                        placeholder="Tell other members a little about yourself..."
                    ><?php echo htmlspecialchars($bio); ?></textarea>
                </div>


                <div class="editactions">

                    <button type="submit" name="submit" class="savebutton">
                        Save Changes
                    </button>

                    <button type="button" id="cancelbutton" class="cancelbutton">
                        Cancel
                    </button>

                </div>

            </form>

        </section>


        <!--Friend Requests (only shown when someone sent a request)-->
        <?php if(count($friendRequests)>0){ ?>

            <section class="profilesection">

                <h2>Friend Requests (<?php echo count($friendRequests); ?>)</h2>

                <div class="friendlist">

                    <?php foreach($friendRequests as $request){ ?>

                        <div class="frienditem">

                            <?php echo avatarHtml($request['PROFILE_PHOTO'] ?? "",$request['FIRST_NAME'],$request['LAST_NAME'],"friendavatar"); ?>

                            <div class="friendinfo">
                                <a href="viewprofile.php?id=<?php echo (int)$request['USER_ID']; ?>">
                                    <?php echo htmlspecialchars($request['FIRST_NAME']." ".$request['LAST_NAME']); ?>
                                </a>
                                <span>@<?php echo htmlspecialchars($request['USERNAME']); ?></span>
                            </div>

                            <form action="profile.php" method="POST" class="friendactions">

                                <input type="hidden" name="other_id"
                                    value="<?php echo (int)$request['USER_ID']; ?>">

                                <button type="submit" name="friend_action" value="accept" class="friendbutton">
                                    Accept
                                </button>

                                <button type="submit" name="friend_action" value="decline" class="friendbutton friendbutton-outline">
                                    Decline
                                </button>

                            </form>

                        </div>

                    <?php } ?>

                </div>

            </section>

        <?php } ?>


        <!--My Friends-->
        <section class="profilesection">

            <h2>My Friends (<?php echo count($friends); ?>)</h2>

            <?php if(count($friends)>0){ ?>

                <div class="friendlist">

                    <?php foreach($friends as $friend){ ?>

                        <div class="frienditem">

                            <?php echo avatarHtml($friend['PROFILE_PHOTO'] ?? "",$friend['FIRST_NAME'],$friend['LAST_NAME'],"friendavatar"); ?>

                            <div class="friendinfo">
                                <a href="viewprofile.php?id=<?php echo (int)$friend['USER_ID']; ?>">
                                    <?php echo htmlspecialchars($friend['FIRST_NAME']." ".$friend['LAST_NAME']); ?>
                                </a>
                                <span>@<?php echo htmlspecialchars($friend['USERNAME']); ?></span>
                            </div>

                            <form action="profile.php" method="POST" class="friendactions"
                                  onsubmit="return confirm('Remove this member from your friends?');">

                                <input type="hidden" name="other_id"
                                    value="<?php echo (int)$friend['USER_ID']; ?>">

                                <button type="submit" name="friend_action" value="unfriend" class="friendbutton friendbutton-outline">
                                    Unfriend
                                </button>

                            </form>

                        </div>

                    <?php } ?>

                </div>

            <?php } else { ?>

                <p class="accountnote">
                    You have no friends yet. Visit the
                    <a href="community.php">Community</a>
                    page to meet other players and add them as friends!
                </p>

            <?php } ?>

        </section>


        <!--PLAY HISTORY AND RANKINGS (NEW)-->
        <section class="profilequicklinks">

            <a href="playhistory.php" class="quicklink">
                <i class="bi bi-clock-history"></i>
                <span>Play History</span>
                <small>Every game you have played</small>
            </a>

            <a href="rankings.php" class="quicklink">
                <i class="bi bi-trophy"></i>
                <span>Rankings</span>
                <small>See how you compare with other players</small>
            </a>

        </section>


        <!--MY BOOKINGS-->
        <section class="profilebookingcard">

            <div class="profilebookingicon">
                <i class="bi bi-calendar-check"></i>
            </div>

            <div class="profilebookingcontent">

                <h2>My Bookings</h2>

                <p>
                    View and manage your court reservations.
                    Check your upcoming schedules and booking details here.
                </p>

                <a href="mybookings.php">View My Bookings</a>

            </div>

        </section>


    </main>


    <!--Footer-->
    <footer>
        <p>The Dink Club | EST. 2026</p>
    </footer>

    <!--Bootstrap JavaScript-->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

    <!--JavaScript for the Edit Profile button-->
    <script>

        //gets the parts of the page that change
        const profileView = document.getElementById("profileview");
        const profileEdit = document.getElementById("profileedit");
        const editButton = document.getElementById("editprofilebutton");
        const cancelButton = document.getElementById("cancelbutton");

        //shows the edit form and hides the normal view
        function showEditForm(){
            profileView.style.display = "none";
            profileEdit.style.display = "block";
            editButton.style.display = "none";
        }

        //hides the edit form and shows the normal view again
        function hideEditForm(){
            profileEdit.reset();
            profileEdit.style.display = "none";
            profileView.style.display = "block";
            editButton.style.display = "inline-block";
        }

        editButton.addEventListener("click", showEditForm);
        cancelButton.addEventListener("click", hideEditForm);

        //keeps the form open if there was an error while saving
        <?php if($showEdit){ ?>
        showEditForm();
        <?php } ?>

    </script>

</body>
</html>