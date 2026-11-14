// In-memory PromoBuilder backend for tests. Maintained by the platform: never edit this file.
//
// installFakePb() replaces fetch with a fake of the platform API, so components and hooks use the
// real SDK (src/lib/promobuilder.ts) against data kept in memory:
//
//   const backend = installFakePb({ tables: { products: [{ name: "Dipirona", price_cents: 1000 }] } });
//   render(<Products />);
//   expect(await screen.findByText("Dipirona")).toBeInTheDocument();
//   expect(backend.rows("products")).toHaveLength(1);
//
// The test setup restores fetch after each test.
import type { Scalar, User } from "./promobuilder";

type Data = Record<string, unknown>;
type StoredRow = Data & { id: number; owner_id: number | null; created_at: string; updated_at: string };
type QueryHandler = Data[] | ((params: Record<string, Scalar>) => Data[]);

export type FakeSeed = {
  /** Signed-in user returned by pb.user.me(). */
  user?: User;
  /** Rows of the app's own tables; id, owner_id and dates are filled in when missing. */
  tables?: Record<string, Data[]>;
  /** Results of db/queries/<name>.sql, or a function of the parameters. */
  queries?: Record<string, QueryHandler>;
  /** Rows of approved company datasets. */
  datasets?: Record<string, Data[]>;
  /** Results of approved company queries (pb.api.query), or a function of the parameters. */
  companyQueries?: Record<string, QueryHandler>;
};

export type FakeBackend = {
  /** Current rows of a table, after the calls the app made. */
  rows(table: string): StoredRow[];
  /** Requests the app sent, in order, e.g. "POST /db/tables/products". */
  readonly calls: string[];
  /** The next call to this path fails with the given status and message. */
  failNext(path: string, status: number, message: string): void;
  restore(): void;
};

const DEFAULT_USER: User = { id: 1, name: "Pessoa de Teste", email: "teste@promofarma.com.br" };

let active: FakeBackend | null = null;

export function installFakePb(seed: FakeSeed = {}): FakeBackend {
  active?.restore();

  const user = seed.user ?? DEFAULT_USER;
  const tables = new Map<string, StoredRow[]>();
  const nextId = new Map<string, number>();
  const failures = new Map<string, { status: number; message: string }>();
  const calls: string[] = [];
  const originalFetch = globalThis.fetch;
  const now = () => new Date().toISOString();

  const tableRows = (name: string): StoredRow[] => {
    if (!tables.has(name)) tables.set(name, []);
    return tables.get(name) as StoredRow[];
  };

  const insert = (name: string, data: Data): StoredRow => {
    const id = (data.id as number | undefined) ?? (nextId.get(name) ?? 1);
    nextId.set(name, Math.max(nextId.get(name) ?? 1, id + 1));
    const row: StoredRow = { owner_id: user.id, created_at: now(), updated_at: now(), ...data, id };
    tableRows(name).push(row);
    return row;
  };

  for (const [name, rows] of Object.entries(seed.tables ?? {})) {
    tableRows(name);
    rows.forEach((row) => insert(name, row));
  }

  const json = (status: number, body: unknown): Response =>
    new Response(body === undefined ? null : JSON.stringify(body), {
      status,
      headers: { "Content-Type": "application/json" },
    });
  const error = (status: number, code: string, message: string): Response => json(status, { error: { code, message } });

  const handle = async (method: string, url: URL, body: Data | null): Promise<Response> => {
    const path = url.pathname.replace(/^\/_api/, "");
    const key = `${method} ${path}`;
    calls.push(key);

    const failure = failures.get(path) ?? failures.get(key);
    if (failure) {
      failures.delete(path);
      failures.delete(key);
      return error(failure.status, "error", failure.message);
    }

    if (method === "GET" && path === "/me") return json(200, user);

    let match = path.match(/^\/db\/tables\/([^/]+)(?:\/(\d+))?$/);
    if (match) {
      const name = decodeURIComponent(match[1]);
      const id = match[2] ? Number(match[2]) : null;
      const rows = tableRows(name);
      const index = id === null ? -1 : rows.findIndex((row) => row.id === id);

      if (method === "GET" && id === null) return json(200, paginate(filter(rows, url), url));
      if (method === "POST" && id === null) return json(201, insert(name, (body?.data ?? {}) as Data));
      if (index === -1) return error(404, "not_found", "Registro não encontrado.");
      if (method === "GET") return json(200, rows[index]);
      if (method === "PATCH") {
        rows[index] = { ...rows[index], ...((body?.data ?? {}) as Data), id: rows[index].id, updated_at: now() };
        return json(200, rows[index]);
      }
      if (method === "DELETE") {
        rows.splice(index, 1);
        return json(204, undefined);
      }
    }

    match = path.match(/^\/db\/queries\/([^/]+)$/) ?? null;
    if (match && method === "POST") return runQuery(seed.queries, decodeURIComponent(match[1]), body);

    match = path.match(/^\/datasets\/([^/]+)$/);
    if (match && method === "GET") {
      const rows = seed.datasets?.[decodeURIComponent(match[1])];
      if (!rows) return error(403, "not_approved", `Dataset ${match[1]} não aprovado para este projeto.`);
      return json(200, paginate(filter(rows, url), url));
    }

    match = path.match(/^\/queries\/([^/]+)$/);
    if (match && method === "POST") return runQuery(seed.companyQueries, decodeURIComponent(match[1]), body);

    return error(404, "not_found", `Sem fake para ${key}.`);
  };

  const runQuery = (handlers: Record<string, QueryHandler> | undefined, name: string, body: Data | null): Response => {
    const handler = handlers?.[name];
    if (!handler) return error(404, "not_found", `Query ${name} não existe no fake.`);
    const params = (body?.params ?? {}) as Record<string, Scalar>;
    return json(200, { data: typeof handler === "function" ? handler(params) : handler });
  };

  globalThis.fetch = (async (input: RequestInfo | URL, init?: RequestInit): Promise<Response> => {
    const url = new URL(typeof input === "string" ? input : input instanceof URL ? input.href : input.url, "http://app.test");
    const method = (init?.method ?? "GET").toUpperCase();
    const body = typeof init?.body === "string" ? (JSON.parse(init.body) as Data) : null;
    return handle(method, url, body);
  }) as typeof fetch;

  const backend: FakeBackend = {
    rows: (table) => [...tableRows(table)],
    calls,
    failNext(path, status, message) {
      failures.set(path, { status, message });
    },
    restore() {
      globalThis.fetch = originalFetch;
      if (active === backend) active = null;
    },
  };
  active = backend;
  // Lets the platform's test setup restore fetch after each test.
  (globalThis as { __pbRestoreFake?: () => void }).__pbRestoreFake = restoreFakePb;

  return backend;
}

/** Restores fetch if a test installed the fake (called by the platform's test setup). */
export function restoreFakePb(): void {
  active?.restore();
}

function filter<T extends Data>(rows: T[], url: URL): T[] {
  const where = url.searchParams.get("where");
  const conditions = where ? (JSON.parse(where) as Record<string, unknown>) : {};
  let result = rows.filter((row) => Object.entries(conditions).every(([column, condition]) => matches(row[column], condition)));

  const orderBy = url.searchParams.get("orderBy");
  if (orderBy) {
    const direction = url.searchParams.get("order") === "desc" ? -1 : 1;
    result = [...result].sort((a, b) => compare(a[orderBy], b[orderBy]) * direction);
  }

  return result;
}

function paginate<T>(rows: T[], url: URL): { data: T[]; page: number; perPage: number; hasMore: boolean } {
  const page = Number(url.searchParams.get("page") ?? 1);
  const perPage = Number(url.searchParams.get("perPage") ?? 25);
  const start = (page - 1) * perPage;
  return { data: rows.slice(start, start + perPage), page, perPage, hasMore: rows.length > start + perPage };
}

function matches(value: unknown, condition: unknown): boolean {
  if (condition === null || typeof condition !== "object") return value === condition;

  return Object.entries(condition as Record<string, unknown>).every(([operator, expected]) => {
    switch (operator) {
      case "eq":
        return value === expected;
      case "ne":
        return value !== expected;
      case "gt":
        return compare(value, expected) > 0;
      case "gte":
        return compare(value, expected) >= 0;
      case "lt":
        return compare(value, expected) < 0;
      case "lte":
        return compare(value, expected) <= 0;
      case "contains":
        return String(value ?? "").toLowerCase().includes(String(expected).toLowerCase());
      case "startsWith":
        return String(value ?? "").toLowerCase().startsWith(String(expected).toLowerCase());
      case "in":
        return Array.isArray(expected) && expected.includes(value);
      case "isNull":
        return (value === null || value === undefined) === Boolean(expected);
      default:
        return false;
    }
  });
}

function compare(a: unknown, b: unknown): number {
  if (typeof a === "number" && typeof b === "number") return a - b;
  return String(a ?? "").localeCompare(String(b ?? ""), "pt-BR");
}
