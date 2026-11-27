/**
 * Django Girls Sierra Leone - Interactive Scripts
 * Accessible mobile navigation, password controls, and alert dismissal.
 */

document.addEventListener('DOMContentLoaded', () => {
  // 1. Mobile Navigation Drawer Toggle
  const navToggleBtn = document.getElementById('navToggleBtn');
  const headerNavPanel = document.getElementById('headerNavPanel');

  if (navToggleBtn && headerNavPanel) {
    const closeMenu = () => {
      headerNavPanel.classList.remove('is-open');
      navToggleBtn.setAttribute('aria-expanded', 'false');
    };

    navToggleBtn.addEventListener('click', () => {
      const willOpen = !headerNavPanel.classList.contains('is-open');
      headerNavPanel.classList.toggle('is-open', willOpen);
      navToggleBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && headerNavPanel.classList.contains('is-open')) {
        closeMenu();
        navToggleBtn.focus();
      }
    });

    headerNavPanel.querySelectorAll('a').forEach(link => {
      link.addEventListener('click', closeMenu);
    });
  }

  // 2. Password Visibility Toggle
  const toggleButtons = document.querySelectorAll('.password-toggle-btn');
  toggleButtons.forEach(btn => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      const targetId = btn.getAttribute('data-target');
      const input = document.getElementById(targetId);
      if (!input) return;

      if (input.type === 'password') {
        input.type = 'text';
        btn.textContent = 'Hide';
        btn.setAttribute('aria-label', 'Hide password');
      } else {
        input.type = 'password';
        btn.textContent = 'Show';
        btn.setAttribute('aria-label', 'Show password');
      }
    });
  });

  // 3. Real-time Password Confirmation Matching (Register Page)
  const passwordInput = document.getElementById('password');
  const confirmPasswordInput = document.getElementById('confirm_password');
  const matchIndicator = document.getElementById('password-match-feedback');

  if (passwordInput && confirmPasswordInput && matchIndicator) {
    function checkPasswordsMatch() {
      const pass = passwordInput.value;
      const confirm = confirmPasswordInput.value;

      if (!confirm) {
        matchIndicator.textContent = '';
        matchIndicator.className = 'form-helper';
        return;
      }

      if (pass === confirm) {
        matchIndicator.innerHTML = '<span style="color: #047857; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;"><svg style="width:14px;height:14px;stroke-width:2;stroke:currentColor;fill:none;" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg> Passwords match</span>';
      } else {
        matchIndicator.innerHTML = '<span style="color: #be123c; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;"><svg style="width:14px;height:14px;stroke-width:2;stroke:currentColor;fill:none;" viewBox="0 0 24 24" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg> Passwords do not match</span>';
      }
    }

    passwordInput.addEventListener('input', checkPasswordsMatch);
    confirmPasswordInput.addEventListener('input', checkPasswordsMatch);
  }

  // 4. Dismissible Alerts
  const alerts = document.querySelectorAll('.alert');
  alerts.forEach(alert => {
    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.innerHTML = '&times;';
    closeBtn.className = 'alert-close-btn';
    closeBtn.setAttribute('aria-label', 'Dismiss message');
    closeBtn.addEventListener('click', () => {
      alert.style.transition = 'opacity 0.2s ease';
      alert.style.opacity = '0';
      setTimeout(() => alert.remove(), 200);
    });
    alert.appendChild(closeBtn);
  });
});
