<?php
//okay na
//session_start() is a builtin PHP function
//starts the session to remember the logged-in user
session_start();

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

//to get the value inside the form $_POST[]
//the "if" is needed so the login will only be checked after clicking the button
if(isset($_POST['submit'])){

    $email=$_POST['email'];
    $password=$_POST['password'];

    //searches for the email in the F_USERS table
    $sql="SELECT USER_ID, EMAIL, PASSWORD, ROLE
            FROM F_USERS
            WHERE EMAIL='$email'";

    $result=sqlsrv_query($conn,$sql);

    //checks whether SQL Server successfully executed the query
    if($result==false){
        die(print_r(sqlsrv_errors(),true));
    }

    //checks if the email exists in the database
    $user=sqlsrv_fetch_array($result,SQLSRV_FETCH_ASSOC);

    sqlsrv_free_stmt($result);
    //built-in PHP function that frees the resources associated with a statement.
    //frees up memory and resources used by the statement after executing the query

    if($user){

        //password_verify() is a builtin PHP function
        //checks if the entered password matches the hashed password
        if(password_verify($password,$user['PASSWORD'])){

            //generates a new session ID after successful login
            session_regenerate_id(true);

            //stores the user's information in the session
            $_SESSION['USER_ID']=$user['USER_ID'];
            $_SESSION['EMAIL']=$user['EMAIL'];
            $_SESSION['ROLE']=$user['ROLE'];

            //redirects the user depending on their role
            if ($_SESSION['ROLE'] == 'ADMIN') {
                header("Location: admin.php");
            }
            elseif ($_SESSION['ROLE'] == 'VENUE_MANAGER') {
                header("Location: manager.php");
            }
            else {
                header("Location: dashboard.php");
            }

            exit();

        } else {
            $error="Incorrect email or password.";
        }

    } else {
        $error="Incorrect email or password.";
    }
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | The Dink Club</title>

    <!-- BOOTSTRAP CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- GOOGLE FONTS -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!-- CUSTOM CSS -->
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="loginstyle.css">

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
            <a href="login.php" class="nav-button active">Login</a>
            <a href="register.php">Create Account</a>
            <a href="registervenue.php">Register Your Venue</a>
        </nav>
    </header>


    <!-- ================= LOGIN SECTION ================= -->

    <main class="authenticationlogincontainer">

        <div class="login">

            <p class="loginlabel">WELCOME BACK</p>

            <h1>Log In to Your Account</h1>

            <p class="subtitle">
                Continue your journey with The Dink Club.
            </p>


            <!-- shows a message after a venue manager registers (from registervenue.php) -->
            <?php
            if(isset($_GET['registered']) && $_GET['registered']=="venue"){
                echo "<p class='loginsuccess'>Your venue has been submitted! Log in to set up your courts. Players will see your venue once the Admin approves it.</p>";
            }
            ?>

            <form action="login.php" method="POST">

                <!-- EMAIL -->
                <div class="loginform">

                    <label for="email">Email Address</label>

                    <input type="email"
                           id="email"
                           name="email"
                           placeholder="Enter your email"
                           required>

                </div>


                <!-- PASSWORD -->
                <div class="loginform">

                    <label for="password">Password</label>

                    <input type="password"
                           id="password"
                           name="password"
                           placeholder="Enter your password"
                           required>

                </div>


                <!-- REMEMBER ME AND FORGOT PASSWORD -->
                <div class="loginoptions">

                    <label class="remember">

                        <input type="checkbox" name="remember">

                        Remember me

                    </label>

                    <!-- not functional yet -->
                    <a href="#">Forgot Password?</a>

                </div>


                <!-- LOGIN ERROR MESSAGE -->
                <?php
                //displays the error message if the login details are incorrect
                if(isset($error)){
                    echo "<p class='loginerror'>".htmlspecialchars($error)."</p>";
                }
                ?>


                <!-- LOGIN BUTTON -->
                <button type="submit" name="submit" class="submitbutton">
                    Log In
                </button>

            </form>


            <!-- DIVIDER -->
            <div class="divider">
                <p>or</p>
            </div>


            <!-- REGISTER LINK -->
            <p class="registrationlink">
                Don't have an account?
                <a href="register.php">Create an Account</a>
            </p>

        </div>

    </main>


    <!-- ================= FOOTER ================= -->

    <footer class="login-footer">

        <p>THE DINK CLUB | EST. 2026</p>

        <p>A community on and off the court.</p>

    </footer>


    <!-- BOOTSTRAP JAVASCRIPT -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
