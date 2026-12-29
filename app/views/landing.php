<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f7f8f3">
    <meta name="description" content="Discover and share surplus food at MMU campus with FoodLoop.">
    <title>FoodLoop | Good food deserves another chance</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="landing-page">
    <header class="landing-header">
        <a class="brand" href="index.php" aria-label="FoodLoop home"><span class="brand-mark" aria-hidden="true">🥑</span><span>food<span class="brand-light">loop</span></span></a>
        <nav class="landing-nav" aria-label="Main navigation">
            <a href="#how-it-works">How it works</a>
            <a href="#features">Features</a>
            <a href="#community">Our community</a>
        </nav>
        <div class="landing-header-actions">
            <a class="landing-signin" href="index.php?mode=login">Sign in</a>
            <a class="landing-button landing-button-small" href="index.php?mode=register">Join FoodLoop <span aria-hidden="true">→</span></a>
        </div>
    </header>

    <?php if ($flash): ?>
        <div class="landing-flash"><div class="alert alert-<?= h($flash['type']) ?>" role="status"><?= h($flash['message']) ?></div></div>
    <?php endif; ?>

    <main>
        <section class="landing-hero">
            <div class="landing-hero-copy">
                <span class="landing-eyebrow"><span aria-hidden="true">✳</span> MMU CAMPUS FOOD SHARING</span>
                <h1>Good food deserves <span>another chance.</span></h1>
                <p>Find surplus meals, share what you can’t use, and help make our campus a little more sustainable.</p>
                <div class="landing-hero-actions">
                    <a class="landing-button" href="index.php?mode=register">Get started <span aria-hidden="true">→</span></a>
                    <a class="landing-secondary-link" href="#how-it-works">See how it works <span aria-hidden="true">↓</span></a>
                </div>
                <div class="landing-trust-line"><span class="landing-trust-mark" aria-hidden="true">✓</span> Built for a more connected campus community</div>
            </div>
            <div class="landing-hero-art" aria-hidden="true">
                <span class="landing-art-orbit landing-art-orbit-one"></span>
                <span class="landing-art-orbit landing-art-orbit-two"></span>
                <div class="landing-food-plate"><span>🥑</span><small>GOOD FOOD<br>GOES AROUND</small></div>
                <span class="landing-art-leaf landing-art-leaf-one">⌁</span>
                <span class="landing-art-leaf landing-art-leaf-two">✳</span>
                <div class="landing-loop-card"><span>SHARE</span><b>→</b><span>RESERVE</span><b>→</b><span>COLLECT</span></div>
            </div>
            <span class="landing-hero-glow" aria-hidden="true"></span>
        </section>

        <section class="landing-section" id="features">
            <div class="landing-section-heading">
                <span class="landing-eyebrow">ONE CAMPUS, WORKING TOGETHER</span>
                <h2>A better food loop for everyone.</h2>
                <p>FoodLoop connects the people who have extra food with the people and partners who can use it.</p>
            </div>
            <div class="landing-feature-grid">
                <article class="landing-feature-card">
                    <span class="landing-feature-icon feature-icon-sage" aria-hidden="true">⌕</span>
                    <span class="landing-feature-label">FOR STUDENTS &amp; STAFF</span>
                    <h3>Find your next meal</h3>
                    <p>Explore available campus food, reserve portions, and collect with a secure pickup QR code.</p>
                    <a href="index.php?mode=register">Create an account <span aria-hidden="true">→</span></a>
                </article>
                <article class="landing-feature-card">
                    <span class="landing-feature-icon feature-icon-peach" aria-hidden="true">♧</span>
                    <span class="landing-feature-label">FOR FOOD PROVIDERS</span>
                    <h3>Share your surplus</h3>
                    <p>Post food for pickup, manage listings, confirm collections, and earn recognition points.</p>
                    <a href="index.php?mode=register">Join the community <span aria-hidden="true">→</span></a>
                </article>
                <article class="landing-feature-card">
                    <span class="landing-feature-icon feature-icon-lilac" aria-hidden="true">⇄</span>
                    <span class="landing-feature-label">FOR CAMPUS TEAMS</span>
                    <h3>Rescue food together</h3>
                    <p>Coordinate food partners, safety checks, recipients, and deliveries. Administrators manage platform access.</p>
                    <a href="index.php?mode=login">Sign in to your workspace <span aria-hidden="true">→</span></a>
                </article>
            </div>
        </section>

        <section class="landing-process" id="how-it-works">
            <div class="landing-process-intro">
                <span class="landing-eyebrow">SIMPLE BY DESIGN</span>
                <h2>Small steps.<br>Less food wasted.</h2>
                <p>From a new listing to a confirmed pickup, every step has a place in one shared campus workflow.</p>
                <a class="landing-text-link" href="index.php?mode=register">Be part of the loop <span aria-hidden="true">→</span></a>
            </div>
            <div class="landing-steps">
                <article class="landing-step"><span class="landing-step-number">01</span><div><h3>Share</h3><p>Food providers post surplus food with portions, location, and a pickup window.</p></div><span class="landing-step-icon" aria-hidden="true">♧</span></article>
                <article class="landing-step"><span class="landing-step-number">02</span><div><h3>Reserve</h3><p>Students and staff discover available food and reserve what they can collect.</p></div><span class="landing-step-icon" aria-hidden="true">▣</span></article>
                <article class="landing-step"><span class="landing-step-number">03</span><div><h3>Collect &amp; redistribute</h3><p>QR-confirmed pickups and campus partnerships help food reach the right people.</p></div><span class="landing-step-icon" aria-hidden="true">↗</span></article>
            </div>
        </section>

        <section class="landing-community" id="community">
            <div>
                <span class="landing-eyebrow">GOOD FOOD. LESS WASTE.</span>
                <h2>Let’s make sharing part of campus life.</h2>
                <p>Create a student or staff account to discover food. Providers and campus teams can join and ask an administrator for the right workspace access.</p>
            </div>
            <div class="landing-community-actions">
                <a class="landing-button landing-button-light" href="index.php?mode=register">Create your account <span aria-hidden="true">→</span></a>
                <a class="landing-community-signin" href="index.php?mode=login">Already a member? Sign in</a>
            </div>
        </section>
    </main>

    <footer class="landing-footer">
        <a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">🥑</span><span>food<span class="brand-light">loop</span></span></a>
        <span>Made for a campus with less waste <span aria-hidden="true">♥</span></span>
        <a href="index.php?mode=login">Member sign in</a>
    </footer>
</body>
</html>
