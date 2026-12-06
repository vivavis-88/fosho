<?php

declare(strict_types=1);

abstract class BaseController
{
    protected function requireLogin(): void
    {
        if (!Session::isLoggedIn()) {
            Session::setFlash('error', 'Please log in to continue.');
            $this->redirect('index.php?page=auth');
        }
    }

    protected function requireAdmin(): void
    {
        $this->requireLogin();
        if (!Session::isAdmin()) {
            Session::setFlash('error', 'Access denied. Administrator privileges required.');
            $this->redirect('index.php?page=dashboard');
        }
    }

    protected function requireRider(): void
    {
        $this->requireLogin();
        if (!Session::isRider() || !Session::riderId()) {
            Session::setFlash('error', 'Access denied. Rider workspace requires an active rider account.');
            $this->redirect('index.php?page=dashboard');
        }
    }

    protected function requireCustomer(): void
    {
        $this->requireLogin();
        if (!Session::isCustomer() || !Session::customerId()) {
            Session::setFlash('error', 'Access denied. Customer portal requires an active customer account.');
            $this->redirect('index.php?page=dashboard');
        }
    }

    protected function requireCsrf(string $fallbackUrl = 'index.php?page=dashboard'): void
    {
        $token = $_POST['_csrf'] ?? $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!Session::verifyCsrf(is_string($token) ? $token : null)) {
            Session::setFlash('error', 'Security verification failed or your session expired. Please try again.');
            $this->redirect($fallbackUrl);
        }
    }

    protected function guardDuplicateSubmit(string $scope, string $fallbackUrl): void
    {
        $raw = $_POST['_form_nonce'] ?? $_POST['form_nonce'] ?? null;
        $nonce = is_string($raw) ? $raw : null;
        if ($nonce !== null && $nonce !== '' && !Session::consumeFormNonce($nonce, $scope)) {
            Session::setFlash('error', 'This submission was already processed. Duplicate request ignored.');
            $this->redirect($fallbackUrl);
        }
    }

    protected function requireJsonCsrf(): void
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? $_POST['csrf_token'] ?? null);
        if (!Session::verifyCsrf(is_string($token) ? $token : null)) {
            $this->jsonResponse(['ok' => false, 'error' => 'Invalid or expired security token. Please reload the page.'], 403);
        }
    }

    protected function jsonResponse(array $payload, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    protected function render(string $viewName, array $data = []): void
    {
        $sessionUser = Session::user();
        $typedUser = $sessionUser ? User::createTypedUser($sessionUser) : null;
        $menuItems = $typedUser ? $typedUser->getMenuItems() : [];
        $flash = Session::getFlash();
        $currentPage = $_GET['page'] ?? 'dashboard';
        $isAuthPage = !empty($data['hideShell']);

        if (!array_key_exists('latestNotifId', $data)) {
            $latestNotifId = 0;
            if ($sessionUser && !$isAuthPage && in_array($sessionUser['role_name'] ?? '', ['Customer', 'Rider'], true)) {
                try {
                    $latestNotifId = (new OrderConversation())->getLatestNotificationIdForUser((int) $sessionUser['user_id']);
                } catch (Throwable) {
                    $latestNotifId = 0;
                }
            }
            $data['latestNotifId'] = $latestNotifId;
        }

        if (!array_key_exists('serviceArea', $data) && !$isAuthPage) {
            try {
                $data['serviceArea'] = Setting::getActiveServiceArea();
            } catch (Throwable) {
                $data['serviceArea'] = ['city' => 'Cadiz City', 'province' => 'Negros Occidental', 'country_name' => 'Philippines'];
            }
        }

        if (!array_key_exists('csrfToken', $data)) {
            $data['csrfToken'] = Session::csrfToken();
        }

        extract($data, EXTR_SKIP);

        $viewFile = BASE_PATH . '/app/views/' . $viewName . '.php';
        if (!file_exists($viewFile)) {
            throw new RuntimeException("View not found: {$viewName}");
        }

        require BASE_PATH . '/app/views/layout/header.php';
        require $viewFile;
        require BASE_PATH . '/app/views/layout/footer.php';
    }

    protected function redirect(string $url): never
    {
        header('Location: ' . $url);
        exit;
    }

    protected function isPost(): bool
    {
        return $_SERVER['REQUEST_METHOD'] === 'POST';
    }
}
