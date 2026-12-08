<?php

function adminSetupTerms($conn)
{
    $terms = getAllTerms($conn);
    foreach ($terms as &$term) {
        $term['term_id'] = (int)$term['term_id'];
        $term['is_current'] = (bool)$term['is_current'];
    }
    unset($term);
    return $terms;
}

function adminCreateTerm($conn, $data, $admin)
{
    $academicYear = trim((string)($data['academic_year'] ?? ''));
    if (!preg_match('/^\d{4}\/\d{4}$/', $academicYear)) {
        authFailure('Academic year must use the format YYYY/YYYY.', 422);
    }
    if ((int)substr($academicYear, 5, 4) !== (int)substr($academicYear, 0, 4) + 1) {
        authFailure('Academic year must contain consecutive years.', 422);
    }

    $allowedTerms = ['Term 1', 'Term 2', 'Term 3'];
    if (!in_array($data['term_name'] ?? null, $allowedTerms, true)) {
        authFailure('Choose a valid term name.', 422);
    }
    if (!validateDate((string)($data['start_date'] ?? ''))) {
        authFailure('Enter a valid start date.', 422);
    }
    if (!validateDate((string)($data['end_date'] ?? ''))) {
        authFailure('Enter a valid end date.', 422);
    }
    if ($data['end_date'] < $data['start_date']) {
        authFailure('End date cannot be before the start date.', 422);
    }

    $existing = dbFetchOne(
        $conn,
        'SELECT term_id FROM terms WHERE academic_year = ? AND term_name = ? LIMIT 1',
        'ss',
        [$academicYear, $data['term_name']]
    );
    if ($existing) {
        authFailure('That term already exists for this academic year.', 409);
    }

    $termId = createTerm($conn, [
        'academic_year' => $academicYear,
        'term_name' => $data['term_name'],
        'start_date' => $data['start_date'],
        'end_date' => $data['end_date'],
        'is_current' => 0
    ]);
    createAuditLog($conn, (int)$admin['user_id'], 'CREATE', 'terms', (string)$termId, 'Academic term created.');

    return getTerm($conn, $termId);
}

function adminSetCurrentTerm($conn, $termId, $admin)
{
    if (!validatePositiveInteger($termId)) {
        authFailure('Invalid term ID.', 422);
    }

    mysqli_begin_transaction($conn);
    try {
        $term = dbFetchOne($conn, 'SELECT term_id FROM terms WHERE term_id = ? FOR UPDATE', 'i', [$termId]);
        if (!$term) {
            authFailure('Academic term was not found.', 404);
        }

        mysqli_query($conn, 'UPDATE terms SET is_current = 0 WHERE is_current = 1');
        $stmt = mysqli_prepare($conn, 'UPDATE terms SET is_current = 1, updated_at = NOW() WHERE term_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $termId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        createAuditLog($conn, (int)$admin['user_id'], 'SET_CURRENT', 'terms', (string)$termId, 'Current academic term changed.');
        mysqli_commit($conn);
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        throw $error;
    }

    return getTerm($conn, $termId);
}

function adminListApprovedTeachers($conn)
{
    return dbFetchAll(
        $conn,
        "SELECT u.user_id, u.full_name, u.email, u.linked_id,
                s.staff_no, s.first_name, s.last_name
         FROM users u
         LEFT JOIN staff s ON s.staff_id = u.linked_id
         WHERE u.role = 'Teacher' AND u.account_status = 'Approved' AND u.is_active = 1
         ORDER BY u.full_name"
    );
}

function adminListTeachingStaff($conn)
{
    return dbFetchAll(
        $conn,
        "SELECT s.staff_id, s.staff_no, s.first_name, s.last_name, s.email, s.gender,
                u.user_id AS linked_user_id, u.full_name AS linked_teacher_name
         FROM staff s
         LEFT JOIN users u ON u.linked_id = s.staff_id AND u.role = 'Teacher'
         WHERE s.staff_type = 'Teaching' AND s.status = 'Active'
         ORDER BY s.last_name, s.first_name"
    );
}

function adminCreateTeachingStaff($conn, $data, $admin)
{
    $staffNo = trim((string)($data['staff_no'] ?? ''));
    $firstName = trim((string)($data['first_name'] ?? ''));
    $lastName = trim((string)($data['last_name'] ?? ''));
    $gender = (string)($data['gender'] ?? '');
    $phone = trim((string)($data['phone'] ?? ''));
    $email = strtolower(trim((string)($data['email'] ?? '')));

    if ($staffNo === '' || strlen($staffNo) > 20) {
        authFailure('Staff number is required and must be at most 20 characters.', 422);
    }
    if ($firstName === '' || strlen($firstName) > 50 || $lastName === '' || strlen($lastName) > 50) {
        authFailure('Enter first and last names, each no longer than 50 characters.', 422);
    }
    if (!in_array($gender, ['Male', 'Female'], true)) {
        authFailure('Choose Male or Female for the staff record.', 422);
    }
    if (strlen($phone) > 20) {
        authFailure('Phone number must be 20 characters or fewer.', 422);
    }
    if ($email !== '' && (!validateEmail($email) || strlen($email) > 100)) {
        authFailure('Enter a valid staff email address.', 422);
    }

    $staffNoValue = $staffNo;
    $emailValue = $email === '' ? null : $email;
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO staff
            (staff_no, first_name, last_name, gender, phone, email, staff_type, status)
         VALUES (?, ?, ?, ?, ?, ?, 'Teaching', 'Active')"
    );
    mysqli_stmt_bind_param($stmt, 'ssssss', $staffNoValue, $firstName, $lastName, $gender, $phone, $emailValue);

    try {
        mysqli_stmt_execute($stmt);
    } catch (mysqli_sql_exception $error) {
        mysqli_stmt_close($stmt);
        if ((int)$error->getCode() === 1062) {
            authFailure('That staff number or email is already in use.', 409);
        }
        throw $error;
    }

    $staffId = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);
    createAuditLog($conn, (int)$admin['user_id'], 'CREATE', 'staff', (string)$staffId, 'Teaching staff record created.');

    return dbFetchOne($conn, 'SELECT * FROM staff WHERE staff_id = ?', 'i', [$staffId]);
}

function adminLinkTeacherStaff($conn, $teacherId, $staffId, $admin)
{
    if (!validatePositiveInteger($teacherId) || !validatePositiveInteger($staffId)) {
        authFailure('Choose a valid teacher and staff record.', 422);
    }

    mysqli_begin_transaction($conn);
    try {
        $teacher = dbFetchOne(
            $conn,
            "SELECT user_id, full_name, linked_id
             FROM users
             WHERE user_id = ? AND role = 'Teacher' AND account_status = 'Approved' AND is_active = 1
             FOR UPDATE",
            'i',
            [$teacherId]
        );
        if (!$teacher) {
            authFailure('Approved teacher account was not found.', 404);
        }
        if ($teacher['linked_id'] !== null) {
            authFailure('This teacher is already linked to a staff record.', 409);
        }

        $staff = dbFetchOne(
            $conn,
            "SELECT staff_id, staff_no, first_name, last_name
             FROM staff
             WHERE staff_id = ? AND staff_type = 'Teaching' AND status = 'Active'
             FOR UPDATE",
            'i',
            [$staffId]
        );
        if (!$staff) {
            authFailure('Active teaching staff record was not found.', 404);
        }

        $existingLink = dbFetchOne($conn, 'SELECT user_id FROM users WHERE linked_id = ? LIMIT 1', 'i', [$staffId]);
        if ($existingLink) {
            authFailure('This staff record is already linked to an account.', 409);
        }

        $stmt = mysqli_prepare($conn, 'UPDATE users SET linked_id = ?, updated_at = NOW() WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $staffId, $teacherId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        createAuditLog(
            $conn,
            (int)$admin['user_id'],
            'LINK',
            'users',
            (string)$teacherId,
            'Teacher linked to staff record ' . $staff['staff_no'] . '.'
        );
        mysqli_commit($conn);
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        throw $error;
    }

    return [
        'user_id' => (int)$teacherId,
        'staff_id' => (int)$staffId,
        'staff_no' => $staff['staff_no'],
        'full_name' => $teacher['full_name']
    ];
}

function adminListClasses($conn)
{
    $classes = dbFetchAll(
        $conn,
        "SELECT class_id, class_name, stream, school_level, capacity
         FROM classes
         ORDER BY school_level, class_name, stream"
    );
    foreach ($classes as &$class) {
        $class['class_id'] = (int)$class['class_id'];
        $class['capacity'] = $class['capacity'] === null ? null : (int)$class['capacity'];
    }
    unset($class);
    return $classes;
}

function adminCreateClass($conn, $data, $admin)
{
    $className = trim((string)($data['class_name'] ?? ''));
    $stream = trim((string)($data['stream'] ?? ''));
    $schoolLevel = (string)($data['school_level'] ?? '');
    $capacity = $data['capacity'] ?? null;

    if ($className === '' || strlen($className) > 30) {
        authFailure('Class name is required and must be at most 30 characters.', 422);
    }
    if (strlen($stream) > 20) {
        authFailure('Stream must be 20 characters or fewer.', 422);
    }
    if (!in_array($schoolLevel, ['Nursery', 'Primary', 'Secondary'], true)) {
        authFailure('Choose Nursery, Primary, or Secondary for the school level.', 422);
    }
    if ($capacity !== null && $capacity !== '' && !validatePositiveInteger($capacity)) {
        authFailure('Capacity must be a positive whole number.', 422);
    }

    $existing = dbFetchOne(
        $conn,
        "SELECT class_id FROM classes
         WHERE class_name = ? AND COALESCE(stream, '') = ? AND school_level = ? LIMIT 1",
        'sss',
        [$className, $stream, $schoolLevel]
    );
    if ($existing) {
        authFailure('That class and stream already exist for this school level.', 409);
    }

    $streamValue = $stream === '' ? null : $stream;
    $capacityValue = ($capacity === null || $capacity === '') ? null : (int)$capacity;
    $stmt = mysqli_prepare(
        $conn,
        'INSERT INTO classes (class_name, stream, school_level, capacity) VALUES (?, ?, ?, ?)'
    );
    mysqli_stmt_bind_param($stmt, 'sssi', $className, $streamValue, $schoolLevel, $capacityValue);
    mysqli_stmt_execute($stmt);
    $classId = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    createAuditLog($conn, (int)$admin['user_id'], 'CREATE', 'classes', (string)$classId, 'Class created.');
    return dbFetchOne($conn, 'SELECT * FROM classes WHERE class_id = ?', 'i', [$classId]);
}

function adminListSubjects($conn)
{
    $subjects = dbFetchAll(
        $conn,
        'SELECT subject_id, subject_code, subject_name, school_level, is_core FROM subjects ORDER BY school_level, subject_name'
    );
    foreach ($subjects as &$subject) {
        $subject['subject_id'] = (int)$subject['subject_id'];
        $subject['is_core'] = (bool)$subject['is_core'];
    }
    unset($subject);
    return $subjects;
}

function adminCreateSubject($conn, $data, $admin)
{
    $subjectCode = strtoupper(trim((string)($data['subject_code'] ?? '')));
    $subjectName = trim((string)($data['subject_name'] ?? ''));
    $schoolLevel = (string)($data['school_level'] ?? '');
    $isCore = filter_var($data['is_core'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

    if ($subjectCode === '' || strlen($subjectCode) > 15) {
        authFailure('Subject code is required and must be at most 15 characters.', 422);
    }
    if ($subjectName === '' || strlen($subjectName) > 60) {
        authFailure('Subject name is required and must be at most 60 characters.', 422);
    }
    if (!in_array($schoolLevel, ['Nursery', 'Primary', 'Secondary'], true)) {
        authFailure('Choose Nursery, Primary, or Secondary for the school level.', 422);
    }
    if ($isCore === null) {
        authFailure('Choose whether the subject is core or optional.', 422);
    }

    $existing = dbFetchOne($conn, 'SELECT subject_id FROM subjects WHERE subject_code = ? LIMIT 1', 's', [$subjectCode]);
    if ($existing) {
        authFailure('That subject code is already in use.', 409);
    }

    $coreValue = (int)$isCore;
    $stmt = mysqli_prepare(
        $conn,
        'INSERT INTO subjects (subject_code, subject_name, school_level, is_core) VALUES (?, ?, ?, ?)'
    );
    mysqli_stmt_bind_param($stmt, 'sssi', $subjectCode, $subjectName, $schoolLevel, $coreValue);
    mysqli_stmt_execute($stmt);
    $subjectId = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    createAuditLog($conn, (int)$admin['user_id'], 'CREATE', 'subjects', (string)$subjectId, 'Subject created.');
    return dbFetchOne($conn, 'SELECT * FROM subjects WHERE subject_id = ?', 'i', [$subjectId]);
}

function adminListAllocations($conn, $termId)
{
    if (!validatePositiveInteger($termId)) {
        authFailure('Choose a valid academic term.', 422);
    }

    $allocations = dbFetchAll(
        $conn,
        "SELECT allocation.allocation_id, allocation.is_class_teacher,
                staff.staff_id, staff.staff_no, staff.first_name, staff.last_name,
                class.class_id, class.class_name, class.stream, class.school_level,
                subject.subject_id, subject.subject_code, subject.subject_name
         FROM class_allocations AS allocation
         INNER JOIN staff AS staff ON staff.staff_id = allocation.staff_id
         INNER JOIN classes AS class ON class.class_id = allocation.class_id
         INNER JOIN subjects AS subject ON subject.subject_id = allocation.subject_id
         WHERE allocation.term_id = ?
         ORDER BY class.class_name, class.stream, subject.subject_name, staff.last_name",
        'i',
        [(int)$termId]
    );
    foreach ($allocations as &$allocation) {
        $allocation['allocation_id'] = (int)$allocation['allocation_id'];
        $allocation['is_class_teacher'] = (bool)$allocation['is_class_teacher'];
    }
    unset($allocation);
    return $allocations;
}

function adminCreateAllocation($conn, $termId, $data, $admin)
{
    $staffId = $data['staff_id'] ?? null;
    $classId = $data['class_id'] ?? null;
    $subjectId = $data['subject_id'] ?? null;
    $isClassTeacher = filter_var($data['is_class_teacher'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

    if (!validatePositiveInteger($termId) || !validatePositiveInteger($staffId)
        || !validatePositiveInteger($classId) || !validatePositiveInteger($subjectId)) {
        authFailure('Choose an academic term, staff member, class, and subject.', 422);
    }
    if ($isClassTeacher === null) {
        authFailure('Choose whether this staff member is the class teacher.', 422);
    }

    $assignment = dbFetchOne(
        $conn,
        "SELECT staff.staff_id, staff.staff_no, class.class_id, class.class_name,
                class.school_level AS class_level,
                subject.subject_id, subject.subject_name,
                subject.school_level AS subject_level,
                term.term_id, term.term_name, term.academic_year
         FROM staff AS staff
         INNER JOIN classes AS class ON class.class_id = ?
         INNER JOIN subjects AS subject ON subject.subject_id = ?
         INNER JOIN terms AS term ON term.term_id = ?
                 WHERE staff.staff_id = ? AND staff.staff_type = 'Teaching' AND staff.status = 'Active'
                     AND EXISTS (
                             SELECT 1 FROM users AS teacher_user
                             WHERE teacher_user.linked_id = staff.staff_id
                                 AND teacher_user.role = 'Teacher'
                                 AND teacher_user.account_status = 'Approved'
                                 AND teacher_user.is_active = 1
                     )",
        'iiii',
        [(int)$classId, (int)$subjectId, (int)$termId, (int)$staffId]
    );
    if (!$assignment) {
        authFailure('One of the selected setup records was not found or is not active teaching staff.', 404);
    }
    if ($assignment['class_level'] !== $assignment['subject_level']) {
        authFailure('The class and subject must belong to the same school level.', 422);
    }

    $duplicate = dbFetchOne(
        $conn,
        'SELECT allocation_id FROM class_allocations WHERE staff_id = ? AND class_id = ? AND subject_id = ? AND term_id = ? LIMIT 1',
        'iiii',
        [(int)$staffId, (int)$classId, (int)$subjectId, (int)$termId]
    );
    if ($duplicate) {
        authFailure('This staff, class, subject, and term allocation already exists.', 409);
    }

    if ($isClassTeacher) {
        $existingClassTeacher = dbFetchOne(
            'SELECT allocation_id FROM class_allocations WHERE class_id = ? AND term_id = ? AND is_class_teacher = 1 LIMIT 1',
            'ii',
            [(int)$classId, (int)$termId]
        );
        if ($existingClassTeacher) {
            authFailure('A class teacher is already assigned to this class for the selected term.', 409);
        }
    }

    $classTeacherValue = (int)$isClassTeacher;
    $allocationId = dbInsert(
        $conn,
        'INSERT INTO class_allocations (staff_id, class_id, subject_id, term_id, is_class_teacher) VALUES (?, ?, ?, ?, ?)',
        'iiiii',
        [(int)$staffId, (int)$classId, (int)$subjectId, (int)$termId, $classTeacherValue]
    );
    createAuditLog($conn, (int)$admin['user_id'], 'CREATE', 'class_allocations', (string)$allocationId, 'Class and subject allocated to teaching staff.');

    return ['allocation_id' => $allocationId] + $assignment + ['is_class_teacher' => (bool)$isClassTeacher];
}

function handleAdminSetupRequest($conn, $method, $requestUri, $requestData)
{
    $route = null;
    $matches = [];

    if ($requestUri === '/teacher_portal/api/admin/terms') {
        $route = 'terms';
    } elseif ($requestUri === '/teacher_portal/api/admin/setup/teachers') {
        $route = 'teachers';
    } elseif ($requestUri === '/teacher_portal/api/admin/setup/staff') {
        $route = 'staff';
    } elseif ($requestUri === '/teacher_portal/api/admin/setup/classes') {
        $route = 'classes';
    } elseif ($requestUri === '/teacher_portal/api/admin/setup/subjects') {
        $route = 'subjects';
    } elseif (preg_match('#^/teacher_portal/api/admin/terms/([1-9][0-9]*)/current$#', $requestUri, $matches)) {
        $route = 'current-term';
    } elseif (preg_match('#^/teacher_portal/api/admin/setup/teachers/([1-9][0-9]*)/staff-link$#', $requestUri, $matches)) {
        $route = 'link-staff';
    } elseif (preg_match('#^/teacher_portal/api/admin/setup/terms/([1-9][0-9]*)/allocations$#', $requestUri, $matches)) {
        $route = 'allocations';
    }

    if ($route === null) {
        return false;
    }

    try {
        $admin = authRequireUser($conn, ['Administrator']);
        if ($route === 'terms' && $method === 'GET') {
            successResponse(adminSetupTerms($conn), 'Academic terms retrieved.');
        }
        if ($route === 'terms' && $method === 'POST') {
            successResponse(adminCreateTerm($conn, $requestData, $admin), 'Academic term created.', 201);
        }
        if ($route === 'current-term' && $method === 'POST') {
            successResponse(adminSetCurrentTerm($conn, $matches[1], $admin), 'Current term updated.');
        }
        if ($route === 'teachers' && $method === 'GET') {
            successResponse(adminListApprovedTeachers($conn), 'Approved teachers retrieved.');
        }
        if ($route === 'staff' && $method === 'GET') {
            successResponse(adminListTeachingStaff($conn), 'Teaching staff retrieved.');
        }
        if ($route === 'staff' && $method === 'POST') {
            successResponse(adminCreateTeachingStaff($conn, $requestData, $admin), 'Teaching staff record created.', 201);
        }
        if ($route === 'classes' && $method === 'GET') {
            successResponse(adminListClasses($conn), 'Classes retrieved.');
        }
        if ($route === 'classes' && $method === 'POST') {
            successResponse(adminCreateClass($conn, $requestData, $admin), 'Class created.', 201);
        }
        if ($route === 'subjects' && $method === 'GET') {
            successResponse(adminListSubjects($conn), 'Subjects retrieved.');
        }
        if ($route === 'subjects' && $method === 'POST') {
            successResponse(adminCreateSubject($conn, $requestData, $admin), 'Subject created.', 201);
        }
        if ($route === 'allocations' && $method === 'GET') {
            successResponse(adminListAllocations($conn, $matches[1]), 'Term allocations retrieved.');
        }
        if ($route === 'allocations' && $method === 'POST') {
            successResponse(adminCreateAllocation($conn, $matches[1], $requestData, $admin), 'Allocation created.', 201);
        }
        if ($route === 'link-staff' && $method === 'POST') {
            successResponse(
                adminLinkTeacherStaff($conn, $matches[1], $requestData['staff_id'] ?? null, $admin),
                'Teacher linked to staff record.'
            );
        }

        authFailure('Method not allowed.', 405);
    } catch (Throwable $error) {
        $status = (int)$error->getCode();
        if ($status < 400 || $status > 599) {
            error_log($error->getMessage());
            errorResponse('Unable to complete the administrator setup request.', 500);
        }
        errorResponse($error->getMessage(), $status);
    }
}