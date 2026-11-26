
<?php
session_start();
require_once "database.php";

// ==========================================
// 1. LOGIN AND ADMIN AUTHENTICATION
// ==========================================

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

$stmt = $conn->prepare(
    "SELECT FullName, Role FROM users WHERE id = ?"
);

$stmt->bind_param("i", $user_id);
$stmt->execute();

$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$admin || $admin['Role'] !== 'Admin') {
    http_response_code(403);
    exit("Access denied. Only administrators can access this page.");
}

// ==========================================
// 2. ESCAPE OUTPUT
// ==========================================

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// ==========================================
// 3. GET DATABASE COUNTS
// ==========================================

function getCount($conn, $table) {

    $allowed = [
        'users',
        'foods',
        'meal_plans',
        'health_profiles'
    ];

    if (!in_array($table, $allowed, true)) {
        return 0;
    }

    $result = $conn->query(
        "SELECT COUNT(*) AS total FROM `$table`"
    );

    if (!$result) {
        return 0;
    }

    return (int)$result->fetch_assoc()['total'];
}

$total_users = getCount($conn, 'users');
$total_foods = getCount($conn, 'foods');
$total_meals = getCount($conn, 'meal_plans');
$total_profiles = getCount($conn, 'health_profiles');

// ==========================================
// 4. USER ROLE STATISTICS
// ==========================================

$role_result = $conn->query(
    "SELECT
        SUM(CASE WHEN Role = 'Admin' THEN 1 ELSE 0 END) AS admins,
        SUM(CASE WHEN Role = 'User' THEN 1 ELSE 0 END) AS normal_users
     FROM users"
);

$role_stats = $role_result
    ? $role_result->fetch_assoc()
    : [];

$total_admins = (int)($role_stats['admins'] ?? 0);
$total_normal_users = (int)($role_stats['normal_users'] ?? 0);

// ==========================================
// 5. FOOD CATEGORY REPORT
// ==========================================

$food_categories = $conn->query(
    "SELECT category, COUNT(*) AS total
     FROM foods
     GROUP BY category
     ORDER BY category ASC"
);

// ==========================================
// 6. MEAL TYPE REPORT
// ==========================================

$meal_types = $conn->query(
    "SELECT meal_type, COUNT(*) AS total
     FROM meal_plans
     GROUP BY meal_type
     ORDER BY FIELD(
        meal_type,
        'Breakfast',
        'Lunch',
        'Dinner',
        'Snack'
     )"
);

// ==========================================
// 7. DIET TYPE REPORT
// ==========================================

$diet_types = $conn->query(
    "SELECT diet_type, COUNT(*) AS total
     FROM meal_plans
     GROUP BY diet_type
     ORDER BY diet_type ASC"
);

// ==========================================
// 8. NUTRITION STATISTICS
// ==========================================

$nutrition_result = $conn->query(
    "SELECT
        AVG(calories) AS avg_calories,
        AVG(protein) AS avg_protein,
        AVG(carbohydrates) AS avg_carbohydrates,
        AVG(fat) AS avg_fat
     FROM foods"
);

$nutrition = $nutrition_result
    ? $nutrition_result->fetch_assoc()
    : [];

// ==========================================
// 9. RECENT REGISTERED USERS
// ==========================================

$recent_users = $conn->query(
    "SELECT id, FullName, EmailAddress, Role, CreatedAt
     FROM users
     ORDER BY id DESC
     LIMIT 10"
);

// ==========================================
// 10. RECENTLY ADDED FOODS
// ==========================================

$recent_foods = $conn->query(
    "SELECT id, food_name, category, calories
     FROM foods
     ORDER BY id DESC
     LIMIT 10"
);

// ==========================================
// 11. RECENTLY ADDED MEAL PLANS
// ==========================================

$recent_meals = $conn->query(
    "SELECT id, meal_name, meal_type, diet_type, calories
     FROM meal_plans
     ORDER BY id DESC
     LIMIT 10"
);

// ==========================================
// 12. MONTHLY USER REGISTRATION
// ==========================================

$monthly_users = $conn->query(
    "SELECT
        DATE_FORMAT(CreatedAt, '%Y-%m') AS month_name,
        COUNT(*) AS total
     FROM users
     GROUP BY DATE_FORMAT(CreatedAt, '%Y-%m')
     ORDER BY month_name DESC
     LIMIT 6"
);

// ==========================================
// 13. CHART DATA - FOOD CATEGORIES
// ==========================================

$food_chart = $conn->query(
    "SELECT category, COUNT(*) AS total
     FROM foods
     GROUP BY category
     ORDER BY category ASC"
);

$food_labels = [];
$food_values = [];

if ($food_chart) {
    while ($row = $food_chart->fetch_assoc()) {
        $food_labels[] = $row['category'];
        $food_values[] = (int)$row['total'];
    }
}

// ==========================================
// 14. CHART DATA - MEAL TYPES
// ==========================================

$meal_chart = $conn->query(
    "SELECT meal_type, COUNT(*) AS total
     FROM meal_plans
     GROUP BY meal_type
     ORDER BY FIELD(
        meal_type,
        'Breakfast',
        'Lunch',
        'Dinner',
        'Snack'
     )"
);

$meal_labels = [];
$meal_values = [];

if ($meal_chart) {
    while ($row = $meal_chart->fetch_assoc()) {
        $meal_labels[] = $row['meal_type'];
        $meal_values[] = (int)$row['total'];
    }
}

// ==========================================
// 15. CHART DATA - MONTHLY USER GROWTH
// ==========================================

$growth_chart = $conn->query(
    "SELECT
        DATE_FORMAT(CreatedAt, '%Y-%m') AS month_name,
        COUNT(*) AS total
     FROM users
     GROUP BY DATE_FORMAT(CreatedAt, '%Y-%m')
     ORDER BY month_name DESC
     LIMIT 6"
);

$growth_labels = [];
$growth_values = [];

if ($growth_chart) {
    while ($row = $growth_chart->fetch_assoc()) {
        $growth_labels[] = $row['month_name'];
        $growth_values[] = (int)$row['total'];
    }
}

// Display months in chronological order
$growth_labels = array_reverse($growth_labels);
$growth_values = array_reverse($growth_values);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<title>Admin Reports | Smart Food Nutrition</title>

<!-- CHART.JS -->

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>

/* =================================
   GENERAL STYLING
================================= */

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

/* =================================
   HEADER
================================= */

header {
    background: #146c43;
    color: white;
    padding: 25px 7%;
}

header h1 {
    font-size: 27px;
    margin-bottom: 8px;
}

/* =================================
   NAVIGATION
================================= */

nav {
    background: white;
    padding: 17px 7%;
    display: flex;
    flex-wrap: wrap;
    gap: 22px;
    box-shadow: 0 2px 8px rgba(0,0,0,.06);
}

nav a {
    text-decoration: none;
    color: #146c43;
    font-weight: bold;
}

nav a:hover {
    color: #198754;
}

/* =================================
   MAIN CONTAINER
================================= */

.container {
    width: 90%;
    max-width: 1250px;
    margin: 30px auto;
}

/* =================================
   WELCOME SECTION
================================= */

.welcome {
    background: white;
    padding: 24px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
}

.welcome h2 {
    color: #146c43;
    margin-bottom: 10px;
}

/* =================================
   STATISTICS CARDS
================================= */

.stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 20px;
    margin-bottom: 28px;
}

.stat-card {
    background: white;
    padding: 24px;
    border-radius: 12px;
    border-left: 5px solid #198754;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
    transition: transform .2s;
}

.stat-card:hover {
    transform: translateY(-4px);
}

.stat-card h3 {
    font-size: 14px;
    color: #65756a;
    margin-bottom: 13px;
}

.stat-card p {
    color: #146c43;
    font-size: 30px;
    font-weight: bold;
}

/* =================================
   COMMON SECTION
================================= */

.section {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 28px;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
}

.section h2 {
    color: #146c43;
    margin-bottom: 20px;
}

/* =================================
   ANALYTICS CHARTS
================================= */

.charts-container {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.chart-card {
    background: #ffffff;
    padding: 22px;
    border-radius: 12px;
    border: 1px solid #e5eee7;
    min-width: 0;
}

.chart-card h3 {
    color: #146c43;
    font-size: 17px;
    margin-bottom: 20px;
}

.chart-box {
    position: relative;
    height: 300px;
    width: 100%;
}

.chart-card.full-width {
    grid-column: 1 / -1;
}

/* =================================
   REPORT GRID
================================= */

.report-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.report-card {
    background: #f7fbf8;
    padding: 20px;
    border-radius: 10px;
    border: 1px solid #e5eee7;
}

.report-card h3 {
    color: #146c43;
    margin-bottom: 17px;
    font-size: 17px;
}

/* =================================
   REPORT ROWS
================================= */

.report-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 13px 0;
    border-bottom: 1px solid #e2eae4;
}

.report-row:last-child {
    border-bottom: none;
}

.report-row span {
    font-size: 14px;
}

.report-row strong {
    color: #146c43;
}

/* =================================
   PROGRESS BAR
================================= */

.progress {
    height: 9px;
    background: #e4ece6;
    border-radius: 10px;
    overflow: hidden;
    margin-top: 7px;
    margin-bottom: 12px;
}

.progress-fill {
    height: 100%;
    background: #198754;
    border-radius: 10px;
}

/* =================================
   NUTRITION CARDS
================================= */

.nutrition-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
}

.nutrition-card {
    background: #edf7f0;
    padding: 20px;
    border-radius: 10px;
    text-align: center;
}

.nutrition-card h3 {
    font-size: 13px;
    color: #65756a;
    margin-bottom: 12px;
}

.nutrition-card p {
    font-size: 22px;
    font-weight: bold;
    color: #146c43;
}

.nutrition-card small {
    color: #65756a;
}

/* =================================
   TABLE
================================= */

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 650px;
    border-collapse: collapse;
}

th, td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid #e5eae6;
    font-size: 13px;
}

th {
    background: #eaf5ee;
    color: #146c43;
}

tbody tr:hover {
    background: #f7fbf8;
}

/* =================================
   ROLE LABELS
================================= */

.role {
    padding: 5px 10px;
    border-radius: 15px;
    font-size: 12px;
    font-weight: bold;
}

.admin-role {
    background: #e2f4e9;
    color: #146c43;
}

.user-role {
    background: #e7efff;
    color: #2457a6;
}

/* =================================
   EMPTY DATA MESSAGE
================================= */

.empty {
    color: #65756a;
    font-size: 14px;
    padding: 10px 0;
}

/* =================================
   FOOTER
================================= */

footer {
    text-align: center;
    padding: 25px;
    color: #65756a;
}

/* =================================
   RESPONSIVE DESIGN
================================= */

@media(max-width: 750px) {

    .container {
        width: 94%;
    }

    .charts-container {
        grid-template-columns: 1fr;
    }

    .chart-card.full-width {
        grid-column: auto;
    }

    .report-grid {
        grid-template-columns: 1fr;
    }

    .nutrition-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    nav {
        gap: 13px;
    }

    .chart-box {
        height: 260px;
    }
}

@media(max-width: 400px) {

    .nutrition-grid {
        grid-template-columns: 1fr;
    }

}

</style>

</head>

<body>

<!-- =================================
     HEADER
================================= -->

<header>

    <h1>Admin Reports</h1>

    <p>
        Smart Food Nutrition & Personalized
        Meal Recommendation System
    </p>

</header>


<!-- =================================
     NAVIGATION
================================= -->

<nav>

    <a href="admin.php">Admin Dashboard</a>

    <a href="admin_users.php">Manage Users</a>

    <a href="foods.php">Manage Foods</a>

    <a href="admin_meals.php">Manage Meal Plans</a>

    <a href="admin_reports.php">Reports</a>

    <a href="dashboard.php">User Dashboard</a>

    <a href="logout.php">Logout</a>

</nav>


<div class="container">


<!-- =================================
     WELCOME SECTION
================================= -->

<div class="welcome">

    <h2>
        Welcome, <?php echo e($admin['FullName']); ?>!
    </h2>

    <p>
        Monitor application statistics, food information,
        meal plans, nutrition details and user registrations.
    </p>

</div>


<!-- =================================
     STATISTICS CARDS
================================= -->

<div class="stats">

    <div class="stat-card">

        <h3>Total Registered Users</h3>

        <p><?php echo $total_users; ?></p>

    </div>


    <div class="stat-card">

        <h3>Total Food Records</h3>

        <p><?php echo $total_foods; ?></p>

    </div>


    <div class="stat-card">

        <h3>Total Meal Plans</h3>

        <p><?php echo $total_meals; ?></p>

    </div>


    <div class="stat-card">

        <h3>Total Health Profiles</h3>

        <p><?php echo $total_profiles; ?></p>

    </div>


    <div class="stat-card">

        <h3>Administrator Accounts</h3>

        <p><?php echo $total_admins; ?></p>

    </div>


    <div class="stat-card">

        <h3>Normal User Accounts</h3>

        <p><?php echo $total_normal_users; ?></p>

    </div>

</div>


<!-- =================================
     ANALYTICS CHARTS
================================= -->

<div class="section">

    <h2>Nutrition System Analytics</h2>

    <div class="charts-container">


        <!-- MONTHLY USER GROWTH -->

        <div class="chart-card full-width">

            <h3>Monthly User Registration</h3>

            <div class="chart-box">

                <canvas id="userGrowthChart"></canvas>

            </div>

        </div>


        <!-- FOOD CATEGORY DOUGHNUT -->

        <div class="chart-card">

            <h3>Food Category Distribution</h3>

            <div class="chart-box">

                <canvas id="foodCategoryChart"></canvas>

            </div>

        </div>


        <!-- MEAL TYPE PIE CHART -->

        <div class="chart-card">

            <h3>Meal Type Distribution</h3>

            <div class="chart-box">

                <canvas id="mealTypeChart"></canvas>

            </div>

        </div>

    </div>

</div>


<!-- =================================
     FOOD AND MEAL REPORTS
================================= -->

<div class="section">

    <h2>Food and Meal Reports</h2>

    <div class="report-grid">


        <!-- FOOD CATEGORY REPORT -->

        <div class="report-card">

            <h3>Food Category Report</h3>

            <?php

            if ($food_categories && $food_categories->num_rows > 0):

                while ($food = $food_categories->fetch_assoc()):

                    $percentage = $total_foods > 0
                        ? ($food['total'] / $total_foods) * 100
                        : 0;

            ?>

                <div class="report-row">

                    <span>
                        <?php echo e($food['category']); ?>
                    </span>

                    <strong>
                        <?php echo (int)$food['total']; ?>
                    </strong>

                </div>

                <div class="progress">

                    <div class="progress-fill"
                         style="width: <?php echo $percentage; ?>%">
                    </div>

                </div>

            <?php

                endwhile;

            else:

            ?>

                <p class="empty">No food records available.</p>

            <?php endif; ?>

        </div>


        <!-- MEAL TYPE REPORT -->

        <div class="report-card">

            <h3>Meal Type Report</h3>

            <?php

            if ($meal_types && $meal_types->num_rows > 0):

                while ($meal = $meal_types->fetch_assoc()):

                    $percentage = $total_meals > 0
                        ? ($meal['total'] / $total_meals) * 100
                        : 0;

            ?>

                <div class="report-row">

                    <span>
                        <?php echo e($meal['meal_type']); ?>
                    </span>

                    <strong>
                        <?php echo (int)$meal['total']; ?>
                    </strong>

                </div>

                <div class="progress">

                    <div class="progress-fill"
                         style="width: <?php echo $percentage; ?>%">
                    </div>

                </div>

            <?php

                endwhile;

            else:

            ?>

                <p class="empty">No meal plans available.</p>

            <?php endif; ?>

        </div>


        <!-- DIET TYPE REPORT -->

        <div class="report-card">

            <h3>Diet Type Report</h3>

            <?php

            if ($diet_types && $diet_types->num_rows > 0):

                while ($diet = $diet_types->fetch_assoc()):

                    $percentage = $total_meals > 0
                        ? ($diet['total'] / $total_meals) * 100
                        : 0;

            ?>

                <div class="report-row">

                    <span>
                        <?php echo e($diet['diet_type']); ?>
                    </span>

                    <strong>
                        <?php echo (int)$diet['total']; ?>
                    </strong>

                </div>

                <div class="progress">

                    <div class="progress-fill"
                         style="width: <?php echo $percentage; ?>%">
                    </div>

                </div>

            <?php

                endwhile;

            else:

            ?>

                <p class="empty">No diet records available.</p>

            <?php endif; ?>

        </div>


        <!-- USER ACCOUNT REPORT -->

        <div class="report-card">

            <h3>User Account Report</h3>

            <div class="report-row">

                <span>Administrator Accounts</span>

                <strong><?php echo $total_admins; ?></strong>

            </div>

            <div class="report-row">

                <span>Normal User Accounts</span>

                <strong><?php echo $total_normal_users; ?></strong>

            </div>

            <div class="report-row">

                <span>Total Accounts</span>

                <strong><?php echo $total_users; ?></strong>

            </div>

        </div>


    </div>

</div>


<!-- =================================
     NUTRITION REPORT
================================= -->

<div class="section">

    <h2>Average Food Nutrition Report</h2>

    <div class="nutrition-grid">


        <div class="nutrition-card">

            <h3>Average Calories</h3>

            <p>
                <?php
                echo number_format(
                    (float)($nutrition['avg_calories'] ?? 0),
                    2
                );
                ?>
            </p>

            <small>kcal</small>

        </div>


        <div class="nutrition-card">

            <h3>Average Protein</h3>

            <p>
                <?php
                echo number_format(
                    (float)($nutrition['avg_protein'] ?? 0),
                    2
                );
                ?>
            </p>

            <small>grams</small>

        </div>


        <div class="nutrition-card">

            <h3>Average Carbohydrates</h3>

            <p>
                <?php
                echo number_format(
                    (float)($nutrition['avg_carbohydrates'] ?? 0),
                    2
                );
                ?>
            </p>

            <small>grams</small>

        </div>


        <div class="nutrition-card">

            <h3>Average Fat</h3>

            <p>
                <?php
                echo number_format(
                    (float)($nutrition['avg_fat'] ?? 0),
                    2
                );
                ?>
            </p>

            <small>grams</small>

        </div>


    </div>

</div>


<!-- =================================
     MONTHLY REGISTRATION REPORT
================================= -->

<div class="section">

    <h2>Monthly User Registration Report</h2>

    <div class="table-wrapper">

        <table>

            <thead>

                <tr>

                    <th>Month</th>

                    <th>New Registered Users</th>

                </tr>

            </thead>

            <tbody>

            <?php if ($monthly_users && $monthly_users->num_rows > 0): ?>

                <?php while ($month = $monthly_users->fetch_assoc()): ?>

                    <tr>

                        <td>
                            <?php echo e($month['month_name']); ?>
                        </td>

                        <td>
                            <?php echo (int)$month['total']; ?>
                        </td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>

                    <td colspan="2">
                        No registration records available.
                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<!-- =================================
     RECENT USERS
================================= -->

<div class="section">

    <h2>Recently Registered Users</h2>

    <div class="table-wrapper">

        <table>

            <thead>

                <tr>

                    <th>ID</th>

                    <th>Full Name</th>

                    <th>Email Address</th>

                    <th>Role</th>

                    <th>Registration Date</th>

                </tr>

            </thead>

            <tbody>

            <?php if ($recent_users && $recent_users->num_rows > 0): ?>

                <?php while ($user = $recent_users->fetch_assoc()): ?>

                    <tr>

                        <td>
                            <?php echo e($user['id']); ?>
                        </td>

                        <td>
                            <?php echo e($user['FullName']); ?>
                        </td>

                        <td>
                            <?php echo e($user['EmailAddress']); ?>
                        </td>

                        <td>

                            <span class="role <?php
                                echo $user['Role'] === 'Admin'
                                    ? 'admin-role'
                                    : 'user-role';
                            ?>">

                                <?php echo e($user['Role']); ?>

                            </span>

                        </td>

                        <td>
                            <?php echo e($user['CreatedAt']); ?>
                        </td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>

                    <td colspan="5">
                        No registered users found.
                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<!-- =================================
     RECENT FOODS
================================= -->

<div class="section">

    <h2>Recently Added Foods</h2>

    <div class="table-wrapper">

        <table>

            <thead>

                <tr>

                    <th>ID</th>

                    <th>Food Name</th>

                    <th>Category</th>

                    <th>Calories</th>

                </tr>

            </thead>

            <tbody>

            <?php if ($recent_foods && $recent_foods->num_rows > 0): ?>

                <?php while ($food = $recent_foods->fetch_assoc()): ?>

                    <tr>

                        <td><?php echo e($food['id']); ?></td>

                        <td><?php echo e($food['food_name']); ?></td>

                        <td><?php echo e($food['category']); ?></td>

                        <td><?php echo e($food['calories']); ?> kcal</td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>

                    <td colspan="4">
                        No food records found.
                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<!-- =================================
     RECENT MEAL PLANS
================================= -->

<div class="section">

    <h2>Recently Added Meal Plans</h2>

    <div class="table-wrapper">

        <table>

            <thead>

                <tr>

                    <th>ID</th>

                    <th>Meal Name</th>

                    <th>Meal Type</th>

                    <th>Diet Type</th>

                    <th>Calories</th>

                </tr>

            </thead>

            <tbody>

            <?php if ($recent_meals && $recent_meals->num_rows > 0): ?>

                <?php while ($meal = $recent_meals->fetch_assoc()): ?>

                    <tr>

                        <td><?php echo e($meal['id']); ?></td>

                        <td><?php echo e($meal['meal_name']); ?></td>

                        <td><?php echo e($meal['meal_type']); ?></td>

                        <td><?php echo e($meal['diet_type']); ?></td>

                        <td><?php echo e($meal['calories']); ?> kcal</td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>

                    <td colspan="5">
                        No meal plans found.
                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


</div>


<!-- =================================
     FOOTER
================================= -->

<footer>

    Smart Food Nutrition System | Admin Reports

</footer>


<!-- =================================
     CHART.JS JAVASCRIPT
================================= -->

<script>

// =====================================
// 1. GET DATA FROM PHP
// =====================================

const foodLabels = <?php echo json_encode(
    $food_labels,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
); ?>;

const foodValues = <?php echo json_encode($food_values); ?>;


const mealLabels = <?php echo json_encode(
    $meal_labels,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
); ?>;

const mealValues = <?php echo json_encode($meal_values); ?>;


const growthLabels = <?php echo json_encode(
    $growth_labels,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
); ?>;

const growthValues = <?php echo json_encode($growth_values); ?>;


// =====================================
// 2. CHECK CHART.JS
// =====================================

if (typeof Chart !== 'undefined') {

    Chart.defaults.font.family = 'Arial';

    // =================================
    // 3. MONTHLY USER GROWTH BAR CHART
    // =================================

    new Chart(
        document.getElementById('userGrowthChart'),
        {
            type: 'bar',

            data: {
                labels: growthLabels,

                datasets: [{
                    label: 'Registered Users',

                    data: growthValues,

                    backgroundColor: '#198754',

                    borderRadius: 7,

                    barThickness: 35
                }]
            },

            options: {
                responsive: true,

                maintainAspectRatio: false,

                plugins: {
                    legend: {
                        display: false
                    },

                    tooltip: {
                        enabled: true
                    }
                },

                scales: {
                    y: {
                        beginAtZero: true,

                        ticks: {
                            precision: 0
                        }
                    }
                }
            }
        }
    );


    // =================================
    // 4. FOOD CATEGORY DOUGHNUT CHART
    // =================================

    new Chart(
        document.getElementById('foodCategoryChart'),
        {
            type: 'doughnut',

            data: {
                labels: foodLabels,

                datasets: [{
                    label: 'Food Records',

                    data: foodValues,

                    backgroundColor: [
                        '#198754',
                        '#ffc107',
                        '#0d6efd',
                        '#dc3545',
                        '#20c997',
                        '#6f42c1',
                        '#fd7e14',
                        '#6610f2'
                    ],

                    borderWidth: 2,

                    borderColor: '#ffffff'
                }]
            },

            options: {
                responsive: true,

                maintainAspectRatio: false,

                plugins: {
                    legend: {
                        position: 'bottom'
                    },

                    tooltip: {
                        enabled: true
                    }
                }
            }
        }
    );


    // =================================
    // 5. MEAL TYPE PIE CHART
    // =================================

    new Chart(
        document.getElementById('mealTypeChart'),
        {
            type: 'pie',

            data: {
                labels: mealLabels,

                datasets: [{
                    label: 'Meal Plans',

                    data: mealValues,

                    backgroundColor: [
                        '#198754',
                        '#ffc107',
                        '#0d6efd',
                        '#dc3545'
                    ],

                    borderWidth: 2,

                    borderColor: '#ffffff'
                }]
            },

            options: {
                responsive: true,

                maintainAspectRatio: false,

                plugins: {
                    legend: {
                        position: 'bottom'
                    },

                    tooltip: {
                        enabled: true
                    }
                }
            }
        }
    );

} else {

    console.error(
        'Chart.js could not be loaded. Check your internet connection.'
    );

}

</script>

</body>
</html>
