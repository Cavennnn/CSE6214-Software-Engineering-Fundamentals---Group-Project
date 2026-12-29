<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffffff">
    <meta http-equiv="refresh" content="3.3;url=index.php">
    <title>FoodLoop | Loading</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= (int) filemtime(__DIR__ . '/../../public/assets/css/style.css') ?>-<?= (int) filesize(__DIR__ . '/../../public/assets/css/style.css') ?>">
</head>
<body class="student-loading-page">
    <main class="student-loading-screen" role="status" aria-live="polite" aria-label="Loading your FoodLoop workspace">
        <div class="student-loading-brand">
            <span class="student-loading-mark" aria-hidden="true">🥑</span>
            <span class="student-loading-wordmark">food<span>loop</span></span>
        </div>
        <p class="student-loading-text">Loading<span class="student-loading-dots" aria-hidden="true"><span>.</span><span>.</span><span>.</span></span></p>
    </main>
</body>
</html>
