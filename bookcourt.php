<?php
//session_start() is a built-in PHP function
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

//check if database connection is successful
if($conn==false){
    die(print_r(sqlsrv_errors(),true));
}

//loads the shared helper functions (functions.php)
require_once "functions.php";

//moves finished bookings to the history so their time slots are open again
updatePastRecords($conn);

//opening and closing hour of the courts (used for the time slots shown below)
$openHour=6;
$closeHour=22;

//variables for the messages
$error="";
$success="";

//stores the selected values so they remain in the form if there is an error
$selectedVenue="";
$selectedCourt="";
$bookingDate="";
$startTime="";
$endTime="";

//to get the available venues from the database
$venueSQL="SELECT VENUE_ID, VENUE_NAME
           FROM F_VENUES
           WHERE IS_ACTIVE=1
           ORDER BY VENUE_NAME";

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

//frees the resources associated with the statement
sqlsrv_free_stmt($venueResult);


//to get the available courts from the database
$courtSQL="SELECT COURT_ID, VENUE_ID, COURT_NAME, HOURLY_RATE
           FROM F_COURTS
           WHERE IS_ACTIVE=1
           ORDER BY VENUE_ID, COURT_NAME";

$courtResult=sqlsrv_query($conn,$courtSQL);

//checks whether SQL Server successfully executed the query
if($courtResult==false){
    die(print_r(sqlsrv_errors(),true));
}

//stores the court records in an array
$courts=[];

while($court=sqlsrv_fetch_array($courtResult,SQLSRV_FETCH_ASSOC)){
    $courts[]=$court;
}

//frees the resources associated with the statement
sqlsrv_free_stmt($courtResult);


//fills in the date and venue chosen from the Venues page (privatevenues.php)
//this only happens when the form has not been submitted yet
if(!isset($_POST['submit'])){

    //date chosen in the Venues page
    if(isset($_GET['booking_date']) && isValidDate($_GET['booking_date']) && $_GET['booking_date']>=date('Y-m-d')){
        $bookingDate=$_GET['booking_date'];
    }

    //venue chosen in the Venues page (by ID)
    if(isset($_GET['venue_id']) && ctype_digit($_GET['venue_id'])){
        $selectedVenue=$_GET['venue_id'];
    }

    //venue chosen in the Venues page (by name)
    if(isset($_GET['venue'])){
        foreach($venues as $venue){
            if($venue['VENUE_NAME']===$_GET['venue']){
                $selectedVenue=$venue['VENUE_ID'];
            }
        }
    }
}


//the booking will only be processed after clicking the button
if(isset($_POST['submit'])){

    //gets the values entered in the form
    $selectedVenue=$_POST['venue_id'];
    $selectedCourt=$_POST['court_id'];
    $bookingDate=$_POST['booking_date'];
    $startTime=$_POST['start_time'];
    $endTime=$_POST['end_time'];

    //checks if all fields have been provided
    if(
        $selectedVenue=="" ||
        $selectedCourt=="" ||
        $bookingDate=="" ||
        $startTime=="" ||
        $endTime==""
    ){
        $error="Please complete all the required fields.";
    }

    //checks if the selected IDs are valid numbers
    else if(
        !ctype_digit($selectedVenue) ||
        !ctype_digit($selectedCourt)
    ){
        $error="Invalid venue or court selection.";
    }

    //checks if the booking date is valid and not in the past
    else if(
        !preg_match('/^\d{4}-\d{2}-\d{2}$/',$bookingDate) ||
        strtotime($bookingDate)===false ||
        date('Y-m-d',strtotime($bookingDate))!==$bookingDate ||
        $bookingDate < date('Y-m-d')
    ){
        $error="Please select a valid date that is not in the past.";
    }

    //checks if the end time is later than the start time
    else if(strtotime($endTime)<=strtotime($startTime)){
        $error="The end time must be later than the start time.";
    }

    //checks that the times are on the hour (bookings are hourly, example 09:00 to 10:00)
    else if(substr($startTime,3,2)!="00" || substr($endTime,3,2)!="00"){
        $error="Bookings are hourly. Please choose your time using the hourly slots.";
    }

    //checks if the start time already passed (for bookings made for today)
    else if(isInThePast($bookingDate,$startTime)){
        $error="The selected start time has already passed.";
    }

    else {

        //checks if the selected court belongs to the selected venue
        $checkCourtSQL="SELECT COURT_ID
                        FROM F_COURTS
                        WHERE COURT_ID='$selectedCourt' AND VENUE_ID='$selectedVenue' AND IS_ACTIVE=1";

        $checkCourtResult=sqlsrv_query($conn,$checkCourtSQL);

        //checks whether SQL Server successfully executed the query
        if($checkCourtResult==false){
            die(print_r(sqlsrv_errors(),true));
        }

        $validCourt=sqlsrv_fetch_array(
            $checkCourtResult,
            SQLSRV_FETCH_ASSOC
        );

        sqlsrv_free_stmt($checkCourtResult);

        if(!$validCourt){

            $error="The selected court does not belong to the selected venue.";

        } else {

            //starts a transaction so two players cannot book the same time at the same moment
            sqlsrv_begin_transaction($conn);

            //checks if the selected court already has an overlapping booking
            //WITH (UPDLOCK, HOLDLOCK) locks the rows being checked until the booking is saved
            $checkBookingSQL="SELECT BOOKING_ID
                              FROM F_COURT_BOOKINGS WITH (UPDLOCK, HOLDLOCK)
                              WHERE COURT_ID='$selectedCourt'
                              AND BOOKING_DATE='$bookingDate'
                              AND BOOKING_STATUS IN ('PENDING','CONFIRMED')
                              AND START_TIME < '$endTime'
                              AND END_TIME > '$startTime'";

            $checkBookingResult=sqlsrv_query($conn,$checkBookingSQL);

            //checks whether SQL Server successfully executed the query
            if($checkBookingResult==false){
                die(print_r(sqlsrv_errors(),true));
            }

            $existingBooking=sqlsrv_fetch_array(
                $checkBookingResult,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($checkBookingResult);

            if($existingBooking){

                //cancels the transaction because the time is already taken
                sqlsrv_rollback($conn);

                $error="This court already has a pending or confirmed booking during your selected time.";

            //checks if the court is being used for an open-play session during that time
            } else if(courtHasSessionConflict($conn,$selectedCourt,$bookingDate,$startTime,$endTime)){

                sqlsrv_rollback($conn);

                $error="This court is reserved for an open-play session during your selected time.";

            } else {

                //gets the ID of the currently logged-in member
                $userID=$_SESSION['USER_ID'];

                //inserts the booking request into the database
                $insertSQL="INSERT INTO F_COURT_BOOKINGS
                            (USER_ID, COURT_ID, BOOKING_DATE,
                             START_TIME, END_TIME, BOOKING_STATUS, DATE_CREATED)
                            VALUES ('$userID', '$selectedCourt', '$bookingDate', '$startTime', '$endTime', 'PENDING', GETDATE())";

                $insertResult=sqlsrv_query($conn,$insertSQL);

                //checks whether SQL Server successfully inserted the booking
                if($insertResult){

                    //saves the booking permanently
                    sqlsrv_commit($conn);

                    $success="Your court reservation request has been submitted! It is now pending confirmation.";

                    //clears the form values after successful submission
                    $selectedVenue="";
                    $selectedCourt="";
                    $bookingDate="";
                    $startTime="";
                    $endTime="";

                    sqlsrv_free_stmt($insertResult);

                } else {

                    sqlsrv_rollback($conn);

                    die(print_r(sqlsrv_errors(),true));

                }
            }
        }
    }
}


//gets the times that are already taken (pending/confirmed bookings and open-play sessions)
//this is used to show the OPEN or BOOKED time slots on the form
//only the court, date and time are taken, so no player names are shown
$busySlots=[];

$busySQL="SELECT COURT_ID, BOOKING_DATE AS THE_DATE, START_TIME, END_TIME, 'Booked' AS KIND
          FROM F_COURT_BOOKINGS
          WHERE BOOKING_STATUS IN ('PENDING','CONFIRMED')
          AND BOOKING_DATE >= CAST(GETDATE() AS DATE)
          UNION ALL
          SELECT COURT_ID, SESSION_DATE, START_TIME, END_TIME, 'Open Play'
          FROM F_OPEN_PLAY_SESSIONS
          WHERE SESSION_STATUS IN ('OPEN','FULL')
          AND COURT_ID IS NOT NULL
          AND SESSION_DATE >= CAST(GETDATE() AS DATE)";

$busyResult=sqlsrv_query($conn,$busySQL);

if($busyResult==false){
    die(print_r(sqlsrv_errors(),true));
}

while($busy=sqlsrv_fetch_array($busyResult,SQLSRV_FETCH_ASSOC)){
    $busySlots[]=[
        "court"=>(string)$busy['COURT_ID'],
        "date"=>$busy['THE_DATE']->format('Y-m-d'),
        "start"=>$busy['START_TIME']->format('H:i'),
        "end"=>$busy['END_TIME']->format('H:i'),
        "kind"=>$busy['KIND']
    ];
}

sqlsrv_free_stmt($busyResult);
?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Book a Court | The Dink Club</title>

    <!--Bootstrap 5.2.3 CSS-->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!--Google Fonts-->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!--General CSS-->
    <link rel="stylesheet" href="generalstyle.css">

    <!--Book Court CSS-->
    <link rel="stylesheet" href="bookcourtstyle.css">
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

            <!--BOOK A COURT DROPDOWN-->
            <div class="nav-dropdown">

                <?php if(basename($_SERVER['PHP_SELF']) == "mybookings.php") { ?>

                    <a href="mybookings.php" class="dropdown-toggle active">
                        My Bookings
                    </a>

                    <div class="dropdown-content">
                        <a href="bookcourt.php">Book a Court</a>
                    </div>

                <?php } else { ?>

                    <a href="bookcourt.php" class="dropdown-toggle active">
                        Book a Court
                    </a>

                    <div class="dropdown-content">
                        <a href="mybookings.php">My Bookings</a>
                    </div>

                <?php } ?>

            </div>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>


    <!--Main Content-->
    <main>

        <div class="bookingcontainer">

            <h1>Reserve Your Court</h1>

            <p class="subtitle">
                Choose your preferred venue, court, date, and time.
            </p>


            <!--Displays success message-->
            <?php
            if($success!=""){
                echo "<div class='alert alert-success' role='alert'>".htmlspecialchars($success)."</div>";
            }
            ?>

            <!--Displays error message-->
            <?php
            if($error!=""){
                echo "<div class='alert alert-danger' role='alert'>".htmlspecialchars($error)."</div>";
            }
            ?>


            <!--Booking Form-->
            <form action="bookcourt.php" method="POST" id="bookingform">

                <!--Venue Selection-->
                <div class="mb-3">
                    <label for="venue_id" class="form-label">Select Venue</label>

                    <select name="venue_id" id="venue_id" class="form-select" required>

                        <option value="">Choose a venue</option>

                        <?php
                        foreach($venues as $venue){
                            $venueID=$venue['VENUE_ID'];
                            $venueName=$venue['VENUE_NAME'];

                            $selected="";
                            if($selectedVenue==$venueID){
                                $selected="selected";
                            }

                            echo "<option value='".htmlspecialchars((string)$venueID,ENT_QUOTES)."'
                            $selected>".htmlspecialchars($venueName)."</option>";
                        }
                        ?>

                    </select>
                </div>


                <!--Court Selection (the JavaScript below refills this dropdown with the courts of the chosen venue)-->
                <div class="mb-3">
                    <label for="court_id" class="form-label">Select Court</label>

                    <select name="court_id" id="court_id" class="form-select" required>

                        <option value="">Choose a court</option>

                        <?php
                        foreach($courts as $court){
                            $courtID=$court['COURT_ID'];
                            $courtVenueID=$court['VENUE_ID'];
                            $courtName=$court['COURT_NAME'];

                            $selected="";
                            if($selectedCourt==$courtID){
                                $selected="selected";
                            }

                            echo "<option value='".htmlspecialchars((string)$courtID,ENT_QUOTES)."'
                            data-venue='".htmlspecialchars((string)$courtVenueID,ENT_QUOTES)."'
                            $selected>".htmlspecialchars($courtName)."</option>";
                        }
                        ?>

                    </select>
                </div>


                <!--Booking Date (monthly calendar, dates that already passed are not shown)-->
                <div class="mb-3">
                    <label class="form-label">Select Date</label>

                    <div class="calendar">

                        <div class="calendarheader">
                            <button type="button" id="prevmonth" class="calendarnav">&lsaquo;</button>
                            <span id="calendartitle"></span>
                            <button type="button" id="nextmonth" class="calendarnav">&rsaquo;</button>
                        </div>

                        <div class="calendarweekdays">
                            <span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span>
                            <span>Fri</span><span>Sat</span><span>Sun</span>
                        </div>

                        <div class="calendardays" id="calendardays"></div>

                    </div>

                    <!--the chosen date is saved here and sent to the database when the form is submitted-->
                    <input
                        type="hidden"
                        name="booking_date"
                        id="booking_date"
                        value="<?php echo htmlspecialchars($bookingDate); ?>"
                    >
                </div>


                <!--Hourly Time Slots (OPEN buttons, taken hours are greyed out)-->
                <div class="mb-3">
                    <label class="form-label">Select Time (per hour)</label>

                    <div id="slotgrid" class="slotgrid">
                        <p class="slothint">Choose a venue, a court and a date to see the available times.</p>
                    </div>

                    <p id="slotsummary" class="slotsummary"></p>

                    <p class="slotlegend">
                        Click an open hour to select it. Click the next hour to book more than one hour.
                        Greyed-out hours are already booked or reserved for open play.
                    </p>

                    <!--the start and end time are filled in automatically from the chosen hours
                        (example: choosing 9 AM and 10 AM saves 09:00 to 11:00)-->
                    <input type="hidden" name="start_time" id="start_time" value="<?php echo htmlspecialchars($startTime); ?>">
                    <input type="hidden" name="end_time" id="end_time" value="<?php echo htmlspecialchars($endTime); ?>">
                </div>

                <!--message shown if something is missing before submitting-->
                <p id="formmessage" class="formmessage"></p>


                <!--Submit Button-->
                <button type="submit" name="submit" class="bookingbutton">
                    Submit Reservation
                </button>

            </form>

        </div>

    </main>


    <!--Footer-->
    <footer>
        <p>The Dink Club | EST. 2026</p>
    </footer>


    <!--Bootstrap 5.2.3 JavaScript-->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>


    <!--JavaScript for the courts dropdown, the monthly calendar and the hourly time slots-->
    <script>

        //DATA FROM THE DATABASE (made in the PHP code above)
        const allCourts = <?php
            echo json_encode(array_map(function($court){
                return [
                    "id"=>(string)$court['COURT_ID'],
                    "venue"=>(string)$court['VENUE_ID'],
                    "name"=>$court['COURT_NAME'],
                    "rate"=>(float)$court['HOURLY_RATE']
                ];
            },$courts),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        ?>;

        //taken times (bookings and open plays)
        const busySlots = <?php echo json_encode($busySlots,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
        const openHour = <?php echo (int)$openHour; ?>;
        const closeHour = <?php echo (int)$closeHour; ?>;

        //court that was selected before (used when the form is shown again after an error)
        const previousCourt = <?php echo json_encode((string)$selectedCourt); ?>;

        //gets the form fields and boxes
        const venueDropdown = document.getElementById("venue_id");
        const courtDropdown = document.getElementById("court_id");
        const dateInput = document.getElementById("booking_date");
        const startInput = document.getElementById("start_time");
        const endInput = document.getElementById("end_time");
        const slotGrid = document.getElementById("slotgrid");
        const slotSummary = document.getElementById("slotsummary");
        const calendarDays = document.getElementById("calendardays");
        const calendarTitle = document.getElementById("calendartitle");
        const prevButton = document.getElementById("prevmonth");
        const nextButton = document.getElementById("nextmonth");
        const formMessage = document.getElementById("formmessage");

        //today (the time is set to midnight so only the date is compared)
        const today = new Date();
        today.setHours(0,0,0,0);

        const monthNames = ["January","February","March","April","May","June",
                            "July","August","September","October","November","December"];

        //changes a date into the format used by the database, example 2026-12-05
        function formatDate(date){
            return date.getFullYear() + "-" +
                   String(date.getMonth() + 1).padStart(2,"0") + "-" +
                   String(date.getDate()).padStart(2,"0");
        }

        //changes a number like 9 into "09:00"
        function toTime(hour){
            return String(hour).padStart(2,"0") + ":00";
        }

        //changes a number like 14 into "2:00 PM"
        function toLabel(hour){
            const suffix = hour >= 12 ? "PM" : "AM";
            const shown = hour % 12 === 0 ? 12 : hour % 12;
            return shown + ":00 " + suffix;
        }


        //COURTS DROPDOWN
        //fills the court dropdown with the courts of the selected venue only
        function fillCourts(selectedCourt){

            courtDropdown.innerHTML = "";

            const placeholder = document.createElement("option");
            placeholder.value = "";

            if(venueDropdown.value === ""){
                placeholder.textContent = "Select a venue first";
                courtDropdown.appendChild(placeholder);
                return;
            }

            const venueCourts = allCourts.filter(function(court){
                return court.venue === venueDropdown.value;
            });

            placeholder.textContent = venueCourts.length > 0
                ? "Choose a court"
                : "No courts available for this venue yet";

            courtDropdown.appendChild(placeholder);

            venueCourts.forEach(function(court){

                const option = document.createElement("option");
                option.value = court.id;
                option.textContent = court.name;

                if(court.id === selectedCourt){
                    option.selected = true;
                }

                courtDropdown.appendChild(option);
            });
        }


        //MONTHLY CALENDAR
        let viewYear;
        let viewMonth;

        //chooses which month is shown first (the month of the chosen date, or the current month)
        function startCalendar(){

            let base = today;

            if(dateInput.value !== ""){

                const parts = dateInput.value.split("-");
                const chosen = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));

                if(!isNaN(chosen) && chosen >= today){
                    base = chosen;
                } else {
                    dateInput.value = "";
                }
            }

            viewYear = base.getFullYear();
            viewMonth = base.getMonth();
        }

        //draws the days of the month, the days that already passed are left empty
        function renderCalendar(){

            calendarDays.innerHTML = "";
            calendarTitle.textContent = monthNames[viewMonth] + " " + viewYear;

            //the previous button is disabled when the current month is shown
            prevButton.disabled = (viewYear === today.getFullYear() && viewMonth === today.getMonth());

            //the week starts on Monday, so Sunday (0) becomes the last column
            const firstDay = new Date(viewYear, viewMonth, 1);
            const emptyCells = (firstDay.getDay() + 6) % 7;
            const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();

            for(let i = 0; i < emptyCells; i++){
                calendarDays.appendChild(document.createElement("span"));
            }

            for(let day = 1; day <= daysInMonth; day++){

                const date = new Date(viewYear, viewMonth, day);

                //dates that already passed do not appear
                if(date < today){
                    calendarDays.appendChild(document.createElement("span"));
                    continue;
                }

                const button = document.createElement("button");
                button.type = "button";
                button.className = "calendarday";
                button.textContent = day;

                if(date.getTime() === today.getTime()){
                    button.classList.add("istoday");
                }

                if(formatDate(date) === dateInput.value){
                    button.classList.add("selectedday");
                }

                button.addEventListener("click", function(){
                    dateInput.value = formatDate(date);
                    clearSelection();
                    renderCalendar();
                    renderSlots();
                });

                calendarDays.appendChild(button);
            }
        }

        prevButton.addEventListener("click", function(){
            viewMonth--;
            if(viewMonth < 0){ viewMonth = 11; viewYear--; }
            renderCalendar();
        });

        nextButton.addEventListener("click", function(){
            viewMonth++;
            if(viewMonth > 11){ viewMonth = 0; viewYear++; }
            renderCalendar();
        });


        //HOURLY TIME SLOTS
        //the chosen hours, example [9,10] means 9:00 AM to 11:00 AM (always next to each other)
        let selectedHours = [];

        //gets the chosen court (its price is used for the total)
        function chosenCourt(){
            return allCourts.find(function(court){
                return court.id === courtDropdown.value;
            });
        }

        //saves the first chosen hour as the start time and the last chosen hour + 1 as the end time
        function saveTimes(){

            if(selectedHours.length === 0){
                startInput.value = "";
                endInput.value = "";
                slotSummary.textContent = "";
                return;
            }

            const first = selectedHours[0];
            const last = selectedHours[selectedHours.length - 1] + 1;

            startInput.value = toTime(first);
            endInput.value = toTime(last);

            let text = "Selected: " + toLabel(first) + " to " + toLabel(last) +
                       " (" + selectedHours.length + (selectedHours.length === 1 ? " hour" : " hours") + ")";

            const court = chosenCourt();

            if(court){
                text += " - Total: PHP " + (court.rate * selectedHours.length).toLocaleString("en-PH",{minimumFractionDigits:2});
            }

            slotSummary.textContent = text;
        }

        function clearSelection(){
            selectedHours = [];
            saveTimes();
        }

        //checks if the hour is already taken, returns "Booked", "Open Play" or "" (free)
        function slotStatus(courtId, date, hour){

            const slotStart = toTime(hour);
            const slotEnd = toTime(hour + 1);

            for(const busy of busySlots){

                if(busy.court === courtId && busy.date === date &&
                   busy.start < slotEnd && busy.end > slotStart){
                    return busy.kind;
                }
            }

            return "";
        }

        //draws the hourly buttons for the selected court and date
        function renderSlots(){

            const courtId = courtDropdown.value;
            const date = dateInput.value;

            slotGrid.innerHTML = "";

            //nothing to show until a court and a date are chosen
            if(courtId === "" || date === ""){
                slotGrid.innerHTML = '<p class="slothint">Choose a venue, a court and a date to see the available times.</p>';
                return;
            }

            const todayText = formatDate(today);
            const nowHour = new Date().getHours();

            for(let hour = openHour; hour < closeHour; hour++){

                const status = slotStatus(courtId, date, hour);
                const isPast = (date === todayText && hour <= nowHour);

                const button = document.createElement("button");
                button.type = "button";
                button.className = "slot";

                if(status !== ""){

                    //already booked or used for open play (greyed out)
                    button.classList.add("taken");
                    button.disabled = true;
                    button.textContent = toLabel(hour) + " " + status.toUpperCase();

                } else if(isPast){

                    //the hour already passed (greyed out)
                    button.classList.add("taken");
                    button.disabled = true;
                    button.textContent = toLabel(hour) + " PAST";

                } else {

                    //free hour, the player can click it
                    button.classList.add("openslot");
                    button.textContent = toLabel(hour) + " OPEN";

                    if(selectedHours.includes(hour)){
                        button.classList.add("selected");
                    }

                    button.addEventListener("click", function(){

                        const first = selectedHours[0];
                        const last = selectedHours[selectedHours.length - 1];

                        if(selectedHours.includes(hour)){

                            //clicking the first or last chosen hour removes it, otherwise start again with this hour
                            if(hour === first || hour === last){
                                selectedHours = selectedHours.filter(function(h){ return h !== hour; });
                            } else {
                                selectedHours = [hour];
                            }

                        } else if(selectedHours.length > 0 && hour === last + 1){

                            //the hour is right after the chosen hours, so the booking becomes longer
                            selectedHours.push(hour);

                        } else if(selectedHours.length > 0 && hour === first - 1){

                            //the hour is right before the chosen hours
                            selectedHours.unshift(hour);

                        } else {

                            //any other hour starts a new choice
                            selectedHours = [hour];
                        }

                        saveTimes();
                        renderSlots();
                    });
                }

                slotGrid.appendChild(button);
            }
        }


        //EVENTS
        //changing the venue changes the courts and clears the chosen time
        venueDropdown.addEventListener("change", function(){
            fillCourts("");
            clearSelection();
            renderSlots();
        });

        //changing the court clears the chosen time because the taken hours are different
        courtDropdown.addEventListener("change", function(){
            clearSelection();
            renderSlots();
        });

        //checks that everything is chosen before the form is sent
        document.getElementById("bookingform").addEventListener("submit", function(event){

            if(courtDropdown.value === "" || dateInput.value === "" ||
               startInput.value === "" || endInput.value === ""){

                event.preventDefault();
                formMessage.textContent = "Please choose a venue, a court, a date and at least one hourly time slot.";
            }
        });


        //WHEN THE PAGE FIRST LOADS
        fillCourts(previousCourt);
        startCalendar();
        renderCalendar();

        //if the form is shown again after an error, the chosen hours are selected again
        if(startInput.value !== "" && endInput.value !== ""){

            const firstHour = parseInt(startInput.value.slice(0,2), 10);
            const lastHour = parseInt(endInput.value.slice(0,2), 10);

            for(let hour = firstHour; hour < lastHour; hour++){
                selectedHours.push(hour);
            }

            saveTimes();
        }

        renderSlots();

    </script>

</body>
</html>