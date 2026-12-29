<?php
declare(strict_types=1);
$footerText = setting('footer_text', 'Official Assignment Management and Grading System — Federal Polytechnic of Oil and Gas, Bonny.');
?>
        </main>

        <footer class="no-print border-t border-slate-200 dark:border-[#34445D] bg-white dark:bg-[#101D35] px-4 sm:px-6 lg:px-8 py-4">
            <div class="max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-[#52627A] dark:text-[#B8C7DC]">
                <span><?= e($footerText) ?></span>
                <span>Server time (<?= e(setting('display_timezone', 'Africa/Lagos')) ?>): <strong class="text-[#101D35] dark:text-white"><?= e(format_dt(utc_now(), 'd M Y, H:i T')) ?></strong></span>
            </div>
        </footer>
    </div>
</div>

<!-- Shared confirmation dialog (replaces browser alert/confirm pop-ups) -->
<dialog id="amgs-confirm-dialog" class="no-print fixed inset-0 m-auto w-[calc(100%-2rem)] max-w-md rounded-xl border border-slate-200 dark:border-[#34445D] bg-white dark:bg-[#101D35] text-[#101D35] dark:text-white shadow-elevated p-0" aria-labelledby="amgs-confirm-title" aria-describedby="amgs-confirm-message">
    <div class="p-6">
        <div class="flex items-start gap-3">
            <div class="shrink-0 w-10 h-10 rounded-full bg-amber-100 dark:bg-amber-900/40 text-[#D97706] flex items-center justify-center" aria-hidden="true">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
            </div>
            <div class="min-w-0">
                <h2 id="amgs-confirm-title" class="font-bold text-base">Please confirm</h2>
                <p id="amgs-confirm-message" class="text-sm mt-1 text-[#52627A] dark:text-[#B8C7DC]"></p>
            </div>
        </div>
        <div class="mt-6 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <button type="button" id="amgs-confirm-cancel" class="btn-secondary btn-sm" autofocus>Cancel</button>
            <button type="button" id="amgs-confirm-ok" class="btn-danger btn-sm">Confirm</button>
        </div>
    </div>
</dialog>

<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<?php if (!empty($extraScripts) && is_array($extraScripts)): ?>
    <?php foreach ($extraScripts as $script): ?>
        <script src="<?= e(url($script)) ?>"></script>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
