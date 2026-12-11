<?php
$u = current_user();
$inSidebarShell = ((!empty($passengerShell) && $u && $u['role'] === 'passenger')
                || (!empty($operatorShell) && $u && $u['role'] === 'operator')
                || (!empty($adminShell) && $u && $u['role'] === 'admin'));
if (!empty($authLayout)): ?>
    </div>
</main>
<?php elseif ($inSidebarShell): ?>
        </main>
        <footer class="dash-footer">
            <span>&copy; <?= date('Y') ?> <strong><?= e(setting('site_name', APP_NAME)) ?></strong> · Smart Rural E-Ticketing</span>
            <span class="dash-footer-links">
                <a href="mailto:<?= e(setting('support_email')) ?>"><?= e(setting('support_email')) ?></a>
                ·
                <a href="<?= e(url('terms.php')) ?>">Terms &amp; Conditions</a>
            </span>
        </footer>
    </div>
</div>
<?php else: ?>
<?php if (!empty($floatingHeader) && empty($fullWidthPage)): ?>
    </div>
<?php endif; ?>
</main>
<div class="footer-skyline-wrap" aria-hidden="true">
    <img src="<?= e(url('assets/img/footer-skyline.png')) ?>" alt="" class="footer-skyline-img">
    <svg class="footer-wave" viewBox="0 0 1440 72" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
        <defs>
            <linearGradient id="fWaveGlow" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0%" stop-color="#2e7d5b"/>
                <stop offset="35%" stop-color="#8cc5a6"/>
                <stop offset="68%" stop-color="#2e7d5b"/>
                <stop offset="100%" stop-color="#8cc5a6"/>
            </linearGradient>
        </defs>
        <path d="M0,48 C260,8 480,14 760,36 C1040,58 1240,18 1440,30 L1440,72 L0,72 Z" fill="#0d2329"/>
        <path d="M0,48 C260,8 480,14 760,36 C1040,58 1240,18 1440,30" fill="none" stroke="url(#fWaveGlow)" stroke-width="3.5"/>
    </svg>
</div>
<footer class="site-footer">
    <div class="container">
        <div class="footer-cols">
            <div class="footer-brand">
                <a href="<?= e(url('index.php')) ?>" class="footer-logo-link">
                    <img src="<?= e(site_logo_url()) ?>" alt="<?= e(setting('site_name', APP_NAME)) ?>">
                </a>
                <p>Connecting people across Nepal with safe, reliable and transparent bus travel.</p>
            </div>

            <div class="footer-col">
                <h4><i class="fa-solid fa-bolt"></i> Quick Links</h4>
                <ul class="footer-list">
                    <li><a href="<?= e(url('index.php')) ?>"><span><i class="fa-solid fa-house"></i> Home</span><i class="fa-solid fa-chevron-right chev"></i></a></li>
                    <li><a href="<?= e(url('rentals.php')) ?>"><span><i class="fa-solid fa-key"></i> Rental Service</span><i class="fa-solid fa-chevron-right chev"></i></a></li>
                    <li><a href="<?= e(url('offers.php')) ?>"><span><i class="fa-solid fa-tags"></i> Offers &amp; Discounts</span><i class="fa-solid fa-chevron-right chev"></i></a></li>
                    <li><a href="<?= e(url('index.php#about')) ?>"><span><i class="fa-solid fa-circle-info"></i> About Us</span><i class="fa-solid fa-chevron-right chev"></i></a></li>
                    <li><a href="<?= e(url('terms.php')) ?>"><span><i class="fa-regular fa-file-lines"></i> Terms &amp; Conditions</span><i class="fa-solid fa-chevron-right chev"></i></a></li>
                </ul>
            </div>

            <div class="footer-col">
                <h4><i class="fa-solid fa-share-nodes"></i> Connect With Us</h4>
                <ul class="footer-list">
                    <li><a href="mailto:<?= e(setting('support_email')) ?>"><span><i class="fa-regular fa-envelope"></i> <?= e(setting('support_email')) ?></span></a></li>
                    <li><a href="tel:<?= e(setting('support_phone')) ?>"><span><i class="fa-solid fa-phone"></i> <?= e(setting('support_phone')) ?></span></a></li>
                </ul>
                <div class="footer-socials" aria-label="Social links">
                    <a href="https://www.facebook.com" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                    <a href="https://www.instagram.com" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
                    <a href="https://www.youtube.com" aria-label="YouTube"><i class="fa-brands fa-youtube"></i></a>
                    <a href="https://www.x.com" aria-label="X"><i class="fa-brands fa-x-twitter"></i></a>
                </div>
            </div>
        </div>

        <div class="footer-bottom">
            <span>&copy; <?= date('Y') ?> <?= e(setting('site_name', APP_NAME)) ?>. All rights reserved.</span>
            <span><?= e(setting('site_tagline', APP_TAGLINE)) ?></span>
        </div>
    </div>
</footer>
<?php endif; ?>
<script src="<?= e(url('assets/js/app.js')) ?>?v=<?= @filemtime(__DIR__ . '/../assets/js/app.js') ?: 1 ?>"></script>
</body>
</html>
