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

$message="";

// Update user role
if (isset($_POST['update_role'])) {

    $userID=$_POST['user_id'];
    $role=$_POST['role'];

    // The venues ticked in the form (only used when the role is Venue Manager)
    // a venue manager can manage more than one venue, so this is a list (NEW)
    $venueIDs=(isset($_POST['venue_ids']) && is_array($_POST['venue_ids'])) ? $_POST['venue_ids'] : [];

    // keeps only real numbers and removes repeated values
    $venueIDs=array_values(array_unique(array_filter($venueIDs,function($value){
        return is_string($value) && ctype_digit($value);
    })));

    // An admin cannot change their own role (this prevents locking everyone out of the admin page)
    if (!ctype_digit($userID)) {
        $message="Invalid user selected.";
    }

    elseif ($userID == $_SESSION['USER_ID']) {
        $message="You cannot change your own role.";
    }

    // Check if the selected role is valid
    elseif (!in_array($role,['PLAYER','VENUE_MANAGER','ADMIN'])) {
        $message="Invalid role selected.";
    }

    // Venue Managers must have at least one assigned venue
    elseif ($role == 'VENUE_MANAGER' && count($venueIDs)==0) {
        $message="Please select at least one venue for this Venue Manager.";
    }

    else {

        $validVenues=true;

        // Checks that all the ticked venues really exist
        if ($role == 'VENUE_MANAGER') {

            $venueIDList=implode(',',array_map('intval',$venueIDs));

            $sqlCheckVenues="SELECT COUNT(*) AS TOTAL FROM F_VENUES WHERE VENUE_ID IN ($venueIDList)";
            $resultCheckVenues=sqlsrv_query($conn,$sqlCheckVenues);

            $checkRow=($resultCheckVenues!==false) ? sqlsrv_fetch_array($resultCheckVenues,SQLSRV_FETCH_ASSOC) : false;

            if (!$checkRow || (int)$checkRow['TOTAL'] != count($venueIDs)) {
                $validVenues=false;
            }
        }

        // Finds the venues that only this user manages (NEW)
        // a venue should never be left without a venue manager
        $sqlOnlyManager="
            SELECT V.VENUE_ID,V.VENUE_NAME
            FROM F_VENUE_MANAGERS VM
            INNER JOIN F_VENUES V ON VM.VENUE_ID=V.VENUE_ID
            WHERE VM.USER_ID='$userID'
            AND NOT EXISTS (
                SELECT 1 FROM F_VENUE_MANAGERS VM2
                WHERE VM2.VENUE_ID=VM.VENUE_ID AND VM2.USER_ID<>VM.USER_ID
            )
        ";

        $resultOnlyManager=sqlsrv_query($conn,$sqlOnlyManager);

        // venues that would be left without a manager after this change
        $leftWithoutManager=[];

        if ($resultOnlyManager!==false) {

            while ($soleVenue=sqlsrv_fetch_array($resultOnlyManager,SQLSRV_FETCH_ASSOC)) {

                // the venue stays managed only if the user stays a Venue Manager and the venue is still ticked
                $staysManaged=($role=='VENUE_MANAGER' && in_array((string)$soleVenue['VENUE_ID'],$venueIDs));

                if (!$staysManaged) {
                    $leftWithoutManager[]=$soleVenue['VENUE_NAME'];
                }
            }
        }

        if (!$validVenues) {
            $message="One of the selected venues does not exist.";
        }
        elseif (count($leftWithoutManager)>0) {
            $message="This change would leave ".implode(", ",$leftWithoutManager)
                    ." without a venue manager. Please assign another venue manager to it first.";
        }
        else {

            // Three changes are saved together (role, removing old links, adding new links)
            // if one of them fails, nothing is saved
            sqlsrv_begin_transaction($conn);

            $saved=true;

            // Update the user's role
            $resultUpdate=sqlsrv_query($conn,"UPDATE F_USERS SET ROLE='$role' WHERE USER_ID='$userID'");

            if ($resultUpdate === false) {
                $saved=false;
            }

            // Remove previous venue assignments
            if ($saved) {
                $resultDelete=sqlsrv_query($conn,"DELETE FROM F_VENUE_MANAGERS WHERE USER_ID='$userID'");

                if ($resultDelete === false) {
                    $saved=false;
                }
            }

            // Assign the ticked venues if the user is a Venue Manager
            if ($saved && $role == 'VENUE_MANAGER') {

                foreach ($venueIDs as $venueID) {

                    $resultAssign=sqlsrv_query(
                        $conn,
                        "INSERT INTO F_VENUE_MANAGERS (USER_ID,VENUE_ID) VALUES ('$userID','$venueID')"
                    );

                    if ($resultAssign === false) {
                        $saved=false;
                        break;
                    }
                }
            }

            if ($saved) {
                sqlsrv_commit($conn);

                if ($role == 'VENUE_MANAGER') {
                    $message="User role and venue assignment updated successfully!";
                }
                else {
                    $message="User role updated successfully!";
                }
            }
            else {
                sqlsrv_rollback($conn);
                $message="Unable to update this user. Nothing was changed.";
            }
        }
    }
}

// Get all users
$sqlUsers="
    SELECT USER_ID,FIRST_NAME,LAST_NAME,USERNAME,EMAIL,ROLE
    FROM F_USERS
    ORDER BY USER_ID DESC
";

$resultUsers=sqlsrv_query($conn,$sqlUsers);

// Get all venues for the assignment list
$sqlVenues="
    SELECT VENUE_ID,VENUE_NAME,VENUE_STATUS
    FROM F_VENUES
    ORDER BY VENUE_NAME
";

$resultVenues=sqlsrv_query($conn,$sqlVenues);

$venueList=[];

while ($venue=sqlsrv_fetch_array($resultVenues,SQLSRV_FETCH_ASSOC)) {
    $venueList[]=$venue;
}

// Get the venues already assigned to each venue manager (NEW)
// $assignedVenues[USER_ID] = list of venue IDs and names
$assignedVenues=[];

$sqlAssigned="
    SELECT VM.USER_ID,V.VENUE_ID,V.VENUE_NAME
    FROM F_VENUE_MANAGERS VM
    INNER JOIN F_VENUES V ON VM.VENUE_ID=V.VENUE_ID
    ORDER BY V.VENUE_NAME
";

$resultAssigned=sqlsrv_query($conn,$sqlAssigned);

if ($resultAssigned!==false) {

    while ($assignedRow=sqlsrv_fetch_array($resultAssigned,SQLSRV_FETCH_ASSOC)) {
        $assignedVenues[$assignedRow['USER_ID']][]=[
            "id"=>(string)$assignedRow['VENUE_ID'],
            "name"=>$assignedRow['VENUE_NAME']
        ];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users | The Dink Club</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="generalstyle.css">
    <link rel="stylesheet" href="adminusersstyle.css">
</head>

<body>

<nav class="navbar navbar-expand-lg admin-nav">
    <div class="container">
        <a class="navbar-brand" href="admin.php">THE DINK CLUB</a>

        <div class="navbar-nav ms-auto">
            <a class="nav-link" href="admin.php">Dashboard</a>
            <a class="nav-link active" href="adminusers.php">Users</a>
            <a class="nav-link" href="adminvenues.php">Venues</a>
            <a class="nav-link" href="logout.php">Log Out</a>
        </div>
    </div>
</nav>

<div class="container admin-container">

    <div class="admin-heading">
        <p class="small-label">ADMINISTRATION</p>
        <h1>Manage Users</h1>
        <p>View registered accounts and assign user roles.</p>
    </div>

    <?php if (!empty($message)) { ?>
        <div class="alert alert-info">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php } ?>

    <div class="table-responsive">
        <table class="table admin-table">
            <thead>
                <tr>
                    <th>User ID</th>
                    <th>Name</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Current Role</th>
                    <th>Assigned Venue(s)</th>
                    <th>Update Account</th>
                </tr>
            </thead>

            <tbody>

            <?php while ($user=sqlsrv_fetch_array($resultUsers,SQLSRV_FETCH_ASSOC)) { ?>

                <?php
                // venues assigned to this user (empty for players and admins)
                $userVenues=isset($assignedVenues[$user['USER_ID']]) ? $assignedVenues[$user['USER_ID']] : [];

                // IDs of those venues, used to tick the boxes below
                $userVenueIDs=array_column($userVenues,'id');
                ?>

                <tr>
                    <td><?php echo $user['USER_ID']; ?></td>

                    <td>
                        <?php
                        echo htmlspecialchars($user['FIRST_NAME']." ".$user['LAST_NAME']);
                        ?>
                    </td>

                    <td><?php echo htmlspecialchars($user['USERNAME']); ?></td>

                    <td><?php echo htmlspecialchars($user['EMAIL']); ?></td>

                    <td><?php echo htmlspecialchars($user['ROLE']); ?></td>

                    <!--Shows the venues of a venue manager (NEW)-->
                    <td>
                        <?php
                        if ($user['ROLE']=='VENUE_MANAGER') {

                            if (count($userVenues)>0) {
                                echo htmlspecialchars(implode(", ",array_column($userVenues,'name')));
                            } else {
                                echo "None assigned";
                            }

                        } else {
                            echo "-";
                        }
                        ?>
                    </td>

                    <td>
                        <form method="POST" class="role-form">

                            <input type="hidden" name="user_id"
                                value="<?php echo $user['USER_ID']; ?>">

                            <select name="role" class="form-select mb-2" required>
                                <option value="PLAYER"
                                    <?php if ($user['ROLE']=='PLAYER') echo 'selected'; ?>>
                                    Player
                                </option>

                                <option value="VENUE_MANAGER"
                                    <?php if ($user['ROLE']=='VENUE_MANAGER') echo 'selected'; ?>>
                                    Venue Manager
                                </option>

                                <option value="ADMIN"
                                    <?php if ($user['ROLE']=='ADMIN') echo 'selected'; ?>>
                                    Admin
                                </option>
                            </select>

                            <!--Venue list: only shown when the role is Venue Manager (NEW)
                                The venues the manager already has are ticked.
                                Several venues can be ticked because one manager can manage many venues-->
                            <div class="venue-picker">

                                <p class="venue-picker-title">Assigned venue(s)</p>

                                <?php foreach ($venueList as $venue) { ?>

                                    <label class="venue-check">
                                        <input type="checkbox" name="venue_ids[]"
                                            value="<?php echo $venue['VENUE_ID']; ?>"
                                            <?php if (in_array((string)$venue['VENUE_ID'],$userVenueIDs)) echo 'checked'; ?>>

                                        <?php echo htmlspecialchars($venue['VENUE_NAME']); ?>

                                        <?php if ($venue['VENUE_STATUS']=='PENDING') { ?>
                                            <span class="venue-tag">pending</span>
                                        <?php } elseif ($venue['VENUE_STATUS']=='INACTIVE') { ?>
                                            <span class="venue-tag">inactive</span>
                                        <?php } ?>
                                    </label>

                                <?php } ?>

                            </div>

                            <button type="submit" name="update_role"
                                class="btn admin-button btn-sm">
                                Save Changes
                            </button>

                        </form>
                    </td>
                </tr>

            <?php } ?>

            </tbody>
        </table>
    </div>

</div>


<!--JavaScript: shows the venue list only when the role is Venue Manager (NEW)-->
<script>

    //goes through every user's form
    document.querySelectorAll(".role-form").forEach(function(form){

        const roleSelect = form.querySelector("select[name='role']");
        const venuePicker = form.querySelector(".venue-picker");

        //shows the venue list for Venue Manager, hides it for Player and Admin
        function toggleVenuePicker(){
            venuePicker.style.display = (roleSelect.value === "VENUE_MANAGER") ? "block" : "none";
        }

        roleSelect.addEventListener("change", toggleVenuePicker);

        //sets the correct display when the page first loads
        toggleVenuePicker();
    });

</script>

</body>
</html>