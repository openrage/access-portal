<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Security\AdAuth;
use App\Views\View;

class AuthController extends BaseController
{
    public function showLogin(): Response
    {
        // Optional: Show error message if redirected back
        $error = $_GET['error'] ?? '';

        return $this->render('auth/login', [
            'error' => $error
        ]);
    }

    public function login(): Response
    {
        $adCfg = require __DIR__ . '/../../config/ad.php';

        $this->checkCsrfToken('/login?error=Invalid session token');

        $username = trim($_POST["username"] ?? "");
        $password = $_POST["password"] ?? "";

        if ($username === "" || $password === "") {
            header("Location: /login?error=Username and password are required");
            exit;
        }

        $user = AdAuth::authenticate($username, $password, $adCfg);

        if (!$user) {
            header("Location: /login?error=Invalid username or password");
            exit;
        }

        if (empty($user["roles"])) {
            header("Location: /login?error=Authenticated but no portal role assigned");
            exit;
        }

        Session::login($user);
        header("Location: /");
        exit;
    }

    public function logout(): Response
    {
        Session::logout();
        header("Location: /login");
        exit;
    }
}
