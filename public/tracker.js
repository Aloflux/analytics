(function () {
  'use strict';

  function trackerScript() {
    if (document.currentScript) {
      return document.currentScript;
    }

    var scripts = document.getElementsByTagName('script');
    for (var i = 0; i < scripts.length; i++) {
      var src = scripts[i].src || '';
      if (src.indexOf('tracker.js') !== -1) {
        return scripts[i];
      }
    }

    return null;
  }

  var script = trackerScript();
  if (!script || !script.src) {
    return;
  }

  var apiBase = script.src.replace(/\/tracker\.js.*$/, '');
  var domain = script.getAttribute('data-site') || location.hostname;
  var pageStart = Date.now();
  var currentPath = null;

  function utmParam(name) {
    return new URLSearchParams(location.search).get(name) || undefined;
  }

  function send(path, body) {
    fetch(apiBase + path, {
      method: 'POST',
      keepalive: true,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    }).catch(function () {});
  }

  function sendBeacon(path, body) {
    var blob = new Blob([JSON.stringify(body)], { type: 'application/json' });
    if (!navigator.sendBeacon || !navigator.sendBeacon(apiBase + path, blob)) {
      send(path, body);
    }
  }

  function trackPageview() {
    currentPath = location.pathname;
    pageStart = Date.now();

    send('/api/collect', {
      domain: domain,
      hostname: location.hostname,
      pathname: currentPath,
      referrer: document.referrer || undefined,
      utm_source: utmParam('utm_source'),
      utm_medium: utmParam('utm_medium'),
      utm_campaign: utmParam('utm_campaign'),
    });
  }

  function reportDuration() {
    if (!currentPath) return;
    var duration = Math.round((Date.now() - pageStart) / 1000);
    if (duration < 1) return;

    sendBeacon('/api/collect/duration', {
      domain: domain,
      hostname: location.hostname,
      pathname: currentPath,
      duration: duration,
    });
  }

  // Single-page apps: treat client-side route changes as new pageviews.
  ['pushState', 'replaceState'].forEach(function (method) {
    var original = history[method];
    history[method] = function () {
      var result = original.apply(this, arguments);
      if (location.pathname !== currentPath) {
        reportDuration();
        trackPageview();
      }
      return result;
    };
  });
  window.addEventListener('popstate', function () {
    if (location.pathname !== currentPath) {
      reportDuration();
      trackPageview();
    }
  });

  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') reportDuration();
  });
  window.addEventListener('pagehide', reportDuration);

  // Custom events: analytics.track('Signup', { plan: 'pro' }).
  // Calls made before this script loaded are queued on window.analytics.q
  // by the optional stub: window.analytics = window.analytics || { q: [],
  // track: function () { this.q.push(arguments); } };
  function track(name, props) {
    if (typeof name !== 'string' || !name.trim()) return;

    var clean;
    if (props && typeof props === 'object') {
      clean = {};
      Object.keys(props).slice(0, 10).forEach(function (key) {
        var value = props[key];
        if (value === null || ['string', 'number', 'boolean'].indexOf(typeof value) !== -1) {
          clean[key] = value;
        }
      });
    }

    sendBeacon('/api/collect/event', {
      domain: domain,
      hostname: location.hostname,
      pathname: location.pathname,
      name: name.trim().slice(0, 120),
      props: clean,
    });
  }

  // Error tracking: uncaught errors and unhandled promise rejections are
  // reported automatically. Opt out with data-errors="false" on the script
  // tag. Report caught errors yourself with analytics.captureError(err).
  // At most 10 distinct errors are sent per page load.
  var errorsEnabled = script.getAttribute('data-errors') !== 'false';
  var errorsSent = 0;
  var errorsSeen = {};

  function reportError(info) {
    if (!errorsEnabled || errorsSent >= 10) return;

    var message = String(info.message || 'Unknown error').slice(0, 1000);
    var key = info.type + '|' + message + '|' + (info.source || '') + ':' + (info.line || '');
    if (errorsSeen[key]) return;
    errorsSeen[key] = true;
    errorsSent++;

    sendBeacon('/api/collect/error', {
      domain: domain,
      hostname: location.hostname,
      pathname: location.pathname,
      type: String(info.type || 'Error').slice(0, 120),
      message: message,
      source: info.source || undefined,
      line: typeof info.line === 'number' ? info.line : undefined,
      column: typeof info.column === 'number' ? info.column : undefined,
      stack: info.stack ? String(info.stack).slice(0, 8000) : undefined,
      handled: !!info.handled,
    });
  }

  function errorInfo(err, handled) {
    if (err instanceof Error || (err && typeof err === 'object' && 'message' in err)) {
      return { type: err.name || 'Error', message: err.message, stack: err.stack, handled: handled };
    }
    var text;
    try { text = typeof err === 'string' ? err : JSON.stringify(err); } catch (e) { text = String(err); }
    return { type: 'Error', message: text, handled: handled };
  }

  window.addEventListener('error', function (e) {
    var info = e.error ? errorInfo(e.error, false) : { type: 'Error', message: e.message, handled: false };
    info.source = e.filename;
    info.line = e.lineno;
    info.column = e.colno;
    reportError(info);
  });

  window.addEventListener('unhandledrejection', function (e) {
    var info = errorInfo(e.reason, false);
    if (!(e.reason instanceof Error)) info.type = 'UnhandledRejection';
    reportError(info);
  });

  function captureError(err) {
    reportError(errorInfo(err, true));
  }

  var queued = (window.analytics && window.analytics.q) || [];
  window.analytics = { track: track, captureError: captureError };
  queued.forEach(function (args) { track.apply(null, args); });

  // No-code events: <button data-analytics-event="Signup"
  //   data-analytics-prop-plan="pro">. Uses capture so it still fires
  // when the click handler navigates away (the beacon survives unload).
  document.addEventListener('click', function (e) {
    var el = e.target && e.target.closest ? e.target.closest('[data-analytics-event]') : null;
    if (!el) return;

    var props = {};
    for (var i = 0; i < el.attributes.length; i++) {
      var attr = el.attributes[i];
      if (attr.name.indexOf('data-analytics-prop-') === 0) {
        props[attr.name.slice('data-analytics-prop-'.length)] = attr.value;
      }
    }

    track(el.getAttribute('data-analytics-event'), props);
  }, true);

  trackPageview();
})();
