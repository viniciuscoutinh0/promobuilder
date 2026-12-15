import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import vm from "node:vm";

const TRACKER = await readFile(new URL("./tracker.js", import.meta.url), "utf8");

function page(pathname, answer = () => Promise.resolve()) {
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
    return answer();
  };
  vm.runInNewContext(TRACKER, { window, location, history, fetch, JSON, Promise });

  return { sent, history, location, back: (url) => { location.pathname = url; listeners.popstate(); } };
}

const settle = () => new Promise((resolve) => setImmediate(resolve));

test("sends one call at a time, so a redirect on load never races the first call", async () => {
  const pending = [];
  const app = page("/", () => new Promise((resolve) => pending.push(resolve)));
  await settle();
  app.history.replaceState({}, "", "/painel");
  await settle();

  assert.deepEqual(app.sent.map((call) => call.body.path), ["/"]);

  pending.shift()();
  await settle();

  assert.deepEqual(app.sent.map((call) => call.body.path), ["/", "/painel"]);
});

test("keeps sending after a call fails", async () => {
  let calls = 0;
  const app = page("/", () => (calls++ === 0 ? Promise.reject(new Error("offline")) : Promise.resolve()));
  app.history.pushState({}, "", "/pedidos");
  await settle();

  assert.deepEqual(app.sent.map((call) => call.body.path), ["/", "/pedidos"]);
});

test("counts the first page, each route change and the back button, never the same path twice", async () => {
  const app = page("/");
  app.history.pushState({}, "", "/pedidos");
  app.history.replaceState({}, "", "/pedidos");
  app.history.pushState({}, "", "/pedidos/7");
  app.back("/pedidos");
  await settle();

  assert.deepEqual(app.sent.map((call) => call.body.path), ["/", "/pedidos", "/pedidos/7", "/pedidos"]);
});

test("posts to the gateway of the same host, with the session cookie and the gateway header", async () => {
  const app = page("/");
  await settle();
  const [call] = app.sent;

  assert.equal(call.url, "/_api/analytics/view");
  assert.equal(call.method, "POST");
  assert.equal(call.credentials, "same-origin");
  assert.equal(call.headers["X-PromoBuilder"], "1");
});
