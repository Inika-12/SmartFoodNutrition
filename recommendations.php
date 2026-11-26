
<?php
session_start();

require_once "database.php";

// Check whether the user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];

// Get the user's health profile
$profile_sql = "SELECT height_cm, weight_kg, diet_preference, health_goal
                FROM health_profiles
                WHERE user_id = ?";

$stmt = $conn->prepare($profile_sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$profile_result = $stmt->get_result();
$profile = $profile_result->fetch_assoc();
$stmt->close();

// Get the latest daily calorie requirement
$calorie_sql = "SELECT daily_calories
                FROM nutrition_records
                WHERE user_id = ?
                ORDER BY calculated_at DESC
                LIMIT 1";

$stmt = $conn->prepare($calorie_sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$calorie_result = $stmt->get_result();
$nutrition = $calorie_result->fetch_assoc();
$stmt->close();

$daily_calories = $nutrition ? (float)$nutrition['daily_calories'] : 0;

// Get available meal plans
$meal_sql = "SELECT * FROM meal_plans ORDER BY
             FIELD(meal_type, 'Breakfast', 'Lunch', 'Dinner', 'Snack'),
             meal_name";

$meal_result = $conn->query($meal_sql);

$recommended_meals = [];

$diet_preference = $profile['diet_preference'] ?? '';
$health_goal = $profile['health_goal'] ?? '';

// Check whether a meal matches the user's diet preference
function matchesDiet($mealDiet, $userDiet) {

    if ($mealDiet === 'All' || $userDiet === 'No Preference') {
        return true;
    }

    if ($mealDiet === $userDiet) {
        return true;
    }

    // Vegan meals are suitable for vegetarian and eggetarian users
    if ($mealDiet === 'Vegan' &&
        ($userDiet === 'Vegetarian' || $userDiet === 'Eggetarian')) {
        return true;
    }

    // Vegetarian meals are suitable for eggetarian users
    if ($mealDiet === 'Vegetarian' && $userDiet === 'Eggetarian') {
        return true;
    }

    // Vegetarian users can also have vegan meals
    return false;
}

// Filter meals according to health goal and diet
if ($profile && $meal_result) {

    while ($meal = $meal_result->fetch_assoc()) {

        $diet_match = matchesDiet(
            $meal['diet_type'],
            $diet_preference
        );

        $goal_match = (
            $meal['health_goal'] === 'All' ||
            $meal['health_goal'] === $health_goal
        );

        if ($diet_match && $goal_match) {
            $recommended_meals[] = $meal;
        }
    }
}

// Escape output safely
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Group meals by meal type
$meal_types = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Personalized Meal Recommendations</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f3f7f4;
    color: #26352b;
}

header {
    background: #198754;
    color: white;
    padding: 22px 7%;
}

header h1 {
    font-size: 25px;
    margin-bottom: 7px;
}

nav {
    background: white;
    padding: 15px 7%;
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.06);
}

nav a {
    text-decoration: none;
    color: #198754;
    font-weight: bold;
}

.container {
    width: 90%;
    max-width: 1150px;
    margin: 30px auto;
}

.summary {
    background: white;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.summary h2 {
    color: #198754;
    margin-bottom: 15px;
}

.summary p {
    margin: 9px 0;
    line-height: 1.5;
}

.section-title {
    color: #198754;
    margin: 28px 0 15px;
    font-size: 22px;
}

.meal-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
}

.meal-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
    border-top: 4px solid #198754;
}

.meal-card h3 {
    color: #198754;
    margin-bottom: 12px;
}

.meal-card p {
    margin: 9px 0;
    line-height: 1.5;
    font-size: 14px;
}

.meal-tag {
    display: inline-block;
    background: #e4f5eb;
    color: #167344;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
    margin-bottom: 12px;
}

.nutrition {
    background: #f0f8f3;
    padding: 12px;
    border-radius: 8px;
    margin-top: 12px;
    font-size: 13px;
    line-height: 1.8;
}

.message {
    background: white;
    padding: 22px;
    border-radius: 10px;
    margin-bottom: 20px;
    line-height: 1.7;
}

.action-link {
    display: inline-block;
    background: #198754;
    color: white;
    text-decoration: none;
    padding: 10px 17px;
    border-radius: 7px;
    margin-top: 12px;
}

.notice {
    background: #fff8df;
    border-left: 4px solid #e5b83f;
    padding: 15px;
    margin-top: 25px;
    line-height: 1.6;
    font-size: 13px;
}

@media(max-width: 600px) {
    header {
        padding: 20px;
    }

    nav {
        padding: 15px 20px;
        gap: 13px;
    }

    .container {
        width: 92%;
    }
}
</style>
</head>

<body>

<header>
    <h1>Personalized Meal Recommendations</h1>
    <p>Healthy food suggestions based on your health profile</p>
</header>

<nav>
    <a href="dashboard.php">Dashboard</a>
    <a href="health_profile.php">Health Profile</a>
    <a href="nutrition.php">Nutrition Calculation</a>
    <a href="foods.php">Food Management</a>
    <a href="recommendations.php">Meal Recommendations</a>
    <a href="logout.php">Logout</a>
</nav>

<div class="container">

<?php if (!$profile): ?>

    <div class="message">
        <h2>Complete Your Health Profile</h2>
        <p>Please complete your health profile before viewing personalized meal recommendations.</p>
        <a class="action-link" href="health_profile.php">Complete Health Profile</a>
    </div>

<?php elseif ($daily_calories <= 0): ?>

    <div class="message">
        <h2>Calculate Your Daily Calories</h2>
        <p>Please complete the nutrition calculation to get your daily calorie requirement.</p>
        <a class="action-link" href="nutrition.php">Calculate Nutrition</a>
    </div>

<?php else: ?>

    <div class="summary">
        <h2>Your Recommendation Profile</h2>

        <p>
            <strong>Diet Preference:</strong>
            <?php echo e($diet_preference); ?>
        </p>

        <p>
            <strong>Health Goal:</strong>
            <?php echo e($health_goal); ?>
        </p>

        <p>
            <strong>Daily Calorie Requirement:</strong>
            <?php echo number_format($daily_calories, 0); ?> kcal
        </p>

        <p>
            <strong>Recommendation Method:</strong>
            Rule-based matching using your diet preference and health goal.
        </p>
    </div>

    <h2 class="section-title">Your Suggested Meals</h2>

    <?php if (count($recommended_meals) > 0): ?>

        <?php foreach ($meal_types as $type): ?>

            <?php
            $type_meals = array_filter(
                $recommended_meals,
                function($meal) use ($type) {
                    return $meal['meal_type'] === $type;
                }
            );
            ?>

            <?php if (count($type_meals) > 0): ?>

                <h2 class="section-title">
                    <?php echo e($type); ?>
                </h2>

                <div class="meal-grid">

                    <?php foreach ($type_meals as $meal): ?>

                        <div class="meal-card">

                            <span class="meal-tag">
                                <?php echo e($meal['diet_type']); ?>
                            </span>

                            <h3>
                                <?php echo e($meal['meal_name']); ?>
                            </h3>

                            <p>
                                <strong>Calories:</strong>
                                <?php echo number_format((float)$meal['calories'], 0); ?> kcal
                            </p>

                            <div class="nutrition">
                                <strong>Nutrition Information</strong><br>

                                Protein:
                                <?php echo e($meal['protein']); ?> g<br>

                                Carbohydrates:
                                <?php echo e($meal['carbohydrates']); ?> g<br>

                                Fat:
                                <?php echo e($meal['fat']); ?> g
                            </div>

                            <p>
                                <strong>Ingredients:</strong><br>
                                <?php echo e($meal['ingredients']); ?>
                            </p>

                            <p>
                                <strong>Preparation:</strong><br>
                                <?php echo e($meal['instructions']); ?>
                            </p>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="message">
            <h3>No matching meals found</h3>
            <p>There are currently no meal plans matching your diet preference and health goal.</p>
            <p>Please ask the administrator to add suitable meal plans.</p>
        </div>

    <?php endif; ?>

    <div class="notice">
        <strong>Health Notice:</strong>
        These are sample meal suggestions for educational purposes.
        The calorie and nutrition values are approximate. They are not a
        complete daily meal plan or a substitute for advice from a qualified
        dietitian or healthcare professional.
    </div>

<?php endif; ?>

</div>

</body>
</html>
