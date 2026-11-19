/* ==========================================================================
   DairyMitra — Expense Management Module (₹ INR)
   Available FREE for all registered farmers; read-only exploration for Demo Farmer
   ========================================================================== */
(function () {
  'use strict';

  const ALLOWED_CATEGORIES = [
    'cattle_feed',
    'veterinary',
    'medicine',
    'labour',
    'transportation',
    'equipment',
    'other',
  ];
  const ALLOWED_MODES = ['cash', 'upi', 'bank_transfer', 'other'];

  let editingExpenseId = null;
  let loadedExpenses = [];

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

  function validateExpenseForm(formEl) {
    const errors = {};
    const dateVal = (formEl.expense_date.value || '').trim();
    const catVal = (formEl.category.value || '').trim();
    const amtRaw = formEl.amount.value;
    const modeVal = (formEl.payment_mode.value || 'cash').trim();

    if (!dateVal || !/^\d{4}-\d{2}-\d{2}$/.test(dateVal)) {
      errors.expense_date = 'Please select a valid expense date.';
    }
    if (!ALLOWED_CATEGORIES.includes(catVal)) {
      errors.category = 'Please select a valid expense category.';
    }
    const amt = parseFloat(amtRaw);
    if (amtRaw === '' || Number.isNaN(amt) || amt < 1 || amt > 10000000) {
      errors.amount = 'Enter a valid expense amount of at least ₹1.';
    }
    if (!ALLOWED_MODES.includes(modeVal)) {
      errors.payment_mode = 'Please select a valid payment mode.';
    }
    return errors;
  }

  async function initExpensesPage() {
    const session = await DM_APP.initProtectedPage('expenses', 'Expense Management');
    if (!session) return;

    const isDemo = Boolean(session.isDemo);
    const form = document.getElementById('expense-form');
    const filterForm = document.getElementById('expense-filter-form');
    const cancelBtn = document.getElementById('expense-cancel-edit');

    if (form) {
      if (form.expense_date && !form.expense_date.value) {
        form.expense_date.value = DM_FMT.todayISO();
      }
      attachClearOnInput(form);
    }

    function resetFormMode() {
      editingExpenseId = null;
      if (form) {
        form.reset();
        DM_UI.clearFieldErrors(form);
        form.expense_date.value = DM_FMT.todayISO();
      }
      const title = document.getElementById('expense-form-title');
      const btn = document.getElementById('expense-submit-btn');
      if (title) title.textContent = 'Add Farm Expense';
      if (btn) btn.textContent = 'Save Expense';
      if (cancelBtn) cancelBtn.classList.add('hidden');
    }

    if (cancelBtn) cancelBtn.addEventListener('click', resetFormMode);

    async function loadExpenses() {
      const tbody = document.getElementById('expenses-tbody');
      if (tbody) tbody.innerHTML = '<tr><td colspan="6" class="loading-state">Loading expenses...</td></tr>';

      const params = new URLSearchParams();
      if (filterForm) {
        if (filterForm.category.value) params.set('category', filterForm.category.value);
        if (filterForm.from_date.value) params.set('from_date', filterForm.from_date.value);
        if (filterForm.to_date.value) params.set('to_date', filterForm.to_date.value);
        if (filterForm.search.value.trim()) params.set('search', filterForm.search.value.trim());
      }

      const res = await DM_API.get('/expenses' + (params.toString() ? `?${params.toString()}` : ''));
      if (!res.ok) {
        DM_UI.showAlert('expense-alert', res.message, 'error');
        if (tbody) tbody.innerHTML = '<tr><td colspan="6" class="empty-state">Unable to load expenses.</td></tr>';
        return;
      }

      loadedExpenses = res.data.expenses || [];
      const totalEl = document.getElementById('expenses-total-inr');
      const countEl = document.getElementById('expenses-total-count');
      if (totalEl) totalEl.textContent = DM_FMT.formatINR(res.data.total_amount_inr || 0);
      if (countEl) countEl.textContent = String(res.data.total || 0);

      if (!loadedExpenses.length) {
        if (tbody) tbody.innerHTML = '<tr><td colspan="6" class="empty-state">No expenses found.</td></tr>';
        return;
      }

      if (tbody) {
        tbody.innerHTML = loadedExpenses
          .map(
            (ex) => `
          <tr>
            <td>${DM_FMT.formatIndianDate(ex.expense_date)}</td>
            <td><span class="badge badge-amber">${DM_FMT.escapeHtml(ex.category_label || ex.category)}</span></td>
            <td>${DM_FMT.escapeHtml(ex.description || '-')}</td>
            <td>${DM_FMT.escapeHtml((ex.payment_mode || 'cash').replace('_', ' ').toUpperCase())}</td>
            <td class="num"><strong>${DM_FMT.formatINR(ex.amount)}</strong></td>
            <td>
              <div class="inline-actions">
                <button type="button" class="btn btn-outline btn-sm" data-edit-exp="${Number(ex.id)}">Edit</button>
                <button type="button" class="btn btn-danger btn-sm" data-del-exp="${Number(ex.id)}">Delete</button>
              </div>
            </td>
          </tr>
        `
          )
          .join('');

        tbody.querySelectorAll('[data-edit-exp]').forEach((btn) => {
          btn.addEventListener('click', () => {
            if (isDemo) {
              DM_APP.showDemoNotice('expense-alert');
              return;
            }
            const id = Number(btn.getAttribute('data-edit-exp'));
            const ex = loadedExpenses.find((x) => Number(x.id) === id);
            if (!ex || !form) return;
            DM_UI.clearFieldErrors(form);
            editingExpenseId = id;
            form.expense_date.value = ex.expense_date;
            form.category.value = ex.category;
            form.amount.value = ex.amount;
            form.payment_mode.value = ex.payment_mode || 'cash';
            form.description.value = ex.description || '';
            const title = document.getElementById('expense-form-title');
            const submitBtn = document.getElementById('expense-submit-btn');
            if (title) title.textContent = `Edit Expense #${id}`;
            if (submitBtn) submitBtn.textContent = 'Update Expense';
            if (cancelBtn) cancelBtn.classList.remove('hidden');
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
          });
        });

        tbody.querySelectorAll('[data-del-exp]').forEach((btn) => {
          btn.addEventListener('click', async () => {
            if (isDemo) {
              DM_APP.showDemoNotice('expense-alert');
              return;
            }
            const id = Number(btn.getAttribute('data-del-exp'));
            if (!window.confirm('Delete this expense entry?')) return;
            const res = await DM_API.del(`/expenses/${id}`);
            if (!res.ok) {
              DM_UI.showAlert('expense-alert', res.message, res.status === 403 ? 'warning' : 'error');
              DM_UI.showToast(res.message, res.status === 403 ? 'warning' : 'error');
              return;
            }
            DM_UI.showToast('Expense deleted.', 'success');
            if (editingExpenseId === id) resetFormMode();
            await loadExpenses();
          });
        });
      }
    }

    if (form) {
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(form);
        DM_UI.showAlert('expense-alert', '');

        // Friendly read-only explanation for Demo Farmer (never show red field validation errors)
        if (isDemo) {
          DM_APP.showDemoNotice('expense-alert');
          return;
        }

        // Validate only on submit
        const clientErrors = validateExpenseForm(form);
        if (Object.keys(clientErrors).length > 0) {
          DM_UI.applyFieldErrors(form, clientErrors);
          DM_UI.showAlert('expense-alert', 'Please check the highlighted expense fields and try again.', 'error');
          return;
        }

        const btn = document.getElementById('expense-submit-btn');
        const originalText = btn ? btn.textContent : 'Save Expense';
        if (btn) {
          btn.disabled = true;
          btn.textContent = editingExpenseId ? 'Updating...' : 'Saving...';
        }

        const payload = {
          expense_date: form.expense_date.value,
          category: form.category.value,
          amount: form.amount.value,
          payment_mode: form.payment_mode.value || 'cash',
          description: form.description.value.trim(),
        };

        const res = editingExpenseId
          ? await DM_API.put(`/expenses/${editingExpenseId}`, payload)
          : await DM_API.post('/expenses', payload);

        if (btn) {
          btn.disabled = false;
          btn.textContent = originalText;
        }

        if (!res.ok) {
          if (res.status !== 403) {
            DM_UI.applyFieldErrors(form, res.errors);
          }
          const alertType = res.status === 403 ? 'warning' : 'error';
          DM_UI.showAlert('expense-alert', res.message, alertType);
          DM_UI.showToast(res.message, alertType);
          return;
        }

        const successMsg = editingExpenseId ? 'Expense updated successfully.' : 'Expense saved successfully!';
        DM_UI.showAlert('expense-alert', successMsg, 'success');
        DM_UI.showToast(successMsg, 'success');
        resetFormMode();
        await loadExpenses();
      });
    }

    if (filterForm) {
      filterForm.addEventListener('submit', (e) => {
        e.preventDefault();
        loadExpenses();
      });
      const resetBtn = document.getElementById('expense-filter-reset');
      if (resetBtn) {
        resetBtn.addEventListener('click', () => {
          filterForm.reset();
          loadExpenses();
        });
      }
    }

    await loadExpenses();
  }

  document.addEventListener('DOMContentLoaded', initExpensesPage);
})();
