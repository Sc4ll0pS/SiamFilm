/**
 * 5-minute seat-hold countdown timer for payment.php
 */
(function () {
  const timerEl = document.getElementById('countdownTimer');
  if (!timerEl) return;

  let remaining = parseInt(timerEl.dataset.remainingSeconds || '0', 10);
  const expiredNotice = document.getElementById('expiredNotice');
  const payButtons = document.querySelectorAll('.js-pay-btn');

  function formatMMSS(sec) {
    const safe = Math.max(0, sec);
    const m = Math.floor(safe / 60);
    const s = safe % 60;
    return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
  }

  function render() {
    timerEl.textContent = formatMMSS(remaining);
    if (remaining <= 60) {
      timerEl.classList.remove('text-warning');
      timerEl.classList.add('text-danger');
    }
    if (remaining <= 0) {
      payButtons.forEach((btn) => {
        btn.disabled = true;
      });
      if (expiredNotice) {
        expiredNotice.classList.remove('d-none');
      }
    }
  }

  render();

  if (remaining > 0) {
    const interval = setInterval(() => {
      remaining -= 1;
      render();
      if (remaining <= 0) {
        clearInterval(interval);
      }
    }, 1000);
  }
})();
