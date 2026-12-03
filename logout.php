
<?php
//starts the session
session_start();

//removes all session information
session_unset();

//destroys the session
session_destroy();

//redirects the user to the login page
header("Location: login.php");
exit();
?>
