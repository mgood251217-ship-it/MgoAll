<?php
require_once __DIR__ . '/centerCatalog.php';

function handleCenterApiAction($action) {
    handleCenterCatalogAction($action);
    handleCenterManagementAction($action);
    if (in_array($action, ['login', 'logout'], true)) {
        require_once __DIR__ . '/../controllers/AuthController.php';
        $controller = new AuthController();
        if ($action === 'login') $controller->login();
        $controller->logout();
    }
    if ($action === 'save_administrator_access') {
        require_once __DIR__ . '/../controllers/AdministratorAccessController.php';
        (new AdministratorAccessController())->save();
    }
    if (in_array($action, ['update_help_answer', 'update_help_status'], true)) {
        require_once __DIR__ . '/../controllers/HelpdeskController.php';
        $controller = new HelpdeskController();
        try {
            if ($action === 'update_help_answer') $controller->updateAnswer();
            else $controller->updateStatus();
            $_SESSION['swal_success'] = $action === 'update_help_answer'
                ? 'Jawaban tiket berhasil diperbarui.' : 'Status tiket berhasil diperbarui.';
        } catch (CenterApiException $e) {
            if ($e->getCode() === 401) throw $e;
            $_SESSION['swal_error'] = $e->getMessage();
        }
        header('Location: ' . centerPath('/helpdesk'));
        exit;
    }
}
