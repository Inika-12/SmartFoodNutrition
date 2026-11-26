
<?php
session_start();
require_once "database.php";

// Check login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];

// Check whether the logged-in user is an administrator
$stmt = $conn->prepare(
    "SELECT FullName, Role FROM users WHERE id = ?"
);
$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();
$admin = $result->fetch_assoc();
$stmt->close();

if (!$admin || $admin['Role'] !== 'Admin') {
    http_response_code(403);
    exit("Access denied. Only administrators can access this page.");
}

// Get dashboard statistics
function getCount($conn, $table) {
    $allowed_tables = [
        'users',
        'foods',
        'meal_plans',
        'health_profiles'
    ];

    if (!in_array($table, $allowed_tables, true)) {
        return 0;
    }

    $result = $conn->query("SELECT COUNT(*) AS total FROM `$table`");

    if ($result) {
        $row = $result->fetch_assoc();
        return (int)$row['total'];
    }

    return 0;
}

$total_users = getCount($conn, 'users');
$total_foods = getCount($conn, 'foods');
$total_meals = getCount($conn, 'meal_plans');
$total_profiles = getCount($conn, 'health_profiles');

// Get recently registered users
$recent_users = $conn->query(
    "SELECT id, FullName, EmailAddress, Role, CreatedAt
     FROM users
     ORDER BY id DESC
     LIMIT 10"
);

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Admin Dashboard</title>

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
    background: #146c43;
    color: white;
    padding: 24px 7%;
}

header h1 {
    margin-bottom: 8px;
    font-size: 27px;
}

nav {
    background: white;
    padding: 16px 7%;
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.06);
}

nav a {
    color: #146c43;
    text-decoration: none;
    font-weight: bold;
}

.container {
    width: 90%;
    max-width: 1200px;
    margin: 30px auto;
}

.welcome {
    background: white;
    padding: 24px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.welcome h2 {
    color: #146c43;
    margin-bottom: 10px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 20px;
}

.stat-card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    border-left: 5px solid #198754;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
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

.section {
    background: white;
    padding: 23px;
    margin-top: 28px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.section h2 {
    color: #146c43;
    margin-bottom: 18px;
}

.actions {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
}

.action-card {
    background: #edf7f0;
    padding: 20px;
    border-radius: 10px;
}

.action-card h3 {
    color: #146c43;
    margin-bottom: 10px;
}

.action-card p {
    font-size: 14px;
    line-height: 1.5;
    margin-bottom: 15px;
}

.action-card a {
    display: inline-block;
    background: #198754;
    color: white;
    padding: 10px 15px;
    border-radius: 6px;
    text-decoration: none;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 600px;
}

th, td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid #e5eae6;
    font-size: 14px;
}

th {
    background: #eaf5ee;
    color: #146c43;
}

.role {
    background: #e2f4e9;
    color: #146c43;
    padding: 5px 10px;
    border-radius: 15px;
    font-size: 12px;
    font-weight: bold;
}

footer {
    text-align: center;
    padding: 25px;
    color: #65756a;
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
    <h1>Admin Dashboard</h1>
    <p>Smart Food Nutrition & Personalized Meal Recommendation System</p>
</header>

<nav>
    <a href="admin.php">Admin Home</a>
    <a href="dashboard.php">User Dashboard</a>
    <a href="foods.php">Manage Foods</a>
    <a href="recommendations.php">Meal Recommendations</a>
    <a href="logout.php">Logout</a>
</nav>

<div class="container">

    <div class="welcome">
        <h2>Welcome, <?php echo e($admin['FullName']); ?>!</h2>
        <p>You are logged in as an administrator. You can monitor users and manage the application's food information.</p>
    </div>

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

    </div>

    <div class="section">
        <h2>Admin Management</h2>

        <div class="actions">

            <div class="action-card">
                <h3>Reports and Analytics</h3>
                <p>View user statistics, food records, meal plans and nutrition reports.</p>
                <a href="admin_reports.php">View Reports</a>
            </div>

            <div class="action-card">
                <h3>User Management</h3>
                <p>View registered users, search accounts and manage user roles.</p>
                <a href="admin_users.php">Manage Users</a>
            </div>

            <div class="action-card">
                <h3>Food Management</h3>
                <p>Add, update, delete and view food nutritional information.</p>
                <a href="foods.php">Manage Foods</a>
            </div>

            <div class="action-card">
                <h3>Meal Plan Management</h3>
                <p>Add, edit, delete and view meal plans used for recommendations.</p>
                <a href="admin_meals.php">Manage Meal Plans</a>
            </div>

        </div>
    </div>

    <div class="section" id="users">
        <h2>Recently Registered Users</h2>

        <div class="table-wrapper">
            <table>
                <tr>
                    <th>ID</th>
                    <th>Full Name</th>
                    <th>Email Address</th>
                    <th>Role</th>
                    <th>Created At</th>
                </tr>

                <?php if ($recent_users && $recent_users->num_rows > 0): ?>

                    <?php while ($user = $recent_users->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo e($user['id']); ?></td>
                            <td><?php echo e($user['FullName']); ?></td>
                            <td><?php echo e($user['EmailAddress']); ?></td>
                            <td>
                                <span class="role">
                                    <?php echo e($user['Role']); ?>
                                </span>
                            </td>
                            <td><?php echo e($user['CreatedAt']); ?></td>
                        </tr>
                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5">No registered users found.</td>
                    </tr>

                <?php endif; ?>

            </table>
        </div>
    </div>

</div>

<footer>
    Smart Food Nutrition System | Admin Module
</footer>

</body>
</html>
