<?php
/**
 * includes/footer.php — спільний підвал + глобальні UI компоненти.
 */
$isGovFooter = isGovernor();
$canViewCasesFooter = isLoggedIn() && (can('can_view_cases') || can('can_judge_cases') || can('can_create_cases') || $isGovFooter);
$canJudgeCasesFooter = isLoggedIn() && (can('can_judge_cases') || $isGovFooter);
$canWarrantsFooter   = isLoggedIn() && ($isGovFooter || canPostDecree($pdo, 'prosecutor') || canPostDecree($pdo, 'fib') || canPostDecree($pdo, 'lspd') || canPostDecree($pdo, 'lscsd') || can('can_judge_cases'));
$canAdminFooter      = isLoggedIn() && ($isGovFooter || can('can_manage_users') || can('can_manage_roles') || can('can_manage_settings'));
?>

<style>
    /* ================= ФУТЕР ================= */
    .site-footer {
        position: relative;
        padding: 0;
        font-size: 0.9rem;
        background: var(--bg-panel);
        border-top: 1px solid var(--border-light);
        margin-top: auto;
        z-index: 10;
    }
    .site-footer::before {
        content: '';
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 3px;
        background: linear-gradient(90deg, var(--navy) 50%, var(--flag-blue) 50%);
    }
    .footer-main {
        max-width: 1160px;
        margin: 0 auto;
        padding: 2.5rem 1.5rem 2rem;
        display: grid;
        grid-template-columns: 1.5fr 1fr 1fr 1fr;
        gap: 2rem;
    }
    .footer-brand .logo {
        margin-bottom: 1rem;
        display: inline-flex;
        align-items: center;
        gap: 0.6rem;
        font-family: var(--font-heading);
        font-size: 1.1rem;
        font-weight: 800;
        letter-spacing: 0.1em;
        color: var(--text-main);
        text-decoration: none;
    }
    .footer-brand .logo svg {
        color: var(--accent-primary);
        width: 24px;
        height: 24px;
    }
    .footer-brand p {
        max-width: 35ch;
        font-size: 0.85rem;
        line-height: 1.6;
        color: var(--text-muted);
    }
    .footer-col h4 {
        margin-bottom: 1rem;
        font-family: var(--font-main);
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.1em;
        text-transform: uppercase;
        color: var(--text-muted);
    }
    .footer-col ul {
        list-style: none;
        display: flex;
        flex-direction: column;
        gap: 0.7rem;
        padding: 0;
        margin: 0;
    }
    .footer-col a {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        color: var(--text-secondary);
        font-weight: 500;
        font-size: 0.85rem;
        text-decoration: none;
        transition: color 0.2s;
    }
    .footer-col a:hover {
        color: var(--accent-primary);
        text-decoration: none;
    }
    .footer-col a svg {
        opacity: 0.6;
        width: 14px;
        height: 14px;
        flex-shrink: 0;
    }
    .footer-bottom {
        border-top: 1px solid var(--border-light);
    }
    .footer-bottom-inner {
        max-width: 1160px;
        margin: 0 auto;
        padding: 1rem 1.5rem;
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
        font-size: 0.8rem;
        color: var(--text-muted);
    }
    .footer-bottom-inner span {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }

    /* ================= ГЛОБАЛЬНИЙ ТОСТ ================= */
    .ui-toast {
        position: fixed;
        bottom: 30px;
        right: 30px;
        z-index: 9999;
        background: var(--bg-card);
        border: 1px solid var(--border-light);
        padding: 16px 20px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        gap: 12px;
        box-shadow: var(--shadow-lg);
        transform: translateY(20px);
        opacity: 0;
        visibility: hidden;
        transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
        font-family: var(--font-main);
        max-width: 90vw;
    }
    .ui-toast.show {
        transform: translateY(0);
        opacity: 1;
        visibility: visible;
    }
    .ui-toast svg {
        width: 20px;
        height: 20px;
        flex-shrink: 0;
        stroke: var(--text-main);
    }
    .ui-toast.success svg { stroke: var(--success-primary); }
    .ui-toast.error svg { stroke: var(--danger-primary); }
    .ui-toast.info svg { stroke: var(--accent-primary); }
    .ui-toast span {
        color: var(--text-main);
        font-size: 14px;
        font-weight: 500;
    }

    /* ================= ГЛОБАЛЬНА МОДАЛКА ================= */
    .ui-modal-overlay {
        position: fixed;
        inset: 0;
        background: var(--bg-overlay);
        backdrop-filter: blur(4px);
        z-index: 99998;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }
    .ui-modal-overlay.active {
        display: flex;
    }
    .ui-modal {
        background: var(--bg-card);
        border: 1px solid var(--border-light);
        border-radius: 16px;
        width: 100%;
        max-width: 480px;
        padding: 32px;
        box-shadow: var(--shadow-lg);
        animation: uiModalIn 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
    }
    @keyframes uiModalIn {
        from { opacity: 0; transform: scale(0.95) translateY(10px); }
        to   { opacity: 1; transform: scale(1) translateY(0); }
    }
    .ui-modal h2 {
        font-size: 20px;
        margin: 0 0 10px;
        color: var(--text-main);
        font-family: var(--font-heading);
    }
    .ui-modal p {
        font-size: 14px;
        color: var(--text-secondary);
        margin-bottom: 0;
    }

    /* ================= АДАПТИВНІСТЬ ================= */
    @media (max-width: 992px) {
        .footer-main { grid-template-columns: 1fr 1fr; }
        .footer-brand { grid-column: 1 / -1; }
    }
    @media (max-width: 576px) {
        .footer-main { grid-template-columns: 1fr; }
        .footer-bottom-inner { flex-direction: column; text-align: center; }
        .ui-toast { right: 1rem; left: 1rem; bottom: 1rem; }
        .ui-modal { padding: 1.5rem; }
    }
</style>

<footer class="site-footer">
    <div class="footer-main">
        <!-- БРЕНД -->
        <div class="footer-brand">
            <a href="index.php" class="logo">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="3" y1="22" x2="21" y2="22"/>
                    <line x1="6" y1="18" x2="6" y2="11"/>
                    <line x1="10" y1="18" x2="10" y2="11"/>
                    <line x1="14" y1="18" x2="14" y2="11"/>
                    <line x1="18" y1="18" x2="18" y2="11"/>
                    <polygon points="12 2 3 7 21 7"/>
                </svg>
                GOVERNMENT
            </a>
            <p>Офіційний портал уряду штату San-Andreas.</p>
        </div>

        <!-- РОЗДІЛИ -->
        <div class="footer-col">
            <h4>Розділи</h4>
            <ul>
                <li><a href="index.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9 21v-6h6v6"/></svg> Новини</a></li>
                <li><a href="laws.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/></svg> Закони</a></li>
                <li><a href="decrees.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3h10a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8"/><path d="M8 21H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h2"/><path d="M12 7h6M12 11h6M12 15h6"/></svg> Постанови</a></li>
                <li><a href="officials.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg> Офіційні особи</a></li>
            </ul>
        </div>

        <!-- ГРОМАДЯНАМ -->
        <div class="footer-col">
            <h4>Громадянам</h4>
            <ul>
                <?php if (isLoggedIn()): ?>
                    <li><a href="profile.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><circle cx="12" cy="10" r="2"/><path d="M8.5 15a4 4 0 0 1 7 0"/></svg> Мій профіль</a></li>
                    <li><a href="notifications.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg> Сповіщення</a></li>
                    <li><a href="petitions.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg> Звернення</a></li>
                    <li><a href="logout.php" style="color:var(--danger-primary);"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg> Вийти</a></li>
                <?php else: ?>
                    <li><a href="auth.php?mode=login"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/></svg> Вхід</a></li>
                    <li><a href="auth.php?mode=register"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg> Реєстрація</a></li>
                <?php endif; ?>
            </ul>
        </div>

        <!-- ДЛЯ СПІВРОБІТНИКІВ -->
        <div class="footer-col">
            <h4>Співробітникам</h4>
            <ul>
                <?php if ($canViewCasesFooter): ?>
                    <li><a href="cases.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.7 20H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3.93a2 2 0 0 1 1.66.9l.82 1.2a2 2 0 0 0 1.66.9H20a2 2 0 0 1 2 2v4"/><circle cx="18" cy="18" r="3"/><path d="m22 22-1.9-1.9"/></svg> Справи</a></li>
                <?php endif; ?>
                <?php if ($canWarrantsFooter): ?>
                    <li><a href="warrants.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg> Ордери</a></li>
                <?php endif; ?>
                <?php if ($canJudgeCasesFooter): ?>
                    <li><a href="court_cases.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="M7 21h10"/><path d="M12 3v18"/><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/></svg> Судові справи</a></li>
                <?php endif; ?>
                <li><a href="signature_flow.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 19.5v.5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-4.5"/><path d="M18 2l4 4-9.5 9.5H8v-4.5z"/></svg> Підписи</a></li>
                <?php if ($canAdminFooter): ?>
                    <li><a href="admin.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg> Адмін</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>

    <div class="footer-bottom">
        <div class="footer-bottom-inner">
            <span>&copy; <?= date('Y') ?> Government State of San-Andreas.</span>
            <span>
                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/></svg>
                Усі права захищено
            </span>
        </div>
    </div>
</footer>

<!-- МОДАЛЬНЕ ВІКНО З ПРАВИЛАМИ -->
<div id="footerRulesModal" class="ui-modal-overlay" onclick="if(event.target === this) this.classList.remove('active')">
    <div class="ui-modal" style="max-width: 600px; border-top: 4px solid var(--accent-primary);">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem; padding-bottom:0.8rem; border-bottom:1px solid var(--border-light);">
            <h2 style="display:flex; align-items:center; gap:0.5rem; margin:0;">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>
                    <path d="m9 12 2 2 4-4"/>
                </svg>
                Правила та Умови
            </h2>
            <button class="ui-modal-close" onclick="document.getElementById('footerRulesModal').classList.remove('active')" style="background:transparent; border:none; color:var(--text-muted); cursor:pointer; padding:0.3rem;">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div style="font-size: 0.9rem; color: var(--text-secondary); line-height: 1.7; max-height: 60vh; overflow-y: auto; padding-right: 0.5rem;">
            <p>Ласкаво просимо до офіційного порталу <strong>Government State of San-Andreas</strong>. Використовуючи цей сайт, ви погоджуєтесь з наступними правилами:</p>

            <h4 style="color:var(--text-main); margin-top:1rem; margin-bottom:0.4rem; font-size:1rem;">1. Загальні положення</h4>
            <ul style="padding-left:1.2rem; margin-bottom:1rem;">
                <li>Поважайте інших громадян, представників влади та адміністрацію порталу.</li>
                <li>Забороняється нецензурна лексика, образи, погрози та розпалювання конфліктів.</li>
            </ul>

            <h4 style="color:var(--text-main); margin-top:1rem; margin-bottom:0.4rem; font-size:1rem;">2. Безпека</h4>
            <ul style="padding-left:1.2rem; margin-bottom:1rem;">
                <li>Система збирає IP-адресу для запобігання фейкових акаунтів.</li>
                <li>Пароль зберігається у захешованому вигляді. Адміністрація не має доступу до паролів.</li>
                <li>Забороняється передавати свій акаунт третім особам.</li>
            </ul>

            <h4 style="color:var(--text-main); margin-top:1rem; margin-bottom:0.4rem; font-size:1rem;">3. Відповідальність</h4>
            <ul style="padding-left:1.2rem; margin-bottom:1rem;">
                <li>Адміністрація може блокувати акаунти за порушення правил.</li>
                <li>Спроба обходу блокування призведе до блокування IP-адреси.</li>
            </ul>
        </div>
        <div style="display:flex; justify-content:flex-end; gap:0.6rem; margin-top:1.5rem;">
            <button type="button" class="btn-cancel" onclick="document.getElementById('footerRulesModal').classList.remove('active')">Закрити</button>
        </div>
    </div>
</div>

<!-- ГЛОБАЛЬНИЙ ТОСТ -->
<div id="globalToast" class="ui-toast">
    <svg id="toastIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6 9 17l-5-5"/></svg>
    <span id="toastMsg">Повідомлення</span>
</div>

<!-- ГЛОБАЛЬНА МОДАЛКА ПІДТВЕРДЖЕННЯ -->
<div id="globalConfirmModal" class="ui-modal-overlay">
    <div class="ui-modal" style="max-width:400px; text-align:center;">
        <div id="gcIconWrap" style="width:48px; height:48px; border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 16px;"></div>
        <h2 id="gcTitle" style="margin-bottom:8px;">Підтвердження</h2>
        <p id="gcMessage" style="color:var(--text-muted); font-size:14px; margin-bottom:24px; line-height:1.5;">Ви впевнені?</p>

        <div style="display:flex; gap:12px;">
            <button type="button" id="gcCancel" class="btn-cancel" style="flex:1; justify-content:center;">Скасувати</button>
            <button type="button" id="gcConfirm" class="btn" style="flex:1; justify-content:center;">Підтвердити</button>
        </div>
    </div>
</div>

<script>
    /* Build a real downloadable PDF from an official document element. */
    window.downloadPortalPdf = async function (material, filename, button) {
        if (typeof material === 'string') material = document.querySelector(material);
        if (!(material instanceof HTMLElement)) {
            window.showToast('Не вдалося знайти документ для PDF.', 'error');
            return;
        }

        const loadScript = function (src, ready) {
            if (ready()) return Promise.resolve();
            return new Promise(function (resolve, reject) {
                const existing = document.querySelector('script[data-portal-lib="' + src + '"]');
                if (existing) {
                    if (existing.dataset.loaded === '1') { reject(new Error('PDF renderer did not initialize')); return; }
                    existing.addEventListener('load', resolve, { once: true });
                    existing.addEventListener('error', reject, { once: true });
                    return;
                }
                const script = document.createElement('script');
                script.src = src;
                script.async = true;
                script.dataset.portalLib = src;
                script.onload = function () { script.dataset.loaded = '1'; resolve(); };
                script.onerror = function () { script.remove(); reject(new Error('PDF renderer could not be loaded')); };
                document.head.appendChild(script);
            });
        };

        const originalContent = button ? button.innerHTML : '';
        if (button) { button.disabled = true; button.textContent = 'Готую PDF…'; }
        window.showToast('Готую PDF-файл…', 'info', 2500);

        try {
            await loadScript('https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js', function () { return typeof window.html2canvas === 'function'; });

            const rect = material.getBoundingClientRect();
            const area = Math.max(1, rect.width * Math.max(rect.height, material.scrollHeight));
            const scale = Math.max(1, Math.min(3, Math.sqrt(18000000 / area)));
            const canvas = await window.html2canvas(material, {
                scale: scale,
                useCORS: true,
                backgroundColor: '#ffffff',
                logging: false,
                scrollX: 0,
                scrollY: 0,
                ignoreElements: function (element) {
                    return element.matches('button, .btn-copy-floating, .btn-copy-decree, .wv-float-actions, .ia-print, .law-print');
                }
            });

            const pageWidth = 595.28;
            const pageHeight = 841.89;
            const pageCanvasHeight = Math.max(1, Math.floor(canvas.width * pageHeight / pageWidth));
            const pageCount = Math.ceil(canvas.height / pageCanvasHeight);
            const objectCount = 2 + pageCount * 3;
            const encoder = new TextEncoder();
            const parts = [];
            const offsets = new Array(objectCount + 1).fill(0);
            let byteOffset = 0;
            const addText = function (text) {
                const bytes = encoder.encode(text);
                parts.push(bytes);
                byteOffset += bytes.length;
            };
            const addBytes = function (bytes) {
                parts.push(bytes);
                byteOffset += bytes.length;
            };
            const beginObject = function (objectId) {
                offsets[objectId] = byteOffset;
                addText(objectId + ' 0 obj\n');
            };

            addText('%PDF-1.4\n%GovernmentPortal\n');
            beginObject(1);
            addText('<< /Type /Catalog /Pages 2 0 R >>\nendobj\n');
            beginObject(2);
            const pageRefs = Array.from({ length: pageCount }, function (_, index) { return (3 + index * 3) + ' 0 R'; }).join(' ');
            addText('<< /Type /Pages /Kids [' + pageRefs + '] /Count ' + pageCount + ' >>\nendobj\n');

            for (let pageNumber = 0, top = 0; top < canvas.height; pageNumber++, top += pageCanvasHeight) {
                const sliceHeight = Math.min(pageCanvasHeight, canvas.height - top);
                const pageCanvas = document.createElement('canvas');
                pageCanvas.width = canvas.width;
                pageCanvas.height = sliceHeight;
                pageCanvas.getContext('2d').drawImage(canvas, 0, top, canvas.width, sliceHeight, 0, 0, canvas.width, sliceHeight);
                const pageObject = 3 + pageNumber * 3;
                const contentObject = pageObject + 1;
                const imageObject = pageObject + 2;
                const imageHeight = pageWidth * sliceHeight / canvas.width;
                const contentStream = 'q\n' + pageWidth + ' 0 0 ' + imageHeight.toFixed(3) + ' 0 ' + (pageHeight - imageHeight).toFixed(3) + ' cm\n/Im0 Do\nQ';
                const contentBytes = encoder.encode(contentStream);
                const jpegData = pageCanvas.toDataURL('image/jpeg', 0.94).split(',')[1];
                const jpegBinary = atob(jpegData);
                const jpegBytes = new Uint8Array(jpegBinary.length);
                for (let i = 0; i < jpegBinary.length; i++) jpegBytes[i] = jpegBinary.charCodeAt(i);

                beginObject(pageObject);
                addText('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + pageWidth + ' ' + pageHeight + '] /Resources << /ProcSet [/PDF /ImageC] /XObject << /Im0 ' + imageObject + ' 0 R >> >> /Contents ' + contentObject + ' 0 R >>\nendobj\n');
                beginObject(contentObject);
                addText('<< /Length ' + contentBytes.length + ' >>\nstream\n');
                addBytes(contentBytes);
                addText('\nendstream\nendobj\n');
                beginObject(imageObject);
                addText('<< /Type /XObject /Subtype /Image /Width ' + canvas.width + ' /Height ' + sliceHeight + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + jpegBytes.length + ' >>\nstream\n');
                addBytes(jpegBytes);
                addText('\nendstream\nendobj\n');
                pageCanvas.width = 1;
                pageCanvas.height = 1;
            }

            const xrefOffset = byteOffset;
            addText('xref\n0 ' + (objectCount + 1) + '\n0000000000 65535 f \n');
            for (let objectId = 1; objectId <= objectCount; objectId++) {
                addText(String(offsets[objectId]).padStart(10, '0') + ' 00000 n \n');
            }
            addText('trailer\n<< /Size ' + (objectCount + 1) + ' /Root 1 0 R >>\nstartxref\n' + xrefOffset + '\n%%EOF');

            const safeFilename = String(filename || 'government-document.pdf').replace(/[\\/:*?"<>|]+/g, '-');
            const pdfBlob = new Blob(parts, { type: 'application/pdf' });
            const pdfUrl = URL.createObjectURL(pdfBlob);
            const downloadLink = document.createElement('a');
            downloadLink.href = pdfUrl;
            downloadLink.download = safeFilename.toLowerCase().endsWith('.pdf') ? safeFilename : safeFilename + '.pdf';
            document.body.appendChild(downloadLink);
            downloadLink.click();
            downloadLink.remove();
            window.setTimeout(function () { URL.revokeObjectURL(pdfUrl); }, 30000);
            canvas.width = 1;
            canvas.height = 1;
            window.showToast('PDF-файл завантажено.', 'success');
        } catch (error) {
            console.error('PDF export failed:', error);
            window.showToast('Не вдалося створити PDF. Спробуйте ще раз.', 'error', 4500);
        } finally {
            if (button) { button.disabled = false; button.innerHTML = originalContent; }
        }
    };

    /* Print only the selected official material; keep the portal UI out of Save as PDF. */
    window.printPortalMaterial = function (material) {
        if (typeof material === 'string') material = document.querySelector(material);
        if (!(material instanceof HTMLElement) || !material.parentNode || document.body.classList.contains('portal-printing')) return;

        const source = material.parentNode;
        const marker = document.createComment('print-material-placeholder');
        source.insertBefore(marker, material);
        material.classList.add('portal-print-material');
        document.body.classList.add('portal-printing');
        document.body.appendChild(material);

        let restored = false;
        const restore = function () {
            if (restored) return;
            restored = true;
            if (marker.parentNode) {
                marker.parentNode.insertBefore(material, marker);
                marker.remove();
            }
            material.classList.remove('portal-print-material');
            document.body.classList.remove('portal-printing');
            window.removeEventListener('afterprint', restore);
            window.clearTimeout(restoreTimer);
        };
        window.addEventListener('afterprint', restore, { once: true });
        const restoreTimer = window.setTimeout(restore, 300000);
        window.requestAnimationFrame(function () { window.print(); });
    };
    /* ================= ТОСТИ ================= */
    let toastTimeout;
    window.showToast = function(msg, type = 'success', duration = 3000) {
        const toast = document.getElementById('globalToast');
        const icon = document.getElementById('toastIcon');
        const msgEl = document.getElementById('toastMsg');

        if (!toast || !icon || !msgEl) return;

        msgEl.textContent = msg;
        toast.className = 'ui-toast ' + type;

        if (type === 'success') {
            icon.innerHTML = '<path d="M20 6 9 17l-5-5"/>';
        } else if (type === 'info') {
            icon.innerHTML = '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>';
        } else {
            icon.innerHTML = '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6M9 9l6 6"/>';
        }

        void toast.offsetWidth;
        toast.classList.add('show');

        clearTimeout(toastTimeout);
        toastTimeout = setTimeout(() => {
            toast.classList.remove('show');
        }, duration);
    };

    /* ================= CONFIRM ================= */
    window.alert = function(message) {
        const text = String(message || "");
        const isError = /error|failed|помил|не вдалося|не знайдено/i.test(text);
        window.showToast(text, isError ? "error" : "success", 4500);
    };

    document.addEventListener("DOMContentLoaded", function () {
        document.querySelectorAll('.flash-message, .alert-success, .alert-danger, .alert-error, .alert, .notice, [role="alert"], [data-site-toast]').forEach(function (item) {
            const message = (item.dataset.siteToast || item.textContent || "").trim();
            if (message) window.showToast(message, /error|помил|не вдалося/i.test(message) ? "error" : "success", 4500);
            item.remove();
        });
    });

    window.showConfirm = function(title, message, confirmText = 'Підтвердити', cancelText = 'Скасувати', isDanger = false) {
        return new Promise((resolve) => {
            const modal = document.getElementById('globalConfirmModal');
            const iconWrap = document.getElementById('gcIconWrap');
            const titleEl = document.getElementById('gcTitle');
            const msgEl = document.getElementById('gcMessage');
            const btnCancel = document.getElementById('gcCancel');
            const btnConfirm = document.getElementById('gcConfirm');

            if (!modal || !btnCancel || !btnConfirm) { resolve(false); return; }

            titleEl.textContent = title;
            msgEl.textContent = message;
            btnCancel.textContent = cancelText;
            btnConfirm.textContent = confirmText;

            if (isDanger) {
                iconWrap.style.background = 'var(--danger-soft)';
                iconWrap.style.color = 'var(--danger-primary)';
                iconWrap.innerHTML = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
                btnConfirm.style.background = 'var(--danger-primary)';
                btnConfirm.style.color = '#fff';
            } else {
                iconWrap.style.background = 'var(--accent-soft-2)';
                iconWrap.style.color = 'var(--accent-primary)';
                iconWrap.innerHTML = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>';
                btnConfirm.style.background = 'var(--accent-primary)';
                btnConfirm.style.color = '#fff';
            }

            modal.classList.add('active');

            const cleanup = () => {
                modal.classList.remove('active');
                btnCancel.onclick = null;
                btnConfirm.onclick = null;
            };

            btnCancel.onclick = () => { cleanup(); resolve(false); };
            btnConfirm.onclick = () => { cleanup(); resolve(true); };
            modal.onclick = (e) => { if (e.target === modal) { cleanup(); resolve(false); } };
        });
    };

    // Route native-looking confirmations through the portal's accessible dialog.
    document.addEventListener('submit', function (event) {
        const form = event.target;
        const message = form && form.dataset ? form.dataset.confirm : '';
        if (!message || form.dataset.confirmed === '1') return;
        event.preventDefault();
        window.showConfirm('Підтвердження дії', message, 'Продовжити', 'Скасувати', true).then(function (ok) {
            if (!ok) return;
            form.dataset.confirmed = '1';
            form.requestSubmit ? form.requestSubmit() : form.submit();
        });
    });
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-confirm-click]');
        if (!button || button.dataset.confirmed === '1') return;
        event.preventDefault();
        window.showConfirm('Підтвердження дії', button.dataset.confirmClick, 'Продовжити', 'Скасувати', true).then(function (ok) {
            if (!ok) return;
            button.dataset.confirmed = '1';
            if (button.form) button.form.requestSubmit ? button.form.requestSubmit(button) : button.form.submit();
            else if (button.dataset.confirmAction) window.location.href = button.dataset.confirmAction;
        });
    });
</script>
<link rel="stylesheet" href="assets/mobile.css?v=1">
</body>
</html>

