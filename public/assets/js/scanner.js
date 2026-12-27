/**
 * SiamFilm Staff QR Ticket Scanner (Camera + Manual input via fetch)
 */
(function () {
  const form = document.getElementById('manualScanForm');
  const codeInput = document.getElementById('ticketCodeInput');
  const resultBox = document.getElementById('scanResultBox');
  const startBtn = document.getElementById('btnStartCamera');
  const stopBtn = document.getElementById('btnStopCamera');
  const cameraStatus = document.getElementById('cameraStatus');

  if (!form || !resultBox) return;

  const ds = form.dataset;
  const apiUrl = ds.apiUrl || '';
  const csrfToken = ds.csrfToken || '';

  let html5QrCode = null;
  let isScanning = false;
  let lastCode = '';
  let lastScanAt = 0;

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function renderResult(data) {
    resultBox.classList.remove('d-none', 'border-success', 'border-danger', 'border-warning');

    let badgeClass = 'text-bg-danger';
    let borderClass = 'border-danger';
    let title = ds.invalidTitle || 'Invalid';

    if (data.ok) {
      badgeClass = 'text-bg-success';
      borderClass = 'border-success';
      title = ds.validTitle || 'Valid';
    } else if (data.state === 'already_used') {
      badgeClass = 'text-bg-warning';
      borderClass = 'border-warning';
      title = ds.usedTitle || 'Already Used';
    }

    resultBox.classList.add(borderClass);

    let detailsHtml = '';
    if (data.ticket) {
      const t = data.ticket;
      detailsHtml = `
        <hr class="my-3">
        <div class="row g-2 small">
          <div class="col-sm-6"><span class="text-secondary">${escapeHtml(ds.lblMovie)}:</span> <strong>${escapeHtml(t.movie_title)}</strong></div>
          <div class="col-sm-6"><span class="text-secondary">${escapeHtml(ds.lblHall)}:</span> <strong>${escapeHtml(t.hall_name)}</strong></div>
          <div class="col-sm-6"><span class="text-secondary">${escapeHtml(ds.lblSeats)}:</span> <strong>${escapeHtml(t.seat_labels || '-')}</strong></div>
          <div class="col-sm-6"><span class="text-secondary">${escapeHtml(ds.lblCustomer)}:</span> <strong>${escapeHtml(t.customer_name)}</strong></div>
          <div class="col-sm-6"><span class="text-secondary">${escapeHtml(ds.lblShowtime)}:</span> ${escapeHtml(t.starts_at)}</div>
          <div class="col-sm-6"><span class="text-secondary">${escapeHtml(ds.lblCode)}:</span> <span class="font-monospace">${escapeHtml(t.ticket_code)}</span></div>
        </div>
      `;
    }

    resultBox.innerHTML = `
      <div class="mb-2">
        <span class="badge ${badgeClass} rounded-pill px-3 py-2">${escapeHtml(title)}</span>
      </div>
      <div class="fw-medium">${escapeHtml(data.message || data.error || '')}</div>
      ${detailsHtml}
    `;
  }

  async function verifyCode(ticketCode) {
    const clean = ticketCode.trim();
    if (!clean) return;

    try {
      const body = new URLSearchParams();
      body.append('csrf_token', csrfToken);
      body.append('ticket_code', clean);

      const res = await fetch(apiUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-CSRF-Token': csrfToken,
          Accept: 'application/json',
        },
        body: body.toString(),
      });

      const data = await res.json();
      renderResult(data);
    } catch (err) {
      renderResult({ ok: false, message: ds.networkErr || 'Network error' });
    }
  }

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    verifyCode(codeInput.value);
  });

  if (startBtn && stopBtn) {
    startBtn.addEventListener('click', async () => {
      if (typeof Html5Qrcode === 'undefined') {
        cameraStatus.textContent = cameraStatus.dataset.errorText || '';
        return;
      }

      try {
        html5QrCode = new Html5Qrcode('qrReader');
        await html5QrCode.start(
          { facingMode: 'environment' },
          { fps: 10, qrbox: { width: 220, height: 220 } },
          (decodedText) => {
            const now = Date.now();
            if (decodedText === lastCode && now - lastScanAt < 3000) return;
            lastCode = decodedText;
            lastScanAt = now;
            codeInput.value = decodedText;
            verifyCode(decodedText);
          },
          () => {}
        );
        isScanning = true;
        startBtn.classList.add('d-none');
        stopBtn.classList.remove('d-none');
        cameraStatus.textContent = cameraStatus.dataset.activeText || '';
      } catch (err) {
        cameraStatus.textContent = cameraStatus.dataset.errorText || '';
      }
    });

    stopBtn.addEventListener('click', async () => {
      if (html5QrCode && isScanning) {
        try {
          await html5QrCode.stop();
          await html5QrCode.clear();
        } catch (err) {}
        isScanning = false;
      }
      stopBtn.classList.add('d-none');
      startBtn.classList.remove('d-none');
      cameraStatus.textContent = cameraStatus.dataset.stoppedText || '';
    });
  }
})();
