import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import vm from "node:vm";

const TRACKER = await readFile(new URL("./tracker.js", import.meta.url), "utf8");

function page(pathname) {
  const sent = [];
  const listeners = {};
  const location = { pathname };
  const history = {
    pushState(_state, _title, url) { location.pathname = url; },
    replaceState(_state, _title, url) { location.pathname = url; },
  };
  const window = { addEventListener: (type, listener) => { listeners[type] = listener; } };
  const fetch = (url, options) => {
    sent.push({ url, ...options, body: JSON.parse(options.body) });
    return Promise.resolve();
  };
  vm.runInNewContext(TRACKER, { window, location, history, fetch, JSON });

  return { sent, history, location, back: (url) => { location.pathname = url; listeners.popstate(); } };
}

test("counts the first page, each route change and the back button, never the same path twice", () => {
  const app = page("/");
  app.history.pushState({}, "", "/pedidos");
  app.history.replaceState({}, "", "/pedidos");
  app.history.pushState({}, "", "/pedidos/7");
  app.back("/pedidos");

  assert.deepEqual(app.sent.map((call) => call.body.path), ["/", "/pedidos", "/pedidos/7", "/pedidos"]);
});

test("posts to the gateway of the same host, with the session cookie and the gateway header", () => {
  const [call] = page("/").sent;

  assert.equal(call.url, "/_api/analytics/view");
  assert.equal(call.method, "POST");
  assert.equal(call.credentials, "same-origin");
  assert.equal(call.headers["X-PromoBuilder"], "1");
});
