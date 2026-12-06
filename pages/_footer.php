    </main>

    <footer class="site-footer">
        <div class="footer-inner">
            <div class="footer-brand">
                <span class="brand-text footer-logo">PISTON<span class="brand-accent">PRO</span></span>
                <span class="footer-divider">|</span>
                <span class="footer-tagline">Vehicle Service Tracking System</span>
            </div>

            <div class="footer-meta">
                <span class="footer-copy">&copy; <?= date('Y') ?> PistonPro Workshop</span>
            </div>
        </div>
    </footer>

    <div class="toast-container" id="toastContainer" aria-live="polite"></div>
    <?php if (!empty($_pageToasts)): ?>
        <script>
            $(() => {
                const pageToasts = <?= json_encode($_pageToasts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>;
                if (typeof showAjaxNotification === 'function') {
                    pageToasts.forEach((t, idx) => {
                        setTimeout(() => showAjaxNotification(t.type || 'success', t.message || '', 4200), idx * 140);
                    });
                }
            });
        </script>
    <?php endif; ?>
</body>
</html>