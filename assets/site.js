// Smart Chunks — static demo interactions. No dependencies.
(function () {
  var doc = document.documentElement;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  // Masthead date: the build bakes in the day it ran, which goes stale on days nothing publishes.
  // Show the reader's today instead; the baked-in date stays as the no-JS fallback.
  try {
    var dl = $('.date-line');
    if (dl) dl.textContent = new Date().toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric' });
  } catch (e) {}

  // Theme: remembered per viewer, falls back to the OS setting.
  try { var saved = localStorage.getItem('sc-theme'); if (saved) doc.setAttribute('data-theme', saved); } catch (e) {}
  $$('[data-theme-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var dark = doc.getAttribute('data-theme') === 'dark' ||
        (!doc.getAttribute('data-theme') && matchMedia('(prefers-color-scheme: dark)').matches);
      var next = dark ? 'light' : 'dark';
      doc.setAttribute('data-theme', next);
      try { localStorage.setItem('sc-theme', next); } catch (e) {}
    });
  });

  // Sticky masthead shadow
  var mast = $('.mast');
  if (mast) addEventListener('scroll', function () { mast.classList.toggle('is-stuck', scrollY > 8); }, { passive: true });

  // Mobile menu
  var sheet = $('#sheet');
  $$('[data-menu]').forEach(function (b) {
    b.addEventListener('click', function () {
      var open = !sheet.classList.contains('is-open');
      sheet.classList.toggle('is-open', open);
      $$('[data-menu]').forEach(function (x) { x.setAttribute('aria-expanded', open); });
      document.body.style.overflow = open ? 'hidden' : '';
      if (open) sheet.querySelector('a').focus();
    });
  });

  // Search over every post; the index loads on first open
  var search = $('#search'), input = $('#q'), results = $('#results');
  var posts = null;
  function render(q) {
    if (!posts) {
      results.innerHTML = '<li class="empty">Loading stories…</li>';
      fetch('/search.json').then(function (r) { return r.json(); }).then(function (d) { posts = d; render(input.value); },
        function () { results.innerHTML = '<li class="empty">Search could not load. Check your connection and try again.</li>'; });
      return;
    }
    q = q.trim().toLowerCase();
    var hits = posts.filter(function (p) { return !q || (p.t + ' ' + p.c).toLowerCase().indexOf(q) > -1; }).slice(0, 8);
    results.innerHTML = hits.length ? hits.map(function (p) {
      return '<li><a href="' + p.u + '">' + p.t.replace(/</g, '&lt;') + '<small>' + p.c + ', ' + p.d + '</small></a></li>';
    }).join('') : '<li class="empty">Nothing matches "' + q.replace(/</g, '&lt;') + '". Try a model or company name.</li>';
  }
  function openSearch() { search.classList.add('is-open'); render(''); input.value = ''; input.focus(); document.body.style.overflow = 'hidden'; }
  function closeSearch() { search.classList.remove('is-open'); document.body.style.overflow = ''; }
  if (search) {
    $$('[data-search]').forEach(function (b) { b.addEventListener('click', openSearch); });
    $('.search__close').addEventListener('click', closeSearch);
    input.addEventListener('input', function () { render(input.value); });
    addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { closeSearch(); if (sheet && sheet.classList.contains('is-open')) $('[data-menu]').click(); }
      if (e.key === '/' && !/input|textarea/i.test(document.activeElement.tagName)) { e.preventDefault(); openSearch(); }
    });
    // Old WordPress search links (/?s=term, also Google's sitelinks search box) open this search with the term
    var term = null;
    try { term = new URLSearchParams(location.search).get('s'); } catch (err) {}
    if (term) { openSearch(); input.value = term; render(term); }
  }

  // Filter tabs on the latest list
  $$('[data-filter-group]').forEach(function (group) {
    var list = document.getElementById(group.getAttribute('data-filter-group'));
    group.addEventListener('click', function (e) {
      var tab = e.target.closest('.tab'); if (!tab) return;
      $$('.tab', group).forEach(function (t) { t.setAttribute('aria-pressed', t === tab); });
      var f = tab.getAttribute('data-f'), shown = 0;
      $$('.row', list).forEach(function (r) {
        var on = f === 'all' || r.getAttribute('data-cat') === f;
        r.hidden = !on; if (on) shown++;
      });
      $('.empty', list).hidden = shown > 0;
    });
  });

  // Forms post JSON to the webhook in data-endpoint; success is shown only when the server accepts it.
  // Cloudflare Turnstile (data-sitekey): loads when a form comes near the screen or is touched, runs silently
  // (shows a box only if Cloudflare needs a click), and its one-time token goes with the form as cf_token.
  var TS_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=__scTsReady';
  var tsWait = null;
  function loadTs() {
    if (window.turnstile && window.turnstile.render) return Promise.resolve(window.turnstile);
    if (tsWait) return tsWait;
    tsWait = new Promise(function (ok, fail) {
      window.__scTsReady = function () { ok(window.turnstile); };
      var s = document.createElement('script'); s.src = TS_SRC; s.async = true; s.defer = true;
      s.onerror = function () { tsWait = null; fail(new Error('turnstile-blocked')); };
      document.head.appendChild(s);
      setTimeout(function () { if (!window.turnstile) { tsWait = null; fail(new Error('turnstile-timeout')); } }, 12000);
    });
    return tsWait;
  }
  $$('form[data-endpoint]').forEach(function (f) {
    var key = f.getAttribute('data-sitekey'), st = { token: '', widget: null, started: false };
    function start() {
      if (!key || st.started) return; st.started = true;
      var box = document.createElement('div'); box.className = 'ts-box'; f.appendChild(box);
      loadTs().then(function (ts) {
        st.widget = ts.render(box, {
          sitekey: key, action: f.getAttribute('data-form') || 'form', appearance: 'interaction-only',
          callback: function (t) { st.token = t; },
          'expired-callback': function () { st.token = ''; },
          'error-callback': function () { st.token = ''; }
        });
      }).catch(function () { st.started = false; if (box.parentNode) box.parentNode.removeChild(box); });
    }
    if (key) {
      if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (en) {
          if (en.some(function (x) { return x.isIntersecting; })) { io.disconnect(); start(); }
        }, { rootMargin: '400px' });
        io.observe(f);
      } else start();
      f.addEventListener('focusin', start);
    }
    function token() { // wait up to 10 s for Turnstile to finish
      return new Promise(function (ok) {
        if (!key) return ok('');
        start(); var n = 0;
        (function poll() { if (st.token || n++ > 40) return ok(st.token); setTimeout(poll, 250); })();
      });
    }
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = f.querySelector('[type=submit]'), err = f.parentNode.querySelector('.form-error');
      var data = {}; new FormData(f).forEach(function (v, k) { if (k !== 'cf-turnstile-response') data[k] = v; });
      if (data.website) return; // honeypot filled: a bot
      data.form = f.getAttribute('data-form'); data.page = location.href;
      btn.disabled = true; if (err) err.hidden = true;
      token().then(function (t) {
        data.cf_token = t;
        return fetch(f.getAttribute('data-endpoint'), { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) });
      })
        .then(function (r) { if (!r.ok) throw r; f.parentNode.classList.add('is-done'); })
        .catch(function () { if (err) err.hidden = false; })
        .then(function () {
          btn.disabled = false; st.token = ''; // a token works once; get a fresh one for any retry
          if (st.widget !== null && window.turnstile) { try { window.turnstile.reset(st.widget); } catch (x) { /* ignore */ } }
        });
    });
  });

  // Article: reading progress, TOC highlight, chunk mode, copy link
  var art = $('.prose');
  if (art) {
    var bar = $('.progress');
    var ring = $('.ring'), ringN = $('.ring__n'), ringTotal = ring ? +ring.getAttribute('data-minutes') : 0;
    var tocLinks = $$('.toc a');
    var tocBox = $('.toc details');
    if (tocBox && innerWidth <= 1100) tocBox.open = false;
    var heads = tocLinks.map(function (a) { return document.getElementById(a.getAttribute('href').slice(1)); });
    var tick = false;
    function onScroll() {
      var r = art.getBoundingClientRect();
      var p = Math.min(1, Math.max(0, -r.top / (r.height - innerHeight)));
      if (bar) bar.style.transform = 'scaleX(' + p + ')';
      doc.style.setProperty('--read', p);
      if (ringN) ringN.textContent = Math.max(0, Math.ceil(ringTotal * (1 - p)));
      var current = 0;
      heads.forEach(function (h, i) { if (h && h.getBoundingClientRect().top < 140) current = i; });
      tocLinks.forEach(function (a, i) { a.classList.toggle('is-active', i === current); });
      tick = false;
    }
    addEventListener('scroll', function () { if (!tick) { tick = true; requestAnimationFrame(onScroll); } }, { passive: true });
    onScroll();
    tocLinks.forEach(function (a) { a.addEventListener('click', function () { var d = a.closest('details'); if (d && innerWidth <= 1100) d.open = false; }); });

    var mode = $('.mode'), body = $('[data-view]');
    if (mode) mode.addEventListener('click', function (e) {
      var b = e.target.closest('button');
      if (!b && e.target.closest('[data-flip]')) b = $('[data-m="' + (mode.getAttribute('data-mode') === 'full' ? 'chunks' : 'full') + '"]', mode);
      if (!b) return;
      var m = b.getAttribute('data-m');
      mode.setAttribute('data-mode', m); body.setAttribute('data-view', m);
      $$('button', mode).forEach(function (x) { x.setAttribute('aria-pressed', x === b); });
    });
    if (mode && location.hash === '#chunks') $('[data-m="chunks"]', mode).click();
  }
  // Sideways news rail
  var rail = $('#rail');
  if (rail) {
    var prev = $('[data-rail="prev"]'), next = $('[data-rail="next"]');
    var step = function () { return rail.firstElementChild.getBoundingClientRect().width + 20; };
    var sync = function () {
      prev.disabled = rail.scrollLeft < 4;
      next.disabled = rail.scrollLeft + rail.clientWidth > rail.scrollWidth - 4;
    };
    prev.addEventListener('click', function () { rail.scrollBy({ left: -step() * 2, behavior: 'smooth' }); });
    next.addEventListener('click', function () { rail.scrollBy({ left: step() * 2, behavior: 'smooth' }); });
    rail.addEventListener('scroll', sync, { passive: true }); sync();
  }

  // Category: reveal the rest of the stories
  $$('[data-load-more]').forEach(function (b) {
    b.addEventListener('click', function () {
      var hidden = $$('[data-more]');
      hidden.forEach(function (c) { c.hidden = false; });
      var shown = $('.shown'); if (shown) shown.textContent = +shown.textContent + hidden.length;
      b.textContent = 'Load the next page'; b.removeAttribute('data-load-more');
    }, { once: true });
  });

  // Click-to-play YouTube: nothing loads from YouTube until the reader presses play.
  // Ctrl/Cmd/middle-click keep the link's own behaviour (open the video on YouTube).
  $$('.yt__play[data-yt]').forEach(function (a) {
    a.addEventListener('click', function (ev) {
      if (ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.button) return;
      var id = a.getAttribute('data-yt');
      if (!/^[A-Za-z0-9_-]{11}$/.test(id)) return;
      ev.preventDefault();
      var f = document.createElement('iframe');
      f.src = 'https://www.youtube-nocookie.com/embed/' + id + '?autoplay=1&rel=0&playsinline=1';
      f.title = (a.getAttribute('aria-label') || 'Video').replace(/^Play video: /, '');
      f.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
      f.setAttribute('allowfullscreen', '');
      f.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
      a.parentNode.replaceChild(f, a);
      f.focus();
    });
  });

  var toast = $('.toast');
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var done = function () { toast.classList.add('is-on'); setTimeout(function () { toast.classList.remove('is-on'); }, 1800); };
      if (navigator.clipboard) navigator.clipboard.writeText(location.href).then(done, done); else done();
    });
  });
})();
