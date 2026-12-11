/* Dark Mode for YOOtheme Pro — inlined right after the two theme stylesheets, before first paint.
 * Reads everything from the <link> tags (no server values): #darkmode-base / #darkmode-alt with
 * data-scheme="light|dark". Preference in localStorage['darkmode']: "light" | "dark" (absent = auto).
 * Without JavaScript the links' media queries already follow the OS setting.
 * Lightweight mode (#darkmode-alt data-mode="diff"): the base sheet stays on, only the diff switches. */
(function () {
  var d = document, root = d.documentElement, KEY = 'darkmode';
  var base = d.getElementById('darkmode-base'), alt = d.getElementById('darkmode-alt');
  if (!base || !alt) return;
  var altScheme = alt.getAttribute('data-scheme'), diff = alt.getAttribute('data-mode') === 'diff';
  var mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

  function pref() {
    try {
      var p = window.localStorage.getItem(KEY);
      return p === 'light' || p === 'dark' ? p : 'auto';
    } catch (e) {
      return 'auto'; /* storage blocked (privacy mode): behave as auto */
    }
  }

  function apply(p) {
    var scheme = p === 'auto' ? (mq && mq.matches ? 'dark' : 'light') : p;
    var useAlt = scheme === altScheme;
    base.media = useAlt && !diff ? 'not all' : 'all';
    alt.media = useAlt ? 'all' : 'not all';
    root.setAttribute('data-color-scheme', scheme);
    root.setAttribute('data-color-scheme-pref', p);
    root.style.colorScheme = scheme; /* native controls and scrollbars follow the active sheet */
    return scheme;
  }

  var api = (window.darkmode = {
    get: pref,
    scheme: function () { return root.getAttribute('data-color-scheme'); },
    set: function (p) {
      if (p !== 'light' && p !== 'dark') p = 'auto';
      try {
        if (p === 'auto') window.localStorage.removeItem(KEY);
        else window.localStorage.setItem(KEY, p);
      } catch (e) { /* not persisted; still applied for this page */ }
      var scheme = apply(p);
      d.dispatchEvent(new CustomEvent('darkmode:change', { detail: { pref: p, scheme: scheme } }));
      return scheme;
    }
  });

  apply(pref());

  if (mq) {
    var onChange = function () { if (pref() === 'auto') api.set('auto'); };
    if (mq.addEventListener) mq.addEventListener('change', onChange);
    else if (mq.addListener) mq.addListener(onChange);
  }
})();
