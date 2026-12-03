
<?php
//okay na
//combined register PHP and html to display the error message
//When they were separate
//register.html contained your form.
//register.php processed the submitted information.
//if separate, it cannot access the $error variable from register.php to display the error message in register.html.



//variables for the database details
$serverName="LAPTOP-CO3KIA2N\SQLEXPRESS";
$connectionOptions=[
    "Database"=>"DLSU",
    "Uid"=>"",
    "PWD"=>""
];

//connection to the database
$conn=sqlsrv_connect($serverName,$connectionOptions);

//if failed to connect, it will close
//check if database connection is successful
if($conn==false){
    die(print_r(sqlsrv_errors(),true));
}

//variables to store the user's previous answers
$firstname="";
$middlename="";
$lastname="";
$username="";
$email="";

//array to store all registration errors
$errors=[];

//to get the value inside the form $_POST[]
//the "if" is needed para ma INSERT() lang siya once the button is clicked. It is to avoid errors.
if(isset($_POST['submit'])){

    $firstname=$_POST['first_name'];
    $middlename=$_POST['middle_name'];
    $lastname=$_POST['last_name'];
    $username=$_POST['username'];
    $email=$_POST['email'];
    $password=$_POST['password'];
    $confirmpassword=$_POST['confirmpassword'];

    //checks if the user agreed to the Terms and Conditions
    if(!isset($_POST['terms'])){
        $errors[]="Please agree to the Terms and Conditions.";
    }

    //checks if the passwords match
    if($password!==$confirmpassword){
        $errors[]="Passwords do not match.";
    }

    //checks if the email or username already exists
    $checkSQL="SELECT EMAIL, USERNAME FROM F_USERS WHERE EMAIL='$email' OR USERNAME='$username'";

    $checkresult=sqlsrv_query($conn,$checkSQL);

    //checks whether SQL Server successfully executed your query. If it failed, it displays the SQL Server error and stops the script
    if($checkresult==false){
        die(print_r(sqlsrv_errors(),true));
    }

    //checks whether the email or username already exists
    while($row=sqlsrv_fetch_array($checkresult,SQLSRV_FETCH_ASSOC)){

        if(strtolower($row['EMAIL'])==strtolower($email)){
            $errors[]="Email already exists.";
        }

        if(strtolower($row['USERNAME'])==strtolower($username)){
            $errors[]="Username already exists.";
        }
    }

    //only INSERT if there are no errors
    if(empty($errors)){

        // Encrypt the password before saving it
        $hashedPassword=password_hash($password,PASSWORD_DEFAULT);

        // Automatically assign PLAYER as the role
        $role="PLAYER";

        // Save the account information
        $middleValue=$middlename=="" ? "NULL" : "'$middlename'";
        $sql="INSERT INTO F_USERS (FIRST_NAME, MIDDLE_NAME, LAST_NAME, USERNAME, EMAIL, PASSWORD, ROLE, DATE_CREATED)
        VALUES ('$firstname', $middleValue, '$lastname', '$username', '$email', '$hashedPassword', '$role', GETDATE())";

        $result=sqlsrv_query($conn,$sql);

        //if okay, proceed to login page, else show error
        if($result){
            header("Location: login.php");
            exit();
        } else {
            echo "Registration Failed";
            die(print_r(sqlsrv_errors(),true));
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create an Account | The Dink Club</title>

    <!-- BOOTSTRAP CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- GOOGLE FONTS -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!-- CUSTOM CSS -->
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="registerstyle.css">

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
            <a href="register.php" class="active">Create Account</a>
            <a href="registervenue.php">Register Your Venue</a>
        </nav>

    </header>


    <!-- ================= REGISTER FORM ================= -->

    <main class="authenticationregistercontainer">

        <div class="registration">

            <h2>Create Your Account</h2>

            <p class="subtitle">Join The Dink Club community.</p>

            <form action="register.php" method="POST">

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
                    Create Account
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
