// ================================================================
// Vehicle For You — Main App JS (User Side)
// ================================================================
(function () {
  'use strict';

  // ---- Toast Notification ----
  const toastEl = document.getElementById('toast');
  function showToast(msg, type = '') {
    toastEl.textContent = msg;
    toastEl.className = 'toast is-visible' + (type ? ' toast--' + type : '');
    clearTimeout(toastEl._timer);
    toastEl._timer = setTimeout(() => { toastEl.className = 'toast'; }, 3200);
  }

  // ---- Navbar toggle (mobile) ----
  const navToggle = document.getElementById('navToggle');
  const navLinks = document.getElementById('navLinks');
  if (navToggle && navLinks) {
    navToggle.addEventListener('click', () => {
      navLinks.classList.toggle('is-open');
    });
  }

  // ---- Logout ----
  const logoutBtn = document.getElementById('logoutBtn');
  if (logoutBtn) {
    logoutBtn.addEventListener('click', (e) => {
      e.preventDefault();
      fetch('ajax/auth.php', {
        method: 'POST',
        body: new URLSearchParams({ action: 'logout' }),
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
      }).then(() => { window.location.href = 'index.php'; });
    });
  }

  // ---- Filter form: auto-submit on dropdown change ----
  document.querySelectorAll('.filter-bar__select').forEach(sel => {
    sel.addEventListener('change', () => document.getElementById('filterForm')?.submit());
  });

  // ---- Hero slider ----
  document.addEventListener('DOMContentLoaded', function () {
    const heroSlider = document.getElementById('heroSlider');
    if (!heroSlider) return;

    const slides = Array.from(heroSlider.querySelectorAll('.hero__slide'));
    const copies = Array.from(document.querySelectorAll('.hero__copy'));
    const dots = Array.from(document.querySelectorAll('.hero__dot'));
    const prevBtn = document.getElementById('heroPrev');
    const nextBtn = document.getElementById('heroNext');

    if (slides.length === 0) return;

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let activeIndex = Math.max(0, slides.findIndex(s => s.classList.contains('is-active')));
    let sliderTimer = null;

    function showSlide(index) {
      activeIndex = (index + slides.length) % slides.length;

      slides.forEach((slide, i) => {
        const isActive = i === activeIndex;
        slide.classList.toggle('is-active', isActive);
        slide.setAttribute('aria-hidden', isActive ? 'false' : 'true');
      });

      copies.forEach((copy, i) => {
        copy.classList.toggle('is-active', i === activeIndex);
      });

      dots.forEach((dot, i) => {
        dot.classList.toggle('is-active', i === activeIndex);
      });
    }

    function startSlider() {
      if (reduceMotion || slides.length < 2) return;
      stopSlider();
      sliderTimer = setInterval(() => showSlide(activeIndex + 1), 5500);
    }

    function stopSlider() {
      if (sliderTimer) {
        clearInterval(sliderTimer);
        sliderTimer = null;
      }
    }

    prevBtn?.addEventListener('click', () => { showSlide(activeIndex - 1); startSlider(); });
    nextBtn?.addEventListener('click', () => { showSlide(activeIndex + 1); startSlider(); });

    dots.forEach((dot) => {
      dot.addEventListener('click', () => {
        const targetIndex = parseInt(dot.getAttribute('data-dot-index'), 10);
        showSlide(targetIndex);
        startSlider();
      });
    });

    heroSlider.addEventListener('mouseenter', stopSlider);
    heroSlider.addEventListener('mouseleave', startSlider);

    showSlide(activeIndex);
    startSlider();
  });

  // ---- Booking Modal ----
  const overlay = document.getElementById('modalOverlay');
  if (!overlay) return;

  const modalTitle = document.getElementById('modalTitle');
  const modalTier = document.getElementById('modalTier');
  const modalLoc = document.getElementById('modalLocation');
  const modalVehicleImage = document.getElementById('modalVehicleImage');
  const modalVehiclePlaceholder = document.getElementById('modalVehiclePlaceholder');
  const modalRegNumber = document.getElementById('modalRegNumber');
  const modalDescription = document.getElementById('modalDescription');
  const modalTierLabel = document.getElementById('modalTierLabel');
  const modalLocationLabel = document.getElementById('modalLocationLabel');
  const pickupDateTimeEl = document.getElementById('pickupDateTime');
  const dayCountEl = document.getElementById('dayCount');
  const dayMinusBtn = document.getElementById('dayMinus');
  const dayPlusBtn = document.getElementById('dayPlus');
  const hourCountEl = document.getElementById('hourCount');
  const hourMinusBtn = document.getElementById('hourMinus');
  const hourPlusBtn = document.getElementById('hourPlus');
  const minuteCountEl = document.getElementById('minuteCount');
  const minuteMinusBtn = document.getElementById('minuteMinus');
  const minutePlusBtn = document.getElementById('minutePlus');

  const receiptEl = document.getElementById('receipt');
  const rRentPerDay = document.getElementById('rRentPerDay');
  const rPickup = document.getElementById('rPickup');
  const rReturn = document.getElementById('rReturn');
  const rDaysLabel = document.getElementById('rDaysLabel');
  const rTotal = document.getElementById('rTotal');
  const rFinal = document.getElementById('rFinal');
  const rGps = document.getElementById('rGps');
  const rGpsText = document.getElementById('rGpsText');
  const btnConfirm = document.getElementById('btnConfirm');
  const btnDone = document.getElementById('btnDone');
  const modalSuccess = document.getElementById('modalSuccess');
  const modalClose = document.getElementById('modalClose');
  const bookingForm = document.getElementById('bookingForm');
  const loginNotice = document.getElementById('loginNotice');
  const payCOD = document.getElementById('payCOD');
  const payUPI = document.getElementById('payUPI');
  const upiPayBox = document.getElementById('upiPayBox');
  const upiTransactionId = document.getElementById('upiTransactionId');
  const upiTxnError = document.getElementById('upiTxnError');

  function toggleUpiBox() {
    if (upiPayBox) upiPayBox.style.display = (payUPI && payUPI.checked) ? 'block' : 'none';
    if (upiTxnError) upiTxnError.style.display = 'none';
  }
  payCOD?.addEventListener('change', toggleUpiBox);
  payUPI?.addEventListener('change', toggleUpiBox);

  let currentVehicleId = null;
  let currentDays = 1;
  let currentHours = 0;
  let currentMinutes = 0;

  function formatDateTimeForInput(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');
    return `${year}-${month}-${day}T${hours}:${minutes}`;
  }

  function getDefaultPickupValue() {
    const defaultPickup = new Date();
    defaultPickup.setMinutes(defaultPickup.getMinutes() + 60);
    defaultPickup.setSeconds(0, 0);
    return formatDateTimeForInput(defaultPickup);
  }

  function formatINR(n) {
    return '₹' + Number(n).toLocaleString('en-IN');
  }

  let appliedCouponCode = '';

  function fetchReceipt() {
    if (!currentVehicleId || !pickupDateTimeEl?.value) return;
    const pickupDatetime = encodeURIComponent(pickupDateTimeEl.value);
    const couponParam = appliedCouponCode ? `&coupon_code=${encodeURIComponent(appliedCouponCode)}` : '';
    fetch(`ajax/book.php?id=${currentVehicleId}&days=${currentDays}&hours=${currentHours}&minutes=${currentMinutes}&pickup_datetime=${pickupDatetime}${couponParam}`)
      .then(r => r.json())
      .then(data => {
        if (data.error === 'not_logged_in') return; // handled by loginNotice
        if (data.error) { showToast(data.error, 'error'); return; }
        if (rPickup) rPickup.textContent = data.pickupLabel || pickupDateTimeEl.value.replace('T', ' ');
        if (rReturn) rReturn.textContent = data.returnLabel || 'Select time';
        rRentPerDay.textContent = formatINR(data.rentPerDay);

        let parts = [];
        if (data.days > 0) parts.push(`${data.days} day${data.days > 1 ? 's' : ''}`);
        if (data.hours > 0) parts.push(`${data.hours} hr${data.hours > 1 ? 's' : ''}`);
        if (data.minutes > 0) parts.push(`${data.minutes} min${data.minutes > 1 ? 's' : ''}`);
        let durationText = parts.join(', ') || '0 mins';

        rDaysLabel.textContent = `Total for ${durationText}`;
        rTotal.textContent = formatINR(data.total);
        rFinal.textContent = formatINR(data.final);

        const rDiscountRow = document.getElementById('rDiscountRow');
        const rDiscountPct = document.getElementById('rDiscountPct');
        const rDiscountLabel = document.getElementById('rDiscountLabel');
        if (rDiscountRow && rDiscountPct) {
          if (data.discountPct > 0) {
            rDiscountRow.style.display = '';
            rDiscountPct.textContent = `${data.discountPct}% Off`;
            if (rDiscountLabel) {
              rDiscountLabel.textContent = (data.coupon && data.coupon.valid && data.coupon.discountPct === data.discountPct)
                ? 'Coupon Discount'
                : 'Membership Discount';
            }
          } else {
            rDiscountRow.style.display = 'none';
          }
        }

        // Coupon feedback message
        const couponMsg = document.getElementById('couponMessage');
        if (couponMsg) {
          if (data.coupon) {
            couponMsg.style.display = 'block';
            couponMsg.textContent = data.coupon.message;
            couponMsg.style.color = data.coupon.valid ? '#16a34a' : '#dc2626';
          } else {
            couponMsg.style.display = 'none';
          }
        }

        if (data.hasGps) {
          rGps.classList.remove('is-unavailable');
          rGpsText.textContent = data.gpsText;
        } else {
          rGps.classList.add('is-unavailable');
          rGpsText.textContent = data.gpsText;
        }
      })
      .catch(() => showToast('Could not load price.', 'error'));
  }

  function openModal(btn) {
    currentVehicleId = btn.dataset.id;
    currentDays = 1;
    currentHours = 0;
    currentMinutes = 0;
    if (pickupDateTimeEl) {
      pickupDateTimeEl.value = getDefaultPickupValue();
      pickupDateTimeEl.min = getDefaultPickupValue();
    }
    if (dayCountEl) dayCountEl.textContent = 1;
    if (hourCountEl) hourCountEl.textContent = 0;
    if (minuteCountEl) minuteCountEl.textContent = 0;
    if (payCOD) payCOD.checked = true;
    if (upiTransactionId) upiTransactionId.value = '';
    toggleUpiBox();

    appliedCouponCode = '';
    const couponInputEl = document.getElementById('couponInput');
    const couponMsgEl = document.getElementById('couponMessage');
    if (couponInputEl) couponInputEl.value = '';
    if (couponMsgEl) couponMsgEl.style.display = 'none';

    modalTitle.textContent = btn.dataset.name;
    modalTier.textContent = `${btn.dataset.tier} · ${btn.dataset.type}`;
    if (modalTierLabel) modalTierLabel.textContent = `${btn.dataset.tier} · ${btn.dataset.type}`;
    if (modalLocationLabel) modalLocationLabel.textContent = btn.dataset.location || '—';
    if (modalRegNumber) modalRegNumber.textContent = btn.dataset.rate ? `₹${Number(btn.dataset.rate).toLocaleString('en-IN')}/day` : 'Registration pending';
    if (modalDescription) modalDescription.textContent = btn.dataset.description || 'Choose a pickup time and rental duration to continue.';
    if (modalLoc && btn.dataset.location) {
      modalLoc.innerHTML = `<i class="fa-solid fa-location-dot"></i> ${btn.dataset.location}`;
    }
    if (modalVehicleImage && modalVehiclePlaceholder) {
      const imagePath = btn.dataset.image || '';
      if (imagePath) {
        modalVehicleImage.src = imagePath;
        modalVehicleImage.alt = btn.dataset.name || 'Vehicle preview';
        modalVehicleImage.style.display = 'block';
        modalVehiclePlaceholder.style.display = 'none';
      } else {
        modalVehicleImage.removeAttribute('src');
        modalVehicleImage.style.display = 'none';
        modalVehiclePlaceholder.style.display = 'flex';
      }
    }

    // Gallery thumbnail strip (cover photo + any additional gallery photos)
    const galleryStrip = document.getElementById('modalGalleryStrip');
    if (galleryStrip) {
      galleryStrip.innerHTML = '';
      let galleryImages = [];
      try { galleryImages = JSON.parse(btn.dataset.gallery || '[]'); } catch { galleryImages = []; }
      const allImages = [btn.dataset.image, ...galleryImages].filter(Boolean);

      if (allImages.length > 1) {
        galleryStrip.style.display = 'flex';
        allImages.forEach((src, idx) => {
          const thumb = document.createElement('img');
          thumb.src = src;
          thumb.style.cssText = `width:52px;height:52px;object-fit:cover;border-radius:8px;cursor:pointer;flex-shrink:0;border:2px solid ${idx === 0 ? '#f59e0b' : 'transparent'};`;
          thumb.addEventListener('click', () => {
            if (modalVehicleImage) modalVehicleImage.src = src;
            galleryStrip.querySelectorAll('img').forEach(t => t.style.borderColor = 'transparent');
            thumb.style.borderColor = '#f59e0b';
          });
          galleryStrip.appendChild(thumb);
        });
      } else {
        galleryStrip.style.display = 'none';
      }
    }

    // Reset state
    if (modalSuccess) modalSuccess.classList.remove('is-visible');
    if (bookingForm) bookingForm.style.display = '';
    if (btnConfirm) {
      btnConfirm.disabled = false;
      btnConfirm.innerHTML = '<i class="fa-solid fa-check"></i> Confirm Booking';
    }

    overlay.classList.add('is-open');
    document.body.style.overflow = 'hidden';

    if (bookingForm && bookingForm.style.display !== 'none') fetchReceipt();
  }

  function closeModal() {
    overlay.classList.remove('is-open');
    document.body.style.overflow = '';
  }

  document.addEventListener('click', (event) => {
    const bookBtn = event.target.closest('.btn-book');
    if (bookBtn) {
      openModal(bookBtn);
    }
  });

  pickupDateTimeEl?.addEventListener('change', fetchReceipt);
  pickupDateTimeEl?.addEventListener('input', fetchReceipt);

  modalClose?.addEventListener('click', closeModal);
  overlay.addEventListener('click', e => { if (e.target === overlay) closeModal(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });

  dayMinusBtn?.addEventListener('click', () => {
    if (currentDays > 0) {
      if (currentDays === 1 && currentHours === 0 && currentMinutes === 0) return;
      currentDays--;
      dayCountEl.textContent = currentDays;
      fetchReceipt();
    }
  });
  dayPlusBtn?.addEventListener('click', () => {
    if (currentDays < 30) { currentDays++; dayCountEl.textContent = currentDays; fetchReceipt(); }
  });

  hourMinusBtn?.addEventListener('click', () => {
    if (currentHours > 0) {
      if (currentDays === 0 && currentHours === 1 && currentMinutes === 0) return;
      currentHours--;
      hourCountEl.textContent = currentHours;
      fetchReceipt();
    }
  });
  hourPlusBtn?.addEventListener('click', () => {
    if (currentHours < 23) { currentHours++; hourCountEl.textContent = currentHours; fetchReceipt(); }
  });

  minuteMinusBtn?.addEventListener('click', () => {
    if (currentMinutes > 0) {
      if (currentDays === 0 && currentHours === 0 && currentMinutes === 5) return;
      currentMinutes -= 5;
      minuteCountEl.textContent = currentMinutes;
      fetchReceipt();
    }
  });
  minutePlusBtn?.addEventListener('click', () => {
    if (currentMinutes < 55) { currentMinutes += 5; minuteCountEl.textContent = currentMinutes; fetchReceipt(); }
  });

  btnConfirm?.addEventListener('click', () => {
    const paymentMethod = payUPI && payUPI.checked ? 'UPI' : 'COD';
    let transactionId = '';

    if (paymentMethod === 'UPI') {
      transactionId = (upiTransactionId?.value || '').trim();
      if (transactionId.length < 4) {
        if (upiTxnError) {
          upiTxnError.textContent = 'Please enter a valid UPI transaction ID (min 4 characters).';
          upiTxnError.style.display = 'block';
        }
        upiTransactionId?.focus();
        return;
      }
    }

    btnConfirm.disabled = true;
    btnConfirm.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Confirming…';

    const pickupDatetime = encodeURIComponent(pickupDateTimeEl?.value || '');
    const paymentParams = `&payment_method=${encodeURIComponent(paymentMethod)}` +
      (paymentMethod === 'UPI' ? `&transaction_id=${encodeURIComponent(transactionId)}` : '') +
      (appliedCouponCode ? `&coupon_code=${encodeURIComponent(appliedCouponCode)}` : '');

    fetch(`ajax/book.php?id=${currentVehicleId}&days=${currentDays}&hours=${currentHours}&minutes=${currentMinutes}&pickup_datetime=${pickupDatetime}&confirm=1${paymentParams}`)
      .then(r => r.json())
      .then(data => {
        if (data.error) {
          showToast(data.message || data.error, 'error');
          btnConfirm.disabled = false;
          btnConfirm.innerHTML = '<i class="fa-solid fa-check"></i> Confirm Booking';
          return;
        }
        if (bookingForm) bookingForm.style.display = 'none';
        if (modalSuccess) modalSuccess.classList.add('is-visible');
        const successMsg = paymentMethod === 'UPI'
          ? 'Booking confirmed! Your UPI payment is awaiting verification. 🎉'
          : 'Booking confirmed! Pay cash at pickup. 🎉';
        showToast(successMsg, 'success');
      })
      .catch(() => {
        showToast('Booking failed. Please try again.', 'error');
        btnConfirm.disabled = false;
        btnConfirm.innerHTML = '<i class="fa-solid fa-check"></i> Confirm Booking';
      });
  });

  btnDone?.addEventListener('click', closeModal);

  // ---- Coupon apply ----
  document.getElementById('btnApplyCoupon')?.addEventListener('click', () => {
    const input = document.getElementById('couponInput');
    const code = (input?.value || '').trim();
    if (!code) {
      showToast('Please enter a coupon code first.', 'error');
      return;
    }
    appliedCouponCode = code;
    fetchReceipt();
  });

  // ---- Wishlist toggle ----
  document.querySelectorAll('.btn-wishlist').forEach(btn => {
    btn.addEventListener('click', (e) => {
      e.stopPropagation();
      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const icon = btn.querySelector('i');

      fetch('ajax/wishlist.php', {
        method: 'POST',
        body: new URLSearchParams({
          vehicle_id: btn.dataset.vehicleId,
          csrf_token: csrfMeta ? csrfMeta.content : ''
        }),
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
      })
        .then(r => r.json())
        .then(data => {
          if (data.error === 'not_logged_in') {
            showToast('Please log in to save favorites.', 'error');
            return;
          }
          if (data.error) {
            showToast(data.error, 'error');
            return;
          }
          if (data.wishlisted) {
            icon.classList.remove('fa-regular');
            icon.classList.add('fa-solid');
            icon.style.color = '#ef4444';
            btn.title = 'Remove from wishlist';
            showToast('Added to wishlist ❤️', 'success');
          } else {
            icon.classList.remove('fa-solid');
            icon.classList.add('fa-regular');
            icon.style.color = '#94a3b8';
            btn.title = 'Add to wishlist';
            showToast('Removed from wishlist', 'success');
          }
        })
        .catch(() => showToast('Something went wrong. Please try again.', 'error'));
    });
  });

})();
