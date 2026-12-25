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

  /* ------------------------------------------------- 3D pointer tilt ----- */
  function initTilt() {
    var cards = document.querySelectorAll('[data-tilt]');
    if (!cards.length) { return; }

    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var coarse  = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
    if (reduced) { return; }

    // A touch screen has no pointer to follow, so the card rests at an angle
    // from CSS and tilts under a finger instead.
    if (coarse) {
      Array.prototype.forEach.call(cards, function (card) {
        var max  = parseFloat(card.getAttribute('data-tilt')) || 9;
        var rect = null;

        function track(ev) {
          var t = ev.touches && ev.touches[0];
          if (!t || !rect) { return; }
          var px = (t.clientX - rect.left) / rect.width  - 0.5;
          var py = (t.clientY - rect.top)  / rect.height - 0.5;
          card.style.setProperty('--ry', (px * max * 2).toFixed(2) + 'deg');
          card.style.setProperty('--rx', (-py * max * 2).toFixed(2) + 'deg');
        }

        card.addEventListener('touchstart', function (ev) {
          rect = card.getBoundingClientRect();
          card.classList.add('is-dragging');
          track(ev);
        }, { passive: true });

        card.addEventListener('touchmove', track, { passive: true });

        function release() {
          card.classList.remove('is-dragging');
          // Back to the resting angle the stylesheet defines, not flat.
          card.style.removeProperty('--rx');
          card.style.removeProperty('--ry');
        }
        card.addEventListener('touchend', release);
        card.addEventListener('touchcancel', release);
      });
      return;
    }

    Array.prototype.forEach.call(cards, function (card) {
      var max = parseFloat(card.getAttribute('data-tilt')) || 9;
      var frame = null;

      function apply(ev) {
        if (frame) { return; }
        frame = window.requestAnimationFrame(function () {
          frame = null;
          var r = card.getBoundingClientRect();
          // -0.5 .. 0.5 from the centre of the card
          var px = (ev.clientX - r.left) / r.width  - 0.5;
          var py = (ev.clientY - r.top)  / r.height - 0.5;
          // Rotating about X responds to vertical movement, and vice versa.
          card.style.setProperty('--ry', (px * max * 2).toFixed(2) + 'deg');
          card.style.setProperty('--rx', (-py * max * 2).toFixed(2) + 'deg');
        });
      }

      card.addEventListener('pointerenter', function () { card.classList.add('is-tilting'); });
      card.addEventListener('pointermove', apply);
      card.addEventListener('pointerleave', function () {
        card.classList.remove('is-tilting');
        card.style.setProperty('--rx', '0deg');
        card.style.setProperty('--ry', '0deg');
      });
    });
  }

  /* ------------------------------------------------ animated figures ----- */
  function initCountUp() {
    var els = document.querySelectorAll('[data-countup]');
    if (!els.length) { return; }

    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function run(el) {
      var target = parseFloat(el.getAttribute('data-countup'));
      var prefix = el.getAttribute('data-prefix') || '';
      var dp     = parseInt(el.getAttribute('data-decimals'), 10);
      if (isNaN(dp)) { dp = 2; }
      if (isNaN(target)) { return; }

      function render(v) {
        el.textContent = prefix + v.toLocaleString('en-US', {
          minimumFractionDigits: dp, maximumFractionDigits: dp
        });
      }

      if (reduced || target === 0) { render(target); return; }

      var duration = 750;
      var started  = null;
      function step(ts) {
        if (started === null) { started = ts; }
        var p = Math.min((ts - started) / duration, 1);
        // ease-out so it settles rather than stopping dead
        render(target * (1 - Math.pow(1 - p, 3)));
        if (p < 1) { window.requestAnimationFrame(step); }
      }
      window.requestAnimationFrame(step);
    }

    // Only animate once the figure is actually on screen.
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting) { run(entry.target); io.unobserve(entry.target); }
        });
      }, { threshold: 0.3 });
      Array.prototype.forEach.call(els, function (el) { io.observe(el); });
    } else {
      Array.prototype.forEach.call(els, run);
    }
  }

  /* ----------------------------------------------- copy to clipboard ----- */
  /* ---------------------------------------------------------------- modal --
     The withdrawal dialog. The button that opens it is a real link to the
     wallet page, so with JavaScript off nothing is lost - the same fields are
     on that page. Here we intercept it and show the dialog in place.       */
  /* Show only the fields the chosen method needs, and disable the hidden ones
     so an empty M-Pesa box cannot fail validation for a bank payout. Used by
     the dialog and by the same form inline on the wallet page. */
  function syncWithdrawPanes(scope) {
    // The chosen method: a checked radio, or a select's value.
    var picked = scope.querySelector('[data-withdraw-method]:checked')
              || scope.querySelector('select[data-withdraw-method]');
    if (!picked) { return; }
    var method = picked.value;

    // Each pane is named after the method it belongs to. A method whose
    // details are already on file has no pane at all.
    var panes = scope.querySelectorAll('[data-withdraw-pane]');
    for (var i = 0; i < panes.length; i++) {
      var show = panes[i].getAttribute('data-withdraw-pane') === method;
      panes[i].hidden = !show;

      var fields = panes[i].querySelectorAll('input, select');
      for (var j = 0; j < fields.length; j++) {
        fields[j].disabled = !show;
      }
    }
  }

  /* The same switch, for every withdrawal form on the page that is not the
     dialog - that is, the inline one on the wallet page. */
  function initWithdrawForms() {
    var controls = document.querySelectorAll('[data-withdraw-method]');
    var synced = [];
    for (var i = 0; i < controls.length; i++) {
      (function (control) {
        var scope = control.closest ? control.closest('form') : null;
        if (!scope) { return; }
        control.addEventListener('change', function () { syncWithdrawPanes(scope); });
        if (synced.indexOf(scope) === -1) { synced.push(scope); syncWithdrawPanes(scope); }
      }(controls[i]));
    }

    // "Max" fills the amount with everything available.
    document.addEventListener('click', function (ev) {
      var btn = ev.target.closest ? ev.target.closest('[data-fill]') : null;
      if (!btn) { return; }
      var input = document.getElementById(btn.getAttribute('data-fill-target'));
      if (input) { input.value = btn.getAttribute('data-fill'); input.focus(); }
    });
  }

  function initWithdrawModal() {
    var modal = document.getElementById('withdraw-modal');
    if (!modal) { return; }

    var lastFocused = null;

    function openModal(ev) {
      if (ev) { ev.preventDefault(); }
      lastFocused = document.activeElement;
      modal.hidden = false;
      modal.setAttribute('aria-hidden', 'false');
      document.body.classList.add('modal-open');

      // Focus the first thing someone would actually fill in.
      var first = modal.querySelector('input:not([type=hidden]):not([disabled]), select:not([disabled])');
      if (first) { try { first.focus(); } catch (e) {} }
      syncPanes();
    }

    function closeModal() {
      modal.hidden = true;
      modal.setAttribute('aria-hidden', 'true');
      document.body.classList.remove('modal-open');
      if (lastFocused && lastFocused.focus) { try { lastFocused.focus(); } catch (e) {} }
    }

    function syncPanes() { syncWithdrawPanes(modal); }

    document.addEventListener('click', function (ev) {
      var open = ev.target.closest ? ev.target.closest('[data-withdraw-open]') : null;
      if (open) { openModal(ev); return; }

      var close = ev.target.closest ? ev.target.closest('[data-modal-close]') : null;
      if (close && modal.contains(close)) { ev.preventDefault(); closeModal(); }
    });

    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && !modal.hidden) { closeModal(); }
    });

    var method = modal.querySelector('[data-withdraw-method]');
    if (method) { method.addEventListener('change', syncPanes); }
    syncPanes();

    // Arriving at the wallet from the sidebar button opens it straight away.
    if (window.location.hash === '#withdraw') { openModal(null); }
  }

  /* ------------------------------------------------- portal account menu --
     A <details>, so it opens without JavaScript. This only adds what a
     <details> cannot do on its own: close when you tap elsewhere or press
     Escape, which is what a menu is expected to do. */
  function initDismissible() {
    var menus = document.querySelectorAll('details[data-dismiss-outside]');
    if (!menus.length) { return; }

    document.addEventListener('click', function (ev) {
      for (var i = 0; i < menus.length; i++) {
        if (menus[i].open && !menus[i].contains(ev.target)) { menus[i].open = false; }
      }
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Escape') { return; }
      for (var i = 0; i < menus.length; i++) {
        if (menus[i].open) {
          menus[i].open = false;
          var s = menus[i].querySelector('summary');
          if (s) { s.focus(); }
        }
      }
    });
  }

  /* On a phone the portal sections are a horizontal strip. Bring the current
     one into view, so "Security" is not hidden off the right-hand edge on
     the Security page. */
  function initPortalTabs() {
    var active = document.querySelector('.pnav .is-active');
    var strip = document.querySelector('.pnav');
    if (!active || !strip || strip.scrollWidth <= strip.clientWidth) { return; }
    strip.scrollLeft = Math.max(0, active.offsetLeft - 12);
  }

  function initCopy() {
    document.addEventListener('click', function (ev) {
      var btn = ev.target.closest ? ev.target.closest('[data-copy]') : null;
      if (!btn) { return; }
      ev.preventDefault();

      var text = btn.getAttribute('data-copy');
      var done = function () {
        var label = btn.querySelector('[data-copy-label]');
        var original = label ? label.textContent : null;
        btn.classList.add('is-done');
        if (label) { label.textContent = 'Copied'; }
        window.setTimeout(function () {
          btn.classList.remove('is-done');
          if (label && original !== null) { label.textContent = original; }
        }, 1600);
      };

      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(function () {});
        return;
      }
      // Fallback for pages not served over HTTPS.
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.setAttribute('readonly', '');
      ta.style.position = 'fixed';
      ta.style.left = '-9999px';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); done(); } catch (e) {}
      document.body.removeChild(ta);
    });
  }

  function initWhatsAppChat() {
    var widget = document.querySelector('[data-wa-widget]');
    if (!widget) { return; }

    var toggle   = widget.querySelector('[data-wa-toggle]');
    var dialog   = document.getElementById('wa-chat-dialog');
    var closeBtn = widget.querySelector('[data-wa-close]');
    var input    = widget.querySelector('[data-wa-input]');
    var sendLink = widget.querySelector('[data-wa-send]');
    var presets  = widget.querySelectorAll('[data-wa-question]');
    if (!toggle || !dialog || !sendLink) { return; }

    var baseUrl  = widget.getAttribute('data-wa-base') || '';
    var fallback = widget.getAttribute('data-wa-fallback') || '';

    function syncHref() {
      var text = input ? input.value.trim() : '';
      if (!text) { text = fallback; }
      sendLink.setAttribute('href', text ? (baseUrl + '?text=' + encodeURIComponent(text)) : baseUrl);
    }

    function setOpen(open) {
      dialog.hidden = !open;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) {
        syncHref();
        if (input) { window.setTimeout(function () { input.focus(); }, 20); }
      }
    }

    toggle.addEventListener('click', function (ev) {
      ev.preventDefault();
      setOpen(dialog.hidden);
    });

    if (closeBtn) {
      closeBtn.addEventListener('click', function () {
        setOpen(false);
        toggle.focus();
      });
    }

    Array.prototype.forEach.call(presets, function (btn) {
      btn.addEventListener('click', function () {
        Array.prototype.forEach.call(presets, function (b) { b.classList.remove('is-selected'); });
        btn.classList.add('is-selected');
        if (input) {
          input.value = btn.getAttribute('data-wa-question') || '';
          input.focus();
        }
        syncHref();
      });
    });

    if (input) {
      input.addEventListener('input', function () {
        Array.prototype.forEach.call(presets, function (b) {
          var q = b.getAttribute('data-wa-question') || '';
          b.classList.toggle('is-selected', input.value.trim() === q);
        });
        syncHref();
      });
      input.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter' && !ev.shiftKey) {
          ev.preventDefault();
          syncHref();
          sendLink.click();
        }
      });
    }

    document.addEventListener('click', function (ev) {
      if (!dialog.hidden && !widget.contains(ev.target)) {
        setOpen(false);
      }
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && !dialog.hidden) {
        setOpen(false);
        toggle.focus();
      }
    });

    syncHref();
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
    initTilt();
    initCountUp();
    initCopy();
    initWithdrawForms();
    initWithdrawModal();
    initDismissible();
    initPortalTabs();
    initWhatsAppChat();
  });
}());
