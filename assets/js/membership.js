// ================================================================
// Vehicle For You — Membership Page JS
// ================================================================
(function () {
  'use strict';

  // ---- Minimal self-contained toast (membership.php doesn't load app.js) ----
  let toastEl = document.getElementById('toast');
  if (!toastEl) {
    toastEl = document.createElement('div');
    toastEl.id = 'toast';
    toastEl.className = 'toast';
    toastEl.style.cssText = 'position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(20px);' +
      'background:#111827;color:#fff;padding:12px 20px;border-radius:10px;font-size:14px;font-weight:600;' +
      'opacity:0;pointer-events:none;transition:all .25s ease;z-index:1100;box-shadow:0 8px 24px rgba(0,0,0,.2);';
    document.body.appendChild(toastEl);
  }
  function showToast(msg, type) {
    toastEl.textContent = msg;
    toastEl.style.background = type === 'error' ? '#dc2626' : '#16a34a';
    toastEl.style.opacity = '1';
    toastEl.style.transform = 'translateX(-50%) translateY(0)';
    clearTimeout(toastEl._timer);
    toastEl._timer = setTimeout(() => {
      toastEl.style.opacity = '0';
      toastEl.style.transform = 'translateX(-50%) translateY(20px)';
    }, 3200);
  }

  // ---- Countdown timer ----
  const timerEl = document.getElementById('membershipTimer');
  if (timerEl) {
    const expiresAt = new Date(timerEl.dataset.expires).getTime();
    const dEl = document.getElementById('timerDays');
    const hEl = document.getElementById('timerHours');
    const mEl = document.getElementById('timerMinutes');
    const sEl = document.getElementById('timerSeconds');

    function tick() {
      const diff = expiresAt - Date.now();
      if (diff <= 0) {
        [dEl, hEl, mEl, sEl].forEach(el => { if (el) el.textContent = '0'; });
        clearInterval(timerHandle);
        return;
      }
      const days = Math.floor(diff / 86400000);
      const hours = Math.floor((diff % 86400000) / 3600000);
      const minutes = Math.floor((diff % 3600000) / 60000);
      const seconds = Math.floor((diff % 60000) / 1000);
      if (dEl) dEl.textContent = days;
      if (hEl) hEl.textContent = String(hours).padStart(2, '0');
      if (mEl) mEl.textContent = String(minutes).padStart(2, '0');
      if (sEl) sEl.textContent = String(seconds).padStart(2, '0');
    }
    tick();
    const timerHandle = setInterval(tick, 1000);
  }

  // ---- Purchase modal ----
  const overlay = document.getElementById('membershipModalOverlay');
  const modalTitle = document.getElementById('membershipModalTitle');
  const modalPrice = document.getElementById('membershipModalPrice');
  const payCOD = document.getElementById('mPayCOD');
  const payUPI = document.getElementById('mPayUPI');
  const upiPayBox = document.getElementById('mUpiPayBox');
  const transactionIdEl = document.getElementById('mTransactionId');
  const txnError = document.getElementById('mUpiTxnError');
  const btnCancel = document.getElementById('mModalCancel');
  const btnConfirm = document.getElementById('mModalConfirm');

  let selectedPlanId = null;

  function toggleUpiBox() {
    if (upiPayBox) upiPayBox.style.display = (payUPI && payUPI.checked) ? 'block' : 'none';
    if (txnError) txnError.style.display = 'none';
  }
  payCOD?.addEventListener('change', toggleUpiBox);
  payUPI?.addEventListener('change', toggleUpiBox);

  document.querySelectorAll('.btn-buy-membership').forEach(btn => {
    btn.addEventListener('click', () => {
      if (btn.disabled) return;
      selectedPlanId = btn.dataset.planId;
      if (modalTitle) modalTitle.textContent = 'Buy ' + btn.dataset.planName;
      if (modalPrice) modalPrice.textContent = '₹' + Number(btn.dataset.price).toLocaleString('en-IN') + ' one-time payment';
      if (transactionIdEl) transactionIdEl.value = '';
      if (payUPI) payUPI.checked = true;
      toggleUpiBox();
      overlay?.classList.add('is-open');
    });
  });

  btnCancel?.addEventListener('click', () => overlay?.classList.remove('is-open'));
  overlay?.addEventListener('click', (e) => { if (e.target === overlay) overlay.classList.remove('is-open'); });

  btnConfirm?.addEventListener('click', () => {
    if (!selectedPlanId) return;
    const paymentMethod = payUPI && payUPI.checked ? 'UPI' : 'COD';
    let transactionId = '';

    if (paymentMethod === 'UPI') {
      transactionId = (transactionIdEl?.value || '').trim();
      if (transactionId.length < 4) {
        if (txnError) {
          txnError.textContent = 'Please enter a valid UPI transaction ID (min 4 characters).';
          txnError.style.display = 'block';
        }
        transactionIdEl?.focus();
        return;
      }
    }

    btnConfirm.disabled = true;
    btnConfirm.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Processing…';

    const params = `plan_id=${encodeURIComponent(selectedPlanId)}&confirm=1&payment_method=${encodeURIComponent(paymentMethod)}` +
      (paymentMethod === 'UPI' ? `&transaction_id=${encodeURIComponent(transactionId)}` : '');

    fetch(`ajax/membership.php?${params}`)
      .then(r => r.json())
      .then(data => {
        btnConfirm.disabled = false;
        btnConfirm.innerHTML = '<i class="fa-solid fa-check"></i> Confirm Purchase';
        if (data.error) {
          showToast(data.message || data.error, 'error');
          return;
        }
        overlay?.classList.remove('is-open');
        showToast(
          paymentMethod === 'UPI'
            ? 'Membership purchased! Awaiting UPI payment verification. 🎉'
            : 'Membership purchased! Pay cash when confirmed. 🎉',
          'success'
        );
        setTimeout(() => window.location.reload(), 1200);
      })
      .catch(() => {
        btnConfirm.disabled = false;
        btnConfirm.innerHTML = '<i class="fa-solid fa-check"></i> Confirm Purchase';
        showToast('Purchase failed. Please try again.', 'error');
      });
  });

})();
