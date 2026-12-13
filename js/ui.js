/**
 * Глобальні UI-компоненти: Тости та Модалки підтвердження
 */

// ================= ТОСТИ =================
let toastTimeout;

function showToast(msg, type = 'success', duration = 3000) {
    let toast = document.getElementById('globalToast');
    
    // Якщо тоста ще немає на сторінці — створюємо його
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'globalToast';
        toast.className = 'ui-toast';
        toast.innerHTML = `
            <svg id="toastIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6 9 17l-5-5"/></svg>
            <span id="toastMsg">Повідомлення</span>
        `;
        document.body.appendChild(toast);
    }

    const icon = document.getElementById('toastIcon');
    const msgEl = document.getElementById('toastMsg');
    
    msgEl.textContent = msg;
    toast.className = 'ui-toast ' + type;
    
    if (type === 'success') {
        icon.innerHTML = '<path d="M20 6 9 17l-5-5"/>';
    } else {
        icon.innerHTML = '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6M9 9l6 6"/>';
    }
    
    // Форсуємо перемальовування для анімації
    void toast.offsetWidth;
    toast.classList.add('show');
    
    clearTimeout(toastTimeout);
    toastTimeout = setTimeout(() => {
        toast.classList.remove('show');
    }, duration);
}

// ================= КАСТОМНИЙ CONFIRM =================
function showConfirm(title, message, confirmText = 'Підтвердити', cancelText = 'Скасувати', isDanger = false) {
    return new Promise((resolve) => {
        let modal = document.getElementById('globalConfirmModal');
        
        // Якщо модалки немає — створюємо
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'globalConfirmModal';
            modal.className = 'ui-modal-overlay';
            document.body.appendChild(modal);
        }

        const btnClass = isDanger ? 'style="background: var(--accent-red); color: #fff;"' : 'style="background: var(--text-main); color: var(--bg-base);"';
        const iconHtml = isDanger 
            ? '<div style="width:48px; height:48px; border-radius:50%; background:rgba(239,68,68,0.1); color:var(--accent-red); display:flex; align-items:center; justify-content:center; margin:0 auto 16px;"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg></div>'
            : '<div style="width:48px; height:48px; border-radius:50%; background:rgba(59,130,246,0.1); color:var(--accent-blue); display:flex; align-items:center; justify-content:center; margin:0 auto 16px;"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg></div>';

        modal.innerHTML = `
            <div class="ui-modal" style="max-width:400px; text-align:center;">
                ${iconHtml}
                <h2 style="margin-bottom:8px;">${title}</h2>
                <p style="color:var(--text-muted); font-size:14px; margin-bottom:24px; line-height:1.5;">${message}</p>
                
                <div style="display:flex; gap:12px;">
                    <button type="button" id="gcCancel" class="ui-btn ui-btn-secondary" style="flex:1; justify-content:center;">${cancelText}</button>
                    <button type="button" id="gcConfirm" class="ui-btn" style="flex:1; justify-content:center;" ${btnClass}>${confirmText}</button>
                </div>
            </div>
        `;

        modal.classList.add('active');

        const cleanup = () => {
            modal.classList.remove('active');
            document.getElementById('gcCancel').onclick = null;
            document.getElementById('gcConfirm').onclick = null;
        };

        document.getElementById('gcCancel').onclick = () => { cleanup(); resolve(false); };
        document.getElementById('gcConfirm').onclick = () => { cleanup(); resolve(true); };
        
        // Закриття по кліку на фон
        modal.onclick = (e) => { if (e.target === modal) { cleanup(); resolve(false); } };
    });
}