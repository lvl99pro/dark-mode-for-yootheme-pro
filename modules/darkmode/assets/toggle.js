/* Dark Mode for YOOtheme Pro — toggle element runtime (deferred).
 * Drives every [data-darkmode-toggle] through window.darkmode (set by the inline head script).
 * Without head.js (nothing captured, or the customizer) the toggles stay hidden on the site. */
(function () {
  'use strict';
  var api = window.darkmode;
  var ORDER = ['light', 'dark', 'auto'];
  var toggles = document.querySelectorAll('[data-darkmode-toggle]');
  if (!api || !toggles.length) return;

  function syncCycle(button, pref) {
    var label = (button.getAttribute('data-label-group') || '') + ': ' + (button.getAttribute('data-label-' + pref) || pref);
    button.setAttribute('aria-label', label);
    button.setAttribute('title', label);
  }

  function syncGroup(options, pref) {
    options.forEach(function (option) {
      var on = option.getAttribute('data-darkmode-pref') === pref;
      option.setAttribute('aria-checked', on ? 'true' : 'false');
      option.setAttribute('tabindex', on ? '0' : '-1');
      option.classList.toggle('uk-active', on);
    });
  }

  function sync() {
    var pref = api.get();
    toggles.forEach(function (toggle) {
      var cycle = toggle.querySelector('[data-darkmode-cycle]');
      if (cycle) syncCycle(cycle, pref);
      else syncGroup(toggle.querySelectorAll('[data-darkmode-pref]'), pref);
    });
  }

  toggles.forEach(function (toggle) {
    var cycle = toggle.querySelector('[data-darkmode-cycle]');
    if (cycle) {
      cycle.addEventListener('click', function () {
        api.set(ORDER[(ORDER.indexOf(api.get()) + 1) % ORDER.length]);
      });
    } else {
      var options = Array.prototype.slice.call(toggle.querySelectorAll('[data-darkmode-pref]'));
      options.forEach(function (option, i) {
        option.addEventListener('click', function () { api.set(option.getAttribute('data-darkmode-pref')); });
        // Radio-group keyboard pattern: arrows move and select, wrapping around.
        option.addEventListener('keydown', function (e) {
          var step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key];
          if (!step) return;
          e.preventDefault();
          var next = options[(i + step + options.length) % options.length];
          api.set(next.getAttribute('data-darkmode-pref'));
          next.focus();
        });
      });
    }
    toggle.hidden = false;
  });

  document.addEventListener('darkmode:change', sync);
  sync();
})();
