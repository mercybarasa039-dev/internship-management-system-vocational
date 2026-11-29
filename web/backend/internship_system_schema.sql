CREATE DATABASE IF NOT EXISTS internship_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE internship_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS department_signoffs;
DROP TABLE IF EXISTS evaluations;
DROP TABLE IF EXISTS visit_schedules;
DROP TABLE IF EXISTS supervisions;
DROP TABLE IF EXISTS logbook_revisions;
DROP TABLE IF EXISTS logbooks;
DROP TABLE IF EXISTS attendance;
DROP TABLE IF EXISTS applications;
DROP TABLE IF EXISTS internships;
DROP TABLE IF EXISTS academic_staff_profiles;
DROP TABLE IF EXISTS employer_profiles;
DROP TABLE IF EXISTS student_profiles;
DROP TABLE IF EXISTS documents;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS companies;
DROP TABLE IF EXISTS departments;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    user_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student','employer','coordinator','lecturer','admin','faculty_supervisor') NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY users_email_unique (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE departments (
    department_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    department_name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (department_id),
    UNIQUE KEY departments_name_unique (department_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE companies (
    company_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_name VARCHAR(150) NOT NULL,
    industry VARCHAR(100) NOT NULL,
    address TEXT DEFAULT NULL,
    contact_email VARCHAR(190) DEFAULT NULL,
    verification_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    verified_by INT UNSIGNED DEFAULT NULL,
    verified_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (company_id),
    KEY companies_verification_status_idx (verification_status),
    CONSTRAINT companies_verified_by_fk FOREIGN KEY (verified_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_profiles (
    profile_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED DEFAULT NULL,
    student_number VARCHAR(50) NOT NULL,
    course_name VARCHAR(100) NOT NULL,
    required_hours INT UNSIGNED NOT NULL DEFAULT 480,
    PRIMARY KEY (profile_id),
    UNIQUE KEY student_profiles_user_unique (user_id),
    UNIQUE KEY student_profiles_number_unique (student_number),
    KEY student_profiles_department_idx (department_id),
    CONSTRAINT student_profiles_user_fk FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT student_profiles_department_fk FOREIGN KEY (department_id) REFERENCES departments (department_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employer_profiles (
    employer_profile_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED NOT NULL,
    job_title VARCHAR(100) DEFAULT NULL,
    PRIMARY KEY (employer_profile_id),
    UNIQUE KEY employer_profiles_user_unique (user_id),
    KEY employer_profiles_company_idx (company_id),
    CONSTRAINT employer_profiles_user_fk FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT employer_profiles_company_fk FOREIGN KEY (company_id) REFERENCES companies (company_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE academic_staff_profiles (
    user_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NOT NULL,
    staff_type ENUM('coordinator','faculty_supervisor','lecturer') NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    KEY academic_staff_department_idx (department_id),
    CONSTRAINT academic_staff_user_fk FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT academic_staff_department_fk FOREIGN KEY (department_id) REFERENCES departments (department_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE internships (
    internship_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED DEFAULT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    location VARCHAR(150) NOT NULL,
    deadline DATE NOT NULL,
    available_slots INT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (internship_id),
    KEY internships_company_idx (company_id),
    KEY internships_department_idx (department_id),
    CONSTRAINT internships_company_fk FOREIGN KEY (company_id) REFERENCES companies (company_id) ON DELETE CASCADE,
    CONSTRAINT internships_department_fk FOREIGN KEY (department_id) REFERENCES departments (department_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE applications (
    application_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    internship_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    status ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
    employer_comments TEXT DEFAULT NULL,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    selected_at DATETIME DEFAULT NULL,
    selected_student_id INT UNSIGNED GENERATED ALWAYS AS (
        CASE WHEN selected_at IS NULL THEN NULL ELSE student_id END
    ) VIRTUAL,
    PRIMARY KEY (application_id),
    UNIQUE KEY applications_student_internship_unique (internship_id, student_id),
    UNIQUE KEY applications_one_selected_per_student (selected_student_id),
    KEY applications_student_status_idx (student_id, status),
    KEY applications_selection_idx (selected_at),
    CONSTRAINT applications_internship_fk FOREIGN KEY (internship_id) REFERENCES internships (internship_id) ON DELETE CASCADE,
    CONSTRAINT applications_student_fk FOREIGN KEY (student_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance (
    attendance_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    attendance_date DATE NOT NULL,
    check_in_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    check_out_at DATETIME DEFAULT NULL,
    hours_worked DECIMAL(5,2) DEFAULT NULL,
    location_note VARCHAR(255) DEFAULT NULL,
    status ENUM('submitted','verified','rejected') NOT NULL DEFAULT 'submitted',
    verified_by INT UNSIGNED DEFAULT NULL,
    verified_at DATETIME DEFAULT NULL,
    comments TEXT DEFAULT NULL,
    PRIMARY KEY (attendance_id),
    UNIQUE KEY attendance_application_date_unique (application_id, attendance_date),
    KEY attendance_student_date_idx (student_id, attendance_date),
    CONSTRAINT attendance_application_fk FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE,
    CONSTRAINT attendance_student_fk FOREIGN KEY (student_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT attendance_verifier_fk FOREIGN KEY (verified_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE logbooks (
    log_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    week_number SMALLINT UNSIGNED NOT NULL,
    activity_details TEXT NOT NULL,
    hours_worked DECIMAL(5,2) NOT NULL,
    evidence_path VARCHAR(255) NOT NULL,
    revision_number SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT UNSIGNED DEFAULT NULL,
    reviewed_at DATETIME DEFAULT NULL,
    comments TEXT DEFAULT NULL,
    PRIMARY KEY (log_id),
    UNIQUE KEY logbooks_application_week_unique (application_id, week_number),
    KEY logbooks_student_idx (student_id),
    CONSTRAINT logbooks_application_fk FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE,
    CONSTRAINT logbooks_student_fk FOREIGN KEY (student_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT logbooks_reviewer_fk FOREIGN KEY (reviewed_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE logbook_revisions (
    revision_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    log_id INT UNSIGNED NOT NULL,
    revision_number SMALLINT UNSIGNED NOT NULL,
    activity_details TEXT NOT NULL,
    hours_worked DECIMAL(5,2) NOT NULL,
    evidence_path VARCHAR(255) NOT NULL,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (revision_id),
    UNIQUE KEY logbook_revision_unique (log_id, revision_number),
    CONSTRAINT logbook_revisions_log_fk FOREIGN KEY (log_id) REFERENCES logbooks (log_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE supervisions (
    supervision_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    lecturer_id INT UNSIGNED NOT NULL,
    application_id INT UNSIGNED NOT NULL,
    assigned_by INT UNSIGNED NOT NULL,
    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (supervision_id),
    UNIQUE KEY supervision_assessor_application_unique (lecturer_id, application_id),
    KEY supervisions_application_idx (application_id),
    CONSTRAINT supervisions_assessor_fk FOREIGN KEY (lecturer_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT supervisions_application_fk FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE,
    CONSTRAINT supervisions_assigner_fk FOREIGN KEY (assigned_by) REFERENCES users (user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE visit_schedules (
    visit_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    supervision_id INT UNSIGNED NOT NULL,
    scheduled_at DATETIME NOT NULL,
    visit_mode ENUM('onsite','virtual') NOT NULL,
    meeting_details VARCHAR(500) DEFAULT NULL,
    status ENUM('scheduled','completed','cancelled') NOT NULL DEFAULT 'scheduled',
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (visit_id),
    KEY visit_schedule_time_idx (scheduled_at),
    CONSTRAINT visit_schedules_supervision_fk FOREIGN KEY (supervision_id) REFERENCES supervisions (supervision_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE evaluations (
    evaluation_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id INT UNSIGNED NOT NULL,
    evaluator_type ENUM('employer','lecturer') NOT NULL,
    evaluator_id INT UNSIGNED NOT NULL,
    punctuality TINYINT UNSIGNED NOT NULL,
    technical_skills TINYINT UNSIGNED NOT NULL,
    work_ethics TINYINT UNSIGNED NOT NULL,
    teamwork TINYINT UNSIGNED NOT NULL,
    total_score TINYINT UNSIGNED NOT NULL,
    percentage DECIMAL(5,2) NOT NULL,
    comments TEXT DEFAULT NULL,
    evaluated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (evaluation_id),
    UNIQUE KEY evaluation_by_evaluator_unique (application_id, evaluator_type, evaluator_id),
    CONSTRAINT evaluations_application_fk FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE,
    CONSTRAINT evaluations_evaluator_fk FOREIGN KEY (evaluator_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE department_signoffs (
    signoff_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    department_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    application_id INT UNSIGNED NOT NULL,
    coordinator_id INT UNSIGNED NOT NULL,
    verified_hours DECIMAL(7,2) NOT NULL,
    status ENUM('signed_off','returned') NOT NULL,
    comments TEXT DEFAULT NULL,
    signed_off_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (signoff_id),
    UNIQUE KEY department_student_signoff_unique (department_id, student_id, application_id),
    CONSTRAINT signoffs_department_fk FOREIGN KEY (department_id) REFERENCES departments (department_id) ON DELETE CASCADE,
    CONSTRAINT signoffs_student_fk FOREIGN KEY (student_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT signoffs_application_fk FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE,
    CONSTRAINT signoffs_coordinator_fk FOREIGN KEY (coordinator_id) REFERENCES users (user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE documents (
    document_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    document_type ENUM('resume','recommendation_letter','offer_letter','final_report') NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (document_id),
    KEY documents_user_idx (user_id),
    CONSTRAINT documents_user_fk FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(190) NOT NULL,
    code VARCHAR(6) NOT NULL,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY password_resets_email_idx (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
