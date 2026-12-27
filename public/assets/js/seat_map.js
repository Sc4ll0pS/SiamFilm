/**
 * SiamFilm Seat Map Interaction (Vanilla JS + fetch)
 */
(function () {
  const container = document.getElementById('seatMapContainer');
  if (!container) return;

  const maxSeats = parseInt(container.dataset.maxSeats || '6', 10);
  const apiUrl = container.dataset.apiUrl || '';
  const noneText = container.dataset.noneText || '-';
  const maxWarning = container.dataset.maxWarning || '';
  const takenText = container.dataset.takenText || '';
  const refreshError = container.dataset.refreshError || '';

  const alertBox = document.getElementById('seatAlert');
  const labelsEl = document.getElementById('selectedLabels');
  const totalEl = document.getElementById('selectedTotal');
  const inputsEl = document.getElementById('selectedSeatInputs');
  const submitBtn = document.getElementById('btnSubmitBooking');
  const refreshBtn = document.getElementById('btnRefreshSeats');

  const selected = new Map();

  function showAlert(message) {
    if (!alertBox || !message) return;
    alertBox.textContent = message;
    alertBox.classList.remove('d-none');
  }

  function hideAlert() {
    if (!alertBox) return;
    alertBox.classList.add('d-none');
  }

  function updateSummary() {
    const items = Array.from(selected.values());
    if (labelsEl) {
      labelsEl.textContent = items.length > 0
        ? items.map((s) => s.label).join(', ') + ` (${items.length}/${maxSeats})`
        : noneText;
    }

    const total = items.reduce((sum, s) => sum + s.price, 0);
    if (totalEl) {
      totalEl.textContent = total.toLocaleString('en-US', { maximumFractionDigits: 0 });
    }

    if (inputsEl) {
      inputsEl.innerHTML = '';
      items.forEach((s) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'seat_ids[]';
        input.value = String(s.id);
        inputsEl.appendChild(input);
      });
    }

    if (submitBtn) {
      submitBtn.disabled = items.length === 0 || items.length > maxSeats;
    }
  }

  function applySeatVisual(btn, status, type, isSelected) {
    btn.dataset.status = status;
    btn.classList.remove('sf-seat-standard', 'sf-seat-vip', 'sf-seat-selected', 'sf-seat-held', 'sf-seat-sold');

    if (status === 'sold') {
      btn.classList.add('sf-seat-sold');
      btn.disabled = true;
    } else if (status === 'held') {
      btn.classList.add('sf-seat-held');
      btn.disabled = true;
    } else if (isSelected) {
      btn.classList.add('sf-seat-selected');
      btn.disabled = false;
    } else {
      btn.classList.add(type === 'vip' ? 'sf-seat-vip' : 'sf-seat-standard');
      btn.disabled = false;
    }
  }

  container.addEventListener('click', (event) => {
    const btn = event.target.closest('.sf-seat');
    if (!btn || btn.disabled) return;

    hideAlert();
    const seatId = parseInt(btn.dataset.seatId, 10);
    const label = btn.dataset.label || '';
    const type = btn.dataset.type || 'standard';
    const price = parseFloat(btn.dataset.price || '0');

    if (selected.has(seatId)) {
      selected.delete(seatId);
      applySeatVisual(btn, 'available', type, false);
    } else {
      if (selected.size >= maxSeats) {
        showAlert(maxWarning);
        return;
      }
      selected.set(seatId, { id: seatId, label, price });
      applySeatVisual(btn, 'available', type, true);
    }

    updateSummary();
  });

  async function refreshSeatMap() {
    if (!apiUrl || !refreshBtn) return;
    refreshBtn.disabled = true;
    const originalText = refreshBtn.textContent;
    refreshBtn.textContent = refreshBtn.dataset.loadingText || '...';

    try {
      const res = await fetch(apiUrl, { headers: { Accept: 'application/json' } });
      const data = await res.json();
      if (!res.ok || !data.ok) {
        showAlert(data.error || refreshError);
        return;
      }

      if (data.showtime && data.showtime.is_started) {
        window.location.reload();
        return;
      }

      const statusById = new Map();
      Object.values(data.rows || {}).forEach((rowSeats) => {
        rowSeats.forEach((s) => statusById.set(s.id, s));
      });

      let removedCount = 0;
      container.querySelectorAll('.sf-seat').forEach((btn) => {
        const id = parseInt(btn.dataset.seatId, 10);
        const latest = statusById.get(id);
        if (!latest) return;

        if (latest.status !== 'available' && selected.has(id)) {
          selected.delete(id);
          removedCount++;
        }
        applySeatVisual(btn, latest.status, latest.seat_type, selected.has(id));
      });

      if (removedCount > 0) {
        showAlert(takenText);
      }
      updateSummary();
    } catch (err) {
      showAlert(refreshError);
    } finally {
      refreshBtn.disabled = false;
      refreshBtn.textContent = originalText;
    }
  }

  if (refreshBtn) {
    refreshBtn.addEventListener('click', refreshSeatMap);
  }

  updateSummary();
})();
