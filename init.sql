-- MetaMotion의 새 데이터베이스를 선택한 뒤 실행하세요.
-- 기존 테이블이나 데이터를 수정하지 않으며, 관리자 계정은 CLI에서 생성합니다.

CREATE TABLE IF NOT EXISTS admin_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hero_slides (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slide_order INT NOT NULL,
    title_ko VARCHAR(255) DEFAULT '',
    title_en VARCHAR(255) DEFAULT '',
    title_cn VARCHAR(255) DEFAULT '',
    description_ko TEXT,
    description_en TEXT,
    description_cn TEXT,
    image_url_ko TEXT,
    image_url_en TEXT,
    image_url_cn TEXT,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_hero_slide_order (slide_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS solution_slides (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slide_order INT NOT NULL,
    title_ko VARCHAR(255) DEFAULT '',
    title_en VARCHAR(255) DEFAULT '',
    title_cn VARCHAR(255) DEFAULT '',
    description_ko TEXT,
    description_en TEXT,
    description_cn TEXT,
    image_url_ko TEXT,
    image_url_en TEXT,
    image_url_cn TEXT,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_solution_slide_order (slide_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS avatar_slides (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slide_order INT NOT NULL,
    title_ko VARCHAR(255) DEFAULT '',
    title_en VARCHAR(255) DEFAULT '',
    title_cn VARCHAR(255) DEFAULT '',
    description_ko TEXT,
    description_en TEXT,
    description_cn TEXT,
    image_url_ko TEXT,
    image_url_en TEXT,
    image_url_cn TEXT,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_avatar_slide_order (slide_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS content_slides (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slide_order INT NOT NULL,
    title_ko VARCHAR(255) DEFAULT '',
    title_en VARCHAR(255) DEFAULT '',
    title_cn VARCHAR(255) DEFAULT '',
    description_ko TEXT,
    description_en TEXT,
    description_cn TEXT,
    image_url_ko TEXT,
    image_url_en TEXT,
    image_url_cn TEXT,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_content_slide_order (slide_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS saas_slides (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slide_order INT NOT NULL,
    title_ko VARCHAR(255) DEFAULT '',
    title_en VARCHAR(255) DEFAULT '',
    title_cn VARCHAR(255) DEFAULT '',
    description_ko TEXT,
    description_en TEXT,
    description_cn TEXT,
    image_url_ko TEXT,
    image_url_en TEXT,
    image_url_cn TEXT,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_saas_slide_order (slide_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS problem_slides (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slide_order INT NOT NULL,
    title_ko VARCHAR(255) DEFAULT '',
    title_en VARCHAR(255) DEFAULT '',
    title_cn VARCHAR(255) DEFAULT '',
    description_ko TEXT,
    description_en TEXT,
    description_cn TEXT,
    image_url_ko TEXT,
    image_url_en TEXT,
    image_url_cn TEXT,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_problem_slide_order (slide_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS section_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    section_key VARCHAR(191) NOT NULL,
    title_ko VARCHAR(255) DEFAULT '',
    title_en VARCHAR(255) DEFAULT '',
    title_cn VARCHAR(255) DEFAULT '',
    description_ko TEXT,
    description_en TEXT,
    description_cn TEXT,
    image_url_ko TEXT,
    image_url_en TEXT,
    image_url_cn TEXT,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_section_key (section_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hero_text (
    id INT AUTO_INCREMENT PRIMARY KEY,
    badge_ko VARCHAR(255) DEFAULT '',
    badge_en VARCHAR(255) DEFAULT '',
    badge_cn VARCHAR(255) DEFAULT '',
    title_ko TEXT,
    title_en TEXT,
    title_cn TEXT,
    description_ko TEXT,
    description_en TEXT,
    description_cn TEXT,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hero_stats (
    id INT AUTO_INCREMENT PRIMARY KEY,
    stat_order INT NOT NULL,
    stat_value VARCHAR(50) DEFAULT '',
    stat_color VARCHAR(20) DEFAULT 'slate',
    label_ko VARCHAR(255) DEFAULT '',
    label_en VARCHAR(255) DEFAULT '',
    label_cn VARCHAR(255) DEFAULT '',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_hero_stat_order (stat_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stepmaster_features (
    id INT AUTO_INCREMENT PRIMARY KEY,
    feat_order INT NOT NULL DEFAULT 1,
    title_ko VARCHAR(255) DEFAULT '',
    title_en VARCHAR(255) DEFAULT '',
    title_cn VARCHAR(255) DEFAULT '',
    desc_ko TEXT,
    desc_en TEXT,
    desc_cn TEXT,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_stepmaster_feat_order (feat_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
