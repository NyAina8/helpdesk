</main>
    <footer class="site-footer">
        <p><?= htmlspecialchars(($translate ?? static fn (string $text): string => $text)('HelpDesk — Assistance informatique')) ?></p>
    </footer>

<?php
$translator ??= new \App\Utils\Translator();
$translate ??= [$translator, 'text']; if (isset($feedback_script_url)): ?>
<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>" src="<?= htmlspecialchars($feedback_script_url) ?>" defer></script>
<?php endif; ?>
<?php if (isset($search_script_url)): ?>
<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>" src="<?= htmlspecialchars($search_script_url) ?>" defer></script>
<?php endif; ?>
<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>" src="<?= htmlspecialchars($base_url ?? '/') ?>js/ui.js" defer></script>
</body>
</html>
