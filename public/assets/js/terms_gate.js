/**
 * Registration Terms of Service gate:
 * User must open Terms modal, scroll to the end, and tick "I accept" before submitting.
 */
(function () {
  const scrollBox = document.getElementById('termsScrollBox');
  const scrolledInput = document.getElementById('termsScrolledInput');
  const acceptCheckbox = document.getElementById('termsAccepted');
  const submitBtn = document.getElementById('btnRegisterSubmit');
  const hintEl = document.getElementById('termsStatusHint');
  const modalStatus = document.getElementById('modalScrollStatus');
  const modalEl = document.getElementById('termsModal');

  if (!scrollBox || !acceptCheckbox || !submitBtn || !scrolledInput) return;

  // Ensure modal sits directly under <body> so it is always above Bootstrap's backdrop
  if (modalEl && modalEl.parentNode !== document.body) {
    document.body.appendChild(modalEl);
  }

  let hasScrolledToEnd = false;

  function unlockAcceptance() {
    if (hasScrolledToEnd) return;
    hasScrolledToEnd = true;
    scrolledInput.value = '1';
    acceptCheckbox.disabled = false;

    if (hintEl && hintEl.dataset.okText) {
      hintEl.textContent = hintEl.dataset.okText;
      hintEl.classList.remove('text-secondary');
      hintEl.classList.add('text-success');
    }
    if (modalStatus && modalStatus.dataset.okText) {
      modalStatus.textContent = modalStatus.dataset.okText;
      modalStatus.classList.remove('text-secondary');
      modalStatus.classList.add('text-success');
    }
  }

  function checkScrollPosition() {
    const threshold = 12;
    if (scrollBox.scrollTop + scrollBox.clientHeight >= scrollBox.scrollHeight - threshold) {
      unlockAcceptance();
    }
  }

  scrollBox.addEventListener('scroll', checkScrollPosition);

  // If content fits without scrolling on very large screens, check after modal opens
  if (modalEl) {
    modalEl.addEventListener('shown.bs.modal', () => {
      checkScrollPosition();
    });
  }

  acceptCheckbox.addEventListener('change', () => {
    submitBtn.disabled = !(hasScrolledToEnd && acceptCheckbox.checked);
  });
})();
