CREATE TABLE tx_indexpulse_queue (
    uid int unsigned NOT NULL auto_increment,
    site_id varchar(255) NOT NULL,
    url_hash varchar(64) NOT NULL,
    target_url text NOT NULL,
    revision varchar(32) NOT NULL,
    due_at bigint NOT NULL,
    lease_until bigint DEFAULT 0 NOT NULL,
    attempts int DEFAULT 0 NOT NULL,
    failed smallint DEFAULT 0 NOT NULL,
    last_http int DEFAULT 0 NOT NULL,
    last_error varchar(255) DEFAULT '' NOT NULL,
    PRIMARY KEY (uid),
    UNIQUE KEY unique_url (url_hash),
    KEY pending (site_id,failed,due_at)
);

CREATE TABLE tx_indexpulse_log (
    uid int unsigned NOT NULL auto_increment,
    site_id varchar(255) NOT NULL,
    submitted_at bigint NOT NULL,
    channel varchar(16) NOT NULL,
    url_count int NOT NULL,
    url_paths mediumtext NOT NULL,
    http_status int NOT NULL,
    outcome varchar(32) NOT NULL,
    detail varchar(255) NOT NULL,
    duration_ms int NOT NULL,
    PRIMARY KEY (uid),
    KEY site_history (site_id,submitted_at),
    KEY by_date (submitted_at)
);
