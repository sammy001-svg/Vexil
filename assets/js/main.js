/* ===========================================================================
   VEXIL - front-end behaviour
   Vanilla JavaScript, no dependencies. Progressive: the site works without it.
   =========================================================================== */
(function () {
  'use strict';

  /* ------------------------------------------------- mobile navigation -- */
  function initNav() {
    var toggle = document.querySelector('[data-nav-toggle]');
    var nav = document.getElementById('primary-nav');
    if (!toggle || !nav) { return; }

    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    document.addEventListener('click', function (ev) {
      if (!nav.classList.contains('is-open')) { return; }
      if (nav.contains(ev.target) || toggle.contains(ev.target)) { return; }
      nav.classList.remove('is-open');
      toggle.setAttribute('aria-expanded', 'false');
    });
  }

  /* --------------------------------------------- admin sidebar on small -- */
  function initAdminNav() {
    var burger = document.querySelector('[data-admin-toggle]');
    var side = document.querySelector('.admin-side');
    if (!burger || !side) { return; }
    burger.addEventListener('click', function () {
      var open = side.classList.toggle('is-open');
      burger.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  /* -------------------------------------- stock photo fallback handling -- */
  function initImageFallback() {
    var imgs = document.querySelectorAll('img[data-fallback]');
    Array.prototype.forEach.call(imgs, function (img) {
      img.addEventListener('error', function handle() {
        img.removeEventListener('error', handle);
        var fb = img.getAttribute('data-fallback');
        if (fb && img.src !== fb) { img.src = fb; }
      });
      // Catch images that already failed before this script ran.
      if (img.complete && img.naturalWidth === 0) {
        var fb = img.getAttribute('data-fallback');
        if (fb && img.src !== fb) { img.src = fb; }
      }
    });
  }

  /* ----------------------------------------------- password visibility -- */
  function initPasswordToggle() {
    var buttons = document.querySelectorAll('[data-toggle-password]');
    Array.prototype.forEach.call(buttons, function (btn) {
      btn.addEventListener('click', function () {
        var input = document.getElementById(btn.getAttribute('data-toggle-password'));
        if (!input) { return; }
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.textContent = show ? 'Hide' : 'Show';
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      });
    });
  }

  /* --------------------------------------------- password strength hint -- */
  function initPasswordMeter() {
    var input = document.querySelector('[data-password-meter]');
    if (!input) { return; }
    var meter = document.getElementById(input.getAttribute('data-password-meter'));
    if (!meter) { return; }

    input.addEventListener('input', function () {
      var v = input.value, score = 0;
      if (v.length >= 8) { score++; }
      if (v.length >= 12) { score++; }
      if (/[A-Z]/.test(v) && /[a-z]/.test(v)) { score++; }
      if (/[0-9]/.test(v) && /[^A-Za-z0-9]/.test(v)) { score++; }
      if (v.length === 0) { score = 0; }
      meter.setAttribute('data-score', String(Math.min(score, 4)));
    });
  }

  /* ------------------------------------------------------ confirm links -- */
  function initConfirms() {
    document.addEventListener('click', function (ev) {
      var el = ev.target.closest ? ev.target.closest('[data-confirm]') : null;
      if (!el) { return; }
      if (!window.confirm(el.getAttribute('data-confirm'))) {
        ev.preventDefault();
        ev.stopPropagation();
      }
    });
  }

  /* ------------------------------------- submit-once guard on all forms -- */
  function initSubmitGuard() {
    var forms = document.querySelectorAll('form[data-guard]');
    Array.prototype.forEach.call(forms, function (form) {
      form.addEventListener('submit', function () {
        var btn = form.querySelector('[type="submit"]');
        if (!btn || btn.disabled) { return; }
        window.setTimeout(function () {
          btn.disabled = true;
          btn.dataset.originalText = btn.textContent;
          btn.textContent = btn.getAttribute('data-busy') || 'Please wait...';
        }, 0);
      });
    });
  }

  /* --------------------------------- auto-submit filter forms on change -- */
  function initAutoFilters() {
    var selects = document.querySelectorAll('[data-auto-submit]');
    Array.prototype.forEach.call(selects, function (el) {
      el.addEventListener('change', function () {
        if (el.form) { el.form.submit(); }
      });
    });
  }

  /* ------------------------------------------- live category price echo -- */
  function initCategoryEcho() {
    var radios = document.querySelectorAll('input[name="category_id"]');
    var out = document.querySelector('[data-selected-rate]');
    if (!radios.length || !out) { return; }
    function sync() {
      Array.prototype.forEach.call(radios, function (r) {
        if (r.checked) {
          out.textContent = r.getAttribute('data-price') || '';
          var name = document.querySelector('[data-selected-name]');
          if (name) { name.textContent = r.getAttribute('data-name') || ''; }
        }
      });
    }
    Array.prototype.forEach.call(radios, function (r) { r.addEventListener('change', sync); });
    sync();
  }

  /* ------------------------------------- dismiss flash messages on click -- */
  function initFlashDismiss() {
    var alerts = document.querySelectorAll('.alert[data-dismissible]');
    Array.prototype.forEach.call(alerts, function (a) {
      a.style.cursor = 'pointer';
      a.title = 'Click to dismiss';
      a.addEventListener('click', function () { a.remove(); });
    });
  }

  /* ------------------------------------------------------- bootstrap ---- */
  function ready(fn) {
    if (document.readyState !== 'loading') { fn(); }
    else { document.addEventListener('DOMContentLoaded', fn); }
  }

  ready(function () {
    initNav();
    initAdminNav();
    initImageFallback();
    initPasswordToggle();
    initPasswordMeter();
    initConfirms();
    initSubmitGuard();
    initAutoFilters();
    initCategoryEcho();
    initFlashDismiss();
  });
}());
