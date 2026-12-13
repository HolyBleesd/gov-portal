<?php
/**
 * includes/skeleton.php — утиліти для skeleton-плейсхолдерів.
 */

if (!function_exists('skeleton_css')) {
    function skeleton_css(): string {
        return <<<'CSS'
<style>
    .sk {
        background: linear-gradient(90deg,
            rgba(255,255,255,0.03) 0%,
            rgba(255,255,255,0.08) 50%,
            rgba(255,255,255,0.03) 100%);
        background-size: 200% 100%;
        animation: sk-shimmer 1.4s infinite linear;
        border-radius: 6px;
    }
    @keyframes sk-shimmer {
        0%   { background-position: 200% 0; }
        100% { background-position: -200% 0; }
    }
    .sk-line { height: 12px; margin-bottom: 8px; }
    .sk-line.w-75 { width: 75%; }
    .sk-line.w-50 { width: 50%; }
    .sk-line.w-25 { width: 25%; }
    .sk-title { height: 20px; width: 60%; margin-bottom: 12px; }
    .sk-avatar { width: 40px; height: 40px; border-radius: 50%; }
    .sk-card { padding: 1rem 1.2rem; background: var(--bg-card); border: 1px solid var(--border-light); border-radius: 10px; margin-bottom: 0.6rem; }
    .sk-row { display: flex; gap: 1rem; align-items: center; }
</style>
CSS;
    }
}

if (!function_exists('skeleton_card')) {
    function skeleton_card(int $lines = 3): string {
        $out = '<div class="sk-card"><div class="sk-row"><div class="sk sk-avatar"></div><div style="flex:1;">';
        $out .= '<div class="sk sk-title"></div>';
        for ($i = 0; $i < $lines; $i++) {
            $w = ($i === $lines - 1) ? 'w-50' : '';
            $out .= '<div class="sk sk-line ' . $w . '"></div>';
        }
        $out .= '</div></div></div>';
        return $out;
    }
}