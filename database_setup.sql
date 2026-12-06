USE farmer_market_db;

-- Run once on the existing FarmConnect database.
ALTER TABLE listings
    ADD COLUMN IF NOT EXISTS image_path VARCHAR(255) NULL AFTER county;

ALTER TABLE listings
    ADD COLUMN IF NOT EXISTS expiry_date DATE NULL AFTER image_path;

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS show_full_name TINYINT(1) NOT NULL DEFAULT 0 AFTER county;

CREATE TABLE IF NOT EXISTS contact_messages (
    message_id INT NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    subject VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('new', 'read') NOT NULL DEFAULT 'new',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (message_id),
    KEY idx_contact_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    notification_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    notification_type VARCHAR(40) NOT NULL,
    title VARCHAR(160) NOT NULL,
    body VARCHAR(500) NOT NULL,
    target_path VARCHAR(255) NOT NULL DEFAULT 'notifications.php',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (notification_id),
    KEY idx_notifications_user_unread (user_id, read_at, notification_id),
    CONSTRAINT notifications_user_fk FOREIGN KEY (user_id)
        REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_messages (
    message_id INT NOT NULL AUTO_INCREMENT,
    order_id INT NOT NULL,
    sender_id INT NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (message_id),
    KEY idx_order_messages_conversation (order_id, message_id),
    KEY idx_order_messages_sender (sender_id),
    CONSTRAINT order_messages_order_fk FOREIGN KEY (order_id)
        REFERENCES orders (order_id) ON DELETE CASCADE,
    CONSTRAINT order_messages_sender_fk FOREIGN KEY (sender_id)
        REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_status_history (
    history_id INT NOT NULL AUTO_INCREMENT,
    order_id INT NOT NULL,
    status VARCHAR(30) NOT NULL,
    changed_by INT NULL DEFAULT NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (history_id),
    KEY idx_order_history_order (order_id, history_id),
    CONSTRAINT order_history_order_fk FOREIGN KEY (order_id)
        REFERENCES orders (order_id) ON DELETE CASCADE,
    CONSTRAINT order_history_user_fk FOREIGN KEY (changed_by)
        REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reviews (
    review_id INT NOT NULL AUTO_INCREMENT,
    order_id INT NOT NULL,
    reviewer_id INT NOT NULL,
    farmer_id INT NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    review_text TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (review_id),
    UNIQUE KEY uq_reviews_order (order_id),
    KEY idx_reviews_farmer_created (farmer_id, created_at),
    CONSTRAINT reviews_order_fk FOREIGN KEY (order_id)
        REFERENCES orders (order_id) ON DELETE CASCADE,
    CONSTRAINT reviews_reviewer_fk FOREIGN KEY (reviewer_id)
        REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT reviews_farmer_fk FOREIGN KEY (farmer_id)
        REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_disputes (
    dispute_id INT NOT NULL AUTO_INCREMENT,
    order_id INT NOT NULL,
    reported_by INT NOT NULL,
    category VARCHAR(60) NOT NULL,
    details TEXT NOT NULL,
    status ENUM('open', 'investigating', 'resolved', 'closed') NOT NULL DEFAULT 'open',
    admin_response TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (dispute_id),
    UNIQUE KEY uq_disputes_order (order_id),
    KEY idx_disputes_status_created (status, created_at),
    CONSTRAINT disputes_order_fk FOREIGN KEY (order_id)
        REFERENCES orders (order_id) ON DELETE CASCADE,
    CONSTRAINT disputes_reporter_fk FOREIGN KEY (reported_by)
        REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO order_status_history (order_id, status, changed_by, note, created_at)
SELECT o.order_id, o.status, NULL, 'Order status recorded during tracking setup', o.order_date
FROM orders o
WHERE NOT EXISTS (
    SELECT 1
    FROM order_status_history h
    WHERE h.order_id = o.order_id
);

INSERT INTO produce (produce_name, category, description)
SELECT seed.produce_name, seed.category, seed.description
FROM (
    SELECT 'Tomatoes' AS produce_name, 'Vegetables' AS category, 'Fresh tomatoes from local growers.' AS description
    UNION ALL SELECT 'Maize', 'Grains', 'Locally grown maize, available in seasonal quantities.'
    UNION ALL SELECT 'Potatoes', 'Vegetables', 'Freshly harvested potatoes for home and wholesale buyers.'
    UNION ALL SELECT 'Avocados', 'Fruit', 'Ripe avocados sourced from local farms.'
    UNION ALL SELECT 'Onions', 'Vegetables', 'Quality onions from participating farmers.'
    UNION ALL SELECT 'Kale', 'Vegetables', 'Fresh leafy greens harvested by local growers.'
    UNION ALL SELECT 'Beans', 'Pulses', 'Locally grown dried beans.'
    UNION ALL SELECT 'Bananas', 'Fruit', 'Fresh bananas supplied by local farms.'
) AS seed
WHERE NOT EXISTS (
    SELECT 1
    FROM produce existing
    WHERE existing.produce_name = seed.produce_name
);
