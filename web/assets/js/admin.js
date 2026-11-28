/* ==========================================================================
   DairyMitra — Administrator Panel Controller (HTML5 / CSS3 / Vanilla JS)
   Strictly authenticates via GET /api/v1/admin/me (AdminMiddleware enforced)
   ========================================================================== */
(function (global) {
  'use strict';

  const ADMIN_TOKEN_KEY = 'dm_admin_token';

  const ADMIN_NAV = [
    { key: 'dashboard', label: 'Admin Dashboard', href: 'dashboard.html' },
    { key: 'farmers', label: 'Farmer Management', href: 'farmers.html' },
    { key: 'subscriptions', label: 'Subscriptions & Payments', href: 'subscriptions.html' },
    { key: 'reports', label: 'Platform Reports', href: 'reports.html' },
  ];

  function getAdminToken() {
    return window.sessionStorage.getItem(ADMIN_TOKEN_KEY);
  }

  function saveAdminToken(token) {
    window.sessionStorage.setItem(ADMIN_TOKEN_KEY, token);
  }

  function clearAdminToken() {
    window.sessionStorage.removeItem(ADMIN_TOKEN_KEY);
  }

  async function adminApi(path, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = Object.assign({ 'X-Client-Type': 'web' }, options.headers || {});
    const token = getAdminToken();
    if (token && !options.skipAuth) {
      headers['Authorization'] = `Bearer ${token}`;
    }

    let body = options.body;
    if (body && typeof body === 'object') {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(body);
    }

    try {
      const resp = await fetch(DM_CONFIG.API_BASE_URL + path, {
        method,
        headers,
        body: method === 'GET' || method === 'HEAD' ? undefined : body,
      });
      const data = await resp.json().catch(() => ({ success: false, message: 'Invalid server response' }));

      if ((resp.status === 401 || resp.status === 403) && !options.ignoreAuthRedirect) {
        clearAdminToken();
        if (!window.location.pathname.endsWith('login.html')) {
          window.location.href = 'login.html?reason=admin_auth_required';
        }
      }

      return {
        ok: resp.ok && Boolean(data.success),
        status: resp.status,
        message: data.message || 'Request failed.',
        data: data.data || {},
        errors: data.errors || {},
      };
    } catch (_) {
      return {
        ok: false,
        status: 0,
        message: 'Unable to connect to DairyMitra PHP API.',
        data: {},
        errors: {},
      };
    }
  }

  function renderAdminShell(activeKey, pageTitle, adminUser) {
    const sidebar = document.getElementById('admin-sidebar');
    const topbar = document.getElementById('admin-topbar');
    const backdrop = document.getElementById('admin-backdrop');

    if (sidebar) {
      const links = ADMIN_NAV.map(
        (n) => `<a class="nav-item${n.key === activeKey ? ' active' : ''}" href="${n.href}"><span>${DM_FMT.escapeHtml(n.label)}</span></a>`
      ).join('');
      sidebar.innerHTML = `
        <div class="sidebar-header">
          <a href="dashboard.html" class="dm-brand">
            <span class="dm-brand-mark">DM</span>
            <span>DairyMitra Admin</span>
          </a>
          <button type="button" class="sidebar-close-btn" id="admin-close-btn" aria-label="Close">&times;</button>
        </div>
        <nav class="sidebar-nav" aria-label="Admin navigation">${links}</nav>
        <div class="sidebar-footer">
          <div class="sidebar-user">
            <strong>${DM_FMT.escapeHtml(adminUser.full_name || 'Administrator')}</strong>
            <span>${DM_FMT.escapeHtml(adminUser.mobile || '')} · ADMIN</span>
          </div>
          <button type="button" id="admin-logout-btn" class="btn btn-danger btn-sm btn-block">Admin Sign Out</button>
        </div>
      `;
    }

    if (topbar) {
      topbar.innerHTML = `
        <div class="topbar-left">
          <button type="button" class="menu-toggle-btn" id="admin-menu-btn" aria-label="Menu">&#9776;</button>
          <h1 class="page-title">${DM_FMT.escapeHtml(pageTitle)}</h1>
        </div>
        <div class="topbar-right">
          <span class="badge badge-green" style="margin-right:6px;">ADMIN</span>
          <button type="button" id="admin-topbar-logout-btn" class="btn btn-outline btn-sm" style="color:var(--dm-red-600);border-color:var(--dm-red-400);padding:4px 10px;font-size:0.8rem;min-height:36px;">Sign Out</button>
        </div>
      `;
    }

    const closeDrawer = () => {
      if (sidebar) sidebar.classList.remove('open');
      if (backdrop) backdrop.classList.remove('open');
    };
    const menuBtn = document.getElementById('admin-menu-btn');
    const closeBtn = document.getElementById('admin-close-btn');
    if (menuBtn && sidebar) {
      menuBtn.addEventListener('click', () => {
        sidebar.classList.add('open');
        if (backdrop) backdrop.classList.add('open');
      });
    }
    if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
    if (backdrop) backdrop.addEventListener('click', closeDrawer);

    const logoutBtn = document.getElementById('admin-logout-btn');
    const topbarLogoutBtn = document.getElementById('admin-topbar-logout-btn');

    const handleAdminLogout = async () => {
      if (topbarLogoutBtn) {
        topbarLogoutBtn.disabled = true;
        topbarLogoutBtn.textContent = 'Signing out...';
      }
      if (logoutBtn) logoutBtn.disabled = true;
      try {
        await adminApi('/auth/logout', { method: 'POST', body: {}, ignoreAuthRedirect: true });
      } catch (_) {}
      clearAdminToken();
      window.location.href = 'login.html?reason=logged_out';
    };

    if (logoutBtn) {
      logoutBtn.addEventListener('click', handleAdminLogout);
    }
    if (topbarLogoutBtn) {
      topbarLogoutBtn.addEventListener('click', handleAdminLogout);
    }
  }

  async function requireAdmin(activeKey, pageTitle) {
    if (!getAdminToken()) {
      window.location.href = 'login.html?reason=admin_auth_required';
      return null;
    }
    const res = await adminApi('/admin/me');
    if (!res.ok || !res.data.admin || res.data.admin.role !== 'admin') {
      clearAdminToken();
      window.location.href = 'login.html?reason=admin_auth_required';
      return null;
    }
    renderAdminShell(activeKey, pageTitle, res.data.admin);
    return res.data.admin;
  }

  // 1. Admin Login Page
  function initAdminLogin() {
    const params = new URLSearchParams(window.location.search);
    if (params.get('reason') === 'logged_out') {
      DM_UI.showAlert('admin-login-alert', 'Administrator signed out safely.', 'success');
    } else if (params.get('reason') === 'admin_auth_required') {
      DM_UI.showAlert('admin-login-alert', 'Please sign in with an authorized Administrator account.', 'warning');
    }

    // Password Visibility Toggles
    document.querySelectorAll('.btn-toggle-password').forEach((btn) => {
      btn.addEventListener('click', () => {
        const targetId = btn.getAttribute('data-toggle-for');
        const input = document.getElementById(targetId);
        if (!input) return;
        if (input.type === 'password') {
          input.type = 'text';
          btn.textContent = '🙈';
          btn.setAttribute('aria-label', 'Hide password');
        } else {
          input.type = 'password';
          btn.textContent = '👁️';
          btn.setAttribute('aria-label', 'Show password');
        }
      });
    });

    const form = document.getElementById('admin-login-form');
    if (!form) return;

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      DM_UI.showAlert('admin-login-alert', '');
      const btn = form.querySelector('button[type="submit"]');
      btn.disabled = true;
      btn.textContent = 'Verifying Admin...';

      const identifierInput = form.querySelector('[name="identifier"]') || form.querySelector('[name="mobile"]');
      const identifier = identifierInput ? identifierInput.value.trim() : '';
      const password = form.password ? form.password.value : '';

      if (!identifier || !password) {
        btn.disabled = false;
        btn.textContent = 'Sign In to Admin Dashboard';
        DM_UI.showAlert('admin-login-alert', 'Please enter your admin phone number or email and password.', 'error');
        return;
      }

      const loginRes = await adminApi('/admin/login', {
        method: 'POST',
        skipAuth: true,
        ignoreAuthRedirect: true,
        body: {
          identifier,
          password,
          portal: 'admin',
          device_name: 'DairyMitra Admin Console',
        },
      });

      if (!loginRes.ok) {
        btn.disabled = false;
        btn.textContent = 'Sign In to Admin Dashboard';
        DM_UI.showAlert('admin-login-alert', loginRes.message, 'error');
        return;
      }

      if (!loginRes.data.user || loginRes.data.user.role !== 'admin') {
        // Immediately revoke non-admin token if a non-admin somehow authenticated
        await fetch(DM_CONFIG.API_BASE_URL + '/auth/logout', {
          method: 'POST',
          headers: { Authorization: `Bearer ${loginRes.data.token}`, 'Content-Type': 'application/json' },
          body: '{}',
        }).catch(() => {});
        btn.disabled = false;
        btn.textContent = 'Sign In to Admin Dashboard';
        DM_UI.showAlert('admin-login-alert', 'Access denied. Administrator privileges are required.', 'error');
        return;
      }

      saveAdminToken(loginRes.data.token);
      window.location.href = 'dashboard.html';
    });

    // Separate Admin Demo Login button
    const demoAdminBtn = document.getElementById('admin-demo-login-btn');
    if (demoAdminBtn) {
      demoAdminBtn.addEventListener('click', async () => {
        DM_UI.showAlert('admin-login-alert', '');
        demoAdminBtn.disabled = true;
        demoAdminBtn.textContent = 'Starting Admin Demo...';

        const res = await adminApi('/admin/demo-login', {
          method: 'POST',
          skipAuth: true,
          ignoreAuthRedirect: true,
          body: { device_name: 'DairyMitra Web Admin Demo' },
        });

        if (!res.ok) {
          demoAdminBtn.disabled = false;
          demoAdminBtn.textContent = 'Explore Admin Demo';
          DM_UI.showAlert('admin-login-alert', res.message, res.status === 403 ? 'warning' : 'error');
          return;
        }

        window.sessionStorage.setItem('dm_admin_demo_token', res.data.token);
        window.location.href = 'demo-dashboard.html';
      });
    }
  }

  // 2. Admin Dashboard (KPIs, Separate Farmer & Admin Demo Toggles, System Announcements, Recent Farmers)
  async function initAdminDashboard() {
    const admin = await requireAdmin('dashboard', 'Admin Dashboard');
    if (!admin) return;

    const demoToggleBtn = document.getElementById('demo-toggle-btn');
    const demoStatusBadge = document.getElementById('demo-status-badge');
    const adminDemoToggleBtn = document.getElementById('admin-demo-toggle-btn');
    const adminDemoStatusBadge = document.getElementById('admin-demo-status-badge');
    const broadcastForm = document.getElementById('broadcast-form');
    let farmerDemoEnabled = true;
    let adminDemoEnabled = true;

    async function loadDashboard() {
      const res = await adminApi('/admin/dashboard');
      if (!res.ok) {
        DM_UI.showAlert('admin-dash-alert', res.message, 'error');
        return;
      }

      const d = res.data;
      const set = (id, v) => { const e = document.getElementById(id); if (e) e.textContent = v; };
      set('adm-total-farmers', String(d.farmers.total));
      set('adm-verified-farmers', `${d.farmers.verified} verified · ${d.farmers.pending} pending`);
      set('adm-active-premium', String(d.subscriptions.active_premium));
      set('adm-free-farmers', `${d.subscriptions.free_plan} on Free plan`);
      set('adm-revenue', DM_FMT.formatINR(d.revenue.verified_revenue_inr));
      set('adm-payments-meta', `${d.revenue.verified_payments_count} verified payments`);
      set('adm-total-milk', DM_FMT.formatLitres(d.dairy.total_milk_litres));
      set('adm-milk-meta', `${d.dairy.total_milk_records} entries · ${DM_FMT.formatINR(d.dairy.total_milk_value_inr)}`);

      farmerDemoEnabled = Boolean(d.demo.farmer_demo_enabled ?? d.demo.enabled);
      adminDemoEnabled = Boolean(d.demo.admin_demo_enabled);

      if (demoStatusBadge) {
        demoStatusBadge.className = farmerDemoEnabled ? 'badge badge-green' : 'badge badge-red';
        demoStatusBadge.textContent = farmerDemoEnabled ? 'ENABLED' : 'DISABLED';
      }
      if (demoToggleBtn) {
        demoToggleBtn.textContent = farmerDemoEnabled ? 'Disable Farmer Demo Login' : 'Enable Farmer Demo Login';
        demoToggleBtn.className = farmerDemoEnabled ? 'btn btn-danger btn-sm' : 'btn btn-primary btn-sm';
      }
      set('adm-farmer-demo-sessions', `${d.demo.active_farmer_sessions || 0} active farmer demo session(s)`);

      if (adminDemoStatusBadge) {
        adminDemoStatusBadge.className = adminDemoEnabled ? 'badge badge-green' : 'badge badge-red';
        adminDemoStatusBadge.textContent = adminDemoEnabled ? 'ENABLED' : 'DISABLED';
      }
      if (adminDemoToggleBtn) {
        adminDemoToggleBtn.textContent = adminDemoEnabled ? 'Disable Admin Demo Login' : 'Enable Admin Demo Login';
        adminDemoToggleBtn.className = adminDemoEnabled ? 'btn btn-danger btn-sm' : 'btn btn-primary btn-sm';
      }
      set('adm-admin-demo-sessions', `${d.demo.active_admin_sessions || 0} active admin demo session(s)`);

      const tbody = document.getElementById('adm-recent-farmers-tbody');
      if (tbody) {
        const list = d.recent_farmers || [];
        if (!list.length) {
          tbody.innerHTML = '<tr><td colspan="6" class="empty-state">No registered farmers yet.</td></tr>';
        } else {
          tbody.innerHTML = list
            .map(
              (f) => `
            <tr>
              <td><strong>${DM_FMT.escapeHtml(f.full_name)}</strong><br><small>${DM_FMT.escapeHtml(f.farmer_code)}</small></td>
              <td>${DM_FMT.escapeHtml(f.mobile)}</td>
              <td>${DM_FMT.escapeHtml(f.email || '-')}</td>
              <td><span class="badge ${f.email_verified ? 'badge-green' : 'badge-amber'}">${f.email_verified ? 'Verified' : 'Pending'}</span></td>
              <td><span class="badge ${f.status === 'active' ? 'badge-green' : f.status === 'suspended' ? 'badge-red' : 'badge-slate'}">${DM_FMT.escapeHtml(f.status)}</span></td>
              <td>${DM_FMT.formatIndianDate(f.created_at)}</td>
            </tr>
          `
            )
            .join('');
        }
      }
    }

    if (demoToggleBtn) {
      demoToggleBtn.addEventListener('click', async () => {
        demoToggleBtn.disabled = true;
        const res = await adminApi('/admin/settings/demo-login', {
          method: 'PUT',
          body: { farmer_demo_enabled: !farmerDemoEnabled },
        });
        demoToggleBtn.disabled = false;
        if (!res.ok) {
          DM_UI.showToast(res.message, 'error');
          return;
        }
        DM_UI.showToast(res.message, 'success');
        await loadDashboard();
      });
    }

    if (adminDemoToggleBtn) {
      adminDemoToggleBtn.addEventListener('click', async () => {
        adminDemoToggleBtn.disabled = true;
        const res = await adminApi('/admin/settings/demo-login', {
          method: 'PUT',
          body: { admin_demo_enabled: !adminDemoEnabled },
        });
        adminDemoToggleBtn.disabled = false;
        if (!res.ok) {
          DM_UI.showToast(res.message, 'error');
          return;
        }
        DM_UI.showToast(res.message, 'success');
        await loadDashboard();
      });
    }

    if (broadcastForm) {
      broadcastForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.showAlert('broadcast-alert', '');
        const btn = broadcastForm.querySelector('button[type="submit"]');
        btn.disabled = true;
        const res = await adminApi('/admin/notifications/broadcast', {
          method: 'POST',
          body: {
            title: broadcastForm.title.value.trim(),
            message: broadcastForm.message.value.trim(),
            target: broadcastForm.target.value,
          },
        });
        btn.disabled = false;
        if (!res.ok) {
          DM_UI.showAlert('broadcast-alert', res.message, 'error');
          return;
        }
        DM_UI.showAlert('broadcast-alert', res.message, 'success');
        broadcastForm.reset();
      });
    }

    await loadDashboard();
  }

  // 3. Farmer Management Page
  async function initAdminFarmers() {
    const admin = await requireAdmin('farmers', 'Farmer Management');
    if (!admin) return;

    const filterForm = document.getElementById('adm-farmer-filter');
    const detailCard = document.getElementById('adm-farmer-detail');

    async function loadFarmers() {
      const tbody = document.getElementById('adm-farmers-tbody');
      if (tbody) tbody.innerHTML = '<tr><td colspan="8" class="loading-state">Loading farmers...</td></tr>';

      const params = new URLSearchParams();
      if (filterForm) {
        if (filterForm.search.value.trim()) params.set('search', filterForm.search.value.trim());
        if (filterForm.status.value) params.set('status', filterForm.status.value);
        if (filterForm.verified.value !== '') params.set('verified', filterForm.verified.value);
      }

      const res = await adminApi('/admin/farmers' + (params.toString() ? `?${params.toString()}` : ''));
      if (!res.ok) {
        DM_UI.showAlert('adm-farmers-alert', res.message, 'error');
        return;
      }

      const farmers = res.data.farmers || [];
      if (!farmers.length) {
        if (tbody) tbody.innerHTML = '<tr><td colspan="8" class="empty-state">No farmers match the selected filter.</td></tr>';
        return;
      }

      if (tbody) {
        tbody.innerHTML = farmers
          .map(
            (f) => `
          <tr>
            <td><strong>${DM_FMT.escapeHtml(f.full_name)}</strong><br><small>${DM_FMT.escapeHtml(f.farmer_code)}</small></td>
            <td>${DM_FMT.escapeHtml(f.mobile)}<br><small>${DM_FMT.escapeHtml(f.email || '-')}</small></td>
            <td>${DM_FMT.escapeHtml([f.village, f.district].filter(Boolean).join(', ') || '-')}</td>
            <td><span class="badge ${f.email_verified ? 'badge-green' : 'badge-amber'}">${f.email_verified ? 'Verified' : 'Pending'}</span></td>
            <td><span class="badge ${f.status === 'active' ? 'badge-green' : f.status === 'suspended' ? 'badge-red' : 'badge-slate'}">${DM_FMT.escapeHtml(f.status)}</span></td>
            <td>${DM_FMT.escapeHtml(f.active_plan)}</td>
            <td class="num">${DM_FMT.formatLitres(f.total_litres)}</td>
            <td>
              <div class="inline-actions">
                <button type="button" class="btn btn-outline btn-sm" data-inspect-farmer="${Number(f.farmer_id)}">Inspect</button>
                ${
                  f.status !== 'active'
                    ? `<button type="button" class="btn btn-primary btn-sm" data-status-farmer="${Number(f.farmer_id)}" data-next-status="active">Activate</button>`
                    : `<button type="button" class="btn btn-danger btn-sm" data-status-farmer="${Number(f.farmer_id)}" data-next-status="suspended">Suspend</button>`
                }
              </div>
            </td>
          </tr>
        `
          )
          .join('');

        tbody.querySelectorAll('[data-inspect-farmer]').forEach((btn) => {
          btn.addEventListener('click', async () => {
            const id = Number(btn.getAttribute('data-inspect-farmer'));
            const dRes = await adminApi(`/admin/farmers/${id}`);
            if (!dRes.ok) {
              DM_UI.showToast(dRes.message || 'Unable to load farmer details.', 'error');
              return;
            }
            if (!detailCard) return;
            const fm = dRes.data.farmer;
            const st = dRes.data.stats;
            const sub = dRes.data.subscription;
            detailCard.classList.remove('hidden');
            detailCard.innerHTML = `
              <div class="card-header">
                <div>
                  <h3 class="card-title">${DM_FMT.escapeHtml(fm.full_name)} (${DM_FMT.escapeHtml(fm.farmer_code)})</h3>
                  <p class="card-subtitle">${DM_FMT.escapeHtml(fm.mobile)} · ${DM_FMT.escapeHtml(fm.email || '-')} · ${DM_FMT.escapeHtml(fm.dairy_name || 'No dairy society set')}</p>
                </div>
                <button type="button" class="btn btn-outline btn-sm" id="close-detail-btn">Close</button>
              </div>
              <div class="kpi-grid">
                <div class="kpi-card"><div class="kpi-label">Total Milk</div><div class="kpi-value">${DM_FMT.formatLitres(st.total_litres)}</div><div class="kpi-sub">${st.milk_entries} entries</div></div>
                <div class="kpi-card"><div class="kpi-label">Milk Income</div><div class="kpi-value">${DM_FMT.formatINR(st.total_income_inr)}</div></div>
                <div class="kpi-card"><div class="kpi-label">Expenses</div><div class="kpi-value">${DM_FMT.formatINR(st.total_expenses_inr)}</div></div>
                <div class="kpi-card"><div class="kpi-label">Plan &amp; Cattle</div><div class="kpi-value" style="font-size:1.1rem;">${DM_FMT.escapeHtml(sub.plan_name)}</div><div class="kpi-sub">Cows: ${fm.cow_count} · Buffaloes: ${fm.buffalo_count}</div></div>
              </div>
            `;
            document.getElementById('close-detail-btn').addEventListener('click', () => detailCard.classList.add('hidden'));
            detailCard.scrollIntoView({ behavior: 'smooth' });
          });
        });

        tbody.querySelectorAll('[data-status-farmer]').forEach((btn) => {
          btn.addEventListener('click', async () => {
            const id = Number(btn.getAttribute('data-status-farmer'));
            const nextStatus = btn.getAttribute('data-next-status');
            if (!window.confirm(`Change farmer #${id} status to "${nextStatus}"?`)) return;
            const sRes = await adminApi(`/admin/farmers/${id}/status`, {
              method: 'PUT',
              body: { status: nextStatus },
            });
            if (!sRes.ok) {
              DM_UI.showToast(sRes.message, 'error');
              return;
            }
            DM_UI.showToast(sRes.message, 'success');
            await loadFarmers();
          });
        });
      }
    }

    if (filterForm) {
      filterForm.addEventListener('submit', (e) => {
        e.preventDefault();
        loadFarmers();
      });
      const resetBtn = document.getElementById('adm-farmer-filter-reset');
      if (resetBtn) {
        resetBtn.addEventListener('click', () => {
          filterForm.reset();
          loadFarmers();
        });
      }
    }

    await loadFarmers();
  }

  // 4. Subscriptions & Payments Page (Verification Queue, Payment Settings, Manual Assignment)
  async function initAdminSubscriptions() {
    const admin = await requireAdmin('subscriptions', 'Subscriptions & Payments');
    if (!admin) return;

    // Tabs
    const tabButtons = document.querySelectorAll('[data-admin-tab]');
    tabButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const targetId = btn.getAttribute('data-admin-tab');
        tabButtons.forEach((b) => b.classList.remove('active'));
        document.querySelectorAll('.dm-tab-pane').forEach((p) => p.classList.remove('active'));

        btn.classList.add('active');
        const targetPane = document.getElementById(targetId);
        if (targetPane) targetPane.classList.add('active');
      });
    });

    // -------------------------------------------------------------------------
    // A. Manual Payment Requests Queue & Review Modal
    // -------------------------------------------------------------------------
    const reqFilterForm = document.getElementById('adm-pay-req-filter');
    const resetReqFilterBtn = document.getElementById('btn-reset-req-filter');
    const refreshReqsBtn = document.getElementById('btn-refresh-admin-requests');
    const pendingCountBadge = document.getElementById('adm-pending-count');
    const reqsTbody = document.getElementById('adm-payment-requests-tbody');

    const reviewModal = document.getElementById('review-modal');
    const closeReviewModalBtn = document.getElementById('btn-close-review-modal');
    const cancelReviewBtn = document.getElementById('btn-cancel-review');
    const rmAlert = document.getElementById('rm-alert');

    // Review Modal Fields
    const rmFarmerName = document.getElementById('rm-farmer-name');
    const rmFarmerMobile = document.getElementById('rm-farmer-mobile');
    const rmFarmerEmail = document.getElementById('rm-farmer-email');
    const rmDairyName = document.getElementById('rm-dairy-name');
    const rmPlanName = document.getElementById('rm-plan-name');
    const rmMethod = document.getElementById('rm-method');
    const rmAmount = document.getElementById('rm-amount');
    const rmSubmittedDate = document.getElementById('rm-submitted-date');
    const rmUuid = document.getElementById('rm-uuid');
    const rmSubmittedUtr = document.getElementById('rm-submitted-utr');
    const rmDetectedUtr = document.getElementById('rm-detected-utr');
    const rmOcrBadge = document.getElementById('rm-ocr-badge');
    const rmScreenshotImg = document.getElementById('rm-screenshot-img');
    const rmScreenshotLink = document.getElementById('rm-screenshot-link');

    const rmActionPanel = document.getElementById('rm-action-panel');
    const rmReviewedPanel = document.getElementById('rm-reviewed-panel');
    const rmAdminNotes = document.getElementById('rm-admin-notes');
    const rmConfirmCheckbox = document.getElementById('rm-confirm-checkbox');
    const btnApprovePayment = document.getElementById('btn-approve-payment');
    const btnOpenRejectPanel = document.getElementById('btn-open-reject-panel');
    const rmRejectPanel = document.getElementById('rm-reject-panel');
    const rmRejectionReason = document.getElementById('rm-rejection-reason');
    const btnCancelRejectPanel = document.getElementById('btn-cancel-reject-panel');
    const btnConfirmReject = document.getElementById('btn-confirm-reject');

    let activeReviewRequestId = null;

    function openReviewModal() {
      if (reviewModal) {
        reviewModal.classList.add('open');
        document.body.style.overflow = 'hidden';
      }
    }

    function closeReviewModal() {
      if (reviewModal) {
        reviewModal.classList.remove('open');
        document.body.style.overflow = '';
      }
      activeReviewRequestId = null;
      if (rmAlert) {
        rmAlert.className = 'alert hidden';
        rmAlert.textContent = '';
      }
      if (rmRejectPanel) rmRejectPanel.style.display = 'none';
      if (rmConfirmCheckbox) rmConfirmCheckbox.checked = false;
      if (btnApprovePayment) btnApprovePayment.disabled = true;
      if (rmAdminNotes) rmAdminNotes.value = '';
      if (rmRejectionReason) rmRejectionReason.value = '';
    }

    if (closeReviewModalBtn) closeReviewModalBtn.addEventListener('click', closeReviewModal);
    if (cancelReviewBtn) cancelReviewBtn.addEventListener('click', closeReviewModal);
    if (reviewModal) {
      reviewModal.addEventListener('click', (e) => {
        if (e.target === reviewModal) closeReviewModal();
      });
    }

    if (rmConfirmCheckbox && btnApprovePayment) {
      rmConfirmCheckbox.addEventListener('change', () => {
        btnApprovePayment.disabled = !rmConfirmCheckbox.checked;
      });
    }

    if (btnOpenRejectPanel && rmRejectPanel) {
      btnOpenRejectPanel.addEventListener('click', () => {
        rmRejectPanel.style.display = rmRejectPanel.style.display === 'none' ? 'block' : 'none';
        if (rmRejectPanel.style.display === 'block' && rmRejectionReason) {
          rmRejectionReason.focus();
        }
      });
    }

    if (btnCancelRejectPanel && rmRejectPanel) {
      btnCancelRejectPanel.addEventListener('click', () => {
        rmRejectPanel.style.display = 'none';
      });
    }

    // Load Admin Payment Requests List
    async function loadAdminPaymentRequests() {
      if (!reqsTbody) return;
      reqsTbody.innerHTML = '<tr><td colspan="8" class="loading-state">Loading payment requests...</td></tr>';

      const params = new URLSearchParams();
      if (reqFilterForm) {
        const search = (reqFilterForm.search.value || '').trim();
        const status = reqFilterForm.status.value;
        const ocr = reqFilterForm.ocr_status.value;
        if (search) params.set('search', search);
        if (status && status !== 'all') params.set('status', status);
        if (ocr && ocr !== 'all') params.set('ocr_status', ocr);
      }

      const res = await adminApi('/admin/payment-requests' + (params.toString() ? `?${params.toString()}` : ''));
      if (!res.ok) {
        reqsTbody.innerHTML = `<tr><td colspan="8" class="empty-state">Unable to load requests: ${DM_FMT.escapeHtml(res.message)}</td></tr>`;
        return;
      }

      const requests = (res.data && res.data.requests) || [];

      // Update pending count badge
      const pendingCount = requests.filter((r) => r.verification_status === 'pending_review').length;
      if (pendingCountBadge) pendingCountBadge.textContent = String(pendingCount);

      if (!requests.length) {
        reqsTbody.innerHTML = '<tr><td colspan="8" class="empty-state">No payment requests match the selected filters.</td></tr>';
        return;
      }

      reqsTbody.innerHTML = requests
        .map((r) => {
          let ocrBadge = '<span class="badge-ocr-manual">Manual Check</span>';
          if (r.utr_comparison_status === 'matched') {
            ocrBadge = '<span class="badge-ocr-matched">✓ Matched</span>';
          } else if (r.utr_comparison_status === 'mismatched') {
            ocrBadge = '<span class="badge-ocr-mismatched">✗ Mismatched</span>';
          } else if (r.utr_comparison_status === 'not_detected') {
            ocrBadge = '<span class="badge-ocr-manual">Not Detected</span>';
          }

          let statusBadge = '<span class="badge-status-pending">Pending Review</span>';
          if (r.verification_status === 'approved') {
            statusBadge = '<span class="badge-status-approved">Approved</span>';
          } else if (r.verification_status === 'rejected') {
            statusBadge = '<span class="badge-status-rejected">Rejected</span>';
          }

          const methodLabel = r.payment_method === 'bank_transfer' ? 'Bank' : 'UPI';

          return `
            <tr>
              <td>${DM_FMT.formatIndianDateTime(r.created_at)}</td>
              <td>
                <strong>${DM_FMT.escapeHtml(r.farmer_name || 'Farmer #' + r.farmer_id)}</strong><br>
                <small>${DM_FMT.escapeHtml(r.farmer_mobile || '-')}</small>
              </td>
              <td>
                <strong>${DM_FMT.escapeHtml(r.plan_name || r.plan_code)}</strong><br>
                <span class="num">${DM_FMT.formatINR(r.submitted_amount)}</span>
              </td>
              <td><span class="badge badge-slate">${DM_FMT.escapeHtml(methodLabel)}</span></td>
              <td><code style="font-weight:700; font-size:0.88rem;">${DM_FMT.escapeHtml(r.utr_number)}</code></td>
              <td>${ocrBadge}</td>
              <td>${statusBadge}</td>
              <td>
                <button type="button" class="btn btn-outline btn-sm" data-inspect-req="${Number(r.id)}">Review</button>
              </td>
            </tr>
          `;
        })
        .join('');

      reqsTbody.querySelectorAll('[data-inspect-req]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const reqId = Number(btn.getAttribute('data-inspect-req'));
          await openRequestDetail(reqId);
        });
      });
    }

    // Open Request Inspection Modal
    async function openRequestDetail(reqId) {
      DM_UI.showAlert(rmAlert, '');
      const res = await adminApi(`/admin/payment-requests/${reqId}`);
      if (!res.ok || !res.data || !res.data.payment_request) {
        DM_UI.showToast(res.message || 'Unable to load payment request.', 'error');
        return;
      }

      const req = res.data.payment_request;
      activeReviewRequestId = req.id;

      if (rmFarmerName) rmFarmerName.textContent = req.farmer_name || '-';
      if (rmFarmerMobile) rmFarmerMobile.textContent = req.farmer_mobile || '-';
      if (rmFarmerEmail) rmFarmerEmail.textContent = req.farmer_email || '-';
      if (rmDairyName) rmDairyName.textContent = req.dairy_name || '-';

      if (rmPlanName) rmPlanName.textContent = req.plan_name || req.plan_code;
      if (rmMethod) rmMethod.textContent = req.payment_method === 'bank_transfer' ? 'Bank Account Transfer' : 'UPI Payment';
      if (rmAmount) rmAmount.textContent = DM_FMT.formatINR(req.submitted_amount);
      if (rmSubmittedDate) rmSubmittedDate.textContent = DM_FMT.formatIndianDateTime(req.created_at);
      if (rmUuid) rmUuid.textContent = req.request_uuid;

      if (rmSubmittedUtr) rmSubmittedUtr.textContent = req.utr_number;
      if (rmDetectedUtr) rmDetectedUtr.textContent = req.detected_utr_number || 'None detected';

      let ocrBadgeHtml = '<span class="badge-ocr-manual">Manual Check Required (OCR Unavailable)</span>';
      if (req.utr_comparison_status === 'matched') {
        ocrBadgeHtml = '<span class="badge-ocr-matched">✓ Match (Entered UTR matches Screenshot)</span>';
      } else if (req.utr_comparison_status === 'mismatched') {
        ocrBadgeHtml = '<span class="badge-ocr-mismatched">✗ Mismatch (Entered UTR differs from Screenshot)</span>';
      } else if (req.utr_comparison_status === 'not_detected') {
        ocrBadgeHtml = '<span class="badge-ocr-manual">Manual Check (UTR text not identified in image)</span>';
      }
      if (rmOcrBadge) rmOcrBadge.innerHTML = ocrBadgeHtml;

      if (rmScreenshotImg && rmScreenshotLink) {
        rmScreenshotImg.src = req.screenshot_url || '';
        rmScreenshotLink.href = req.screenshot_url || '#';
      }

      // Check verification status
      if (req.verification_status === 'pending_review') {
        if (rmActionPanel) rmActionPanel.style.display = 'block';
        if (rmReviewedPanel) rmReviewedPanel.style.display = 'none';
        if (rmConfirmCheckbox) rmConfirmCheckbox.checked = false;
        if (btnApprovePayment) btnApprovePayment.disabled = true;
        if (rmRejectPanel) rmRejectPanel.style.display = 'none';
      } else {
        if (rmActionPanel) rmActionPanel.style.display = 'none';
        if (rmReviewedPanel) {
          rmReviewedPanel.style.display = 'block';
          const isApp = req.verification_status === 'approved';
          rmReviewedPanel.style.background = isApp ? '#f0fdf4' : '#fef2f2';
          rmReviewedPanel.style.border = isApp ? '1px solid #bbf7d0' : '1px solid #fecaca';
          rmReviewedPanel.innerHTML = `
            <div style="font-weight:700; color:${isApp ? '#166534' : '#991b1b'}; margin-bottom:6px;">
              Request Status: ${isApp ? 'APPROVED & ACTIVE' : 'REJECTED'}
            </div>
            <div style="font-size:0.88rem; color:#475569; line-height:1.5;">
              <div>Reviewed By: ${DM_FMT.escapeHtml(req.reviewer_name || 'Admin #' + req.reviewed_by)} on ${DM_FMT.formatIndianDateTime(req.reviewed_at)}</div>
              ${req.admin_notes ? `<div>Admin Notes: ${DM_FMT.escapeHtml(req.admin_notes)}</div>` : ''}
              ${req.rejection_reason ? `<div style="color:#991b1b; margin-top:4px;"><strong>Rejection Reason:</strong> ${DM_FMT.escapeHtml(req.rejection_reason)}</div>` : ''}
            </div>
          `;
        }
      }

      openReviewModal();
    }

    // Approve Payment Request Action
    if (btnApprovePayment) {
      btnApprovePayment.addEventListener('click', async () => {
        if (!activeReviewRequestId) return;
        DM_UI.showAlert(rmAlert, '');

        if (!rmConfirmCheckbox.checked) {
          DM_UI.showAlert(rmAlert, 'You must confirm that you have checked the bank statement before approving.', 'warning');
          return;
        }

        btnApprovePayment.disabled = true;
        btnApprovePayment.textContent = 'Approving & Activating...';

        const res = await adminApi(`/admin/payment-requests/${activeReviewRequestId}/approve`, {
          method: 'POST',
          body: {
            confirm_verified: true,
            admin_notes: (rmAdminNotes ? rmAdminNotes.value : '').trim(),
          },
        });

        btnApprovePayment.disabled = false;
        btnApprovePayment.textContent = 'Approve & Activate Premium';

        if (!res.ok) {
          DM_UI.showAlert(rmAlert, res.message, 'error');
          return;
        }

        closeReviewModal();
        DM_UI.showAlert('adm-subs-alert', res.message, 'success');
        DM_UI.showToast('Payment approved. Premium subscription activated.', 'success');

        await Promise.all([
          loadAdminPaymentRequests(),
          loadSubs(),
        ]);
      });
    }

    // Confirm Reject Payment Request Action
    if (btnConfirmReject) {
      btnConfirmReject.addEventListener('click', async () => {
        if (!activeReviewRequestId) return;
        DM_UI.showAlert(rmAlert, '');

        const reason = (rmRejectionReason ? rmRejectionReason.value : '').trim();
        if (!reason || reason.length < 5) {
          DM_UI.showAlert(rmAlert, 'Please provide a clear rejection reason (minimum 5 characters).', 'error');
          if (rmRejectionReason) rmRejectionReason.focus();
          return;
        }

        btnConfirmReject.disabled = true;
        btnConfirmReject.textContent = 'Rejecting...';

        const res = await adminApi(`/admin/payment-requests/${activeReviewRequestId}/reject`, {
          method: 'POST',
          body: {
            rejection_reason: reason,
            admin_notes: (rmAdminNotes ? rmAdminNotes.value : '').trim(),
          },
        });

        btnConfirmReject.disabled = false;
        btnConfirmReject.textContent = 'Confirm Rejection';

        if (!res.ok) {
          DM_UI.showAlert(rmAlert, res.message, 'error');
          return;
        }

        closeReviewModal();
        DM_UI.showAlert('adm-subs-alert', 'Payment request rejected and farmer notified.', 'warning');
        DM_UI.showToast('Payment request rejected.', 'info');

        await loadAdminPaymentRequests();
      });
    }

    // Filter Form Handlers
    if (reqFilterForm) {
      reqFilterForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        await loadAdminPaymentRequests();
      });
    }

    if (resetReqFilterBtn && reqFilterForm) {
      resetReqFilterBtn.addEventListener('click', async () => {
        reqFilterForm.reset();
        await loadAdminPaymentRequests();
      });
    }

    if (refreshReqsBtn) {
      refreshReqsBtn.addEventListener('click', async () => {
        refreshReqsBtn.disabled = true;
        refreshReqsBtn.textContent = 'Refreshing...';
        await loadAdminPaymentRequests();
        refreshReqsBtn.disabled = false;
        refreshReqsBtn.textContent = 'Refresh Queue';
      });
    }

    // -------------------------------------------------------------------------
    // B. Payment Settings & QR Code Configuration
    // -------------------------------------------------------------------------
    const settingsForm = document.getElementById('adm-payment-settings-form');
    const settingsAlert = document.getElementById('adm-settings-alert');
    const setUpiId = document.getElementById('set-upi-id');
    const setUpiQr = document.getElementById('set-upi-qr');
    const setQrPreview = document.getElementById('set-qr-preview');
    const setQrNone = document.getElementById('set-qr-none');
    const setUpiEnabled = document.getElementById('set-upi-enabled');
    const setAccHolder = document.getElementById('set-acc-holder');
    const setBankName = document.getElementById('set-bank-name');
    const setAccNo = document.getElementById('set-acc-no');
    const setIfsc = document.getElementById('set-ifsc');
    const setBankEnabled = document.getElementById('set-bank-enabled');
    const setInstructions = document.getElementById('set-instructions');
    const btnSaveSettings = document.getElementById('btn-save-payment-settings');

    async function loadPaymentSettings() {
      const res = await adminApi('/admin/payment-settings');
      if (res.ok && res.data) {
        const s = res.data;
        if (setUpiId) setUpiId.value = s.upi_id || '';
        if (setAccHolder) setAccHolder.value = s.account_holder_name || '';
        if (setBankName) setBankName.value = s.bank_name || '';
        if (setAccNo) setAccNo.value = s.account_number || '';
        if (setIfsc) setIfsc.value = s.ifsc_code || '';
        if (setInstructions) setInstructions.value = s.payment_instructions || '';
        if (setUpiEnabled) setUpiEnabled.checked = Boolean(s.upi_enabled);
        if (setBankEnabled) setBankEnabled.checked = Boolean(s.bank_transfer_enabled);

        if (s.upi_qr_path) {
          const baseUrl = DM_CONFIG.API_BASE_URL.replace(/\/api\/v1\/?$/, '');
          const qrUrl = `${baseUrl}/${s.upi_qr_path.replace(/^\/+/, '')}`;
          if (setQrPreview) {
            setQrPreview.src = qrUrl;
            setQrPreview.style.display = 'block';
          }
          if (setQrNone) setQrNone.style.display = 'none';
        } else {
          if (setQrPreview) setQrPreview.style.display = 'none';
          if (setQrNone) setQrNone.style.display = 'inline';
        }
      }
    }

    if (setUpiQr && setQrPreview) {
      setUpiQr.addEventListener('change', () => {
        const f = setUpiQr.files && setUpiQr.files[0];
        if (f) {
          const reader = new FileReader();
          reader.onload = (e) => {
            setQrPreview.src = e.target.result;
            setQrPreview.style.display = 'block';
            if (setQrNone) setQrNone.style.display = 'none';
          };
          reader.readAsDataURL(f);
        }
      });
    }

    if (settingsForm) {
      settingsForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.showAlert(settingsAlert, '');

        const formData = new FormData();
        formData.append('upi_id', (setUpiId.value || '').trim());
        formData.append('account_holder_name', (setAccHolder.value || '').trim());
        formData.append('bank_name', (setBankName.value || '').trim());
        formData.append('account_number', (setAccNo.value || '').trim());
        formData.append('ifsc_code', (setIfsc.value || '').trim());
        formData.append('payment_instructions', (setInstructions.value || '').trim());
        formData.append('upi_enabled', setUpiEnabled.checked ? '1' : '0');
        formData.append('bank_transfer_enabled', setBankEnabled.checked ? '1' : '0');

        const qrFile = setUpiQr.files && setUpiQr.files[0];
        if (qrFile) {
          if (qrFile.size > 5242880) {
            DM_UI.showAlert(settingsAlert, 'QR image exceeds 5 MB. Please select a smaller file.', 'error');
            return;
          }
          formData.append('upi_qr', qrFile);
        }

        btnSaveSettings.disabled = true;
        btnSaveSettings.textContent = 'Saving Settings...';

        const res = await adminApi('/admin/payment-settings', {
          method: 'POST',
          body: formData,
        });

        btnSaveSettings.disabled = false;
        btnSaveSettings.textContent = 'Save Payment Settings';

        if (!res.ok) {
          DM_UI.showAlert(settingsAlert, res.message, 'error');
          return;
        }

        DM_UI.showAlert(settingsAlert, 'Payment settings saved successfully.', 'success');
        DM_UI.showToast('Payment settings updated.', 'success');
        await loadPaymentSettings();
      });
    }

    // -------------------------------------------------------------------------
    // C. Existing Plan Assignment & Tables
    // -------------------------------------------------------------------------
    const assignForm = document.getElementById('adm-assign-plan-form');

    async function loadSubs() {
      const res = await adminApi('/admin/subscriptions');
      if (!res.ok) {
        DM_UI.showAlert('adm-subs-alert', res.message, 'error');
        return;
      }

      const subBody = document.getElementById('adm-subs-tbody');
      const payBody = document.getElementById('adm-pay-tbody');
      const subs = res.data.subscriptions || [];
      const payments = res.data.payments || [];

      if (subBody) {
        subBody.innerHTML = subs.length
          ? subs
              .map(
                (s) => `
            <tr>
              <td>#${Number(s.farmer_id)} · <strong>${DM_FMT.escapeHtml(s.full_name)}</strong><br><small>${DM_FMT.escapeHtml(s.mobile)}</small></td>
              <td>${DM_FMT.escapeHtml(s.plan_name)}</td>
              <td><span class="badge ${s.status === 'active' ? 'badge-green' : 'badge-slate'}">${DM_FMT.escapeHtml(s.status)}</span></td>
              <td>${DM_FMT.escapeHtml(s.activated_by)}</td>
              <td>${s.expiry_date ? DM_FMT.formatIndianDate(s.expiry_date) : 'No expiry'}</td>
            </tr>
          `
              )
              .join('')
          : '<tr><td colspan="5" class="empty-state">No farmer subscriptions found.</td></tr>';
      }

      if (payBody) {
        payBody.innerHTML = payments.length
          ? payments
              .map(
                (p) => `
            <tr>
              <td>${DM_FMT.formatIndianDateTime(p.created_at)}</td>
              <td>${DM_FMT.escapeHtml(p.full_name)} (${DM_FMT.escapeHtml(p.mobile)})</td>
              <td>${DM_FMT.escapeHtml(p.plan_name)}</td>
              <td>${DM_FMT.escapeHtml(p.provider_order_id)}</td>
              <td class="num"><strong>${DM_FMT.formatINR(p.amount_inr)}</strong></td>
              <td><span class="badge ${p.status === 'verified' ? 'badge-green' : 'badge-amber'}">${DM_FMT.escapeHtml(p.status)}</span></td>
            </tr>
          `
              )
              .join('')
          : '<tr><td colspan="6" class="empty-state">No payment records yet.</td></tr>';
      }
    }

    if (assignForm) {
      assignForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.showAlert('adm-subs-alert', '');
        const res = await adminApi('/admin/subscriptions/assign', {
          method: 'POST',
          body: {
            farmer_id: Number(assignForm.farmer_id.value),
            plan_code: assignForm.plan_code.value,
            admin_notes: assignForm.admin_notes.value.trim(),
          },
        });
        if (!res.ok) {
          DM_UI.showAlert('adm-subs-alert', res.message, 'error');
          return;
        }
        DM_UI.showAlert('adm-subs-alert', res.message, 'success');
        assignForm.reset();
        await loadSubs();
      });
    }

    await Promise.all([
      loadAdminPaymentRequests(),
      loadPaymentSettings(),
      loadSubs(),
    ]);
  }

  // 5. Platform Reports Page
  async function initAdminReports() {
    const admin = await requireAdmin('reports', 'Platform Reports');
    if (!admin) return;

    const res = await adminApi('/admin/reports');
    if (!res.ok) {
      DM_UI.showAlert('adm-rep-alert', res.message, 'error');
      return;
    }

    const r = res.data;
    const regBody = document.getElementById('adm-reg-tbody');
    const milkBody = document.getElementById('adm-milk-tbody');
    const planBars = document.getElementById('adm-plan-bars');
    const revBody = document.getElementById('adm-rev-tbody');

    if (regBody) {
      const rows = r.registrations_by_month || [];
      regBody.innerHTML = rows.length
        ? rows.map((x) => `<tr><td>${DM_FMT.escapeHtml(x.month)}</td><td class="num"><strong>${Number(x.registrations)}</strong></td></tr>`).join('')
        : '<tr><td colspan="2" class="empty-state">No farmer registrations yet.</td></tr>';
    }

    if (milkBody) {
      const rows = r.milk_by_month || [];
      milkBody.innerHTML = rows.length
        ? rows
            .map(
              (x) => `
          <tr>
            <td>${DM_FMT.escapeHtml(x.month)}</td>
            <td class="num">${Number(x.entries)}</td>
            <td class="num">${DM_FMT.formatLitres(x.total_litres)}</td>
            <td class="num"><strong>${DM_FMT.formatINR(x.total_income_inr)}</strong></td>
          </tr>
        `
            )
            .join('')
        : '<tr><td colspan="4" class="empty-state">No real farmer milk records yet.</td></tr>';
    }

    if (planBars) {
      const plans = r.subscriptions_by_plan || [];
      const maxP = Math.max(...plans.map((p) => Number(p.active_count || 0)), 1);
      planBars.innerHTML = plans
        .map(
          (p) => `
        <div>
          <div class="bar-row-head">
            <span>${DM_FMT.escapeHtml(p.name)}</span>
            <strong>${Number(p.active_count)} active</strong>
          </div>
          <div class="bar-track"><div class="bar-fill" style="width:${Math.round((Number(p.active_count) / maxP) * 100)}%"></div></div>
        </div>
      `
        )
        .join('');
    }

    if (revBody) {
      const rows = r.revenue_by_status || [];
      revBody.innerHTML = rows.length
        ? rows
            .map(
              (x) => `
          <tr>
            <td>${DM_FMT.escapeHtml(x.status)}</td>
            <td class="num">${Number(x.count)}</td>
            <td class="num"><strong>${DM_FMT.formatINR(x.total_inr)}</strong></td>
          </tr>
        `
            )
            .join('')
        : '<tr><td colspan="3" class="empty-state">No payment transactions recorded yet.</td></tr>';
    }
  }

  global.DM_ADMIN = {
    initAdminLogin,
    initAdminDashboard,
    initAdminFarmers,
    initAdminSubscriptions,
    initAdminReports,
  };
})(window);
