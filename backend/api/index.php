<?php

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$configuredOrigins = getenv('CORS_ALLOWED_ORIGINS') ?: 'http://localhost:8081,http://127.0.0.1:8081,http://localhost:8082,http://127.0.0.1:8082';
$allowedOrigins = array_map('trim', explode(',', $configuredOrigins));

header('Vary: Origin');
if (in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Max-Age: 600');
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// API ENTRY POINT
// This file is the main entry point for the REST API.
// Requests from React/React Native will eventually look like:

// GET    /teacher_portal/api/terms
// GET    /teacher_portal/api/terms/1
// POST   /teacher_portal/api/terms
// PUT    /teacher_portal/api/terms/1
// DELETE /teacher_portal/api/terms/1

// This file determines what the client is requesting and calls the
// appropriate reusable function.
// Load the database connection.

require_once __DIR__ . '/../config/database.php';

// Load common functions.
require_once __DIR__ . '/../functions/database.php';
require_once __DIR__ . '/../functions/response.php';
require_once __DIR__ . '/../functions/validation.php';
require_once __DIR__ . '/../functions/auth.php';
require_once __DIR__ . '/../functions/audit.php';
require_once __DIR__ . '/../functions/auth_accounts.php';
require_once __DIR__ . '/../functions/teacher_dashboard.php';
require_once __DIR__ . '/../functions/admin_setup.php';


// Load table-specific functions.
require_once __DIR__ . '/../functions/terms.php';

// Create the database connection.
$conn = getDatabaseConnection();

// Determine the HTTP request method.
$method = $_SERVER["REQUEST_METHOD"];

// Get the requested API path.
// For example:
// /teacher_portal/api/terms
 
//or:

// /teacher_portal/api/terms/5
// The exact handling of the path will depend on the .htaccess
// configuration.
$requestUri = parse_url(
    $_SERVER["REQUEST_URI"],
    PHP_URL_PATH
);

// Remove trailing slash from the URL.
$requestUri = rtrim(
    $requestUri,
    "/"
);

// Read JSON request data.
// POST and PUT requests from React will normally send JSON.
$rawInput = file_get_contents("php://input");
$requestData = [];

if (!empty($rawInput)) {
    $decoded = json_decode(
        $rawInput,
        true
    );
    if (is_array($decoded)) {
        $requestData = $decoded;
    }
}

handleAdminSetupRequest($conn, $method, $requestUri, $requestData);

if ($method === 'POST' && $requestUri === '/teacher_portal/api/auth/register') {
    try {
        successResponse(
            authRegisterTeacher($conn, $requestData),
            'Registration received. An administrator must approve your account before you can sign in.',
            201
        );
    } catch (Throwable $error) {
        $status = (int)$error->getCode();
        if ($status < 400 || $status > 599) {
            error_log($error->getMessage());
            $status = 500;
            $message = 'Unable to register account.';
        } else {
            $message = $error->getMessage();
        }
        errorResponse($message, $status);
    }
}

if ($method === 'POST' && $requestUri === '/teacher_portal/api/auth/login') {
    try {
        successResponse(authLogin($conn, $requestData), 'Signed in successfully.');
    } catch (Throwable $error) {
        $status = (int)$error->getCode();
        if ($status < 400 || $status > 599) {
            error_log($error->getMessage());
            $status = 500;
            $message = 'Unable to sign in.';
        } else {
            $message = $error->getMessage();
        }
        errorResponse($message, $status);
    }
}

if ($requestUri === '/teacher_portal/api/admin/pending-teachers') {
    try {
        authRequireUser($conn, ['Administrator']);
        if ($method !== 'GET') {
            errorResponse('Method not allowed.', 405);
        }
        successResponse(authListPendingTeachers($conn), 'Pending registrations retrieved.');
    } catch (Throwable $error) {
        $status = (int)$error->getCode();
        if ($status < 400 || $status > 599) {
            error_log($error->getMessage());
            $status = 500;
            $message = 'Unable to retrieve pending registrations.';
        } else {
            $message = $error->getMessage();
        }
        errorResponse($message, $status);
    }
}

if (preg_match('#^/teacher_portal/api/admin/teachers/([1-9][0-9]*)/(approve|reject)$#', $requestUri, $matches)) {
    try {
        $admin = authRequireUser($conn, ['Administrator']);
        if ($method !== 'POST') {
            errorResponse('Method not allowed.', 405);
        }
        $approved = $matches[2] === 'approve';
        successResponse(
            authReviewTeacher($conn, $admin, $matches[1], $approved, (string)($requestData['reason'] ?? '')),
            $approved ? 'Teacher account approved.' : 'Teacher registration rejected.'
        );
    } catch (Throwable $error) {
        $status = (int)$error->getCode();
        if ($status < 400 || $status > 599) {
            error_log($error->getMessage());
            $status = 500;
            $message = 'Unable to review teacher registration.';
        } else {
            $message = $error->getMessage();
        }
        errorResponse($message, $status);
    }
}

if ($method === 'POST' && $requestUri === '/teacher_portal/api/auth/logout') {
    try {
        $user = authRequireUser($conn);
        authRevokeSession($conn, $user);
        successResponse(null, 'Signed out successfully.');
    } catch (Throwable $error) {
        $status = (int)$error->getCode();
        if ($status < 400 || $status > 599) {
            error_log($error->getMessage());
            $status = 500;
            $message = 'Unable to sign out.';
        } else {
            $message = $error->getMessage();
        }
        errorResponse($message, $status);
    }
}

if ($requestUri === '/teacher_portal/api/teacher/dashboard') {
    try {
        if ($method !== 'GET') {
            errorResponse('Method not allowed.', 405);
        }
        $teacher = authRequireUser($conn, ['Teacher']);
        successResponse(
            getTeacherDashboard($conn, $teacher),
            'Teacher dashboard retrieved.'
        );
    } catch (Throwable $error) {
        $status = (int)$error->getCode();
        if ($status < 400 || $status > 599) {
            error_log($error->getMessage());
            $status = 500;
            $message = 'Unable to retrieve teacher dashboard.';
        } else {
            $message = $error->getMessage();
        }
        errorResponse($message, $status);
    }
}

// Basic test endpoint.
// We will replace this routing section with proper routing as we build
// the API.

if ($requestUri === "/teacher_portal/api") {
    successResponse(
        null,
        "Teacher Portal API is running."
    );
}


// TEMPORARY TERMS ROUTING
// This allows us to test the first CRUD module before building the
// complete routing system.

// GET /api/terms
// Retrieve all terms.

if (
    $method === "GET" &&
    $requestUri === "/teacher_portal/api/terms"
) {
    try {
        $terms = getAllTerms($conn);
        successResponse(
            $terms,
            "Terms retrieved successfully."
        );

    } catch (Exception $e) {
        error_log($e->getMessage());
        errorResponse(
            "Unable to retrieve terms.",
            500
        );
    }
}


// POST /api/terms
// Create a new term.
if (
    $method === "POST" &&
    $requestUri === "/teacher_portal/api/terms"
) {

    try {
        $termId = createTerm(
            $conn,
            $requestData
        );

        // Retrieve the newly created record.
        $term = getTerm(
            $conn,
            $termId
        );

        successResponse(
            $term,
            "Term created successfully.",
            201
        );

    } catch (Exception $e) {

        error_log($e->getMessage());
        errorResponse(
            $e->getMessage(),
            400
        );
    }
}

// If no route matched, return 404.
errorResponse(
    "API endpoint not found.",
    404
);
