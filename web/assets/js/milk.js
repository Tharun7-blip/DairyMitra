/* ==========================================================================
   DairyMitra — Consolidated Milk Records Module
   Combines:
     Option 1: Manual Milk Slip Entry (FREE for all registered farmers)
     Option 2: Scan Milk Slip (OCR — PREMIUM ONLY)
     Unified Milk Records & Slip History
   ========================================================================== */
(function () {
  'use strict';

  let editingRecordId = null;
  let loadedRecords = [];
  let lastOcrImagePath = null;
  let lastOcrRawText = '';

  function attachClearOnInput(formEl) {
    if (!formEl) return;
    formEl.querySelectorAll('input, select, textarea').forEach((ctrl) => {
      const clearOne = () => {
        ctrl.classList.remove('is-invalid');
        const name = ctrl.getAttribute('name');
        if (name) {
          const errEl = formEl.querySelector(`[data-error-for="${name}"]`);
          if (errEl) errEl.textContent = '';
        }
      };
      ctrl.addEventListener('input', clearOne);
      ctrl.addEventListener('change', clearOne);
    });
  }

  function validateSlipFields(formEl) {
    const errors = {};
    const dateVal = (formEl.slip_date.value || '').trim();
    const sessionVal = (formEl.session.value || '').trim();
    const qtyVal = formEl.quantity_litres.value;
    const rateVal = formEl.rate_per_litre.value;
    const fatVal = formEl.fat_percentage.value;
    const snfVal = formEl.snf_percentage.value;

    if (!dateVal || !/^\d{4}-\d{2}-\d{2}$/.test(dateVal)) {
      errors.slip_date = 'Please select a valid slip date.';
    }
    if (sessionVal !== 'morning' && sessionVal !== 'evening') {
      errors.session = 'Please select Morning or Evening session.';
    }
    const qty = parseFloat(qtyVal);
    if (qtyVal === '' || Number.isNaN(qty) || qty < 0.1 || qty > 5000) {
      errors.quantity_litres = 'Enter a valid milk quantity between 0.1 and 5000 litres.';
    }
    const rate = parseFloat(rateVal);
    if (rateVal === '' || Number.isNaN(rate) || rate < 1 || rate > 500) {
      errors.rate_per_litre = 'Enter a valid milk rate between ₹1 and ₹500 per litre.';
    }
    if (fatVal !== '') {
      const fat = parseFloat(fatVal);
      if (Number.isNaN(fat) || fat < 0 || fat > 20) {
        errors.fat_percentage = 'Fat % must be between 0 and 20.';
      }
    }
    if (snfVal !== '') {
      const snf = parseFloat(snfVal);
      if (Number.isNaN(snf) || snf < 0 || snf > 20) {
        errors.snf_percentage = 'SNF % must be between 0 and 20.';
      }
    }
    return errors;
  }

  function formatSourceBadge(source) {
    if (source === 'ocr_slip') {
      return '<span class="badge badge-amber">OCR Slip</span>';
    }
    if (source === 'manual_slip') {
      return '<span class="badge badge-green">Manual Slip</span>';
    }
    return '<span class="badge badge-slate">Manual Entry</span>';
  }

  async function initMilkPage() {
    const session = await DM_APP.initProtectedPage('milk', 'Milk Records');
    if (!session) return;

    const isDemo = Boolean(session.isDemo);
    const isPremium = Boolean(session.subscription && session.subscription.is_premium);

    // Mode switcher elements
    const modeTabs = document.querySelectorAll('[data-milk-mode]');
    const modePanels = document.querySelectorAll('[data-milk-panel]');

    function switchMode(mode) {
      const key = mode === 'ocr' ? 'ocr' : 'manual';
      modeTabs.forEach((btn) => {
        const active = btn.getAttribute('data-milk-mode') === key;
        btn.classList.toggle('active', active);
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      modePanels.forEach((panel) => {
        panel.classList.toggle('hidden', panel.getAttribute('data-milk-panel') !== key);
      });
    }

    modeTabs.forEach((btn) => {
      btn.addEventListener('click', () => {
        switchMode(btn.getAttribute('data-milk-mode'));
      });
    });

    const switchManualBtn1 = document.getElementById('ocr-switch-to-manual');
    const switchManualBtn2 = document.getElementById('ocr-gate-manual-btn');
    if (switchManualBtn1) switchManualBtn1.addEventListener('click', () => switchMode('manual'));
    if (switchManualBtn2) switchManualBtn2.addEventListener('click', () => switchMode('manual'));

    // =========================================================================
    // OPTION 1: Manual Milk Slip Entry (FREE)
    // =========================================================================
    const form = document.getElementById('manual-slip-form');
    const filterForm = document.getElementById('milk-filter-form');
    const cancelEditBtn = document.getElementById('milk-cancel-edit');
    const previewTotal = document.getElementById('milk-calc-total');

    if (form) {
      if (form.slip_date && !form.slip_date.value) {
        form.slip_date.value = DM_FMT.todayISO();
      }
      attachClearOnInput(form);
    }

    function updateManualPreview() {
      if (!form || !previewTotal) return;
      const qty = parseFloat(form.quantity_litres.value) || 0;
      const rate = parseFloat(form.rate_per_litre.value) || 0;
      previewTotal.textContent = DM_FMT.formatINR(qty * rate);
    }

    if (form) {
      form.quantity_litres.addEventListener('input', updateManualPreview);
      form.rate_per_litre.addEventListener('input', updateManualPreview);
      updateManualPreview();
    }

    function resetManualForm() {
      editingRecordId = null;
      if (form) {
        form.reset();
        DM_UI.clearFieldErrors(form);
        form.slip_date.value = DM_FMT.todayISO();
        updateManualPreview();
      }
      const titleEl = document.getElementById('milk-form-title');
      const submitBtn = document.getElementById('milk-submit-btn');
      if (titleEl) titleEl.textContent = 'Manual Milk Slip Entry (FREE)';
      if (submitBtn) submitBtn.textContent = 'Save Manual Slip';
      if (cancelEditBtn) cancelEditBtn.classList.add('hidden');
    }

    if (cancelEditBtn) {
      cancelEditBtn.addEventListener('click', resetManualForm);
    }

    // =========================================================================
    // OPTION 2: Scan Milk Slip (OCR — PREMIUM ONLY)
    // =========================================================================
    const freeUpgradeBox = document.getElementById('ocr-free-upgrade-box');
    const ocrWorkspace = document.getElementById('ocr-workspace');
    const ocrStatusBanner = document.getElementById('ocr-status-banner');
    const ocrFileInput = document.getElementById('ocr-file-input');
    const ocrPreviewImg = document.getElementById('ocr-preview-img');
    const ocrScanForm = document.getElementById('ocr-scan-form');
    const ocrScanBtn = document.getElementById('ocr-scan-btn');
    const ocrReviewSection = document.getElementById('ocr-review-section');
    const ocrReviewForm = document.getElementById('ocr-review-form');
    const ocrCalcTotal = document.getElementById('ocr-calc-total');

    if (isDemo) {
      // Allow Demo Farmer to explore OCR interface cleanly while keeping it read-only
      if (freeUpgradeBox) freeUpgradeBox.classList.add('hidden');
      if (ocrWorkspace) ocrWorkspace.classList.remove('hidden');
      if (ocrStatusBanner) {
        ocrStatusBanner.className = 'alert alert-warning';
        ocrStatusBanner.innerHTML = `
          <div>
            <strong>DEMO ACCOUNT (Preview Only):</strong> ${DM_FMT.escapeHtml(DM_CONFIG.DEMO_RESTRICTION_MESSAGE)}
            OCR milk slip scanning is available only on Premium accounts.
          </div>
        `;
        ocrStatusBanner.classList.remove('hidden');
      }
    } else if (!isPremium) {
      // Real Free Plan farmer -> show clear Premium upgrade prompt, block OCR processing
      if (freeUpgradeBox) freeUpgradeBox.classList.remove('hidden');
      if (ocrWorkspace) ocrWorkspace.classList.add('hidden');
    } else {
      // Active Premium subscriber -> full OCR upload & review workflow
      if (freeUpgradeBox) freeUpgradeBox.classList.add('hidden');
      if (ocrWorkspace) ocrWorkspace.classList.remove('hidden');
      if (ocrStatusBanner) {
        ocrStatusBanner.className = 'alert alert-success';
        ocrStatusBanner.textContent = 'Premium plan active. Upload or capture a clear milk slip photo to extract values for review.';
        ocrStatusBanner.classList.remove('hidden');
      }
    }

    if (ocrFileInput && ocrPreviewImg) {
      ocrFileInput.addEventListener('change', () => {
        const file = ocrFileInput.files && ocrFileInput.files[0];
        if (!file) {
          ocrPreviewImg.classList.add('hidden');
          ocrPreviewImg.removeAttribute('src');
          return;
        }
        const reader = new FileReader();
        reader.onload = (ev) => {
          ocrPreviewImg.src = String(ev.target.result || '');
          ocrPreviewImg.classList.remove('hidden');
        };
        reader.readAsDataURL(file);
      });
    }

    function updateOcrReviewPreview() {
      if (!ocrReviewForm || !ocrCalcTotal) return;
      const qty = parseFloat(ocrReviewForm.quantity_litres.value) || 0;
      const rate = parseFloat(ocrReviewForm.rate_per_litre.value) || 0;
      ocrCalcTotal.textContent = DM_FMT.formatINR(qty * rate);
    }

    if (ocrReviewForm) {
      attachClearOnInput(ocrReviewForm);
      ocrReviewForm.quantity_litres.addEventListener('input', updateOcrReviewPreview);
      ocrReviewForm.rate_per_litre.addEventListener('input', updateOcrReviewPreview);
    }

    if (ocrScanForm) {
      ocrScanForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.showAlert('ocr-alert', '');

        if (isDemo) {
          DM_APP.showDemoNotice('ocr-alert');
          return;
        }
        if (!isPremium) {
          DM_UI.showAlert('ocr-alert', 'Upgrade to Premium to use automatic milk slip scanning.', 'warning');
          DM_UI.showToast('Upgrade to Premium to use automatic milk slip scanning.', 'warning');
          return;
        }

        const file = ocrFileInput && ocrFileInput.files ? ocrFileInput.files[0] : null;
        if (!file) {
          DM_UI.showAlert('ocr-alert', 'Please select a JPG, PNG, or WEBP milk slip image first.', 'error');
          return;
        }

        const fd = new FormData();
        fd.append('slip_image', file);

        ocrScanBtn.disabled = true;
        ocrScanBtn.textContent = 'Scanning slip...';

        const res = await DM_API.post('/slips/ocr', fd);

        ocrScanBtn.disabled = false;
        ocrScanBtn.textContent = 'Scan Slip with OCR';

        if (!res.ok) {
          const alertType = res.status === 403 || res.status === 503 ? 'warning' : 'error';
          DM_UI.showAlert('ocr-alert', res.message, alertType);
          DM_UI.showToast(res.message, alertType);
          if (ocrReviewSection) ocrReviewSection.classList.add('hidden');
          return;
        }

        lastOcrImagePath = res.data.image_path || null;
        lastOcrRawText = res.data.raw_text || '';
        const ex = res.data.extracted || {};

        if (ocrReviewForm) {
          DM_UI.clearFieldErrors(ocrReviewForm);
          ocrReviewForm.slip_date.value = ex.date || DM_FMT.todayISO();
          ocrReviewForm.session.value = ex.session || 'morning';
          ocrReviewForm.quantity_litres.value = ex.quantity_litres !== undefined && ex.quantity_litres !== null ? ex.quantity_litres : '';
          ocrReviewForm.fat_percentage.value = ex.fat_percentage !== undefined && ex.fat_percentage !== null ? ex.fat_percentage : '';
          ocrReviewForm.snf_percentage.value = ex.snf_percentage !== undefined && ex.snf_percentage !== null ? ex.snf_percentage : '';
          ocrReviewForm.rate_per_litre.value = ex.rate_per_litre !== undefined && ex.rate_per_litre !== null ? ex.rate_per_litre : '';
          updateOcrReviewPreview();
        }
        const rawEl = document.getElementById('ocr-raw-text');
        if (rawEl) rawEl.textContent = lastOcrRawText;
        if (ocrReviewSection) ocrReviewSection.classList.remove('hidden');
        DM_UI.showAlert('ocr-alert', 'Please review and correct extracted values before saving.', 'info');
      });
    }

    if (ocrReviewForm) {
      ocrReviewForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(ocrReviewForm);
        DM_UI.showAlert('ocr-alert', '');

        if (isDemo) {
          DM_APP.showDemoNotice('ocr-alert');
          return;
        }

        const clientErrors = validateSlipFields(ocrReviewForm);
        if (Object.keys(clientErrors).length > 0) {
          DM_UI.applyFieldErrors(ocrReviewForm, clientErrors);
          DM_UI.showAlert('ocr-alert', 'Please correct the highlighted fields before saving.', 'error');
          return;
        }

        const saveBtn = document.getElementById('ocr-save-btn');
        if (saveBtn) {
          saveBtn.disabled = true;
          saveBtn.textContent = 'Saving...';
        }

        const res = await DM_API.post('/slips/manual', {
          entry_type: 'ocr',
          slip_date: ocrReviewForm.slip_date.value,
          session: ocrReviewForm.session.value,
          quantity_litres: ocrReviewForm.quantity_litres.value,
          fat_percentage: ocrReviewForm.fat_percentage.value !== '' ? ocrReviewForm.fat_percentage.value : null,
          snf_percentage: ocrReviewForm.snf_percentage.value !== '' ? ocrReviewForm.snf_percentage.value : null,
          rate_per_litre: ocrReviewForm.rate_per_litre.value,
          notes: 'Verified from OCR milk slip scan',
          image_path: lastOcrImagePath,
          ocr_raw_text: lastOcrRawText,
        });

        if (saveBtn) {
          saveBtn.disabled = false;
          saveBtn.textContent = 'Confirm & Save Verified Slip';
        }

        if (!res.ok) {
          DM_UI.applyFieldErrors(ocrReviewForm, res.errors);
          DM_UI.showAlert('ocr-alert', res.message, res.status === 403 ? 'warning' : 'error');
          return;
        }

        DM_UI.showToast('Verified OCR slip saved to Milk Records!', 'success');
        DM_UI.showAlert('milk-alert', 'Verified OCR milk slip saved successfully.', 'success');
        ocrReviewForm.reset();
        if (ocrReviewSection) ocrReviewSection.classList.add('hidden');
        if (ocrFileInput) ocrFileInput.value = '';
        if (ocrPreviewImg) ocrPreviewImg.classList.add('hidden');
        await loadRecords();
      });
    }

    // =========================================================================
    // UNIFIED MILK RECORDS HISTORY & KPI LOADER
    // =========================================================================
    async function loadRecords() {
      const tbody = document.getElementById('milk-tbody');
      if (tbody) tbody.innerHTML = '<tr><td colspan="9" class="loading-state">Loading milk records...</td></tr>';

      const params = new URLSearchParams();
      if (filterForm) {
        if (filterForm.session.value) params.set('session', filterForm.session.value);
        if (filterForm.from_date.value) params.set('from_date', filterForm.from_date.value);
        if (filterForm.to_date.value) params.set('to_date', filterForm.to_date.value);
        if (filterForm.search.value.trim()) params.set('search', filterForm.search.value.trim());
      }

      const [listRes, sumRes] = await Promise.all([
        DM_API.get('/milk' + (params.toString() ? `?${params.toString()}` : '')),
        DM_API.get('/milk/summary'),
      ]);

      if (sumRes.ok) {
        const s = sumRes.data;
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
        set('milk-sum-total', DM_FMT.formatLitres(s.total_litres));
        set('milk-sum-morning', DM_FMT.formatLitres(s.morning_litres));
        set('milk-sum-evening', DM_FMT.formatLitres(s.evening_litres));
        set('milk-sum-income', DM_FMT.formatINR(s.total_income_inr));
      }

      if (!listRes.ok) {
        DM_UI.showAlert('milk-alert', listRes.message, 'error');
        if (tbody) tbody.innerHTML = '<tr><td colspan="9" class="empty-state">Unable to load milk records.</td></tr>';
        return;
      }

      loadedRecords = listRes.data.records || [];
      if (!loadedRecords.length) {
        if (tbody) tbody.innerHTML = '<tr><td colspan="9" class="empty-state">No milk records found for this filter.</td></tr>';
        return;
      }

      if (tbody) {
        tbody.innerHTML = loadedRecords
          .map(
            (r) => `
          <tr>
            <td>${DM_FMT.formatIndianDate(r.record_date)}</td>
            <td><span class="badge ${r.session === 'morning' ? 'badge-green' : 'badge-blue'}">${DM_FMT.escapeHtml(r.session)}</span></td>
            <td>${formatSourceBadge(r.source)}</td>
            <td class="num">${DM_FMT.formatLitres(r.quantity_litres)}</td>
            <td class="num">${r.fat_percentage !== null ? Number(r.fat_percentage).toFixed(2) + '%' : '-'}</td>
            <td class="num">${r.snf_percentage !== null ? Number(r.snf_percentage).toFixed(2) + '%' : '-'}</td>
            <td class="num">${DM_FMT.formatINR(r.rate_per_litre)}</td>
            <td class="num"><strong>${DM_FMT.formatINR(r.total_amount)}</strong></td>
            <td>
              <div class="inline-actions">
                <button type="button" class="btn btn-outline btn-sm" data-edit-id="${Number(r.id)}">Edit</button>
                <button type="button" class="btn btn-danger btn-sm" data-delete-id="${Number(r.id)}">Delete</button>
              </div>
            </td>
          </tr>
        `
          )
          .join('');

        tbody.querySelectorAll('[data-edit-id]').forEach((btn) => {
          btn.addEventListener('click', () => {
            if (isDemo) {
              DM_APP.showDemoNotice('milk-alert');
              return;
            }
            const id = Number(btn.getAttribute('data-edit-id'));
            const rec = loadedRecords.find((x) => Number(x.id) === id);
            if (!rec || !form) return;
            switchMode('manual');
            DM_UI.clearFieldErrors(form);
            editingRecordId = id;
            form.slip_date.value = rec.record_date;
            form.session.value = rec.session;
            form.quantity_litres.value = rec.quantity_litres;
            form.fat_percentage.value = rec.fat_percentage !== null ? rec.fat_percentage : '';
            form.snf_percentage.value = rec.snf_percentage !== null ? rec.snf_percentage : '';
            form.rate_per_litre.value = rec.rate_per_litre;
            form.notes.value = rec.notes || '';
            updateManualPreview();
            const titleEl = document.getElementById('milk-form-title');
            const submitBtn = document.getElementById('milk-submit-btn');
            if (titleEl) titleEl.textContent = `Edit Milk Record #${id}`;
            if (submitBtn) submitBtn.textContent = 'Update Milk Record';
            if (cancelEditBtn) cancelEditBtn.classList.remove('hidden');
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
          });
        });

        tbody.querySelectorAll('[data-delete-id]').forEach((btn) => {
          btn.addEventListener('click', async () => {
            if (isDemo) {
              DM_APP.showDemoNotice('milk-alert');
              return;
            }
            const id = Number(btn.getAttribute('data-delete-id'));
            if (!window.confirm('Are you sure you want to delete this milk record?')) return;
            const res = await DM_API.del(`/milk/${id}`);
            if (!res.ok) {
              DM_UI.showAlert('milk-alert', res.message, res.status === 403 ? 'warning' : 'error');
              DM_UI.showToast(res.message, res.status === 403 ? 'warning' : 'error');
              return;
            }
            DM_UI.showToast('Milk record deleted.', 'success');
            if (editingRecordId === id) resetManualForm();
            await loadRecords();
          });
        });
      }
    }

    // Submit handler for Manual Milk Slip Entry (Option 1)
    if (form) {
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(form);
        DM_UI.showAlert('milk-alert', '');

        // Friendly read-only message for Demo Farmer (no red field validation errors)
        if (isDemo) {
          DM_APP.showDemoNotice('milk-alert');
          return;
        }

        // Validate only on submit
        const clientErrors = validateSlipFields(form);
        if (Object.keys(clientErrors).length > 0) {
          DM_UI.applyFieldErrors(form, clientErrors);
          DM_UI.showAlert('milk-alert', 'Please check the highlighted fields and try again.', 'error');
          return;
        }

        const btn = document.getElementById('milk-submit-btn');
        const originalText = btn ? btn.textContent : 'Save Manual Slip';
        if (btn) {
          btn.disabled = true;
          btn.textContent = editingRecordId ? 'Updating...' : 'Saving...';
        }

        let res;
        if (editingRecordId) {
          res = await DM_API.put(`/milk/${editingRecordId}`, {
            record_date: form.slip_date.value,
            session: form.session.value,
            quantity_litres: form.quantity_litres.value,
            fat_percentage: form.fat_percentage.value !== '' ? form.fat_percentage.value : null,
            snf_percentage: form.snf_percentage.value !== '' ? form.snf_percentage.value : null,
            rate_per_litre: form.rate_per_litre.value,
            notes: form.notes.value.trim(),
          });
        } else {
          // Atomically saves both manual milk slip + linked milk record (FREE for all registered farmers)
          res = await DM_API.post('/slips/manual', {
            slip_date: form.slip_date.value,
            session: form.session.value,
            quantity_litres: form.quantity_litres.value,
            fat_percentage: form.fat_percentage.value !== '' ? form.fat_percentage.value : null,
            snf_percentage: form.snf_percentage.value !== '' ? form.snf_percentage.value : null,
            rate_per_litre: form.rate_per_litre.value,
            notes: form.notes.value.trim(),
          });
        }

        if (btn) {
          btn.disabled = false;
          btn.textContent = originalText;
        }

        if (!res.ok) {
          // Map backend record_date errors to slip_date when editing
          const mappedErrors = Object.assign({}, res.errors || {});
          if (mappedErrors.record_date && !mappedErrors.slip_date) {
            mappedErrors.slip_date = mappedErrors.record_date;
          }
          if (res.status !== 403) {
            DM_UI.applyFieldErrors(form, mappedErrors);
          }
          const alertType = res.status === 403 ? 'warning' : 'error';
          DM_UI.showAlert('milk-alert', res.message, alertType);
          DM_UI.showToast(res.message, alertType);
          return;
        }

        const successMsg = editingRecordId
          ? 'Milk record updated successfully.'
          : 'Manual milk slip saved successfully!';
        DM_UI.showAlert('milk-alert', successMsg, 'success');
        DM_UI.showToast(successMsg, 'success');
        resetManualForm();
        await loadRecords();
      });
    }

    if (filterForm) {
      filterForm.addEventListener('submit', (e) => {
        e.preventDefault();
        loadRecords();
      });
      const resetFilter = document.getElementById('milk-filter-reset');
      if (resetFilter) {
        resetFilter.addEventListener('click', () => {
          filterForm.reset();
          loadRecords();
        });
      }
    }

    // Open requested tab via URL hash (#ocr or #manual)
    const initialHash = (window.location.hash || '').replace('#', '').toLowerCase();
    switchMode(initialHash === 'ocr' ? 'ocr' : 'manual');

    await loadRecords();
  }

  document.addEventListener('DOMContentLoaded', initMilkPage);
})();
