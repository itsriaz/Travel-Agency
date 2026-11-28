<?php

declare(strict_types=1);

return [
    'up' => [
        'CREATE TABLE IF NOT EXISTS employee_salary_journal_links (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            source_kind VARCHAR(20) NOT NULL,
            source_id BIGINT UNSIGNED NOT NULL,
            journal_entry_id BIGINT UNSIGNED NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_salary_journal_entry (journal_entry_id),
            KEY idx_salary_journal_source (source_kind, source_id, is_active),
            CONSTRAINT fk_salary_journal_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    ],
    'down' => [
        'DROP TABLE IF EXISTS employee_salary_journal_links',
    ],
];
