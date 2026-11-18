document.addEventListener('DOMContentLoaded', () => {
  // Mobile menu
  const toggle = document.querySelector('[data-nav-toggle]'), nav = document.querySelector('[data-nav]');
  if (toggle && nav) toggle.addEventListener('click', () => nav.classList.toggle('open'));

  // Confirmation before delete, remove, and deactivate (FR-017, FR-022)
  document.querySelectorAll('form[data-confirm]').forEach(f =>
    f.addEventListener('submit', ev => { if (!confirm(f.dataset.confirm)) ev.preventDefault(); }));

  // Prevent double submissions
  document.querySelectorAll('form[method="post"]').forEach(f =>
    f.addEventListener('submit', ev => {
      if (ev.defaultPrevented) return;
      setTimeout(() => f.querySelectorAll('button').forEach(b => b.disabled = true), 0);
    }));

  // Show event date and venue only for Events (BR-12)
  const type = document.querySelector('[name=post_type]'), ev = document.querySelector('[data-event-fields]');
  if (type && ev) { const s = () => ev.hidden = type.value !== 'Event'; type.addEventListener('change', s); s(); }

  // Show the organization picker only when the Org Admin role is chosen (FR-030)
  document.querySelectorAll('[data-role-form]').forEach(f => {
    const r = f.querySelector('[name=role_id]'), o = f.querySelector('[name=organization_id]');
    const s = () => o.hidden = r.value !== '2'; r.addEventListener('change', s); s();
  });

  // Client-side password match check (the server checks again)
  const pw = document.querySelector('[name=password]'), pc = document.querySelector('[name=password_confirm]');
  if (pw && pc) {
    const c = () => pc.setCustomValidity(pc.value && pc.value !== pw.value ? 'Passwords do not match.' : '');
    pw.addEventListener('input', c); pc.addEventListener('input', c);
  }
});
