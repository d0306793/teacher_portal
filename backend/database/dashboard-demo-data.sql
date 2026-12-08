-- Local development demo data only. Do not use these records in production.
-- Safe to rerun: inserts each marked record only when it does not exist.
-- Links only the approved synthetic account portal-test-teacher@example.test.

USE school_teacher_portal_db;
START TRANSACTION;

SET @teacher_email = 'portal-test-teacher@example.test';
SET @teacher_user_id = (
    SELECT user_id
    FROM users
    WHERE email = @teacher_email
      AND role = 'Teacher'
      AND account_status = 'Approved'
    LIMIT 1
);

INSERT INTO staff (
    staff_no,
    first_name,
    last_name,
    gender,
    phone,
    email,
    staff_type,
    status
)
SELECT
    'DEMO-TEACHER-001',
    'Local',
    'Test Teacher',
    'Female',
    '0700000000',
    @teacher_email,
    'Teaching',
    'Active'
WHERE @teacher_user_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM staff WHERE staff_no = 'DEMO-TEACHER-001'
  );

SET @staff_id = (
    SELECT staff_id
    FROM staff
    WHERE staff_no = 'DEMO-TEACHER-001'
    LIMIT 1
);

UPDATE users
SET linked_id = @staff_id
WHERE user_id = @teacher_user_id
  AND @staff_id IS NOT NULL
  AND (linked_id IS NULL OR linked_id = @staff_id);

INSERT INTO terms (
    academic_year,
    term_name,
    start_date,
    end_date,
    is_current
)
SELECT
    '2026/2027',
    'Term 1',
    '2026-09-01',
    '2026-12-20',
    TRUE
WHERE EXISTS (
    SELECT 1 FROM users
    WHERE user_id = @teacher_user_id AND linked_id = @staff_id
)
  AND NOT EXISTS (
      SELECT 1 FROM terms WHERE academic_year = '2026/2027' AND term_name = 'Term 1'
  )
  AND NOT EXISTS (
      SELECT 1 FROM terms WHERE is_current = TRUE
  );

SET @term_id = (
    SELECT term_id
    FROM terms
    WHERE academic_year = '2026/2027' AND term_name = 'Term 1'
    ORDER BY term_id
    LIMIT 1
);

INSERT INTO classes (
    class_name,
    stream,
    school_level,
    class_teacher_id,
    capacity
)
SELECT
    'Primary 5',
    'Blue',
    'Primary',
    @staff_id,
    40
WHERE EXISTS (
    SELECT 1 FROM users
    WHERE user_id = @teacher_user_id AND linked_id = @staff_id
)
  AND NOT EXISTS (
      SELECT 1 FROM classes WHERE class_name = 'Primary 5' AND stream = 'Blue'
  );

SET @class_id = (
    SELECT class_id
    FROM classes
    WHERE class_name = 'Primary 5' AND stream = 'Blue'
    ORDER BY class_id
    LIMIT 1
);

INSERT INTO subjects (
    subject_code,
    subject_name,
    school_level,
    is_core
)
SELECT
    'DEMO-ENG',
    'English',
    'Primary',
    TRUE
WHERE EXISTS (
    SELECT 1 FROM users
    WHERE user_id = @teacher_user_id AND linked_id = @staff_id
)
  AND NOT EXISTS (
      SELECT 1 FROM subjects WHERE subject_code = 'DEMO-ENG'
  );

SET @subject_id = (
    SELECT subject_id
    FROM subjects
    WHERE subject_code = 'DEMO-ENG'
    LIMIT 1
);

INSERT INTO class_allocations (
    staff_id,
    class_id,
    subject_id,
    term_id,
    is_class_teacher
)
SELECT
    @staff_id,
    @class_id,
    @subject_id,
    @term_id,
    TRUE
WHERE @staff_id IS NOT NULL
  AND @class_id IS NOT NULL
  AND @subject_id IS NOT NULL
  AND @term_id IS NOT NULL
  AND EXISTS (
      SELECT 1 FROM users
      WHERE user_id = @teacher_user_id AND linked_id = @staff_id
  )
  AND NOT EXISTS (
      SELECT 1 FROM class_allocations
      WHERE staff_id = @staff_id
        AND class_id = @class_id
        AND subject_id = @subject_id
        AND term_id = @term_id
  );

COMMIT;

SELECT
    u.email,
    s.staff_no,
    t.academic_year,
    t.term_name,
    c.class_name,
    c.stream,
    sub.subject_name
FROM users u
LEFT JOIN staff s ON s.staff_id = u.linked_id
LEFT JOIN class_allocations ca ON ca.staff_id = s.staff_id
LEFT JOIN terms t ON t.term_id = ca.term_id AND t.is_current = TRUE
LEFT JOIN classes c ON c.class_id = ca.class_id
LEFT JOIN subjects sub ON sub.subject_id = ca.subject_id
WHERE u.email = @teacher_email;
