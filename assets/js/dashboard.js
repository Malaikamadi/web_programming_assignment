/**
 * Django Girls Sierra Leone - Member Dashboard Interactions
 * Tab switching, keyboard navigation (ARIA tablist), and URL hash synchronization.
 */
(() => {
  'use strict';

  const layout = document.querySelector('.member-dashboard-layout');
  if (!layout) return;

  const dashboardTabMeta = {
    'tab-overview':  { title: 'Member Overview',        breadcrumb: 'Dashboard Home' },
    'tab-workshops': { title: 'Workshops & History',    breadcrumb: 'Browse & Participation' },
    'tab-resources': { title: 'Resource Library',       breadcrumb: 'Curated Tutorials & Guides' },
    'tab-profile':   { title: 'My Profile',             breadcrumb: 'Account, Photo & Interests' },
    'tab-track':     { title: 'Bootcamp Curriculum',    breadcrumb: 'Modules & Progress' },
    'tab-community': { title: 'Community & Mentorship', breadcrumb: 'Discussions & Mentor Requests' }
  };

  function switchDashboardTab(tabId, focusTab) {
    document.querySelectorAll('.tab-pane').forEach(pane => {
      pane.classList.remove('active');
    });

    document.querySelectorAll('.dash-nav-btn[data-tab]').forEach(btn => {
      btn.classList.remove('active');
      btn.setAttribute('aria-selected', 'false');
    });

    const targetPane = document.getElementById(tabId);
    if (targetPane) {
      targetPane.classList.add('active');
    }

    const targetBtn = document.querySelector(`.dash-nav-btn[data-tab="${tabId}"]`);
    if (targetBtn) {
      targetBtn.classList.add('active');
      targetBtn.setAttribute('aria-selected', 'true');
      if (focusTab) {
        targetBtn.focus();
      }
    }

    if (dashboardTabMeta[tabId]) {
      const titleEl = document.getElementById('currentTabTitle');
      const crumbEl = document.getElementById('breadcrumbSection');
      if (titleEl) titleEl.textContent = dashboardTabMeta[tabId].title;
      if (crumbEl) crumbEl.textContent = dashboardTabMeta[tabId].breadcrumb;
    }

    history.replaceState(null, null, '#' + tabId.replace('tab-', ''));
  }

  // Expose globally for in-page shortcut buttons inside dashboard tab partials
  window.switchDashboardTab = switchDashboardTab;

  const tabButtons = Array.from(document.querySelectorAll('.dash-nav-btn[data-tab]'));
  tabButtons.forEach((btn, idx) => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      switchDashboardTab(btn.getAttribute('data-tab'), false);
    });

    btn.addEventListener('keydown', (e) => {
      let nextIdx = null;
      if (e.key === 'ArrowDown' || e.key === 'ArrowRight') {
        nextIdx = (idx + 1) % tabButtons.length;
      } else if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') {
        nextIdx = (idx - 1 + tabButtons.length) % tabButtons.length;
      } else if (e.key === 'Home') {
        nextIdx = 0;
      } else if (e.key === 'End') {
        nextIdx = tabButtons.length - 1;
      }
      if (nextIdx !== null) {
        e.preventDefault();
        switchDashboardTab(tabButtons[nextIdx].getAttribute('data-tab'), true);
      }
    });
  });

  function syncDashboardTabFromHash(useInitialFallback) {
    const rawHash = window.location.hash.replace('#', '');
    const hashAliases = { mentors: 'community', curriculum: 'track' };
    const hash = hashAliases[rawHash] || rawHash;
    if (hash) {
      const matchingTab = 'tab-' + hash;
      if (document.getElementById(matchingTab)) {
        switchDashboardTab(matchingTab, false);
        return;
      }
    }
    if (useInitialFallback) {
      const initialTab = layout.getAttribute('data-initial-tab') || 'tab-overview';
      if (initialTab !== 'tab-overview') {
        switchDashboardTab(initialTab, false);
      }
    }
  }

  window.addEventListener('DOMContentLoaded', () => syncDashboardTabFromHash(true));
  window.addEventListener('hashchange', () => syncDashboardTabFromHash(false));
})();
