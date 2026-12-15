// Injected into published builds only (docs/design.md, "Análises"): tells the gateway which route
// opened, once per change of path. Sends the path alone; the gateway knows the person from the session.
(function () {
  var last = null;
  function send() {
    var path = location.pathname;
    if (path === last) return;
    last = path;
    fetch("/_api/analytics/view", {
      method: "POST",
      credentials: "same-origin",
      keepalive: true,
      headers: { "Content-Type": "application/json", "X-PromoBuilder": "1" },
      body: JSON.stringify({ path: path }),
    }).catch(function () {});
  }
  ["pushState", "replaceState"].forEach(function (name) {
    var original = history[name];
    history[name] = function () {
      var result = original.apply(this, arguments);
      send();
      return result;
    };
  });
  window.addEventListener("popstate", send);
  send();
})();
