/* ==========================================================================
   DairyMitra — Notifications & Subscription Management Controller
   ========================================================================== */
(function () {
  'use strict';

  async function initNotificationsPage() {
    const session = await DM_APP.initProtectedPage('notifications', 'Notifications');
    if (!session) return;

    const listEl = document.getElementById('notifications-list');
    const markAllBtn = document.getElementById('btn-mark-all-read');
    const unreadBadge = document.getElementById('notif-unread-count');

    async function loadNotifications() {
      if (!listEl) return;
      listEl.innerHTML = '<div class="loading-state"><div class="spinner"></div><p>Loading notifications...</p></div>';

      const res = await DM_API.get('/notifications');
      if (!res.ok) {
        listEl.innerHTML = `<div class="empty-state"><h3>Unable to load notifications</h3><p>${DM_FMT.escapeHtml(res.message)}</p></div>`;
        return;
      }

      const items = res.data.notifications || [];
      const unreadCount = res.data.unread_count || 0;
      if (unreadBadge) {
        unreadBadge.textContent = unreadCount > 0 ? `${unreadCount} New` : '0 New';
        unreadBadge.className = `badge ${unreadCount > 0 ? 'badge-amber' : 'badge-slate'}`;
      }

      if (!items.length) {
        listEl.innerHTML = '<div class="empty-state"><h3>No notifications yet</h3><p>You are all caught up!</p></div>';
        return;
      }

      listEl.innerHTML = items
        .map(
          (n) => `
        <div class="notification-item ${n.is_read ? '' : 'unread'}" data-notif-id="${n.id}">
          <div class="inline-actions" style="justify-content:space-between; margin-bottom:4px;">
            <div style="font-weight:700; color:var(--dm-slate-900); font-size:0.95rem;">
              ${n.is_read ? '' : '<span style="display:inline-block; width:8px; height:8px; background:#16a34a; border-radius:50%; margin-right:6px;"></span>'}
              ${DM_FMT.escapeHtml(n.title)}
            </div>
            <div style="font-size:0.8rem; color:var(--dm-slate-400);">${DM_FMT.formatIndianDateTime(n.created_at)}</div>
          </div>
          <div style="color:var(--dm-slate-700); font-size:0.9rem; line-height:1.5;">${DM_FMT.escapeHtml(n.message)}</div>
          ${
            n.is_read
              ? ''
              : `<div style="margin-top:8px;"><button type="button" class="btn btn-outline btn-sm" data-mark-id="${n.id}">Mark as Read</button></div>`
          }
        </div>
      `
        )
        .join('');

      listEl.querySelectorAll('[data-mark-id]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const id = btn.getAttribute('data-mark-id');
          btn.disabled = true;
          const r = await DM_API.put(`/notifications/${id}/read`);
          if (r.ok) {
            await loadNotifications();
          }
        });
      });
    }

    if (markAllBtn) {
      markAllBtn.addEventListener('click', async () => {
        markAllBtn.disabled = true;
        const res = await DM_API.put('/notifications/read-all');
        markAllBtn.disabled = false;
        if (res.ok) {
          DM_UI.showToast('All notifications marked as read.', 'success');
          await loadNotifications();
        }
      });
    }

    await loadNotifications();
  }

  /* ==========================================================================
     Subscription Page Controller (with Manual UPI / Bank Transfer Workflow)
     ========================================================================== */
  async function initSubscriptionPage() {
    const session = await DM_APP.initProtectedPage('subscription', 'Subscription Plans');
    if (!session) return;

    const isDemo = Boolean(session.isDemo);
    let activePaymentConfig = null;

    // Modal elements
    const paymentModal = document.getElementById('payment-modal');
    const modalCloseBtn = document.getElementById('btn-close-payment-modal');
    const modalCancelBtn = document.getElementById('btn-cancel-payment');
    const modalAlert = document.getElementById('pm-alert');
    const manualPaymentForm = document.getElementById('manual-payment-form');
    const submitBtn = document.getElementById('btn-submit-manual-payment');
    const refreshRequestsBtn = document.getElementById('btn-refresh-requests');

    // Form inputs
    const mpPlanCode = document.getElementById('mp-plan-code');
    const mpMethod = document.getElementById('mp-method');
    const mpAmount = document.getElementById('mp-amount');
    const mpUtr = document.getElementById('mp-utr');
    const mpScreenshot = document.getElementById('mp-screenshot');
    const mpPreviewWrap = document.getElementById('mp-preview-wrap');
    const mpPreviewImg = document.getElementById('mp-preview-img');

    // UI elements
    const pmPlanName = document.getElementById('pm-plan-name');
    const pmPlanDuration = document.getElementById('pm-plan-duration');
    const pmPlanPrice = document.getElementById('pm-plan-price');
    const pmQrImage = document.getElementById('pm-qr-image');
    const pmQrPlaceholder = document.getElementById('pm-qr-placeholder');
    const pmUpiId = document.getElementById('pm-upi-id');
    const pmUpiIntentLink = document.getElementById('pm-upi-intent-link');
    const btnCopyUpi = document.getElementById('btn-copy-upi');
    const btnCopyBank = document.getElementById('btn-copy-bank');
    const pmBankHolder = document.getElementById('pm-bank-holder');
    const pmBankName = document.getElementById('pm-bank-name');
    const pmBankAcc = document.getElementById('pm-bank-acc');
    const pmBankIfsc = document.getElementById('pm-bank-ifsc');

    function openModal() {
      if (paymentModal) {
        paymentModal.classList.remove('hidden');
        paymentModal.classList.add('open');
        document.body.style.overflow = 'hidden';
      }
    }

    function closeModal() {
      if (paymentModal) {
        paymentModal.classList.remove('open');
        paymentModal.classList.add('hidden');
        document.body.style.overflow = '';
      }
      if (manualPaymentForm) {
        manualPaymentForm.reset();
      }
      if (modalAlert) {
        modalAlert.className = 'alert hidden';
        modalAlert.textContent = '';
      }
      if (mpPreviewWrap) {
        mpPreviewWrap.style.display = 'none';
      }
    }

    if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeModal);
    if (modalCancelBtn) modalCancelBtn.addEventListener('click', closeModal);
    if (paymentModal) {
      paymentModal.addEventListener('click', (e) => {
        if (e.target === paymentModal) closeModal();
      });
    }

    // Tabs switching inside modal
    if (paymentModal) {
      paymentModal.querySelectorAll('.dm-tab-btn').forEach((tabBtn) => {
        tabBtn.addEventListener('click', () => {
          const targetTab = tabBtn.getAttribute('data-tab');
          paymentModal.querySelectorAll('.dm-tab-btn').forEach((b) => b.classList.remove('active'));
          paymentModal.querySelectorAll('.dm-tab-pane').forEach((p) => p.classList.remove('active'));

          tabBtn.classList.add('active');
          const pane = document.getElementById(targetTab);
          if (pane) pane.classList.add('active');

          if (mpMethod) {
            mpMethod.value = targetTab === 'tab-bank' ? 'bank_transfer' : 'upi';
          }
        });
      });
    }

    // Screenshot preview
    if (mpScreenshot) {
      mpScreenshot.addEventListener('change', () => {
        const file = mpScreenshot.files && mpScreenshot.files[0];
        if (file && mpPreviewWrap && mpPreviewImg) {
          const reader = new FileReader();
          reader.onload = (e) => {
            mpPreviewImg.src = e.target.result;
            mpPreviewWrap.style.display = 'block';
          };
          reader.readAsDataURL(file);
        } else if (mpPreviewWrap) {
          mpPreviewWrap.style.display = 'none';
        }
      });
    }

    // Copy UPI ID button
    if (btnCopyUpi && pmUpiId) {
      btnCopyUpi.addEventListener('click', async () => {
        try {
          await navigator.clipboard.writeText(pmUpiId.value);
          const orig = btnCopyUpi.textContent;
          btnCopyUpi.textContent = 'Copied!';
          setTimeout(() => { btnCopyUpi.textContent = orig; }, 2000);
        } catch (_) {
          pmUpiId.select();
        }
      });
    }

    // Copy Bank Account button
    if (btnCopyBank) {
      btnCopyBank.addEventListener('click', async () => {
        const holder = pmBankHolder ? pmBankHolder.textContent : '';
        const bank = pmBankName ? pmBankName.textContent : '';
        const acc = pmBankAcc ? pmBankAcc.textContent : '';
        const ifsc = pmBankIfsc ? pmBankIfsc.textContent : '';
        const text = `Account Holder: ${holder}\nBank Name: ${bank}\nAccount Number: ${acc}\nIFSC Code: ${ifsc}`;
        try {
          await navigator.clipboard.writeText(text);
          const orig = btnCopyBank.textContent;
          btnCopyBank.textContent = 'Bank Details Copied!';
          setTimeout(() => { btnCopyBank.textContent = orig; }, 2000);
        } catch (_) {}
      });
    }

    // Load active payment details (QR code, UPI ID, bank details)
    async function loadPaymentConfig() {
      const res = await DM_API.get('/subscriptions/payment-details');
      if (res.ok && res.data) {
        activePaymentConfig = res.data;
        if (pmUpiId && res.data.upi_id) {
          pmUpiId.value = res.data.upi_id;
        }
        if (pmBankHolder && res.data.account_holder_name) {
          pmBankHolder.textContent = res.data.account_holder_name;
        }
        if (pmBankName && res.data.bank_name) {
          pmBankName.textContent = res.data.bank_name;
        }
        if (pmBankAcc && res.data.account_number) {
          pmBankAcc.textContent = res.data.account_number;
        }
        if (pmBankIfsc && res.data.ifsc_code) {
          pmBankIfsc.textContent = res.data.ifsc_code;
        }
        if (res.data.upi_qr_url && pmQrImage) {
          pmQrImage.src = res.data.upi_qr_url;
          pmQrImage.style.display = 'block';
          if (pmQrPlaceholder) pmQrPlaceholder.style.display = 'none';
        }
      }
    }

    // Load farmer's manual payment request history
    async function loadPaymentRequests() {
      const tbody = document.getElementById('payment-requests-tbody');
      if (!tbody) return;

      const res = await DM_API.get('/subscriptions/my-payment-requests');
      if (!res.ok) {
        tbody.innerHTML = `<tr><td colspan="7" class="empty-state">Unable to load payment requests: ${DM_FMT.escapeHtml(res.message)}</td></tr>`;
        return;
      }

      const requests = (res.data && res.data.requests) || [];
      if (!requests.length) {
        tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding:24px; color:#64748b;">No payment requests submitted yet.</td></tr>';
        return;
      }

      tbody.innerHTML = requests
        .map((r) => {
          let badgeClass = 'badge-status-pending';
          let statusText = 'Pending Review';
          if (r.verification_status === 'approved') {
            badgeClass = 'badge-status-approved';
            statusText = 'Approved & Active';
          } else if (r.verification_status === 'rejected') {
            badgeClass = 'badge-status-rejected';
            statusText = 'Rejected';
          }

          const methodLabel = r.payment_method === 'bank_transfer' ? 'Bank Transfer' : 'UPI';
          let detailsText = 'Awaiting admin verification';
          if (r.verification_status === 'approved') {
            detailsText = `<span style="color:#166534; font-weight:600;">Activated by Admin (${DM_FMT.formatIndianDate(r.reviewed_at)})</span>`;
          } else if (r.verification_status === 'rejected') {
            detailsText = `<span style="color:#991b1b; font-weight:600;" title="${DM_FMT.escapeHtml(r.rejection_reason || '')}">Reason: ${DM_FMT.escapeHtml(r.rejection_reason || 'Rejected')}</span>`;
          }

          return `
            <tr>
              <td>${DM_FMT.formatIndianDateTime(r.created_at)}</td>
              <td><strong>${DM_FMT.escapeHtml(r.plan_name || r.plan_code)}</strong></td>
              <td><span class="badge badge-slate">${DM_FMT.escapeHtml(methodLabel)}</span></td>
              <td><code style="font-size:0.88rem; font-weight:600;">${DM_FMT.escapeHtml(r.utr_number)}</code></td>
              <td class="num"><strong>${DM_FMT.formatINR(r.submitted_amount)}</strong></td>
              <td><span class="${badgeClass}">${statusText}</span></td>
              <td>${detailsText}</td>
            </tr>
          `;
        })
        .join('');
    }

    if (refreshRequestsBtn) {
      refreshRequestsBtn.addEventListener('click', async () => {
        refreshRequestsBtn.disabled = true;
        refreshRequestsBtn.textContent = 'Refreshing...';
        await loadPaymentRequests();
        refreshRequestsBtn.disabled = false;
        refreshRequestsBtn.textContent = 'Refresh Status';
      });
    }

    // Handle Manual Payment Form Submission
    if (manualPaymentForm) {
      manualPaymentForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.showAlert(modalAlert, '');

        if (isDemo) {
          DM_UI.showAlert(modalAlert, DM_CONFIG.DEMO_SUBSCRIPTION_MESSAGE, 'warning');
          return;
        }

        const utr = (mpUtr.value || '').trim();
        const file = mpScreenshot.files && mpScreenshot.files[0];

        if (!utr || utr.length < 6) {
          DM_UI.showAlert(modalAlert, 'Please enter a valid 12-digit UTR or Transaction Reference number (minimum 6 characters).', 'error');
          mpUtr.focus();
          return;
        }

        if (!file) {
          DM_UI.showAlert(modalAlert, 'Please upload your payment screenshot or receipt.', 'error');
          mpScreenshot.focus();
          return;
        }

        if (file.size > 5242880) {
          DM_UI.showAlert(modalAlert, 'Screenshot file size exceeds 5 MB. Please choose a smaller image.', 'error');
          return;
        }

        const formData = new FormData();
        formData.append('plan_code', mpPlanCode.value);
        formData.append('payment_method', mpMethod.value || 'upi');
        formData.append('utr_number', utr);
        formData.append('amount', mpAmount.value);
        formData.append('payment_screenshot', file);

        submitBtn.disabled = true;
        submitBtn.textContent = 'Submitting Request...';

        const res = await DM_API.post('/subscriptions/manual-payment', formData);

        submitBtn.disabled = false;
        submitBtn.textContent = 'Submit Payment Request';

        if (!res.ok) {
          const alertType = res.status === 403 || res.status === 409 ? 'warning' : 'error';
          DM_UI.showAlert(modalAlert, res.message, alertType);
          return;
        }

        // Successfully submitted
        closeModal();
        DM_UI.showAlert('sub-alert', 'Payment request submitted successfully! Your subscription will be activated after admin verification.', 'success');
        DM_UI.showToast('Payment request submitted. Admin will verify shortly.', 'success');
        const alertEl = document.getElementById('sub-alert');
        if (alertEl) alertEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

        await Promise.all([
          loadSubscriptionData(),
          loadPaymentRequests(),
        ]);
      });
    }

    async function loadSubscriptionData() {
      const [plansRes, statusRes, paymentsRes] = await Promise.all([
        DM_API.get('/subscriptions/plans'),
        DM_API.get('/subscriptions/status'),
        DM_API.get('/subscriptions/payments'),
      ]);

      if (statusRes.ok) {
        const sub = statusRes.data.subscription || {};
        const nameEl = document.getElementById('sub-current-plan');
        const statusEl = document.getElementById('sub-current-status');
        const expiryEl = document.getElementById('sub-current-expiry');
        if (nameEl) nameEl.textContent = sub.plan_name || 'Free Plan';
        if (statusEl) statusEl.textContent = String(sub.status || 'active').toUpperCase();
        if (expiryEl) expiryEl.textContent = sub.expiry_date ? DM_FMT.formatIndianDate(sub.expiry_date) : 'No expiry (Free forever)';
      }

      const plansGrid = document.getElementById('subscription-plans-grid');
      if (plansGrid && plansRes.ok) {
        const plans = plansRes.data.plans || [];
        const activeCode = (statusRes.ok && statusRes.data.subscription) ? statusRes.data.subscription.plan_code : 'free';

        plansGrid.innerHTML = plans
          .map((p) => {
            const isCurrent = p.code === activeCode;
            const featuresHtml = (p.features || [])
              .map((f) => `<li>${DM_FMT.escapeHtml(f)}</li>`)
              .join('');
            const priceLabel = Number(p.price_inr) === 0
              ? '₹0 <span>/ forever</span>'
              : `${DM_FMT.formatINR(p.price_inr)} <span>/ ${p.duration_days} days</span>`;

            let actionBtn;
            if (isCurrent) {
              actionBtn = '<button type="button" class="btn btn-outline btn-block" disabled>Current Plan</button>';
            } else if (p.is_premium) {
              const btnLabel = `Upgrade to ${p.name}`;
              actionBtn = `<button type="button" class="btn btn-primary btn-block" data-upgrade-plan="${DM_FMT.escapeHtml(p.code)}" data-plan-name="${DM_FMT.escapeHtml(p.name)}" data-plan-price="${p.price_inr}" data-plan-days="${p.duration_days}">${DM_FMT.escapeHtml(btnLabel)}</button>`;
            } else {
              actionBtn = '<button type="button" class="btn btn-outline btn-block" disabled>Included Free</button>';
            }

            return `
              <div class="plan-card ${p.code === 'premium_monthly' ? 'plan-featured' : ''}">
                <div class="inline-actions" style="justify-content:space-between;">
                  <h3 style="margin:0;">${DM_FMT.escapeHtml(p.name)}</h3>
                  <span class="badge ${p.is_premium ? 'badge-amber' : 'badge-green'}">${p.is_premium ? 'PREMIUM' : 'FREE'}</span>
                </div>
                <p class="card-subtitle">${DM_FMT.escapeHtml(p.description || '')}</p>
                <div class="plan-price">${priceLabel}</div>
                <ul class="plan-list">${featuresHtml}</ul>
                ${actionBtn}
              </div>
            `;
          })
          .join('');

        plansGrid.querySelectorAll('[data-upgrade-plan]').forEach((btn) => {
          btn.addEventListener('click', () => {
            DM_UI.showAlert('sub-alert', '');

            if (isDemo) {
              DM_APP.showDemoNotice('sub-alert', DM_CONFIG.DEMO_SUBSCRIPTION_MESSAGE);
              return;
            }

            const planCode = btn.getAttribute('data-upgrade-plan');
            const planName = btn.getAttribute('data-plan-name') || 'Premium Plan';
            const planPrice = btn.getAttribute('data-plan-price') || '149';
            const planDays = btn.getAttribute('data-plan-days') || '30';

            // Populate Modal
            if (mpPlanCode) mpPlanCode.value = planCode;
            if (mpAmount) mpAmount.value = planPrice;
            if (pmPlanName) pmPlanName.textContent = planName;
            if (pmPlanPrice) pmPlanPrice.textContent = DM_FMT.formatINR(planPrice);
            if (pmPlanDuration) pmPlanDuration.textContent = `${planDays} Days Full Access`;

            // Setup UPI intent link if active config has upi_id
            if (pmUpiIntentLink && activePaymentConfig && activePaymentConfig.upi_id) {
              const upiId = activePaymentConfig.upi_id;
              const intentUri = `upi://pay?pa=${encodeURIComponent(upiId)}&pn=DairyMitra&am=${encodeURIComponent(planPrice)}&cu=INR&tn=${encodeURIComponent(planName + ' Subscription')}`;
              pmUpiIntentLink.setAttribute('href', intentUri);
            }

            openModal();
          });
        });
      }

      const payTbody = document.getElementById('payments-tbody');
      if (payTbody && paymentsRes.ok) {
        const payments = paymentsRes.data.payments || [];
        if (!payments.length) {
          payTbody.innerHTML = '<tr><td colspan="5" class="empty-state">No payment transactions recorded yet.</td></tr>';
        } else {
          payTbody.innerHTML = payments
            .map(
              (p) => `
            <tr>
              <td>${DM_FMT.formatIndianDateTime(p.created_at)}</td>
              <td>${DM_FMT.escapeHtml(p.plan_name)}</td>
              <td>${DM_FMT.escapeHtml(p.order_id)}</td>
              <td class="num"><strong>${DM_FMT.formatINR(p.amount_inr)}</strong></td>
              <td><span class="badge ${p.status === 'verified' ? 'badge-green' : p.status === 'failed' ? 'badge-red' : 'badge-slate'}">${DM_FMT.escapeHtml(p.status)}</span></td>
            </tr>
          `
            )
            .join('');
        }
      }
    }

    await Promise.all([
      loadPaymentConfig(),
      loadSubscriptionData(),
      loadPaymentRequests(),
    ]);
  }

  document.addEventListener('DOMContentLoaded', () => {
    const page = document.body.getAttribute('data-page');
    if (page === 'notifications') initNotificationsPage();
    if (page === 'subscription') initSubscriptionPage();
  });
})();
