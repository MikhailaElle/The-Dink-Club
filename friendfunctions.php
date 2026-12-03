<?php
//friendfunctions.php  (NEW FILE)
//shared friend functions used by profile.php and viewprofile.php
//to use it, add this line after the database connection and session_start():  require_once "friendfunctions.php";
//
//friends are saved in the F_FRIENDSHIPS table:
//  REQUESTER_ID = the member who sent the friend request
//  ADDRESSEE_ID = the member who received the request
//  STATUS       = PENDING (waiting for the other member) or ACCEPTED (they are friends)
//declining, cancelling a request or unfriending simply deletes the row


//FINDS HOW TWO MEMBERS ARE CONNECTED
//returns "none"     = no request yet
//        "friends"  = they are friends
//        "sent"     = $me sent a request and is waiting for $other
//        "received" = $other sent a request to $me
function getFriendshipState($conn,$me,$other){

    $sql="SELECT REQUESTER_ID, ADDRESSEE_ID, STATUS
          FROM F_FRIENDSHIPS
          WHERE (REQUESTER_ID='$me' AND ADDRESSEE_ID='$other')
          OR (REQUESTER_ID='$other' AND ADDRESSEE_ID='$me')";

    $result=sqlsrv_query($conn,$sql);

    if($result==false){
        die(print_r(sqlsrv_errors(),true));
    }

    $row=sqlsrv_fetch_array($result,SQLSRV_FETCH_ASSOC);
    sqlsrv_free_stmt($result);

    if(!$row){
        return "none";
    }

    if($row['STATUS']=="ACCEPTED"){
        return "friends";
    }

    if((int)$row['REQUESTER_ID']===(int)$me){
        return "sent";
    }

    return "received";
}


//RUNS A CHANGE QUERY AND RETURNS HOW MANY ROWS WERE CHANGED (or false if it failed)
function friendQuery($conn,$sql){

    $result=sqlsrv_query($conn,$sql);

    if($result==false){
        return false;
    }

    $rows=sqlsrv_rows_affected($result);
    sqlsrv_free_stmt($result);

    return $rows;
}


//PROCESSES THE FRIEND BUTTONS (send, cancel, accept, decline, unfriend)
//the buttons send a form with  friend_action  and  other_id
//returns null if no friend button was pressed, otherwise ["success" or "error", "message"]
function handleFriendAction($conn,$me){

    if(!isset($_POST['friend_action'])){
        return null;
    }

    //only players can have friends
    if(!isset($_SESSION['ROLE']) || $_SESSION['ROLE']!="PLAYER"){
        return ["error","Only players can add friends."];
    }

    $action=$_POST['friend_action'];
    $other=isset($_POST['other_id']) ? $_POST['other_id'] : "";

    //the other member must be a real number and not the member themselves
    if(!ctype_digit($other) || (int)$other===(int)$me){
        return ["error","Invalid member selected."];
    }

    //the other member must really be a player
    $checkResult=sqlsrv_query($conn,"SELECT USER_ID FROM F_USERS WHERE USER_ID='$other' AND ROLE='PLAYER'");

    if($checkResult==false){
        die(print_r(sqlsrv_errors(),true));
    }

    $playerExists=sqlsrv_fetch_array($checkResult,SQLSRV_FETCH_ASSOC);
    sqlsrv_free_stmt($checkResult);

    if(!$playerExists){
        return ["error","This member could not be found."];
    }

    $state=getFriendshipState($conn,$me,$other);

    //SEND a friend request
    if($action=="send"){

        if($state=="friends"){
            return ["error","You are already friends."];
        }

        if($state=="sent"){
            return ["error","You already sent a friend request to this member."];
        }

        //if the other member already sent you a request, sending one back makes you friends
        if($state=="received"){

            $rows=friendQuery(
                $conn,
                 "UPDATE F_FRIENDSHIPS SET STATUS='ACCEPTED'
                 WHERE REQUESTER_ID='$other' AND ADDRESSEE_ID='$me' AND STATUS='PENDING'"
            );

            return ($rows!==false && $rows>0)
                ? ["success","You are now friends!"]
                : ["error","Unable to accept the request."];
        }

        $rows=friendQuery(
            $conn,
             "INSERT INTO F_FRIENDSHIPS (REQUESTER_ID, ADDRESSEE_ID, STATUS, DATE_CREATED)
             VALUES ('$me', '$other', 'PENDING', GETDATE())"
        );

        return ($rows!==false && $rows>0)
            ? ["success","Friend request sent!"]
            : ["error","Unable to send the friend request."];
    }

    //CANCEL a request that you sent
    if($action=="cancel"){

        $rows=friendQuery(
            $conn,
             "DELETE FROM F_FRIENDSHIPS
             WHERE REQUESTER_ID='$me' AND ADDRESSEE_ID='$other' AND STATUS='PENDING'"
        );

        return ($rows!==false && $rows>0)
            ? ["success","Friend request cancelled."]
            : ["error","There is no request to cancel."];
    }

    //ACCEPT a request that you received
    if($action=="accept"){

        $rows=friendQuery(
            $conn,
             "UPDATE F_FRIENDSHIPS SET STATUS='ACCEPTED'
             WHERE REQUESTER_ID='$other' AND ADDRESSEE_ID='$me' AND STATUS='PENDING'"
        );

        return ($rows!==false && $rows>0)
            ? ["success","Friend request accepted. You are now friends!"]
            : ["error","There is no request to accept."];
    }

    //DECLINE a request that you received
    if($action=="decline"){

        $rows=friendQuery(
            $conn,
             "DELETE FROM F_FRIENDSHIPS
             WHERE REQUESTER_ID='$other' AND ADDRESSEE_ID='$me' AND STATUS='PENDING'"
        );

        return ($rows!==false && $rows>0)
            ? ["success","Friend request declined."]
            : ["error","There is no request to decline."];
    }

    //UNFRIEND
    if($action=="unfriend"){

        $rows=friendQuery(
            $conn,
             "DELETE FROM F_FRIENDSHIPS
             WHERE STATUS='ACCEPTED'
             AND ((REQUESTER_ID='$me' AND ADDRESSEE_ID='$other') OR (REQUESTER_ID='$other' AND ADDRESSEE_ID='$me'))"
        );

        return ($rows!==false && $rows>0)
            ? ["success","You are no longer friends."]
            : ["error","You are not friends with this member."];
    }

    return ["error","Invalid action."];
}
?>