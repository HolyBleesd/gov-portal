<?php
require 'db.php';
if (!isLoggedIn()) { header("Location: auth.php?mode=login"); exit; }

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $subject  = trim($_POST['subject'] ?? '');
    $body     = trim($_POST['body'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $isPublic = isset($_POST['is_public']) ? 1 : 0;

    if (mb_strlen($subject) < 5) {
        $error = 'Тема звернення — мінімум 5 символів.';
    } elseif (mb_strlen($body) < 20) {
        $error = 'Текст звернення — мінімум 20 символів.';
    } elseif (contains_profanity($subject) || contains_profanity($body)) {
        $error = 'Звернення містить неприйнятну лексику.';
    } else {
        $stmt = $pdo->prepare("INSERT INTO petitions (user_id, subject, body, category, is_public, status) VALUES (?,?,?,?,?, 'pending')");
        $stmt->execute([$_SESSION['user_id'], $subject, $body, $category, $isPublic]);
        header("Location: petition_view.php?id=" . $pdo->lastInsertId());
        exit;
    }
}

$pageTitle = 'Подати звернення';
$active = 'petitions';
require 'includes/header.php';
?>

<main class="container" style="max-width: 720px;">
    <div class="page-header">
        <h1>
            <svg class="svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
            </svg>
            Нове звернення
        </h1>
        <p class="page-desc">Опишіть проблему або пропозицію. Уряд розгляне її найближчим часом.</p>
    </div>

    <?php if ($error): ?>
        <div style="padding:1rem; background:var(--danger-soft); border:1px solid var(--danger-line); color:var(--danger-primary); border-radius:var(--r-sm); margin-bottom:1rem;">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" style="background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-md); padding: 2rem;">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">

        <div class="input-group">
            <label>Тема звернення</label>
            <input type="text" name="subject" required maxlength="200" value="<?= htmlspecialchars($_POST['subject'] ?? '') ?>">
        </div>

        <div class="input-group">
            <label>Категорія</label>
            <select name="category">
                <option value="">— Без категорії —</option>
                <option value="Скарга">Скарга</option>
                <option value="Пропозиція">Пропозиція</option>
                <option value="Запит">Запит</option>
                <option value="Подяка">Подяка</option>
            </select>
        </div>

        <div class="input-group">
            <label>Текст звернення</label>
            <textarea name="body" rows="8" required><?= htmlspecialchars($_POST['body'] ?? '') ?></textarea>
        </div>

        <label class="custom-checkbox" style="margin-bottom:1.5rem;">
            <input type="checkbox" name="is_public" checked>
            Дозволити публікацію на порталі
        </label>

        <div style="display:flex; justify-content:flex-end; gap:0.5rem;">
            <a href="petitions.php" class="btn-cancel" style="text-decoration:none;">Скасувати</a>
            <button type="submit" class="btn">Подати</button>
        </div>
    </form>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>