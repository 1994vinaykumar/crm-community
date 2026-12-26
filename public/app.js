const menu = document.querySelector('#menu');
function toggle(open) {
  document.body.classList.toggle('open', open);
  menu?.setAttribute('aria-expanded', String(open));
}
menu?.addEventListener('click', () => toggle(!document.body.classList.contains('open')));
document.addEventListener('keydown', e => { if (e.key === 'Escape') toggle(false); });
document.addEventListener('click', e => { if (!e.target.closest('#rail, #menu')) toggle(false); });
const historyBox = document.querySelector('.messages');
if (historyBox) historyBox.scrollTop = historyBox.scrollHeight;
