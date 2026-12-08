<?php

// Because React/React Native will communicate with the backend using JSON, 
// we should have reusable functions for API responses.

// API RESPONSE FUNCTIONS
// These functions provide a consistent JSON response format throughout
// the backend.

// Instead of every API endpoint manually writing:
//     header("Content-Type: application/json");
//     echo json_encode(...);

// we can simply call successResponse() or errorResponse().


// Send a JSON response to the client.
 // @param array $data
 // @param int $statusCode
 // @return void
 
function jsonResponse($data, $statusCode = 200)
{
  // Tells the frontend that the response is JSON.
    header("Content-Type: application/json; charset=UTF-8");

  // Set the appropriate HTTP status code.
    http_response_code($statusCode);

  // Convert the PHP array into JSON and send it to the client.
  
    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
    );

    // Stop further execution.
    exit;
}

// Return a successful API response.
 // @param mixed $data
 // @param string $message
 // @param int $statusCode
 // @return void
 
function successResponse(
    $data = null,
    $message = "Operation successful",
    $statusCode = 200
) {
    jsonResponse(
        [
            "success" => true,
            "message" => $message,
            "data" => $data
        ],
        $statusCode
    );
}


// Return an error API response.
 // @param string $message
 // @param int $statusCode
 // @param mixed $data
 // @return void

function errorResponse(
    $message,
    $statusCode = 400,
    $data = null
) {
    jsonResponse(
        [
            "success" => false,
            "message" => $message,
            "data" => $data
        ],
        $statusCode
    );
}
