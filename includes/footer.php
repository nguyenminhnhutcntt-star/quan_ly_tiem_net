<?php
/**
 * Footer giao diện chính (Bootstrap 5 JS bundle + Chart.js tùy chọn + helpers JS).
 */

$includeChartJs = $includeChartJs ?? false;
$extraScripts = $extraScripts ?? '';
?>
        </main>

        <footer class="px-3 py-2 border-top bg-white text-muted small d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>&copy; <?= date('Y') ?> <?= e(getSetting('ten_quan', APP_NAME)) ?></span>
            <span>Múi giờ hệ thống: Asia/Ho_Chi_Minh</span>
        </footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($includeChartJs): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<?php endif; ?>
<script>
    window.APP_BASE_URL = <?= json_encode(rtrim((string) BASE_URL, '/'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.getCsrfToken = function () {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    };
    (function () {
        const hasStaffLayout = document.querySelector('[data-pending-orders-badge]');
        if (!hasStaffLayout) return;
        const orderApiUrl = <?= json_encode(url('api/kiem_tra_order.php'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

        async function refreshPendingOrderBadge() {
            try {
                const res = await fetch(orderApiUrl, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const json = await res.json();
                if (!json.ok || !json.data) return;
                const count = parseInt(json.data.so_don_cho || '0', 10);
                document.querySelectorAll('[data-pending-orders-badge]').forEach(function (el) {
                    el.textContent = count;
                    el.classList.toggle('d-none', count <= 0);
                });
                const hdr = document.getElementById('headerPendingOrdersBadge');
                if (hdr) {
                    hdr.classList.toggle('d-none', count <= 0);
                }
                if (typeof window.onPendingOrdersUpdated === 'function') {
                    window.onPendingOrdersUpdated(json.data);
                }
            } catch (e) {
                // Bỏ qua lỗi mạng tạm thời
            }
        }

        refreshPendingOrderBadge();
        setInterval(refreshPendingOrderBadge, 5000);
    })();
</script>
<?= $extraScripts ?>
</body>
</html>
