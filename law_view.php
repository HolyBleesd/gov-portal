<?php
require 'db.php';

if (!isset($_GET['id'])) { header("Location: laws.php"); exit; }
$id = (int)$_GET['id'];

$stmt = $pdo->prepare("SELECT * FROM law_posts WHERE id = ?");
$stmt->execute([$id]);
$post = $stmt->fetch();
if (!$post) { die("Закон не знайдено."); }

try {
    $pdo->prepare("UPDATE law_posts SET views = views + 1 WHERE id = ?")->execute([$id]);
} catch (Exception $e) {}

$file_path = $post['file_path'] ?? '';
$file_ext  = $file_path ? strtolower(pathinfo($file_path, PATHINFO_EXTENSION)) : '';
$title     = $post['title'] ?? 'Без назви';
$content   = $post['content'] ?? 'Текст відсутній';
$content   = security_sanitize_rich_html((string)$content);
$file_path = security_is_upload_reference((string)$file_path, ['pdf','doc','docx','jpg','jpeg','png']) ? $file_path : '';
$created   = $post['created_at'] ?? date('Y-m-d H:i:s');
$views     = (int)($post['views'] ?? 0);

$pageTitle = $title;
$active    = 'laws';
require 'includes/header.php';
?>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;1,600&family=Lora:ital,wght@0,400;0,500;1,400&family=Inter:wght@400;500;600&display=swap');

    /* --- ЗАГАЛЬНИЙ МАКЕТ --- */
    .wide-layout { display:flex; gap:1.5rem; max-width:1600px; margin:2rem auto; padding:0 2rem; align-items:flex-start; }
    .sidebar-toc { width:280px; flex-shrink:0; position:sticky; top:100px; display:flex; flex-direction:column; gap:1rem; order:2; }
    .search-card, .toc-card { background:var(--bg-card); border:1px solid var(--border-light); border-radius:var(--r-md); padding:1rem; box-shadow:var(--shadow-sm); }
    .search-card h3, .toc-card h3 { font-family:'Inter',sans-serif; font-size:.7rem; text-transform:uppercase; letter-spacing:1px; color:var(--text-muted); margin-bottom:.8rem; }
    .toc-card h3 { border-bottom:1px solid var(--border-light); padding-bottom:.5rem; }
    .search-wrap { position:relative; display:flex; flex-direction:column; gap:.5rem; }
    .search-wrap input { padding:.5rem .6rem; font-size:.85rem; border-radius:var(--r-sm); }
    .search-wrap button { padding:.5rem; font-size:.85rem; }
    .search-nav-btns { display:none; gap:.3rem; margin-top:.5rem; justify-content:center; }
    .search-nav-btns button { width:28px; height:28px; padding:0; display:flex; align-items:center; justify-content:center; border-radius:var(--r-sm); border:1px solid var(--border-light); background:var(--bg-surface); cursor:pointer; }
    .toc-list { display:flex; flex-direction:column; gap:.2rem; max-height:50vh; overflow-y:auto; }
    .toc-item { display:block; padding:.4rem .6rem; font-size:.8rem; font-family:'Inter',sans-serif; color:var(--text-secondary); text-decoration:none; border-radius:var(--r-sm); border-left:2px solid transparent; transition:all .2s; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .toc-item:hover, .toc-item.active { background:var(--bg-surface); color:var(--text-main); border-left-color:var(--accent-light); text-decoration:none; }

    /* --- ДОКУМЕНТ --- */
    .document-paper {
        flex:1; order:1; background:#FFFFFF; border:1px solid #E2E2DC; border-radius:2px;
        box-shadow:0 15px 40px rgba(0,0,0,0.08), 0 0 0 1px rgba(0,0,0,0.02);
        position:relative; padding:5rem 7rem; color: #1a1a1a; /* ЖОРСТКО ТЕМНИЙ ТЕКСТ */
    }
    .document-paper::before {
        content:''; position:absolute; inset:0;
        background-image:url('data:image/svg+xml;utf8,<svg width="100" height="100" xmlns="http://www.w3.org/2000/svg"><filter id="n"><feTurbulence type="fractalNoise" baseFrequency="0.8" numOctaves="4" stitchTiles="stitch"/></filter><rect width="100%" height="100%" filter="url(%23n)" opacity="0.03"/></svg>');
        pointer-events:none; z-index:0;
    }
    .doc-header { position:relative; z-index:1; display:flex; flex-direction:column; align-items:center; text-align:center; border-bottom:3px double #1F4690; padding-bottom:2rem; margin-bottom:3rem; }
    .doc-header svg.emblem { width:70px; height:70px; color:#1F4690; margin-bottom:1.5rem; }
    .doc-header h1 { margin:0 auto 1.5rem auto; font-family:'Playfair Display',serif; font-size:3rem; font-weight:700; color:#0F1E3D; line-height:1.2; width:100%; text-align:center; display:block; }
    .doc-meta { font-family:'Inter',sans-serif; font-size:.9rem; color:#5A667E; display:flex; justify-content:center; align-items:center; gap:1.5rem; flex-wrap:wrap; }
    .doc-meta-item { display:flex; align-items:center; gap:.4rem; }
    .doc-meta-item .svg-icon { width:1.1rem; height:1.1rem; color:#1F4690; }
    .doc-meta-divider { width:4px; height:4px; border-radius:50%; background:#C8D1DE; }

    /* --- КОНТЕНТ ДОКУМЕНТА (ВИПРАВЛЕНО) --- */
    .doc-content { 
        position:relative; 
        z-index:1; 
        font-family:'Lora','Times New Roman',serif; 
        font-size:1.15rem; 
        line-height:1.8; 
        text-align:justify; 
        color: #2c2c2c !important; /* Примусово темний колір для тексту */
        max-width:1000px; 
        margin:0 auto; 
        user-select:text; 
    }
    
    /* Стилі для тегів всередині документа */
    .doc-content p { 
        margin-bottom:1.2rem; 
        text-indent:2em; 
        color: #2c2c2c !important;
    }
    .doc-content p:first-of-type { 
        text-indent:0; 
    }
    
    .doc-content h2 { 
        font-family:'Playfair Display',serif; 
        font-size:1.6rem; 
        font-weight:600; 
        color:#1F4690 !important; 
        margin:2.5rem 0 1.2rem; 
        border-bottom:1px solid #DCE2EA; 
        padding-bottom:.5rem; 
        text-indent:0; 
        text-align: left;
    }
    
    .doc-content h3 { 
        font-family:'Playfair Display',serif; 
        font-size:1.3rem; 
        font-weight:600; 
        color:#1F4690 !important; 
        margin:2rem 0 1rem; 
        text-indent:0; 
        text-align: left;
    }
    
    .doc-content strong { 
        color: #0F1E3D !important; 
        font-weight: 600; 
    }

    .doc-content ul, .doc-content ol { 
        margin:0 0 1.2rem 1.5rem; 
        color: #2c2c2c !important;
    }
    .doc-content li {
        margin-bottom: 0.5rem;
        color: #2c2c2c !important;
    }

    mark.search-highlight { background-color:#FBBF24; color:#000; padding:0 2px; border-radius:2px; }
    mark.search-highlight.current { background-color:#ef4444; color:#fff; }

    .file-download { display:flex; align-items:center; gap:1rem; padding:1.2rem; background:#F8F9FA; border:1px solid #DCE2EA; border-radius:8px; text-decoration:none; color:inherit; margin:4rem auto 0 auto; position:relative; z-index:1; transition:all .2s; max-width:1000px; }
    .file-download:hover { border-color:#1F4690; background:#F0F4F8; text-decoration:none; }

    .doc-footer { position:relative; z-index:1; margin:6rem auto 0 auto; border-top:1px solid #C8D1DE; padding-top:2rem; display:flex; justify-content:space-between; align-items:flex-end; max-width:1000px; }
    .signature { font-family:'Brush Script MT',cursive; font-size:3rem; color:#1F4690; transform:rotate(-5deg); }
    .stamp { width:130px; height:130px; color:#1F4690; opacity:.85; transform:rotate(-10deg); }

    /* --- ПОПАП "ПОЯСНИТИ" --- */
    .explain-popup { 
        position:absolute; z-index:1000; background:#0F1E3D; color:#fff; 
        padding:.6rem 1.2rem; border-radius:8px; box-shadow:0 4px 15px rgba(0,0,0,.3); 
        font-family:'Inter',sans-serif; font-size:.9rem; font-weight:600; cursor:pointer; 
        display:none; transform:translateX(-50%); white-space:nowrap; 
        transition: background 0.2s;
    }
    .explain-popup::before { content:''; position:absolute; bottom:-5px; left:50%; transform:translateX(-50%); border-width:5px 5px 0; border-style:solid; border-color:#0F1E3D transparent transparent transparent; }
    .explain-popup:hover { background:#1F4690; }

    /* --- МОДАЛЬНЕ ВІКНО ТЛУМАЧЕННЯ --- */
    .explain-modal { 
        position: fixed; inset: 0; z-index: 2000; 
        display: flex; align-items: center; justify-content: center; 
        background: rgba(3, 7, 16, 0.7); backdrop-filter: blur(4px); 
        opacity: 0; visibility: hidden; transition: all 0.2s; 
    }
    .explain-modal.active { opacity: 1; visibility: visible; }
    
    .explain-content { 
        background: #ffffff; color: #1a1a1a; 
        width: 100%; max-width: 750px; max-height: 90vh; overflow-y: auto;
        padding: 3rem; border-radius: 4px; 
        border-top: 6px solid #1F4690; 
        box-shadow: 0 25px 60px rgba(0,0,0,0.4); 
        position: relative; transform: translateY(20px); 
        transition: transform 0.3s; font-family: 'Lora', 'Times New Roman', serif;
    }
    .explain-modal.active .explain-content { transform: translateY(0); }
    
    .explain-word { 
        font-family: 'Playfair Display', serif; 
        font-size: 2.4rem; font-weight: 700; 
        color: #0F1E3D; margin-bottom: 1.5rem; 
        text-transform: capitalize; 
        border-bottom: 2px solid #1F4690; 
        padding-bottom: 0.8rem; line-height: 1.2;
    }
    
    .explain-def { 
        font-size: 1.05rem; line-height: 1.8; 
        color: #36435E; margin-bottom: 1.5rem;
    }
    
    .explain-def strong { 
        color: #0F1E3D; font-family: 'Inter', sans-serif; 
        font-size: 0.85rem; text-transform: uppercase; 
        letter-spacing: 1px; display: block; 
        margin-top: 2rem; margin-bottom: 0.8rem; 
        padding-bottom: 0.3rem; border-bottom: 1px solid #E2E2DC;
    }
    
    .explain-def .step-list { list-style: none; padding: 0; margin: 0; }
    .explain-def .step-list li {
        position: relative; padding-left: 2rem; margin-bottom: 0.8rem;
        font-family: 'Inter', sans-serif; font-size: 0.95rem; line-height: 1.6; color: #2c2c2c;
    }
    .explain-def .step-list li::before {
        content: attr(data-step);
        position: absolute; left: 0; top: 0;
        width: 22px; height: 22px; background: #1F4690; color: #fff;
        border-radius: 50%; display: flex; align-items: center; justify-content: center;
        font-size: 0.75rem; font-weight: 600;
    }
    
    .explain-practice-box {
        background: #F8F9FA; border-left: 4px solid #C9962B;
        padding: 1.5rem; border-radius: 0 4px 4px 0;
        font-size: 1rem; line-height: 1.7; color: #2c2c2c; margin-top: 0.5rem;
    }
    
    .explain-close { 
        position: absolute; top: 1.5rem; right: 1.5rem; 
        background: #F2F5F9; border: none; cursor: pointer; color: #5A667E; 
        width: 36px; height: 36px; display: flex; align-items: center; justify-content: center; 
        border-radius: 50%; transition: all 0.2s; padding: 0; 
    }
    .explain-close:hover { background: #1F4690; color: #fff; }

    @media (max-width:1100px) {
        .wide-layout { flex-direction:column; padding:0 1rem; }
        .sidebar-toc { width:100%; position:static; margin-bottom:1rem; flex-direction:row; flex-wrap:wrap; order:0; }
        .toc-card, .search-card { flex:1; min-width:250px; }
        .document-paper { padding:3rem 2rem; width:100%; }
        .doc-header h1 { font-size:2rem; }
        .explain-content { padding: 2rem; }
    }
</style>

<main class="wide-layout">
    <article class="document-paper">
        <header class="doc-header">
            <svg class="emblem" viewBox="0 0 24 24"><path d="M12 2L1 7v2h22V7L12 2zm-8 9v7h2v-7H4zm4 0v7h2v-7H8zm4 0v7h2v-7h-2zm4 0v7h2v-7h-2zm4 0v7h2v-7h-2zM2 20v2h20v-2H2z"/></svg>
            <h1><?= htmlspecialchars($title) ?></h1>
            <div class="doc-meta">
                <div class="doc-meta-item">
                    <svg class="svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    <?= date('d.m.Y', strtotime($created)) ?>
                </div>
                <div class="doc-meta-divider"></div>
                <div class="doc-meta-item">
                    <svg class="svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                    Офіційний акт
                </div>
                <div class="doc-meta-divider"></div>
                <div class="doc-meta-item">
                    <svg class="svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                    <?= $views ?> переглядів
                </div>
            </div>
        </header>

        <div class="doc-content" id="lawContent">
            <?= $content ?>
        </div>

        <?php if ($file_path): ?>
            <a href="<?= htmlspecialchars($file_path) ?>" class="file-download" download>
                <svg class="svg-icon" style="width:2rem;height:2rem;color:#1F4690;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                <div>
                    <div style="font-family:'Inter',sans-serif;font-weight:600;color:#0F1E3D;">Завантажити оригінал документу</div>
                    <div style="font-family:'Inter',sans-serif;font-size:.85rem;color:#5A667E;">Формат: <?= strtoupper($file_ext) ?></div>
                </div>
            </a>
        <?php endif; ?>

        <div class="doc-footer">
            <div>
                <div class="signature">Governor</div>
                <div style="font-family:'Inter',sans-serif;font-size:.9rem;color:#5A667E;margin-top:.5rem;">Апарат Губернатора Штату Сан-Андреас</div>
            </div>
            <div class="stamp">
                <svg viewBox="0 0 120 120">
                    <defs><path id="stamp-arc" d="M 60,60 m -45,0 a 45,45 0 1,1 90,0"/></defs>
                    <circle cx="60" cy="60" r="56" fill="none" stroke="currentColor" stroke-width="2" stroke-dasharray="4 3"/>
                    <circle cx="60" cy="60" r="48" fill="none" stroke="currentColor" stroke-width="1"/>
                    <text font-size="8" font-family="Inter, sans-serif" font-weight="700" fill="currentColor" letter-spacing="2">
                        <textPath href="#stamp-arc" startOffset="50%" text-anchor="middle">GOVERNMENT · SAN-ANDREAS</textPath>
                    </text>
                    <text x="60" y="56" text-anchor="middle" font-size="10" font-family="Inter, sans-serif" font-weight="800" fill="currentColor">OFFICIAL</text>
                    <text x="60" y="70" text-anchor="middle" font-size="9" font-family="Inter, sans-serif" font-weight="600" fill="currentColor"><?= date('d.m.Y', strtotime($created)) ?></text>
                </svg>
            </div>
        </div>
    </article>

    <aside class="sidebar-toc">
        <div class="search-card">
            <h3>Пошук у документі</h3>
            <div class="search-wrap">
                <input type="text" id="searchInput" placeholder="Введіть слово..." onkeypress="if(event.key === 'Enter') findText()">
                <button type="button" class="btn-cancel" onclick="findText()">Знайти</button>
            </div>
            <div id="searchNav" class="search-nav-btns">
                <button type="button" onclick="prevMatch()"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M7.41 15.41L12 10.83l4.59 4.58L18 14l-6-6-6 6z"/></svg></button>
                <button type="button" onclick="nextMatch()"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6z"/></svg></button>
            </div>
        </div>

        <div class="toc-card" id="tocCard" style="display:none;">
            <h3>Зміст документу</h3>
            <div class="toc-list" id="tocList"></div>
        </div>
    </aside>
</main>

<div id="explainPopup" class="explain-popup" onclick="showExplanation()">
    <svg class="svg-icon" style="width:1rem;height:1rem;margin-right:.4rem;fill:currentColor;vertical-align:text-bottom;" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 17h-2v-2h2v2zm2.07-7.75l-.9.92C13.45 12.9 13 13.5 13 15h-2v-.5c0-1.1.45-2.1 1.17-2.83l1.24-1.26c.37-.36.59-.86.59-1.41 0-1.1-.9-2-2-2s-2 .9-2 2H8c0-2.21 1.79-4 4-4s4 1.79 4 4c0 .88-.36 1.68-.93 2.25z"/></svg>
    Пояснити
</div>

<div id="explainModal" class="explain-modal" onclick="if(event.target === this) closeExplanation()">
    <div class="explain-content">
        <button class="explain-close" onclick="closeExplanation()">
            <svg class="svg-icon" viewBox="0 0 24 24" style="width:1.2rem;height:1.2rem;fill:currentColor;"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>
        </button>
        <div class="explain-word" id="explainWord">Слово</div>
        <div class="explain-def" id="explainDef"></div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>

<script>
    // === АВТОМАТИЧНЕ ПІДКЛЮЧЕННЯ ВСІХ СЛОВНИКІВ ===
    <?php 
    $all_dict = [];
    $dictFiles = glob(__DIR__ . '/dictionary*.php');
    
    if ($dictFiles) {
        foreach ($dictFiles as $file) {
            require_once $file;
            $varName = 'dict_' . str_replace(['dictionary_', '.php'], '', basename($file));
            if (basename($file) === 'dictionary.php') { $varName = 'dictionary'; }
            
            if (isset($$varName) && is_array($$varName)) {
                $all_dict = array_merge($all_dict, $$varName);
            }
        }
    }
    ?>
    const dictionary = <?= json_encode($all_dict, JSON_UNESCAPED_UNICODE) ?>;

    let selectedText = "";
    const popup = document.getElementById('explainPopup');
    const modal = document.getElementById('explainModal');
    const lawContent = document.getElementById('lawContent');

    lawContent.addEventListener('mouseup', function() {
        const selection = window.getSelection();
        const text = selection.toString().trim();
        if (text.length > 1 && text.length < 100) {
            selectedText = text;
            const range = selection.getRangeAt(0);
            const rect = range.getBoundingClientRect();
            popup.style.display = 'block';
            popup.style.left = (rect.left + rect.width / 2) + 'px';
            popup.style.top = (rect.top + window.scrollY - 45) + 'px';
        } else {
            popup.style.display = 'none';
        }
    });

    document.addEventListener('mousedown', function(e) {
        if (e.target !== popup && !popup.contains(e.target)) popup.style.display = 'none';
    });

    function showExplanation() {
        if (!selectedText) return;
        const cleanText = selectedText.toLowerCase().replace(/[.,;:!?()"'«»—–]/g, ' ').replace(/\s+/g, ' ').trim();
        const words = cleanText.split(' ').filter(w => w.length >= 2);
        let data = null;

        if (dictionary[cleanText]) { data = dictionary[cleanText]; }
        if (!data) {
            for (const w of words) { if (dictionary[w]) { data = dictionary[w]; break; } }
        }
        if (!data) {
            for (const w of words) {
                for (const key in dictionary) {
                    if (key.length < 4) continue;
                    const stem = w.slice(0, Math.min(6, w.length));
                    if (key.startsWith(stem) || w.startsWith(key.slice(0, 6))) { data = dictionary[key]; break; }
                }
                if (data) break;
            }
        }

        const wordEl = document.getElementById('explainWord');
        const defEl  = document.getElementById('explainDef');
        wordEl.textContent = selectedText;

        if (data) {
            let stepsHtml = '';
            if (data.steps) {
                const stepsArray = data.steps.split(/(?=\d+\.\s)/).filter(s => s.trim() !== '');
                if (stepsArray.length > 1) {
                    stepsHtml = '<ul class="step-list">';
                    stepsArray.forEach(step => {
                        const match = step.match(/^(\d+)\.\s*(.*)/);
                        if (match) {
                            stepsHtml += `<li data-step="${match[1]}">${match[2].trim()}</li>`;
                        } else {
                            stepsHtml += `<li data-step="•">${step.trim()}</li>`;
                        }
                    });
                    stepsHtml += '</ul>';
                } else {
                    stepsHtml = `<div style="font-family:'Inter',sans-serif; font-size:0.95rem; line-height:1.6; color:#2c2c2c;">${data.steps}</div>`;
                }
            }

            defEl.innerHTML = `
                <strong>Визначення:</strong>
                ${data.def}
                
                ${data.steps ? `<strong>Порядок дій:</strong>${stepsHtml}` : ''}
                
                ${data.understanding ? `
                    <strong>Розуміння / Практика:</strong>
                    <div class="explain-practice-box">${data.understanding}</div>
                ` : ''}
            `;
        } else {
            defEl.innerHTML = `
                <div style="text-align:center; padding: 2rem 0; display:flex; flex-direction:column; align-items:center; justify-content:center;">
                    <div style="width:64px; height:64px; border-radius:50%; background:#F2F5F9; display:flex; align-items:center; justify-content:center; margin-bottom:1.5rem;">
                        <svg class="svg-icon" style="width:2rem; height:2rem; color:#5A667E;" viewBox="0 0 24 24"><path d="M15.5 14h-.79l-.28-.27a6.5 6.5 0 1 0-.7.7l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0A4.5 4.5 0 1 1 14 9.5 4.5 4.5 0 0 1 9.5 14z"/></svg>
                    </div>
                    <h3 style="font-family:'Playfair Display',serif; font-size:1.4rem; color:#0F1E3D; margin-bottom:0.5rem;">Тлумачення не знайдено</h3>
                    <p style="font-family:'Inter',sans-serif; color:#5A667E; font-size:0.95rem; max-width:400px; margin:0 auto 1.5rem; line-height:1.5;">
                        На жаль, для слова «<strong style="color:#0F1E3D;">${selectedText}</strong>» немає визначення в довіднику. Спробуйте виділити інше ключове слово.
                    </p>
                    <div style="background:#F8F9FA; border:1px dashed #C8D1DE; border-radius:8px; padding:1rem; font-family:'Inter',sans-serif; font-size:0.85rem; color:#8A94A8; text-align:left; width:100%;">
                        <strong style="color:#0F1E3D; display:block; margin-bottom:0.5rem;">Рекомендовані слова для пошуку:</strong>
                        затримання, обшук, арешт, слідство, прокурор, адвокат, презумпція, міранда, ордер, допит, держслужба, LSPD, FIB, EMS, SANG
                    </div>
                </div>
            `;
        }
        
        modal.classList.add('active'); 
        popup.style.display = 'none';
    }

    function closeExplanation() { modal.classList.remove('active'); window.getSelection().removeAllRanges(); }

    /* Зміст */
    document.addEventListener('DOMContentLoaded', () => {
        const content = document.getElementById('lawContent');
        const tocCard = document.getElementById('tocCard');
        const tocList = document.getElementById('tocList');
        const headings = content.querySelectorAll('h2, h3');
        if (headings.length === 0) { tocCard.style.display = 'none'; return; }
        tocCard.style.display = 'block';
        tocList.innerHTML = '';
        headings.forEach((h, i) => {
            if (!h.id) h.id = 'heading-' + i;
            const a = document.createElement('a');
            a.href = '#' + h.id;
            a.className = 'toc-item';
            a.textContent = h.textContent;
            a.onclick = (e) => {
                e.preventDefault();
                h.scrollIntoView({behavior:'smooth', block:'start'});
                document.querySelectorAll('.toc-item').forEach(el => el.classList.remove('active'));
                a.classList.add('active');
            };
            tocList.appendChild(a);
        });
    });

    /* Пошук */
    let matches = [], currentMatchIndex = -1;
    function findText() {
        const query = document.getElementById('searchInput').value.trim();
        const content = document.getElementById('lawContent');
        content.querySelectorAll('mark.search-highlight').forEach(el => { el.replaceWith(el.textContent); });
        matches = []; currentMatchIndex = -1;
        if (query.length < 2) { document.getElementById('searchNav').style.display = 'none'; return; }
        const regex = new RegExp(`(${query})`, 'gi');
        const treeWalker = document.createTreeWalker(content, NodeFilter.SHOW_TEXT, null, false);
        let node;
        while (node = treeWalker.nextNode()) {
            if (regex.test(node.nodeValue)) {
                const span = document.createElement('span');
                span.innerHTML = node.nodeValue.replace(regex, '<mark class="search-highlight">$1</mark>');
                node.parentNode.replaceChild(span, node);
            }
        }
        matches = Array.from(content.querySelectorAll('mark.search-highlight'));
        if (matches.length > 0) {
            document.getElementById('searchNav').style.display = 'flex';
            currentMatchIndex = 0; updateMatches();
        } else {
            alert("Нічого не знайдено.");
            document.getElementById('searchNav').style.display = 'none';
        }
    }
    function updateMatches() {
        if (!matches.length) return;
        matches.forEach(m => m.classList.remove('current'));
        const current = matches[currentMatchIndex];
        current.classList.add('current');
        current.scrollIntoView({behavior:'smooth', block:'center'});
    }
    function nextMatch() { if (!matches.length) return; currentMatchIndex = (currentMatchIndex + 1) % matches.length; updateMatches(); }
    function prevMatch() { if (!matches.length) return; currentMatchIndex = (currentMatchIndex - 1 + matches.length) % matches.length; updateMatches(); }
</script>
</body>
</html>
