<?php

/*
|--------------------------------------------------------------------------
| AUDIT LOG FUNCTIONS
|--------------------------------------------------------------------------
| This file contains functions for recording important actions performed
| by users in the system.
|
| The system should record:
| INSERT
| UPDATE
| DELETE
| LOGIN
|
| The audit log allows administrators to determine who performed an
| operation, what table was affected, which record was involved and
| when the operation occurred.
|--------------------------------------------------------------------------
*/


 // Write an action to the audit_log table.
 // @param mysqli $conn
 // @param int|null $user_id
 // @param string $action
 // @param string $table_affected
 // @param string|null $record_id
 // @param string|null $details
 // @return int

function createAuditLog($conn, $user_id, $action, $table_affected, $record_id = null, $details = null) 
{
    $sql = "INSERT INTO audit_log(user_id, action, table_affected, record_id, details) VALUES (?, ?, ?, ?, ?)";

    // user_id is an integer.
    // The remaining values are strings.
    
    return dbInsert($conn, $sql, "issss",
        [
            $user_id,
            $action,
            $table_affected,
            $record_id,
            $details
        ]
    );
}
