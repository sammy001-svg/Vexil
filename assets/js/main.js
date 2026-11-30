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

  /* ------------------------------------------------- homepage carousel -- */
  function initCarousel() {
    var root = document.querySelector('[data-carousel]');
    if (!root) { return; }

    var slides = Array.prototype.slice.call(root.querySelectorAll('.carousel__slide'));
    var dots   = Array.prototype.slice.call(root.querySelectorAll('.carousel__dot'));
    var live   = root.querySelector('[data-carousel-count]');
    if (slides.length < 2) { return; }

    var index    = 0;
    var timer    = null;
    var duration = parseInt(root.getAttribute('data-duration'), 10) || 6000;
    var reduced  = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function show(next, restart) {
      index = (next + slides.length) % slides.length;
      slides.forEach(function (s, i) {
        var on = i === index;
        s.classList.toggle('is-active', on);
        s.setAttribute('aria-hidden', on ? 'false' : 'true');
      });
      dots.forEach(function (d, i) {
        var on = i === index;
        d.classList.toggle('is-active', on);
        d.setAttribute('aria-selected', on ? 'true' : 'false');
        // Restart the progress animation on the newly active dot.
        if (on && restart !== false) {
          var clone = d.cloneNode(true);
          d.parentNode.replaceChild(clone, d);
          dots[i] = clone;
          bindDot(clone, i);
        }
      });
      if (live) { live.textContent = (index + 1) + ' / ' + slides.length; }
    }

    function bindDot(dot, i) {
      dot.addEventListener('click', function () { stop(); show(i); start(); });
    }

    function next() { show(index + 1); }
    function prev() { show(index - 1); }

    function start() {
      if (reduced) { return; }
      stop();
      root.classList.remove('is-paused');
      timer = window.setInterval(next, duration);
    }
    function stop() {
      if (timer) { window.clearInterval(timer); timer = null; }
      root.classList.add('is-paused');
    }

    dots.forEach(bindDot);

    var nextBtn = root.querySelector('[data-carousel-next]');
    var prevBtn = root.querySelector('[data-carousel-prev]');
    if (nextBtn) { nextBtn.addEventListener('click', function () { stop(); next(); start(); }); }
    if (prevBtn) { prevBtn.addEventListener('click', function () { stop(); prev(); start(); }); }

    // Pause while the visitor is interacting or reading.
    root.addEventListener('mouseenter', stop);
    root.addEventListener('mouseleave', start);
    root.addEventListener('focusin', stop);
    root.addEventListener('focusout', start);

    // Do not animate in a background tab.
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) { stop(); } else { start(); }
    });

    // Keyboard, when the carousel has focus.
    root.addEventListener('keydown', function (ev) {
      if (ev.key === 'ArrowRight') { ev.preventDefault(); stop(); next(); start(); }
      if (ev.key === 'ArrowLeft')  { ev.preventDefault(); stop(); prev(); start(); }
    });

    // Swipe on touch devices.
    var startX = null;
    root.addEventListener('touchstart', function (ev) {
      startX = ev.touches[0].clientX;
      stop();
    }, { passive: true });
    root.addEventListener('touchend', function (ev) {
      if (startX === null) { return; }
      var dx = ev.changedTouches[0].clientX - startX;
      if (Math.abs(dx) > 45) { dx < 0 ? next() : prev(); }
      startX = null;
      start();
    });

    show(0, false);
    if (reduced) {
      root.classList.add('is-paused');
    } else {
      start();
    }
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
    initCarousel();
  });
}());
