/* ==========================================================================
   DairyMitra — Reports, Analytics & CSV Export Module
   ========================================================================== */
(function () {
  'use strict';

  let currentPeriod = { from_date: DM_FMT.todayISO(), to_date: DM_FMT.todayISO() };
  let activeTab = 'monthly';

  async function initReportsPage() {
    const session = await DM_APP.initProtectedPage('reports', 'Reports & Analytics');
    if (!session) return;

    const tabs = document.querySelectorAll('[data-report-tab]');
    const dateInput = document.getElementById('report-date-input');
    const monthInput = document.getElementById('report-month-input');
    const applyBtn = document.getElementById('report-apply-btn');
    const exportBtn = document.getElementById('report-export-csv-btn');

    if (dateInput) dateInput.value = DM_FMT.todayISO();
    if (monthInput) monthInput.value = DM_FMT.currentMonthISO();

    function syncControlVisibility() {
      const dateWrap = document.getElementById('report-date-wrap');
      const monthWrap = document.getElementById('report-month-wrap');
      if (dateWrap) dateWrap.classList.toggle('hidden', activeTab === 'monthly');
      if (monthWrap) monthWrap.classList.toggle('hidden', activeTab !== 'monthly');
    }

    async function loadReport() {
      DM_UI.showAlert('report-alert', '');
      let path = '/reports/monthly';
      if (activeTab === 'daily') {
        const dt = dateInput && dateInput.value ? dateInput.value : DM_FMT.todayISO();
        path = `/reports/daily?date=${encodeURIComponent(dt)}`;
      } else if (activeTab === 'weekly') {
        const dt = dateInput && dateInput.value ? dateInput.value : DM_FMT.todayISO();
        path = `/reports/weekly?to_date=${encodeURIComponent(dt)}`;
      } else {
        const mo = monthInput && monthInput.value ? monthInput.value : DM_FMT.currentMonthISO();
        path = `/reports/monthly?month=${encodeURIComponent(mo)}`;
      }

      const res = await DM_API.get(path);
      if (!res.ok) {
        DM_UI.showAlert('report-alert', res.message, 'error');
        return;
      }

      const r = res.data;
      currentPeriod = r.period || currentPeriod;

      const set = (id, v) => { const e = document.getElementById(id); if (e) e.textContent = v; };
      set('rep-period-label', `${DM_FMT.formatIndianDate(currentPeriod.from_date)} to ${DM_FMT.formatIndianDate(currentPeriod.to_date)}`);
      set('rep-total-litres', DM_FMT.formatLitres(r.milk.total_litres));
      set('rep-morning-evening', `Morning ${DM_FMT.formatLitres(r.milk.morning_litres)} · Evening ${DM_FMT.formatLitres(r.milk.evening_litres)}`);
      set('rep-total-income', DM_FMT.formatINR(r.financials.total_income_inr));
      set('rep-avg-rate', `Avg rate ${DM_FMT.formatINR(r.milk.avg_rate_inr)}/L`);
      set('rep-total-expenses', DM_FMT.formatINR(r.financials.total_expenses_inr));
      set('rep-expense-count', `${r.financials.expense_entries_count} expense entries`);
      set('rep-net-profit', DM_FMT.formatINR(r.financials.net_profit_inr));
      set('rep-quality', `Avg Fat ${Number(r.milk.avg_fat || 0).toFixed(2)}% · SNF ${Number(r.milk.avg_snf || 0).toFixed(2)}%`);

      // Daily breakdown table
      const dailyTbody = document.getElementById('rep-daily-tbody');
      if (dailyTbody) {
        const rows = r.daily_breakdown || [];
        if (!rows.length) {
          dailyTbody.innerHTML = '<tr><td colspan="5" class="empty-state">No milk collection entries in this period.</td></tr>';
        } else {
          dailyTbody.innerHTML = rows
            .map(
              (d) => `
            <tr>
              <td>${DM_FMT.formatIndianDate(d.date)}</td>
              <td class="num">${DM_FMT.formatLitres(d.morning_litres)}</td>
              <td class="num">${DM_FMT.formatLitres(d.evening_litres)}</td>
              <td class="num"><strong>${DM_FMT.formatLitres(d.total_litres)}</strong></td>
              <td class="num"><strong>${DM_FMT.formatINR(d.income_inr)}</strong></td>
            </tr>
          `
            )
            .join('');
        }
      }

      // Expense category breakdown
      const catEl = document.getElementById('rep-expense-cats');
      if (catEl) {
        const cats = r.expense_by_category || [];
        if (!cats.length) {
          catEl.innerHTML = '<div class="empty-state"><p>No expenses recorded in this period.</p></div>';
        } else {
          const maxAmt = Math.max(...cats.map((c) => Number(c.total_inr || 0)), 1);
          catEl.innerHTML = cats
            .map(
              (c) => `
            <div>
              <div class="bar-row-head">
                <span>${DM_FMT.escapeHtml(c.label)} (${c.count})</span>
                <strong>${DM_FMT.formatINR(c.total_inr)}</strong>
              </div>
              <div class="bar-track"><div class="bar-fill bar-expense" style="width:${Math.round((Number(c.total_inr) / maxAmt) * 100)}%"></div></div>
            </div>
          `
            )
            .join('');
        }
      }
    }

    tabs.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeTab = btn.getAttribute('data-report-tab') || 'monthly';
        tabs.forEach((b) => b.classList.toggle('active', b === btn));
        syncControlVisibility();
        loadReport();
      });
    });

    if (applyBtn) applyBtn.addEventListener('click', loadReport);
    if (dateInput) dateInput.addEventListener('change', loadReport);
    if (monthInput) monthInput.addEventListener('change', loadReport);

    if (exportBtn) {
      exportBtn.addEventListener('click', async () => {
        exportBtn.disabled = true;
        exportBtn.textContent = 'Exporting...';
        const q = `?from_date=${encodeURIComponent(currentPeriod.from_date)}&to_date=${encodeURIComponent(currentPeriod.to_date)}`;
        const res = await DM_API.downloadCsv(
          `/reports/export${q}`,
          `dairymitra_report_${currentPeriod.from_date}_to_${currentPeriod.to_date}.csv`
        );
        exportBtn.disabled = false;
        exportBtn.textContent = 'Export CSV';
        if (!res.ok) {
          DM_UI.showToast(res.message, 'error');
        } else {
          DM_UI.showToast('CSV report exported successfully.', 'success');
        }
      });
    }

    syncControlVisibility();
    await loadReport();
  }

  document.addEventListener('DOMContentLoaded', initReportsPage);
})();
