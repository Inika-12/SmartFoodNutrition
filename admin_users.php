
<?php
session_start();
require_once "database.php";

// 1. CHECK LOGIN
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$current_admin_id = (int)$_SESSION['user_id'];

// 2. CHECK ADMIN ROLE
$stmt = $conn->prepare(
    "SELECT FullName, Role FROM users WHERE id = ?"
);

$stmt->bind_param("i", $current_admin_id);
$stmt->execute();

$current_admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$current_admin || $current_admin['Role'] !== 'Admin') {
    http_response_code(403);
    exit("Access denied. Only administrators can access this page.");
}

// 3. CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 4. ESCAPE OUTPUT
function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// 5. REDIRECT MESSAGE
function redirectUsers($message) {
    header(
        "Location: admin_users.php?message=" . urlencode($message)
    );
    exit();
}

// 6. UPDATE USER ROLE
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        exit("Invalid request. Please refresh the page.");
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'update_role') {

        $target_id = filter_var(
            $_POST['user_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $new_role = $_POST['role'] ?? '';

        if (
            !$target_id ||
            $target_id < 1 ||
            !in_array($new_role, ['Admin', 'User'], true)
        ) {
            redirectUsers("Invalid user details.");
        }

        // Prevent changing your own role
        if ($target_id === $current_admin_id) {
            redirectUsers("You cannot change your own administrator role.");
        }

        // Check whether target user exists
        $stmt = $conn->prepare(
            "SELECT Role FROM users WHERE id = ?"
        );

        $stmt->bind_param("i", $target_id);
        $stmt->execute();

        $target = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$target) {
            redirectUsers("User not found.");
        }

        // Prevent removing the last administrator
        if (
            $target['Role'] === 'Admin' &&
            $new_role === 'User'
        ) {

            $result = $conn->query(
                "SELECT COUNT(*) AS total
                 FROM users
                 WHERE Role = 'Admin'"
            );

            $count = (int)$result->fetch_assoc()['total'];

            if ($count <= 1) {
                redirectUsers(
                    "The last administrator cannot be demoted."
                );
            }
        }

        // Update role
        $stmt = $conn->prepare(
            "UPDATE users SET Role = ? WHERE id = ?"
        );

        $stmt->bind_param("si", $new_role, $target_id);
        $stmt->execute();
        $stmt->close();

        redirectUsers("User role updated successfully.");
    }
}

// 7. SEARCH USERS
$search = trim($_GET['search'] ?? '');

if ($search !== '') {

    $stmt = $conn->prepare(
        "SELECT id, FullName, EmailAddress, Gender,
                Age, Role, CreatedAt
         FROM users
         WHERE FullName LIKE ?
            OR EmailAddress LIKE ?
         ORDER BY id ASC"
    );

    $term = "%" . $search . "%";

    $stmt->bind_param("ss", $term, $term);
    $stmt->execute();

    $users = $stmt->get_result();

} else {

    // Display all users in ascending ID order
    $users = $conn->query(
        "SELECT id, FullName, EmailAddress, Gender,
                Age, Role, CreatedAt
         FROM users
         ORDER BY id ASC"
    );
}

// 8. TOTAL USER COUNT
$count_result = $conn->query(
    "SELECT
        COUNT(*) AS total_users,
        SUM(CASE WHEN Role = 'Admin' THEN 1 ELSE 0 END) AS total_admins,
        SUM(CASE WHEN Role = 'User' THEN 1 ELSE 0 END) AS total_normal_users
     FROM users"
);

$statistics = $count_result->fetch_assoc();

$total_users = (int)$statistics['total_users'];
$total_admins = (int)$statistics['total_admins'];
$total_normal_users = (int)$statistics['total_normal_users'];

// 9. VIEW INDIVIDUAL USER
$selected_user = null;

if (isset($_GET['view'])) {

    $view_id = filter_var(
        $_GET['view'],
        FILTER_VALIDATE_INT
    );

    if ($view_id && $view_id > 0) {

        $stmt = $conn->prepare(
            "SELECT id, FullName, EmailAddress, Gender,
                    Age, Role, CreatedAt
             FROM users
             WHERE id = ?"
        );

        $stmt->bind_param("i", $view_id);
        $stmt->execute();

        $selected_user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

$message = $_GET['message'] ?? '';

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<title>User Management | Admin</title>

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
    font-size: 27px;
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

/* MAIN CONTAINER */

.container {
    width: 90%;
    max-width: 1250px;
    margin: 30px auto;
}

/* WELCOME SECTION */

.welcome {
    background: white;
    padding: 23px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
}

.welcome h2 {
    color: #146c43;
    margin-bottom: 10px;
}

/* STATISTICS */

.stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 20px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 24px;
    border-radius: 12px;
    border-left: 5px solid #198754;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
}

.stat-card h3 {
    color: #65756a;
    font-size: 15px;
    margin-bottom: 12px;
}

.stat-card p {
    color: #146c43;
    font-size: 30px;
    font-weight: bold;
}

/* SECTIONS */

.section {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
}

.section h2 {
    color: #146c43;
    margin-bottom: 20px;
}

/* SEARCH */

.search {
    display: flex;
    gap: 10px;
    margin-bottom: 22px;
}

.search input {
    width: 350px;
    max-width: 100%;
    padding: 12px;
    border: 1px solid #ccd8cf;
    border-radius: 7px;
    font-size: 14px;
}

/* BUTTONS */

.btn {
    display: inline-block;
    padding: 10px 15px;
    background: #198754;
    color: white;
    border: none;
    border-radius: 6px;
    text-decoration: none;
    cursor: pointer;
    font-size: 13px;
}

.btn:hover {
    opacity: .9;
}

.view-btn {
    background: #0d6efd;
}

.reset-btn {
    background: #6c757d;
}

/* TABLE */

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
}

th, td {
    padding: 14px;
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

/* ROLE LABELS */

.role {
    display: inline-block;
    padding: 5px 11px;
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

/* ROLE FORM */

.role-form {
    display: flex;
    align-items: center;
    gap: 7px;
}

.role-form select {
    padding: 8px;
    border: 1px solid #ccd8cf;
    border-radius: 5px;
}

/* MESSAGE */

.message {
    background: #e2f4e9;
    color: #146c43;
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
}

/* USER DETAILS */

.details {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.detail-item {
    padding: 15px;
    background: #f3f8f4;
    border-radius: 8px;
}

.detail-item strong {
    display: block;
    color: #146c43;
    margin-bottom: 8px;
}

.detail-item span {
    color: #46564b;
    overflow-wrap: anywhere;
}

footer {
    text-align: center;
    padding: 25px;
    color: #65756a;
}

/* RESPONSIVE */

@media(max-width: 650px) {

    .container {
        width: 94%;
    }

    .search {
        flex-direction: column;
    }

    .search input {
        width: 100%;
    }

    .details {
        grid-template-columns: 1fr;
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

    <h1>User Management</h1>

    <p>
        Smart Food Nutrition & Personalized Meal
        Recommendation System
    </p>

</header>

<!-- NAVIGATION -->

<nav>

    <a href="admin.php">Admin Dashboard</a>

    <a href="admin_users.php">Manage Users</a>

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


    <!-- WELCOME -->

    <div class="welcome">

        <h2>
            Welcome, <?php echo e($current_admin['FullName']); ?>!
        </h2>

        <p>
            Manage registered users and administrator roles
            from this page.
        </p>

    </div>


    <!-- STATISTICS -->

    <div class="stats">

        <div class="stat-card">

            <h3>Total Registered Users</h3>

            <p><?php echo $total_users; ?></p>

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


    <!-- SELECTED USER DETAILS -->

    <?php if (isset($_GET['view'])): ?>

        <div class="section">

            <h2>User Details</h2>

            <?php if ($selected_user): ?>

                <div class="details">

                    <div class="detail-item">
                        <strong>User ID</strong>
                        <span><?php echo e($selected_user['id']); ?></span>
                    </div>

                    <div class="detail-item">
                        <strong>Full Name</strong>
                        <span><?php echo e($selected_user['FullName']); ?></span>
                    </div>

                    <div class="detail-item">
                        <strong>Email Address</strong>
                        <span><?php echo e($selected_user['EmailAddress']); ?></span>
                    </div>

                    <div class="detail-item">
                        <strong>Gender</strong>
                        <span><?php echo e($selected_user['Gender']); ?></span>
                    </div>

                    <div class="detail-item">
                        <strong>Age</strong>
                        <span><?php echo e($selected_user['Age']); ?></span>
                    </div>

                    <div class="detail-item">
                        <strong>Role</strong>
                        <span><?php echo e($selected_user['Role']); ?></span>
                    </div>

                    <div class="detail-item">
                        <strong>Registration Date</strong>
                        <span><?php echo e($selected_user['CreatedAt']); ?></span>
                    </div>

                </div>

            <?php else: ?>

                <p>User not found.</p>

            <?php endif; ?>

            <br>

            <a href="admin_users.php" class="btn reset-btn">
                Close Details
            </a>

        </div>

    <?php endif; ?>


    <!-- USER LIST -->

    <div class="section">

        <h2>Registered Users</h2>

        <!-- SEARCH -->

        <form
            method="GET"
            action="admin_users.php"
            class="search"
        >

            <input
                type="text"
                name="search"
                placeholder="Search by name or email address..."
                value="<?php echo e($search); ?>"
            >

            <button type="submit" class="btn">
                Search
            </button>

            <a href="admin_users.php" class="btn reset-btn">
                Reset
            </a>

        </form>


        <!-- USER TABLE -->

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>ID</th>

                        <th>Full Name</th>

                        <th>Email Address</th>

                        <th>Gender</th>

                        <th>Age</th>

                        <th>Role</th>

                        <th>Created At</th>

                        <th>View</th>

                        <th>Manage Role</th>

                    </tr>

                </thead>

                <tbody>

                <?php if ($users && $users->num_rows > 0): ?>

                    <?php while ($user = $users->fetch_assoc()): ?>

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
                                <?php echo e($user['Gender']); ?>
                            </td>

                            <td>
                                <?php echo e($user['Age']); ?>
                            </td>

                            <td>

                                <span class="role
                                    <?php echo $user['Role'] === 'Admin'
                                        ? 'admin-role'
                                        : 'user-role'; ?>">

                                    <?php echo e($user['Role']); ?>

                                </span>

                            </td>

                            <td>
                                <?php echo e($user['CreatedAt']); ?>
                            </td>

                            <td>

                                <a
                                    href="admin_users.php?view=<?php echo (int)$user['id']; ?>"
                                    class="btn view-btn"
                                >
                                    View
                                </a>

                            </td>

                            <td>

                                <?php if ((int)$user['id'] !== $current_admin_id): ?>

                                    <form
                                        method="POST"
                                        action="admin_users.php"
                                        class="role-form"
                                        onsubmit="return confirm('Are you sure you want to change this user role?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo e($_SESSION['csrf_token']); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="update_role"
                                        >

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?php echo (int)$user['id']; ?>"
                                        >

                                        <select name="role">

                                            <option
                                                value="User"
                                                <?php echo $user['Role'] === 'User'
                                                    ? 'selected'
                                                    : ''; ?>
                                            >
                                                User
                                            </option>

                                            <option
                                                value="Admin"
                                                <?php echo $user['Role'] === 'Admin'
                                                    ? 'selected'
                                                    : ''; ?>
                                            >
                                                Admin
                                            </option>

                                        </select>

                                        <button
                                            type="submit"
                                            class="btn"
                                        >
                                            Update
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <span>Current Admin</span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="9">
                            No registered users found.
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
