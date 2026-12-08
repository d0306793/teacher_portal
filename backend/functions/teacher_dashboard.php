<?php

function getTeacherDashboard($conn, $user)
{
    $teacherStmt = mysqli_prepare(
        $conn,
        "SELECT user_id, full_name, linked_id
         FROM users
         WHERE user_id = ? AND role = 'Teacher'
           AND account_status = 'Approved' AND is_active = 1
         LIMIT 1"
    );
    mysqli_stmt_bind_param($teacherStmt, 'i', $user['user_id']);
    mysqli_stmt_execute($teacherStmt);
    $teacher = mysqli_stmt_get_result($teacherStmt)->fetch_assoc();
    mysqli_stmt_close($teacherStmt);

    if (!$teacher) {
        authFailure('Teacher account is not available.', 403);
    }

    $termResult = mysqli_query(
        $conn,
        "SELECT term_id, academic_year, term_name
         FROM terms WHERE is_current = 1
         ORDER BY start_date DESC LIMIT 1"
    );
    $currentTerm = mysqli_fetch_assoc($termResult) ?: null;
    mysqli_free_result($termResult);

    $allocations = [];
    if ($teacher['linked_id'] !== null && $currentTerm !== null) {
        $allocationStmt = mysqli_prepare(
            $conn,
            "SELECT ca.allocation_id, ca.is_class_teacher,
                    c.class_id, c.class_name, c.stream, c.school_level,
                    s.subject_id, s.subject_code, s.subject_name
             FROM class_allocations ca
             INNER JOIN classes c ON c.class_id = ca.class_id
             INNER JOIN subjects s ON s.subject_id = ca.subject_id
             WHERE ca.staff_id = ? AND ca.term_id = ?
             ORDER BY c.class_name, c.stream, s.subject_name"
        );
        mysqli_stmt_bind_param(
            $allocationStmt,
            'ii',
            $teacher['linked_id'],
            $currentTerm['term_id']
        );
        mysqli_stmt_execute($allocationStmt);
        $result = mysqli_stmt_get_result($allocationStmt);
        while ($allocation = mysqli_fetch_assoc($result)) {
            $allocation['is_class_teacher'] = (bool)$allocation['is_class_teacher'];
            $allocations[] = $allocation;
        }
        mysqli_stmt_close($allocationStmt);
    }

    return [
        'teacher' => [
            'user_id' => (int)$teacher['user_id'],
            'full_name' => $teacher['full_name'],
            'has_staff_record' => $teacher['linked_id'] !== null
        ],
        'current_term' => $currentTerm ? [
            'term_id' => (int)$currentTerm['term_id'],
            'academic_year' => $currentTerm['academic_year'],
            'term_name' => $currentTerm['term_name']
        ] : null,
        'allocations' => $allocations
    ];
}