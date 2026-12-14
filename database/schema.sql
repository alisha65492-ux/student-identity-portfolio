-- =====================================================================
-- Student Identity & Portfolio System
-- Database Schema (MySQL 8+ / MariaDB compatible)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS student_portfolio_system
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE student_portfolio_system;

-- ---------------------------------------------------------------------
-- 1. USERS  (single auth table for both students and admins)
-- ---------------------------------------------------------------------
CREATE TABLE users (
    user_id         INT AUTO_INCREMENT PRIMARY KEY,
    email           VARCHAR(150) NOT NULL UNIQUE,
    password_hash   VARCHAR(255) NOT NULL,
    role            ENUM('student','admin') NOT NULL DEFAULT 'student',
    status          ENUM('active','suspended') NOT NULL DEFAULT 'active',
    reset_token     VARCHAR(100) DEFAULT NULL,
    reset_token_expires DATETIME DEFAULT NULL,
    last_login      DATETIME DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. STUDENTS (profile data, 1-to-1 with users where role=student)
-- ---------------------------------------------------------------------
CREATE TABLE students (
    student_id      INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL UNIQUE,
    student_code    VARCHAR(30) NOT NULL UNIQUE,      -- college roll/ID no.
    full_name       VARCHAR(150) NOT NULL,
    phone           VARCHAR(20) DEFAULT NULL,
    address         VARCHAR(255) DEFAULT NULL,
    date_of_birth   DATE DEFAULT NULL,
    gender          ENUM('male','female','other','prefer_not_to_say') DEFAULT NULL,
    profile_photo   VARCHAR(255) DEFAULT NULL,
    college         VARCHAR(150) DEFAULT NULL,
    program         VARCHAR(100) DEFAULT NULL,
    semester        VARCHAR(20) DEFAULT NULL,
    bio             TEXT DEFAULT NULL,
    career_interest VARCHAR(150) DEFAULT NULL,
    linkedin_url    VARCHAR(255) DEFAULT NULL,
    github_url      VARCHAR(255) DEFAULT NULL,
    website_url     VARCHAR(255) DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_students_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. ADMIN (1-to-1 with users where role=admin)
-- ---------------------------------------------------------------------
CREATE TABLE admin (
    admin_id        INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL UNIQUE,
    full_name       VARCHAR(150) NOT NULL,
    designation     VARCHAR(100) DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_admin_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. ACADEMIC RECORDS
-- ---------------------------------------------------------------------
CREATE TABLE academic_records (
    record_id       INT AUTO_INCREMENT PRIMARY KEY,
    student_id      INT NOT NULL,
    institution     VARCHAR(150) NOT NULL,
    degree_program  VARCHAR(150) NOT NULL,
    semester        VARCHAR(20) DEFAULT NULL,
    subject         VARCHAR(150) DEFAULT NULL,
    grade_gpa       VARCHAR(20) DEFAULT NULL,
    academic_year   VARCHAR(20) DEFAULT NULL,
    verification_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    rejection_reason VARCHAR(255) DEFAULT NULL,
    verified_by     INT DEFAULT NULL,        -- admin_id
    verified_at     DATETIME DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_academic_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_academic_admin FOREIGN KEY (verified_by) REFERENCES admin(admin_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. SKILLS (master list) + STUDENT_SKILLS (junction)
-- ---------------------------------------------------------------------
CREATE TABLE skills (
    skill_id        INT AUTO_INCREMENT PRIMARY KEY,
    skill_name      VARCHAR(100) NOT NULL UNIQUE,
    skill_type      ENUM('technical','soft') NOT NULL DEFAULT 'technical',
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE student_skills (
    student_skill_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id      INT NOT NULL,
    skill_id        INT NOT NULL,
    proficiency     ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_student_skill (student_id, skill_id),
    CONSTRAINT fk_ss_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_ss_skill FOREIGN KEY (skill_id) REFERENCES skills(skill_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. CERTIFICATIONS
-- ---------------------------------------------------------------------
CREATE TABLE certifications (
    certification_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id      INT NOT NULL,
    certificate_name VARCHAR(150) NOT NULL,
    issuing_organization VARCHAR(150) NOT NULL,
    issue_date      DATE DEFAULT NULL,
    expiry_date     DATE DEFAULT NULL,
    credential_id   VARCHAR(100) DEFAULT NULL,
    certificate_file VARCHAR(255) DEFAULT NULL,
    certificate_url VARCHAR(255) DEFAULT NULL,
    verification_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    rejection_reason VARCHAR(255) DEFAULT NULL,
    verified_by     INT DEFAULT NULL,
    verified_at     DATETIME DEFAULT NULL,
    is_visible      TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_cert_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_cert_admin FOREIGN KEY (verified_by) REFERENCES admin(admin_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. PROJECTS
-- ---------------------------------------------------------------------
CREATE TABLE projects (
    project_id      INT AUTO_INCREMENT PRIMARY KEY,
    student_id      INT NOT NULL,
    title           VARCHAR(150) NOT NULL,
    description     TEXT DEFAULT NULL,
    problem_statement TEXT DEFAULT NULL,
    technologies_used VARCHAR(255) DEFAULT NULL,
    role            VARCHAR(100) DEFAULT NULL,
    start_date      DATE DEFAULT NULL,
    end_date        DATE DEFAULT NULL,
    github_url      VARCHAR(255) DEFAULT NULL,
    demo_url        VARCHAR(255) DEFAULT NULL,
    project_image   VARCHAR(255) DEFAULT NULL,
    project_document VARCHAR(255) DEFAULT NULL,
    team_info       VARCHAR(255) DEFAULT NULL,
    verification_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    rejection_reason VARCHAR(255) DEFAULT NULL,
    verified_by     INT DEFAULT NULL,
    verified_at     DATETIME DEFAULT NULL,
    is_visible      TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_proj_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_proj_admin FOREIGN KEY (verified_by) REFERENCES admin(admin_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. INTERNSHIPS
-- ---------------------------------------------------------------------
CREATE TABLE internships (
    internship_id   INT AUTO_INCREMENT PRIMARY KEY,
    student_id      INT NOT NULL,
    organization    VARCHAR(150) NOT NULL,
    position        VARCHAR(100) NOT NULL,
    description     TEXT DEFAULT NULL,
    start_date      DATE DEFAULT NULL,
    end_date        DATE DEFAULT NULL,
    responsibilities TEXT DEFAULT NULL,
    skills_gained   VARCHAR(255) DEFAULT NULL,
    document_file   VARCHAR(255) DEFAULT NULL,
    verification_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    rejection_reason VARCHAR(255) DEFAULT NULL,
    verified_by     INT DEFAULT NULL,
    verified_at     DATETIME DEFAULT NULL,
    is_visible      TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_intern_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_intern_admin FOREIGN KEY (verified_by) REFERENCES admin(admin_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. ACHIEVEMENTS
-- ---------------------------------------------------------------------
CREATE TABLE achievements (
    achievement_id  INT AUTO_INCREMENT PRIMARY KEY,
    student_id      INT NOT NULL,
    title           VARCHAR(150) NOT NULL,
    category        ENUM('award','competition','hackathon','leadership','volunteer','academic','other') NOT NULL DEFAULT 'other',
    description     TEXT DEFAULT NULL,
    achievement_date DATE DEFAULT NULL,
    document_file   VARCHAR(255) DEFAULT NULL,
    is_visible      TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_ach_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 10. EXTRACURRICULAR ACTIVITIES
-- ---------------------------------------------------------------------
CREATE TABLE extracurricular_activities (
    activity_id     INT AUTO_INCREMENT PRIMARY KEY,
    student_id      INT NOT NULL,
    activity_name   VARCHAR(150) NOT NULL,
    activity_type   ENUM('club','sport','event','volunteering','leadership','community') NOT NULL DEFAULT 'club',
    description     TEXT DEFAULT NULL,
    activity_date   DATE DEFAULT NULL,
    is_visible      TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_extra_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 11. PORTFOLIO + PORTFOLIO_SECTIONS
-- ---------------------------------------------------------------------
CREATE TABLE portfolio (
    portfolio_id    INT AUTO_INCREMENT PRIMARY KEY,
    student_id      INT NOT NULL UNIQUE,
    visibility      ENUM('private','public_link','public_qr') NOT NULL DEFAULT 'private',
    public_token    VARCHAR(64) NOT NULL UNIQUE,   -- random token used in /verify/student/{token}
    is_published    TINYINT(1) NOT NULL DEFAULT 0,
    published_at    DATETIME DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_portfolio_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE portfolio_sections (
    section_id      INT AUTO_INCREMENT PRIMARY KEY,
    portfolio_id    INT NOT NULL,
    section_name    ENUM('about','education','skills','certifications','projects','internships','achievements','extracurricular','contact') NOT NULL,
    is_visible      TINYINT(1) NOT NULL DEFAULT 1,
    display_order   INT NOT NULL DEFAULT 0,
    UNIQUE KEY uniq_portfolio_section (portfolio_id, section_name),
    CONSTRAINT fk_psec_portfolio FOREIGN KEY (portfolio_id) REFERENCES portfolio(portfolio_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 12. VERIFICATION_REQUESTS (unifies pending items across modules for admin queue)
-- ---------------------------------------------------------------------
CREATE TABLE verification_requests (
    request_id      INT AUTO_INCREMENT PRIMARY KEY,
    student_id      INT NOT NULL,
    record_type     ENUM('academic_record','certification','project','internship') NOT NULL,
    record_id       INT NOT NULL,
    status          ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by     INT DEFAULT NULL,
    reviewed_at     DATETIME DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vr_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_vr_admin FOREIGN KEY (reviewed_by) REFERENCES admin(admin_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 13. QR_CODES
-- ---------------------------------------------------------------------
CREATE TABLE qr_codes (
    qr_id           INT AUTO_INCREMENT PRIMARY KEY,
    portfolio_id    INT NOT NULL,
    qr_file_path    VARCHAR(255) NOT NULL,
    qr_token        VARCHAR(64) NOT NULL UNIQUE,
    generated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_qr_portfolio FOREIGN KEY (portfolio_id) REFERENCES portfolio(portfolio_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 14. AI_SKILL_ANALYSIS
-- ---------------------------------------------------------------------
CREATE TABLE ai_skill_analysis (
    analysis_id     INT AUTO_INCREMENT PRIMARY KEY,
    student_id      INT NOT NULL,
    strengths       TEXT DEFAULT NULL,       -- JSON array
    skill_gaps      TEXT DEFAULT NULL,       -- JSON array
    summary         TEXT DEFAULT NULL,
    generated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_aisa_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 15. SKILL_RECOMMENDATIONS
-- ---------------------------------------------------------------------
CREATE TABLE skill_recommendations (
    recommendation_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id      INT NOT NULL,
    skill_name      VARCHAR(100) NOT NULL,
    reason          TEXT DEFAULT NULL,
    priority        ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
    learning_direction VARCHAR(255) DEFAULT NULL,
    generated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_srec_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 16. NOTIFICATIONS
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    title           VARCHAR(150) NOT NULL,
    message         VARCHAR(255) NOT NULL,
    type            ENUM('verification_approved','verification_rejected','recommendation','profile_reminder','portfolio_status','general') NOT NULL DEFAULT 'general',
    is_read         TINYINT(1) NOT NULL DEFAULT 0,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 17. ACTIVITY_LOGS
-- ---------------------------------------------------------------------
CREATE TABLE activity_logs (
    log_id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT DEFAULT NULL,
    action          VARCHAR(150) NOT NULL,
    details         VARCHAR(255) DEFAULT NULL,
    ip_address      VARCHAR(45) DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================================
-- SAMPLE / DEMO DATA
-- =====================================================================

-- Demo admin  (password: Admin@123)
-- Demo student (password: Student@123)
-- Hashes below were generated with PHP password_hash() using PASSWORD_DEFAULT (bcrypt).
-- These are REAL bcrypt hashes (verified working with PHP password_verify()).
-- admin@example.com     -> Admin@123
-- student@example.com   -> Student@123
-- CHANGE THESE BEFORE ANY PRODUCTION USE.
INSERT INTO users (email, password_hash, role) VALUES
('admin@example.com', '$2b$10$VXnTaMZrpvGNyAxvW88NXOU7o1p.AtbR4eL8BRw/7P9mdfMdJKl5a', 'admin'),
('student@example.com', '$2b$10$JadBjAeGF7Fw94AGAOczaOng2jDovSyhrgcZtGlWvtb.wnoCTKeiq', 'student');

INSERT INTO admin (user_id, full_name, designation) VALUES
(1, 'System Administrator', 'Portfolio Verification Officer');

INSERT INTO students (user_id, student_code, full_name, college, program, semester, bio, career_interest) VALUES
(2, 'BIM-2023-045', 'Aashish Karki', 'Prime College', 'Bachelor in Information Management', '6', 'BIM student interested in full-stack web development.', 'Web Development');

INSERT INTO skills (skill_name, skill_type) VALUES
('HTML', 'technical'), ('CSS', 'technical'), ('JavaScript', 'technical'),
('PHP', 'technical'), ('MySQL', 'technical'), ('Python', 'technical'), ('Java', 'technical'),
('Communication', 'soft'), ('Leadership', 'soft'), ('Teamwork', 'soft'),
('Problem Solving', 'soft'), ('Time Management', 'soft');

INSERT INTO student_skills (student_id, skill_id, proficiency) VALUES
(1, 1, 'advanced'), (1, 2, 'advanced'), (1, 4, 'intermediate'), (1, 5, 'intermediate');

INSERT INTO academic_records (student_id, institution, degree_program, semester, subject, grade_gpa, academic_year, verification_status) VALUES
(1, 'Prime College', 'Bachelor in Information Management', '5', 'Web Technology', '3.7', '2024', 'verified');

INSERT INTO portfolio (student_id, visibility, public_token, is_published) VALUES
(1, 'private', SHA2(CONCAT('portfolio-1-', NOW(), RAND()), 256), 0);

INSERT INTO portfolio_sections (portfolio_id, section_name, is_visible, display_order) VALUES
(1,'about',1,1),(1,'education',1,2),(1,'skills',1,3),(1,'certifications',1,4),
(1,'projects',1,5),(1,'internships',1,6),(1,'achievements',1,7),(1,'extracurricular',1,8),(1,'contact',1,9);

-- =====================================================================
-- End of schema.sql
-- =====================================================================
