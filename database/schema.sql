CREATE TABLE IF NOT EXISTS programs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    employee_id VARCHAR(20) NULL UNIQUE,
    student_id VARCHAR(20) NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(40) NOT NULL DEFAULT 'admin',
    program_id INT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    failed_login_attempts INT NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_program FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS teachers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_code VARCHAR(40) NOT NULL UNIQUE,
    full_name VARCHAR(120) NOT NULL,
    evaluation_subject_role VARCHAR(40) NOT NULL DEFAULT 'professor',
    program_id INT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_teachers_program FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS evaluation_periods (
    id INT AUTO_INCREMENT PRIMARY KEY,
    period_name VARCHAR(120) NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS evaluation_criteria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rater_role VARCHAR(40) NOT NULL,
    criterion_code VARCHAR(80) NOT NULL,
    criterion_label VARCHAR(160) NOT NULL,
    criterion_weight DECIMAL(5,2) NOT NULL,
    overall_weight DECIMAL(5,2) NOT NULL,
    UNIQUE KEY uniq_criteria_role_code (rater_role, criterion_code)
);

CREATE TABLE IF NOT EXISTS evaluation_submissions (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    period_id INT NOT NULL,
    rater_role VARCHAR(40) NOT NULL,
    rater_user_id INT NULL,
    anonymized_rater_hash CHAR(64) NULL,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_eval_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
    CONSTRAINT fk_eval_period FOREIGN KEY (period_id) REFERENCES evaluation_periods(id) ON DELETE CASCADE,
    CONSTRAINT fk_eval_rater_user FOREIGN KEY (rater_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS evaluation_scores (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    submission_id BIGINT NOT NULL,
    criterion_code VARCHAR(80) NOT NULL,
    score DECIMAL(5,2) NOT NULL,
    comment_text TEXT NULL,
    CONSTRAINT fk_score_submission FOREIGN KEY (submission_id) REFERENCES evaluation_submissions(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    actor_user_id INT NULL,
    action VARCHAR(120) NOT NULL,
    entity_type VARCHAR(80) NOT NULL,
    entity_id VARCHAR(80) NULL,
    ip_address VARCHAR(64) NULL,
    user_agent VARCHAR(255) NULL,
    details_json TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS email_reminders (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    recipient_user_id INT NOT NULL,
    reminder_type VARCHAR(80) NOT NULL,
    subject_line VARCHAR(180) NOT NULL,
    body_text TEXT NOT NULL,
    scheduled_at DATETIME NOT NULL,
    sent_at DATETIME NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reminder_user FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS password_reset_requests (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    email VARCHAR(190) NOT NULL,
    code_hash CHAR(64) NOT NULL,
    attempt_count INT NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    verified_at DATETIME NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_password_reset_user (user_id),
    KEY idx_password_reset_email (email),
    KEY idx_password_reset_expires (expires_at),
    CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS student_professor_enrollments (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    student_user_id INT NOT NULL,
    teacher_id INT NOT NULL,
    subject_code VARCHAR(40) NOT NULL DEFAULT '',
    subject_name VARCHAR(120) NULL,
    subject_unit DECIMAL(4,1) NULL,
    section_name VARCHAR(80) NULL,
    sched_id VARCHAR(20) NOT NULL DEFAULT '',
    schedule_text VARCHAR(160) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_enroll_student (student_user_id),
    KEY idx_enroll_teacher (teacher_id),
    UNIQUE KEY uniq_student_teacher_subject (student_user_id, teacher_id, subject_code, sched_id),
    CONSTRAINT fk_enroll_student FOREIGN KEY (student_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_enroll_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS hr_final_reviews (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    target_teacher_id INT NOT NULL,
    period_id INT NOT NULL,
    hr_user_id INT NOT NULL,
    base_dean_avg DECIMAL(5,2) NOT NULL DEFAULT 0,
    final_score DECIMAL(5,2) NULL,
    decision VARCHAR(30) NOT NULL DEFAULT 'for_review',
    remarks TEXT NULL,
    finalized_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_hr_review_target_period (target_teacher_id, period_id),
    CONSTRAINT fk_hr_review_target FOREIGN KEY (target_teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_review_period FOREIGN KEY (period_id) REFERENCES evaluation_periods(id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_review_user FOREIGN KEY (hr_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS evaluation_comments (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    submission_id BIGINT NOT NULL,
    comment_type VARCHAR(40) NOT NULL,
    comment_text TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_eval_comments_submission (submission_id),
    CONSTRAINT fk_eval_comment_submission FOREIGN KEY (submission_id) REFERENCES evaluation_submissions(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS ai_insights (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    period_id INT NOT NULL,
    source_engine VARCHAR(40) NOT NULL DEFAULT 'rules',
    model_name VARCHAR(120) NULL,
    prompt_version VARCHAR(30) NOT NULL DEFAULT 'v1',
    summary_text MEDIUMTEXT NOT NULL,
    strengths_text TEXT NULL,
    concerns_text TEXT NULL,
    recommendations_text TEXT NULL,
    input_snapshot_json MEDIUMTEXT NULL,
    generated_at DATETIME NOT NULL,
    generated_by_user_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_ai_insight_teacher_period (teacher_id, period_id),
    KEY idx_ai_period (period_id),
    CONSTRAINT fk_ai_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_period FOREIGN KEY (period_id) REFERENCES evaluation_periods(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_user FOREIGN KEY (generated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);
