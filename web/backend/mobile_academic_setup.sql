ALTER TABLE users
    MODIFY role ENUM('student', 'employer', 'coordinator', 'admin', 'lecturer', 'faculty_supervisor') NOT NULL;

CREATE TABLE IF NOT EXISTS academic_staff_profiles (
    user_id INT(11) NOT NULL,
    department_id INT(11) NOT NULL,
    staff_type ENUM('coordinator', 'faculty_supervisor', 'lecturer') NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    KEY department_id (department_id),
    CONSTRAINT academic_staff_profiles_user_fk
        FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT academic_staff_profiles_department_fk
        FOREIGN KEY (department_id) REFERENCES departments (department_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
