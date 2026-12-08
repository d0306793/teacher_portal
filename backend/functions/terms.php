<?php

// TERMS FUNCTIONS
// This file contains CRUD operations for the "terms" table.
// The terms table contains:
// term_id
// academic_year
// term_name
// start_date
// end_date
// is_current
// created_at
// updated_at

// The actual database operations are delegated to the reusable functions
// in functions/database.php.


// Create a new academic term.
 // @param mysqli $conn
 // @param array $data
 // @return int
 
function createTerm($conn, $data)
{
    // Validate required fields.
    $requiredFields = [
        "academic_year",
        "term_name",
        "start_date",
        "end_date"
    ];

    foreach ($requiredFields as $field) {
        if (!requiredField($data, $field)) {
            throw new Exception(
                "The {$field} field is required."
            );
        }
    }


    // Validate the term name.
    $allowedTerms = [
        "Term 1",
        "Term 2",
        "Term 3"
    ];

    if (!validateEnum(
        $data["term_name"],
        $allowedTerms
    )) {

        throw new Exception(
            "Invalid term name."
        );
    }


    // Validate the dates.
    if (!validateDate($data["start_date"])) {

        throw new Exception(
            "Invalid start date."
        );
    }


    if (!validateDate($data["end_date"])) {
        throw new Exception(
            "Invalid end date."
        );
    }


    // Make sure the end date is not before the start date.
    if ($data["end_date"] < $data["start_date"]) {
        throw new Exception(
            "End date cannot be before start date."
        );
    }


    // is_current is optional.
    // If it wasn't supplied, the database default will be FALSE.
    
    $isCurrent = isset($data["is_current"])
        ? (int)$data["is_current"]
        : 0;


    // Insert the new term.
    $sql = "
        INSERT INTO terms
        (
            academic_year,
            term_name,
            start_date,
            end_date,
            is_current
        )
        VALUES (?, ?, ?, ?, ?)
    ";


    $termId = dbInsert(
        $conn,
        $sql,
        "ssssi",
        [
            $data["academic_year"],
            $data["term_name"],
            $data["start_date"],
            $data["end_date"],
            $isCurrent
        ]
    );

    return $termId;
}


 // @param mysqli $conn
 // @param int $termId
 // @return array|null
 
function getTerm($conn, $termId)
{
    $sql = "
        SELECT *
        FROM terms
        WHERE term_id = ?
    ";


    return dbFetchOne(
        $conn,
        $sql,
        "i",
        [$termId]
    );
}


// Retrieve all terms.
 // @param mysqli $conn
 // @return array
 
function getAllTerms($conn)
{
    $sql = "
        SELECT *
        FROM terms
        ORDER BY academic_year DESC, term_id DESC
    ";
    return dbFetchAll(
        $conn,
        $sql
    );
}

// Update an existing term.

 // @param mysqli $conn
 // @param int $termId
 // @param array $data
 // @return int
 
function updateTerm($conn, $termId, $data)
{
    // Validate the required fields.
    $requiredFields = [
        "academic_year",
        "term_name",
        "start_date",
        "end_date"
    ];

    foreach ($requiredFields as $field) {
        if (!requiredField($data, $field)) {
            throw new Exception(
                "The {$field} field is required."
            );
        }
    }

// Validate term name.
    $allowedTerms = [
        "Term 1",
        "Term 2",
        "Term 3"
    ];

    if (!validateEnum(
        $data["term_name"],
        $allowedTerms
    )) {

        throw new Exception(
            "Invalid term name."
        );
    }


    // Validate dates.
    if (!validateDate($data["start_date"])) {
        throw new Exception(
            "Invalid start date."
        );
    }


    if (!validateDate($data["end_date"])) {

        throw new Exception(
            "Invalid end date."
        );
    }


    if ($data["end_date"] < $data["start_date"]) {

        throw new Exception(
            "End date cannot be before start date."
        );
    }


    $isCurrent = isset($data["is_current"])
        ? (int)$data["is_current"]
        : 0;


    // Update the record.
    $sql = "
        UPDATE terms
        SET
            academic_year = ?,
            term_name = ?,
            start_date = ?,
            end_date = ?,
            is_current = ?,
            updated_at = NOW()
        WHERE term_id = ?
    ";

    return dbUpdate(
        $conn,
        $sql,
        "ssssii",
        [
            $data["academic_year"],
            $data["term_name"],
            $data["start_date"],
            $data["end_date"],
            $isCurrent,
            $termId
        ]
    );
}

// Delete a term.
 // NOTE:
 // A business rule say historical records should preferably be
 // archived rather than physically deleted. For now this function performs
 // a real DELETE because the current terms table has no archive/deleted
 // column.
 
 // We can later change this to a suitable archival strategy.
 // @param mysqli $conn
 // @param int $termId
 // @return int

function deleteTerm($conn, $termId)
{
    $sql = "
        DELETE FROM terms
        WHERE term_id = ?
    ";

    return dbDelete(
        $conn,
        $sql,
        "i",
        [$termId]
    );
}
