USE noternal_db;

INSERT INTO users (email, display_name, password_hash, is_active)
VALUES
('demo.owner@example.com', 'Demo Owner', '$2y$10$0yB9GT0WY0NLt9Ksxjjk..2Bf9xjAzT9aqhZgmpi/q3D7SfseTC2K', 1),
('demo.friend@example.com', 'Demo Friend', '$2y$10$0yB9GT0WY0NLt9Ksxjjk..2Bf9xjAzT9aqhZgmpi/q3D7SfseTC2K', 1)
ON DUPLICATE KEY UPDATE email = VALUES(email);

INSERT INTO labels (user_id, name)
SELECT id, 'project' FROM users WHERE email = 'demo.owner@example.com'
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO labels (user_id, name)
SELECT id, 'idea' FROM users WHERE email = 'demo.owner@example.com'
ON DUPLICATE KEY UPDATE name = VALUES(name);
