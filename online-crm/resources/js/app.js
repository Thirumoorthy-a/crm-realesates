import './bootstrap';
import { createIcons, LayoutDashboard, Users, Building2, ContactRound, Upload, UserRoundCheck, CalendarDays, CalendarClock, MapPin, Grid2x2, BookOpenCheck, ChartNoAxesCombined, Network, UserRound, KeyRound, UserPlus, BadgeCheck } from 'lucide';
const icons = { LayoutDashboard, Users, Building2, ContactRound, Upload, UserRoundCheck, CalendarDays, CalendarClock, MapPin, Grid2x2, BookOpenCheck, ChartNoAxesCombined, Network, UserRound, KeyRound, UserPlus, BadgeCheck };

const renderIcons = () => createIcons({ icons });
document.addEventListener('DOMContentLoaded', () => {
    renderIcons();
    const dialog = document.getElementById('new-lead-dialog');
    document.querySelector('[data-lead-dialog-open]')?.addEventListener('click', () => dialog?.showModal());
    document.querySelector('[data-lead-dialog-close]')?.addEventListener('click', () => dialog?.close());
    dialog?.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    if (dialog && location.hash === '#new-lead') dialog.showModal();
    document.querySelectorAll('.inline-status-form').forEach(form => {
        const select = form.querySelector('select');
        let previous = select.value;
        form.classList.add('js-status');
        select.addEventListener('change', async () => {
            select.disabled = true;
            try {
                const data = new FormData(form);
                data.set('status', select.value);
                const response = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (!response.ok) {
                    const result = await response.json().catch(() => ({}));
                    throw new Error(result.errors?.status?.[0] || result.message || 'Could not update status.');
                }
                previous = select.value;
                showNotice('Lead status updated.');
            } catch (error) {
                select.value = previous;
                showNotice(error.message, true);
            } finally { select.disabled = false; }
        });
    });
});
document.addEventListener('livewire:navigated', renderIcons);

function showNotice(message, error = false) {
    let notice = document.getElementById('crm-live-notice');
    if (!notice) { notice = document.createElement('div'); notice.id = 'crm-live-notice'; notice.setAttribute('role', 'status'); document.body.append(notice); }
    notice.textContent = message;
    notice.className = error ? 'crm-toast error' : 'crm-toast';
    clearTimeout(showNotice.timer);
    showNotice.timer = setTimeout(() => notice.remove(), 5000);
}
