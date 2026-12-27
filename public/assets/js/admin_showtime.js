/**
 * Admin Showtime form helper:
 * Greys out & disables VIP and Sofa price inputs when a Standard-only hall (e.g. 4DXS) is selected.
 */
(function () {
  const hallSelect = document.getElementById('hallId');
  const vipInput = document.getElementById('priceVip');
  const sofaInput = document.getElementById('priceSofa');

  if (!hallSelect || !vipInput || !sofaInput) return;

  function setFieldEnabled(input, enabled, defaultVal) {
    if (enabled) {
      input.disabled = false;
      input.required = true;
      input.classList.remove('sf-input-disabled');
      if (input.value === '' || parseFloat(input.value) <= 0) {
        input.value = defaultVal;
      }
    } else {
      input.disabled = true;
      input.required = false;
      input.value = '';
      input.placeholder = '—';
      input.classList.add('sf-input-disabled');
    }
  }

  function syncPricingFields() {
    const opt = hallSelect.options[hallSelect.selectedIndex];
    if (!opt || !opt.value) {
      setFieldEnabled(vipInput, true, '280');
      setFieldEnabled(sofaInput, true, '600');
      return;
    }

    const hasVip = opt.dataset.hasVip === '1';
    const hasSofa = opt.dataset.hasSofa === '1';

    setFieldEnabled(vipInput, hasVip, '280');
    setFieldEnabled(sofaInput, hasSofa, '600');
  }

  hallSelect.addEventListener('change', syncPricingFields);
  syncPricingFields();
})();
