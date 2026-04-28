<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

function db(): PDO
{
    static $pdo = null;
    static $initialized = false;

    if ($pdo instanceof PDO) {
        if (!$initialized) {
            ensurePlatformSchema($pdo);
            $initialized = true;
        }
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', DB_HOST, DB_PORT);

    try {
        $pdo = new PDO(
            $dsn . ';dbname=' . DB_NAME,
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    } catch (PDOException $e) {
        // Create the database and apply schema automatically on first run.
        if ((int) $e->getCode() === 1049) {
            initializeDatabaseOnFirstRun($dsn);
            $pdo = new PDO(
                $dsn . ';dbname=' . DB_NAME,
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );
        } else {
            throw $e;
        }
    }

    ensurePlatformSchema($pdo);
    $initialized = true;

    return $pdo;
}

function initializeDatabaseOnFirstRun(string $dsn): void
{
    $serverPdo = new PDO(
        $dsn,
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $serverPdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

    $schemaPath = dirname(__DIR__, 2) . '/database/schema.sql';
    if (!file_exists($schemaPath)) {
        return;
    }

    $schemaSql = file_get_contents($schemaPath);
    if ($schemaSql === false) {
        return;
    }

    $databasePdo = new PDO(
        $dsn . ';dbname=' . DB_NAME,
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    foreach (splitSqlStatements($schemaSql) as $statement) {
        $trimmed = trim($statement);
        if ($trimmed === '') {
            continue;
        }
        $databasePdo->exec($trimmed);
    }

}

function splitSqlStatements(string $sql): array
{
    $lines = preg_split('/\R/', $sql) ?: [];
    $cleaned = [];

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue;
        }
        $cleaned[] = $line;
    }

    $joined = implode("\n", $cleaned);
    return preg_split('/;\s*\n/', $joined) ?: [];
}

function ensurePlatformSchema(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS programs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL UNIQUE,
            name VARCHAR(150) NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            full_name VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            employee_id VARCHAR(20) NULL UNIQUE,
            student_id VARCHAR(20) NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(40) NOT NULL DEFAULT "admin",
            program_id INT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            failed_login_attempts INT NOT NULL DEFAULT 0,
            locked_until DATETIME NULL,
            must_change_password TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_users_program FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE SET NULL
        )'
    );

    ensureUsersTableColumns($pdo);

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS teachers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            teacher_code VARCHAR(40) NOT NULL UNIQUE,
            full_name VARCHAR(120) NOT NULL,
            evaluation_subject_role VARCHAR(40) NOT NULL DEFAULT "professor",
            program_id INT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_teachers_program FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE SET NULL
        )'
    );

    ensureTeachersTableColumns($pdo);

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS evaluation_periods (
            id INT AUTO_INCREMENT PRIMARY KEY,
            period_name VARCHAR(120) NOT NULL,
            starts_at DATETIME NOT NULL,
            ends_at DATETIME NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS evaluation_criteria (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rater_role VARCHAR(40) NOT NULL,
            criterion_code VARCHAR(80) NOT NULL,
            criterion_label VARCHAR(160) NOT NULL,
            criterion_weight DECIMAL(5,2) NOT NULL,
            overall_weight DECIMAL(5,2) NOT NULL,
            UNIQUE KEY uniq_criteria_role_code (rater_role, criterion_code)
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS evaluation_submissions (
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
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS evaluation_scores (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            submission_id BIGINT NOT NULL,
            criterion_code VARCHAR(80) NOT NULL,
            score DECIMAL(5,2) NOT NULL,
            comment_text TEXT NULL,
            CONSTRAINT fk_score_submission FOREIGN KEY (submission_id) REFERENCES evaluation_submissions(id) ON DELETE CASCADE
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS audit_logs (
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
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS email_reminders (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            recipient_user_id INT NOT NULL,
            reminder_type VARCHAR(80) NOT NULL,
            subject_line VARCHAR(180) NOT NULL,
            body_text TEXT NOT NULL,
            scheduled_at DATETIME NOT NULL,
            sent_at DATETIME NULL,
            status VARCHAR(30) NOT NULL DEFAULT "pending",
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_reminder_user FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS password_reset_requests (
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
        )'
    );

    ensurePasswordResetTableColumns($pdo);

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS system_settings (
            setting_key VARCHAR(80) PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS student_professor_enrollments (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            student_user_id INT NOT NULL,
            teacher_id INT NOT NULL,
            subject_code VARCHAR(40) NOT NULL DEFAULT "",
            subject_name VARCHAR(120) NULL,
            subject_unit DECIMAL(4,1) NULL,
            section_name VARCHAR(80) NULL,
            sched_id VARCHAR(20) NOT NULL DEFAULT "",
            schedule_text VARCHAR(160) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_enroll_student (student_user_id),
            KEY idx_enroll_teacher (teacher_id),
            UNIQUE KEY uniq_student_teacher_subject (student_user_id, teacher_id, subject_code, sched_id),
            CONSTRAINT fk_enroll_student FOREIGN KEY (student_user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_enroll_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE
        )'
    );

    ensureStudentEnrollmentTableColumns($pdo);

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS hr_final_reviews (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            target_teacher_id INT NOT NULL,
            period_id INT NOT NULL,
            hr_user_id INT NOT NULL,
            base_dean_avg DECIMAL(5,2) NOT NULL DEFAULT 0,
            final_score DECIMAL(5,2) NULL,
            decision VARCHAR(30) NOT NULL DEFAULT "for_review",
            remarks TEXT NULL,
            finalized_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_hr_review_target_period (target_teacher_id, period_id),
            CONSTRAINT fk_hr_review_target FOREIGN KEY (target_teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
            CONSTRAINT fk_hr_review_period FOREIGN KEY (period_id) REFERENCES evaluation_periods(id) ON DELETE CASCADE,
            CONSTRAINT fk_hr_review_user FOREIGN KEY (hr_user_id) REFERENCES users(id) ON DELETE CASCADE
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS evaluation_comments (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            submission_id BIGINT NOT NULL,
            comment_type VARCHAR(40) NOT NULL,
            comment_text TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_eval_comments_submission (submission_id),
            CONSTRAINT fk_eval_comment_submission FOREIGN KEY (submission_id) REFERENCES evaluation_submissions(id) ON DELETE CASCADE
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS ai_insights (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            teacher_id INT NOT NULL,
            period_id INT NOT NULL,
            source_engine VARCHAR(40) NOT NULL DEFAULT "rules",
            model_name VARCHAR(120) NULL,
            prompt_version VARCHAR(30) NOT NULL DEFAULT "v1",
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
        )'
    );

    ensureProgramCodeAndNamePatches($pdo);

}

function ensureUsersTableColumns(PDO $pdo): void
{
    // Legacy-safe migrations: add missing columns when upgrading an existing database.
    $columnPatches = [
        'employee_id' => 'ALTER TABLE users ADD COLUMN employee_id VARCHAR(20) NULL AFTER email',
        'student_id' => 'ALTER TABLE users ADD COLUMN student_id VARCHAR(20) NULL AFTER employee_id',
        'program_id' => 'ALTER TABLE users ADD COLUMN program_id INT NULL AFTER role',
        'is_active' => 'ALTER TABLE users ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER program_id',
        'failed_login_attempts' => 'ALTER TABLE users ADD COLUMN failed_login_attempts INT NOT NULL DEFAULT 0 AFTER is_active',
        'locked_until' => 'ALTER TABLE users ADD COLUMN locked_until DATETIME NULL AFTER failed_login_attempts',
        'must_change_password' => 'ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER locked_until',
    ];

    foreach ($columnPatches as $column => $sql) {
        if (!tableHasColumn($pdo, 'users', $column)) {
            $pdo->exec($sql);
        }
    }

    ensureUniqueIndex($pdo, 'users', 'uniq_users_employee_id', 'employee_id');
    ensureUniqueIndex($pdo, 'users', 'uniq_users_student_id', 'student_id');

    // HR/Registrar/Admin/Superadmin should never be tied to a single program scope.
    $pdo->exec("UPDATE users SET program_id = NULL WHERE role IN ('hr', 'registrar', 'admin', 'superadmin') AND program_id IS NOT NULL");
}

function ensureTeachersTableColumns(PDO $pdo): void
{
    $columnPatches = [
        'evaluation_subject_role' => 'ALTER TABLE teachers ADD COLUMN evaluation_subject_role VARCHAR(40) NOT NULL DEFAULT "professor" AFTER full_name',
    ];

    foreach ($columnPatches as $column => $sql) {
        if (!tableHasColumn($pdo, 'teachers', $column)) {
            $pdo->exec($sql);
        }
    }
}

function ensureStudentEnrollmentTableColumns(PDO $pdo): void
{
    if (!tableHasColumn($pdo, 'student_professor_enrollments', 'subject_code')) {
        return;
    }

    if (!tableHasColumn($pdo, 'student_professor_enrollments', 'subject_unit')) {
        $pdo->exec('ALTER TABLE student_professor_enrollments ADD COLUMN subject_unit DECIMAL(4,1) NULL AFTER subject_name');
    }

    if (!tableHasColumn($pdo, 'student_professor_enrollments', 'section_name')) {
        $pdo->exec('ALTER TABLE student_professor_enrollments ADD COLUMN section_name VARCHAR(80) NULL AFTER subject_unit');
    }

    if (!tableHasColumn($pdo, 'student_professor_enrollments', 'sched_id')) {
        $pdo->exec('ALTER TABLE student_professor_enrollments ADD COLUMN sched_id VARCHAR(20) NOT NULL DEFAULT "" AFTER section_name');
    }

    if (!tableHasColumn($pdo, 'student_professor_enrollments', 'schedule_text')) {
        $pdo->exec('ALTER TABLE student_professor_enrollments ADD COLUMN schedule_text VARCHAR(160) NULL AFTER sched_id');
    }

    $pdo->exec('UPDATE student_professor_enrollments SET subject_code = "" WHERE subject_code IS NULL');
    $pdo->exec('ALTER TABLE student_professor_enrollments MODIFY subject_code VARCHAR(40) NOT NULL DEFAULT ""');
    $pdo->exec('UPDATE student_professor_enrollments SET sched_id = "" WHERE sched_id IS NULL');
    $pdo->exec('ALTER TABLE student_professor_enrollments MODIFY sched_id VARCHAR(20) NOT NULL DEFAULT ""');
    ensureRegularIndex($pdo, 'student_professor_enrollments', 'idx_enroll_student', 'student_user_id');
    ensureRegularIndex($pdo, 'student_professor_enrollments', 'idx_enroll_teacher', 'teacher_id');

    if (tableHasIndex($pdo, 'student_professor_enrollments', 'uniq_student_teacher_subject')) {
        $hasSchedInUnique = tableIndexHasColumn($pdo, 'student_professor_enrollments', 'uniq_student_teacher_subject', 'sched_id');
        if (!$hasSchedInUnique) {
            $pdo->exec('ALTER TABLE student_professor_enrollments DROP INDEX uniq_student_teacher_subject');
            $pdo->exec('ALTER TABLE student_professor_enrollments ADD UNIQUE KEY uniq_student_teacher_subject (student_user_id, teacher_id, subject_code, sched_id)');
        }
    } else {
        $pdo->exec('ALTER TABLE student_professor_enrollments ADD UNIQUE KEY uniq_student_teacher_subject (student_user_id, teacher_id, subject_code, sched_id)');
    }
}

function ensurePasswordResetTableColumns(PDO $pdo): void
{
    if (!tableHasColumn($pdo, 'password_reset_requests', 'id')) {
        return;
    }

    $columnPatches = [
        'user_id' => 'ALTER TABLE password_reset_requests ADD COLUMN user_id INT NOT NULL AFTER id',
        'email' => 'ALTER TABLE password_reset_requests ADD COLUMN email VARCHAR(190) NOT NULL AFTER user_id',
        'code_hash' => 'ALTER TABLE password_reset_requests ADD COLUMN code_hash CHAR(64) NOT NULL AFTER email',
        'attempt_count' => 'ALTER TABLE password_reset_requests ADD COLUMN attempt_count INT NOT NULL DEFAULT 0 AFTER code_hash',
        'expires_at' => 'ALTER TABLE password_reset_requests ADD COLUMN expires_at DATETIME NOT NULL AFTER attempt_count',
        'verified_at' => 'ALTER TABLE password_reset_requests ADD COLUMN verified_at DATETIME NULL AFTER expires_at',
        'used_at' => 'ALTER TABLE password_reset_requests ADD COLUMN used_at DATETIME NULL AFTER verified_at',
        'created_at' => 'ALTER TABLE password_reset_requests ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER used_at',
    ];

    foreach ($columnPatches as $column => $sql) {
        if (!tableHasColumn($pdo, 'password_reset_requests', $column)) {
            $pdo->exec($sql);
        }
    }

    ensureRegularIndex($pdo, 'password_reset_requests', 'idx_password_reset_user', 'user_id');
    ensureRegularIndex($pdo, 'password_reset_requests', 'idx_password_reset_email', 'email');
    ensureRegularIndex($pdo, 'password_reset_requests', 'idx_password_reset_expires', 'expires_at');
}

function ensureProgramCodeAndNamePatches(PDO $pdo): void
{
    if (!tableHasColumn($pdo, 'programs', 'code')) {
        return;
    }

    $startedTransaction = false;
    try {
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTransaction = true;
        }

        $findByCode = $pdo->prepare('SELECT id FROM programs WHERE code = :code LIMIT 1');

        $findByCode->execute(['code' => 'COCS']);
        $cocs = $findByCode->fetch();
        $cocsId = $cocs ? (int) ($cocs['id'] ?? 0) : 0;

        $findByCode->execute(['code' => 'CCS']);
        $ccs = $findByCode->fetch();
        $ccsId = $ccs ? (int) ($ccs['id'] ?? 0) : 0;

        if ($cocsId > 0) {
            if ($ccsId > 0 && $ccsId !== $cocsId) {
                $pdo->prepare('UPDATE users SET program_id = :to_id WHERE program_id = :from_id')->execute([
                    'to_id' => $ccsId,
                    'from_id' => $cocsId,
                ]);
                $pdo->prepare('UPDATE teachers SET program_id = :to_id WHERE program_id = :from_id')->execute([
                    'to_id' => $ccsId,
                    'from_id' => $cocsId,
                ]);
                $pdo->prepare('DELETE FROM programs WHERE id = :id')->execute(['id' => $cocsId]);
            } else {
                $pdo->prepare('UPDATE programs SET code = :code, name = :name WHERE id = :id')->execute([
                    'code' => 'CCS',
                    'name' => 'College of Computer Studies',
                    'id' => $cocsId,
                ]);
            }
        }

        $pdo->prepare('UPDATE programs SET name = :name WHERE code = :code')->execute([
            'name' => 'College of Education',
            'code' => 'COE',
        ]);

        $pdo->prepare('UPDATE programs SET name = :name WHERE code = :code')->execute([
            'name' => 'College of Computer Studies',
            'code' => 'CCS',
        ]);

        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

function tableHasColumn(PDO $pdo, string $table, string $column): bool
{
    $sql = 'SELECT COUNT(*) AS c
            FROM information_schema.columns
            WHERE table_schema = :schema
              AND table_name = :table
              AND column_name = :column';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'schema' => DB_NAME,
        'table' => $table,
        'column' => $column,
    ]);

    $row = $stmt->fetch();
    return (int) ($row['c'] ?? 0) > 0;
}

function ensureUniqueIndex(PDO $pdo, string $table, string $indexName, string $column): void
{
    if (tableHasIndex($pdo, $table, $indexName) || tableHasUniqueIndexOnColumn($pdo, $table, $column)) {
        return;
    }

    $pdo->exec(sprintf('ALTER TABLE %s ADD UNIQUE INDEX %s (%s)', $table, $indexName, $column));
}

function ensureRegularIndex(PDO $pdo, string $table, string $indexName, string $column): void
{
    if (tableHasIndex($pdo, $table, $indexName)) {
        return;
    }

    $pdo->exec(sprintf('ALTER TABLE %s ADD INDEX %s (%s)', $table, $indexName, $column));
}

function tableHasUniqueIndexOnColumn(PDO $pdo, string $table, string $column): bool
{
    $sql = 'SELECT COUNT(*) AS c
            FROM information_schema.statistics
            WHERE table_schema = :schema
              AND table_name = :table
              AND column_name = :column
              AND non_unique = 0';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'schema' => DB_NAME,
        'table' => $table,
        'column' => $column,
    ]);

    $row = $stmt->fetch();
    return (int) ($row['c'] ?? 0) > 0;
}

function tableHasIndex(PDO $pdo, string $table, string $indexName): bool
{
    $sql = 'SELECT COUNT(*) AS c
            FROM information_schema.statistics
            WHERE table_schema = :schema
              AND table_name = :table
              AND index_name = :index_name';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'schema' => DB_NAME,
        'table' => $table,
        'index_name' => $indexName,
    ]);

    $row = $stmt->fetch();
    return (int) ($row['c'] ?? 0) > 0;
}

function tableIndexHasColumn(PDO $pdo, string $table, string $indexName, string $column): bool
{
    $sql = 'SELECT COUNT(*) AS c
            FROM information_schema.statistics
            WHERE table_schema = :schema
              AND table_name = :table
              AND index_name = :index_name
              AND column_name = :column';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'schema' => DB_NAME,
        'table' => $table,
        'index_name' => $indexName,
        'column' => $column,
    ]);

    $row = $stmt->fetch();
    return (int) ($row['c'] ?? 0) > 0;
}

