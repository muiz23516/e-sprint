(() => {
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  const createIcons = () => { if (window.lucide) window.lucide.createIcons(); };
  document.addEventListener('DOMContentLoaded', () => {
    createIcons();

    // Global module-to-module navigation transition. Only same-app page links
    // are intercepted; downloads, external links, form submissions, and
    // modified clicks retain their normal browser behaviour.
    const transitionRoot = document.documentElement;
    const transitionLayer = $('#moduleTransition');
    const transitionLabel = $('#moduleTransitionLabel');
    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    let navigationStarted = false;
    const appBasePath = window.location.pathname.slice(0, window.location.pathname.lastIndexOf('/') + 1);
    const nonPageEndpoints = /\/(?:download|profile_photo)\.php$/i;
    const fileExtension = /\.(?:pdf|docx?|xlsx?|pptx?|csv|txt|jpe?g|png|gif|webp|svg|zip|rar|7z|mp4|mp3)$/i;

    // Remove the entry state after the module has settled.
    window.setTimeout(() => transitionRoot.classList.remove('es-page-entering'), 720);
    window.addEventListener('pageshow', event => {
      if (event.persisted) {
        transitionRoot.classList.remove('es-page-leaving');
        transitionRoot.classList.add('es-page-entering');
        window.setTimeout(() => transitionRoot.classList.remove('es-page-entering'), 720);
      }
    });

    document.addEventListener('click', event => {
      if (navigationStarted || reducedMotion || event.defaultPrevented) return;
      if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const anchor = event.target.closest('a[href]');
      if (!anchor || anchor.hasAttribute('download') || anchor.target && anchor.target !== '_self') return;
      if (anchor.dataset.noTransition !== undefined || anchor.closest('[data-no-transition]')) return;

      const rawHref = anchor.getAttribute('href') || '';
      if (!rawHref || rawHref.startsWith('#') || /^(?:mailto:|tel:|javascript:|data:)/i.test(rawHref)) return;

      let destination;
      try { destination = new URL(anchor.href, window.location.href); } catch (_) { return; }
      if (destination.origin !== window.location.origin) return;
      if (!destination.pathname.startsWith(appBasePath)) return;
      if (nonPageEndpoints.test(destination.pathname) || fileExtension.test(destination.pathname)) return;
      if (destination.pathname === window.location.pathname && destination.search === window.location.search) return;

      event.preventDefault();
      navigationStarted = true;
      const navItem = anchor.closest('.nav-item');
      if (navItem) navItem.classList.add('is-pending');
      const label = (anchor.dataset.transitionLabel || anchor.querySelector('span')?.textContent || anchor.getAttribute('aria-label') || anchor.textContent || 'selected module').replace(/\s+/g, ' ').trim();
      if (transitionLabel) transitionLabel.textContent = `Loading ${label}`;
      if (transitionLayer) transitionLayer.setAttribute('aria-hidden', 'false');
      transitionRoot.classList.remove('es-page-entering');
      transitionRoot.classList.add('es-page-leaving');

      // A short exit animation makes navigation feel intentional without
      // adding a noticeable wait to normal module switching.
      window.setTimeout(() => { window.location.assign(destination.href); }, 230);
    }, true);

    // Prominent global feedback toast: pauses while hovered/focused and can be dismissed.
    const globalToast = $('[data-global-toast]');
    if (globalToast) {
      const duration = Math.max(2500, Number(globalToast.dataset.toastDuration || 6200));
      const timerBar = $('.global-toast__timer', globalToast);
      let remaining = duration;
      let startedAt = 0;
      let timerId = null;
      let removeId = null;
      const closeToast = () => {
        if (timerId) window.clearTimeout(timerId);
        if (removeId) window.clearTimeout(removeId);
        globalToast.classList.add('is-leaving');
        removeId = window.setTimeout(() => globalToast.remove(), 380);
      };
      const pauseToast = () => {
        if (!timerId) return;
        window.clearTimeout(timerId);
        timerId = null;
        remaining = Math.max(0, remaining - (Date.now() - startedAt));
        if (timerBar) timerBar.style.animationPlayState = 'paused';
      };
      const resumeToast = () => {
        if (timerId || globalToast.classList.contains('is-leaving')) return;
        startedAt = Date.now();
        if (timerBar) timerBar.style.animationPlayState = 'running';
        timerId = window.setTimeout(closeToast, remaining);
      };
      globalToast.addEventListener('mouseenter', pauseToast);
      globalToast.addEventListener('mouseleave', resumeToast);
      globalToast.addEventListener('focusin', pauseToast);
      globalToast.addEventListener('focusout', event => {
        if (!globalToast.contains(event.relatedTarget)) resumeToast();
      });
      $('.global-toast__close', globalToast)?.addEventListener('click', closeToast);
      resumeToast();
    }

    const body = document.body;
    const savedTheme = localStorage.getItem('esprint-theme') || body.dataset.theme || 'light';
    body.dataset.theme = savedTheme;
    const initialThemeButton = $('#themeToggle');
    if (initialThemeButton) { initialThemeButton.innerHTML = `<i data-lucide="${savedTheme === 'dark' ? 'sun' : 'moon'}"></i>`; initialThemeButton.setAttribute('aria-label', savedTheme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'); createIcons(); }
    $('#themeToggle')?.addEventListener('click', () => {
      const next = body.dataset.theme === 'dark' ? 'light' : 'dark';
      body.dataset.theme = next;
      localStorage.setItem('esprint-theme', next);
      const button = $('#themeToggle');
      if (button) { button.innerHTML = `<i data-lucide="${next === 'dark' ? 'sun' : 'moon'}"></i>`; button.setAttribute('aria-label', next === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'); }
      createIcons();
    });
    $('#profileTrigger')?.addEventListener('click', () => $('#profileMenu')?.classList.toggle('hidden'));
    document.addEventListener('click', e => { if (!e.target.closest('#profileTrigger') && !e.target.closest('#profileMenu')) $('#profileMenu')?.classList.add('hidden'); });
    $('#notificationBtn')?.addEventListener('click', () => {
      const panel = $('#notificationPanel');
      if (!panel) return;
      panel.classList.toggle('hidden');
      panel.classList.toggle('is-open', !panel.classList.contains('hidden'));
      $('#notificationBtn')?.setAttribute('aria-expanded', String(!panel.classList.contains('hidden')));
    });
    document.addEventListener('click', e => { if (!e.target.closest('.notification-wrap')) { $('#notificationPanel')?.classList.add('hidden'); $('#notificationPanel')?.classList.remove('is-open'); $('#notificationBtn')?.setAttribute('aria-expanded','false'); } });
    $('#mobileMenu')?.addEventListener('click', () => {
      $('#sidebar')?.classList.add('open');
      let backdrop = $('.mobile-backdrop');
      if (!backdrop) { backdrop = document.createElement('div'); backdrop.className = 'mobile-backdrop'; document.body.appendChild(backdrop); }
      backdrop.classList.add('show');
    });
    $('#sidebarClose')?.addEventListener('click', closeSidebar);
    document.addEventListener('click', e => { if (e.target.classList.contains('mobile-backdrop')) closeSidebar(); });
    function closeSidebar() { $('#sidebar')?.classList.remove('open'); $('.mobile-backdrop')?.classList.remove('show'); }
    const search = $('.search-box input');
    document.addEventListener('keydown', e => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); search?.focus(); } if (e.key === 'Escape') { $('#notificationPanel')?.classList.add('hidden'); $('#profileMenu')?.classList.add('hidden'); } });
    $$('[data-confirm]').forEach(el => el.addEventListener('click', e => { if (!confirm(el.dataset.confirm || 'Are you sure?')) e.preventDefault(); }));
    // Project Executive project picker on the HOD onboarding wizard.
    const roleSelect = $('#wizardRole');
    const managerSelect = $('#wizardManager');
    const projectOptions = () => $$('.wizard-project-option');
    const filterWizardProjects = () => {
      const role = roleSelect?.value;
      const managerId = managerSelect?.value || '';
      const managerField = $('#wizardManagerField');
      if (managerField) managerField.hidden = role !== 'exec';
      projectOptions().forEach(option => {
        const eligible = role !== 'exec' || (managerId && option.dataset.manager === managerId);
        option.hidden = !eligible;
        option.style.display = eligible ? '' : 'none';
        if (!eligible) { const checkbox = $('input[type="checkbox"]', option); if (checkbox) checkbox.checked = false; }
      });
      const roleNote = $('#wizardProjectNote');
      if (roleNote) roleNote.textContent = role === 'exec' ? 'Only projects assigned to the selected Project Manager can be allocated to this Executive.' : 'Select the projects this Project Manager will manage.';
    };
    roleSelect?.addEventListener('change', filterWizardProjects);
    managerSelect?.addEventListener('change', filterWizardProjects);
    if (roleSelect) filterWizardProjects();

    // Keep owner selectors limited to members of the currently selected project.
    const bindProjectOwnerFilter = (projectSelector, ownerSelector) => {
      const project = $(projectSelector);
      const owner = $(ownerSelector);
      if (!project || !owner) return;
      const filter = () => {
        const projectId = project.value;
        let selectedStillVisible = false;
        [...owner.options].forEach(option => {
          if (!option.value) { option.hidden = false; return; }
          const visible = option.dataset.projectId === projectId;
          option.hidden = !visible;
          option.disabled = !visible;
          if (visible && option.selected) selectedStillVisible = true;
        });
        if (!selectedStillVisible) owner.value = '';
      };
      project.addEventListener('change', filter);
      filter();
    };
    bindProjectOwnerFilter('#milestoneProjectSelect', '#milestoneOwnerSelect');
    bindProjectOwnerFilter('#issueProjectSelect', '#issueOwnerSelect');
  });
})();
