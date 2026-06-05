// ============================================================
// BFDS — Shared JavaScript
// ============================================================

// ── Clock ────────────────────────────────────────────────
function updateClock() {
  const el = document.getElementById('clock');
  if (!el) return;
  const now = new Date();
  el.textContent = now.toLocaleString('en-PK', {
    weekday: 'short', day: '2-digit', month: 'short',
    year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit',
    hour12: false
  });
}
updateClock();
setInterval(updateClock, 1000);

// ── Modal helpers ─────────────────────────────────────────
function openModal(id) {
  const el = document.getElementById(id);
  if (el) {
    el.classList.add('open');
    document.body.style.overflow = 'hidden';
  }
}
function closeModal(id) {
  const el = document.getElementById(id);
  if (el) {
    el.classList.remove('open');
    document.body.style.overflow = '';
  }
}
// Close on overlay click
document.addEventListener('click', function(e) {
  if (e.target.classList.contains('modal-overlay')) {
    e.target.classList.remove('open');
    document.body.style.overflow = '';
  }
});
// Close on Escape
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal-overlay.open').forEach(m => {
      m.classList.remove('open');
      document.body.style.overflow = '';
    });
  }
});

// ── Live badge counter (open alerts + cases) ─────────────
function refreshBadges() {
  fetch('../actions/get_counts.php')
    .then(r => r.json())
    .then(d => {
      const alertBadge = document.getElementById('badge-alerts');
      const caseBadge  = document.getElementById('badge-cases');
      if (alertBadge) {
        alertBadge.textContent = d.alerts || 0;
        alertBadge.style.display = d.alerts > 0 ? 'inline' : 'none';
      }
      if (caseBadge) {
        caseBadge.textContent = d.cases || 0;
        caseBadge.style.display = d.cases > 0 ? 'inline' : 'none';
        caseBadge.className = 'nav-badge' + (d.cases > 0 ? '' : '');
      }
    })
    .catch(() => {});
}
refreshBadges();
setInterval(refreshBadges, 30000); // every 30 seconds

// ── Auto-dismiss flash messages ───────────────────────────
document.querySelectorAll('.flash').forEach(el => {
  setTimeout(() => {
    el.style.transition = 'opacity 0.5s';
    el.style.opacity = '0';
    setTimeout(() => el.remove(), 500);
  }, 4000);
});

// ── Input: CNIC auto-format (digits only) ────────────────
document.querySelectorAll('input[id*="cnic"], input[id*="f_cnic"]').forEach(el => {
  el.addEventListener('input', function() {
    this.value = this.value.replace(/\D/g, '').slice(0, 13);
  });
});

// ── Input: Phone digits only ──────────────────────────────
document.querySelectorAll('input[id*="phone"], input[id*="f_phone"]').forEach(el => {
  el.addEventListener('input', function() {
    this.value = this.value.replace(/\D/g, '').slice(0, 13);
  });
});
