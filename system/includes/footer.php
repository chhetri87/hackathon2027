</main>
<footer class="site-footer">
    <div class="container footer-inner">
        <div>
            <strong>GaunGadi</strong> — <?= e(APP_TAGLINE) ?><br>
            <small>Hackathon MVP. Payment is collected offline by the operator. Live GPS tracking is not part of this release.</small>
        </div>
        <div class="footer-links">
            <a href="<?= e(url('search.php')) ?>">Find bus</a>
            <a href="<?= e(url('register.php?type=operator')) ?>">Become an operator</a>
        </div>
    </div>
</footer>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
