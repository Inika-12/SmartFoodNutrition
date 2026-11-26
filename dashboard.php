
<?php
session_start();

// Protect the dashboard: only logged-in users can access it.
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once 'database.php';

// Get the latest name and email from the database.
$userId = (int) $_SESSION['user_id'];

$stmt = $conn->prepare(
    "SELECT FullName, EmailAddress FROM users WHERE id = ? LIMIT 1"
);

$stmt->bind_param("i", $userId);
$stmt->execute();
$stmt->bind_result($fullName, $email);

$userFound = $stmt->fetch();
$stmt->close();

if (!$userFound) {
    $_SESSION = [];
    session_destroy();
    header("Location: login.php");
    exit;
}

// Refresh session details from the database.
$_SESSION['full_name'] = $fullName;
$_SESSION['email'] = $email;

// Create a token to protect the logout form.
if (empty($_SESSION['logout_csrf'])) {
    $_SESSION['logout_csrf'] = bin2hex(random_bytes(32));
}

$displayName = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
$displayEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
$initial = htmlspecialchars(
    mb_strtoupper(mb_substr($fullName, 0, 1)),
    ENT_QUOTES,
    'UTF-8'
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard | Smart Food Nutrition</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --green: #218442;
            --dark-green: #176b3a;
            --light-green: #eaf7ed;
            --text: #26352a;
            --muted: #77827a;
            --border: #e3ebe5;
            --white: #ffffff;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #f5f8f5;
            color: var(--text);
        }

        .layout {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar */
        .sidebar {
            width: 255px;
            flex-shrink: 0;
            padding: 28px 18px;
            background: var(--white);
            border-right: 1px solid var(--border);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0 7px 38px;
        }

        .brand-icon {
            font-size: 31px;
        }

        .brand-name {
            color: var(--dark-green);
            font-size: 17px;
            font-weight: 800;
            line-height: 1.4;
        }

        .nav-heading {
            margin: 0 10px 12px;
            color: #9aa39c;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1.2px;
            text-transform: uppercase;
        }

        .nav-link {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 7px;
            padding: 13px 14px;
            border-radius: 9px;
            color: #66736a;
            font-size: 14px;
            text-decoration: none;
            transition: 0.2s;
        }

        .nav-link:hover,
        .nav-link.active {
            background: var(--light-green);
            color: var(--dark-green);
        }

        .nav-link.active {
            font-weight: 700;
        }

        .nav-icon {
            width: 22px;
            text-align: center;
            font-size: 17px;
        }

        .sidebar-note {
            margin-top: 35px;
            padding: 16px;
            border-radius: 12px;
            background: #f1f9f2;
            color: #5c7562;
            font-size: 12px;
            line-height: 1.7;
        }

        /* Main content */
        .main {
            min-width: 0;
            flex: 1;
            padding: 28px 35px;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 32px;
        }

        .page-title {
            font-size: 25px;
            color: var(--text);
        }

        .page-subtitle {
            margin-top: 7px;
            color: var(--muted);
            font-size: 13px;
        }

        .user-area {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .avatar {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 43px;
            height: 43px;
            border-radius: 50%;
            background: var(--light-green);
            color: var(--dark-green);
            font-size: 17px;
            font-weight: 800;
        }

        .user-info {
            max-width: 200px;
        }

        .user-name {
            font-size: 13px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .user-email {
            margin-top: 4px;
            color: var(--muted);
            font-size: 11px;
            overflow-wrap: anywhere;
        }

        .logout-button {
            padding: 10px 13px;
            border: 1px solid #dbe7dd;
            border-radius: 8px;
            background: white;
            color: #a33c3c;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s;
        }

        .logout-button:hover {
            background: #fff0f0;
            border-color: #e9baba;
        }

        /* Welcome banner */
        .welcome-banner {
            position: relative;
            overflow: hidden;
            margin-bottom: 28px;
            padding: 32px;
            border-radius: 17px;
            background: linear-gradient(120deg, #176b3a, #39a958);
            color: white;
        }

        .welcome-banner h2 {
            margin-bottom: 12px;
            font-size: 27px;
        }

        .welcome-banner p {
            max-width: 540px;
            color: #effff1;
            font-size: 14px;
            line-height: 1.8;
        }

        .welcome-emoji {
            position: absolute;
            right: 35px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 83px;
            opacity: 0.9;
        }

        .section-title {
            margin-bottom: 17px;
            font-size: 18px;
        }

        /* Summary cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 17px;
            margin-bottom: 30px;
        }

        .stat-card {
            min-width: 0;
            padding: 21px 18px;
            border: 1px solid var(--border);
            border-radius: 13px;
            background: white;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(40, 80, 50, 0.07);
        }

        .stat-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 42px;
            height: 42px;
            margin-bottom: 17px;
            border-radius: 11px;
            background: var(--light-green);
            font-size: 21px;
        }

        .stat-label {
            margin-bottom: 9px;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.5;
        }

        .stat-value {
            color: var(--dark-green);
            font-size: 19px;
            font-weight: 800;
            overflow-wrap: anywhere;
        }

        .stat-note {
            margin-top: 8px;
            color: #89938b;
            font-size: 11px;
            line-height: 1.5;
        }

        /* Module cards */
        .modules-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .module-card {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            min-width: 0;
            padding: 23px;
            border: 1px solid var(--border);
            border-radius: 13px;
            background: white;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .module-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(40, 80, 50, 0.06);
        }

        .module-icon {
            margin-bottom: 14px;
            font-size: 29px;
        }

        .module-card h4 {
            margin-bottom: 9px;
            font-size: 16px;
        }

        .module-card p {
            margin-bottom: 18px;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.7;
        }

        .module-button {
            display: inline-block;
            margin-top: auto;
            padding: 10px 14px;
            border: 1px solid #d4e9d9;
            border-radius: 8px;
            background: #f2faf3;
            color: var(--dark-green);
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
        }

        .module-button:hover {
            background: #e4f5e8;
        }

        .coming-soon {
            display: inline-block;
            margin-top: auto;
            padding: 8px 11px;
            border-radius: 7px;
            background: #f0f2f0;
            color: #69756c;
            font-size: 11px;
            font-weight: 700;
        }

        .footer {
            padding: 28px 0 5px;
            color: #8a958d;
            font-size: 12px;
            text-align: center;
        }

        @media (max-width: 1100px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .main {
                padding: 25px;
            }
        }

        @media (max-width: 760px) {
            .layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                padding: 18px;
                border-right: none;
                border-bottom: 1px solid var(--border);
            }

            .brand {
                margin-bottom: 20px;
            }

            .nav-heading {
                margin-top: 12px;
            }

            .sidebar nav {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 4px;
            }

            .nav-link {
                margin: 0;
                padding: 11px 8px;
                font-size: 12px;
            }

            .sidebar-note {
                margin-top: 18px;
            }

            .main {
                padding: 20px 16px;
            }

            .topbar {
                align-items: flex-start;
                flex-wrap: wrap;
            }

            .page-title {
                font-size: 22px;
            }

            .user-area {
                flex-wrap: wrap;
            }

            .user-info {
                max-width: 150px;
            }

            .welcome-banner {
                padding: 25px 21px;
            }

            .welcome-banner h2 {
                max-width: 80%;
                font-size: 23px;
            }

            .welcome-emoji {
                right: 15px;
                font-size: 50px;
                opacity: 0.65;
            }

            .modules-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 420px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }

            .user-area {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<div class="layout">

    <!-- Sidebar navigation -->
    <aside class="sidebar">

        <div class="brand">
            <span class="brand-icon">🥗</span>
            <span class="brand-name">
                Smart Food<br>Nutrition
            </span>
        </div>

        <p class="nav-heading">Main Menu</p>

        <nav>
            <a href="dashboard.php" class="nav-link active">
                <span class="nav-icon">⌂</span>
                Dashboard
            </a>

            <a href="health_profile.php" class="nav-link">
                <span class="nav-icon">♥</span>
                Health Profile
            </a>

            <a href="nutrition.php" class="nav-link">
                <span class="nav-icon">📊</span>
                Nutrition Calculator
            </a>

            <a href="foods.php" class="nav-link">
                <span class="nav-icon">🍎</span>
                Food Management
            </a>

            <a href="recommendations.php" class="nav-link">
                <span class="nav-icon">🍽</span>
                Meal Recommendations
            </a>
        </nav>

        <div class="sidebar-note">
            <strong>Your healthy journey starts here!</strong><br>
            Complete your health profile to prepare for
            personalized nutrition recommendations.
        </div>

    </aside>

    <!-- Dashboard main content -->
    <main class="main">

        <header class="topbar">
            <div>
                <h1 class="page-title">Dashboard</h1>
                <p class="page-subtitle">
                    Your personal nutrition overview
                </p>
            </div>

            <div class="user-area">
                <div class="avatar"><?= $initial ?></div>

                <div class="user-info">
                    <div class="user-name"><?= $displayName ?></div>
                    <div class="user-email"><?= $displayEmail ?></div>
                </div>

                <form action="logout.php" method="POST">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars(
                            $_SESSION['logout_csrf'],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                    >
                    <button type="submit" class="logout-button">
                        Logout
                    </button>
                </form>
            </div>
        </header>

        <!-- Welcome banner -->
        <section class="welcome-banner">
            <h2>Hello, <?= $displayName ?>! 👋</h2>

            <p>
                Welcome to your Smart Food Nutrition dashboard.
                Explore your health profile, understand your nutrition
                needs, and work toward healthier eating habits.
            </p>

            <div class="welcome-emoji">🥑</div>
        </section>

        <!-- Overview cards -->
        <h3 class="section-title">Your Overview</h3>

        <section class="stats-grid">

            <article class="stat-card">
                <div class="stat-icon">👤</div>
                <p class="stat-label">Health Profile</p>
                <p class="stat-value">Not set up</p>
                <p class="stat-note">
                    Add your height, weight and activity level.
                </p>
            </article>

            <article class="stat-card">
                <div class="stat-icon">⚖️</div>
                <p class="stat-label">Body Mass Index</p>
                <p class="stat-value">--</p>
                <p class="stat-note">
                    Complete your health profile to calculate BMI.
                </p>
            </article>

            <article class="stat-card">
                <div class="stat-icon">🔥</div>
                <p class="stat-label">Daily Calorie Needs</p>
                <p class="stat-value">-- kcal</p>
                <p class="stat-note">
                    Your estimated needs will appear after calculation.
                </p>
            </article>

            <article class="stat-card">
                <div class="stat-icon">🍽️</div>
                <p class="stat-label">Meal Recommendations</p>
                <p class="stat-value">Not available yet</p>
                <p class="stat-note">
                    Recommendations will be generated after
                    your nutrition profile is completed.
                </p>
            </article>

        </section>

        <!-- Project modules -->
        <h3 class="section-title">Explore Your Nutrition Tools</h3>

        <section class="modules-grid">

            <article class="module-card">
                <div class="module-icon">💚</div>
                <h4>User Health Profile</h4>
                <p>
                    Add your personal health information, height,
                    weight, activity level and dietary preferences.
                </p>
                <span class="coming-soon">Coming next</span>
            </article>

            <article class="module-card">
                <div class="module-icon">📈</div>
                <h4>Nutrition Calculator</h4>
                <p>
                    Calculate BMI and estimate daily calorie
                    requirements using your health information.
                </p>
                <span class="coming-soon">Coming soon</span>
            </article>

            <article class="module-card">
                <div class="module-icon">🥦</div>
                <h4>Food & Nutrition Management</h4>
                <p>
                    Explore foods and their nutritional values,
                    including calories, protein, carbohydrates and fat.
                </p>
                <span class="coming-soon">Coming soon</span>
            </article>

            <article class="module-card">
                <div class="module-icon">🍱</div>
                <h4>Personalized Meal Recommendation</h4>
                <p>
                    Prepare to discover meal suggestions based on
                    your nutrition needs and dietary preferences.
                </p>
                <span class="coming-soon">Coming soon</span>
            </article>

        </section>

        <footer class="footer">
            Smart Food Nutrition & Personalized Meal Recommendation System
            <br>
            Eat well. Live well.
        </footer>

    </main>

</div>

</body>
</html>
