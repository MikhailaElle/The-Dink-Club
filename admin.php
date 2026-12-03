
<?php
session_start();

// Only ADMIN accounts can access this page
if (!isset($_SESSION['USER_ID']) || $_SESSION['ROLE'] != 'ADMIN') {
    header("Location: login.php");
    exit();
}

// Database connection
$serverName="LAPTOP-CO3KIA2N\SQLEXPRESS";
$connectionOptions=[
    "Database"=>"DLSU",
    "Uid"=>"",
    "PWD"=>""
];

$conn=sqlsrv_connect($serverName,$connectionOptions);

if ($conn === false) {
    die(print_r(sqlsrv_errors(), true));
}

// Count registered players
$sqlPlayers="SELECT COUNT(*) AS TOTAL FROM F_USERS WHERE ROLE='PLAYER'";
$resultPlayers=sqlsrv_query($conn,$sqlPlayers);
$players=sqlsrv_fetch_array($resultPlayers,SQLSRV_FETCH_ASSOC)['TOTAL'];

// Count venue managers
$sqlManagers="SELECT COUNT(*) AS TOTAL FROM F_USERS WHERE ROLE='VENUE_MANAGER'";
$resultManagers=sqlsrv_query($conn,$sqlManagers);
$managers=sqlsrv_fetch_array($resultManagers,SQLSRV_FETCH_ASSOC)['TOTAL'];

// Count venues
$sqlVenues="SELECT COUNT(*) AS TOTAL FROM F_VENUES";
$resultVenues=sqlsrv_query($conn,$sqlVenues);
$venues=sqlsrv_fetch_array($resultVenues,SQLSRV_FETCH_ASSOC)['TOTAL'];

// Count courts
$sqlCourts="SELECT COUNT(*) AS TOTAL FROM F_COURTS";
$resultCourts=sqlsrv_query($conn,$sqlCourts);
$courts=sqlsrv_fetch_array($resultCourts,SQLSRV_FETCH_ASSOC)['TOTAL'];

// Count bookings
$sqlBookings="SELECT COUNT(*) AS TOTAL FROM F_COURT_BOOKINGS";
$resultBookings=sqlsrv_query($conn,$sqlBookings);
$bookings=sqlsrv_fetch_array($resultBookings,SQLSRV_FETCH_ASSOC)['TOTAL'];

// Count venues waiting for approval (registered by venue managers) (NEW)
$sqlPending="SELECT COUNT(*) AS TOTAL FROM F_VENUES WHERE IS_ACTIVE=0";
$resultPending=sqlsrv_query($conn,$sqlPending);
$pendingVenues=sqlsrv_fetch_array($resultPending,SQLSRV_FETCH_ASSOC)['TOTAL'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | The Dink Club</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="adminstyle.css">
</head>

<body>

<nav class="navbar navbar-expand-lg admin-nav">
    <div class="container">
        <a class="navbar-brand" href="admin.php">THE DINK CLUB</a>

        <div class="navbar-nav ms-auto">
            <a class="nav-link active" href="admin.php">Dashboard</a>
            <a class="nav-link" href="adminusers.php">Users</a>
            <a class="nav-link" href="adminvenues.php">Venues</a>
            <a class="nav-link" href="logout.php">Log Out</a>
        </div>
    </div>
</nav>

<div class="container admin-container">

    <div class="admin-heading">
        <p class="small-label">ADMINISTRATION</p>
        <h1>Welcome, Admin!</h1>
        <p>Manage The Dink Club's members, venues, and courts.</p>
    </div>

    <div class="row g-4">

        <div class="col-md-4">
            <div class="admin-card">
                <p>Total Players</p>
                <h2><?php echo $players; ?></h2>
            </div>
        </div>

        <div class="col-md-4">
            <div class="admin-card">
                <p>Venue Managers</p>
                <h2><?php echo $managers; ?></h2>
            </div>
        </div>

        <div class="col-md-4">
            <div class="admin-card">
                <p>Total Venues</p>
                <h2><?php echo $venues; ?></h2>
            </div>
        </div>

        <div class="col-md-4">
            <div class="admin-card">
                <p>Total Courts</p>
                <h2><?php echo $courts; ?></h2>
            </div>
        </div>

        <div class="col-md-4">
            <div class="admin-card">
                <p>Total Bookings</p>
                <h2><?php echo $bookings; ?></h2>
            </div>
        </div>

        <!--Venues waiting for the admin's approval (NEW)-->
        <div class="col-md-4">
            <div class="admin-card">
                <p>Venues Waiting for Approval</p>
                <h2><?php echo $pendingVenues; ?></h2>
            </div>
        </div>

    </div>

    <div class="admin-actions">
        <h3>Quick Actions</h3>

        <a href="adminusers.php" class="btn admin-button">Manage Users</a>
        <a href="adminvenues.php" class="btn admin-button">Manage Venues</a>
    </div>

</div>

</body>
</html>
