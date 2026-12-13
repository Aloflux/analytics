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
  // Optional app version, e.g. data-release="1.4.2" or a commit SHA. Ties
  // errors, sessions and page speed to the release that produced them.
  var release = (script.getAttribute('data-release') || '').trim().slice(0, 64) || undefined;
  var pageStart = Date.now();
  var currentPath = null;

  // Removes the query string and fragment from a URL so tokens, emails and
  // other personal data in them are never sent.
  function scrubUrl(url) {
    return String(url || '').split(/[?#]/)[0].slice(0, 300);
  }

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
      release: release,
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

  // Breadcrumbs: the last few things the visitor did (clicks, page
  // changes, network requests, console messages), sent along with an error
  // so you can see what led up to it. Kept in memory only, never sent on
  // their own. URLs lose their query strings; text is truncated.
  var breadcrumbs = [];
  var MAX_BREADCRUMBS = 30;

  function addBreadcrumb(category, message, level, data) {
    breadcrumbs.push({
      t: Date.now(),
      c: category,
      m: String(message).slice(0, 300),
      l: level || 'info',
      d: data,
    });
    if (breadcrumbs.length > MAX_BREADCRUMBS) breadcrumbs.shift();
  }

  function describeElement(el) {
    if (!el || !el.tagName) return 'unknown';
    var text = el.tagName.toLowerCase();
    if (el.id) text += '#' + el.id;
    else if (typeof el.className === 'string' && el.className.trim()) {
      text += '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.');
    }
    // Never record what was typed into form fields, only visible labels.
    var label = el.getAttribute('aria-label') || el.getAttribute('data-analytics-event');
    if (!label && /^(button|a)$/.test(el.tagName.toLowerCase())) label = (el.textContent || '').trim();
    if (label) text += ' "' + label.replace(/\s+/g, ' ').slice(0, 60) + '"';
    return text;
  }

  // Single-page apps: treat client-side route changes as new pageviews.
  function routeChanged() {
    if (location.pathname !== currentPath) {
      addBreadcrumb('navigation', (currentPath || '') + ' → ' + location.pathname);
      reportDuration();
      trackPageview();
    }
  }
  ['pushState', 'replaceState'].forEach(function (method) {
    var original = history[method];
    history[method] = function () {
      var result = original.apply(this, arguments);
      routeChanged();
      return result;
    };
  });
  window.addEventListener('popstate', routeChanged);

  document.addEventListener('click', function (e) {
    var el = e.target && e.target.closest ? e.target.closest('a,button,input,select,textarea,label,[role="button"],[data-analytics-event]') || e.target : e.target;
    addBreadcrumb('click', describeElement(el));
  }, true);

  ['error', 'warn'].forEach(function (level) {
    if (!window.console || typeof console[level] !== 'function') return;
    var original = console[level];
    console[level] = function () {
      try {
        var parts = [];
        for (var i = 0; i < arguments.length && i < 5; i++) {
          var arg = arguments[i];
          parts.push(arg instanceof Error ? arg.name + ': ' + arg.message : typeof arg === 'object' ? safeJson(arg) : String(arg));
        }
        addBreadcrumb('console', parts.join(' '), level === 'warn' ? 'warning' : 'error');
      } catch (e) {}
      return original.apply(this, arguments);
    };
  });

  function safeJson(value) {
    try { return JSON.stringify(value).slice(0, 200); } catch (e) { return String(value); }
  }

  function isOwnRequest(url) {
    return String(url).indexOf(apiBase + '/api/collect') === 0;
  }

  if (window.fetch) {
    var originalFetch = window.fetch;
    window.fetch = function (input, init) {
      var url = typeof input === 'string' ? input : (input && input.url) || String(input);
      var method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
      var started = Date.now();
      var promise = originalFetch.apply(this, arguments);
      if (isOwnRequest(url)) return promise;
      promise.then(function (response) {
        addBreadcrumb('fetch', method + ' ' + scrubUrl(url) + ' → ' + response.status, response.status >= 400 ? 'error' : 'info', { ms: Date.now() - started });
        reportHttpError(method, response.url || url, response.status);
      }, function () {
        addBreadcrumb('fetch', method + ' ' + scrubUrl(url) + ' → failed', 'error', { ms: Date.now() - started });
      });
      return promise;
    };
  }

  if (window.XMLHttpRequest) {
    var xhrOpen = XMLHttpRequest.prototype.open;
    var xhrSend = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function (method, url) {
      this.__lv = { method: String(method || 'GET').toUpperCase(), url: String(url) };
      return xhrOpen.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function () {
      var xhr = this;
      var info = xhr.__lv;
      if (info && !isOwnRequest(info.url)) {
        var started = Date.now();
        xhr.addEventListener('loadend', function () {
          var status = xhr.status || 0;
          addBreadcrumb('xhr', info.method + ' ' + scrubUrl(info.url) + ' → ' + (status || 'failed'), status === 0 || status >= 400 ? 'error' : 'info', { ms: Date.now() - started });
          reportHttpError(info.method, xhr.responseURL || info.url, status);
        });
      }
      return xhrSend.apply(this, arguments);
    };
  }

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

    // The error itself is the last breadcrumb, so the trail can be shown
    // as "n seconds before the error" (and it precedes any later error).
    addBreadcrumb('error', String(info.type || 'Error') + ': ' + message, 'error');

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
      release: release,
      breadcrumbs: breadcrumbs.slice(),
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

  // Server errors: a 5xx answer to a fetch/XHR call on this site (or its
  // subdomains) is reported as an HttpError issue even when the page's
  // code handles it, and so is a page that itself loaded with a 5xx.
  // 4xx answers stay breadcrumbs only (401/404 are often expected).
  // Opt out with data-http-errors="false" on the script tag.
  var httpErrorsEnabled = script.getAttribute('data-http-errors') !== 'false';
  var siteDomain = String(domain).toLowerCase().replace(/^www\./, '');

  function isSiteHost(hostname) {
    hostname = String(hostname).toLowerCase();
    return hostname === location.hostname.toLowerCase()
      || hostname === siteDomain
      || hostname.slice(-(siteDomain.length + 1)) === '.' + siteDomain;
  }

  // "/api/orders/123" and "/api/orders/456" are one issue, not two.
  function normalizePath(pathname) {
    return pathname.split('/').map(function (part) {
      return /^\d+$/.test(part) || /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(part) || /^[0-9a-f]{24,}$/i.test(part)
        ? ':id'
        : part;
    }).join('/');
  }

  function reportHttpError(method, url, status, isPage) {
    if (!httpErrorsEnabled || !(status >= 500)) return;
    var parsed;
    try { parsed = new URL(String(url), location.href); } catch (e) { return; }
    if (!isSiteHost(parsed.hostname)) return;
    var where = (parsed.hostname === location.hostname ? '' : parsed.hostname) + normalizePath(parsed.pathname);
    reportError({
      type: 'HttpError',
      message: (isPage ? 'Page ' : '') + String(method || 'GET').toUpperCase() + ' ' + where + ' returned HTTP ' + status,
      handled: !isPage,
    });
  }

  try {
    var navigation = window.performance && performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
    if (navigation && navigation.responseStatus >= 500) {
      reportHttpError('GET', location.href, navigation.responseStatus, true);
    }
  } catch (e) {}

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

  // Web Vitals: real-user page speed for the page as first loaded.
  // LCP, INP and CLS are Google's Core Web Vitals; FCP and TTFB help
  // explain them. Sent once, when the page is hidden or closed. Opt out
  // with data-vitals="false".
  var vitalsEnabled = script.getAttribute('data-vitals') !== 'false' && typeof PerformanceObserver === 'function';
  var vitals = {};
  var vitalsPath = location.pathname;
  var vitalsSent = false;

  function observe(type, callback, options) {
    try {
      var supported = PerformanceObserver.supportedEntryTypes || [];
      if (supported.indexOf(type) === -1) return null;
      var observer = new PerformanceObserver(function (list) { list.getEntries().forEach(callback); });
      observer.observe(Object.assign({ type: type, buffered: true }, options || {}));
      return observer;
    } catch (e) {
      return null;
    }
  }

  if (vitalsEnabled) {
    var nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
    if (nav && nav.responseStart > 0) vitals.TTFB = Math.max(0, nav.responseStart - (nav.activationStart || 0));

    observe('paint', function (entry) {
      if (entry.name === 'first-contentful-paint') vitals.FCP = Math.max(0, entry.startTime - ((nav && nav.activationStart) || 0));
    });

    // Largest contentful paint stops updating after the first interaction.
    var lcpFinal = false;
    observe('largest-contentful-paint', function (entry) {
      if (!lcpFinal) vitals.LCP = Math.max(0, entry.startTime - ((nav && nav.activationStart) || 0));
    });
    ['keydown', 'pointerdown'].forEach(function (type) {
      addEventListener(type, function () { lcpFinal = true; }, { once: true, capture: true });
    });

    // Cumulative layout shift: the largest burst of shifts (session
    // windows of at most 5s, with gaps under 1s), ignoring shifts right
    // after user input.
    var clsWindow = 0, clsWindowStart = 0, clsLast = 0;
    vitals.CLS = 0;
    observe('layout-shift', function (entry) {
      if (entry.hadRecentInput) return;
      if (clsWindow && entry.startTime - clsLast < 1000 && entry.startTime - clsWindowStart < 5000) {
        clsWindow += entry.value;
      } else {
        clsWindow = entry.value;
        clsWindowStart = entry.startTime;
      }
      clsLast = entry.startTime;
      if (clsWindow > vitals.CLS) vitals.CLS = clsWindow;
    });

    // Interaction to next paint: the slowest interaction, or roughly the
    // 98th percentile on pages with many interactions.
    var interactions = {};
    observe('event', function (entry) {
      if (!entry.interactionId) return;
      interactions[entry.interactionId] = Math.max(interactions[entry.interactionId] || 0, entry.duration);
    }, { durationThreshold: 16 });
    observe('first-input', function (entry) {
      var id = entry.interactionId || 'first';
      interactions[id] = Math.max(interactions[id] || 0, entry.duration);
    });

    function currentInp() {
      var durations = Object.keys(interactions).map(function (k) { return interactions[k]; }).sort(function (a, b) { return b - a; });
      if (!durations.length) return undefined;
      return durations[Math.min(durations.length - 1, Math.floor(durations.length / 50))];
    }

    function sendVitals() {
      if (vitalsSent) return;
      var inp = currentInp();
      if (inp !== undefined) vitals.INP = inp;
      var metrics = {};
      Object.keys(vitals).forEach(function (name) {
        var value = vitals[name];
        if (typeof value === 'number' && isFinite(value)) metrics[name] = name === 'CLS' ? Math.round(value * 10000) / 10000 : Math.round(value);
      });
      // A page closed before anything painted has nothing worth reporting.
      if (metrics.LCP === undefined && metrics.FCP === undefined) return;
      vitalsSent = true;
      sendBeacon('/api/collect/vitals', {
        domain: domain,
        hostname: location.hostname,
        pathname: vitalsPath,
        release: release,
        metrics: metrics,
      });
    }

    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'hidden') sendVitals();
    });
    window.addEventListener('pagehide', sendVitals);
  }

  addBreadcrumb('navigation', 'page load ' + location.pathname);
  trackPageview();
})();
