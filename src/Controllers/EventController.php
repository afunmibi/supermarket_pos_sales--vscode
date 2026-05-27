<?php
namespace App\Controllers;

use Database;
use App\Middleware\AuthMiddleware;

class EventController {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/events/poll - Poll for new events
     * Used by the real-time polling system
     */
    public function poll() {
        header('Content-Type: application/json');
        AuthMiddleware::requireAuth();

        $lastId = isset($_GET['last_id']) ? (int)$_GET['last_id'] : 0;

        // Get events since last ID
        $events = $this->db->fetchAll(
            "SELECT * FROM realtime_events WHERE id > ? ORDER BY id ASC LIMIT 50",
            'i', [$lastId]
        );

        // Get latest event ID
        $latest = $this->db->fetchOne("SELECT MAX(id) as max_id FROM realtime_events");
        $currentMaxId = $latest['max_id'] ?? 0;

        echo json_encode([
            'success' => true,
            'events' => $events,
            'last_id' => (int)$currentMaxId,
            'timestamp' => date('c')
        ]);
    }

    /**
     * POST /api/events/emit - Emit a new event
     * Used internally by services
     */
    public function emit() {
        header('Content-Type: application/json');
        AuthMiddleware::requireAuth();

        $eventType = $_POST['event_type'] ?? '';
        $eventData = $_POST['event_data'] ?? '{}';

        if (empty($eventType)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'event_type is required']);
            return;
        }

        $id = $this->db->insert(
            "INSERT INTO realtime_events (event_type, event_data) VALUES (?, ?)",
            'ss', [$eventType, $eventData]
        );

        echo json_encode(['success' => true, 'event_id' => $id]);
    }
}
