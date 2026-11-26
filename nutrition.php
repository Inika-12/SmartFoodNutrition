
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once 'database.php';

$userId = (int) $_SESSION['user_id'];

$message = "";
$messageType = "error";
$result = null;

// CSRF protection
if (empty($_SESSION['nutrition_csrf'])) {
    $_SESSION['nutrition_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['nutrition_csrf'];

// Get user and health profile information
$stmt = $conn->prepare(
    "SELECT
        u.FullName,
        u.Gender,
        u.Age,
        h.height_cm,
        h.weight_kg,
        h.activity_level,
        h.health_goal
     FROM users u
     INNER JOIN health_profiles h ON u.id = h.user_id
     WHERE u.id = ?"
);

$stmt->bind_param("i", $userId);
$stmt->execute();

$data = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Check whether the health profile exists
if (!$data) {
    $profileMissing = true;
} else {
    $profileMissing = false;
}

// Activity multipliers
$activityMultipliers = [
    "Sedentary" => 1.2,
    "Lightly Active" => 1.375,
    "Moderately Active" => 1.55,
    "Very Active" => 1.725,
    "Extra Active" => 1.9
];

// Calculate nutrition
if ($_SERVER["REQUEST_METHOD"] === "POST" && !$profileMissing) {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)) {

        $message = "Invalid request. Please refresh the page.";

    } else {

        $height = (float) $data['height_cm'];
        $weight = (float) $data['weight_kg'];
        $age = (int) $data['Age'];
        $gender = strtolower(trim($data['Gender'] ?? ''));
        $activity = $data['activity_level'];
        $goal = $data['health_goal'];

        if (
            $height < 50 || $height > 250 ||
            $weight < 10 || $weight > 500 ||
            $age < 1 || $age > 120 ||
            !isset($activityMultipliers[$activity])
        ) {
            $message = "Your health profile contains invalid information. Please update it.";

        } else {

            // Convert height from cm to metres
            $heightMetres = $height / 100;

            // 1. BMI Calculation
            $bmi = $weight / ($heightMetres * $heightMetres);

            // 2. BMR Calculation using Mifflin-St Jeor equation
            // Male: +5
            // Female: -161
            // Other: midpoint approximation (-78)

            if ($gender === "male") {
                $genderConstant = 5;
            } elseif ($gender === "female") {
                $genderConstant = -161;
            } else {
                $genderConstant = -78;
            }

            $bmr = (10 * $weight)
                 + (6.25 * $height)
                 - (5 * $age)
                 + $genderConstant;

            // 3. TDEE Calculation
            $activityMultiplier = $activityMultipliers[$activity];

            $tdee = $bmr * $activityMultiplier;

            // 4. Daily calorie target based on health goal
            switch ($goal) {

                case "Weight Loss":
                    $dailyCalories = $tdee - 500;
                    break;

                case "Weight Gain":
                    $dailyCalories = $tdee + 300;
                    break;

                case "Weight Maintenance":
                case "Healthy Eating":
                default:
                    $dailyCalories = $tdee;
                    break;
            }

            // Avoid displaying a negative or extremely low target.
            // This is a software safeguard, not a personalized clinical target.
            $dailyCalories = max(0, $dailyCalories);

            // Determine BMI category for adults
            if ($bmi < 18.5) {
                $bmiCategory = "Underweight";
            } elseif ($bmi < 25) {
                $bmiCategory = "Normal weight";
            } elseif ($bmi < 30) {
                $bmiCategory = "Overweight";
            } else {
                $bmiCategory = "Obesity range";
            }

            // Save calculation in database
            $saveStmt = $conn->prepare(
                "INSERT INTO nutrition_records
                (user_id, bmi, bmr, tdee, daily_calories)
                VALUES (?, ?, ?, ?, ?)"
            );

            $saveStmt->bind_param(
                "idddd",
                $userId,
                $bmi,
                $bmr,
                $tdee,
                $dailyCalories
            );

            if ($saveStmt->execute()) {

                $result = [
                    "bmi" => $bmi,
                    "bmiCategory" => $bmiCategory,
                    "bmr" => $bmr,
                    "tdee" => $tdee,
                    "dailyCalories" => $dailyCalories,
                    "activity" => $activity,
                    "goal" => $goal
                ];

                $messageType = "success";
                $message = "Your nutrition calculation is complete.";

            } else {
                $message = "Unable to save your nutrition results. Please try again.";
            }

            $saveStmt->close();
        }
    }
}

// Escape output
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Nutrition Calculation | Smart Food Nutrition</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f3f7f4;
    color: #26372d;
}

.navbar {
    background: #176b45;
    color: white;
    padding: 18px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.brand {
    font-size: 21px;
    font-weight: bold;
}

.navbar a {
    color: white;
    text-decoration: none;
    margin-left: 18px;
    font-size: 14px;
}

.navbar a:hover {
    text-decoration: underline;
}

.container {
    max-width: 1100px;
    margin: 35px auto;
    padding: 0 20px;
}

.heading {
    margin-bottom: 25px;
}

.heading h1 {
    color: #176b45;
    font-size: 30px;
    margin-bottom: 10px;
}

.heading p {
    color: #718078;
    line-height: 1.6;
}

.card {
    background: white;
    padding: 27px;
    border-radius: 14px;
    box-shadow: 0 5px 20px rgba(0, 0, 0, 0.06);
    margin-bottom: 25px;
}

.card h2 {
    color: #176b45;
    margin-bottom: 12px;
    font-size: 21px;
}

.info-text {
    color: #77847b;
    font-size: 14px;
    line-height: 1.6;
    margin-bottom: 22px;
}

.message {
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
    line-height: 1.5;
}

.success {
    background: #e4f6eb;
    color: #176b45;
}

.error {
    background: #fff0ee;
    color: #b42318;
}

.profile-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}

.profile-item {
    background: #f3f8f4;
    padding: 18px;
    border-radius: 10px;
}

.profile-item span {
    display: block;
    color: #718078;
    font-size: 13px;
    margin-bottom: 8px;
}

.profile-item strong {
    color: #176b45;
    font-size: 17px;
}

.btn {
    display: inline-block;
    padding: 13px 22px;
    border: none;
    border-radius: 8px;
    background: #198754;
    color: white;
    text-decoration: none;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
}

.btn:hover {
    background: #146c43;
}

.result-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
    margin-top: 22px;
}

.result-box {
    padding: 22px;
    background: #f2f8f3;
    border: 1px solid #dcece0;
    border-radius: 11px;
}

.result-box span {
    display: block;
    color: #718078;
    font-size: 14px;
    margin-bottom: 12px;
}

.result-box h3 {
    color: #176b45;
    font-size: 27px;
}

.result-box small {
    color: #718078;
    display: block;
    margin-top: 7px;
}

.calorie-box {
    background: #176b45;
    color: white;
    padding: 25px;
    border-radius: 12px;
    margin-top: 20px;
}

.calorie-box h3 {
    font-size: 17px;
    margin-bottom: 12px;
}

.calorie-box .number {
    font-size: 34px;
    font-weight: bold;
}

.calorie-box p {
    font-size: 13px;
    margin-top: 8px;
    line-height: 1.6;
}

.note {
    margin-top: 20px;
    padding: 15px;
    background: #fff8e8;
    border-radius: 8px;
    color: #735b24;
    font-size: 13px;
    line-height: 1.6;
}

.footer {
    text-align: center;
    color: #78847c;
    padding: 25px;
    font-size: 13px;
}

@media(max-width: 750px) {

    .profile-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .result-grid {
        grid-template-columns: 1fr;
    }

    .navbar a {
        margin-left: 0;
        margin-right: 12px;
        display: inline-block;
        margin-top: 8px;
    }

    .heading h1 {
        font-size: 25px;
    }
}

@media(max-width: 450px) {
    .profile-grid {
        grid-template-columns: 1fr;
    }
}

</style>
</head>

<body>

<header class="navbar">

    <div class="brand">SmartFood Nutrition</div>

    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="health_profile.php">Health Profile</a>
        <a href="nutrition.php">Nutrition</a>
        <a href="recommendations.php">Recommendations</a>
        <a href="logout.php">Logout</a>
    </nav>

</header>

<main class="container">

    <section class="heading">
        <h1>Nutrition Calculation</h1>

        <p>
            Understand your body's estimated energy requirements
            using your personal health information.
        </p>
    </section>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo e($messageType); ?>">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($profileMissing): ?>

        <section class="card">
            <h2>Health Profile Required</h2>

            <p class="info-text">
                Please complete your health profile before using
                the nutrition calculation module.
            </p>

            <a href="health_profile.php" class="btn">
                Complete Health Profile
            </a>
        </section>

    <?php else: ?>

        <!-- USER INFORMATION -->

        <section class="card">

            <h2>Your Health Information</h2>

            <p class="info-text">
                The following details are retrieved from your
                saved health profile and registration information.
            </p>

            <div class="profile-grid">

                <div class="profile-item">
                    <span>Full Name</span>
                    <strong><?php echo e($data['FullName']); ?></strong>
                </div>

                <div class="profile-item">
                    <span>Age</span>
                    <strong><?php echo e($data['Age']); ?> years</strong>
                </div>

                <div class="profile-item">
                    <span>Gender</span>
                    <strong><?php echo e($data['Gender']); ?></strong>
                </div>

                <div class="profile-item">
                    <span>Height</span>
                    <strong><?php echo e($data['height_cm']); ?> cm</strong>
                </div>

                <div class="profile-item">
                    <span>Weight</span>
                    <strong><?php echo e($data['weight_kg']); ?> kg</strong>
                </div>

                <div class="profile-item">
                    <span>Activity Level</span>
                    <strong><?php echo e($data['activity_level']); ?></strong>
                </div>

                <div class="profile-item">
                    <span>Diet Preference</span>
                    <strong><?php echo e($data['diet_preference']); ?></strong>
                </div>

                <div class="profile-item">
                    <span>Health Goal</span>
                    <strong><?php echo e($data['health_goal']); ?></strong>
                </div>

            </div>

            <a href="health_profile.php" class="btn">
                Update Health Profile
            </a>

        </section>

        <!-- CALCULATION BUTTON -->

        <section class="card">

            <h2>Calculate Your Nutrition Requirements</h2>

            <p class="info-text">
                Click the button below to calculate your BMI,
                BMR, TDEE, and estimated daily calorie target.
            </p>

            <form method="POST" action="nutrition.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo e($csrfToken); ?>"
                >

                <button type="submit" class="btn">
                    Calculate Nutrition
                </button>

            </form>

        </section>

        <!-- CALCULATION RESULTS -->

        <?php if ($result !== null): ?>

            <section class="card">

                <h2>Your Nutrition Results</h2>

                <p class="info-text">
                    These results are estimates based on the
                    information in your health profile.
                </p>

                <div class="result-grid">

                    <div class="result-box">
                        <span>Body Mass Index (BMI)</span>

                        <h3>
                            <?php echo number_format($result['bmi'], 2); ?>
                        </h3>

                        <small>
                            <?php echo e($result['bmiCategory']); ?>
                        </small>
                    </div>

                    <div class="result-box">
                        <span>Basal Metabolic Rate (BMR)</span>

                        <h3>
                            <?php echo number_format($result['bmr'], 0); ?>
                        </h3>

                        <small>Estimated calories per day</small>
                    </div>

                    <div class="result-box">
                        <span>Total Daily Energy Expenditure (TDEE)</span>

                        <h3>
                            <?php echo number_format($result['tdee'], 0); ?>
                        </h3>

                        <small>Estimated calories per day</small>
                    </div>

                    <div class="result-box">
                        <span>Health Goal</span>

                        <h3 style="font-size:21px;">
                            <?php echo e($result['goal']); ?>
                        </h3>

                        <small>Selected health goal</small>
                    </div>

                </div>

                <div class="calorie-box">

                    <h3>Recommended Daily Calorie Target</h3>

                    <div class="number">
                        <?php
                        echo number_format(
                            $result['dailyCalories'],
                            0
                        );
                        ?>
                        kcal
                    </div>

                    <p>
                        This is an estimated calorie target based
                        on your selected health goal and activity level.
                    </p>

                </div>

                <div class="note">
                    <strong>Important:</strong>
                    These calculations are educational estimates,
                    not medical advice or a personalized clinical diet plan.
                    Adult BMI categories are not suitable for children
                    and teenagers. Calorie targets should be reviewed
                    with a qualified healthcare professional, especially
                    if you are under 18, pregnant, or have medical or
                    nutritional needs.
                </div>

            </section>

        <?php endif; ?>

    <?php endif; ?>

</main>

<footer class="footer">
    Smart Food Nutrition &amp; Personalized Meal Recommendation System
</footer>

</body>
</html>
