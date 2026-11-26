
<?php
// Start the session before displaying any HTML.
session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax'
]);

session_start();

require_once 'database.php';

$message = "";
$email = "";

// Generate a CSRF token for the login form.
if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

// Process login form submission.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["EmailAddress"] ?? "");
    $password = $_POST["Password"] ?? "";
    $csrfToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['login_csrf'], $csrfToken)
    ) {
        $message = "Your session has expired. Please refresh the page and try again.";
    } elseif (
        $email === "" ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 100 ||
        !is_string($password) ||
        $password === "" ||
        strlen($password) > 4096
    ) {
        $message = "Please enter a valid email address and password.";
    } else {
        try {
            // Find the account using its email address.
            $stmt = $conn->prepare(
                "SELECT id, FullName, EmailAddress, `Password`
                 FROM users
                 WHERE EmailAddress = ?
                 LIMIT 1"
            );

            $stmt->bind_param("s", $email);
            $stmt->execute();

            $stmt->store_result();

            if ($stmt->num_rows === 1) {
                $stmt->bind_result(
                    $userId,
                    $fullName,
                    $dbEmail,
                    $hashedPassword
                );

                $stmt->fetch();

                // Verify the submitted password against its stored hash.
                if (password_verify($password, $hashedPassword)) {

                    // Prevent session fixation.
                    session_regenerate_id(true);

                    // Store the logged-in user's information.
                    $_SESSION['user_id'] = $userId;
                    $_SESSION['full_name'] = $fullName;
                    $_SESSION['email'] = $dbEmail;

                    // Create a fresh token for future login attempts.
                    $_SESSION['login_csrf'] =
                        bin2hex(random_bytes(32));

                    $stmt->close();

                    // Open the user dashboard.
                    header("Location: dashboard.php");
                    exit;
                }
            }

            // Use the same message for unknown email and wrong password.
            $message = "Invalid email address or password.";
            $stmt->close();

        } catch (mysqli_sql_exception $e) {
            error_log("Login database error: " . $e->getMessage());
            $message = "Unable to log in right now. Please try again later.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Smart Food Nutrition</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            padding: 22px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: Arial, Helvetica, sans-serif;
            color: #26352a;
            background: linear-gradient(135deg, #e9f8ed, #f5fff7);
        }

        .container {
            display: grid;
            grid-template-columns: 0.9fr 1.1fr;
            width: 100%;
            max-width: 950px;
            overflow: hidden;
            border-radius: 22px;
            background: white;
            box-shadow: 0 15px 45px rgba(30, 90, 48, 0.14);
            animation: appear 0.5s ease;
        }

        .welcome-panel {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 48px 38px;
            color: white;
            background: linear-gradient(145deg, #176b3a, #32a852);
        }

        .logo {
            margin-bottom: 22px;
            font-size: 48px;
        }

        .welcome-panel h1 {
            margin-bottom: 18px;
            font-size: 31px;
            line-height: 1.3;
        }

        .welcome-panel p {
            color: #edfff1;
            font-size: 15px;
            line-height: 1.8;
        }

        .welcome-panel ul {
            margin-top: 25px;
            list-style: none;
        }

        .welcome-panel li {
            margin: 15px 0;
            line-height: 1.5;
        }

        .form-panel {
            padding: 50px 45px;
            align-self: center;
        }

        .form-panel h2 {
            margin-bottom: 9px;
            color: #176b3a;
            font-size: 28px;
        }

        .subtitle {
            margin-bottom: 28px;
            color: #748078;
            font-size: 14px;
            line-height: 1.6;
        }

        .message {
            margin-bottom: 20px;
            padding: 13px 15px;
            border: 1px solid #f0b7b7;
            border-radius: 9px;
            background: #fff0f0;
            color: #a52828;
            font-size: 14px;
            line-height: 1.5;
        }

        .form-group {
            margin-bottom: 21px;
        }

        label {
            display: block;
            margin-bottom: 9px;
            color: #35453a;
            font-size: 14px;
            font-weight: 600;
        }

        input {
            width: 100%;
            padding: 14px;
            border: 1px solid #d5e1d8;
            border-radius: 9px;
            outline: none;
            background: #fcfffc;
            font-size: 14px;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        input:hover {
            border-color: #8bc79a;
        }

        input:focus {
            border-color: #2b9c4b;
            box-shadow: 0 0 0 3px rgba(43, 156, 75, 0.12);
        }

        .password-wrapper {
            position: relative;
        }

        .password-wrapper input {
            padding-right: 70px;
        }

        .toggle-password {
            position: absolute;
            top: 50%;
            right: 13px;
            transform: translateY(-50%);
            border: none;
            background: none;
            color: #258344;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
        }

        .login-button {
            width: 100%;
            margin-top: 5px;
            padding: 15px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, #218442, #35a653);
            color: white;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .login-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 7px 18px rgba(33, 132, 66, 0.24);
        }

        .register-link {
            margin-top: 25px;
            color: #6f7b72;
            font-size: 14px;
            text-align: center;
        }

        .register-link a {
            color: #218442;
            font-weight: bold;
            text-decoration: none;
        }

        .register-link a:hover {
            text-decoration: underline;
        }

        @keyframes appear {
            from {
                opacity: 0;
                transform: translateY(12px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (max-width: 720px) {
            body {
                padding: 14px;
            }

            .container {
                grid-template-columns: 1fr;
            }

            .welcome-panel {
                padding: 30px 25px;
            }

            .welcome-panel h1 {
                font-size: 25px;
            }

            .welcome-panel ul {
                margin-top: 12px;
            }

            .form-panel {
                padding: 32px 24px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <section class="welcome-panel">
        <div class="logo">🥗</div>

        <h1>Welcome Back!</h1>

        <p>
            Log in to your Smart Food Nutrition account and
            continue your journey toward a healthier lifestyle.
        </p>

        <ul>
            <li>✓ Access your health profile</li>
            <li>✓ View personalized meal recommendations</li>
            <li>✓ Track your nutrition goals</li>
            <li>✓ Make healthier food choices</li>
        </ul>
    </section>

    <section class="form-panel">

        <h2>Login to Your Account</h2>

        <p class="subtitle">
            Enter your registered email address and password.
        </p>

        <?php if ($message !== ""): ?>
            <div class="message" role="alert">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION['login_csrf'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <div class="form-group">
                <label for="EmailAddress">Email Address</label>

                <input
                    type="email"
                    id="EmailAddress"
                    name="EmailAddress"
                    placeholder="Enter your registered email"
                    value="<?= htmlspecialchars(
                        $email,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                    maxlength="100"
                    autocomplete="username"
                    required
                >
            </div>

            <div class="form-group">
                <label for="Password">Password</label>

                <div class="password-wrapper">
                    <input
                        type="password"
                        id="Password"
                        name="Password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        class="toggle-password"
                        type="button"
                        onclick="togglePassword()"
                        id="toggleButton"
                    >Show</button>
                </div>
            </div>

            <button type="submit" class="login-button">
                Login
            </button>

        </form>

        <p class="register-link">
            Don't have an account?
            <a href="register.php">Create an account</a>
        </p>

    </section>

</div>

<script>
    function togglePassword() {
        const passwordField = document.getElementById("Password");
        const button = document.getElementById("toggleButton");

        if (passwordField.type === "password") {
            passwordField.type = "text";
            button.textContent = "Hide";
        } else {
            passwordField.type = "password";
            button.textContent = "Show";
        }
    }
</script>

</body>
</html>
