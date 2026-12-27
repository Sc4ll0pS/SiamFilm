/**
 * SiamFilm Seat Map Interaction (Vanilla JS + fetch)
 * - Allows selecting 1 to 6 available seats
 * - Refreshes live seat availability from /api/seats.php
 */
(function () {
  const container = document.getElementById('seatMapContainer');
  if (!container) return;

  const maxSeats = parseInt(container.dataset.maxSeats || '6', 10);
  const apiUrl = container.dataset.apiUrl || '';

  const alertBox = document.getElementById('seatAlert');
  const countEl = document.getElementById('selectedCount');
  const labelsEl = document.getElementById('selectedLabels');
  const totalEl = document.getElementById('selectedTotal');
  const inputsEl = document.getElementById('selectedSeatInputs');
  const submitBtn = document.getElementById('btnSubmitBooking');
  const refreshBtn = document.getElementById('btnRefreshSeats');

  // Map<seatId, { id, label, price }>
  const selected = new Map();

  function showAlert(message) {
    if (!alertBox) return;
    alertBox.textContent = message;
    alertBox.classList.remove('d-none');
  }

  function hideAlert() {
    if (!alertBox) return;
    alertBox.classList.add('d-none');
  }

  function updateSummary() {
    const items = Array.from(selected.values());
    if (countEl) countEl.textContent = String(items.length);

    if (labelsEl) {
      labelsEl.textContent = items.length > 0
        ? items.map((s) => s.label).join(', ')
        : 'ยังไม่ได้เลือกที่นั่ง';
    }

    const total = items.reduce((sum, s) => sum + s.price, 0);
    if (totalEl) {
      totalEl.textContent = total.toLocaleString('th-TH', { maximumFractionDigits: 0 });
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
        showAlert(`เลือกที่นั่งได้สูงสุด ${maxSeats} ที่นั่งต่อการจอง`);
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
    refreshBtn.textContent = 'กำลังอัปเดต...';

    try {
      const res = await fetch(apiUrl, { headers: { Accept: 'application/json' } });
      const data = await res.json();
      if (!res.ok || !data.ok) {
        showAlert(data.error || 'ไม่สามารถอัปเดตผังที่นั่งได้');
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
        showAlert('มีที่นั่งที่คุณเลือกถูกจองไปแล้ว ระบบได้อัปเดตผังที่นั่งล่าสุดให้แล้ว');
      }
      updateSummary();
    } catch (err) {
      showAlert('ไม่สามารถเชื่อมต่อเพื่ออัปเดตผังที่นั่งได้');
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
