<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/legal_contracts.php';
try { ensureLegalContractsSchema($pdo); } catch (Throwable $e) { error_log('Legal contract schema setup failed: ' . $e->getMessage()); legal_contract_schema_error_page(); }

$pageTitle = 'Єдиний реєстр договорів';
$active = 'contract_registry';
$registryCssPath = __DIR__ . '/contract-registry.css';
$registryCss = is_file($registryCssPath) ? file_get_contents($registryCssPath) : false;
$extraHead = '<link rel="stylesheet" href="contract-registry.css?v=20261206-5">';
// Keep the registry layout available if the hosting setup does not publish
// standalone CSS files alongside PHP pages.
if (is_string($registryCss) && $registryCss !== '') {
    $extraHead .= "\n<style id=\"contract-registry-inline\">\n" . $registryCss . "\n</style>";
}
$contractSearch = (string)($contractSearch ?? trim((string)($_GET['q'] ?? '')));
$contractStatus = (string)($contractStatus ?? trim((string)($_GET['status'] ?? '')));
$contractView = (string)($_GET['view'] ?? 'active');
$contractView = $contractView === 'archive' ? 'archive' : 'active';
$registryContracts = [];
$where = [$contractView === 'archive'
    ? 'lc.archived_at IS NOT NULL AND lc.party_b_signed_at IS NOT NULL'
    : "lc.archived_at IS NULL AND lc.status='active' AND lc.party_b_signed_at IS NOT NULL"];
$params = [];
if ($contractSearch !== '') {
    $where[] = '(lc.contract_no LIKE ? OR lc.title LIKE ? OR lc.party_a_name LIKE ? OR lc.party_b_name LIKE ?)';
    $needle = '%' . $contractSearch . '%';
    array_push($params, $needle, $needle, $needle, $needle);
}
if (in_array($contractStatus, ['active', 'terminated', 'expired', 'revoked'], true) && ($contractView === 'archive' || $contractStatus === 'active')) {
    $where[] = 'lc.status = ?';
    $params[] = $contractStatus;
}
$whereSql = implode(' AND ', $where);
$registryCount = 0;
$activeRegistryCount = 0;
$archiveRegistryCount = 0;
try {
    $activeRegistryCount = (int)$pdo->query("SELECT COUNT(*) FROM legal_contracts WHERE archived_at IS NULL AND status='active' AND party_b_signed_at IS NOT NULL")->fetchColumn();
    $archiveRegistryCount = (int)$pdo->query("SELECT COUNT(*) FROM legal_contracts WHERE archived_at IS NOT NULL AND party_b_signed_at IS NOT NULL")->fetchColumn();
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM legal_contracts lc WHERE $whereSql");
    $countStmt->execute($params);
    $registryCount = (int)$countStmt->fetchColumn();
    $listStmt = $pdo->prepare("SELECT lc.*,
    (SELECT e.event_no FROM legal_contract_events e WHERE e.contract_id=lc.id ORDER BY e.id DESC LIMIT 1) AS termination_no,
    (SELECT e.reason FROM legal_contract_events e WHERE e.contract_id=lc.id ORDER BY e.id DESC LIMIT 1) AS termination_reason,
    (SELECT e.resolution FROM legal_contract_events e WHERE e.contract_id=lc.id ORDER BY e.id DESC LIMIT 1) AS termination_resolution
    FROM legal_contracts lc WHERE $whereSql ORDER BY COALESCE(archived_at,terminated_at,party_b_signed_at) DESC,id DESC");
    $listStmt->execute($params);
    $registryContracts = $listStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Legal contract registry query failed: ' . $e->getMessage());
    legal_contract_schema_error_page();
}

function contractRegistryDate(?string $value): string {
    return legal_contract_date($value);
}

function contractRegistryStatus(string $status): array {
    return match ($status) {
        'active' => ['Чинний', 'active'],
        'terminated' => ['Припинений', 'terminated'],
        'expired' => ['Строк завершився', 'terminated'],
        'revoked' => ['Ліцензію відкликано', 'terminated'],
        default => ['Підписаний', 'active'],
    };
}

// Drafts and pending signatures are private; archived signed records remain public.
$visibleContracts = array_values(array_filter($registryContracts, static fn($contract) =>
    is_array($contract) && ($contractView === 'archive'
        ? !empty($contract['archived_at']) && !empty($contract['party_b_signed_at'])
        : (string)($contract['status'] ?? '') === 'active' && empty($contract['archived_at']))
));
$attorneySeal = (string)(agency_meta('attorney_association')['seal'] ?? '');

require __DIR__ . '/includes/header.php';
?>
<main class="contract-registry-page">
    <header class="cr-hero">
        <div class="cr-hero-mark" aria-hidden="true">
            <img src="<?= htmlspecialchars($attorneySeal, ENT_QUOTES, 'UTF-8') ?>" alt="">
        </div>
        <div class="cr-hero-copy">
            <span class="cr-eyebrow">ДЕРЖАВНИЙ ДОКУМЕНТООБІГ · РЕЄСТР № 01</span>
            <h1>Єдиний реєстр договорів</h1>
            <p>Підписані договори та актуальний стан кожної угоди.</p>
        </div>
        <div class="cr-total"><strong><?= number_format($registryCount, 0, ',', ' ') ?></strong><span>договорів у реєстрі</span></div>
    </header>

    <section class="cr-registry" aria-labelledby="cr-list-title">
        <nav class="cr-archive-tabs" aria-label="Розділ реєстру">
            <a class="<?= $contractView === 'active' ? 'is-active' : '' ?>" href="contract_registry.php?view=active">Чинні договори <span class="cr-tab-count"><?= number_format($activeRegistryCount,0,',',' ') ?></span></a>
            <a class="<?= $contractView === 'archive' ? 'is-active' : '' ?>" href="contract_registry.php?view=archive">Архів договорів <span class="cr-tab-count"><?= number_format($archiveRegistryCount,0,',',' ') ?></span></a>
        </nav>
        <div class="cr-toolbar">
            <div class="cr-section-title"><span class="cr-section-index">01</span><div><span class="cr-eyebrow">ПУБЛІЧНИЙ ДОСТУП</span><h2 id="cr-list-title">Записи реєстру</h2></div></div>
            <form class="cr-filters" method="get" action="contract_registry.php"><input type="hidden" name="view" value="<?= htmlspecialchars($contractView, ENT_QUOTES, 'UTF-8') ?>">
                <label class="cr-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16.5 16.5 4 4"/></svg><span class="sr-only">Пошук за номером, назвою або стороною</span><input type="search" name="q" value="<?= htmlspecialchars($contractSearch, ENT_QUOTES, 'UTF-8') ?>" placeholder="Номер, назва або сторона"></label>
                <label class="cr-filter"><span class="sr-only">Статус договору</span><select name="status"><option value="">Усі статуси</option><?php if($contractView==='active'): ?><option value="active" <?= $contractStatus === 'active' ? 'selected' : '' ?>>Чинні</option><?php else: ?><option value="active" <?= $contractStatus === 'active' ? 'selected' : '' ?>>Чинні на момент архівування</option><option value="terminated" <?= $contractStatus === 'terminated' ? 'selected' : '' ?>>Припинені</option><option value="expired" <?= $contractStatus === 'expired' ? 'selected' : '' ?>>Строк дії завершився</option><option value="revoked" <?= $contractStatus === 'revoked' ? 'selected' : '' ?>>Ліцензію адвоката відкликано</option><?php endif; ?></select></label>
                <button class="cr-filter-submit" type="submit" aria-label="Застосувати фільтри"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6.2 7.1v5.4l-3.6 1.8v-7.2L4 5Z"/></svg><span>Фільтр</span></button>
            </form>
        </div>

        <?php if (!$visibleContracts): ?>
            <div class="cr-empty"><div class="cr-empty-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3.5h7l4 4V20a1.5 1.5 0 0 1-1.5 1.5h-9A1.5 1.5 0 0 1 6 20V5a1.5 1.5 0 0 1 1-1.5Z"/><path d="M14 3.8V8h4M9 13h6M9 16h4"/></svg></div><h3><?= $contractView === 'archive' && $contractSearch === '' && $contractStatus === '' ? 'Архів поки порожній' : 'Договорів не знайдено' ?></h3><p><?= $contractSearch !== '' || $contractStatus !== '' ? 'Змініть параметри пошуку або скиньте фільтри.' : ($contractView === 'archive' ? 'Тут зберігаються підписані договори, строк дії яких завершився, які розірвано або для яких відкликано ліцензію адвоката.' : 'Підписані договори з’являться тут після внесення до реєстру.') ?></p><?php if ($contractSearch !== '' || $contractStatus !== ''): ?><a href="contract_registry.php?view=<?= rawurlencode($contractView) ?>" class="cr-reset">Скинути фільтри</a><?php endif; ?></div>
        <?php else: ?>
            <div class="cr-list" role="list">
                <?php foreach ($visibleContracts as $contract):
                    $status = (string)$contract['status'];
                    [$statusLabel, $statusClass] = contractRegistryStatus($status);
                    $signedDate = contractRegistryDate(isset($contract['party_b_signed_at']) ? (string)$contract['party_b_signed_at'] : null);
                    $copyText = implode("\n", array_filter([
                        (string)($contract['title'] ?? 'Договір'),
                        '№ ' . (string)($contract['contract_no'] ?? ''),
                        'Сторони: ' . (string)($contract['party_a_name'] ?? '—') . ' та ' . (string)($contract['party_b_name'] ?? '—'),
                        'Умови договору:',
                        (string)($contract['terms'] ?? ''),
                        'Підписано: ' . $signedDate,
                        'Статус: ' . $statusLabel,
                        !empty($contract['termination_no']) ? 'Постанова про розірвання ' . $contract['termination_no'] . "\n" . (string)$contract['termination_reason'] . "\n" . (string)$contract['termination_resolution'] : '',
                    ], static fn($line) => trim($line) !== '№'));
                    $copyData = htmlspecialchars(json_encode($copyText, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
                ?>
                    <article class="cr-contract-row" role="link" tabindex="0" data-contract-href="contract_view.php?id=<?= (int)$contract['id'] ?>" aria-label="Відкрити договір <?= htmlspecialchars((string)$contract['contract_no'], ENT_QUOTES, 'UTF-8') ?>">
                        <?php if ($attorneySeal !== ''): ?><img class="cr-contract-seal" src="<?= htmlspecialchars($attorneySeal, ENT_QUOTES, 'UTF-8') ?>" alt="" aria-hidden="true" loading="lazy"><?php endif; ?>
                        <div class="cr-contract-number"><span>НОМЕР ДОГОВОРУ</span><strong><?= htmlspecialchars((string)$contract['contract_no'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div class="cr-contract-main"><h3><?= htmlspecialchars((string)$contract['title'], ENT_QUOTES, 'UTF-8') ?></h3><div class="cr-parties"><span><?= htmlspecialchars((string)$contract['party_a_name'], ENT_QUOTES, 'UTF-8') ?></span><svg viewBox="0 0 24 24" aria-label="та"><path d="M5 12h14m-5-5 5 5-5 5"/></svg><span><?= htmlspecialchars((string)$contract['party_b_name'], ENT_QUOTES, 'UTF-8') ?></span></div></div>
                        <div class="cr-contract-meta"><span class="cr-status <?= htmlspecialchars($contractView === 'archive' ? 'archived' : $statusClass, ENT_QUOTES, 'UTF-8') ?>"><i aria-hidden="true"></i><?= htmlspecialchars($contractView === 'archive' ? 'Архівний документ' : $statusLabel, ENT_QUOTES, 'UTF-8') ?></span><time datetime="<?= htmlspecialchars((string)($contract['party_b_signed_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">Підписано <strong><?= htmlspecialchars($signedDate, ENT_QUOTES, 'UTF-8') ?></strong></time><?php if ($contractView === 'archive' && !empty($contract['archived_at'])): ?><time>До архіву <strong><?= htmlspecialchars(contractRegistryDate((string)$contract['archived_at']), ENT_QUOTES, 'UTF-8') ?></strong></time><?php if (!empty($contract['archive_reason'])): ?><small class="cr-archive-reason"><?= htmlspecialchars((string)$contract['archive_reason'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?><?php endif; ?><?php if ($status === 'terminated' && !empty($contract['terminated_at'])): ?><time>Припинено <strong><?= htmlspecialchars(contractRegistryDate((string)$contract['terminated_at']), ENT_QUOTES, 'UTF-8') ?></strong></time><?php endif; ?></div>
                        <div class="cr-actions"><button type="button" class="cr-copy" data-copy-text="<?= $copyData ?>" aria-label="Копіювати відомості про договір" title="Копіювати"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></svg></button></div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <div class="cr-live" role="status" aria-live="polite"></div>
</main>
<script>
document.querySelectorAll('.cr-copy').forEach(button => button.addEventListener('click', async () => {
    const text = JSON.parse(button.dataset.copyText || '""');
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
        } else {
            const field = document.createElement('textarea');
            field.value = text;
            field.style.position = 'fixed';
            field.style.opacity = '0';
            document.body.appendChild(field);
            field.select();
            const copied = document.execCommand('copy');
            field.remove();
            if (!copied) throw new Error('Clipboard copy failed');
        }
        const live = document.querySelector('.cr-live');
        if (window.showToast) window.showToast('Відомості про договір скопійовано.', 'success');
        else if (live) live.textContent = 'Відомості про договір скопійовано.';
    } catch (error) {
        if (window.showToast) window.showToast('Не вдалося скопіювати текст договору.', 'error');
    }
}));
document.querySelectorAll('.cr-contract-row[data-contract-href]').forEach(card => {
    const open = () => { window.location.href = card.dataset.contractHref; };
    card.addEventListener('click', event => { if (!event.target.closest('a,button')) open(); });
    card.addEventListener('keydown', event => { if ((event.key === 'Enter' || event.key === ' ') && !event.target.closest('a,button')) { event.preventDefault(); open(); } });
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
