document.querySelectorAll('.menu').forEach(b => b.addEventListener('click', () => {
  const open = document.getElementById(b.getAttribute('aria-controls')).classList.toggle('open');
  b.setAttribute('aria-expanded', open);
}));
document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));
document.querySelectorAll('form[data-busy]').forEach(f => f.addEventListener('submit', () => {
  const b = f.querySelector('button'); b.textContent = f.dataset.busy; b.disabled = true;
}));
document.getElementById('print')?.addEventListener('click', () => print());
document.getElementById('find')?.addEventListener('input', e => {
  const q = e.target.value.toLowerCase().trim();
  document.querySelectorAll('#txns tbody tr').forEach(r => { r.hidden = !r.textContent.toLowerCase().includes(q); });
});
