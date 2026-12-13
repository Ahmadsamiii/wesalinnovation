-- محفل: جداول طلبات عروض الأسعار. نسخة للسجل من MAHFAL_SCHEMA في mahfal-core.php.
-- يُنشئها mahfalEnsureSchema() تلقائياً مع أول طلب، ولا يلزم تشغيل هذا الملف يدوياً.

CREATE TABLE IF NOT EXISTS mahfal_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ref VARCHAR(20) NOT NULL,
    token CHAR(32) NOT NULL,
    mode ENUM('package','custom') NOT NULL,
    pack VARCHAR(10) NOT NULL,
    items JSON NULL,
    params JSON NULL,
    requester_type ENUM('self','entity') NOT NULL,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    email VARCHAR(120) NOT NULL,
    entity_ar VARCHAR(120) NULL,
    entity_en VARCHAR(120) NULL,
    entity_city VARCHAR(60) NULL,
    entity_region VARCHAR(60) NULL,
    event_ar VARCHAR(150) NOT NULL,
    event_en VARCHAR(150) NULL,
    event_city VARCHAR(60) NOT NULL,
    event_region VARCHAR(60) NOT NULL,
    description TEXT NULL,
    lang ENUM('ar','en') NOT NULL DEFAULT 'ar',
    status ENUM('received','quoted','approved','declined') NOT NULL DEFAULT 'received',
    quote JSON NULL,
    decision_reason VARCHAR(20) NULL,
    decision_note VARCHAR(1000) NULL,
    decided_at DATETIME NULL,
    ip VARCHAR(45) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_mahfal_ref (ref),
    UNIQUE KEY uq_mahfal_token (token),
    KEY ix_mahfal_status (status),
    KEY ix_mahfal_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mahfal_files (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT NOT NULL,
    orig_name VARCHAR(160) NOT NULL,
    stored_name VARCHAR(80) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    size INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    KEY ix_mahfal_files_request (request_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
