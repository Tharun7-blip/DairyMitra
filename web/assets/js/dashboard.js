/* ==========================================================================
   DairyMitra — Farmer Dashboard Module
   ========================================================================== */
(function () {
  'use strict';

  async function initDashboard() {
    const session = await DM_APP.initProtectedPage('dashboard', 'Farmer Dashboard');
    if (!session) return;

    const loadingEl = document.getElementById('dashboard-loading');
    const contentEl = document.getElementById('dashboard-content');

    const [dashRes, notifRes] = await Promise.all([
      DM_API.get('/farmers/dashboard'),
      DM_API.get('/notifications?limit=5'),
    ]);

    if (loadingEl) loadingEl.classList.add('hidden');

    if (!dashRes.ok) {
      DM_UI.showAlert('dashboard-alert', dashRes.message, 'error');
      return;
    }

    if (contentEl) contentEl.classList.remove('hidden');

    const d = dashRes.data;
    const s = d.summary || {};

    const setText = (id, val) => {
      const el = document.getElementById(id);
      if (el) el.textContent = val;
    };

    setText('kpi-total-milk', DM_FMT.formatLitres(s.total_milk_litres));
    setText('kpi-today-milk', DM_FMT.formatLitres(s.today_milk_litres));
    setText('kpi-today-income', `Today: ${DM_FMT.formatINR(s.today_income_inr)}`);
    setText('kpi-morning-milk', DM_FMT.formatLitres(s.morning_milk_litres));
    setText('kpi-evening-milk', DM_FMT.formatLitres(s.evening_milk_litres));
    setText('kpi-monthly-milk', `${DM_FMT.formatLitres(s.monthly_milk_litres)} this month`);
    setText('kpi-monthly-income', DM_FMT.formatINR(s.monthly_income_inr));
    setText('kpi-total-expenses', DM_FMT.formatINR(s.total_expenses_inr));
    setText('kpi-monthly-expenses', `This month: ${DM_FMT.formatINR(s.monthly_expenses_inr)}`);
    setText('kpi-monthly-profit', DM_FMT.formatINR(s.monthly_net_profit_inr));
    setText('kpi-avg-quality', `Avg Fat ${Number(s.avg_fat || 0).toFixed(1)}% · SNF ${Number(s.avg_snf || 0).toFixed(1)}%`);

    const sub = d.subscription || {};
    setText('kpi-sub-name', sub.plan_name || 'Free Plan');
    setText(
      'kpi-sub-meta',
      sub.is_premium
        ? (sub.expiry_date ? `Valid until ${DM_FMT.formatIndianDate(sub.expiry_date)}` : 'Active Premium')
        : 'Manual slips FREE · OCR Premium'
    );

    // Farmer Greeting & Plan Badge
    const greetingTitle = document.getElementById('farmer-greeting-title');
    if (greetingTitle && session.user) {
      const now = new Date();
      const hr = now.getHours();
      let timeGreeting = 'Namaste';
      if (hr >= 4 && hr < 12) timeGreeting = 'Good Morning';
      else if (hr >= 12 && hr < 17) timeGreeting = 'Good Afternoon';
      else if (hr >= 17 && hr < 22) timeGreeting = 'Good Evening';

      greetingTitle.textContent = `${timeGreeting}, ${session.user.full_name || 'Farmer'}!`;
    }
    const greetingSub = document.getElementById('farmer-greeting-sub');
    if (greetingSub && session.user) {
      const farm = session.user.dairy_name ? ` · ${session.user.dairy_name}` : '';
      greetingSub.textContent = `Farmer ID: ${session.user.farmer_code || '-'}${farm} · Live dairy summary & collection metrics.`;
    }
    const greetingBadge = document.getElementById('farmer-greeting-badge');
    if (greetingBadge) {
      greetingBadge.innerHTML = (session.subscription && session.subscription.is_premium)
        ? '<span class="badge badge-amber" style="font-size:0.85rem;padding:6px 12px;font-weight:700;">PREMIUM PLAN</span>'
        : '<span class="badge badge-green" style="font-size:0.85rem;padding:6px 12px;font-weight:700;">FREE PLAN</span>';
    }

    // Session Comparison Bar Chart
    const sessionBars = document.getElementById('session-comparison-bars');
    if (sessionBars) {
      const morning = Number(s.morning_milk_litres || 0);
      const evening = Number(s.evening_milk_litres || 0);
      const maxVal = Math.max(morning, evening, 1);
      sessionBars.innerHTML = `
        <div>
          <div class="bar-row-head">
            <span>Morning Collection</span>
            <strong>${DM_FMT.formatLitres(morning)}</strong>
          </div>
          <div class="bar-track"><div class="bar-fill" style="width:${Math.round((morning / maxVal) * 100)}%"></div></div>
        </div>
        <div>
          <div class="bar-row-head">
            <span>Evening Collection</span>
            <strong>${DM_FMT.formatLitres(evening)}</strong>
          </div>
          <div class="bar-track"><div class="bar-fill bar-evening" style="width:${Math.round((evening / maxVal) * 100)}%"></div></div>
        </div>
      `;
    }

    // Expense Category Bars
    const catBars = document.getElementById('expense-category-bars');
    if (catBars) {
      const cats = d.monthly_expenses_by_category || [];
      if (!cats.length) {
        catBars.innerHTML = '<div class="empty-state"><p>No expenses recorded for this month yet.</p></div>';
      } else {
        const maxCat = Math.max(...cats.map((c) => Number(c.total_inr || 0)), 1);
        catBars.innerHTML = cats
          .map(
            (c) => `
          <div>
            <div class="bar-row-head">
              <span>${DM_FMT.escapeHtml(c.label)}</span>
              <strong>${DM_FMT.formatINR(c.total_inr)}</strong>
            </div>
            <div class="bar-track"><div class="bar-fill bar-expense" style="width:${Math.round((Number(c.total_inr) / maxCat) * 100)}%"></div></div>
          </div>
        `
          )
          .join('');
      }
    }

    // Recent Milk Records Table (Desktop) & Cards (Mobile)
    const milkTbody = document.getElementById('recent-milk-tbody');
    const milkCards = document.getElementById('recent-milk-cards');
    const rows = d.recent_milk_records || [];

    if (milkTbody) {
      if (!rows.length) {
        milkTbody.innerHTML = '<tr><td colspan="6" class="empty-state">No milk records yet.</td></tr>';
      } else {
        milkTbody.innerHTML = rows
          .map(
            (r) => `
          <tr>
            <td>${DM_FMT.formatIndianDate(r.record_date)}</td>
            <td><span class="badge ${r.session === 'morning' ? 'badge-green' : 'badge-blue'}">${DM_FMT.escapeHtml(r.session)}</span></td>
            <td class="num">${DM_FMT.formatLitres(r.quantity_litres)}</td>
            <td class="num">${r.fat_percentage !== null ? Number(r.fat_percentage).toFixed(1) + '%' : '-'} / ${r.snf_percentage !== null ? Number(r.snf_percentage).toFixed(1) + '%' : '-'}</td>
            <td class="num">${DM_FMT.formatINR(r.rate_per_litre)}</td>
            <td class="num"><strong>${DM_FMT.formatINR(r.total_amount)}</strong></td>
          </tr>
        `
          )
          .join('');
      }
    }

    if (milkCards) {
      if (!rows.length) {
        milkCards.innerHTML = '<div class="empty-state" style="padding:20px;text-align:center;background:var(--dm-white);border-radius:12px;border:1px solid var(--dm-slate-200);"><p style="margin:0;color:var(--dm-slate-500);">No milk records yet. Tap "+ Add Milk" above to record your first collection.</p></div>';
      } else {
        milkCards.innerHTML = rows.map((r) => `
          <div class="mobile-record-card">
            <div class="mobile-card-header">
              <span class="mobile-card-date">${DM_FMT.formatIndianDate(r.record_date)}</span>
              <span class="badge ${r.session === 'morning' ? 'badge-green' : 'badge-blue'}">${DM_FMT.escapeHtml(r.session.toUpperCase())}</span>
            </div>
            <div class="mobile-card-grid">
              <div class="mobile-card-stat">
                <span class="mobile-card-stat-label">Quantity</span>
                <span class="mobile-card-stat-val val-qty">${DM_FMT.formatLitres(r.quantity_litres)}</span>
              </div>
              <div class="mobile-card-stat">
                <span class="mobile-card-stat-label">Total Amount</span>
                <span class="mobile-card-stat-val val-amt">${DM_FMT.formatINR(r.total_amount)}</span>
              </div>
              <div class="mobile-card-stat">
                <span class="mobile-card-stat-label">Rate / L</span>
                <span class="mobile-card-stat-val">${DM_FMT.formatINR(r.rate_per_litre)}</span>
              </div>
              <div class="mobile-card-stat">
                <span class="mobile-card-stat-label">Fat / SNF</span>
                <span class="mobile-card-stat-val">${r.fat_percentage !== null ? Number(r.fat_percentage).toFixed(1) + '%' : '-'} / ${r.snf_percentage !== null ? Number(r.snf_percentage).toFixed(1) + '%' : '-'}</span>
              </div>
            </div>
          </div>
        `).join('');
      }
    }

    // Recent Notifications
    const notifList = document.getElementById('recent-notifications-list');
    if (notifList) {
      const items = (notifRes.ok && notifRes.data.notifications) ? notifRes.data.notifications : [];
      if (!items.length) {
        notifList.innerHTML = '<div class="empty-state"><p>No notifications yet.</p></div>';
      } else {
        notifList.innerHTML = items
          .map(
            (n) => `
          <div class="notif-item ${n.is_read ? '' : 'unread'}">
            <div>
              <h4>${DM_FMT.escapeHtml(n.title)}</h4>
              <p>${DM_FMT.escapeHtml(n.message)}</p>
              <span class="notif-time">${DM_FMT.formatIndianDateTime(n.created_at)}</span>
            </div>
            <span class="badge ${n.is_read ? 'badge-slate' : 'badge-green'}">${n.is_read ? 'Read' : 'New'}</span>
          </div>
        `
          )
          .join('');
      }
    }
  }

  document.addEventListener('DOMContentLoaded', initDashboard);
})();
