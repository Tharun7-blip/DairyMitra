/* ==========================================================================
   DairyMitra — Shared App Shell, Authentication, OTP, Recovery & Profile Flows
   ========================================================================== */
(function (global) {
  'use strict';

  const NAV_ITEMS = [
    { key: 'dashboard', label: 'Dashboard', href: 'dashboard.html' },
    { key: 'milk', label: 'Milk Records', href: 'milk-records.html' },
    { key: 'expenses', label: 'Expenses', href: 'expenses.html' },
    { key: 'reports', label: 'Reports & CSV', href: 'reports.html' },
    { key: 'subscription', label: 'Subscription', href: 'subscription.html' },
    { key: 'notifications', label: 'Notifications', href: 'notifications.html' },
    { key: 'profile', label: 'My Profile', href: 'profile.html' },
  ];

  let currentSession = { user: null, subscription: null, isDemo: false };

  function renderAppShell(activeKey, pageTitle, user, subscription) {
    const isDemo = Boolean(user && user.is_demo);
    const sidebarEl = document.getElementById('dm-sidebar');
    const topbarEl = document.getElementById('dm-topbar');
    const demoHost = document.getElementById('dm-demo-banner-host');

    if (sidebarEl) {
      const navHtml = NAV_ITEMS.map((item) => {
        const activeClass = item.key === activeKey ? ' active' : '';
        const tagHtml = item.tag
          ? `<span class="nav-tag ${item.tagClass}">${DM_FMT.escapeHtml(item.tag)}</span>`
          : '';
        return `<a class="nav-item${activeClass}" href="${item.href}"><span>${DM_FMT.escapeHtml(item.label)}</span>${tagHtml}</a>`;
      }).join('');

      sidebarEl.innerHTML = `
        <div class="sidebar-header">
          <a href="dashboard.html" class="dm-brand">
            <span class="dm-brand-mark">DM</span>
            <span>DairyMitra</span>
          </a>
          <button type="button" class="sidebar-close-btn" id="dm-sidebar-close" aria-label="Close navigation">&times;</button>
        </div>
        <nav class="sidebar-nav" aria-label="Main navigation">${navHtml}</nav>
        <div class="sidebar-footer">
          <div class="sidebar-user">
            <strong>${DM_FMT.escapeHtml(user.full_name || 'Farmer')}</strong>
            <span>${isDemo ? 'Demo Account (Read-Only)' : DM_FMT.escapeHtml(user.mobile || '')}</span>
          </div>
          <button type="button" id="dm-logout-btn" class="btn btn-outline btn-sm btn-block">Sign Out</button>
        </div>
      `;
    }

    if (topbarEl) {
      const planBadge = subscription && subscription.is_premium
        ? '<span class="badge badge-amber">PREMIUM</span>'
        : '<span class="badge badge-green">FREE PLAN</span>';
      const demoBadge = isDemo ? '<span class="badge badge-amber">DEMO MODE</span>' : '';

      topbarEl.innerHTML = `
        <div class="topbar-left">
          <button type="button" class="menu-toggle-btn" id="dm-menu-toggle" aria-label="Open menu">&#9776;</button>
          <h1 class="page-title">${DM_FMT.escapeHtml(pageTitle)}</h1>
        </div>
        <div class="topbar-right">
          ${demoBadge}
          ${planBadge}
          <a href="notifications.html" class="btn btn-outline btn-sm" aria-label="Notifications">Alerts</a>
        </div>
      `;
    }

    if (demoHost) {
      if (isDemo) {
        demoHost.innerHTML = `
          <div class="demo-banner" role="status">
            <div>
              <strong>DEMO ACCOUNT</strong>
              <span>Read-only exploration mode. Create a free DairyMitra account to record and manage your own dairy farm data.</span>
            </div>
            <a href="register.html">Create Free Account</a>
          </div>
        `;
      } else {
        demoHost.innerHTML = '';
      }
    }

    // Bind mobile drawer toggle
    const backdrop = document.getElementById('dm-sidebar-backdrop');
    const toggleBtn = document.getElementById('dm-menu-toggle');
    const closeBtn = document.getElementById('dm-sidebar-close');
    const closeMenu = () => {
      if (sidebarEl) sidebarEl.classList.remove('open');
      if (backdrop) backdrop.classList.remove('open');
    };
    if (toggleBtn && sidebarEl) {
      toggleBtn.addEventListener('click', () => {
        sidebarEl.classList.add('open');
        if (backdrop) backdrop.classList.add('open');
      });
    }
    if (closeBtn) closeBtn.addEventListener('click', closeMenu);
    if (backdrop) backdrop.addEventListener('click', closeMenu);

    // Bind Logout
    const logoutBtn = document.getElementById('dm-logout-btn');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', async () => {
        logoutBtn.disabled = true;
        await DM_API.post('/auth/logout', {}, { ignoreUnauthorizedRedirect: true });
        DM_STORAGE.clearSession();
        window.location.href = 'login.html?reason=logged_out';
      });
    }
  }

  function showDemoNotice(alertId, customMessage) {
    const msg = customMessage || DM_CONFIG.DEMO_RESTRICTION_MESSAGE;
    if (alertId) {
      DM_UI.showAlert(alertId, msg, 'warning');
      const alertEl = document.getElementById(alertId);
      if (alertEl) alertEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    DM_UI.showToast(msg, 'warning');
  }

  function applyDemoReadOnlyUI(root = document) {
    if (!currentSession.isDemo) return;
    // Keep interactive form fields explorable for Demo Farmers (do NOT lock inputs with disabled/not-allowed).
    // Clear Demo notices explain read-only mode, and all saves/mutations are cleanly guarded in UI + DemoReadOnlyMiddleware.
    root.querySelectorAll('[data-demo-notice-slot="true"]').forEach((slot) => {
      slot.className = 'alert alert-warning';
      slot.innerHTML = `
        <div>
          <strong>DEMO ACCOUNT (Read-Only):</strong> ${DM_FMT.escapeHtml(DM_CONFIG.DEMO_RESTRICTION_MESSAGE)}
          <a href="register.html" style="margin-left:6px;"><strong>Create Free Account &rarr;</strong></a>
        </div>
      `;
      slot.classList.remove('hidden');
    });
  }

  async function initProtectedPage(activeKey, pageTitle) {
    const token = DM_STORAGE.getToken();
    if (!token) {
      window.location.href = 'login.html?reason=auth_required';
      return null;
    }

    const meRes = await DM_API.get('/auth/me');
    if (!meRes.ok || !meRes.data || !meRes.data.user) {
      DM_STORAGE.clearSession();
      window.location.href = 'login.html?reason=session_expired';
      return null;
    }

    const user = meRes.data.user;
    if (user.role === 'admin') {
      window.sessionStorage.setItem('dm_admin_token', token);
      window.location.href = 'admin/dashboard.html';
      return null;
    }
    const subscription = meRes.data.subscription || { plan_code: 'free', plan_name: 'Free Plan', is_premium: false };
    DM_STORAGE.updateCachedUser(user);

    currentSession = {
      user,
      subscription,
      isDemo: Boolean(user.is_demo),
    };

    renderAppShell(activeKey, pageTitle, user, subscription);
    applyDemoReadOnlyUI(document);
    return currentSession;
  }

  // =========================================================================
  // Auth Page Controllers (Login, Register, Verify Email, Forgot & Reset)
  // =========================================================================
  function initLoginPage() {
    const params = new URLSearchParams(window.location.search);
    const reason = params.get('reason');
    if (reason === 'session_expired') {
      DM_UI.showAlert('login-alert', 'Your session expired or was signed out. Please sign in again.', 'warning');
      DM_UI.showAlert('admin-login-alert', 'Your admin session expired. Please sign in again.', 'warning');
    } else if (reason === 'logged_out') {
      DM_UI.showAlert('login-alert', 'You have been signed out safely.', 'success');
      DM_UI.showAlert('admin-login-alert', 'You have been signed out safely.', 'success');
    } else if (reason === 'verified') {
      DM_UI.showAlert('login-alert', 'Email verified successfully! You can now log in with your mobile number or email and password.', 'success');
    } else if (reason === 'password_reset') {
      DM_UI.showAlert('login-alert', 'Password updated successfully! Please log in with your new password.', 'success');
    } else if (reason === 'admin_auth_required') {
      DM_UI.showAlert('admin-login-alert', 'Administrator privileges are required to access that page.', 'warning');
    }

    // Portal Switcher (Farmer Portal vs Admin Portal)
    const tabFarmer = document.getElementById('tab-farmer-portal');
    const tabAdmin = document.getElementById('tab-admin-portal');
    const secFarmer = document.getElementById('section-farmer-portal');
    const secAdmin = document.getElementById('section-admin-portal');

    function switchPortal(portal) {
      if (portal === 'admin') {
        if (tabAdmin) {
          tabAdmin.classList.add('active', 'admin-portal');
          tabAdmin.setAttribute('aria-selected', 'true');
        }
        if (tabFarmer) {
          tabFarmer.classList.remove('active');
          tabFarmer.setAttribute('aria-selected', 'false');
        }
        if (secAdmin) secAdmin.classList.remove('hidden');
        if (secFarmer) secFarmer.classList.add('hidden');
      } else {
        if (tabFarmer) {
          tabFarmer.classList.add('active');
          tabFarmer.setAttribute('aria-selected', 'true');
        }
        if (tabAdmin) {
          tabAdmin.classList.remove('active', 'admin-portal');
          tabAdmin.setAttribute('aria-selected', 'false');
        }
        if (secFarmer) secFarmer.classList.remove('hidden');
        if (secAdmin) secAdmin.classList.add('hidden');
      }
    }

    if (tabFarmer) tabFarmer.addEventListener('click', () => switchPortal('farmer'));
    if (tabAdmin) tabAdmin.addEventListener('click', () => switchPortal('admin'));

    // Check if initial portal is specified via URL parameter
    if (params.get('portal') === 'admin' || window.location.hash === '#admin') {
      switchPortal('admin');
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

    // 1. Farmer Portal Form Submission
    const farmerForm = document.getElementById('login-form');
    const farmerSubmitBtn = document.getElementById('login-submit-btn');
    if (farmerForm) {
      farmerForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(farmerForm);
        DM_UI.showAlert('login-alert', '');

        const identifierInput = farmerForm.querySelector('[name="identifier"]') || farmerForm.querySelector('[name="mobile"]');
        const identifier = identifierInput ? identifierInput.value.trim() : '';
        const password = farmerForm.password ? farmerForm.password.value : '';

        if (!identifier || !password) {
          DM_UI.showAlert('login-alert', 'Please enter your phone number or email and password.', 'error');
          return;
        }

        if (farmerSubmitBtn) {
          farmerSubmitBtn.disabled = true;
          farmerSubmitBtn.textContent = 'Signing in to Farmer Portal...';
        }

        // Strictly post to Farmer Portal authentication
        const res = await DM_API.post(
          '/auth/login',
          { identifier, password, portal: 'farmer', device_name: 'DairyMitra Farmer Portal' },
          { skipAuth: true, ignoreUnauthorizedRedirect: true }
        );

        if (farmerSubmitBtn) {
          farmerSubmitBtn.disabled = false;
          farmerSubmitBtn.textContent = 'Login to Farmer Dashboard';
        }

        if (!res.ok) {
          if (res.status === 403 && res.errors && res.errors.email_verification === 'pending') {
            DM_UI.showAlert(
              'login-alert',
              res.message + ' Go to Verify Email to enter your 6-digit OTP.',
              'warning'
            );
            const verifyLink = document.getElementById('pending-verify-cta');
            if (verifyLink) verifyLink.classList.remove('hidden');
            return;
          }
          DM_UI.applyFieldErrors(farmerForm, res.errors);
          DM_UI.showAlert('login-alert', res.message, 'error');
          return;
        }

        // Guard: Farmer portal must open only Farmer Dashboard
        DM_STORAGE.saveSession(res.data.token, res.data.user, false);
        window.location.href = 'dashboard.html';
      });
    }

    // 2. Admin Portal Form Submission
    const adminForm = document.getElementById('admin-login-form');
    const adminSubmitBtn = document.getElementById('admin-login-submit-btn');
    if (adminForm) {
      adminForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(adminForm);
        DM_UI.showAlert('admin-login-alert', '');

        const identifierInput = adminForm.querySelector('[name="identifier"]') || adminForm.querySelector('[name="mobile"]');
        const identifier = identifierInput ? identifierInput.value.trim() : '';
        const password = adminForm.password ? adminForm.password.value : '';

        if (!identifier || !password) {
          DM_UI.showAlert('admin-login-alert', 'Please enter your admin phone number or email and password.', 'error');
          return;
        }

        if (adminSubmitBtn) {
          adminSubmitBtn.disabled = true;
          adminSubmitBtn.textContent = 'Verifying Admin Credentials...';
        }

        // Strictly post to Admin Portal authentication (never checks farmer accounts)
        const res = await DM_API.post(
          '/admin/login',
          { identifier, password, portal: 'admin', device_name: 'DairyMitra Admin Console' },
          { skipAuth: true, ignoreUnauthorizedRedirect: true }
        );

        if (adminSubmitBtn) {
          adminSubmitBtn.disabled = false;
          adminSubmitBtn.textContent = 'Sign In to Admin Dashboard';
        }

        if (!res.ok) {
          DM_UI.applyFieldErrors(adminForm, res.errors);
          DM_UI.showAlert('admin-login-alert', res.message, 'error');
          return;
        }

        // Guard: Verify returned account has admin role
        if (!res.data.user || res.data.user.role !== 'admin') {
          DM_UI.showAlert('admin-login-alert', 'Access denied. Administrator privileges are required.', 'error');
          return;
        }

        window.sessionStorage.setItem('dm_admin_token', res.data.token);
        window.location.href = 'admin/dashboard.html';
      });
    }

    // Demo Farmer Button
    const demoBtn = document.getElementById('demo-login-btn');
    if (demoBtn) {
      demoBtn.addEventListener('click', async () => {
        DM_UI.showAlert('login-alert', '');
        demoBtn.disabled = true;
        demoBtn.textContent = 'Starting Demo Farmer Session...';

        const res = await DM_API.post(
          '/auth/demo-login',
          { device_name: 'DairyMitra Web Demo' },
          { skipAuth: true, ignoreUnauthorizedRedirect: true }
        );

        if (!res.ok) {
          demoBtn.disabled = false;
          demoBtn.textContent = 'Continue as Demo Farmer';
          DM_UI.showAlert('login-alert', res.message, res.status === 403 ? 'warning' : 'error');
          return;
        }

        DM_STORAGE.saveSession(res.data.token, res.data.user, true);
        window.location.href = 'dashboard.html';
      });
    }

    // Demo Admin Button
    const adminDemoBtn = document.getElementById('admin-demo-login-btn');
    if (adminDemoBtn) {
      adminDemoBtn.addEventListener('click', async () => {
        DM_UI.showAlert('admin-login-alert', '');
        adminDemoBtn.disabled = true;
        adminDemoBtn.textContent = 'Starting Admin Demo Session...';

        const res = await DM_API.post(
          '/admin/demo-login',
          { device_name: 'DairyMitra Web Admin Demo' },
          { skipAuth: true, ignoreUnauthorizedRedirect: true }
        );

        if (!res.ok) {
          adminDemoBtn.disabled = false;
          adminDemoBtn.textContent = 'Explore Admin Demo';
          DM_UI.showAlert('admin-login-alert', res.message, res.status === 403 ? 'warning' : 'error');
          return;
        }

        window.sessionStorage.setItem('dm_admin_demo_token', res.data.token);
        window.location.href = 'admin/demo-dashboard.html';
      });
    }
  }

  function initRegisterPage() {
    const form = document.getElementById('register-form');
    const submitBtn = document.getElementById('register-submit-btn');
    if (!form) return;

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      DM_UI.clearFieldErrors(form);
      DM_UI.showAlert('register-alert', '');

      const payload = {
        full_name: form.full_name.value.trim(),
        mobile: form.mobile.value.trim(),
        email: form.email.value.trim(),
        password: form.password.value,
        confirm_password: form.confirm_password.value,
        village: form.village ? form.village.value.trim() : '',
        district: form.district ? form.district.value.trim() : '',
        state: form.state ? form.state.value.trim() : '',
      };

      submitBtn.disabled = true;
      submitBtn.textContent = 'Creating account...';

      const res = await DM_API.post('/auth/register', payload, {
        skipAuth: true,
        ignoreUnauthorizedRedirect: true,
      });

      submitBtn.disabled = false;
      submitBtn.textContent = 'Create Free Account';

      if (!res.ok) {
        DM_UI.applyFieldErrors(form, res.errors);
        DM_UI.showAlert('register-alert', res.message, 'error');
        return;
      }

      window.sessionStorage.setItem(
        'dm_pending_verify',
        JSON.stringify({
          email: payload.email,
          masked_email: res.data.masked_email || payload.email,
          otp_sent: Boolean(res.data.otp_sent),
          otp_delivery_error: res.data.otp_delivery_error || '',
          expires_in_seconds: res.data.expires_in_seconds || 300,
          resend_cooldown_seconds: res.data.resend_cooldown_seconds || 60,
        })
      );

      window.location.href = 'verify-email.html';
    });
  }

  function initVerifyEmailPage() {
    let pending = null;
    try {
      pending = JSON.parse(window.sessionStorage.getItem('dm_pending_verify') || 'null');
    } catch (_) {}

    const emailInput = document.getElementById('verify-email-input');
    const maskedDisplay = document.getElementById('masked-email-display');
    const maskedWrap = document.getElementById('masked-email-wrap');
    const emailEntryGroup = document.getElementById('manual-email-group');
    const changeEmailToggle = document.getElementById('change-verify-email-btn');
    const form = document.getElementById('verify-email-form');
    const verifyBtn = document.getElementById('verify-otp-btn');
    const resendBtn = document.getElementById('resend-otp-btn');
    const expiryCountdownEl = document.getElementById('otp-expiry-countdown');
    const resendCountdownEl = document.getElementById('resend-cooldown-text');

    let expiryRemaining = 0;
    let resendRemaining = 0;

    function formatMMSS(sec) {
      const m = Math.floor(sec / 60);
      const s = sec % 60;
      return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
    }

    function tickTimers() {
      if (expiryCountdownEl) {
        expiryCountdownEl.textContent = expiryRemaining > 0 ? formatMMSS(expiryRemaining) : 'Expired';
      }
      if (resendBtn && resendCountdownEl) {
        if (resendRemaining > 0) {
          resendBtn.disabled = true;
          resendCountdownEl.textContent = `Resend available in ${resendRemaining}s`;
        } else {
          resendBtn.disabled = false;
          resendCountdownEl.textContent = 'You can request a new OTP now.';
        }
      }
    }

    window.setInterval(() => {
      if (expiryRemaining > 0) expiryRemaining--;
      if (resendRemaining > 0) resendRemaining--;
      tickTimers();
    }, 1000);

    if (pending && pending.email) {
      if (emailInput) emailInput.value = pending.email;
      if (maskedDisplay) maskedDisplay.textContent = pending.masked_email || pending.email;
      if (emailEntryGroup) emailEntryGroup.classList.add('hidden');

      if (pending.otp_sent) {
        expiryRemaining = pending.expires_in_seconds || 300;
        resendRemaining = pending.resend_cooldown_seconds || 60;
        DM_UI.showAlert('verify-alert', 'A 6-digit verification OTP was sent to your registered email address.', 'success');
      } else {
        expiryRemaining = 0;
        resendRemaining = 0;
        DM_UI.showAlert(
          'verify-alert',
          pending.otp_delivery_error || 'Verification email could not be delivered (SMTP not configured). Configure SMTP in backend/.env and click Resend OTP.',
          'warning'
        );
      }
    } else {
      if (maskedWrap) maskedWrap.classList.add('hidden');
      if (emailEntryGroup) emailEntryGroup.classList.remove('hidden');
    }
    tickTimers();

    if (changeEmailToggle) {
      changeEmailToggle.addEventListener('click', () => {
        if (emailEntryGroup) emailEntryGroup.classList.remove('hidden');
        if (emailInput) emailInput.focus();
      });
    }

    if (form) {
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(form);
        DM_UI.showAlert('verify-alert', '');

        const email = emailInput ? emailInput.value.trim() : '';
        const otp = form.otp.value.trim();

        verifyBtn.disabled = true;
        verifyBtn.textContent = 'Verifying...';

        const res = await DM_API.post(
          '/auth/verify-email',
          { email, otp },
          { skipAuth: true, ignoreUnauthorizedRedirect: true }
        );

        verifyBtn.disabled = false;
        verifyBtn.textContent = 'Verify Email';

        if (!res.ok) {
          DM_UI.applyFieldErrors(form, res.errors);
          DM_UI.showAlert('verify-alert', res.message, 'error');
          return;
        }

        window.sessionStorage.removeItem('dm_pending_verify');
        window.location.href = 'login.html?reason=verified';
      });
    }

    if (resendBtn) {
      resendBtn.addEventListener('click', async () => {
        DM_UI.showAlert('verify-alert', '');
        const email = emailInput ? emailInput.value.trim() : '';
        if (!email) {
          DM_UI.showAlert('verify-alert', 'Please enter your registered email address first.', 'error');
          return;
        }

        resendBtn.disabled = true;
        resendBtn.textContent = 'Sending...';

        const res = await DM_API.post(
          '/auth/resend-email-otp',
          { email },
          { skipAuth: true, ignoreUnauthorizedRedirect: true }
        );

        resendBtn.textContent = 'Resend OTP';

        if (!res.ok) {
          if (res.errors && res.errors.retry_after) {
            resendRemaining = Number(res.errors.retry_after);
          } else {
            resendBtn.disabled = false;
          }
          DM_UI.showAlert('verify-alert', res.message, res.status === 503 ? 'warning' : 'error');
          tickTimers();
          return;
        }

        if (maskedDisplay && res.data.masked_email) {
          maskedDisplay.textContent = res.data.masked_email;
          if (maskedWrap) maskedWrap.classList.remove('hidden');
        }
        expiryRemaining = res.data.expires_in_seconds || 300;
        resendRemaining = res.data.resend_cooldown_seconds || 60;
        DM_UI.showAlert('verify-alert', res.message, 'success');
        tickTimers();
      });
    }
  }

  function initForgotPasswordPage() {
    const emailForm = document.getElementById('forgot-email-form');
    const otpForm = document.getElementById('forgot-otp-form');
    const stepEmail = document.getElementById('forgot-step-email');
    const stepOtp = document.getElementById('forgot-step-otp');
    const maskedEl = document.getElementById('forgot-masked-email');
    const resendBtn = document.getElementById('forgot-resend-btn');
    const backBtn = document.getElementById('forgot-back-btn');

    let targetEmail = '';
    let resendCooldown = 0;

    window.setInterval(() => {
      if (resendCooldown > 0) {
        resendCooldown--;
        if (resendBtn) {
          resendBtn.disabled = resendCooldown > 0;
          resendBtn.textContent = resendCooldown > 0 ? `Resend OTP (${resendCooldown}s)` : 'Resend OTP';
        }
      }
    }, 1000);

    async function sendRecoveryOtp(email) {
      DM_UI.showAlert('forgot-alert', '');
      const res = await DM_API.post('/auth/forgot-password', { email }, { skipAuth: true, ignoreUnauthorizedRedirect: true });
      if (!res.ok) {
        if (res.errors && res.errors.retry_after) {
          resendCooldown = Number(res.errors.retry_after);
        }
        DM_UI.showAlert('forgot-alert', res.message, res.status === 503 ? 'warning' : 'error');
        return false;
      }

      targetEmail = email;
      if (maskedEl) maskedEl.textContent = res.data.masked_email || email;
      if (stepEmail) stepEmail.classList.add('hidden');
      if (stepOtp) stepOtp.classList.remove('hidden');
      resendCooldown = res.data.resend_cooldown_seconds || 60;
      if (resendBtn) {
        resendBtn.disabled = true;
        resendBtn.textContent = `Resend OTP (${resendCooldown}s)`;
      }
      DM_UI.showAlert('forgot-alert', res.message, 'success');
      return true;
    }

    if (emailForm) {
      emailForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(emailForm);
        const btn = emailForm.querySelector('button[type="submit"]');
        const email = emailForm.email.value.trim();
        btn.disabled = true;
        btn.textContent = 'Sending OTP...';
        await sendRecoveryOtp(email);
        btn.disabled = false;
        btn.textContent = 'Send Recovery OTP';
      });
    }

    if (resendBtn) {
      resendBtn.addEventListener('click', async () => {
        if (targetEmail) await sendRecoveryOtp(targetEmail);
      });
    }

    if (backBtn) {
      backBtn.addEventListener('click', () => {
        if (stepOtp) stepOtp.classList.add('hidden');
        if (stepEmail) stepEmail.classList.remove('hidden');
        DM_UI.showAlert('forgot-alert', '');
      });
    }

    if (otpForm) {
      otpForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(otpForm);
        DM_UI.showAlert('forgot-alert', '');
        const btn = otpForm.querySelector('button[type="submit"]');
        const otp = otpForm.otp.value.trim();

        btn.disabled = true;
        btn.textContent = 'Verifying OTP...';

        const res = await DM_API.post(
          '/auth/verify-reset-otp',
          { email: targetEmail, otp },
          { skipAuth: true, ignoreUnauthorizedRedirect: true }
        );

        btn.disabled = false;
        btn.textContent = 'Verify OTP & Continue';

        if (!res.ok) {
          DM_UI.applyFieldErrors(otpForm, res.errors);
          DM_UI.showAlert('forgot-alert', res.message, 'error');
          return;
        }

        window.sessionStorage.setItem(
          'dm_password_reset_ctx',
          JSON.stringify({
            email: targetEmail,
            reset_token: res.data.reset_token,
          })
        );
        window.location.href = 'reset-password.html';
      });
    }
  }

  function initResetPasswordPage() {
    let ctx = null;
    try {
      ctx = JSON.parse(window.sessionStorage.getItem('dm_password_reset_ctx') || 'null');
    } catch (_) {}

    const form = document.getElementById('reset-password-form');
    const missingBox = document.getElementById('reset-missing-context');

    if (!ctx || !ctx.email || !ctx.reset_token) {
      if (form) form.classList.add('hidden');
      if (missingBox) missingBox.classList.remove('hidden');
      return;
    }

    if (form) {
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(form);
        DM_UI.showAlert('reset-alert', '');
        const btn = form.querySelector('button[type="submit"]');
        btn.disabled = true;
        btn.textContent = 'Updating Password...';

        const res = await DM_API.post(
          '/auth/reset-password',
          {
            email: ctx.email,
            reset_token: ctx.reset_token,
            new_password: form.new_password.value,
            confirm_password: form.confirm_password.value,
          },
          { skipAuth: true, ignoreUnauthorizedRedirect: true }
        );

        btn.disabled = false;
        btn.textContent = 'Update Password';

        if (!res.ok) {
          DM_UI.applyFieldErrors(form, res.errors);
          DM_UI.showAlert('reset-alert', res.message, 'error');
          return;
        }

        window.sessionStorage.removeItem('dm_password_reset_ctx');
        DM_STORAGE.clearSession();
        window.location.href = 'login.html?reason=password_reset';
      });
    }
  }

  // =========================================================================
  // Profile Page Controller (Profile Update + Secure Email Change OTP Flow)
  // =========================================================================
  async function initProfilePage() {
    const session = await initProtectedPage('profile', 'My Profile');
    if (!session) return;

    const form = document.getElementById('profile-form');
    const changeEmailForm = document.getElementById('change-email-form');
    const verifyNewEmailForm = document.getElementById('verify-new-email-form');

    async function loadProfile() {
      const res = await DM_API.get('/farmers/profile');
      if (!res.ok) {
        DM_UI.showAlert('profile-alert', res.message, 'error');
        return;
      }

      const u = res.data.user;
      const setVal = (name, val) => {
        const el = form.querySelector(`[name="${name}"]`);
        if (el) el.value = val !== null && val !== undefined ? val : '';
      };

      setVal('full_name', u.full_name);
      setVal('village', u.village);
      setVal('taluka', u.taluka);
      setVal('district', u.district);
      setVal('state', u.state);
      setVal('pincode', u.pincode);
      setVal('dairy_name', u.dairy_name);
      setVal('cow_count', u.cow_count);
      setVal('buffalo_count', u.buffalo_count);
      setVal('default_rate_per_litre', u.default_rate_per_litre);
      setVal('preferred_language', u.preferred_language || 'en');

      const roMobile = document.getElementById('profile-mobile-display');
      const roCode = document.getElementById('profile-code-display');
      const roEmail = document.getElementById('profile-email-display');
      const verifyBadge = document.getElementById('profile-email-badge');
      const pendingNote = document.getElementById('profile-pending-email-note');

      if (roMobile) roMobile.textContent = u.mobile || '-';
      if (roCode) roCode.textContent = u.farmer_code || '-';
      if (roEmail) roEmail.textContent = u.email || '-';
      if (verifyBadge) {
        verifyBadge.className = u.email_verified ? 'badge badge-green' : 'badge badge-amber';
        verifyBadge.textContent = u.email_verified ? 'Verified' : 'Pending Verification';
      }
      if (pendingNote) {
        if (u.pending_email) {
          pendingNote.textContent = `Pending email change awaiting OTP verification: ${u.pending_email}`;
          pendingNote.classList.remove('hidden');
          if (verifyNewEmailForm) verifyNewEmailForm.classList.remove('hidden');
        } else {
          pendingNote.classList.add('hidden');
        }
      }
    }

    await loadProfile();

    if (form) {
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(form);
        DM_UI.showAlert('profile-alert', '');
        if (currentSession.isDemo) {
          showDemoNotice('profile-alert');
          return;
        }
        const btn = form.querySelector('button[type="submit"]');
        btn.disabled = true;

        const res = await DM_API.put('/farmers/profile', {
          full_name: form.full_name.value.trim(),
          village: form.village.value.trim(),
          taluka: form.taluka.value.trim(),
          district: form.district.value.trim(),
          state: form.state.value.trim(),
          pincode: form.pincode.value.trim(),
          dairy_name: form.dairy_name.value.trim(),
          cow_count: form.cow_count.value,
          buffalo_count: form.buffalo_count.value,
          default_rate_per_litre: form.default_rate_per_litre.value,
          preferred_language: form.preferred_language.value,
        });

        btn.disabled = false;

        if (!res.ok) {
          DM_UI.applyFieldErrors(form, res.errors);
          DM_UI.showAlert('profile-alert', res.message, res.status === 403 ? 'warning' : 'error');
          return;
        }

        DM_UI.showToast('Profile updated successfully.', 'success');
        await loadProfile();
      });
    }

    if (changeEmailForm) {
      changeEmailForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(changeEmailForm);
        DM_UI.showAlert('email-change-alert', '');
        if (currentSession.isDemo) {
          showDemoNotice('email-change-alert');
          return;
        }
        const btn = changeEmailForm.querySelector('button[type="submit"]');
        btn.disabled = true;

        const res = await DM_API.post('/auth/change-email', {
          new_email: changeEmailForm.new_email.value.trim(),
        });

        btn.disabled = false;

        if (!res.ok) {
          DM_UI.applyFieldErrors(changeEmailForm, res.errors);
          DM_UI.showAlert('email-change-alert', res.message, res.status === 503 || res.status === 403 ? 'warning' : 'error');
          return;
        }

        DM_UI.showAlert('email-change-alert', res.message, 'success');
        if (verifyNewEmailForm) verifyNewEmailForm.classList.remove('hidden');
        await loadProfile();
      });
    }

    if (verifyNewEmailForm) {
      verifyNewEmailForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        DM_UI.clearFieldErrors(verifyNewEmailForm);
        DM_UI.showAlert('email-change-alert', '');
        if (currentSession.isDemo) {
          showDemoNotice('email-change-alert');
          return;
        }
        const btn = verifyNewEmailForm.querySelector('button[type="submit"]');
        btn.disabled = true;

        const res = await DM_API.post('/auth/verify-new-email', {
          otp: verifyNewEmailForm.otp.value.trim(),
        });

        btn.disabled = false;

        if (!res.ok) {
          DM_UI.applyFieldErrors(verifyNewEmailForm, res.errors);
          DM_UI.showAlert('email-change-alert', res.message, 'error');
          return;
        }

        verifyNewEmailForm.reset();
        verifyNewEmailForm.classList.add('hidden');
        if (changeEmailForm) changeEmailForm.reset();
        DM_UI.showToast('Email address verified and updated!', 'success');
        await loadProfile();
      });
    }
  }

  global.DM_APP = {
    initProtectedPage,
    applyDemoReadOnlyUI,
    showDemoNotice,
    getSession: () => currentSession,
    initLoginPage,
    initRegisterPage,
    initVerifyEmailPage,
    initForgotPasswordPage,
    initResetPasswordPage,
    initProfilePage,
  };
})(window);
