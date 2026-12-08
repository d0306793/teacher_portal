<?php
// VALIDATION FUNCTIONS
// This file contains reusable functions for validating data received
// from the frontend.

// Validation should happen on the backend even if React/React Native
// already validates the data.

// Never trust data simply because it came from our own frontend.


// Check whether a required field exists and is not empty.
 
 // @param array $data
 // @param string $field
 // @return bool
 
function requiredField($data, $field)
{
    return isset($data[$field]) &&
           trim((string)$data[$field]) !== "";
}


// Check whether a value belongs to an allowed list.
 // Example:
 // validateEnum(
 //     $data['term_name'],
 //     ['Term 1', 'Term 2', 'Term 3']
 // );
 
 // @param mixed $value
 // @param array $allowedValues
 // @return bool
 
function validateEnum($value, $allowedValues)
{
    return in_array(
        $value,
        $allowedValues,
        true
    );
}

// Validate a date using the YYYY-MM-DD format.
// @param string $date
// @return bool

function validateDate($date)
{
//  Create a DateTime object from the supplied date.
    $dateObject = DateTime::createFromFormat(
        "Y-m-d",
        $date
    );
    
    // Check both the object and the formatted value.
    // This prevents invalid dates such as:
    // 2026-02-31
    
    return $dateObject !== false &&
           $dateObject->format("Y-m-d") === $date;
}

// @param mixed $value
// @return bool

function validatePositiveInteger($value)
{
    return filter_var(
        $value,
        FILTER_VALIDATE_INT,
        [
            "options" => [
                "min_range" => 1
            ]
        ]
    ) !== false;
}


// Validate an email address.
 //
 // @param string $email
 // @return bool
 
function validateEmail($email)
{
    return filter_var(
        $email,
        FILTER_VALIDATE_EMAIL
    ) !== false;
}
