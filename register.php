
<?php
session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax'
]);
session_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once 'database.php';

if (empty($_SESSION['register_csrf'])) {
    $_SESSION['register_csrf'] = bin2hex(random_bytes(32));
}

$message = "";
$messageType = "";

$name = "";
$email = "";
$gender = "";
$age = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrfToken = $_POST["csrf_token"] ?? "";
    if (!is_string($csrfToken) || !hash_equals($_SESSION['register_csrf'], $csrfToken)) {
        $message = "Your session has expired. Please refresh the page and try again.";
        $messageType = "error";
    } else {
        $name = trim($_POST["FullName"] ?? "");
    $email = trim($_POST["EmailAddress"] ?? "");
    $password = $_POST["Password"] ?? "";
    $confirmPassword = $_POST["ConfirmPassword"] ?? "";
    $gender = $_POST["Gender"] ?? "";
    $ageInput = $_POST["Age"] ?? "";
    $age = filter_var($ageInput, FILTER_VALIDATE_INT);

    // 1. Validate full name
    if (
        strlen($name) > 400 ||
        !preg_match(
            "/^[\p{L}\p{M}]+(?:[ .'-][\p{L}\p{M}]+)*$/u",
            $name
        ) ||
        !preg_match('/^.{2,100}$/us', $name)
    ) {
        $message = "Enter a valid full name (2–100 characters).";
        $messageType = "error";
    }

    // 2. Validate email
    elseif (
        strlen($email) > 100 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {
        $message = "Please enter a valid email address.";
        $messageType = "error";
    }

    // 3. Validate password
    elseif (
        strlen($password) < 8 ||
        strlen($password) > 72 ||
        !preg_match('/[A-Z]/', $password) ||
        !preg_match('/[a-z]/', $password) ||
        !preg_match('/[0-9]/', $password) ||
        !preg_match('/[^a-zA-Z0-9]/', $password)
    ) {
        $message = "Password must be 8–72 bytes and include uppercase, lowercase, a number, and a special character.";
        $messageType = "error";
    }

    // 4. Confirm password
    elseif ($password !== $confirmPassword) {
        $message = "Password and Confirm Password do not match.";
        $messageType = "error";
    }

    // 5. Validate gender
    elseif (!in_array($gender, ["Male", "Female", "Other"], true)) {
        $message = "Please select a valid gender.";
        $messageType = "error";
    }

    // 6. Validate age
    elseif (
        $age === false ||
        $age < 1 ||
        $age > 120
    ) {
        $message = "Please enter an age between 1 and 120.";
        $messageType = "error";
    }

    else {
        try {
            // Check whether this email already exists
            $check = $conn->prepare(
                "SELECT id FROM users WHERE EmailAddress = ?"
            );

            $check->bind_param("s", $email);
            $check->execute();
            $check->store_result();

            $emailExists = ($check->num_rows > 0);
            $check->close();

            if ($emailExists) {
                $message = "An account with this email already exists. Please log in.";
                $messageType = "error";
            } else {
                // Hash the password before saving it
                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Insert the registration details
                $stmt = $conn->prepare(
                    "INSERT INTO users
                    (FullName, EmailAddress, `Password`, Gender, Age)
                    VALUES (?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "ssssi",
                    $name,
                    $email,
                    $hashedPassword,
                    $gender,
                    $age
                );

                // Execute only once
                $stmt->execute();
                $stmt->close();

                $message = "Registration successful! Your account has been created. You can now log in.";
                $messageType = "success";

                // Clear form values after successful registration
                $name = "";
                $email = "";
                $gender = "";
                $age = "";
            }

        } catch (mysqli_sql_exception $e) {
            // Duplicate email protection, including simultaneous requests
            if ((int)$e->getCode() === 1062) {
                $message = "An account with this email already exists. Please log in.";
                $messageType = "error";
            } else {
                error_log("Registration error: " . $e->getMessage());
                $message = "Registration failed due to a database error. Please try again.";
                $messageType = "error";
            }
        }
    }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Account | Smart Food Nutrition</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 25px;
            background: linear-gradient(135deg, #e9f8ed, #f5fff7);
            color: #26352a;
        }

        .container {
            width: 100%;
            max-width: 1050px;
            display: grid;
            grid-template-columns: 0.85fr 1.15fr;
            background: #ffffff;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 15px 45px rgba(30, 90, 48, 0.14);
            animation: appear 0.6s ease;
        }

        .welcome-panel {
            background: linear-gradient(145deg, #176b3a, #32a852);
            color: white;
            padding: 55px 38px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .logo {
            font-size: 42px;
            margin-bottom: 20px;
        }

        .welcome-panel h1 {
            font-size: 30px;
            line-height: 1.3;
            margin-bottom: 18px;
        }

        .welcome-panel p {
            line-height: 1.8;
            color: #edfff1;
            font-size: 15px;
        }

        .welcome-panel ul {
            list-style: none;
            margin-top: 28px;
        }

        .welcome-panel li {
            margin: 15px 0;
            line-height: 1.5;
        }

        .form-panel {
            padding: 42px 45px;
        }

        .form-panel h2 {
            font-size: 27px;
            color: #176b3a;
            margin-bottom: 8px;
        }

        .subtitle {
            color: #748078;
            margin-bottom: 25px;
            line-height: 1.5;
            font-size: 14px;
        }

        .message {
            padding: 13px 15px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 14px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .success {
            background: #e5f8e9;
            border: 1px solid #a6ddb1;
            color: #176b3a;
        }

        .error {
            background: #fff0f0;
            border: 1px solid #f0b7b7;
            color: #a52828;
        }

        .form-group {
            margin-bottom: 17px;
        }

        label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
            color: #35453a;
        }

        input, select {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid #d5e1d8;
            border-radius: 9px;
            font-size: 14px;
            background: #fcfffc;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        input:focus, select:focus {
            border-color: #2b9c4b;
            box-shadow: 0 0 0 3px rgba(43, 156, 75, 0.12);
        }

        input:hover, select:hover {
            border-color: #8bc79a;
        }

        .password-wrapper {
            position: relative;
        }

        .password-wrapper input {
            padding-right: 75px;
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: none;
            color: #258344;
            cursor: pointer;
            font-weight: 600;
            font-size: 12px;
        }

        .hint {
            font-size: 12px;
            color: #748078;
            margin-top: 7px;
            line-height: 1.5;
        }

        .password-rules {
            font-size: 12px;
            line-height: 1.8;
            margin-top: 8px;
            color: #77827a;
        }

        .password-rules span {
            display: block;
        }

        .password-rules .valid {
            color: #19813a;
        }

        .password-rules .valid::before {
            content: "✓ ";
        }

        .password-rules .invalid::before {
            content: "○ ";
        }

        .match-message {
            font-size: 12px;
            margin-top: 7px;
        }

        .create-button {
            width: 100%;
            padding: 15px;
            margin-top: 5px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, #218442, #35a653);
            color: white;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .create-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 7px 18px rgba(33, 132, 66, 0.24);
        }

        .login-link {
            text-align: center;
            margin-top: 22px;
            font-size: 14px;
            color: #6f7b72;
        }

        .login-link a {
            color: #218442;
            font-weight: 700;
            text-decoration: none;
        }

        .login-link a:hover {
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

        @media (max-width: 760px) {
            body {
                padding: 15px;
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
                margin-top: 15px;
            }

            .form-panel {
                padding: 30px 24px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <section class="welcome-panel">
        <div class="logo">🥗</div>

        <h1>Eat Healthy.<br>Live Better.</h1>

        <p>
            Welcome to Smart Food Nutrition, your personal
            companion for healthier food choices and
            personalized meal recommendations.
        </p>

        <ul>
            <li>✓ Personalized nutrition guidance</li>
            <li>✓ Healthy food recommendations</li>
            <li>✓ Track your health profile</li>
            <li>✓ Build better eating habits</li>
        </ul>
    </section>

    <section class="form-panel">

        <h2>Create Your Account</h2>

        <p class="subtitle">
            Register below to begin your healthy lifestyle journey.
        </p>

        <?php if ($message !== ""): ?>
            <div class="message <?= htmlspecialchars($messageType) ?>"
                 role="status">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <form method="POST"
              action=""
              id="registerForm"
              autocomplete="on">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['register_csrf'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="form-group">
                <label for="FullName">Full Name</label>
                <input
                    type="text"
                    id="FullName"
                    name="FullName"
                    placeholder="Enter your full name"
                    value="<?= htmlspecialchars($name) ?>"
                    minlength="2"
                    maxlength="100"
                    autocomplete="name"
                    required
                >
                <p class="hint">
                    Use 2–100 characters. Letters, spaces, dots,
                    apostrophes and hyphens are allowed.
                </p>
            </div>

            <div class="form-group">
                <label for="EmailAddress">Email Address</label>
                <input
                    type="email"
                    id="EmailAddress"
                    name="EmailAddress"
                    placeholder="example@email.com"
                    value="<?= htmlspecialchars($email) ?>"
                    maxlength="100"
                    autocomplete="email"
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
                        placeholder="Create a strong password"
                        minlength="8"
                        maxlength="72"
                        autocomplete="new-password"
                        required
                    >
                    <button
                        class="toggle-password"
                        type="button"
                        onclick="togglePassword('Password', this)"
                        aria-label="Show password"
                    >Show</button>
                </div>

                <div class="password-rules" id="passwordRules">
                    <span class="invalid" id="ruleLength">
                        8–72 bytes long
                    </span>
                    <span class="invalid" id="ruleUpper">
                        One uppercase letter
                    </span>
                    <span class="invalid" id="ruleLower">
                        One lowercase letter
                    </span>
                    <span class="invalid" id="ruleNumber">
                        One number
                    </span>
                    <span class="invalid" id="ruleSpecial">
                        One special character
                    </span>
                </div>
            </div>

            <div class="form-group">
                <label for="ConfirmPassword">Confirm Password</label>

                <div class="password-wrapper">
                    <input
                        type="password"
                        id="ConfirmPassword"
                        name="ConfirmPassword"
                        placeholder="Enter your password again"
                        maxlength="72"
                        autocomplete="new-password"
                        required
                    >
                    <button
                        class="toggle-password"
                        type="button"
                        onclick="togglePassword('ConfirmPassword', this)"
                        aria-label="Show confirm password"
                    >Show</button>
                </div>

                <p class="match-message" id="matchMessage"></p>
            </div>

            <div class="form-group">
                <label for="Gender">Gender</label>
                <select id="Gender" name="Gender" required>
                    <option value="">Select your gender</option>
                    <option value="Male"
                        <?= $gender === "Male" ? "selected" : "" ?>>
                        Male
                    </option>
                    <option value="Female"
                        <?= $gender === "Female" ? "selected" : "" ?>>
                        Female
                    </option>
                    <option value="Other"
                        <?= $gender === "Other" ? "selected" : "" ?>>
                        Other
                    </option>
                </select>
            </div>

            <div class="form-group">
                <label for="Age">Age</label>
                <input
                    type="number"
                    id="Age"
                    name="Age"
                    placeholder="Enter your age"
                    min="1"
                    max="120"
                    value="<?= htmlspecialchars((string)$age) ?>"
                    required
                >
            </div>

            <button type="submit" class="create-button">
                Create My Account
            </button>

        </form>

        <p class="login-link">
            Already have an account?
            <a href="login.php">Login here</a>
        </p>

    </section>

</div>

<script>
    function togglePassword(fieldId, button) {
        const field = document.getElementById(fieldId);

        if (field.type === "password") {
            field.type = "text";
            button.textContent = "Hide";
            button.setAttribute("aria-label", "Hide password");
        } else {
            field.type = "password";
            button.textContent = "Show";
            button.setAttribute("aria-label", "Show password");
        }
    }

    const password = document.getElementById("Password");
    const confirmPassword = document.getElementById("ConfirmPassword");
    const matchMessage = document.getElementById("matchMessage");

    function updateRule(id, passed) {
        const rule = document.getElementById(id);
        rule.classList.toggle("valid", passed);
        rule.classList.toggle("invalid", !passed);
    }

    function checkPasswordRules() {
        const value = password.value;
        const bytes = new TextEncoder().encode(value).length;

        updateRule("ruleLength", bytes >= 8 && bytes <= 72);
        updateRule("ruleUpper", /[A-Z]/.test(value));
        updateRule("ruleLower", /[a-z]/.test(value));
        updateRule("ruleNumber", /[0-9]/.test(value));
        updateRule("ruleSpecial", /[^a-zA-Z0-9]/.test(value));

        checkPasswordMatch();
    }

    function checkPasswordMatch() {
        if (confirmPassword.value === "") {
            matchMessage.textContent = "";
            return;
        }

        if (password.value === confirmPassword.value) {
            matchMessage.textContent = "Passwords match.";
            matchMessage.style.color = "#19813a";
        } else {
            matchMessage.textContent = "Passwords do not match.";
            matchMessage.style.color = "#b42323";
        }
    }

    password.addEventListener("input", checkPasswordRules);
    confirmPassword.addEventListener("input", checkPasswordMatch);

    document.getElementById("registerForm").addEventListener(
        "submit",
        function (event) {
            if (password.value !== confirmPassword.value) {
                event.preventDefault();
                alert("Password and Confirm Password do not match.");
                confirmPassword.focus();
                return;
            }

            const bytes = new TextEncoder().encode(password.value).length;

            if (bytes < 8 || bytes > 72) {
                event.preventDefault();
                alert("Password must be between 8 and 72 bytes.");
                password.focus();
            }
        }
    );
</script>

</body>
</html>
