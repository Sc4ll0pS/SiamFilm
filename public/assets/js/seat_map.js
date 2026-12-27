/**
 * SiamFilm Seat Map Interaction (Vanilla JS + fetch)
 * - 1 to 6 seat selection (Standard, VIP, Sofa)
 * - Real-time seat polling every 2000ms (pauses when tab is hidden)
 * - Pre-submit availability recheck right when clicking Continue
 */
(function () {
  const container = document.getElementById('seatMapContainer');
  if (!container) return;

  const maxSeats = parseInt(container.dataset.maxSeats || '6', 10);
  const pollMs = parseInt(container.dataset.pollMs || '2000', 10);
  const apiUrl = container.dataset.apiUrl || '';
  const noneText = container.dataset.noneText || '-';
  const maxWarning = container.dataset.maxWarning || '';
  const takenText = container.dataset.takenText || '';
  const takenSubmitText = container.dataset.takenSubmitText || takenText;
  const recheckingText = container.dataset.recheckingText || '...';
  const refreshError = container.dataset.refreshError || '';

  const alertBox = document.getElementById('seatAlert');
  const labelsEl = document.getElementById('selectedLabels');
  const totalEl = document.getElementById('selectedTotal');
  const inputsEl = document.getElementById('selectedSeatInputs');
  const submitBtn = document.getElementById('btnSubmitBooking');
  const refreshBtn = document.getElementById('btnRefreshSeats');
  const bookingForm = document.getElementById('bookingForm');

  const selected = new Map();
  let isFetching = false;
  let isSubmitting = false;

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

    if (submitBtn && !isSubmitting) {
      submitBtn.disabled = items.length === 0 || items.length > maxSeats;
    }
  }

  function applySeatVisual(btn, status, type, isSelected) {
    btn.dataset.status = status;
    btn.classList.remove('sf-seat-standard', 'sf-seat-vip', 'sf-seat-selected', 'sf-seat-held', 'sf-seat-sold');

    if (type === 'sofa') {
      btn.classList.add('sf-seat-sofa');
    }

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
      if (type === 'vip') {
        btn.classList.add('sf-seat-vip');
      } else if (type === 'standard') {
        btn.classList.add('sf-seat-standard');
      }
      btn.disabled = false;
    }
  }

  container.addEventListener('click', (event) => {
    const btn = event.target.closest('.sf-seat');
    if (!btn || btn.disabled || isSubmitting) return;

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

  /**
   * Fetch latest seat availability from server.
   * Returns { ok: boolean, removedCount: number }
   */
  async function syncSeatsFromServer(silentErrors) {
    if (!apiUrl) return { ok: false, removedCount: 0 };
    if (isFetching && silentErrors) return { ok: true, removedCount: 0 };

    isFetching = true;
    try {
      const res = await fetch(apiUrl, {
        headers: { Accept: 'application/json' },
        cache: 'no-store',
      });
      const data = await res.json();
      if (!res.ok || !data.ok) {
        if (!silentErrors) showAlert(data.error || refreshError);
        return { ok: false, removedCount: 0 };
      }

      if (data.showtime && data.showtime.is_started) {
        window.location.reload();
        return { ok: false, removedCount: 0 };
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

      updateSummary();
      return { ok: true, removedCount };
    } catch (err) {
      if (!silentErrors) showAlert(refreshError);
      return { ok: false, removedCount: 0 };
    } finally {
      isFetching = false;
    }
  }

  // Manual refresh button
  if (refreshBtn) {
    refreshBtn.addEventListener('click', async () => {
      refreshBtn.disabled = true;
      const originalText = refreshBtn.textContent;
      refreshBtn.textContent = refreshBtn.dataset.loadingText || '...';
      const result = await syncSeatsFromServer(false);
      if (result.removedCount > 0) {
        showAlert(takenText);
      }
      refreshBtn.disabled = false;
      refreshBtn.textContent = originalText;
    });
  }

  // Real-time 2000ms polling (pauses when tab is hidden)
  if (pollMs >= 1000) {
    setInterval(async () => {
      if (document.hidden || isSubmitting) return;
      const result = await syncSeatsFromServer(true);
      if (result.removedCount > 0) {
        showAlert(takenText);
      }
    }, pollMs);

    document.addEventListener('visibilitychange', async () => {
      if (!document.hidden && !isSubmitting) {
        const result = await syncSeatsFromServer(true);
        if (result.removedCount > 0) {
          showAlert(takenText);
        }
      }
    });
  }

  // Pre-submit live recheck when clicking Continue
  if (bookingForm && submitBtn) {
    bookingForm.addEventListener('submit', async (event) => {
      if (isSubmitting) return;
      event.preventDefault();

      if (selected.size === 0) return;

      isSubmitting = true;
      const originalText = submitBtn.textContent;
      submitBtn.disabled = true;
      submitBtn.textContent = recheckingText;

      const result = await syncSeatsFromServer(false);

      if (!result.ok) {
        isSubmitting = false;
        submitBtn.textContent = originalText;
        updateSummary();
        return;
      }

      if (result.removedCount > 0 || selected.size === 0) {
        showAlert(takenSubmitText);
        isSubmitting = false;
        submitBtn.textContent = originalText;
        updateSummary();
        return;
      }

      // All selected seats are still available -> submit to server (DB uniq_seat is final atomic lock)
      bookingForm.submit();
    });
  }

  updateSummary();
})();
