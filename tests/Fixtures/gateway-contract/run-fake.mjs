// Runs every scenario of scenarios.json against the template's in-memory gateway, and records the
// headers the template's real SDK sends; prints both as JSON. Needs a Node.js that strips TypeScript
// types (22.18+).
import { readFileSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const here = path.dirname(fileURLToPath(import.meta.url));
const fake = await import(path.resolve(here, "../../../resources/project-template/src/lib/promobuilder-fake.ts"));
const sdk = await import(path.resolve(here, "../../../resources/project-template/src/lib/promobuilder.ts"));
const { seed, scenarios } = JSON.parse(readFileSync(path.join(here, "scenarios.json"), "utf8"));
const user = { id: 1, name: "Pessoa de Teste", email: "teste@example.com" };

function normalizeRow(row) {
  if (row === null || typeof row !== "object" || Array.isArray(row)) return row;
  const { created_at, updated_at, ...rest } = row;
  if ("owner_id" in rest && rest.owner_id === user.id) rest.owner_id = "me";
  return rest;
}

function normalize(status, body) {
  if (body === null) return null;
  if (status >= 400) return { error: { code: body?.error?.code ?? null } };
  if (Array.isArray(body.data)) return { ...body, data: body.data.map(normalizeRow) };
  return normalizeRow(body);
}

const results = {};

for (const scenario of scenarios) {
  fake.installFakePb({ user, tables: structuredClone(seed.tables), datasets: structuredClone(seed.datasets) });
  const { method, path: route, query = {}, body } = scenario.request;
  const search = new URLSearchParams(
    Object.entries(query).map(([key, value]) => [key, typeof value === "object" ? JSON.stringify(value) : String(value)]),
  );
  const response = await fetch(`/_api${route}${search.size > 0 ? `?${search}` : ""}`, {
    method,
    headers: { "X-PromoBuilder": "1" },
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  const payload = response.status === 204 ? null : await response.json();
  results[scenario.name] = { status: response.status, body: normalize(response.status, payload) };
  fake.restoreFakePb();
}

const originalFetch = globalThis.fetch;
let sdkHeaders = null;
globalThis.fetch = async (input, init) => {
  sdkHeaders = Object.fromEntries(new Headers(init?.headers).entries());
  return new Response(JSON.stringify(user), { status: 200, headers: { "Content-Type": "application/json" } });
};
await sdk.pb.user.me();
globalThis.fetch = originalFetch;

process.stdout.write(JSON.stringify({ answers: results, sdkHeaders }));
