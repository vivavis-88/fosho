<?php

declare(strict_types=1);

class AccountController extends BaseController
{
    public function index(): void
    {
        $this->requireLogin();
        $userId = (int) Session::userId();
        $account = (new User())->findWithRoleById($userId);
        $passkeys = (new Passkey())->getForUser($userId);

        $this->render('account_view', [
            'pageTitle' => 'My Account',
            'pageSubtitle' => 'Manage your profile details and passkeys',
            'account' => $account,
            'passkeys' => $passkeys,
            'errors' => [],
        ]);
    }

    public function updateProfile(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=account');
        }
        $this->requireCsrf('index.php?page=account');

        $userId = (int) Session::userId();
        $userModel = new User();
        $account = $userModel->findWithRoleById($userId);
        if (!$account) {
            Session::setFlash('error', 'Account not found.');
            $this->redirect('index.php?page=dashboard');
        }

        $email = strtolower(trim($_POST['email'] ?? ''));
        $username = strtolower(trim($_POST['username'] ?? ''));
        $contactNo = trim($_POST['contact_no'] ?? '');

        $validator = new Validator();
        $validator->email('email', $email, 'Email');
        if ($username !== '') {
            $validator->pattern('username', $username, '/^[A-Za-z0-9._\-]{3,50}$/', 'Username must be 3-50 letters, numbers, dots, underscores, or hyphens.');
        }
        if (Session::isRider() && $contactNo === '') {
            $validator->required('contact_no', $contactNo, 'Contact number');
        }

        if ($validator->fails()) {
            $account['email'] = $email;
            $account['username'] = $username;
            $account['contact_no'] = $contactNo;
            $this->render('account_view', [
                'pageTitle' => 'My Account',
                'pageSubtitle' => 'Manage your profile details and passkeys',
                'account' => $account,
                'passkeys' => (new Passkey())->getForUser($userId),
                'errors' => $validator->errors(),
            ]);
            return;
        }

        try {
            $riderId = (Session::isRider() && !empty($account['rider_id'])) ? (int) $account['rider_id'] : null;
            $userModel->updateAccountDetails($userId, $email, $username, $riderId, $riderId ? $contactNo : null);

            $updated = $userModel->findWithRoleById($userId);
            if ($updated) {
                Session::loginUser($updated);
            }

            Session::setFlash('success', 'Account details updated.');
            $this->redirect('index.php?page=account');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $this->redirect('index.php?page=account');
        }
    }

    public function passkeyRegisterBegin(): void
    {
        header('Content-Type: application/json');
        if (!Session::isLoggedIn() || !$this->isPost()) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Please sign in first.']);
            return;
        }

        $userId = (int) Session::userId();
        $account = (new User())->findWithRoleById($userId);
        if (!$account) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Account not found.']);
            return;
        }

        $challenge = WebAuthn::generateChallenge();
        $_SESSION['webauthn_register_challenge'] = $challenge;

        $existing = (new Passkey())->getForUser($userId);
        $exclude = array_map(fn(array $row): array => [
            'type' => 'public-key',
            'id' => $row['credential_id'],
        ], $existing);

        $userName = $account['username'] ?: ($account['email'] ?: ($account['rider_code'] ?: 'user-' . $userId));

        echo json_encode([
            'ok' => true,
            'options' => [
                'challenge' => $challenge,
                'rp' => [
                    'name' => 'MEMOLOG',
                    'id' => WebAuthn::getRpId(),
                ],
                'user' => [
                    'id' => WebAuthn::base64UrlEncode((string) $userId),
                    'name' => (string) $userName,
                    'displayName' => (string) $account['full_name'],
                ],
                'pubKeyCredParams' => [
                    ['type' => 'public-key', 'alg' => -7],
                    ['type' => 'public-key', 'alg' => -257],
                ],
                'timeout' => 60000,
                'attestation' => 'none',
                'excludeCredentials' => $exclude,
                'authenticatorSelection' => [
                    'residentKey' => 'preferred',
                    'userVerification' => 'preferred',
                ],
            ],
        ]);
    }

    public function passkeyRegisterFinish(): void
    {
        header('Content-Type: application/json');
        if (!Session::isLoggedIn() || !$this->isPost()) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Please sign in first.']);
            return;
        }

        $expectedChallenge = (string) ($_SESSION['webauthn_register_challenge'] ?? '');
        unset($_SESSION['webauthn_register_challenge']);

        if ($expectedChallenge === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Registration session expired. Please try again.']);
            return;
        }

        $payload = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid request payload.']);
            return;
        }

        try {
            $verified = WebAuthn::verifyRegistration($payload, $expectedChallenge);
            $deviceName = trim((string) ($payload['deviceName'] ?? ''));
            if ($deviceName === '') {
                $deviceName = 'Passkey ' . date('M d, Y');
            }

            (new Passkey())->create(
                (int) Session::userId(),
                $verified['credential_id'],
                $verified['public_key_pem'],
                $verified['cose_alg'],
                $verified['sign_count'],
                $deviceName
            );

            echo json_encode(['ok' => true, 'message' => 'Passkey added successfully.']);
        } catch (Throwable $e) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    public function deletePasskey(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=account');
        }
        $this->requireCsrf('index.php?page=account');

        $passkeyId = (int) ($_POST['passkey_id'] ?? 0);
        $removed = (new Passkey())->deleteForUser($passkeyId, (int) Session::userId());
        if ($removed) {
            Session::setFlash('success', 'Passkey removed.');
        } else {
            Session::setFlash('error', 'Passkey not found.');
        }

        $this->redirect('index.php?page=account');
    }
}
