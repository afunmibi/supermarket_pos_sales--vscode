-- Additional tables for real-time events

CREATE TABLE IF NOT EXISTS realtime_events (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    event_type VARCHAR(50) NOT NULL,
    event_data JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_realtime_events_type (event_type),
    INDEX idx_realtime_events_created (created_at)
) ENGINE=InnoDB;
