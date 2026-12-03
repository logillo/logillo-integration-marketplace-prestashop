/**
 * The settings page: "Test connection", "Sync networks" (one check per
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
          var button = document.getElementById('logillo-sync');
          if (button) {
            button.disabled = false;
          }
        }
      })
      .catch(function () {
        text('logillo-sync-status', labels.stopped || '');
      });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var test = document.getElementById('logillo-test');
    if (test) {
      test.addEventListener('click', function () {
        text('logillo-test-result', labels.checking || '');
        var key = document.querySelector('[name="api_key"]');
        var region = document.querySelector('[name="region"]');
        call('testConnection', { api_key: key ? key.value : '', region: region ? region.value : '' })
          .then(function (answer) {
            text('logillo-test-result', answer.message || '');
          })
          .catch(function () {
            text('logillo-test-result', labels.failed || '');
          });
      });
    }
    var sync = document.getElementById('logillo-sync');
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
