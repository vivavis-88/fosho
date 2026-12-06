<?php

declare(strict_types=1);

class AuthController extends BaseController
{
    private function getAuthShowcaseData(): array
    {
        try {
            $setting = new Setting();
            return [
                'currentRate' => $setting->getDeliveryRate(),
                'dailyQuota' => $setting->getDailyQuota(),
            ];
        } catch (Throwable $e) {
            return [
                'currentRate' => 75.00,
                'dailyQuota' => 10,
            ];
        }
    }

    public function index(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirect('index.php?page=dashboard');
        }

        $this->render('login_view', array_merge([
            'pageTitle' => 'Sign In',
            'hideShell' => true,
            'errors' => [],
            'old' => ['identifier' => ''],
        ], $this->getAuthShowcaseData()));
    }

    public function login(): void
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?page=auth');
        }
        $this->requireCsrf('index.php?page=auth');

        $identifier = trim((string) ($_POST['identifier'] ?? $_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $validator = new Validator();
        $validator->required('identifier', $identifier, 'Email or username')
                  ->required('password', $password, 'Password');

        if ($validator->fails()) {
            $this->render('login_view', array_merge([
                'pageTitle' => 'Sign In',
                'hideShell' => true,
                'errors' => $validator->errors(),
                'old' => ['identifier' => $identifier],
            ], $this->getAuthShowcaseData()));
            return;
        }

        try {
            $userModel = new User();
            $user = $userModel->authenticate($identifier, $password);

            if (!$user) {
                $app = (new RiderApplication())->findByIdentifier($identifier);
                $msg = 'Invalid email/username or password.';
                if ($app && $app['status'] === 'Pending') {
                    $msg = !empty($app['email'])
                        ? 'Your rider application is still pending Administrator approval. You will be notified on your Gmail once approved.'
                        : 'Your rider application is still pending Administrator approval. Please check back later or contact the Administrator.';
                } elseif ($app && $app['status'] === 'Rejected') {
                    $msg = 'Your rider application was not approved.' . (!empty($app['admin_note']) ? ' Reason: ' . $app['admin_note'] : '');
                }

                $this->render('login_view', array_merge([
                    'pageTitle' => 'Sign In',
                    'hideShell' => true,
                    'errors' => ['auth' => $msg],
                    'old' => ['identifier' => $identifier],
                ], $this->getAuthShowcaseData()));
                return;
            }

            if (($user['role_name'] ?? '') === 'Administrator') {
                $this->beginAdmin2fa($user);
                return;
            }

            Session::loginUser($user);
            Session::setFlash('success', 'Welcome back, ' . $user['full_name'] . '.');
            $this->redirect('index.php?page=dashboard');
        } catch (RuntimeException $e) {
            $this->render('login_view', array_merge([
                'pageTitle' => 'Sign In',
                'hideShell' => true,
                'errors' => ['auth' => $e->getMessage()],
                'old' => ['identifier' => $identifier],
            ], $this->getAuthShowcaseData()));
        }
    }

    private function buildOtpMeta(array $mailResult, string $targetEmail, Mailer $mailer): array
    {
        $status = !empty($mailResult['sent'])
            ? 'sent'
            : (!empty($mailResult['simulated']) ? 'simulated' : 'failed');

        return [
            'status' => $status,
            'message' => (string) ($mailResult['message'] ?? ''),
            'from_email' => $mailer->getFromEmail(),
            'masked_email' => AuthCode::maskEmail($targetEmail),
            'sent_at' => time(),
            'expires_at' => time() + 600,
        ];
    }

    private function beginAdmin2fa(array $user): void
    {
        $targetEmail = Config::admin2faEmail();
        $code = (new AuthCode())->issue((int) $user['user_id'], 'admin_2fa', $targetEmail, 10);
        $mailer = new Mailer();
        $mailResult = $mailer->sendAdmin2FACodeEmail($targetEmail, (string) $user['full_name'], $code);

        $_SESSION['pending_admin_2fa'] = [
            'user_id' => (int) $user['user_id'],
            'masked_email' => AuthCode::maskEmail($targetEmail),
            'simulated' => !empty($mailResult['simulated']),
            'otp_meta' => $this->buildOtpMeta($mailResult, $targetEmail, $mailer),
            'created_at' => time(),
        ];

        $this->redirect('index.php?page=auth&action=admin2fa');
    }

    public function admin2fa(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirect('index.php?page=dashboard');
        }
        $pending = $_SESSION['pending_admin_2fa'] ?? null;
        if (!$pending || empty($pending['user_id'])) {
            $this->redirect('index.php?page=auth');
        }

        $this->render('auth_admin_2fa_view', array_merge([
            'pageTitle' => 'Admin Verification',
            'hideShell' => true,
            'maskedEmail' => $pending['masked_email'] ?? AuthCode::maskEmail(Config::admin2faEmail()),
            'mailSimulated' => !empty($pending['simulated']),
            'otpMeta' => $pending['otp_meta'] ?? null,
            'errors' => [],
        ], $this->getAuthShowcaseData()));
    }

    public function verifyAdmin2fa(): void
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?page=auth&action=admin2fa');
        }
        $this->requireCsrf('index.php?page=auth&action=admin2fa');

        $pending = $_SESSION['pending_admin_2fa'] ?? null;
        if (!$pending || empty($pending['user_id'])) {
            Session::setFlash('error', 'Verification session expired. Please sign in again.');
            $this->redirect('index.php?page=auth');
        }

        $code = trim((string) ($_POST['code'] ?? ''));
        $result = (new AuthCode())->verify((int) $pending['user_id'], 'admin_2fa', $code);

        if (!$result['ok']) {
            $this->render('auth_admin_2fa_view', array_merge([
                'pageTitle' => 'Admin Verification',
                'hideShell' => true,
                'maskedEmail' => $pending['masked_email'] ?? AuthCode::maskEmail(Config::admin2faEmail()),
                'mailSimulated' => !empty($pending['simulated']),
                'otpMeta' => $pending['otp_meta'] ?? null,
                'errors' => ['code' => $result['error']],
            ], $this->getAuthShowcaseData()));
            return;
        }

        $user = (new User())->findWithRoleById((int) $pending['user_id']);
        unset($_SESSION['pending_admin_2fa']);

        if (!$user || !(bool) $user['is_active']) {
            Session::setFlash('error', 'Unable to complete sign-in. Account is inactive.');
            $this->redirect('index.php?page=auth');
        }

        Session::loginUser($user);
        Session::setFlash('success', 'Welcome back, ' . $user['full_name'] . '.');
        $this->redirect('index.php?page=dashboard');
    }

    public function resendAdmin2fa(): void
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?page=auth&action=admin2fa');
        }
        $this->requireCsrf('index.php?page=auth&action=admin2fa');

        $pending = $_SESSION['pending_admin_2fa'] ?? null;
        if (!$pending || empty($pending['user_id'])) {
            $this->redirect('index.php?page=auth');
        }

        $user = (new User())->findWithRoleById((int) $pending['user_id']);
        if (!$user) {
            unset($_SESSION['pending_admin_2fa']);
            $this->redirect('index.php?page=auth');
        }

        $targetEmail = Config::admin2faEmail();
        $code = (new AuthCode())->issue((int) $user['user_id'], 'admin_2fa', $targetEmail, 10);
        $mailer = new Mailer();
        $mailResult = $mailer->sendAdmin2FACodeEmail($targetEmail, (string) $user['full_name'], $code);
        $_SESSION['pending_admin_2fa']['simulated'] = !empty($mailResult['simulated']);
        $_SESSION['pending_admin_2fa']['otp_meta'] = $this->buildOtpMeta($mailResult, $targetEmail, $mailer);

        Session::setFlash('success', 'A new 6-digit verification code has been sent.');
        $this->redirect('index.php?page=auth&action=admin2fa');
    }

    public function cancelAdmin2fa(): void
    {
        unset($_SESSION['pending_admin_2fa']);
        $this->redirect('index.php?page=auth');
    }

    public function emailCode(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirect('index.php?page=dashboard');
        }

        if (!empty($_GET['reset'])) {
            unset($_SESSION['pending_email_login']);
        }

        $pending = $_SESSION['pending_email_login'] ?? null;
        $step = ($pending && !empty($pending['user_id'])) ? 'verify' : 'request';

        $this->render('auth_email_code_view', array_merge([
            'pageTitle' => 'Sign In with Email Code',
            'hideShell' => true,
            'step' => $step,
            'maskedEmail' => $pending['masked_email'] ?? '',
            'mailSimulated' => !empty($pending['simulated']),
            'otpMeta' => $pending['otp_meta'] ?? null,
            'errors' => [],
            'old' => ['identifier' => ''],
        ], $this->getAuthShowcaseData()));
    }

    public function sendEmailCode(): void
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?page=auth&action=emailCode');
        }
        $this->requireCsrf('index.php?page=auth&action=emailCode');

        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        if ($identifier === '') {
            $this->render('auth_email_code_view', array_merge([
                'pageTitle' => 'Sign In with Email Code',
                'hideShell' => true,
                'step' => 'request',
                'errors' => ['identifier' => 'Email or username is required.'],
                'old' => ['identifier' => ''],
            ], $this->getAuthShowcaseData()));
            return;
        }

        $user = (new User())->findByIdentifier($identifier);
        if (!$user) {
            $this->render('auth_email_code_view', array_merge([
                'pageTitle' => 'Sign In with Email Code',
                'hideShell' => true,
                'step' => 'request',
                'errors' => ['auth' => 'No account was found for that email or username.'],
                'old' => ['identifier' => $identifier],
            ], $this->getAuthShowcaseData()));
            return;
        }

        if (!(bool) $user['is_active']) {
            $this->render('auth_email_code_view', array_merge([
                'pageTitle' => 'Sign In with Email Code',
                'hideShell' => true,
                'step' => 'request',
                'errors' => ['auth' => 'This account is inactive. Please contact the Administrator.'],
                'old' => ['identifier' => $identifier],
            ], $this->getAuthShowcaseData()));
            return;
        }

        $isAdmin = ($user['role_name'] ?? '') === 'Administrator';
        $targetEmail = $isAdmin ? Config::admin2faEmail() : trim((string) ($user['email'] ?? ''));

        if ($targetEmail === '') {
            $this->render('auth_email_code_view', array_merge([
                'pageTitle' => 'Sign In with Email Code',
                'hideShell' => true,
                'step' => 'request',
                'errors' => ['auth' => 'This account does not have an email address on file. Please sign in with your password or a passkey.'],
                'old' => ['identifier' => $identifier],
            ], $this->getAuthShowcaseData()));
            return;
        }

        $code = (new AuthCode())->issue((int) $user['user_id'], 'email_login', $targetEmail, 10);
        $mailer = new Mailer();
        $mailResult = $mailer->sendLoginCodeEmail($targetEmail, (string) $user['full_name'], $code);

        $_SESSION['pending_email_login'] = [
            'user_id' => (int) $user['user_id'],
            'target_email' => $targetEmail,
            'masked_email' => AuthCode::maskEmail($targetEmail),
            'simulated' => !empty($mailResult['simulated']),
            'otp_meta' => $this->buildOtpMeta($mailResult, $targetEmail, $mailer),
            'created_at' => time(),
        ];

        $this->redirect('index.php?page=auth&action=emailCode');
    }

    public function verifyEmailCode(): void
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?page=auth&action=emailCode');
        }
        $this->requireCsrf('index.php?page=auth&action=emailCode');

        $pending = $_SESSION['pending_email_login'] ?? null;
        if (!$pending || empty($pending['user_id'])) {
            Session::setFlash('error', 'Verification session expired. Please request a new code.');
            $this->redirect('index.php?page=auth&action=emailCode');
        }

        $code = trim((string) ($_POST['code'] ?? ''));
        $result = (new AuthCode())->verify((int) $pending['user_id'], 'email_login', $code);

        if (!$result['ok']) {
            $this->render('auth_email_code_view', array_merge([
                'pageTitle' => 'Sign In with Email Code',
                'hideShell' => true,
                'step' => 'verify',
                'maskedEmail' => $pending['masked_email'] ?? '',
                'mailSimulated' => !empty($pending['simulated']),
                'otpMeta' => $pending['otp_meta'] ?? null,
                'errors' => ['auth' => $result['error']],
                'old' => ['identifier' => ''],
            ], $this->getAuthShowcaseData()));
            return;
        }

        $user = (new User())->findWithRoleById((int) $pending['user_id']);
        unset($_SESSION['pending_email_login']);

        if (!$user || !(bool) $user['is_active']) {
            Session::setFlash('error', 'Unable to sign in. Account is inactive.');
            $this->redirect('index.php?page=auth');
        }

        Session::loginUser($user);
        Session::setFlash('success', 'Welcome back, ' . $user['full_name'] . '.');
        $this->redirect('index.php?page=dashboard');
    }

    public function resendEmailCode(): void
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?page=auth&action=emailCode');
        }
        $this->requireCsrf('index.php?page=auth&action=emailCode');

        $pending = $_SESSION['pending_email_login'] ?? null;
        if (!$pending || empty($pending['user_id']) || empty($pending['target_email'])) {
            $this->redirect('index.php?page=auth&action=emailCode');
        }

        $user = (new User())->findWithRoleById((int) $pending['user_id']);
        if (!$user) {
            unset($_SESSION['pending_email_login']);
            $this->redirect('index.php?page=auth&action=emailCode');
        }

        $targetEmail = (string) $pending['target_email'];
        $code = (new AuthCode())->issue((int) $user['user_id'], 'email_login', $targetEmail, 10);
        $mailer = new Mailer();
        $mailResult = $mailer->sendLoginCodeEmail($targetEmail, (string) $user['full_name'], $code);
        $_SESSION['pending_email_login']['simulated'] = !empty($mailResult['simulated']);
        $_SESSION['pending_email_login']['otp_meta'] = $this->buildOtpMeta($mailResult, $targetEmail, $mailer);

        Session::setFlash('success', 'A new 6-digit code has been sent.');
        $this->redirect('index.php?page=auth&action=emailCode');
    }

    public function passkey(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirect('index.php?page=dashboard');
        }

        $this->render('auth_passkey_view', array_merge([
            'pageTitle' => 'Sign In with Passkey',
            'hideShell' => true,
        ], $this->getAuthShowcaseData()));
    }

    public function passkeyBegin(): void
    {
        header('Content-Type: application/json');
        if (!$this->isPost()) {
            http_response_code(405);
            echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
            return;
        }

        $payload = json_decode((string) file_get_contents('php://input'), true);
        $identifier = trim((string) ($payload['identifier'] ?? ''));

        $allowCredentials = [];
        if ($identifier !== '') {
            $user = (new User())->findByIdentifier($identifier);
            if (!$user) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'No account found for that email or username.']);
                return;
            }
            $keys = (new Passkey())->getForUser((int) $user['user_id']);
            if (empty($keys)) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'No passkeys are registered for this account yet.']);
                return;
            }
            $allowCredentials = array_map(fn(array $k): array => [
                'type' => 'public-key',
                'id' => $k['credential_id'],
            ], $keys);
        }

        $challenge = WebAuthn::generateChallenge();
        $_SESSION['webauthn_login_challenge'] = $challenge;

        echo json_encode([
            'ok' => true,
            'options' => [
                'challenge' => $challenge,
                'rpId' => WebAuthn::getRpId(),
                'timeout' => 60000,
                'userVerification' => 'preferred',
                'allowCredentials' => $allowCredentials,
            ],
        ]);
    }

    public function passkeyFinish(): void
    {
        header('Content-Type: application/json');
        if (!$this->isPost()) {
            http_response_code(405);
            echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
            return;
        }

        $expectedChallenge = (string) ($_SESSION['webauthn_login_challenge'] ?? '');
        unset($_SESSION['webauthn_login_challenge']);

        if ($expectedChallenge === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Passkey sign-in session expired. Please try again.']);
            return;
        }

        $payload = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($payload) || empty($payload['id'])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid passkey response.']);
            return;
        }

        try {
            $passkeyModel = new Passkey();
            $pk = $passkeyModel->findByCredentialId((string) $payload['id']);
            if (!$pk) {
                throw new RuntimeException('This passkey is not recognized. Please add it from your Account page first.');
            }

            $newSignCount = WebAuthn::verifyAssertion(
                $payload,
                $expectedChallenge,
                (string) $pk['public_key_pem'],
                (int) $pk['cose_alg'],
                (int) $pk['sign_count']
            );

            $user = (new User())->findWithRoleById((int) $pk['user_id']);
            if (!$user || !(bool) $user['is_active']) {
                throw new RuntimeException('This account is inactive. Please contact the Administrator.');
            }

            $passkeyModel->updateUsage((int) $pk['passkey_id'], $newSignCount);
            Session::loginUser($user);
            Session::setFlash('success', 'Welcome back, ' . $user['full_name'] . '.');

            echo json_encode(['ok' => true, 'redirect' => 'index.php?page=dashboard']);
        } catch (Throwable $e) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    public function register(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirect('index.php?page=dashboard');
        }

        $this->render('register_view', array_merge([
            'pageTitle' => 'Rider Application',
            'hideShell' => true,
            'errors' => [],
            'old' => [
                'full_name' => '',
                'username' => '',
                'email' => '',
                'contact_no' => '',
                'vehicle_type' => 'Motorcycle',
                'license_no' => '',
            ],
        ], $this->getAuthShowcaseData()));
    }

    public function submitApplication(): void
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?page=auth&action=register');
        }
        $this->requireCsrf('index.php?page=auth&action=register');

        $data = [
            'full_name' => trim($_POST['full_name'] ?? ''),
            'username' => strtolower(trim($_POST['username'] ?? '')),
            'email' => strtolower(trim($_POST['email'] ?? '')),
            'contact_no' => trim($_POST['contact_no'] ?? ''),
            'vehicle_type' => trim($_POST['vehicle_type'] ?? 'Motorcycle'),
            'license_no' => strtoupper(trim($_POST['license_no'] ?? '')),
            'password' => $_POST['password'] ?? '',
            'confirm_password' => $_POST['confirm_password'] ?? '',
        ];

        $validator = new Validator();
        $validator->required('full_name', $data['full_name'], 'Full Name')
                  ->required('username', $data['username'], 'Username')
                  ->pattern('username', $data['username'], '/^[A-Za-z0-9._\-]{3,50}$/', 'Username must be 3-50 letters, numbers, dots, underscores, or hyphens.')
                  ->email('email', $data['email'], 'Email Address')
                  ->required('contact_no', $data['contact_no'], 'Contact Number')
                  ->required('vehicle_type', $data['vehicle_type'], 'Vehicle Type')
                  ->required('license_no', $data['license_no'], 'License Number')
                  ->required('password', $data['password'], 'Password')
                  ->minLength('password', $data['password'], 6, 'Password')
                  ->required('confirm_password', $data['confirm_password'], 'Confirm Password');

        if ($data['password'] !== '' && $data['password'] !== $data['confirm_password']) {
            $validator->addError('confirm_password', 'Passwords do not match.');
        }

        if ($validator->fails()) {
            $this->render('register_view', array_merge([
                'pageTitle' => 'Rider Application',
                'hideShell' => true,
                'errors' => $validator->errors(),
                'old' => $data,
            ], $this->getAuthShowcaseData()));
            return;
        }

        try {
            (new RiderApplication())->submit(
                $data['full_name'],
                $data['email'] !== '' ? $data['email'] : null,
                $data['password'],
                $data['contact_no'],
                $data['vehicle_type'],
                $data['license_no'],
                $data['username']
            );
            $flashMsg = $data['email'] !== ''
                ? 'Rider application submitted! An Administrator will review it and notify you on your Gmail (' . $data['email'] . ') once approved.'
                : 'Rider application submitted! An Administrator will review your application. No Gmail was provided, so please check back later or contact the Administrator.';
            Session::setFlash('success', $flashMsg);
            $this->redirect('index.php?page=auth');
        } catch (RuntimeException $e) {
            $this->render('register_view', array_merge([
                'pageTitle' => 'Rider Application',
                'hideShell' => true,
                'errors' => ['db' => $e->getMessage()],
                'old' => $data,
            ], $this->getAuthShowcaseData()));
        }
    }

    public function registerCustomer(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirect('index.php?page=dashboard');
        }

        $this->render('customer_register_view', array_merge([
            'pageTitle' => 'Create Customer Account',
            'hideShell' => true,
            'errors' => [],
            'csrfToken' => Session::csrfToken(),
            'recoveryQuestions' => User::RECOVERY_QUESTIONS,
            'old' => [
                'full_name' => '',
                'username' => '',
                'email' => '',
                'contact_no' => '',
                'recovery_question' => User::RECOVERY_QUESTIONS[0],
            ],
        ], $this->getAuthShowcaseData()));
    }

    public function storeCustomer(): void
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?page=auth&action=registerCustomer');
        }
        $this->requireCsrf('index.php?page=auth&action=registerCustomer');

        $data = [
            'full_name' => trim((string) ($_POST['full_name'] ?? '')),
            'username' => strtolower(trim((string) ($_POST['username'] ?? ''))),
            'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
            'contact_no' => trim((string) ($_POST['contact_no'] ?? '')),
            'recovery_question' => trim((string) ($_POST['recovery_question'] ?? '')),
            'recovery_answer' => trim((string) ($_POST['recovery_answer'] ?? '')),
            'password' => (string) ($_POST['password'] ?? ''),
            'confirm_password' => (string) ($_POST['confirm_password'] ?? ''),
        ];

        $validator = new Validator();
        $validator->required('username', $data['username'], 'Username')
                  ->pattern('username', $data['username'], '/^[A-Za-z0-9._\-]{3,50}$/', 'Username must be 3-50 letters, numbers, dots, underscores, or hyphens.')
                  ->required('full_name', $data['full_name'], 'Full Name')
                  ->required('contact_no', $data['contact_no'], 'Contact Number')
                  ->required('password', $data['password'], 'Password')
                  ->minLength('password', $data['password'], 8, 'Password')
                  ->required('confirm_password', $data['confirm_password'], 'Confirm Password');

        // Email is strictly OPTIONAL
        if ($data['email'] !== '') {
            $validator->email('email', $data['email'], 'Email Address');
        } elseif ($data['recovery_question'] === '' || strlen($data['recovery_answer']) < 2) {
            $validator->addError('recovery_answer', 'Please choose a recovery question and answer (at least 2 characters) when signing up without an email address.');
        }

        if ($data['password'] !== '' && $data['password'] !== $data['confirm_password']) {
            $validator->addError('confirm_password', 'Passwords do not match.');
        }

        if ($validator->fails()) {
            $this->render('customer_register_view', array_merge([
                'pageTitle' => 'Create Customer Account',
                'hideShell' => true,
                'errors' => $validator->errors(),
                'csrfToken' => Session::csrfToken(),
                'recoveryQuestions' => User::RECOVERY_QUESTIONS,
                'old' => $data,
            ], $this->getAuthShowcaseData()));
            return;
        }

        try {
            $reg = (new Customer())->registerCustomerAccount(
                $data['full_name'],
                $data['email'] !== '' ? $data['email'] : null,
                $data['username'],
                $data['contact_no'],
                $data['password'],
                $data['recovery_question'] !== '' ? $data['recovery_question'] : null,
                $data['recovery_answer'] !== '' ? $data['recovery_answer'] : null
            );
            $user = (new User())->findWithRoleById($reg['user_id']);
            if ($user) {
                Session::loginUser($user);
                Session::setFlash('success', 'Welcome to MEMOLOG, ' . $user['full_name'] . '! You can now place orders and customize your receipt display name anytime in Profile.');
                $this->redirect('index.php?page=dashboard');
            }
            Session::setFlash('success', 'Customer account created! Please sign in with your username.');
            $this->redirect('index.php?page=auth');
        } catch (RuntimeException $e) {
            $this->render('customer_register_view', array_merge([
                'pageTitle' => 'Create Customer Account',
                'hideShell' => true,
                'errors' => ['db' => $e->getMessage()],
                'csrfToken' => Session::csrfToken(),
                'recoveryQuestions' => User::RECOVERY_QUESTIONS,
                'old' => $data,
            ], $this->getAuthShowcaseData()));
        }
    }

    public function recover(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirect('index.php?page=dashboard');
        }
        $pending = $_SESSION['pending_recovery'] ?? null;
        $this->render('auth_recover_view', array_merge([
            'pageTitle' => 'Account Recovery',
            'hideShell' => true,
            'step' => ($pending && !empty($pending['identifier'])) ? 'answer' : 'lookup',
            'pending' => $pending,
            'csrfToken' => Session::csrfToken(),
            'errors' => [],
        ], $this->getAuthShowcaseData()));
    }

    public function lookupRecovery(): void
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?page=auth&action=recover');
        }
        $this->requireCsrf('index.php?page=auth&action=recover');

        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        if ($identifier === '') {
            Session::setFlash('error', 'Enter your username, customer code, or email address.');
            $this->redirect('index.php?page=auth&action=recover');
        }

        $user = (new User())->findByIdentifier($identifier);
        if (!$user || !(bool) $user['is_active']) {
            Session::setFlash('error', 'No active account matched that username or identifier.');
            $this->redirect('index.php?page=auth&action=recover');
        }

        if (empty($user['recovery_question']) || empty($user['recovery_answer_hash'])) {
            $hint = !empty($user['email'])
                ? 'This account does not have a security question set. Use "Sign in with email code" instead.'
                : 'This account has no security question or email on file. Please contact the Administrator for password reset.';
            Session::setFlash('error', $hint);
            $this->redirect('index.php?page=auth&action=recover');
        }

        $_SESSION['pending_recovery'] = [
            'identifier' => $identifier,
            'display_handle' => $user['username'] ? ('@' . $user['username']) : $user['full_name'],
            'question' => (string) $user['recovery_question'],
        ];
        $this->redirect('index.php?page=auth&action=recover');
    }

    public function resetRecoveryPassword(): void
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?page=auth&action=recover');
        }
        $this->requireCsrf('index.php?page=auth&action=recover');

        $pending = $_SESSION['pending_recovery'] ?? null;
        if (!$pending || empty($pending['identifier'])) {
            Session::setFlash('error', 'Recovery session expired. Please start again.');
            $this->redirect('index.php?page=auth&action=recover');
        }

        $answer = trim((string) ($_POST['recovery_answer'] ?? ''));
        $newPw = (string) ($_POST['new_password'] ?? '');
        $confirmPw = (string) ($_POST['confirm_password'] ?? '');

        if (strlen($newPw) < 8 || $newPw !== $confirmPw) {
            Session::setFlash('error', 'New password must be at least 8 characters and match confirmation.');
            $this->redirect('index.php?page=auth&action=recover');
        }

        try {
            $ok = (new User())->verifySecurityRecoveryAndResetPassword((string) $pending['identifier'], $answer, $newPw);
            if (!$ok) {
                Session::setFlash('error', 'Incorrect security answer. Please try again.');
                $this->redirect('index.php?page=auth&action=recover');
            }
            unset($_SESSION['pending_recovery']);
            Session::setFlash('success', 'Password reset successfully! You can now sign in with your new password.');
            $this->redirect('index.php?page=auth');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $this->redirect('index.php?page=auth&action=recover');
        }
    }

    public function cancelRecovery(): void
    {
        unset($_SESSION['pending_recovery']);
        $this->redirect('index.php?page=auth&action=recover');
    }

    public function logout(): void
    {
        Session::logout();
        Session::start();
        Session::setFlash('success', 'You have been signed out.');
        $this->redirect('index.php?page=auth');
    }
}
