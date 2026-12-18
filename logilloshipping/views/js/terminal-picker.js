/**
 * The parcel terminal picker under a Logillo parcel terminal carrier: one
 * box to search and pick. Typing narrows the list under it (grouped by
 * city); arrow keys and Enter or a click pick one, and the box then shows the
 * pick. The pick is sent to the shop, which checks that Logillo delivers
 * there; what it answers shows under the box. The WAI-ARIA combobox pattern
 * with a listbox. Plain script: it works in any theme's checkout.
 */
(function () {
  'use strict';
  var settings = window.logilloShipping || {};
  var labels = settings.labels || {};
  var SHOWN = 100;

  function describe(point) {
    return [point.name, point.street, point.city].filter(Boolean).join(', ');
  }

  function post(params) {
    var body = new URLSearchParams(params);
    body.append('token', settings.token);
    return fetch(settings.url, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) {
      return r.json();
    });
  }

  function mix(share) {
    return 'color-mix(in srgb, currentColor ' + share + '%, transparent)';
  }

  function setup(box) {
    if (box.dataset.ready) {
      return;
    }
    box.dataset.ready = '1';
    // PrestaShop saves the delivery step again on any change inside it. The
    // search and the phone need no such save (the pick has its own, the phone
    // goes with Continue), and that save racing Continue can lose the step.
    box.addEventListener('change', function (event) {
      event.stopPropagation();
    });
    var carrier = box.dataset.carrier;
    var id = 'logillo-terminal-' + carrier;
    var problem = box.querySelector('.logillo-terminal-problem');
    var state = { points: null, query: '', open: false, active: -1, chosen: box.dataset.point || '', chosenText: box.dataset.pointText || '' };

    var wrap = document.createElement('div');
    wrap.style.position = 'relative';
    var input = document.createElement('input');
    input.type = 'text';
    input.className = 'form-control logillo-terminal-input';
    input.id = id + '-input';
    input.setAttribute('role', 'combobox');
    input.setAttribute('autocomplete', 'off');
    input.setAttribute('aria-label', labels.choose || '');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', id + '-list');
    input.setAttribute('aria-expanded', 'false');
    input.style.paddingRight = '36px';
    var arrow = document.createElement('span');
    arrow.setAttribute('aria-hidden', 'true');
    arrow.textContent = '▼';
    arrow.style.cssText = 'position:absolute;right:12px;top:50%;transform:translateY(-50%);pointer-events:none;font-size:.7em;opacity:.6';
    wrap.appendChild(input);
    wrap.appendChild(arrow);
    var list = document.createElement('div');
    list.id = id + '-list';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', labels.choose || '');
    list.style.cssText = 'max-height:280px;overflow-y:auto;margin-top:4px;border:1px solid ' + mix(30) + ';border-radius:4px;display:none';
    var note = document.createElement('p');
    note.style.cssText = 'margin:4px 0 0;font-size:.85em;opacity:.7;display:none';
    box.insertBefore(note, problem);
    box.insertBefore(list, note);
    box.insertBefore(wrap, list);

    // Terminals in a town the search names come first: "Tallinn" lists
    // Tallinn's before those on a Tallinna street elsewhere.
    function matches() {
      var words = state.query.toLowerCase().split(/\s+/).filter(Boolean);
      var found = (state.points || []).filter(function (point) {
        var text = describe(point).toLowerCase();
        return words.every(function (word) {
          return text.indexOf(word) !== -1;
        });
      });
      var inTown = found.filter(function (point) {
        var city = String(point.city || '').toLowerCase();
        return words.some(function (word) {
          return city.indexOf(word) === 0;
        });
      });
      return inTown.concat(
        found.filter(function (point) {
          return inTown.indexOf(point) === -1;
        })
      );
    }

    function render() {
      input.value = state.open ? state.query : state.chosenText;
      input.placeholder = state.points === null ? labels.load || '' : state.open && state.chosenText ? state.chosenText : labels.filter || '';
      input.setAttribute('aria-expanded', state.open ? 'true' : 'false');
      arrow.style.transform = 'translateY(-50%)' + (state.open ? ' rotate(180deg)' : '');
      list.innerHTML = '';
      note.style.display = 'none';
      if (!state.open || state.points === null) {
        list.style.display = 'none';
        input.removeAttribute('aria-activedescendant');
        return;
      }
      var found = matches();
      var shown = found.slice(0, SHOWN);
      if (!shown.length) {
        list.style.display = 'none';
        note.textContent = labels.none || '';
        note.style.display = 'block';
        return;
      }
      list.style.display = 'block';
      var city = null;
      var group = null;
      shown.forEach(function (point, index) {
        if (point.city !== city) {
          city = point.city;
          group = document.createElement('div');
          group.setAttribute('role', 'group');
          group.setAttribute('aria-label', city || '');
          var heading = document.createElement('div');
          heading.setAttribute('role', 'presentation');
          heading.textContent = city || '';
          heading.style.cssText = 'padding:8px 12px 4px;font-size:.8em;font-weight:600;opacity:.7';
          group.appendChild(heading);
          list.appendChild(group);
        }
        var option = document.createElement('div');
        option.id = id + '-' + index;
        option.setAttribute('role', 'option');
        option.setAttribute('aria-selected', point.id === state.chosen ? 'true' : 'false');
        option.textContent = describe(point);
        option.style.cssText = 'padding:8px 12px;cursor:pointer;' + (point.id === state.chosen ? 'font-weight:600;' : '') + (index === state.active ? 'background:' + mix(12) : '');
        option.addEventListener('mousedown', function (event) {
          event.preventDefault();
          pick(point);
        });
        option.addEventListener('mouseenter', function () {
          highlight(index);
        });
        group.appendChild(option);
      });
      if (shown[state.active]) {
        input.setAttribute('aria-activedescendant', id + '-' + state.active);
        var active = document.getElementById(id + '-' + state.active);
        if (active && active.scrollIntoView) {
          active.scrollIntoView({ block: 'nearest' });
        }
      } else {
        input.removeAttribute('aria-activedescendant');
      }
      if (found.length > shown.length) {
        note.textContent = String(labels.more || '').replace('%count%', found.length - shown.length);
        note.style.display = 'block';
      }
    }

    // Hovering moves only the highlight: rebuilding the list under the
    // pointer would make the press land on the list, not on the option.
    function highlight(index) {
      var old = document.getElementById(id + '-' + state.active);
      if (old) {
        old.style.background = '';
      }
      state.active = index;
      var option = document.getElementById(id + '-' + index);
      if (option) {
        option.style.background = mix(12);
        input.setAttribute('aria-activedescendant', option.id);
      }
    }

    function pick(point) {
      state.open = false;
      state.query = '';
      state.active = -1;
      if (point.id === state.chosen) {
        render();
        return;
      }
      state.chosen = point.id;
      state.chosenText = describe(point);
      render();
      problem.style.display = 'block';
      problem.className = 'logillo-terminal-problem alert alert-info';
      problem.textContent = labels.checking || '';
      post({ action: 'pick', id_carrier: carrier, point: point.id })
        .then(function (answer) {
          problem.className = 'logillo-terminal-problem alert alert-danger';
          problem.textContent = answer && answer.problem ? answer.problem : '';
          problem.style.display = answer && answer.problem ? 'block' : 'none';
        })
        .catch(function () {
          problem.style.display = 'none';
        });
    }

    function show() {
      if (!state.open) {
        state.open = true;
        state.active = -1;
        render();
      }
    }

    function close() {
      state.open = false;
      state.query = '';
      state.active = -1;
      render();
    }

    // A press anywhere in the list (a town heading, the scrollbar) keeps the
    // box focused, so the list stays open.
    list.addEventListener('mousedown', function (event) {
      event.preventDefault();
    });
    input.addEventListener('focus', show);
    input.addEventListener('click', show);
    input.addEventListener('blur', close);
    input.addEventListener('input', function () {
      state.query = input.value;
      state.open = true;
      state.active = -1;
      render();
    });
    input.addEventListener('keydown', function (event) {
      var shown = matches().slice(0, SHOWN);
      if (event.key === 'ArrowDown') {
        event.preventDefault();
        state.open = true;
        state.active = Math.min(state.active + 1, shown.length - 1);
        render();
      } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        state.active = Math.max(state.active - 1, 0);
        render();
      } else if (event.key === 'Enter' && state.open) {
        event.preventDefault();
        if (shown[state.active]) {
          pick(shown[state.active]);
        } else if (shown.length === 1) {
          pick(shown[0]);
        }
      } else if (event.key === 'Escape' && state.open) {
        event.preventDefault();
        close();
      }
    });

    render();
    post({ action: 'terminals', id_carrier: carrier })
      .then(function (answer) {
        state.points = answer && answer.points ? answer.points : [];
        render();
      })
      .catch(function () {
        state.points = [];
        render();
      });
  }

  function scan() {
    Array.prototype.forEach.call(document.querySelectorAll('.logillo-terminal'), setup);
  }

  // Themes re-render the delivery step; new pickers are set up as they appear.
  new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true });
  document.addEventListener('DOMContentLoaded', scan);
  scan();
})();
