document.querySelectorAll('[data-open-panel]').forEach(button => button.addEventListener('click', () => {
  const target = document.getElementById(button.dataset.openPanel);
  if (!target) return;
  if (button.dataset.selectPortal) { const portal = document.getElementById('portal-select'); if (portal) portal.value = button.dataset.selectPortal; }
  target.open = true;
  target.scrollIntoView({behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block:'start'});
  target.querySelector('input,select,textarea')?.focus({preventScroll:true});
}));
function openHashPanel() {
  const target = document.getElementById(decodeURIComponent(location.hash.slice(1)));
  if (target?.matches('details')) target.open = true;
}
openHashPanel();
window.addEventListener('hashchange', openHashPanel);
document.querySelectorAll('[data-copy-target]').forEach(button => button.addEventListener('click', async () => {
  const target = document.getElementById(button.dataset.copyTarget);
  try { await navigator.clipboard.writeText(target.value || target.textContent); button.textContent = 'Copied'; }
  catch { target.focus(); target.select?.(); button.textContent = 'Select and copy'; }
}));
