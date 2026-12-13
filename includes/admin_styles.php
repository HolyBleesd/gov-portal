<?php
/**
 * includes/admin_styles.php — стилі glassmorphism адмінки.
 * Виводити один раз у <head> (через $extraHead або напряму).
 */
?>
<style>
    body {
        background-color: #08080A;
        background-image:
            radial-gradient(circle at 10% 20%, rgba(65, 105, 225, 0.15), transparent 30%),
            radial-gradient(circle at 90% 80%, rgba(16, 185, 129, 0.1), transparent 30%);
        color: #E8E9EC;
        font-family: 'Inter', -apple-system, sans-serif;
    }
    :root {
        --glass-bg: rgba(18, 18, 22, 0.6);
        --glass-border: rgba(255, 255, 255, 0.08);
        --glass-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.4);
        --glass-blur: blur(24px);
        --neon-blue: #4169E1;
        --neon-green: #10B981;
        --neon-orange: #F59E0B;
        --neon-purple: #8B5CF6;
        --neon-red: #EF4444;
    }
    .site-footer { display: none !important; }
    body > .container { display: none !important; }

    .admin-fullscreen { display: grid; grid-template-columns: 80px 1fr; min-height: calc(100vh - 64px); padding-top: 64px; }
    .glass-sidebar {
        background: var(--glass-bg); backdrop-filter: var(--glass-blur); -webkit-backdrop-filter: var(--glass-blur);
        border-right: 1px solid var(--glass-border);
        display: flex; flex-direction: column; padding: 2.5rem 0;
        width: 80px; overflow: hidden;
        transition: width 0.4s cubic-bezier(0.25, 0.8, 0.25, 1);
        position: fixed; top: 64px; bottom: 0; left: 0; z-index: 100;
        box-shadow: 4px 0 30px rgba(0,0,0,0.2);
    }
    .glass-sidebar:hover { width: 270px; box-shadow: 10px 0 40px rgba(0,0,0,0.6); background: rgba(18, 18, 22, 0.85); }
    .sidebar-nav { display: flex; flex-direction: column; gap: 0.6rem; width: 100%; padding: 0 0.8rem; }
    .sidebar-item {
        display: flex; align-items: center; gap: 1.2rem;
        width: 100%; padding: 1rem;
        color: #8E8E93; text-decoration: none;
        border-radius: 12px;
        transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
        white-space: nowrap; position: relative;
        border: 1px solid transparent;
    }
    .sidebar-item:hover { background: rgba(255, 255, 255, 0.04); color: #fff; border-color: rgba(255,255,255,0.05); transform: translateX(4px); }
    .sidebar-item.active { background: linear-gradient(90deg, rgba(65, 105, 225, 0.15) 0%, rgba(65, 105, 225, 0.02) 100%); color: #fff; border-color: rgba(65, 105, 225, 0.3); }
    .sidebar-item.active::before { content: ''; position: absolute; left: 0; top: 10%; bottom: 10%; width: 4px; background: var(--neon-blue); border-radius: 0 4px 4px 0; box-shadow: 0 0 12px var(--neon-blue); }
    .sidebar-item:hover .icon, .sidebar-item.active .icon { color: var(--neon-blue); transform: scale(1.1); }
    .sidebar-item .icon { flex-shrink: 0; width: 24px; height: 24px; display: flex; align-items: center; justify-content: center; transition: all 0.3s ease; margin-left: 0.4rem; }
    .sidebar-item .icon .svg-icon { width: 1.4rem; height: 1.4rem; stroke-width: 2.2; }
    .sidebar-item .label { opacity: 0; transform: translateX(-10px); transition: all 0.3s ease; font-weight: 600; font-size: 0.95rem; letter-spacing: 0.3px; }
    .glass-sidebar:hover .sidebar-item .label { opacity: 1; transform: translateX(0); }

    .admin-content { grid-column: 2; padding: 3rem 4rem; margin-left: 80px; transition: margin-left 0.4s cubic-bezier(0.25, 0.8, 0.25, 1); display: flex; flex-direction: column; gap: 2.5rem; }
    .top-bar { display: flex; justify-content: space-between; align-items: flex-end; animation: fadeInDown 0.6s ease-out forwards; }
    .greeting h1 {
        font-size: 2.4rem; color: #fff; margin-bottom: 0.4rem; font-weight: 800; letter-spacing: -0.8px;
        background: linear-gradient(to right, #fff, #A0A2A8); -webkit-background-clip: text; -webkit-text-fill-color: transparent;
    }
    .greeting p { color: #8E8E93; font-size: 1.05rem; margin: 0; font-weight: 400; }

    .glass-card {
        background: var(--glass-bg); backdrop-filter: var(--glass-blur); -webkit-backdrop-filter: var(--glass-blur);
        border: 1px solid var(--glass-border); border-radius: 24px; padding: 2rem;
        box-shadow: var(--glass-shadow);
        opacity: 0; animation: fadeInUp 0.7s cubic-bezier(0.2, 0.8, 0.2, 1) forwards;
        position: relative; overflow: hidden;
    }
    .glass-card::after { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px; background: linear-gradient(90deg, transparent, rgba(255,255,255,0.1), transparent); }

    .admin-btn {
        background: rgba(255, 255, 255, 0.03); border: 1px solid rgba(255, 255, 255, 0.08);
        color: #fff; padding: 0.7rem 1.4rem; border-radius: 12px;
        font-size: 0.9rem; font-weight: 600;
        display: inline-flex; align-items: center; gap: 0.6rem;
        cursor: pointer; transition: all 0.3s; text-decoration: none;
    }
    .admin-btn:hover { background: rgba(255, 255, 255, 0.08); text-decoration: none; color: #fff; transform: translateY(-2px); box-shadow: 0 5px 15px rgba(0,0,0,0.3); }
    .admin-btn.primary { background: linear-gradient(135deg, #4169E1, #2749A8); border-color: #4169E1; box-shadow: 0 4px 15px rgba(65, 105, 225, 0.4); }

    .action-btn { width: 36px; height: 36px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.1); background: transparent; color: #A0A2A8; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s; }
    .action-btn:hover { background: rgba(255,255,255,0.1); color: #fff; }
    .action-btn.edit-btn:hover { color: var(--neon-blue); border-color: var(--neon-blue); background: rgba(65,105,225,0.1); }
    .action-btn.delete-btn:hover { color: #F87171; border-color: #F87171; background: rgba(248,113,113,0.1); }
    .action-btn.ban-btn:hover { color: #F87171; border-color: #F87171; background: rgba(248,113,113,0.1); }
    .action-btn.unban-btn:hover { color: #10B981; border-color: #10B981; background: rgba(16,185,129,0.1); }

    .modal-overlay { position: fixed; inset: 0; z-index: 2000; display: flex; align-items: center; justify-content: center; padding: 1rem; background: rgba(0,0,0,0.8); backdrop-filter: blur(8px); opacity: 0; visibility: hidden; transition: all 0.3s; }
    .modal-overlay.active { opacity: 1; visibility: visible; }
    .modal-content { width: 100%; max-width: 540px; max-height: calc(100vh - 2rem); overflow-y: auto; padding: 2rem; background: rgba(24,24,28,0.95); border: 1px solid rgba(255,255,255,0.1); border-radius: 20px; box-shadow: 0 20px 50px rgba(0,0,0,0.6); transform: translateY(20px); transition: transform 0.3s; }
    .modal-overlay.active .modal-content { transform: translateY(0); }
    .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; }
    .modal-header h2 { color: #fff; font-size: 1.3rem; margin: 0; }
    .modal-close { background: rgba(255,255,255,0.05); border: none; color: #A0A2A8; cursor: pointer; width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; transition: 0.2s; }
    .modal-close:hover { background: rgba(255,255,255,0.15); color: #fff; }

    .input-group { display: flex; flex-direction: column; gap: 0.5rem; margin-bottom: 1.2rem; }
    .input-group label { font-size: 0.85rem; color: #A0A2A8; font-weight: 500; }
    .input-group input, .input-group select, .input-group textarea { width: 100%; padding: 0.8rem 1rem; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; color: #fff; outline: none; font-family: inherit; }
    .input-group input:focus, .input-group select:focus, .input-group textarea:focus { border-color: var(--neon-blue); box-shadow: 0 0 0 3px rgba(65, 105, 225, 0.15); }

    .modal-actions { display: flex; justify-content: flex-end; gap: 1rem; margin-top: 2rem; }
    .btn-cancel { background: transparent; border: 1px solid rgba(255,255,255,0.2); color: #A0A2A8; padding: 0.7rem 1.4rem; border-radius: 10px; cursor: pointer; transition: 0.2s; font-weight: 600; }
    .btn-cancel:hover { background: rgba(255,255,255,0.1); color: #fff; }
    .btn-danger { background: #ef4444; color: #fff; border: none; padding: 0.7rem 1.4rem; border-radius: 10px; cursor: pointer; font-weight: 600; }
    .btn-danger:hover { background: #dc2626; }

    .toggle-switch { position: relative; display: inline-block; width: 46px; height: 24px; flex-shrink: 0; }
    .toggle-switch input { opacity: 0; width: 0; height: 0; }
    .toggle-slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: rgba(255,255,255,0.1); transition: .3s; border-radius: 34px; }
    .toggle-slider:before { position: absolute; content: ""; height: 18px; width: 18px; left: 3px; bottom: 3px; background-color: white; transition: .3s; border-radius: 50%; }
    .toggle-switch input:checked + .toggle-slider { background-color: var(--neon-blue); }
    .toggle-switch input:checked + .toggle-slider:before { transform: translateX(22px); }

    @keyframes fadeInUp { from { opacity: 0; transform: translateY(30px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes fadeInDown { from { opacity: 0; transform: translateY(-30px); } to { opacity: 1; transform: translateY(0); } }
    @media (max-width: 768px) {
        .admin-fullscreen { grid-template-columns: 1fr; padding-top: 0; }
        .glass-sidebar { display: none; }
        .admin-content { grid-column: 1; margin-left: 0; padding: 1.5rem; }
        .top-bar { flex-direction: column; align-items: flex-start; gap: 1rem; }
    }
</style>