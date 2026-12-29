/**
 * Shared UI interactions for AMGS dashboards.
 */
document.addEventListener('DOMContentLoaded', function () {
  // Mobile sidebar drawer
  var sidebar = document.getElementById('amgs-sidebar');
  var overlay = document.getElementById('amgs-sidebar-overlay');
  var openBtn = document.getElementById('amgs-sidebar-open');
  var closeBtn = document.getElementById('amgs-sidebar-close');
  var root = document.documentElement;
  var toggleBtn = document.getElementById('amgs-sidebar-toggle');
  var toggleIcon = document.getElementById('amgs-sidebar-toggle-icon');
  var COLLAPSE_KEY = 'amgs-sidebar-collapsed';

  function setSidebar(open) {
    if (!sidebar || !overlay) return;
    sidebar.classList.toggle('-translate-x-full', !open);
    overlay.classList.toggle('hidden', !open);
    document.body.classList.toggle('overflow-hidden', open);
  }

  if (openBtn) openBtn.addEventListener('click', function () { setSidebar(true); });
  if (closeBtn) closeBtn.addEventListener('click', function () { setSidebar(false); });
  if (overlay) overlay.addEventListener('click', function () { setSidebar(false); });

  // Desktop sidebar collapse / expand
  function isDesktop() {
    return window.matchMedia('(min-width: 1024px)').matches;
  }
  function isCollapsed() {
    return root.classList.contains('sidebar-collapsed');
  }
  function syncToggleButton() {
    if (!toggleBtn) return;
    var collapsed = isCollapsed();
    toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    toggleBtn.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
    toggleBtn.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
    if (toggleIcon) toggleIcon.classList.toggle('rotate-180', collapsed);
  }

  // Floating tooltip shown only when the sidebar is collapsed on desktop.
  var tooltip = document.createElement('div');
  tooltip.id = 'amgs-sidebar-tooltip';
  tooltip.setAttribute('role', 'tooltip');
  tooltip.className = 'fixed z-[100] hidden pointer-events-none whitespace-nowrap rounded-md bg-[#0B1425] text-white text-xs font-medium px-2.5 py-1.5 shadow-elevated border border-[#34445D]';
  document.body.appendChild(tooltip);

  function showTooltip(el) {
    if (!isDesktop() || !isCollapsed()) return;
    var label = el.getAttribute('data-tooltip');
    if (!label) return;
    tooltip.textContent = label;
    tooltip.classList.remove('hidden');
    var rect = el.getBoundingClientRect();
    var tipRect = tooltip.getBoundingClientRect();
    tooltip.style.left = Math.round(rect.right + 12) + 'px';
    tooltip.style.top = Math.round(rect.top + (rect.height / 2) - (tipRect.height / 2)) + 'px';
  }
  function hideTooltip() {
    tooltip.classList.add('hidden');
  }

  if (sidebar) {
    sidebar.querySelectorAll('[data-tooltip]').forEach(function (el) {
      el.addEventListener('mouseenter', function () { showTooltip(el); });
      el.addEventListener('mouseleave', hideTooltip);
      el.addEventListener('focus', function () { showTooltip(el); });
      el.addEventListener('blur', hideTooltip);
      el.addEventListener('click', hideTooltip);
    });
    sidebar.addEventListener('scroll', hideTooltip, true);
  }

  if (toggleBtn) {
    toggleBtn.addEventListener('click', function () {
      root.classList.toggle('sidebar-collapsed');
      try {
        localStorage.setItem(COLLAPSE_KEY, isCollapsed() ? '1' : '0');
      } catch (e) {}
      hideTooltip();
      syncToggleButton();
    });
  }
  window.addEventListener('resize', hideTooltip);
  syncToggleButton();

  // Visual display-only deadline countdown timers (NEVER authoritative!)
  document.querySelectorAll('[data-countdown-utc]').forEach(function (el) {
    var raw = el.getAttribute('data-countdown-utc');
    if (!raw) return;
    var targetMs = Date.parse(raw.replace(' ', 'T') + 'Z');
    var serverInitMs = Date.parse((el.getAttribute('data-server-utc') || '').replace(' ', 'T') + 'Z');
    var offsetMs = isNaN(serverInitMs) ? 0 : (serverInitMs - Date.now());

    function tick() {
      var remaining = targetMs - (Date.now() + offsetMs);
      if (remaining <= 0) {
        el.textContent = 'Deadline reached (server-enforced)';
        el.classList.add('text-[#DC2626]');
        return;
      }
      var secs = Math.floor(remaining / 1000);
      var days = Math.floor(secs / 86400);
      var hrs = Math.floor((secs % 86400) / 3600);
      var mins = Math.floor((secs % 3600) / 60);
      var remSecs = secs % 60;
      var parts = [];
      if (days > 0) parts.push(days + 'd');
      parts.push(String(hrs).padStart(2, '0') + 'h');
      parts.push(String(mins).padStart(2, '0') + 'm');
      parts.push(String(remSecs).padStart(2, '0') + 's');
      el.textContent = parts.join(' ') + ' remaining';
      if (remaining < 3600 * 1000) {
        el.classList.add('text-[#DC2626]');
      } else if (remaining < 24 * 3600 * 1000) {
        el.classList.add('text-[#D97706]');
      }
    }
    tick();
    setInterval(tick, 1000);
  });

  // Confirmation modal on destructive forms (replaces window.confirm pop-ups)
  var confirmDialog = document.getElementById('amgs-confirm-dialog');
  var confirmMessage = document.getElementById('amgs-confirm-message');
  var confirmOk = document.getElementById('amgs-confirm-ok');
  var confirmCancel = document.getElementById('amgs-confirm-cancel');
  var pendingConfirm = null;

  function closeConfirmDialog() {
    pendingConfirm = null;
    if (confirmDialog && confirmDialog.open) confirmDialog.close();
  }

  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (form.dataset.confirmed === '1') {
        delete form.dataset.confirmed;
        return;
      }
      var msg = form.getAttribute('data-confirm') || 'Are you sure you want to continue?';
      if (!confirmDialog || typeof confirmDialog.showModal !== 'function') {
        if (!window.confirm(msg)) ev.preventDefault();
        return;
      }
      ev.preventDefault();
      pendingConfirm = { form: form, submitter: ev.submitter || null };
      if (confirmMessage) confirmMessage.textContent = msg;
      confirmDialog.showModal();
    });
  });

  if (confirmDialog) {
    if (confirmOk) {
      confirmOk.addEventListener('click', function () {
        if (!pendingConfirm) { closeConfirmDialog(); return; }
        var form = pendingConfirm.form;
        var submitter = pendingConfirm.submitter;
        pendingConfirm = null;
        confirmDialog.close();
        form.dataset.confirmed = '1';
        if (typeof form.requestSubmit === 'function') {
          if (submitter && submitter.form === form) {
            form.requestSubmit(submitter);
          } else {
            form.requestSubmit();
          }
        } else {
          form.submit();
        }
      });
    }
    if (confirmCancel) confirmCancel.addEventListener('click', closeConfirmDialog);
    confirmDialog.addEventListener('cancel', function () { pendingConfirm = null; });
    confirmDialog.addEventListener('click', function (ev) {
      if (ev.target === confirmDialog) closeConfirmDialog();
    });
  }

  // Simple tab groups (used on the admin enrolments page)
  document.querySelectorAll('[data-tab-group]').forEach(function (group) {
    var buttons = group.querySelectorAll('[data-tab-target]');
    var panels = group.querySelectorAll('[data-tab-panel]');
    function activate(id) {
      buttons.forEach(function (btn) {
        btn.setAttribute('aria-selected', btn.getAttribute('data-tab-target') === id ? 'true' : 'false');
      });
      panels.forEach(function (panel) {
        panel.classList.toggle('hidden', panel.getAttribute('data-tab-panel') !== id);
      });
    }
    buttons.forEach(function (btn) {
      btn.addEventListener('click', function () { activate(btn.getAttribute('data-tab-target')); });
    });
  });

  // Dependent selects: a child select can show only options that belong to
  // the selected parent option (for example school -> department).
  document.querySelectorAll('select[data-parent-select]').forEach(function (child) {
    var parent = document.querySelector(child.getAttribute('data-parent-select'));
    if (!parent) return;
    var options = Array.prototype.slice.call(child.options);
    function applyParentFilter() {
      var parentVal = parent.value;
      var firstVisible = null;
      options.forEach(function (opt) {
        if (!opt.value) return;
        var owner = opt.getAttribute('data-parent');
        var belongs = !owner || !parentVal || owner === parentVal;
        opt.hidden = !belongs;
        opt.disabled = !belongs;
        if (belongs && !firstVisible) firstVisible = opt;
      });
      var current = child.options[child.selectedIndex];
      if (current && current.value && (current.disabled || current.hidden)) {
        child.value = firstVisible ? firstVisible.value : '';
      }
    }
    parent.addEventListener('change', applyParentFilter);
    applyParentFilter();
  });

  // Copy button helper (for one-time activation/reset links)
  document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var sel = btn.getAttribute('data-copy-target');
      var target = sel ? document.querySelector(sel) : null;
      if (!target) return;
      var text = target.value !== undefined ? target.value : target.textContent;
      navigator.clipboard.writeText(text).then(function () {
        var orig = btn.textContent;
        btn.textContent = 'Copied!';
        setTimeout(function () { btn.textContent = orig; }, 1800);
      }).catch(function () {});
    });
  });

  // Auto-dismiss success notices so long pages stay readable.
  document.querySelectorAll('.alert-success').forEach(function (el) {
    setTimeout(function () {
      el.style.transition = 'opacity 0.4s ease';
      el.style.opacity = '0';
      setTimeout(function () { el.remove(); }, 450);
    }, 7000);
  });

  // Prevent accidental double submission on POST forms.
  document.querySelectorAll('form[method="post"], form:not([method])').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (ev.defaultPrevented) return;
      // Let the browser serialize the clicked submitter's name/value before locking the UI.
      window.setTimeout(function () {
        form.dataset.submitting = '1';
        form.querySelectorAll('button[type="submit"], button:not([type])').forEach(function (btn) {
          btn.disabled = true;
          btn.setAttribute('aria-busy', 'true');
        });
      }, 0);
    });
  });
});
