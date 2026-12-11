<?php
/**
 * Gantabya Editorial Hero orchestrator.
 * Composes the sage-green animated canvas, radial white dome, editorial heading,
 * animated Nepal bus journey scene, floating demo info cards, and live bus search panel.
 */
?>
<section class="gg-hero" aria-label="Welcome to <?= e(setting('site_name', APP_NAME)) ?>">
    <div class="gg-blob gg-blob-1" aria-hidden="true"></div>
    <div class="gg-blob gg-blob-2" aria-hidden="true"></div>
    <div class="gg-blob gg-blob-3" aria-hidden="true"></div>
    <div class="gg-3d-bg" id="ggHeroBus3D" data-logo-url="<?= e(site_logo_url()) ?>" aria-hidden="true"></div>
    <div class="gg-dome" aria-hidden="true"></div>
    <div class="gg-grain" aria-hidden="true"></div>

    <div class="gg-container">
        <div class="gg-hero-copy">
            <div class="gg-hero-main">
                <div class="gg-eyebrow">
                    <span class="gg-eyebrow-dot" aria-hidden="true"></span>
                    <span>RURAL TRANSPORT, MADE SIMPLE</span>
                </div>

                <h1 class="gg-title">
                    Every Journey,<br>
                    <em>Connected</em> to Every Corner.
                </h1>

                <p class="gg-subtitle">
                    From busy highways to remote villages, discover bus &amp; jeep routes, check schedules,
                    reserve your seats and travel confidently across Nepal.
                </p>
            </div>

            <div class="gg-cta-row">
                <a class="gg-btn-primary" href="<?= e(url('search.php')) ?>">Find Vehicles →</a>
                <a class="gg-btn-secondary" href="<?= e(url('routes.php')) ?>">Explore Routes</a>
            </div>

            <?php require __DIR__ . '/bus_search_panel.php'; ?>
        </div>
    </div>
</section>
<script type="module" src="<?= e(url('assets/js/hero-bus-3d.js')) ?>?v=7"></script>
