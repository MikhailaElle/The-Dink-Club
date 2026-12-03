<?php
//registervenue.php  (NEW FILE)
//registration page for VENUE MANAGERS
//1. creates the account with the role VENUE_MANAGER (the normal register.php only creates PLAYER accounts)
//2. creates the venue with IS_ACTIVE=0, which means "waiting for the admin's approval"
//3. links the account to the venue in F_VENUE_MANAGERS
//after the admin approves the venue (admin page > Venues > Approve), players can see and book it
//the manager logs in using the same login.php, which sends them to manager.php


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

//variables to store the previous answers
$firstname="";
$middlename="";
$lastname="";
$username="";
$email="";
$venuename="";
$city="";
$description="";
$website="";

//array to store all registration errors
$errors=[];

//the registration will only be processed after clicking the button
if(isset($_POST['submit'])){

    $firstname=trim($_POST['first_name']);
    $middlename=trim($_POST['middle_name']);
    $lastname=trim($_POST['last_name']);
    $username=trim($_POST['username']);
    $email=trim($_POST['email']);
    $password=$_POST['password'];
    $confirmpassword=$_POST['confirmpassword'];
    $venuename=trim($_POST['venue_name']);
    $city=trim($_POST['city']);
    $description=trim($_POST['description']);
    $website=trim($_POST['website']);

    //checks if the user agreed to the Terms and Conditions
    if(!isset($_POST['terms'])){
        $errors[]="Please agree to the Terms and Conditions.";
    }

    //checks if the passwords match
    if($password!==$confirmpassword){
        $errors[]="Passwords do not match.";
    }

    //checks the length of the venue information
    if(strlen($venuename)>150 || strlen($city)>100 || strlen($description)>500){
        $errors[]="One or more venue fields are too long.";
    }

    //checks if the website is a real http/https link (the website is optional)
    if($website!=""){

        $websiteScheme=parse_url($website,PHP_URL_SCHEME);

        if(filter_var($website,FILTER_VALIDATE_URL)===false || !in_array($websiteScheme,['http','https'])){
            $errors[]="Please enter a valid website link that starts with http:// or https://";
        }
    }

    //checks if the email or username already exists
    $checkSQL="SELECT EMAIL, USERNAME FROM F_USERS WHERE EMAIL='$email' OR USERNAME='$username'";
    $checkresult=sqlsrv_query($conn,$checkSQL);

    if($checkresult==false){
        die(print_r(sqlsrv_errors(),true));
    }

    while($row=sqlsrv_fetch_array($checkresult,SQLSRV_FETCH_ASSOC)){

        if(strtolower($row['EMAIL'])==strtolower($email)){
            $errors[]="Email already exists.";
        }

        if(strtolower($row['USERNAME'])==strtolower($username)){
            $errors[]="Username already exists.";
        }
    }

    //checks if a venue with the same name already exists
    $venueCheckSQL="SELECT VENUE_ID FROM F_VENUES WHERE VENUE_NAME='$venuename'";
    $venueCheckResult=sqlsrv_query($conn,$venueCheckSQL);

    if($venueCheckResult==false){
        die(print_r(sqlsrv_errors(),true));
    }

    if(sqlsrv_fetch_array($venueCheckResult,SQLSRV_FETCH_ASSOC)){
        $errors[]="A venue with this name is already registered.";
    }

    //only INSERT if there are no errors
    if(empty($errors)){

        //encrypts the password before saving it
        $hashedPassword=password_hash($password,PASSWORD_DEFAULT);

        //starts a transaction because 3 tables are updated
        //if one of them fails, nothing is saved
        sqlsrv_begin_transaction($conn);

        //1. saves the account with the VENUE_MANAGER role
        //OUTPUT INSERTED.USER_ID gives back the ID of the new account
        $userSQL="INSERT INTO F_USERS (FIRST_NAME, MIDDLE_NAME, LAST_NAME, USERNAME, EMAIL, PASSWORD, ROLE, DATE_CREATED)
                  OUTPUT INSERTED.USER_ID
                  VALUES ('$firstname', ".($middlename=="" ? "NULL" : "'$middlename'").", '$lastname', '$username', '$email', '$hashedPassword', 'VENUE_MANAGER', GETDATE())";

        $userResult=sqlsrv_query($conn,$userSQL);

        $newUser=($userResult!==false) ? sqlsrv_fetch_array($userResult,SQLSRV_FETCH_ASSOC) : false;

        //2. saves the venue as INACTIVE (IS_ACTIVE=0) until the admin approves it
        $newVenue=false;

        if($newUser){

            $venueSQL="INSERT INTO F_VENUES (VENUE_NAME, CITY, DESCRIPTION, WEBSITE_URL, IS_ACTIVE)
                       OUTPUT INSERTED.VENUE_ID
                       VALUES ('$venuename', '$city', ".($description=="" ? "NULL" : "'$description'").", ".($website=="" ? "NULL" : "'$website'").", 0)";

            $venueResult=sqlsrv_query($conn,$venueSQL);

            $newVenue=($venueResult!==false) ? sqlsrv_fetch_array($venueResult,SQLSRV_FETCH_ASSOC) : false;
        }

        //3. links the new account to the new venue
        $linked=false;

        if($newUser && $newVenue){

            $linkSQL="INSERT INTO F_VENUE_MANAGERS (USER_ID, VENUE_ID) VALUES ('{$newUser['USER_ID']}', '{$newVenue['VENUE_ID']}')";
            $linked=sqlsrv_query($conn,$linkSQL);
        }

        if($linked){

            //saves everything permanently and goes to the login page
            sqlsrv_commit($conn);
            header("Location: login.php?registered=venue");
            exit();

        } else {

            //undoes everything if something failed
            sqlsrv_rollback($conn);
            $errors[]="Registration failed. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Register Your Venue | The Dink Club</title>

    <!-- BOOTSTRAP CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- GOOGLE FONTS -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!-- CUSTOM CSS -->
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="registerstyle.css">
    <link rel="stylesheet" href="registervenuestyle.css">

</head>

<body>

    <!-- ================= HEADER ================= -->

    <header>

        <div class="logo">
            <h1>THE DINK CLUB</h1>
            <p>WOMEN'S PICKLEBALL SOCIETY</p>
        </div>

        <nav>
            <a href="home.html">Home</a>
            <a href="about.html">About</a>
            <a href="publicvenues.php">Venues</a>
            <a href="login.php" class="nav-button">Login</a>
            <a href="register.php">Create Account</a>
            <a href="registervenue.php" class="active">Register Your Venue</a>
        </nav>

    </header>


    <!-- ================= VENUE REGISTRATION FORM ================= -->

    <main class="authenticationregistercontainer">

        <div class="registration venueregistration">

            <h2>Register Your Venue</h2>

            <p class="subtitle">Become a partner venue of The Dink Club.</p>

            <p class="venuenotice">
                After you register, the Admin will review your venue.
                You can log in and set up your courts right away, but players will only
                see your venue after it is approved.
            </p>

            <form action="registervenue.php" method="POST">

                <!--VENUE MANAGER ACCOUNT-->
                <h3 class="formsectiontitle">Your Account</h3>

                <div class="registrationform">
                    <label for="first_name">First Name</label>
                    <input type="text" id="first_name" name="first_name" placeholder="Enter your first name"
                    value="<?php echo htmlspecialchars($firstname, ENT_QUOTES); ?>" required>
                </div>

                <div class="registrationform">
                    <label for="middle_name">Middle Name (Optional)</label>
                    <input type="text" id="middle_name" name="middle_name" placeholder="Enter your middle name"
                    value="<?php echo htmlspecialchars($middlename, ENT_QUOTES); ?>">
                </div>

                <div class="registrationform">
                    <label for="last_name">Last Name</label>
                    <input type="text" id="last_name" name="last_name" placeholder="Enter your last name"
                    value="<?php echo htmlspecialchars($lastname, ENT_QUOTES); ?>" required>
                </div>

                <div class="registrationform">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" placeholder="Choose a username"
                    value="<?php echo htmlspecialchars($username, ENT_QUOTES); ?>" required>
                </div>

                <div class="registrationform">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" placeholder="Enter your email"
                    value="<?php echo htmlspecialchars($email, ENT_QUOTES); ?>" required>
                </div>

                <div class="registrationform">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Create a password" required>
                </div>

                <div class="registrationform">
                    <label for="confirmpassword">Confirm Password</label>
                    <input type="password" id="confirmpassword" name="confirmpassword" placeholder="Re-enter your password" required>
                </div>


                <!--VENUE INFORMATION-->
                <h3 class="formsectiontitle">Your Venue</h3>

                <div class="registrationform">
                    <label for="venue_name">Venue Name</label>
                    <input type="text" id="venue_name" name="venue_name" maxlength="150" placeholder="Enter the name of your venue"
                    value="<?php echo htmlspecialchars($venuename, ENT_QUOTES); ?>" required>
                </div>

                <div class="registrationform">
                    <label for="city">City</label>
                    <input type="text" id="city" name="city" maxlength="100" placeholder="Example: Imus, Cavite"
                    value="<?php echo htmlspecialchars($city, ENT_QUOTES); ?>" required>
                </div>

                <div class="registrationform">
                    <label for="description">Description (Optional)</label>
                    <textarea id="description" name="description" rows="3" maxlength="500"
                    placeholder="Tell players about your venue (indoor/outdoor, facilities, etc.)"><?php echo htmlspecialchars($description); ?></textarea>
                </div>

                <div class="registrationform">
                    <label for="website">Website or Facebook Page (Optional)</label>
                    <input type="url" id="website" name="website" placeholder="https://"
                    value="<?php echo htmlspecialchars($website, ENT_QUOTES); ?>">
                </div>

                <div class="terms">
                    <input type="checkbox" id="terms" name="terms"
                    <?php if(isset($_POST['terms'])) echo "checked"; ?>>

                    <label for="terms">I agree to the Terms and Conditions and Privacy Policy</label>
                </div>

                <?php
                //displays all the error messages if there are registration errors
                if(!empty($errors)){
                    foreach($errors as $error){
                        echo "<p class='registrationerror'>".htmlspecialchars($error)."</p>";
                    }
                }
                ?>

                <button type="submit" name="submit" class="submitbutton">
                    Register Venue
                </button>

            </form>

            <div class="divider">
                <p>or</p>
            </div>

            <p class="registrationlink">
                Already have an account?
                <a href="login.php">Log In</a>
            </p>

        </div>

    </main>


    <!-- ================= FOOTER ================= -->

    <footer>
        <p>The Dink Club | EST. 2026</p>
    </footer>


    <!-- BOOTSTRAP JAVASCRIPT -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>