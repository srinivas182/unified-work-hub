// Sprint 54A: kept out of index.html so the page's security policy allows no inline scripts.
// Ask who's signed in while the app's code downloads (Sprint 26D). The app
// uses this answer once if it's a success, otherwise asks again itself.
(function () {
  var h = location.hostname;
  if (/^(app|hq)\./.test(h)) return;
  try {
    window.__uwhMe = fetch('/api/v1/me', {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
      .then(function (r) {
        return r.ok ? r.json() : null;
      })
      .catch(function () {
        return null;
      });
  } catch (e) {}
})();
