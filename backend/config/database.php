<?php

// DATABASE CONNECTION
// This file contains the function responsible for connecting the
// application to the MySQL database.
// We keep the database connection in its own file so that:
// 1. We do not repeat connection code throughout the application.
// 2. Database credentials only need to be changed in one place.
// 3. Every function/API endpoint can obtain the same type of connection.

// This project uses MySQLi as requested.



// Create and return a MySQLi database connection. 
// @return mysqli

function getDatabaseConnection()
{
    // Database configuration
    // These values are suitable for a standard XAMPP installation.
    
    // Default XAMPP MySQL configuration is usually:
    // Host     = localhost
    // Username = root
    // Password = empty

    // Change the database name to the name of the database you created
    // in phpMyAdmin.
    
    $host = "localhost";
    $username = "root";
    $password = "";
    $database = "school_teacher_portal_db";


    
    // Create the MySQLi connection
    $conn = mysqli_connect(
        $host,
        $username,
        $password,
        $database
    );

    // Checks whether the connection was successful
    // If the connection fails, we stop the application because none of
    // the database operations can continue without a database connection.
    if (!$conn) {

        die(
            "Database connection failed: " .
            mysqli_connect_error()
        );
    }

    // Set the character encoding
    // utf8mb4 supports a much wider range of characters than the older
    // utf8 encoding and should be used for modern applications.
    mysqli_set_charset($conn, "utf8mb4");
    

    // Return the connection
    return $conn;
}

// QUICK TEST
// if ($conn->connect_errno) {
//     echo 'DB_FAIL';
//     exit(1);
// }
// $res = $conn->query("SELECT email, role, account_status, is_active FROM users ORDER BY user_id LIMIT 5");

// While ($row = $res-> fetch_assoc()) {
//     echo $row['email']. '|'.$row['role']. '|'.$row['account_status'].'|'.$row['is_active'].PHP_EOL; 
// }
// $conn->close();
