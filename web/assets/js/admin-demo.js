/* ==========================================================================
   DairyMitra — Isolated Read-Only Admin Demo Dashboard Controller
   Uses ONLY /api/v1/admin/demo/* endpoints (zero access to real platform data)
   ========================================================================== */
(function () {
  'use strict';

  const TOKEN_KEY = 'dm_admin_demo_token';
  const READONLY_MSG = 'This is a read-only Admin Demo session. Sign in with an authorized administrator account to manage live DairyMitra platform data.';

  function getToken() {
    return window.sessionStorage.getItem(TOKEN_KEY);
  }

  async function demoAdminGet(path) {
    const token = getToken();
    try {
      const resp = await fetch(DM_CONFIG.API_BASE_URL + path, {
        method: 'GET',
        headers: {
          'X-Client-Type': 'web',
          ...(token ? { Authorization: `Bearer ${token}` } : {}),
        },
      });
      const json = await resp.json().catch(() => ({ success: false, message: 'Invalid response' }));
      if (resp.status === 401 || resp.status === 403) {
        window.sessionStorage.removeItem(TOKEN_KEY);
        window.location.href = 'login.html?reason=admin_auth_required';
      }
      return { ok: resp.ok && Boolean(json.success), status: resp.status, message: json.message, data: json.data || {} };
    } catch (_) {
      return { ok: false, status: 0, message: 'Unable to reach DairyMitra server.', data: {} };
    }
  }

  function switchSection(sectionKey) {
    const validKeys = ['overview', 'farmers', 'subscriptions', 'reports', 'notifications', 'settings'];
    const key = validKeys.includes(sectionKey) ? sectionKey : 'overview';
    document.querySelectorAll('[data-demo-section]').forEach((sec) => {
      sec.classList.toggle('hidden', sec.getAttribute('data-demo-section') !== key);
    });
    document.querySelectorAll('.sidebar-nav [data-demo-nav]').forEach((nav) => {
      nav.classList.toggle('active', nav.getAttribute('data-demo-nav') === key);
    });
    const sidebar = document.getElementById('adm-demo-sidebar');
    const backdrop = document.getElementById('adm-demo-backdrop');
    if (sidebar) sidebar.classList.remove('open');
    if (backdrop) backdrop.classList.remove('open');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function loadSampleFarmers() {
    const form = document.getElementById('demo-farmer-filter');
    const params = new URLSearchParams();
    if (form) {
      if (form.search.value.trim()) params.set('search', form.search.value.trim());
      if (form.status.value) params.set('status', form.status.value);
      if (form.verified.value !== '') params.set('verified', form.verified.value);
    }

    const res = await demoAdminGet('/admin/demo/farmers' + (params.toString() ? `?${params.toString()}` : ''));
    const tbody = document.getElementById('demo-farmers-tbody');
    if (!res.ok) {
      DM_UI.showAlert('demo-admin-alert', res.message || 'Unable to load sample farmers.', 'error');
      return;
    }
    if (!tbody) return;

    const list = res.data.farmers || [];
    if (!list.length) {
      tbody.innerHTML = '<tr><td colspan="7" class="empty-state">No sample farmers match this filter.</td></tr>';
      return;
    }

    tbody.innerHTML = list
      .map(
        (f) => `
      <tr>
        <td><strong>${DM_FMT.escapeHtml(f.full_name)}</strong><br><small>${DM_FMT.escapeHtml(f.farmer_code)}</small></td>
        <td>${DM_FMT.escapeHtml(f.mobile)}<br><small>${DM_FMT.escapeHtml(f.email)}</small></td>
        <td>${DM_FMT.escapeHtml(f.village)}, ${DM_FMT.escapeHtml(f.district)}</td>
        <td><span class="badge ${f.email_verified ? 'badge-green' : 'badge-amber'}">${f.email_verified ? 'Verified' : 'Pending'}</span></td>
        <td><span class="badge ${f.status === 'active' ? 'badge-green' : f.status === 'suspended' ? 'badge-red' : 'badge-slate'}">${DM_FMT.escapeHtml(f.status)}</span></td>
        <td>${DM_FMT.escapeHtml(f.active_plan)}</td>
        <td>
          <div class="inline-actions">
            <button type="button" class="btn btn-outline btn-sm" data-demo-inspect="${Number(f.farmer_id)}">Inspect Profile</button>
            <button type="button" class="btn btn-danger btn-sm" disabled title="${DM_FMT.escapeHtml(READONLY_MSG)}">Read-Only</button>
          </div>
        </td>
      </tr>
    `
      )
      .join('');

    tbody.querySelectorAll('[data-demo-inspect]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const id = Number(btn.getAttribute('data-demo-inspect'));
        const dRes = await demoAdminGet(`/admin/demo/farmers/${id}`);
        const detailBox = document.getElementById('demo-farmer-detail');
        if (!dRes.ok || !detailBox) return;
        const fm = dRes.data.farmer;
        const st = dRes.data.stats;
        const sub = dRes.data.subscription;

        detailBox.classList.remove('hidden');
        detailBox.innerHTML = `
          <div class="card-header">
            <div>
              <h3 class="card-title">${DM_FMT.escapeHtml(fm.full_name)} <span class="badge badge-amber">SAMPLE PROFILE</span></h3>
              <p class="card-subtitle">${DM_FMT.escapeHtml(fm.farmer_code)} · ${DM_FMT.escapeHtml(fm.dairy_name)} · ${DM_FMT.escapeHtml(fm.village)}, ${DM_FMT.escapeHtml(fm.district)}, ${DM_FMT.escapeHtml(fm.state)}</p>
            </div>
            <button type="button" class="btn btn-outline btn-sm" id="demo-detail-close">Close</button>
          </div>
          <div class="kpi-grid">
            <div class="kpi-card"><div class="kpi-label">Total Milk</div><div class="kpi-value">${DM_FMT.formatLitres(st.total_litres)}</div><div class="kpi-sub">${st.milk_entries} sample entries</div></div>
            <div class="kpi-card"><div class="kpi-label">Milk Income</div><div class="kpi-value">${DM_FMT.formatINR(st.total_income_inr)}</div></div>
            <div class="kpi-card"><div class="kpi-label">Expenses</div><div class="kpi-value">${DM_FMT.formatINR(st.total_expenses_inr)}</div></div>
            <div class="kpi-card"><div class="kpi-label">Plan &amp; Cattle</div><div class="kpi-value" style="font-size:1.1rem;">${DM_FMT.escapeHtml(sub.plan_name)}</div><div class="kpi-sub">Cows: ${fm.cow_count} · Buffaloes: ${fm.buffalo_count}</div></div>
          </div>
        `;
        document.getElementById('demo-detail-close').addEventListener('click', () => detailBox.classList.add('hidden'));
        detailBox.scrollIntoView({ behavior: 'smooth' });
      });
    });
  }

  async function initAdminDemoDashboard() {
    if (!getToken()) {
      window.location.href = 'login.html?reason=admin_auth_required';
      return;
    }

    const meRes = await demoAdminGet('/admin/demo/me');
    if (!meRes.ok) return;

    // Bind navigation tabs & mobile drawer
    document.querySelectorAll('[data-demo-nav]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        switchSection(btn.getAttribute('data-demo-nav'));
      });
    });

    const menuBtn = document.getElementById('adm-demo-menu-btn');
    const closeBtn = document.getElementById('adm-demo-close-btn');
    const sidebar = document.getElementById('adm-demo-sidebar');
    const backdrop = document.getElementById('adm-demo-backdrop');
    if (menuBtn && sidebar) {
      menuBtn.addEventListener('click', () => {
        sidebar.classList.add('open');
        if (backdrop) backdrop.classList.add('open');
      });
    }
    const hideDrawer = () => {
      if (sidebar) sidebar.classList.remove('open');
      if (backdrop) backdrop.classList.remove('open');
    };
    if (closeBtn) closeBtn.addEventListener('click', hideDrawer);
    if (backdrop) backdrop.addEventListener('click', hideDrawer);

    // Exit Admin Demo (revokes demo token cleanly)
    const exitBtns = document.querySelectorAll('[data-exit-admin-demo]');
    exitBtns.forEach((btn) => {
      btn.addEventListener('click', async () => {
        const tok = getToken();
        if (tok) {
          await fetch(DM_CONFIG.API_BASE_URL + '/auth/logout', {
            method: 'POST',
            headers: { Authorization: `Bearer ${tok}`, 'Content-Type': 'application/json' },
            body: '{}',
          }).catch(() => {});
        }
        window.sessionStorage.removeItem(TOKEN_KEY);
        window.location.href = 'login.html?reason=logged_out';
      });
    });

    // Load all isolated fictional demo views in parallel
    const [dashRes, subsRes, repRes, notifRes, setRes] = await Promise.all([
      demoAdminGet('/admin/demo/dashboard'),
      demoAdminGet('/admin/demo/subscriptions'),
      demoAdminGet('/admin/demo/reports'),
      demoAdminGet('/admin/demo/notifications'),
      demoAdminGet('/admin/demo/settings'),
    ]);

    if (dashRes.ok) {
      const d = dashRes.data;
      const set = (id, v) => { const e = document.getElementById(id); if (e) e.textContent = v; };
      set('demo-kpi-farmers', String(d.farmers.total));
      set('demo-kpi-verified', `${d.farmers.verified} verified · ${d.farmers.pending} pending`);
      set('demo-kpi-premium', String(d.subscriptions.active_premium));
      set('demo-kpi-free', `${d.subscriptions.free_plan} on Free plan`);
      set('demo-kpi-revenue', DM_FMT.formatINR(d.revenue.verified_revenue_inr));
      set('demo-kpi-payments', `${d.revenue.verified_payments_count} sample verified payments`);
      set('demo-kpi-milk', DM_FMT.formatLitres(d.dairy.total_milk_litres));
      set('demo-kpi-milk-val', `${d.dairy.total_milk_records} records · ${DM_FMT.formatINR(d.dairy.total_milk_value_inr)}`);
    }

    await loadSampleFarmers();

    const filterForm = document.getElementById('demo-farmer-filter');
    if (filterForm) {
      filterForm.addEventListener('submit', (e) => {
        e.preventDefault();
        loadSampleFarmers();
      });
      const resetBtn = document.getElementById('demo-farmer-filter-reset');
      if (resetBtn) {
        resetBtn.addEventListener('click', () => {
          filterForm.reset();
          loadSampleFarmers();
        });
      }
    }

    if (subsRes.ok) {
      const subBody = document.getElementById('demo-subs-tbody');
      const payBody = document.getElementById('demo-pay-tbody');
      if (subBody) {
        subBody.innerHTML = (subsRes.data.subscriptions || [])
          .map(
            (s) => `
          <tr>
            <td><strong>${DM_FMT.escapeHtml(s.full_name)}</strong><br><small>${DM_FMT.escapeHtml(s.mobile)}</small></td>
            <td>${DM_FMT.escapeHtml(s.plan_name)}</td>
            <td><span class="badge badge-green">${DM_FMT.escapeHtml(s.status)}</span></td>
            <td>${DM_FMT.escapeHtml(s.activated_by)}</td>
            <td>${s.expiry_date ? DM_FMT.formatIndianDate(s.expiry_date) : 'No expiry'}</td>
          </tr>
        `
          )
          .join('');
      }
      if (payBody) {
        payBody.innerHTML = (subsRes.data.payments || [])
          .map(
            (p) => `
          <tr>
            <td>${DM_FMT.formatIndianDateTime(p.created_at)}</td>
            <td>${DM_FMT.escapeHtml(p.full_name)}</td>
            <td>${DM_FMT.escapeHtml(p.plan_name)}</td>
            <td>${DM_FMT.escapeHtml(p.provider_order_id)}</td>
            <td class="num"><strong>${DM_FMT.formatINR(p.amount_inr)}</strong></td>
            <td><span class="badge ${p.status === 'verified' ? 'badge-green' : 'badge-amber'}">${DM_FMT.escapeHtml(p.status)}</span></td>
          </tr>
        `
          )
          .join('');
      }
    }

    if (repRes.ok) {
      const r = repRes.data;
      const regBody = document.getElementById('demo-rep-reg-tbody');
      const milkBody = document.getElementById('demo-rep-milk-tbody');
      const planBars = document.getElementById('demo-rep-plan-bars');
      if (regBody) {
        regBody.innerHTML = (r.registrations_by_month || [])
          .map((x) => `<tr><td>${DM_FMT.escapeHtml(x.month)}</td><td class="num"><strong>${Number(x.registrations)}</strong></td></tr>`)
          .join('');
      }
      if (milkBody) {
        milkBody.innerHTML = (r.milk_by_month || [])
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
          .join('');
      }
      if (planBars) {
        const plans = r.subscriptions_by_plan || [];
        const maxP = Math.max(...plans.map((p) => Number(p.active_count || 0)), 1);
        planBars.innerHTML = plans
          .map(
            (p) => `
          <div>
            <div class="bar-row-head"><span>${DM_FMT.escapeHtml(p.name)}</span><strong>${Number(p.active_count)} active</strong></div>
            <div class="bar-track"><div class="bar-fill" style="width:${Math.round((Number(p.active_count) / maxP) * 100)}%"></div></div>
          </div>
        `
          )
          .join('');
      }
    }

    if (notifRes.ok) {
      const listEl = document.getElementById('demo-announcements-list');
      if (listEl) {
        listEl.innerHTML = (notifRes.data.announcements || [])
          .map(
            (a) => `
          <div class="notif-item unread">
            <div>
              <h4>${DM_FMT.escapeHtml(a.title)}</h4>
              <p>${DM_FMT.escapeHtml(a.message)}</p>
              <span class="notif-time">Target: ${DM_FMT.escapeHtml(a.target)} (${Number(a.recipients_count)} sample farmers) · ${DM_FMT.formatIndianDateTime(a.sent_at)}</span>
            </div>
            <span class="badge badge-amber">SAMPLE</span>
          </div>
        `
          )
          .join('');
      }
    }

    if (setRes.ok) {
      const s = setRes.data.settings || {};
      const el = document.getElementById('demo-settings-preview');
      if (el) {
        el.innerHTML = `
          <p class="card-subtitle" style="margin-bottom:14px;">${DM_FMT.escapeHtml(setRes.data.notice || READONLY_MSG)}</p>
          <div class="inline-actions" style="justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--dm-slate-200);">
            <span><strong>Farmer Demo Login</strong></span>
            <span class="badge ${s.farmer_demo_login_enabled ? 'badge-green' : 'badge-red'}">${s.farmer_demo_login_enabled ? 'ENABLED' : 'DISABLED'}</span>
          </div>
          <div class="inline-actions" style="justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--dm-slate-200);">
            <span><strong>Admin Demo Login</strong></span>
            <span class="badge ${s.admin_demo_login_enabled ? 'badge-green' : 'badge-red'}">${s.admin_demo_login_enabled ? 'ENABLED' : 'DISABLED'}</span>
          </div>
          <div class="inline-actions" style="justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--dm-slate-200);">
            <span><strong>Email OTP Expiry / Cooldown</strong></span>
            <span>${Number(s.otp_expiry_minutes || 5)} min / ${Number(s.otp_resend_cooldown_seconds || 60)} sec</span>
          </div>
          <div style="margin-top:14px;">
            <button type="button" class="btn btn-danger btn-sm" disabled title="${DM_FMT.escapeHtml(READONLY_MSG)}">Modify Platform Settings (Read-Only)</button>
          </div>
        `;
      }
    }

    if (!dashRes.ok) {
      DM_UI.showAlert('demo-admin-alert', dashRes.message || 'Unable to load sample admin dashboard metrics.', 'error');
    }

    const initialHash = (window.location.hash || '').replace('#', '');
    switchSection(initialHash || 'overview');
  }

  document.addEventListener('DOMContentLoaded', initAdminDemoDashboard);
})();
