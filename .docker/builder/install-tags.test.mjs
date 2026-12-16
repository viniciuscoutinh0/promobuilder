// Pure logic, runs anywhere: node --test install-tags.test.mjs
import assert from "node:assert/strict";
import { test } from "node:test";
import { withInstallTags } from "./install-tags.mjs";

const html = "<html><head><title>App</title></head><body></body></html>";

test("a published app links the manifest and registers the service worker in its head", () => {
  const out = withInstallTags(html, "app");

  assert.match(out, /<link rel="manifest" href="\/__pb\/manifest\.webmanifest">/);
  assert.match(out, /<meta name="theme-color" content="#ffffff">/);
  assert.match(out, /navigator\.serviceWorker\.register\("\/__pb\/sw\.js", \{ scope: "\/" \}\)/);
  assert.ok(out.indexOf("manifest") < out.indexOf("</head>"));
});

test("a presentation is not installable", () => {
  assert.equal(withInstallTags(html, "deck"), html);
});
