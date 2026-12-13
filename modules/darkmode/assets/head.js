/* Dark Mode for YOOtheme Pro — inlined right after the two theme stylesheets, before first paint.
 * Reads everything from the <link> tags (no server values): #darkmode-base / #darkmode-alt with
 * data-scheme="light|dark". Preference in localStorage['darkmode']: "light" | "dark" (absent = auto).
 * Without JavaScript the links' media queries already follow the OS setting.
 * Lightweight mode (#darkmode-alt data-mode="diff"): the base sheet stays on, only the diff switches.
 * Dark images: <img>/<source> with data-darkmode-src / data-darkmode-srcset get those values while the
 * scheme is dark (light ones kept in data-darkmode-light-*). A MutationObserver swaps them as the parser
 * inserts them, before first paint. Without JavaScript the light image stays.
 * Later switches (toggle, OS change in auto) cross-fade with the View Transitions API where supported
 * and the visitor allows motion; elsewhere they stay instant. The first paint is never animated. */
(function () {
  var d = document, root = d.documentElement, KEY = 'darkmode';
  var base = d.getElementById('darkmode-base'), alt = d.getElementById('darkmode-alt');
  if (!base || !alt) return;
  var altScheme = alt.getAttribute('data-scheme'), diff = alt.getAttribute('data-mode') === 'diff';
  var mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
  var still = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
  var shown; /* scheme being shown, updated at once even while a transition is pending */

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

  function apply(p) {
    var scheme = resolve(p);
    var useAlt = scheme === altScheme;
    base.media = useAlt && !diff ? 'not all' : 'all';
    alt.media = useAlt ? 'all' : 'not all';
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
    new window.MutationObserver(function (records) {
      if (root.getAttribute('data-color-scheme') !== 'dark') return;
      for (var r = 0; r < records.length; r++) {
        var added = records[r].addedNodes;
        for (var n = 0; n < added.length; n++) if (added[n].nodeType === 1) images(added[n], true);
      }
    }).observe(root, { childList: true, subtree: true });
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
      var scheme = (shown = resolve(p));
      /* The event fires once the scheme is applied, so listeners read a consistent DOM. */
      var done = function () {
        apply(p);
        d.dispatchEvent(new CustomEvent('darkmode:change', { detail: { pref: p, scheme: scheme } }));
      };
      if (d.startViewTransition && !(still && still.matches) && root.getAttribute('data-color-scheme') !== scheme) {
        d.startViewTransition(done);
      } else {
        done();
      }
      return scheme;
    }
  });

  shown = apply(pref());

  if (mq) {
    var onChange = function () { if (pref() === 'auto') api.set('auto'); };
    if (mq.addEventListener) mq.addEventListener('change', onChange);
    else if (mq.addListener) mq.addListener(onChange);
  }
})();
