/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 *
 * @author    Pensopay <support@pensopay.com>
 * @copyright Since 2026 Pensopay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

// Polls the status endpoint while the return page waits for the callback. Polling in the browser, not sleep() on the server.
(function () {
  'use strict';

  var REQUEST_TIMEOUT_MS = 5000;

  function start() {
    var root = document.getElementById('pensopay-processing');
    if (!root || !window.fetch) {
      return;
    }

    var statusUrl = root.getAttribute('data-status-url');
    var interval = parseInt(root.getAttribute('data-interval'), 10) || 3000;
    var triesLeft = parseInt(root.getAttribute('data-tries'), 10) || 10;

    function showTimeout() {
      root.querySelector('.pensopay-processing-waiting').hidden = true;
      root.querySelector('.pensopay-processing-timeout').hidden = false;
    }

    function fetchStatus() {
      var controller = window.AbortController ? new window.AbortController() : null;
      var timer = controller ? setTimeout(function () { controller.abort(); }, REQUEST_TIMEOUT_MS) : null;

      return fetch(statusUrl, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json' },
        signal: controller ? controller.signal : undefined,
      })
        .then(function (response) { return response.ok ? response.json() : { status: 'pending' }; })
        .catch(function () { return { status: 'pending' }; })
        .then(function (body) {
          clearTimeout(timer);
          return body && body.status;
        });
    }

    function poll() {
      fetchStatus().then(function (status) {
        // The return page decides where to go on the server, so this script never sees order details.
        if (status === 'paid' || status === 'failed') {
          window.location.reload();
          return;
        }

        triesLeft -= 1;
        if (triesLeft <= 0) {
          showTimeout();
          return;
        }
        setTimeout(poll, interval);
      });
    }

    setTimeout(poll, interval);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
