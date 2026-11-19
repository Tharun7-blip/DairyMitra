/* ==========================================================================
   DairyMitra — Manual Milk Slip (FREE) & OCR Slip Scanning (PREMIUM-ONLY)
   ========================================================================== */
(function () {
  'use strict';

  let editingSlipId = null;
  let loadedSlips = [];

  async function initManualSlipPage() {
    const session = await DM_APP.initProtectedPage('manual-slip', 'Manual Milk Slip Entry');
    if (!session) return;

    const form = document.getElementById('manual-slip-form');
    const filterForm = document.getElementById('slip-filter-form');
    const calcEl = document.getElementById('slip-calc-total');
    const cancelBtn = document.getElementById('slip-cancel-edit');

    if (form && form.slip_date && !form.slip_date.value) {
      form.slip_date.value = DM_FMT.todayISO();
    }

    function updateCalc() {
      if (!form || !calcEl) return;
      const qty = parseFloat(form.quantity_litres.value) || 0;
      const rate = parseFloat(form.rate_per_litre.value) || 0;
      calcEl.textContent = DM_FMT.formatINR(qty * rate);
    }

    if (form) {
      form.quantity_litres.addEventListener('input', updateCalc);
      form.rate_per_litre.addEventListener('input', updateCalc);
      updateCalc();
    }

    function resetSlipForm() {
      editingSlipId = null;
      if (form) {
        form.reset();
        form.slip_date.value = DM_FMT.todayISO();
        updateCalc();
      }
      const title = document.getElementById('slip-form-title');
      const btn = document.getElementById('slip-submit-btn');
      if (title) title.textContent = 'Enter Milk Slip Manually (FREE)';
      if (btn) btn.textContent = 'Save Manual Milk Slip';
      if (cancelBtn) cancelBtn.classList.add('hidden');
    }

    if (cancelBtn) cancelBtn.addEventListener('click', resetSlipForm);

    async function loadSlips() {
      const tbody = document.getElementById('slips-tbody');
      if (tbody) tbody.innerHTML = '<tr><td colspan="8" class="loading-state">Loading milk slips...</td></tr>';

      const params = new URLSearchParams();
      if (filterForm) {
        if (filterForm.session.value) params.set('session', filterForm.session.value);
        if (filterForm.from_date.value) params.set('from_date', filterForm.from_date.value);
        if (filterForm.to_date.value) params.set('to_date', filterForm.to_date.value);
        if (filterForm.search.value.trim()) params.set('search', filterForm.search.value.trim());
      }

      const res = await DM_API.get('/slips' + (params.toString() ? `?${params.toString()}` : ''));
      if (!res.ok) {
        DM_UI.showAlert('slip-alert', res.message, 'error');
        return;
      }

      loadedSlips = res.data.slips || [];
      if (!loadedSlips.length) {
        if (tbody) tbody.innerHTML = '<tr><td colspan="8" class="empty-state">No milk slips recorded yet.</td></tr>';
        return;
      }

      const isDemo = session.isDemo;
      if (tbody) {
        tbody.innerHTML = loadedSlips
          .map(
            (s) => `
          <tr>
            <td>${DM_FMT.formatIndianDate(s.slip_date)}</td>
            <td><span class="badge ${s.session === 'morning' ? 'badge-green' : 'badge-blue'}">${DM_FMT.escapeHtml(s.session)}</span></td>
            <td><span class="badge ${s.entry_type === 'manual' ? 'badge-green' : 'badge-amber'}">${DM_FMT.escapeHtml(String(s.entry_type || 'manual').toUpperCase())}</span></td>
            <td class="num">${DM_FMT.formatLitres(s.quantity_litres)}</td>
            <td class="num">${s.fat_percentage !== null ? Number(s.fat_percentage).toFixed(1) + '%' : '-'} / ${s.snf_percentage !== null ? Number(s.snf_percentage).toFixed(1) + '%' : '-'}</td>
            <td class="num">${DM_FMT.formatINR(s.rate_per_litre)}</td>
            <td class="num"><strong>${DM_FMT.formatINR(s.total_amount)}</strong></td>
            <td>
              <div class="inline-actions">
                <button type="button" class="btn btn-outline btn-sm" data-edit-slip="${s.id}" data-requires-write="true" ${isDemo ? 'disabled' : ''}>Edit</button>
                <button type="button" class="btn btn-danger btn-sm" data-del-slip="${s.id}" data-requires-write="true" ${isDemo ? 'disabled' : ''}>Delete</button>
              </div>
            </td>
          </tr>
        `
          )
          .join('');

        tbody.querySelectorAll('[data-edit-slip]').forEach((btn) => {
          btn.addEventListener('click', () => {
            const id = Number(btn.getAttribute('data-edit-slip'));
            const slip = loadedSlips.find((x) => x.id === id);
            if (!slip || !form) return;
            editingSlipId = id;
            form.slip_date.value = slip.slip_date;
            form.session.value = slip.session;
            form.quantity_litres.value = slip.quantity_litres;
            form.fat_percentage.value = slip.fat_percentage !== null ? slip.fat_percentage : '';
            form.snf_percentage.value = slip.snf_percentage !== null ? slip.snf_percentage : '';
            form.rate_per_litre.value = slip.rate_per_litre;
            form.notes.value = slip.notes || '';
            updateCalc();
            const title = document.getElementById('slip-form-title');
            const submitBtn = document.getElementById('slip-submit-btn');
            if (title) title.textContent = `Edit Milk Slip #${id}`;
            if (submitBtn) submitBtn.textContent = 'Update Milk Slip';
            if (cancelBtn) cancelBtn.classList.remove('hidden');
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
          });
        });

        tbody.querySelectorAll('[data-del-slip]').forEach((btn) => {
          btn.addEventListener('click', async () => {
            const id = Number(btn.getAttribute('data-del-slip'));
            if (!window.confirm('Delete this milk slip from history?')) return;
            const res = await DM_API.del(`/slips/${id}`);
            if (!res.ok) {
              DM_UI.showToast(res.message, 'error');
              return;
            }
            DM_UI.showToast('Milk slip deleted.', 'success');
            if (editingSlipId === id) resetSlipForm();
            await loadSlips();
          });
        });
      }
    }

    if (form) {
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(form);
        DM_UI.showAlert('slip-alert', '');
        const btn = document.getElementById('slip-submit-btn');
        btn.disabled = true;

        const payload = {
          slip_date: form.slip_date.value,
          session: form.session.value,
          quantity_litres: form.quantity_litres.value,
          fat_percentage: form.fat_percentage.value !== '' ? form.fat_percentage.value : null,
          snf_percentage: form.snf_percentage.value !== '' ? form.snf_percentage.value : null,
          rate_per_litre: form.rate_per_litre.value,
          notes: form.notes.value.trim(),
        };

        const res = editingSlipId
          ? await DM_API.put(`/slips/${editingSlipId}`, payload)
          : await DM_API.post('/slips/manual', payload);

        btn.disabled = session.isDemo;

        if (!res.ok) {
          DM_UI.applyFieldErrors(form, res.errors);
          DM_UI.showAlert('slip-alert', res.message, res.status === 403 ? 'warning' : 'error');
          return;
        }

        DM_UI.showToast(editingSlipId ? 'Milk slip updated.' : 'Manual milk slip saved!', 'success');
        resetSlipForm();
        await loadSlips();
      });
    }

    if (filterForm) {
      filterForm.addEventListener('submit', (e) => {
        e.preventDefault();
        loadSlips();
      });
      const resetBtn = document.getElementById('slip-filter-reset');
      if (resetBtn) {
        resetBtn.addEventListener('click', () => {
          filterForm.reset();
          loadSlips();
        });
      }
    }

    await loadSlips();
  }

  async function initScanSlipPage() {
    const session = await DM_APP.initProtectedPage('scan-slip', 'OCR Milk Slip Scanning');
    if (!session) return;

    const isPremium = Boolean(session.subscription && session.subscription.is_premium);
    const gateNotice = document.getElementById('ocr-premium-gate');
    const fileInput = document.getElementById('ocr-file-input');
    const previewImg = document.getElementById('ocr-preview-img');
    const scanForm = document.getElementById('ocr-scan-form');
    const scanBtn = document.getElementById('ocr-scan-btn');
    const reviewSection = document.getElementById('ocr-review-section');
    const reviewForm = document.getElementById('ocr-review-form');

    if (gateNotice) {
      if (session.isDemo) {
        gateNotice.className = 'alert alert-warning';
        gateNotice.textContent = DM_CONFIG.DEMO_RESTRICTION_MESSAGE + ' OCR slip scanning is a Premium-only feature.';
        gateNotice.classList.remove('hidden');
      } else if (!isPremium) {
        gateNotice.className = 'alert alert-warning';
        gateNotice.innerHTML = `
          <div>
            <strong>Premium Subscription Required:</strong> Automated OCR milk slip scanning is available only on Premium plans (enforced by the server).
            <a href="manual-slip.html"><strong>Use Free Manual Milk Slip Entry</strong></a> or <a href="subscription.html"><strong>View Premium Plans</strong></a>.
          </div>
        `;
        gateNotice.classList.remove('hidden');
      } else {
        gateNotice.className = 'alert alert-success';
        gateNotice.textContent = 'Premium plan active. Upload a clear photo of your dairy milk slip to extract values for review.';
        gateNotice.classList.remove('hidden');
      }
    }

    if (fileInput && previewImg) {
      fileInput.addEventListener('change', () => {
        const file = fileInput.files && fileInput.files[0];
        if (!file) {
          previewImg.classList.add('hidden');
          previewImg.removeAttribute('src');
          return;
        }
        const reader = new FileReader();
        reader.onload = (ev) => {
          previewImg.src = String(ev.target.result || '');
          previewImg.classList.remove('hidden');
        };
        reader.readAsDataURL(file);
      });
    }

    if (scanForm) {
      scanForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.showAlert('ocr-alert', '');

        const file = fileInput && fileInput.files ? fileInput.files[0] : null;
        if (!file) {
          DM_UI.showAlert('ocr-alert', 'Please select a JPG, PNG, or WEBP milk slip image first.', 'error');
          return;
        }

        const fd = new FormData();
        fd.append('slip_image', file);

        scanBtn.disabled = true;
        scanBtn.textContent = 'Scanning slip...';

        const res = await DM_API.post('/slips/ocr', fd);

        scanBtn.disabled = session.isDemo;
        scanBtn.textContent = 'Scan Slip with OCR';

        if (!res.ok) {
          // Honest error display (never pretend OCR succeeded)
          const alertType = res.status === 403 || res.status === 503 ? 'warning' : 'error';
          DM_UI.showAlert('ocr-alert', res.message, alertType);
          DM_UI.showToast(res.message, alertType);
          if (reviewSection) reviewSection.classList.add('hidden');
          return;
        }

        const ex = res.data.extracted || {};
        if (reviewForm) {
          reviewForm.slip_date.value = ex.date || DM_FMT.todayISO();
          reviewForm.session.value = ex.session || 'morning';
          reviewForm.quantity_litres.value = ex.quantity_litres || '';
          reviewForm.fat_percentage.value = ex.fat_percentage || '';
          reviewForm.snf_percentage.value = ex.snf_percentage || '';
          reviewForm.rate_per_litre.value = ex.rate_per_litre || '';
        }
        const rawEl = document.getElementById('ocr-raw-text');
        if (rawEl) rawEl.textContent = res.data.raw_text || '';
        if (reviewSection) reviewSection.classList.remove('hidden');
        DM_UI.showAlert('ocr-alert', 'Please verify and correct extracted values before saving.', 'info');
      });
    }

    if (reviewForm) {
      reviewForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(reviewForm);
        const res = await DM_API.post('/slips/manual', {
          slip_date: reviewForm.slip_date.value,
          session: reviewForm.session.value,
          quantity_litres: reviewForm.quantity_litres.value,
          fat_percentage: reviewForm.fat_percentage.value !== '' ? reviewForm.fat_percentage.value : null,
          snf_percentage: reviewForm.snf_percentage.value !== '' ? reviewForm.snf_percentage.value : null,
          rate_per_litre: reviewForm.rate_per_litre.value,
          notes: 'Verified from OCR slip review',
        });
        if (!res.ok) {
          DM_UI.applyFieldErrors(reviewForm, res.errors);
          DM_UI.showAlert('ocr-alert', res.message, 'error');
          return;
        }
        DM_UI.showToast('Verified slip saved to your milk records.', 'success');
        reviewForm.reset();
        if (reviewSection) reviewSection.classList.add('hidden');
      });
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    const page = document.body.getAttribute('data-page');
    if (page === 'manual-slip') initManualSlipPage();
    if (page === 'scan-slip') initScanSlipPage();
  });
})();
