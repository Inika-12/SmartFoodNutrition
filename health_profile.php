
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once 'database.php';

$userId = (int) $_SESSION['user_id'];
$message = "";
$messageType = "success";

$activityOptions = [
    "Sedentary",
    "Lightly Active",
    "Moderately Active",
    "Very Active",
    "Extra Active"
];

$dietOptions = [
    "Vegetarian",
    "Non-Vegetarian",
    "Vegan",
    "Eggetarian",
    "No Preference"
];

$goalOptions = [
    "Weight Loss",
    "Weight Maintenance",
    "Weight Gain",
    "Healthy Eating"
];

$uploadDirectory = __DIR__ . "/uploads/profiles/";

if (!is_dir($uploadDirectory)) {
    mkdir($uploadDirectory, 0755, true);
}

if (empty($_SESSION['health_profile_csrf'])) {
    $_SESSION['health_profile_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['health_profile_csrf'];

// Get the logged-in user's details.
$userStmt = $conn->prepare(
    "SELECT FullName, ProfilePhoto FROM users WHERE id = ?"
);
$userStmt->bind_param("i", $userId);
$userStmt->execute();
$userResult = $userStmt->get_result();
$user = $userResult->fetch_assoc();
$userStmt->close();

if (!$user) {
    session_destroy();
    header("Location: login.php");
    exit;
}

// Load the existing health profile.
$profileStmt = $conn->prepare(
    "SELECT height_cm, weight_kg, activity_level,
            diet_preference, health_goal
     FROM health_profiles
     WHERE user_id = ?"
);
$profileStmt->bind_param("i", $userId);
$profileStmt->execute();
$profileResult = $profileStmt->get_result();
$profile = $profileResult->fetch_assoc();
$profileStmt->close();

if (!$profile) {
    $profile = [
        "height_cm" => "",
        "weight_kg" => "",
        "activity_level" => "Sedentary",
        "diet_preference" => "No Preference",
        "health_goal" => "Healthy Eating"
    ];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validate the security token.
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)) {

        $message = "Invalid request. Please refresh the page and try again.";
        $messageType = "error";

    } else {

        $action = $_POST['action'] ?? '';

        // SAVE HEALTH PROFILE
        if ($action === "save_profile") {

            $height = filter_var(
                $_POST['height_cm'] ?? '',
                FILTER_VALIDATE_FLOAT
            );

            $weight = filter_var(
                $_POST['weight_kg'] ?? '',
                FILTER_VALIDATE_FLOAT
            );

            $activity = $_POST['activity_level'] ?? '';
            $diet = $_POST['diet_preference'] ?? '';
            $goal = $_POST['health_goal'] ?? '';

            if ($height === false || $height < 50 || $height > 250) {
                $message = "Enter a valid height between 50 and 250 cm.";
                $messageType = "error";

            } elseif ($weight === false ||
                      $weight < 10 || $weight > 500) {

                $message = "Enter a valid weight between 10 and 500 kg.";
                $messageType = "error";

            } elseif (!in_array($activity, $activityOptions, true) ||
                      !in_array($diet, $dietOptions, true) ||
                      !in_array($goal, $goalOptions, true)) {

                $message = "Please select valid options in all fields.";
                $messageType = "error";

            } else {

                $saveStmt = $conn->prepare(
                    "INSERT INTO health_profiles
                    (user_id, height_cm, weight_kg,
                     activity_level, diet_preference, health_goal)
                    VALUES (?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                    height_cm = VALUES(height_cm),
                    weight_kg = VALUES(weight_kg),
                    activity_level = VALUES(activity_level),
                    diet_preference = VALUES(diet_preference),
                    health_goal = VALUES(health_goal)"
                );

                $saveStmt->bind_param(
                    "iddsss",
                    $userId,
                    $height,
                    $weight,
                    $activity,
                    $diet,
                    $goal
                );

                if ($saveStmt->execute()) {
                    $message = "Your health profile has been saved successfully.";

                    $profile = [
                        "height_cm" => $height,
                        "weight_kg" => $weight,
                        "activity_level" => $activity,
                        "diet_preference" => $diet,
                        "health_goal" => $goal
                    ];
                } else {
                    $message = "Unable to save your profile. Please try again.";
                    $messageType = "error";
                }

                $saveStmt->close();
            }
        }

        // UPLOAD OR REPLACE PROFILE PHOTO
        elseif ($action === "upload_photo") {

            if (!isset($_FILES['profile_photo']) ||
                $_FILES['profile_photo']['error'] !== UPLOAD_ERR_OK) {

                $message = "Please select a photo smaller than 2 MB.";
                $messageType = "error";

            } elseif ($_FILES['profile_photo']['size'] > 2 * 1024 * 1024) {

                $message = "Photo size must not exceed 2 MB.";
                $messageType = "error";

            } elseif (!is_uploaded_file(
                $_FILES['profile_photo']['tmp_name']
            )) {

                $message = "Invalid uploaded file.";
                $messageType = "error";

            } else {

                $tmpFile = $_FILES['profile_photo']['tmp_name'];
                $imageInfo = @getimagesize($tmpFile);

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($tmpFile);

                $allowedTypes = [
                    "image/jpeg" => "jpg",
                    "image/png"  => "png",
                    "image/webp" => "webp"
                ];

                if ($imageInfo === false ||
                    !isset($allowedTypes[$mimeType])) {

                    $message = "Choose a valid JPG, PNG, or WebP image.";
                    $messageType = "error";

                } else {

                    $newPhoto = bin2hex(random_bytes(16))
                              . "." . $allowedTypes[$mimeType];

                    $newPhotoPath = $uploadDirectory . $newPhoto;

                    if (!move_uploaded_file($tmpFile, $newPhotoPath)) {

                        $message = "Unable to upload the photo. Check folder permissions.";
                        $messageType = "error";

                    } else {

                        $photoStmt = $conn->prepare(
                            "UPDATE users
                             SET ProfilePhoto = ?
                             WHERE id = ?"
                        );

                        $photoStmt->bind_param(
                            "si",
                            $newPhoto,
                            $userId
                        );

                        if ($photoStmt->execute()) {

                            $oldPhoto = $user['ProfilePhoto'];

                            $user['ProfilePhoto'] = $newPhoto;
                            $message = "Profile photo uploaded successfully.";

                            // Delete the previous photo after updating the database.
                            if (!empty($oldPhoto)) {
                                $oldPath = $uploadDirectory
                                         . basename($oldPhoto);

                                if (is_file($oldPath)) {
                                    unlink($oldPath);
                                }
                            }

                        } else {

                            if (is_file($newPhotoPath)) {
                                unlink($newPhotoPath);
                            }

                            $message = "Unable to save the photo. Please try again.";
                            $messageType = "error";
                        }

                        $photoStmt->close();
                    }
                }
            }
        }

        // REMOVE PROFILE PHOTO
        elseif ($action === "remove_photo") {

            $oldPhoto = $user['ProfilePhoto'];

            $removeStmt = $conn->prepare(
                "UPDATE users SET ProfilePhoto = NULL WHERE id = ?"
            );

            $removeStmt->bind_param("i", $userId);

            if ($removeStmt->execute()) {

                $user['ProfilePhoto'] = null;
                $message = "Profile photo removed successfully.";

                if (!empty($oldPhoto)) {
                    $oldPath = $uploadDirectory . basename($oldPhoto);

                    if (is_file($oldPath)) {
                        unlink($oldPath);
                    }
                }

            } else {
                $message = "Unable to remove the profile photo.";
                $messageType = "error";
            }

            $removeStmt->close();
        }
    }
}

$fullName = $user['FullName'] ?? 'User';
$profilePhoto = $user['ProfilePhoto'] ?? '';

$initial = strtoupper(substr($fullName, 0, 1));

$photoUrl = "";

if (!empty($profilePhoto)) {
    $photoUrl = "uploads/profiles/"
              . rawurlencode(basename($profilePhoto));
}

// Calculate BMI when height and weight are available.
$bmi = null;

if (!empty($profile['height_cm']) &&
    !empty($profile['weight_kg'])) {

    $heightMetres = (float) $profile['height_cm'] / 100;
    $bmi = (float) $profile['weight_kg']
         / ($heightMetres * $heightMetres);
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Health Profile | Smart Food Nutrition</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #f3f7f4;
            color: #25352c;
        }

        .navbar {
            background: #176b45;
            color: white;
            padding: 18px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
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

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            color: #176b45;
            font-size: 30px;
            margin-bottom: 9px;
        }

        .page-heading p {
            color: #69776e;
            line-height: 1.6;
        }

        .message {
            padding: 14px 16px;
            margin-bottom: 22px;
            border-radius: 9px;
            line-height: 1.5;
        }

        .success {
            background: #e4f6eb;
            color: #176b45;
            border: 1px solid #bce8cc;
        }

        .error {
            background: #fff0ee;
            color: #b42318;
            border: 1px solid #f2c3bd;
        }

        .layout {
            display: grid;
            grid-template-columns: 320px 1fr;
            gap: 24px;
            align-items: start;
        }

        .card {
            background: white;
            padding: 26px;
            border-radius: 15px;
            box-shadow: 0 5px 22px rgba(20, 60, 35, 0.07);
            margin-bottom: 24px;
        }

        .card h2 {
            font-size: 20px;
            margin-bottom: 8px;
            color: #176b45;
        }

        .subtext {
            font-size: 13px;
            color: #78847c;
            line-height: 1.6;
            margin-bottom: 22px;
        }

        .avatar {
            width: 125px;
            height: 125px;
            border-radius: 50%;
            background: #d9f0e1;
            color: #176b45;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 45px;
            font-weight: bold;
            margin: 10px auto 16px;
            overflow: hidden;
        }

        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .user-name {
            text-align: center;
            font-size: 19px;
            font-weight: bold;
            margin-bottom: 6px;
            overflow-wrap: anywhere;
        }

        .user-label {
            text-align: center;
            color: #7a877e;
            font-size: 13px;
            margin-bottom: 24px;
        }

        .photo-form {
            border-top: 1px solid #edf1ed;
            padding-top: 20px;
        }

        label {
            display: block;
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 8px;
            color: #34463a;
        }

        input,
        select {
            width: 100%;
            padding: 12px;
            border: 1px solid #d8e1da;
            border-radius: 8px;
            font-size: 14px;
            background: #fff;
            margin-bottom: 19px;
            color: #25352c;
        }

        input:focus,
        select:focus {
            outline: 2px solid #b5e3c6;
            border-color: #2c8c5b;
        }

        input[type="file"] {
            padding: 10px;
            font-size: 13px;
        }

        .hint {
            display: block;
            color: #7a877e;
            font-size: 12px;
            margin-top: -12px;
            margin-bottom: 16px;
            line-height: 1.5;
        }

        .btn {
            display: inline-block;
            padding: 12px 18px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
        }

        .btn-primary {
            background: #198754;
            color: white;
        }

        .btn-primary:hover {
            background: #146c43;
        }

        .btn-secondary {
            background: #edf4ef;
            color: #176b45;
        }

        .btn-secondary:hover {
            background: #dcebe0;
        }

        .btn-danger {
            background: #fff0ee;
            color: #b42318;
            border: 1px solid #f2c3bd;
        }

        .btn-danger:hover {
            background: #ffe2de;
        }

        .btn-full {
            width: 100%;
            margin-bottom: 10px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0 20px;
        }

        .form-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 3px;
        }

        .bmi-box {
            background: #eef8f1;
            border: 1px solid #d7eddd;
            border-radius: 11px;
            padding: 18px;
            margin-top: 22px;
        }

        .bmi-box h3 {
            color: #176b45;
            font-size: 15px;
            margin-bottom: 8px;
        }

        .bmi-number {
            font-size: 28px;
            font-weight: bold;
            color: #176b45;
        }

        .bmi-note {
            font-size: 12px;
            color: #64766a;
            line-height: 1.6;
            margin-top: 8px;
        }

        .footer {
            text-align: center;
            padding: 25px 15px;
            color: #7a877e;
            font-size: 13px;
        }

        @media (max-width: 800px) {
            .layout {
                grid-template-columns: 1fr;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .navbar {
                padding: 18px 5%;
            }

            .navbar a {
                margin-left: 0;
                margin-right: 14px;
                display: inline-block;
                margin-top: 8px;
            }

            .page-heading h1 {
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
        <a href="recommendations.php">Recommendations</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <section class="page-heading">
        <h1>My Health Profile</h1>
        <p>
            Maintain your personal health information to help the system
            provide more suitable nutrition and meal recommendations.
        </p>
    </section>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo e($messageType); ?>">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>

    <div class="layout">

        <!-- PROFILE PHOTO CARD -->
        <aside class="card">
            <h2>Personal Information</h2>
            <p class="subtext">
                Manage your profile photo and personal account details.
            </p>

            <div class="avatar">
                <?php if ($photoUrl !== ""): ?>
                    <img
                        src="<?php echo e($photoUrl); ?>"
                        alt="Profile photo"
                    >
                <?php else: ?>
                    <?php echo e($initial); ?>
                <?php endif; ?>
            </div>

            <div class="user-name"><?php echo e($fullName); ?></div>
            <div class="user-label">Registered User</div>

            <form
                class="photo-form"
                method="POST"
                action="health_profile.php"
                enctype="multipart/form-data"
            >
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo e($csrfToken); ?>"
                >

                <input type="hidden" name="action" value="upload_photo">

                <label for="profile_photo">Choose Profile Photo</label>

                <input
                    type="file"
                    name="profile_photo"
                    id="profile_photo"
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    required
                >

                <small class="hint">
                    Accepted formats: JPG, PNG, WebP. Maximum size: 2 MB.
                </small>

                <button type="submit" class="btn btn-primary btn-full">
                    Upload / Replace Photo
                </button>
            </form>

            <?php if (!empty($profilePhoto)): ?>
                <form method="POST" action="health_profile.php">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo e($csrfToken); ?>"
                    >

                    <input type="hidden" name="action" value="remove_photo">

                    <button
                        type="submit"
                        class="btn btn-danger btn-full"
                        onclick="return confirm('Remove your profile photo?');"
                    >
                        Remove Photo
                    </button>
                </form>
            <?php endif; ?>

            <?php if ($bmi !== null): ?>
                <div class="bmi-box">
                    <h3>Your BMI</h3>

                    <div class="bmi-number">
                        <?php echo number_format($bmi, 1); ?>
                    </div>

                    <p class="bmi-note">
                        BMI is a screening measure, not a diagnosis.
                        Adult BMI interpretation may not apply to everyone.
                    </p>
                </div>
            <?php endif; ?>
        </aside>

        <!-- HEALTH PROFILE FORM -->
        <section class="card">
            <h2>Health Details</h2>

            <p class="subtext">
                Enter your height, weight, activity level, dietary
                preference, and health goal. You can update these details
                whenever needed.
            </p>

            <form method="POST" action="health_profile.php">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo e($csrfToken); ?>"
                >

                <input type="hidden" name="action" value="save_profile">

                <div class="form-grid">

                    <div>
                        <label for="height_cm">Height (cm)</label>

                        <input
                            type="number"
                            id="height_cm"
                            name="height_cm"
                            min="50"
                            max="250"
                            step="0.1"
                            placeholder="Example: 165"
                            value="<?php echo e($profile['height_cm']); ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="weight_kg">Weight (kg)</label>

                        <input
                            type="number"
                            id="weight_kg"
                            name="weight_kg"
                            min="10"
                            max="500"
                            step="0.1"
                            placeholder="Example: 60"
                            value="<?php echo e($profile['weight_kg']); ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="activity_level">Activity Level</label>

                        <select
                            id="activity_level"
                            name="activity_level"
                            required
                        >
                            <?php foreach ($activityOptions as $option): ?>
                                <option
                                    value="<?php echo e($option); ?>"
                                    <?php echo
                                        $profile['activity_level'] === $option
                                        ? 'selected'
                                        : '';
                                    ?>
                                >
                                    <?php echo e($option); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="diet_preference">Diet Preference</label>

                        <select
                            id="diet_preference"
                            name="diet_preference"
                            required
                        >
                            <?php foreach ($dietOptions as $option): ?>
                                <option
                                    value="<?php echo e($option); ?>"
                                    <?php echo
                                        $profile['diet_preference'] === $option
                                        ? 'selected'
                                        : '';
                                    ?>
                                >
                                    <?php echo e($option); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="health_goal">Health Goal</label>

                        <select
                            id="health_goal"
                            name="health_goal"
                            required
                        >
                            <?php foreach ($goalOptions as $option): ?>
                                <option
                                    value="<?php echo e($option); ?>"
                                    <?php echo
                                        $profile['health_goal'] === $option
                                        ? 'selected'
                                        : '';
                                    ?>
                                >
                                    <?php echo e($option); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        Save Health Profile
                    </button>

                    <a href="dashboard.php" class="btn btn-secondary">
                        Back to Dashboard
                    </a>
                </div>
            </form>
        </section>

    </div>
</main>

<footer class="footer">
    Smart Food Nutrition &amp; Personalized Meal Recommendation System
</footer>

</body>
</html>
