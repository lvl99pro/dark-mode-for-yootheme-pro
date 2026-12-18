/* Yoolab Dark Mode for YOOtheme Pro — inlined right after the two theme stylesheets, before first paint.
 * Reads everything from the <link> tags (no server values): #darkmode-base / #darkmode-alt with
 * data-scheme="light|dark". Preference in localStorage['darkmode']: "light" | "dark" (absent = auto).
 * Without JavaScript the links' media queries already follow the OS setting.
 * Lightweight mode (#darkmode-alt data-mode="diff"): the base sheet stays on, only the diff switches.
 * Dark images: <img>/<source> with data-darkmode-src / data-darkmode-srcset get those values while the
 * scheme is dark (light ones kept in data-darkmode-light-*). A MutationObserver swaps them as the parser
 * inserts them, before first paint. Without JavaScript the light image stays.
 * Later switches (toggle, OS change in auto) cross-fade with the View Transitions API where supported
 * and the visitor allows motion; elsewhere they stay instant. The first paint is never animated.
 * Render blocking: the parser makes a <link> render-blocking only if its media matched the OS when
 * it was parsed. When the saved choice turns on a sheet whose media did not match, that sheet is
 * still loading without holding the first paint, so hold() adds a render-blocking copy until it
 * has loaded (blocking="render"; where that is unsupported, <html> stays hidden, at most 3 s).
 * Other tabs: a choice saved in one tab is shown in the others through the `storage` event. */
(function () {
  var d = document, root = d.documentElement, KEY = 'darkmode';
  var base = d.getElementById('darkmode-base'), alt = d.getElementById('darkmode-alt');
  if (!base || !alt) return;
  var altScheme = alt.getAttribute('data-scheme'), diff = alt.getAttribute('data-mode') === 'diff';
  var mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
  var still = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
  var shown; /* scheme being shown, updated at once even while a transition is pending */
  var last; /* the newest set() callback: an older one still pending does nothing */

  function pref() {
    try {
      var p = window.localStorage.getItem(KEY);
      return p === 'light' || p === 'dark' ? p : 'auto';
    } catch (e) {
      return 'auto'; /* storage blocked (privacy mode): behave as auto */
    }
  }

  function resolve(p) {
    return p === 'auto' ? (mq && mq.matches ? 'dark' : 'light') : p;
  }

  function hold(link) {
    var copy = link.cloneNode(false), blocks = copy.blocking && copy.blocking.supports && copy.blocking.supports('render');
    var timer, release = function () {
      clearTimeout(timer);
      if (copy.parentNode) copy.parentNode.removeChild(copy);
      if (!blocks) root.style.visibility = '';
    };
    copy.removeAttribute('id');
    copy.media = 'all';
    if (blocks) copy.setAttribute('blocking', 'render');
    else {
      root.style.visibility = 'hidden';
      timer = setTimeout(release, 3000);
    }
    copy.onload = copy.onerror = release;
    link.parentNode.insertBefore(copy, link.nextSibling);
  }

  function turn(link, on, first) {
    /* Only the first paint: a sheet already loaded (link.sheet) or already matching needs no hold. */
    if (on && first && !link.sheet && link.media && link.media !== 'all' && window.matchMedia && !window.matchMedia(link.media).matches) hold(link);
    link.media = on ? 'all' : 'not all';
  }

  function apply(p, first) {
    var scheme = resolve(p);
    var useAlt = scheme === altScheme;
    turn(base, !(useAlt && !diff), first);
    turn(alt, useAlt, first);
    root.setAttribute('data-color-scheme', scheme);
    root.setAttribute('data-color-scheme-pref', p);
    root.style.colorScheme = scheme; /* native controls and scrollbars follow the active sheet */
    images(root, scheme === 'dark');
    return scheme;
  }

  var IMG = '[data-darkmode-src],[data-darkmode-srcset]', ATTRS = ['srcset', 'src']; /* srcset first */

  function swap(el, dark) {
    for (var i = 0; i < ATTRS.length; i++) {
      var a = ATTRS[i], value = el.getAttribute('data-darkmode-' + a), keep = 'data-darkmode-light-' + a;
      if (value === null) continue;
      if (dark) {
        if (!el.hasAttribute(keep)) el.setAttribute(keep, el.getAttribute(a) || '');
        el.setAttribute(a, value);
      } else if (el.hasAttribute(keep)) {
        var light = el.getAttribute(keep);
        if (light) el.setAttribute(a, light);
        else el.removeAttribute(a);
        el.removeAttribute(keep);
      }
    }
  }

  function images(node, dark) {
    if (node.matches && node.matches(IMG)) swap(node, dark);
    var list = node.querySelectorAll ? node.querySelectorAll(IMG) : [];
    for (var i = 0; i < list.length; i++) swap(list[i], dark);
  }

  if (window.MutationObserver) {
    var observer = new window.MutationObserver(function (records) {
      if (root.getAttribute('data-color-scheme') !== 'dark') return;
      for (var r = 0; r < records.length; r++) {
        var added = records[r].addedNodes;
        for (var n = 0; n < added.length; n++) if (added[n].nodeType === 1) images(added[n], true);
      }
    });
    observer.observe(root, { childList: true, subtree: true });
    /* A page parsed without any dark image needs no watching afterwards; later switches still
     * swap every image in the document through apply(). */
    if (d.addEventListener) d.addEventListener('DOMContentLoaded', function () {
      if (!d.querySelector || !d.querySelector(IMG)) observer.disconnect();
    });
  }

  function show(p) {
    /* Compare with the scheme being shown, not the DOM: while a transition is pending the DOM
     * still holds the old scheme. Only the newest callback applies, so a quick second click is
     * never undone by a stale fade (the browser still runs a skipped transition's callback). */
    /* The event fires once the scheme is applied, so listeners read a consistent DOM. */
    var scheme = resolve(p), done = last = function () {
      if (last === done) {
        apply(p);
        d.dispatchEvent(new CustomEvent('darkmode:change', { detail: { pref: p, scheme: scheme } }));
      }
    };
    /* First operand: compares with the old value and updates `shown` before any callback runs. */
    if (shown !== (shown = scheme) && d.startViewTransition && !(still && still.matches)) d.startViewTransition(done);
    else done();
    return scheme;
  }

  var api = (window.darkmode = {
    get: pref,
    scheme: function () { return shown; },
    set: function (p) {
      if (p !== 'light' && p !== 'dark') p = 'auto';
      try {
        if (p === 'auto') window.localStorage.removeItem(KEY);
        else window.localStorage.setItem(KEY, p);
      } catch (e) { /* not persisted; still applied for this page */ }
      return show(p);
    }
  });

  shown = apply(pref(), true);

  if (mq) {
    var onChange = function () { if (pref() === 'auto') api.set('auto'); };
    if (mq.addEventListener) mq.addEventListener('change', onChange);
    else if (mq.addListener) mq.addListener(onChange);
  }

  /* A choice made in another tab of the same site (storage events fire only in the other tabs). */
  if (window.addEventListener) window.addEventListener('storage', function (e) {
    if (e.key === KEY || e.key === null) show(pref());
  });
})();
