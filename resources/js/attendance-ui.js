// Presentation only. Capture, face verification, GPS and submission stay in the existing page script.
export function initAttendanceUi(doc = document) {
    const root = doc.querySelector('[data-attendance-page]');
    if (!root) return null;
    const panels = [...root.querySelectorAll('[data-attendance-panel]')];
    const checkoutDialog = root.querySelector('[data-checkout-dialog]');
    const checkoutInput = root.querySelector('#checkout-confirmation');
    const checkoutConfirm = root.querySelector('[data-checkout-confirm]');
    let checkoutResolve = null;
    let checkoutTrigger = null;
    const checkoutMatches = () => checkoutInput.value.trim().toUpperCase() === 'PULANG';
    let trigger = null;
    const api = {
        confirmCheckout(source = null) {
            if (checkoutResolve || checkoutDialog.open) return Promise.resolve(false);
            checkoutTrigger = source || doc.activeElement;
            checkoutInput.value = '';
            checkoutConfirm.disabled = true;
            checkoutDialog.returnValue = '';
            const result = new Promise(resolve => { checkoutResolve = resolve; });
            checkoutDialog.showModal();
            checkoutInput.focus({preventScroll:true});
            return result;
        },
        open(name, source = null) {
            if (name && !panels.some(panel => panel.dataset.attendancePanel === name)) return;
            trigger = source || trigger;
            panels.forEach(panel => { panel.hidden = panel.dataset.attendancePanel !== (name || 'overview'); });
            root.querySelectorAll('[data-open-attendance]').forEach(button => {
                button.setAttribute('aria-expanded', String(button.dataset.openAttendance === name));
            });
            if (name) panels.find(panel => panel.dataset.attendancePanel === name)?.querySelector('[data-panel-heading]')?.focus({preventScroll:true});
            else trigger?.focus({preventScroll:true});
        },
        showCaptured(data) {
            if (!data) return;
            const image = doc.getElementById('attendanceCapturedPreview');
            image.src = data;
            image.classList.remove('hidden');
            doc.getElementById('cameraActive').dataset.captured = 'true';
            root.querySelector('[data-camera-label]').textContent = 'Foto diambil';
        },
        clearCaptured() {
            const image = doc.getElementById('attendanceCapturedPreview');
            image.classList.add('hidden');
            image.removeAttribute('src');
            delete doc.getElementById('cameraActive').dataset.captured;
            root.querySelector('[data-camera-label]').textContent = 'Live';
        },
    };
    root.querySelectorAll('[data-open-attendance]').forEach(button => button.addEventListener('click', () => api.open(button.dataset.openAttendance, button)));
    root.querySelectorAll('[data-close-attendance]').forEach(button => button.addEventListener('click', () => api.open(null)));
    checkoutInput.addEventListener('input', () => { checkoutConfirm.disabled = !checkoutMatches(); });
    checkoutInput.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            if (!checkoutConfirm.disabled) checkoutConfirm.click();
        }
    });
    checkoutConfirm.addEventListener('click', () => {
        if (checkoutDialog.open && checkoutMatches()) checkoutDialog.close('confirmed');
    });
    root.querySelector('[data-checkout-cancel]').addEventListener('click', () => checkoutDialog.close('cancel'));
    checkoutDialog.addEventListener('cancel', event => {
        event.preventDefault();
        checkoutDialog.close('cancel');
    });
    checkoutDialog.addEventListener('click', event => {
        if (event.target !== checkoutDialog) return;
        const bounds = checkoutDialog.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) checkoutDialog.close('cancel');
    });
    checkoutDialog.addEventListener('close', () => {
        const confirmed = checkoutDialog.returnValue === 'confirmed' && checkoutMatches();
        const resolve = checkoutResolve;
        checkoutResolve = null;
        checkoutInput.value = '';
        checkoutConfirm.disabled = true;
        checkoutTrigger?.focus({preventScroll:true});
        resolve?.(confirmed);
    });
    root.addEventListener('keydown', event => { if (event.key === 'Escape' && !checkoutDialog.open) api.open(null); });
    window.attendanceUi = api;
    if (root.dataset.initialPanel) api.open(root.dataset.initialPanel);
    return api;
}
