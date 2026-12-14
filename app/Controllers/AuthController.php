<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (\getCurrentUser()) {
            \redirect('index.php');
        }
        $this->renderStandalone('auth/login', [
            'pageTitle' => 'Sign In',
            'redirect' => $_GET['redirect'] ?? 'index.php',
            'flash' => \getFlash(),
        ]);
    }

    public function showRegister(): void
    {
        if (\getCurrentUser()) {
            \redirect('index.php');
        }
        $this->renderStandalone('auth/register', [
            'pageTitle' => 'Sign Up',
            'flash' => \getFlash(),
        ]);
    }

    public function login(): void
    {
        $this->requireCsrf();
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';
        if (\loginUser($email, $password)) {
            \setFlash('success', 'Welcome back!');
            \redirect($_POST['redirect'] ?? 'index.php');
        }
        $this->respond(false, 'Invalid email or password.');
    }

    public function register(): void
    {
        $this->requireCsrf();
        $res = \registerUser($_POST['name'] ?? '', $_POST['email'] ?? '', $_POST['password'] ?? '');
        if ($res['success']) {
            \setFlash('success', 'Account created! Welcome to DOTO.');
            \redirect('index.php');
        }
        $this->respond(false, $res['message']);
    }

    public function logout(): void
    {
        \logoutUser();
        \setFlash('info', 'You have been logged out.');
        \redirect('login.php');
    }

    public function csrfToken(): void
    {
        $this->json(['success' => true, 'csrf_token' => \csrfToken()]);
    }
}
