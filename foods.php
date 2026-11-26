
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once 'database.php';

$userId = (int) $_SESSION['user_id'];

// Check the user's role from the database.
$roleStmt = $conn->prepare(
    "SELECT Role FROM users WHERE id = ?"
);
$roleStmt->bind_param("i", $userId);
$roleStmt->execute();
$userRole = $roleStmt->get_result()->fetch_assoc();
$roleStmt->close();

if (!$userRole) {
    session_destroy();
    header("Location: login.php");
    exit;
}

$isAdmin = ($userRole['Role'] === 'Admin');

$message = "";
$messageType = "success";

// CSRF protection
if (empty($_SESSION['foods_csrf'])) {
    $_SESSION['foods_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['foods_csrf'];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Allowed food categories
$categories = [
    "Fruits",
    "Vegetables",
    "Grains",
    "Dairy",
    "Protein Foods",
    "Nuts and Seeds",
    "Other"
];

// Handle admin operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) ||
        !hash_equals($csrfToken, $token)) {

        $message = "Invalid request. Please refresh the page.";
        $messageType = "error";

    } elseif (!$isAdmin) {

        $message = "You do not have permission to manage food items.";
        $messageType = "error";

    } else {

        $action = $_POST['action'] ?? '';

        // ADD OR UPDATE FOOD
        if ($action === 'save_food') {

            $foodId = (int)($_POST['food_id'] ?? 0);
            $foodName = trim($_POST['food_name'] ?? '');
            $category = $_POST['category'] ?? '';

            $calories = filter_var(
                $_POST['calories'] ?? '',
                FILTER_VALIDATE_FLOAT
            );

            $protein = filter_var(
                $_POST['protein'] ?? '',
                FILTER_VALIDATE_FLOAT
            );

            $carbs = filter_var(
                $_POST['carbohydrates'] ?? '',
                FILTER_VALIDATE_FLOAT
            );

            $fat = filter_var(
                $_POST['fat'] ?? '',
                FILTER_VALIDATE_FLOAT
            );

            $fiber = filter_var(
                $_POST['fiber'] ?? '',
                FILTER_VALIDATE_FLOAT
            );

            $validNumbers =
                $calories !== false &&
                $protein !== false &&
                $carbs !== false &&
                $fat !== false &&
                $fiber !== false;

            if ($foodName === '' || strlen($foodName) > 150) {

                $message = "Enter a valid food name.";
                $messageType = "error";

            } elseif (!in_array($category, $categories, true)) {

                $message = "Select a valid food category.";
                $messageType = "error";

            } elseif (!$validNumbers ||
                $calories < 0 || $calories > 10000 ||
                $protein < 0 || $protein > 1000 ||
                $carbs < 0 || $carbs > 1000 ||
                $fat < 0 || $fat > 1000 ||
                $fiber < 0 || $fiber > 1000) {

                $message = "Enter valid non-negative nutrition values.";
                $messageType = "error";

            } else {

                if ($foodId > 0) {

                    $stmt = $conn->prepare(
                        "UPDATE foods
                         SET food_name = ?,
                             category = ?,
                             calories = ?,
                             protein = ?,
                             carbohydrates = ?,
                             fat = ?,
                             fiber = ?
                         WHERE id = ?"
                    );

                    $stmt->bind_param(
                        "ssdddddi",
                        $foodName,
                        $category,
                        $calories,
                        $protein,
                        $carbs,
                        $fat,
                        $fiber,
                        $foodId
                    );

                    $successMessage = "Food item updated successfully.";

                } else {

                    $stmt = $conn->prepare(
                        "INSERT INTO foods
                        (food_name, category, calories, protein,
                         carbohydrates, fat, fiber)
                         VALUES (?, ?, ?, ?, ?, ?, ?)"
                    );

                    $stmt->bind_param(
                        "ssddddd",
                        $foodName,
                        $category,
                        $calories,
                        $protein,
                        $carbs,
                        $fat,
                        $fiber
                    );

                    $successMessage = "Food item added successfully.";
                }

                if ($stmt->execute()) {
                    $message = $successMessage;
                } else {
                    $message = "Unable to save the food item.";
                    $messageType = "error";
                }

                $stmt->close();
            }
        }

        // DELETE FOOD
        elseif ($action === 'delete_food') {

            $foodId = (int)($_POST['food_id'] ?? 0);

            if ($foodId <= 0) {

                $message = "Invalid food item.";
                $messageType = "error";

            } else {

                $deleteStmt = $conn->prepare(
                    "DELETE FROM foods WHERE id = ?"
                );

                $deleteStmt->bind_param("i", $foodId);

                if ($deleteStmt->execute()) {
                    $message = "Food item deleted successfully.";
                } else {
                    $message = "Unable to delete the food item.";
                    $messageType = "error";
                }

                $deleteStmt->close();
            }
        }
    }
}

// Load food item for editing
$editFood = null;

if ($isAdmin && isset($_GET['edit'])) {

    $editId = (int)$_GET['edit'];

    if ($editId > 0) {

        $editStmt = $conn->prepare(
            "SELECT * FROM foods WHERE id = ?"
        );

        $editStmt->bind_param("i", $editId);
        $editStmt->execute();

        $editFood = $editStmt->get_result()->fetch_assoc();

        $editStmt->close();
    }
}

// Search food items
$search = trim($_GET['search'] ?? '');
$selectedCategory = trim($_GET['category'] ?? '');

$sql = "SELECT * FROM foods WHERE 1=1";
$params = [];
$types = "";

if ($search !== '') {
    $sql .= " AND food_name LIKE ?";
    $params[] = "%" . $search . "%";
    $types .= "s";
}

if ($selectedCategory !== '' &&
    in_array($selectedCategory, $categories, true)) {

    $sql .= " AND category = ?";
    $params[] = $selectedCategory;
    $types .= "s";
}

$sql .= " ORDER BY food_name ASC";

$listStmt = $conn->prepare($sql);

if (!empty($params)) {
    $listStmt->bind_param($types, ...$params);
}

$listStmt->execute();
$foods = $listStmt->get_result();

?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Food Management | Smart Food Nutrition</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f3f7f4;
    color: #29382f;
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
    margin-left: 16px;
    font-size: 14px;
}

.navbar a:hover {
    text-decoration: underline;
}

.container {
    max-width: 1150px;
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
    padding: 25px;
    border-radius: 14px;
    margin-bottom: 25px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.06);
}

.card h2 {
    color: #176b45;
    margin-bottom: 10px;
    font-size: 21px;
}

.subtext {
    color: #77847b;
    font-size: 13px;
    line-height: 1.6;
    margin-bottom: 20px;
}

.message {
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.success {
    background: #e4f6eb;
    color: #176b45;
}

.error {
    background: #fff0ee;
    color: #b42318;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 0 20px;
}

label {
    display: block;
    font-size: 14px;
    font-weight: bold;
    margin-bottom: 8px;
}

input, select {
    width: 100%;
    padding: 12px;
    border: 1px solid #d8e1da;
    border-radius: 8px;
    margin-bottom: 18px;
    font-size: 14px;
    background: white;
}

input:focus, select:focus {
    outline: 2px solid #b5e3c6;
    border-color: #198754;
}

.btn {
    display: inline-block;
    padding: 11px 17px;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    font-size: 13px;
    font-weight: bold;
    text-decoration: none;
    text-align: center;
}

.primary {
    background: #198754;
    color: white;
}

.primary:hover {
    background: #146c43;
}

.secondary {
    background: #edf4ef;
    color: #176b45;
}

.danger {
    background: #fff0ee;
    color: #b42318;
}

.search-form {
    display: grid;
    grid-template-columns: 2fr 1fr auto;
    gap: 12px;
    align-items: center;
}

.search-form input,
.search-form select {
    margin-bottom: 0;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

th, td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #edf1ed;
    font-size: 13px;
}

th {
    background: #eef7f0;
    color: #176b45;
}

tr:hover td {
    background: #fafcfb;
}

.category {
    background: #e8f5ec;
    color: #176b45;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 12px;
}

.actions {
    display: flex;
    gap: 7px;
    align-items: center;
}

.actions form {
    display: inline;
}

.empty {
    padding: 25px;
    text-align: center;
    color: #78847c;
}

.footer {
    text-align: center;
    padding: 25px;
    color: #78847c;
    font-size: 13px;
}

@media(max-width: 750px) {
    .form-grid {
        grid-template-columns: 1fr;
    }

    .search-form {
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
</style>

</head>

<body>

<header class="navbar">

    <div class="brand">SmartFood Nutrition</div>

    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="health_profile.php">Health Profile</a>
        <a href="nutrition.php">Nutrition</a>
        <a href="foods.php">Foods</a>
        <a href="recommendations.php">Recommendations</a>
        <a href="logout.php">Logout</a>
    </nav>

</header>

<main class="container">

    <section class="heading">
        <h1>Food &amp; Nutrition Management</h1>

        <p>
            Explore food items and their nutritional values.
            Find calories, protein, carbohydrates, fat and fiber.
        </p>
    </section>

    <?php if ($message !== ''): ?>
        <div class="message <?php echo e($messageType); ?>">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($isAdmin): ?>

        <!-- ADMIN FOOD FORM -->

        <section class="card">

            <h2>
                <?php echo $editFood ? 'Edit Food Item' : 'Add New Food Item'; ?>
            </h2>

            <p class="subtext">
                Enter nutritional values for 100 grams of the food item.
            </p>

            <form method="POST" action="foods.php">

                <input type="hidden"
                       name="csrf_token"
                       value="<?php echo e($csrfToken); ?>">

                <input type="hidden" name="action" value="save_food">

                <input type="hidden"
                       name="food_id"
                       value="<?php echo e($editFood['id'] ?? 0); ?>">

                <div class="form-grid">

                    <div>
                        <label for="food_name">Food Name</label>

                        <input
                            type="text"
                            id="food_name"
                            name="food_name"
                            maxlength="150"
                            placeholder="Example: Apple"
                            value="<?php echo e($editFood['food_name'] ?? ''); ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="category">Food Category</label>

                        <select id="category" name="category" required>
                            <option value="">Select Category</option>

                            <?php foreach ($categories as $category): ?>
                                <option
                                    value="<?php echo e($category); ?>"
                                    <?php echo
                                        (($editFood['category'] ?? '') === $category)
                                        ? 'selected'
                                        : '';
                                    ?>
                                >
                                    <?php echo e($category); ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div>
                        <label for="calories">Calories (kcal)</label>

                        <input
                            type="number"
                            id="calories"
                            name="calories"
                            min="0"
                            max="10000"
                            step="0.01"
                            placeholder="52"
                            value="<?php echo e($editFood['calories'] ?? ''); ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="protein">Protein (g)</label>

                        <input
                            type="number"
                            id="protein"
                            name="protein"
                            min="0"
                            max="1000"
                            step="0.01"
                            placeholder="0.30"
                            value="<?php echo e($editFood['protein'] ?? ''); ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="carbohydrates">Carbohydrates (g)</label>

                        <input
                            type="number"
                            id="carbohydrates"
                            name="carbohydrates"
                            min="0"
                            max="1000"
                            step="0.01"
                            placeholder="13.80"
                            value="<?php echo e($editFood['carbohydrates'] ?? ''); ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="fat">Fat (g)</label>

                        <input
                            type="number"
                            id="fat"
                            name="fat"
                            min="0"
                            max="1000"
                            step="0.01"
                            placeholder="0.20"
                            value="<?php echo e($editFood['fat'] ?? ''); ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="fiber">Fiber (g)</label>

                        <input
                            type="number"
                            id="fiber"
                            name="fiber"
                            min="0"
                            max="1000"
                            step="0.01"
                            placeholder="2.40"
                            value="<?php echo e($editFood['fiber'] ?? ''); ?>"
                            required
                        >
                    </div>

                </div>

                <button type="submit" class="btn primary">
                    <?php echo $editFood ? 'Update Food' : 'Add Food'; ?>
                </button>

                <?php if ($editFood): ?>
                    <a href="foods.php" class="btn secondary">
                        Cancel
                    </a>
                <?php endif; ?>

            </form>

        </section>

    <?php else: ?>

        <section class="card">
            <h2>Food Database</h2>

            <p class="subtext">
                Browse the available food items and their nutritional values.
            </p>
        </section>

    <?php endif; ?>

    <!-- SEARCH FOOD -->

    <section class="card">

        <h2>Search Food Items</h2>

        <p class="subtext">
            Search by food name or select a category.
        </p>

        <form method="GET" action="foods.php" class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search food name..."
                value="<?php echo e($search); ?>"
            >

            <select name="category">
                <option value="">All Categories</option>

                <?php foreach ($categories as $category): ?>
                    <option
                        value="<?php echo e($category); ?>"
                        <?php echo
                            ($selectedCategory === $category)
                            ? 'selected'
                            : '';
                        ?>
                    >
                        <?php echo e($category); ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <button type="submit" class="btn primary">
                Search
            </button>

        </form>

    </section>

    <!-- FOOD TABLE -->

    <section class="card">

        <h2>Available Food Items</h2>

        <p class="subtext">
            Nutritional information is displayed per 100 grams.
        </p>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Food Name</th>
                        <th>Category</th>
                        <th>Calories</th>
                        <th>Protein</th>
                        <th>Carbs</th>
                        <th>Fat</th>
                        <th>Fiber</th>

                        <?php if ($isAdmin): ?>
                            <th>Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>

                <tbody>

                <?php if ($foods->num_rows > 0): ?>

                    <?php while ($food = $foods->fetch_assoc()): ?>

                        <tr>

                            <td><strong><?php echo e($food['food_name']); ?></strong></td>

                            <td>
                                <span class="category">
                                    <?php echo e($food['category']); ?>
                                </span>
                            </td>

                            <td><?php echo e($food['calories']); ?> kcal</td>
                            <td><?php echo e($food['protein']); ?> g</td>
                            <td><?php echo e($food['carbohydrates']); ?> g</td>
                            <td><?php echo e($food['fat']); ?> g</td>
                            <td><?php echo e($food['fiber']); ?> g</td>

                            <?php if ($isAdmin): ?>
                                <td>
                                    <div class="actions">

                                        <a
                                            class="btn secondary"
                                            href="foods.php?edit=<?php echo (int)$food['id']; ?>"
                                        >
                                            Edit
                                        </a>

                                        <form
                                            method="POST"
                                            action="foods.php"
                                            onsubmit="return confirm('Delete this food item?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?php echo e($csrfToken); ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="delete_food"
                                            >

                                            <input
                                                type="hidden"
                                                name="food_id"
                                                value="<?php echo (int)$food['id']; ?>"
                                            >

                                            <button type="submit" class="btn danger">
                                                Delete
                                            </button>

                                        </form>

                                    </div>
                                </td>
                            <?php endif; ?>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td
                            colspan="<?php echo $isAdmin ? 8 : 7; ?>"
                            class="empty"
                        >
                            No food items found. Try another search or category.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<footer class="footer">
    Smart Food Nutrition &amp; Personalized Meal Recommendation System
</footer>

</body>
</html>
<?php
$listStmt->close();
?>
