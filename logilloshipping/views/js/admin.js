/**
 * The settings page: the fields not saved marked with why, the checklist's
 * links to its fields, "Test connection", "Sync networks" (one check per
 * request until done; it goes on by itself when the page opens on a running
 * sync) and "Update now".
 */
(function () {
  'use strict';
  var settings = window.logilloAdmin || {};
  var labels = settings.labels || {};

  function call(action, params) {
    var body = new URLSearchParams(params || {});
    body.append('action', action);
    return fetch(settings.url, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) {
      return r.json();
    });
  }

  function text(id, value) {
    var el = document.getElementById(id);
    if (el) {
      el.textContent = value;
    }
  }

  function showSync(payload) {
    text('logillo-sync-status', payload.status || '');
    var table = document.getElementById('logillo-sync-rows');
    if (!table) {
      return;
    }
    var body = table.querySelector('tbody');
    body.innerHTML = '';
    (payload.rows || []).forEach(function (row) {
      var tr = document.createElement('tr');
      [row.option, row.result].forEach(function (value) {
        var td = document.createElement('td');
        td.textContent = value;
        tr.appendChild(td);
      });
      body.appendChild(tr);
    });
    table.style.display = payload.rows && payload.rows.length ? '' : 'none';
  }

  function step() {
    call('syncStep')
      .then(function (payload) {
        showSync(payload);
        if (payload.running) {
          step();
        } else {
          // The checklist and carriers changed: show them as they are now.
          window.location.reload();
        }
      })
      .catch(function () {
        text('logillo-sync-status', labels.stopped || '');
      });
  }

  /** The settings page's own field: its input and the form group it sits in. */
  function field(name) {
    var input = document.querySelector('[name="' + name + '"]');
    return input ? { input: input, group: input.closest('.form-group') } : null;
  }

  /** Marks each field whose value was not saved, with why, and goes to the first. */
  function showErrors(errors) {
    var first = null;
    Object.keys(errors || {}).forEach(function (name) {
      var found = field(name);
      if (!found) {
        return;
      }
      if (found.group) {
        found.group.classList.add('has-error');
      }
      var help = document.createElement('p');
      help.className = 'help-block logillo-error';
      help.textContent = errors[name];
      found.input.parentNode.appendChild(help);
      first = first || found.input;
    });
    if (first) {
      first.scrollIntoView({ block: 'center' });
      first.focus();
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    showErrors(settings.errors);
    Array.prototype.forEach.call(document.querySelectorAll('[data-logillo-field]'), function (link) {
      link.addEventListener('click', function (event) {
        event.preventDefault();
        var found = field(link.getAttribute('data-logillo-field'));
        if (found) {
          found.input.scrollIntoView({ block: 'center' });
          found.input.focus();
        }
      });
    });
    // A key or region typed in is not the shop's until saved: the test says
    // so, and Sync networks, which uses the saved key, waits for the save.
    var key = document.querySelector('[name="api_key"]');
    var region = document.querySelector('[name="region"]');
    var savedKey = key ? key.value : '';
    var savedRegion = region ? region.value : '';
    var sync = document.getElementById('logillo-sync');
    var held = false;
    function unsaved() {
      return (key ? key.value : '') !== savedKey || (region ? region.value : '') !== savedRegion;
    }
    function markUnsaved() {
      if (!sync) {
        return;
      }
      // Only a button held here is let go here.
      if (unsaved() && !sync.disabled) {
        sync.disabled = held = true;
      } else if (!unsaved() && held) {
        sync.disabled = held = false;
      }
      var hint = document.getElementById('logillo-sync-unsaved');
      if (!hint) {
        hint = document.createElement('span');
        hint.id = 'logillo-sync-unsaved';
        hint.className = 'text-danger';
        hint.style.marginLeft = '8px';
        sync.parentNode.insertBefore(hint, sync.nextSibling);
      }
      hint.textContent = unsaved() ? labels.saveFirst || '' : '';
    }
    [key, region].forEach(function (input) {
      if (input) {
        input.addEventListener('input', markUnsaved);
        input.addEventListener('change', markUnsaved);
      }
    });
    var test = document.getElementById('logillo-test');
    if (test) {
      test.addEventListener('click', function () {
        text('logillo-test-result', labels.checking || '');
        call('testConnection', { api_key: key ? key.value : '', region: region ? region.value : '' })
          .then(function (answer) {
            text('logillo-test-result', (answer.message || '') + (answer.ok && unsaved() ? ' ' + (labels.saveToUse || '') : ''));
          })
          .catch(function () {
            text('logillo-test-result', labels.failed || '');
          });
      });
    }
    if (sync) {
      sync.addEventListener('click', function () {
        sync.disabled = true;
        call('syncStart').then(function (payload) {
          showSync(payload);
          step();
        });
      });
      if (settings.syncRunning) {
        sync.disabled = true;
        step();
      }
    }
    var update = document.getElementById('logillo-update');
    if (update) {
      update.addEventListener('click', function () {
        update.disabled = true;
        text('logillo-update-result', labels.checking || '');
        call('updateNow').then(function (answer) {
          text('logillo-update-result', answer.message || '');
          if (answer.installed) {
            window.location.reload();
          }
        });
      });
    }
  });
})();
