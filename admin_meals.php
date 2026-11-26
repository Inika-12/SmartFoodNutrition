
<?php
session_start();
require_once "database.php";

// 1. Check login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// 2. Check Admin role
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

// 3. CSRF protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirectPage($message) {
    header("Location: admin_meals.php?message=" . urlencode($message));
    exit();
}

// 4. Add, Update and Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        exit("Invalid request. Please refresh the page and try again.");
    }

    $action = $_POST['action'] ?? '';

    // DELETE MEAL PLAN
    if ($action === 'delete') {

        $id = filter_var(
            $_POST['id'] ?? '',
            FILTER_VALIDATE_INT
        );

        if (!$id || $id < 1) {
            redirectPage("Invalid meal plan ID.");
        }

        $stmt = $conn->prepare(
            "DELETE FROM meal_plans WHERE id = ?"
        );

        $stmt->bind_param("i", $id);
        $stmt->execute();

        $deleted = $stmt->affected_rows;
        $stmt->close();

        redirectPage(
            $deleted
            ? "Meal plan deleted successfully."
            : "Meal plan not found."
        );
    }

    // ADD OR UPDATE MEAL PLAN
    if ($action === 'save') {

        $id = (int)($_POST['id'] ?? 0);

        $meal_name = trim($_POST['meal_name'] ?? '');
        $meal_type = trim($_POST['meal_type'] ?? '');
        $diet_type = trim($_POST['diet_type'] ?? '');
        $health_goal = trim($_POST['health_goal'] ?? '');

        $calories = $_POST['calories'] ?? '';
        $protein = $_POST['protein'] ?? '';
        $carbohydrates = $_POST['carbohydrates'] ?? '';
        $fat = $_POST['fat'] ?? '';

        $ingredients = trim($_POST['ingredients'] ?? '');
        $instructions = trim($_POST['instructions'] ?? '');

        $mealTypes = [
            'Breakfast',
            'Lunch',
            'Dinner',
            'Snack'
        ];

        $dietTypes = [
            'All',
            'Vegan',
            'Vegetarian',
            'Eggetarian',
            'Non-Vegetarian'
        ];

        $healthGoals = [
            'All',
            'Weight Loss',
            'Weight Maintenance',
            'Weight Gain',
            'Healthy Eating'
        ];

        // VALIDATION
        if (
            $meal_name === '' ||
            $ingredients === '' ||
            $instructions === '' ||
            !in_array($meal_type, $mealTypes, true) ||
            !in_array($diet_type, $dietTypes, true) ||
            !in_array($health_goal, $healthGoals, true)
        ) {
            redirectPage("Please complete all fields correctly.");
        }

        $numbers = [
            $calories,
            $protein,
            $carbohydrates,
            $fat
        ];

        foreach ($numbers as $number) {

            if (
                !is_numeric($number) ||
                !is_finite((float)$number) ||
                (float)$number < 0
            ) {
                redirectPage(
                    "Nutrition values must be valid non-negative numbers."
                );
            }
        }

        $calories = (float)$calories;
        $protein = (float)$protein;
        $carbohydrates = (float)$carbohydrates;
        $fat = (float)$fat;

        // UPDATE EXISTING MEAL
        if ($id > 0) {

            $stmt = $conn->prepare(
                "UPDATE meal_plans SET
                    meal_name = ?,
                    meal_type = ?,
                    diet_type = ?,
                    health_goal = ?,
                    calories = ?,
                    protein = ?,
                    carbohydrates = ?,
                    fat = ?,
                    ingredients = ?,
                    instructions = ?
                 WHERE id = ?"
            );

            $stmt->bind_param(
                "ssssddddssi",
                $meal_name,
                $meal_type,
                $diet_type,
                $health_goal,
                $calories,
                $protein,
                $carbohydrates,
                $fat,
                $ingredients,
                $instructions,
                $id
            );

            $stmt->execute();
            $stmt->close();

            redirectPage("Meal plan updated successfully.");

        } else {

            // INSERT NEW MEAL
            $stmt = $conn->prepare(
                "INSERT INTO meal_plans
                (
                    meal_name,
                    meal_type,
                    diet_type,
                    health_goal,
                    calories,
                    protein,
                    carbohydrates,
                    fat,
                    ingredients,
                    instructions
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "ssssddddss",
                $meal_name,
                $meal_type,
                $diet_type,
                $health_goal,
                $calories,
                $protein,
                $carbohydrates,
                $fat,
                $ingredients,
                $instructions
            );

            $stmt->execute();
            $stmt->close();

            redirectPage("Meal plan added successfully.");
        }
    }
}

// 5. GET MEAL PLAN FOR EDITING
$editMeal = null;

if (isset($_GET['edit'])) {

    $edit_id = filter_var(
        $_GET['edit'],
        FILTER_VALIDATE_INT
    );

    if ($edit_id && $edit_id > 0) {

        $stmt = $conn->prepare(
            "SELECT * FROM meal_plans WHERE id = ?"
        );

        $stmt->bind_param("i", $edit_id);
        $stmt->execute();

        $editMeal = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

// 6. SEARCH MEAL PLANS
$search = trim($_GET['search'] ?? '');

if ($search !== '') {

    $stmt = $conn->prepare(
        "SELECT * FROM meal_plans
         WHERE meal_name LIKE ?
         OR meal_type LIKE ?
         OR diet_type LIKE ?
         ORDER BY id ASC"
    );

    $term = "%$search%";

    $stmt->bind_param(
        "sss",
        $term,
        $term,
        $term
    );

    $stmt->execute();

    $meals = $stmt->get_result();

} else {

    // DISPLAY MEALS IN ASCENDING ID ORDER
    $meals = $conn->query(
        "SELECT * FROM meal_plans ORDER BY id ASC"
    );
}

$message = $_GET['message'] ?? '';

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<title>Meal Plan Management</title>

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

/* HEADER */

header {
    background: #146c43;
    color: white;
    padding: 25px 7%;
}

header h1 {
    margin-bottom: 8px;
}

/* NAVIGATION */

nav {
    background: white;
    padding: 17px 7%;
    display: flex;
    gap: 22px;
    flex-wrap: wrap;
    box-shadow: 0 2px 8px rgba(0,0,0,.06);
}

nav a {
    color: #146c43;
    text-decoration: none;
    font-weight: bold;
}

nav a:hover {
    color: #198754;
}

/* CONTAINER */

.container {
    width: 90%;
    max-width: 1250px;
    margin: 30px auto;
}

/* SECTION */

.section {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
}

h2 {
    color: #146c43;
    margin-bottom: 20px;
}

/* FORM */

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.full {
    grid-column: 1 / -1;
}

label {
    font-weight: bold;
    font-size: 14px;
}

input, select, textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccd8cf;
    border-radius: 7px;
    font-size: 14px;
    font-family: Arial, sans-serif;
}

input:focus, select:focus, textarea:focus {
    outline: none;
    border-color: #198754;
}

textarea {
    min-height: 90px;
    resize: vertical;
}

/* BUTTONS */

.btn {
    display: inline-block;
    padding: 11px 17px;
    background: #198754;
    color: white;
    border: none;
    border-radius: 6px;
    text-decoration: none;
    cursor: pointer;
    font-size: 14px;
}

.btn:hover {
    opacity: 0.9;
}

.cancel {
    background: #6c757d;
}

.edit {
    background: #0d6efd;
}

.delete {
    background: #dc3545;
}

/* MESSAGE */

.message {
    background: #e2f4e9;
    color: #146c43;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

/* SEARCH */

.search {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.search input {
    max-width: 350px;
}

/* TABLE */

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 950px;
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

/* ACTIONS */

.actions {
    display: flex;
    gap: 7px;
    align-items: center;
}

.actions form {
    display: inline;
}

.actions button {
    white-space: nowrap;
}

/* FOOTER */

footer {
    text-align: center;
    padding: 25px;
    color: #65756a;
}

/* RESPONSIVE DESIGN */

@media(max-width: 650px) {

    .form-grid {
        grid-template-columns: 1fr;
    }

    .full {
        grid-column: auto;
    }

    .container {
        width: 94%;
    }

    .search {
        flex-direction: column;
    }

    nav {
        gap: 13px;
    }

}

</style>

</head>

<body>

<!-- HEADER -->

<header>

    <h1>Meal Plan Management</h1>

    <p>
        Smart Food Nutrition & Personalized Meal
        Recommendation System
    </p>

</header>

<!-- NAVIGATION -->

<nav>

    <a href="admin.php">Admin Dashboard</a>

    <a href="foods.php">Manage Foods</a>

    <a href="admin_meals.php">Manage Meal Plans</a>

    <a href="dashboard.php">User Dashboard</a>

    <a href="logout.php">Logout</a>

</nav>

<div class="container">

    <!-- MESSAGE -->

    <?php if ($message !== ''): ?>

        <div class="message">
            <?php echo e($message); ?>
        </div>

    <?php endif; ?>


    <!-- ADD OR EDIT MEAL FORM -->

    <div class="section">

        <h2>

            <?php
            echo $editMeal
                ? 'Edit Meal Plan'
                : 'Add New Meal Plan';
            ?>

        </h2>

        <form method="POST" action="admin_meals.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e($_SESSION['csrf_token']); ?>"
            >

            <input
                type="hidden"
                name="action"
                value="save"
            >

            <input
                type="hidden"
                name="id"
                value="<?php echo e($editMeal['id'] ?? 0); ?>"
            >

            <div class="form-grid">

                <div class="form-group">

                    <label>Meal Name</label>

                    <input
                        type="text"
                        name="meal_name"
                        maxlength="150"
                        value="<?php echo e($editMeal['meal_name'] ?? ''); ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Meal Type</label>

                    <select name="meal_type" required>

                        <?php foreach (
                            ['Breakfast','Lunch','Dinner','Snack']
                            as $type
                        ): ?>

                            <option
                                value="<?php echo e($type); ?>"
                                <?php
                                echo (($editMeal['meal_type'] ?? '') === $type)
                                    ? 'selected'
                                    : '';
                                ?>
                            >

                                <?php echo e($type); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label>Diet Type</label>

                    <select name="diet_type" required>

                        <?php foreach (
                            ['All','Vegan','Vegetarian','Eggetarian','Non-Vegetarian']
                            as $type
                        ): ?>

                            <option
                                value="<?php echo e($type); ?>"
                                <?php
                                echo (($editMeal['diet_type'] ?? 'All') === $type)
                                    ? 'selected'
                                    : '';
                                ?>
                            >

                                <?php echo e($type); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label>Health Goal</label>

                    <select name="health_goal" required>

                        <?php foreach (
                            ['All','Weight Loss','Weight Maintenance','Weight Gain','Healthy Eating']
                            as $goal
                        ): ?>

                            <option
                                value="<?php echo e($goal); ?>"
                                <?php
                                echo (($editMeal['health_goal'] ?? 'All') === $goal)
                                    ? 'selected'
                                    : '';
                                ?>
                            >

                                <?php echo e($goal); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label>Calories (kcal)</label>

                    <input
                        type="number"
                        name="calories"
                        min="0"
                        step="0.01"
                        value="<?php echo e($editMeal['calories'] ?? ''); ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Protein (g)</label>

                    <input
                        type="number"
                        name="protein"
                        min="0"
                        step="0.01"
                        value="<?php echo e($editMeal['protein'] ?? '0'); ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Carbohydrates (g)</label>

                    <input
                        type="number"
                        name="carbohydrates"
                        min="0"
                        step="0.01"
                        value="<?php echo e($editMeal['carbohydrates'] ?? '0'); ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Fat (g)</label>

                    <input
                        type="number"
                        name="fat"
                        min="0"
                        step="0.01"
                        value="<?php echo e($editMeal['fat'] ?? '0'); ?>"
                        required
                    >

                </div>


                <div class="form-group full">

                    <label>Ingredients</label>

                    <textarea
                        name="ingredients"
                        required
                    ><?php echo e($editMeal['ingredients'] ?? ''); ?></textarea>

                </div>


                <div class="form-group full">

                    <label>Instructions</label>

                    <textarea
                        name="instructions"
                        required
                    ><?php echo e($editMeal['instructions'] ?? ''); ?></textarea>

                </div>


                <div class="form-group full">

                    <div>

                        <button type="submit" class="btn">

                            <?php
                            echo $editMeal
                                ? 'Update Meal Plan'
                                : 'Add Meal Plan';
                            ?>

                        </button>

                        <?php if ($editMeal): ?>

                            <a
                                href="admin_meals.php"
                                class="btn cancel"
                            >
                                Cancel
                            </a>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

        </form>

    </div>


    <!-- MEAL PLAN LIST -->

    <div class="section">

        <h2>Available Meal Plans</h2>


        <!-- SEARCH FORM -->

        <form
            method="GET"
            action="admin_meals.php"
            class="search"
        >

            <input
                type="text"
                name="search"
                placeholder="Search meal name, type or diet..."
                value="<?php echo e($search); ?>"
            >

            <button class="btn" type="submit">
                Search
            </button>

            <a
                href="admin_meals.php"
                class="btn cancel"
            >
                Reset
            </a>

        </form>


        <!-- TABLE -->

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>ID</th>

                        <th>Meal Name</th>

                        <th>Meal Type</th>

                        <th>Diet Type</th>

                        <th>Health Goal</th>

                        <th>Calories</th>

                        <th>Protein</th>

                        <th>Carbs</th>

                        <th>Fat</th>

                        <th>Actions</th>

                    </tr>

                </thead>


                <tbody>

                <?php if ($meals && $meals->num_rows > 0): ?>

                    <?php while ($meal = $meals->fetch_assoc()): ?>

                        <tr>

                            <td>
                                <?php echo e($meal['id']); ?>
                            </td>

                            <td>
                                <?php echo e($meal['meal_name']); ?>
                            </td>

                            <td>
                                <?php echo e($meal['meal_type']); ?>
                            </td>

                            <td>
                                <?php echo e($meal['diet_type']); ?>
                            </td>

                            <td>
                                <?php echo e($meal['health_goal']); ?>
                            </td>

                            <td>
                                <?php echo e($meal['calories']); ?>
                            </td>

                            <td>
                                <?php echo e($meal['protein']); ?> g
                            </td>

                            <td>
                                <?php echo e($meal['carbohydrates']); ?> g
                            </td>

                            <td>
                                <?php echo e($meal['fat']); ?> g
                            </td>

                            <td>

                                <div class="actions">

                                    <!-- EDIT -->

                                    <a
                                        class="btn edit"
                                        href="admin_meals.php?edit=<?php echo (int)$meal['id']; ?>"
                                    >
                                        Edit
                                    </a>


                                    <!-- DELETE -->

                                    <form
                                        method="POST"
                                        action="admin_meals.php"
                                        onsubmit="return confirm('Are you sure you want to delete this meal plan?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo e($_SESSION['csrf_token']); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?php echo (int)$meal['id']; ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn delete"
                                        >
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="10">
                            No meal plans found.
                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>


<!-- FOOTER -->

<footer>

    Smart Food Nutrition System | Admin Module

</footer>

</body>

</html>
