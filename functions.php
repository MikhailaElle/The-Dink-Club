<?php
//functions.php  (NEW FILE)
//shared helper functions used by several pages
//to use it, add this line after the database connection:  require_once "functions.php";

//makes PHP use the Philippine time, so the "past" checks match your local time
date_default_timezone_set('Asia/Manila');


//MOVES FINISHED RECORDS TO THE HISTORY
//runs every time a page that uses it is opened, so no manual work is needed
//1. CONFIRMED bookings whose end time already passed -> COMPLETED (history)
//2. PENDING bookings that were never confirmed and already passed -> EXPIRED (history)
//3. OPEN/FULL open-play sessions that already ended -> COMPLETED (history)
//after this, the court is free again for other dates/times because only
//PENDING and CONFIRMED bookings (and OPEN/FULL sessions) block a time slot
function updatePastRecords($conn){

    //condition: the booking date is before today, OR it is today and the end time already passed
    $pastBooking="(BOOKING_DATE < CAST(GETDATE() AS DATE)
                   OR (BOOKING_DATE = CAST(GETDATE() AS DATE)
                       AND END_TIME <= CAST(GETDATE() AS TIME)))";

    $sqlCompleted="UPDATE F_COURT_BOOKINGS
                   SET BOOKING_STATUS='COMPLETED'
                   WHERE BOOKING_STATUS='CONFIRMED' AND $pastBooking";

    $sqlExpired="UPDATE F_COURT_BOOKINGS
                 SET BOOKING_STATUS='EXPIRED'
                 WHERE BOOKING_STATUS='PENDING' AND $pastBooking";

    $sqlSessions="UPDATE F_OPEN_PLAY_SESSIONS
                  SET SESSION_STATUS='COMPLETED'
                  WHERE SESSION_STATUS IN ('OPEN','FULL')
                  AND (SESSION_DATE < CAST(GETDATE() AS DATE)
                       OR (SESSION_DATE = CAST(GETDATE() AS DATE)
                           AND END_TIME <= CAST(GETDATE() AS TIME)))";

    foreach([$sqlCompleted,$sqlExpired,$sqlSessions] as $sql){

        $result=sqlsrv_query($conn,$sql);

        if($result==false){
            die(print_r(sqlsrv_errors(),true));
        }

        sqlsrv_free_stmt($result);
    }
}


//CHECKS IF A COURT ALREADY HAS A PENDING/CONFIRMED BOOKING THAT OVERLAPS THE GIVEN TIME
//returns true if the time is already taken
//$excludeBookingID is optional (used when a booking is being edited)
function courtHasBookingConflict($conn,$courtID,$date,$start,$end,$excludeBookingID=0){

    $sql="SELECT BOOKING_ID
          FROM F_COURT_BOOKINGS
          WHERE COURT_ID='$courtID'
          AND BOOKING_DATE='$date'
          AND BOOKING_STATUS IN ('PENDING','CONFIRMED')
          AND START_TIME < '$end'
          AND END_TIME > '$start'
          AND BOOKING_ID <> '$excludeBookingID'";

    $result=sqlsrv_query($conn,$sql);

    if($result==false){
        die(print_r(sqlsrv_errors(),true));
    }

    $row=sqlsrv_fetch_array($result,SQLSRV_FETCH_ASSOC);
    sqlsrv_free_stmt($result);

    return $row ? true : false;
}


//CHECKS IF A COURT ALREADY HAS AN OPEN/FULL OPEN-PLAY SESSION THAT OVERLAPS THE GIVEN TIME
//an open play uses the court, so players should not be able to book it
//returns true if the time is already taken
//$excludeSessionID is optional (used when a session is being edited)
function courtHasSessionConflict($conn,$courtID,$date,$start,$end,$excludeSessionID=0){

    $sql="SELECT SESSION_ID
          FROM F_OPEN_PLAY_SESSIONS
          WHERE COURT_ID='$courtID'
          AND SESSION_DATE='$date'
          AND SESSION_STATUS IN ('OPEN','FULL')
          AND START_TIME < '$end'
          AND END_TIME > '$start'
          AND SESSION_ID <> '$excludeSessionID'";

    $result=sqlsrv_query($conn,$sql);

    if($result==false){
        die(print_r(sqlsrv_errors(),true));
    }

    $row=sqlsrv_fetch_array($result,SQLSRV_FETCH_ASSOC);
    sqlsrv_free_stmt($result);

    return $row ? true : false;
}


//CANCELS THE OPEN-PLAY SESSION THAT A PLAYER HOSTED FROM A BOOKING
//used when that booking is cancelled/declined, so the session does not stay online
//(the session is matched with the booking by the same court, date, time and creator)
function cancelLinkedSession($conn,$bookingID){

    $sql="UPDATE S
          SET S.SESSION_STATUS='CANCELLED'
          FROM F_OPEN_PLAY_SESSIONS S
          INNER JOIN F_COURT_BOOKINGS B
              ON S.COURT_ID=B.COURT_ID
              AND S.SESSION_DATE=B.BOOKING_DATE
              AND S.START_TIME=B.START_TIME
              AND S.END_TIME=B.END_TIME
              AND S.CREATED_BY=B.USER_ID
          WHERE B.BOOKING_ID='$bookingID'
          AND S.SESSION_STATUS IN ('OPEN','FULL')";

    $result=sqlsrv_query($conn,$sql);

    if($result==false){
        die(print_r(sqlsrv_errors(),true));
    }

    sqlsrv_free_stmt($result);
}


//CHECKS IF A DATE (YYYY-MM-DD) IS A REAL DATE
function isValidDate($date){
    return preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)
        && strtotime($date)!==false
        && date('Y-m-d',strtotime($date))===$date;
}


//CHECKS IF THE GIVEN DATE AND START TIME ALREADY PASSED (used so nobody books a time that is over)
function isInThePast($date,$startTime){
    return strtotime($date." ".$startTime) <= time();
}


//SHOWS A PLAYER'S PROFILE PHOTO, OR THEIR INITIALS IF THEY HAVE NO PHOTO (NEW)
//$photoPath = the saved path (example: images/profiles/player-5-123.jpg), can be empty
//$cssClass  = the class that gives the circle its size and colors
function avatarHtml($photoPath,$firstName,$lastName,$cssClass){

    $initials=strtoupper(substr($firstName,0,1).substr($lastName,0,1));

    //shows the photo only if the file really exists
    if(!empty($photoPath) && file_exists(__DIR__."/".$photoPath)){

        return '<div class="'.htmlspecialchars($cssClass).'"><img src="'.htmlspecialchars($photoPath).'" alt="'.htmlspecialchars($firstName." ".$lastName).'"></div>';
    }

    return '<div class="'.htmlspecialchars($cssClass).'">'.htmlspecialchars($initials).'</div>';
}
?>