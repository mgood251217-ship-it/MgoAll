<?php
require_once __DIR__ . '/../functions/centerApi.php';

class HelpdeskController {
    public function getTickets() {
        return CenterApi::get('/helpdesk');
    }

    public function updateAnswer() {
        return $this->update('answer');
    }

    public function updateStatus() {
        return $this->update('status');
    }

    private function update($field) {
        CenterApi::csrf('helpdesk_csrf');
        $id = (int)($_POST['id'] ?? 0);
        CenterApi::post('/helpdesk/' . $id . '/' . $field, [$field => $_POST[$field] ?? '']);
        return true;
    }
}
