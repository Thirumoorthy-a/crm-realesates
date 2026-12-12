document.querySelectorAll('[data-call-panel]').forEach((panel) => {
  const dial = panel.querySelector('[data-dial]');
  const form = panel.querySelector('form');
  const notice = panel.querySelector('[role=status]');
  dial.addEventListener('click', async () => {
    dial.disabled = true;
    const client = crypto.randomUUID();
    try {
      const response = await fetch(panel.dataset.startUrl, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
        body: JSON.stringify({ client_id: client, dial_status: 'DIALLED' }),
      });
      if (!response.ok) throw new Error('Cannot save call attempt. Please retry.');
      form.action = panel.dataset.startUrl + '/' + client;
      form.hidden = false;
      notice.textContent = 'Dial request recorded. Confirm the actual result below after calling.';
      window.location.href = panel.dataset.phone;
    } catch (e) { notice.textContent = e.message; }
    finally { dial.disabled = false; }
  });
});
