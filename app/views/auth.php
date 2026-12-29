<?php
$registerMode = (($_GET['mode'] ?? '') === 'register');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f7f8f3">
    <title>FoodLoop | <?= $registerMode ? 'Create account' : 'Sign in' ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <?php if (!$registerMode): ?><script src="assets/js/auth.js?v=<?= (int) filemtime(__DIR__ . '/../../public/assets/js/auth.js') ?>-<?= (int) filesize(__DIR__ . '/../../public/assets/js/auth.js') ?>" defer></script><?php endif; ?>
</head>
<body class="auth-page">
    <main class="auth-shell">
        <section class="auth-brand-panel">
            <a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">🥑</span><span>food<span class="brand-light">loop</span></span></a>
            <div class="auth-message">
                <span class="hero-kicker">MMU CAMPUS FOOD SHARING</span>
                <h1>Good food deserves another chance.</h1>
                <p>Find surplus food, coordinate collections, and help your campus waste less.</p>
            </div>
            <div class="auth-impact"><span>♧</span><strong>Share food. Grow community.</strong><small>One campus, less waste.</small></div>
        </section>
        <section class="auth-form-panel">
            <div class="auth-card">
                <span class="eyebrow">WELCOME TO FOODLOOP</span>
                <h2><?= $registerMode ? 'Create your account' : 'Welcome back' ?></h2>
                <p class="form-intro"><?= $registerMode ? 'Register as a student or staff member to reserve campus food.' : 'Sign in to continue to your FoodLoop workspace.' ?></p>
                <?php if ($flash): ?>
                    <div class="alert alert-<?= h($flash['type']) ?>" role="status"><?= h($flash['message']) ?></div>
                <?php endif; ?>
                <form method="post" class="form-stack">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $registerMode ? 'register' : 'login' ?>">
                    <input type="hidden" name="return_tab" value="<?= $registerMode ? 'register' : 'login' ?>">
                    <label class="field-label">Email address
                        <input type="email" name="email" autocomplete="email" required maxlength="190" placeholder="you@university.edu">
                    </label>
                    <?php if ($registerMode): ?>
                        <label class="field-label">Your name
                            <input type="text" name="name" autocomplete="name" required minlength="2" maxlength="120" placeholder="Your full name">
                        </label>
                    <?php endif; ?>
                    <div class="field-label">
                        <label for="auth-password">Password</label>
                        <span class="password-control">
                            <input id="auth-password" type="password" name="password" autocomplete="<?= $registerMode ? 'new-password' : 'current-password' ?>" required <?= $registerMode ? 'minlength="10"' : '' ?> placeholder="<?= $registerMode ? 'At least 10 characters' : 'Enter your password' ?>">
                            <?php if (!$registerMode): ?>
                                <button class="password-toggle" type="button" data-password-toggle aria-controls="auth-password" aria-label="Show password" aria-pressed="false">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle><path data-eye-slash d="M3 3l18 18"></path></svg>
                                </button>
                            <?php endif; ?>
                        </span>
                    </div>
                    <button class="primary-button wide-button" type="submit"><?= $registerMode ? 'Create student account' : 'Sign in' ?><span aria-hidden="true">→</span></button>
                </form>
                <p class="auth-switch">
                    <?= $registerMode ? 'Already have an account?' : 'New to FoodLoop?' ?>
                    <a href="index.php?mode=<?= $registerMode ? 'login' : 'register' ?>"><?= $registerMode ? 'Sign in' : 'Create a student account' ?></a>
                </p>
                <div class="auth-note"><strong>Food provider or coordinator?</strong><br>Ask your administrator to assign your account role after you register.</div>
            </div>
        </section>
    </main>
</body>
</html>
