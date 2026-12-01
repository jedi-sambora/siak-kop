INSERT INTO app_settings (setting_key, setting_value) VALUES
    ('cooperative_name', 'Kopkar Domusindo Perdana'),
    ('book_year', '2026'),
    ('ppn_percent', '11'),
    ('hpp_percent', '80')
ON DUPLICATE KEY UPDATE setting_key = app_settings.setting_key;
