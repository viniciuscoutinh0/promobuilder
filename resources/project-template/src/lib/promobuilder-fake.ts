// In-memory Builder backend for tests. Maintained by the platform: never edit this file.
//
// installFakePb() replaces fetch with a fake of the platform API, so components and hooks use the
// real SDK (src/lib/promobuilder.ts) against data kept in memory:
//
//   const backend = installFakePb({ tables: { products: [{ name: "Dipirona", price_cents: 1000 }] } });
//   render(<Products />);
//   expect(await screen.findByText("Dipirona")).toBeInTheDocument();
//   expect(backend.rows("products")).toHaveLength(1);
//
// It answers like the platform's gateway (the platform checks it against the real one): the same
// page sizes and order, booleans stored as 0/1 and lists or objects as JSON text, id/owner_id/dates filled
// by the platform, the same filter operators and the same error codes. The columns of a table or
// dataset are those of its seeded rows; tables seeded with no rows accept any column. The migrations'
// DEFAULTs are not known here: a column left out of a new row is null.
//
// The test setup restores fetch after each test.
import type { AppRole, DatasetOperator, Group, ListPage, Operator, RoleHolder, RowMeta, Scalar, SendEmailOptions, User } from "./promobuilder";

type Data = Record<string, unknown>;
type StoredRow = Data & RowMeta;
type QueryHandler = Data[] | ((params: Record<string, Scalar>) => Data[]);

export type FakeSeed = {
  /**
   * Signed-in user returned by pb.user.me(); profile fields left out are null, roles default to ["admin"].
   * null: an anonymous visitor of a public app. current() is null and me() throws, new rows have no
   * owner, and roles and emails answer 403 "sign_in_required".
   */
  user?: (Pick<User, "id" | "name" | "email"> & Partial<User>) | null;
  /** Roles the app declares (name => description), as in app.config.json. */
  roles?: Record<string, string>;
  /** Groups pb.roles.groups() lists. */
  groups?: Group[];
  /** Domains roles may go to by email, as PROMOBUILDER_INVITE_DOMAINS (default promofarma.com.br). */
  companyDomains?: string[];
  /** Rules of app.config.json for tables a role manages: only its holders write managerColumns. */
  tableRules?: Record<string, {
    /** As in app.config.json; "shared" when left out. Only deletes follow it here. */
    access?: "shared" | "per-user";
    managedBy?: (string | { role?: string; match?: Record<string, string> })[];
    /** Read-only reach is not modeled: seed the rows the screen shows. */
    viewedBy?: (string | { role?: string; match?: Record<string, string> })[];
    managerColumns?: string[];
  }>;
  /** Rows of the app's own tables; id, owner_id and dates are filled in when missing. */
  tables?: Record<string, Data[]>;
  /** Results of db/queries/<name>.sql, or a function of the parameters. */
  queries?: Record<string, QueryHandler>;
  /** Rows of approved company datasets. */
  datasets?: Record<string, Data[]>;
  /** Results of approved company queries (pb.api.query), or a function of the parameters. */
  companyQueries?: Record<string, QueryHandler>;
  /** Rows of the tables of the app a deck was made from (pb.sourceApp), as the signed-in person sees them. */
  sourceTables?: Record<string, Data[]>;
  /** Results of the queries of the app a deck was made from (pb.sourceApp.query), or a function of the parameters. */
  sourceQueries?: Record<string, QueryHandler>;
};

export type SentEmail = SendEmailOptions & { id: string; template: string };

export type FakeBackend = {
  /** Current rows of a table, after the calls the app made. */
  rows(table: string): StoredRow[];
  /** Requests the app sent, in order, e.g. "POST /db/tables/products". */
  readonly calls: string[];
  /** Emails the app asked to send (pb.email.send), in order. */
  readonly emails: SentEmail[];
  /** The next call to this path fails with the given status and message. */
  failNext(path: string, status: number, message: string): void;
  restore(): void;
};

const DEFAULT_USER: User = {
  id: 1,
  name: "Pessoa de Teste",
  email: "teste@promofarma.com.br",
  department: null,
  jobTitle: null,
  office: null,
  managerEmail: null,
  roles: ["admin"],
};
const SYSTEM_COLUMNS = ["id", "owner_id", "created_at", "updated_at"];

const DEFAULT_PAGE_SIZE = 50;
const MAX_PAGE_SIZE = 100;
const MAX_PAGE = 1000;
const MAX_IN_VALUES = 500;
const TABLE_OPERATORS: readonly Operator[] = ["eq", "ne", "gt", "gte", "lt", "lte", "in", "contains", "startsWith", "isNull"];
const DATASET_OPERATORS: readonly DatasetOperator[] = ["eq", "ne", "gt", "gte", "lt", "lte", "in", "contains", "startsWith"];

type Source = {
  operators: readonly string[];
  /** Known columns; null when any column is accepted. */
  columns: string[] | null;
  /** Default order, also the tie-break. */
  key: string;
  /** App tables keep NULL rows for ne and compare text case-insensitively only for ASCII letters. */
  table: boolean;
};

class Invalid extends Error {}

// As the gateway: a scope is a few column names, each with a short text; undefined when it is not one.
function scopeOf(input: unknown): Record<string, string> | null | undefined {
  if (input === null || input === undefined) return null;
  if (typeof input !== "object") return undefined;
  const entries = Object.entries(input as Record<string, unknown>);
  if (Array.isArray(input)) return entries.length === 0 ? null : undefined;
  if (entries.length === 0) return null;
  if (entries.length > 5) return undefined;
  const valid = entries.every(([key, value]) =>
    /^[a-z][a-z0-9_]{0,62}$/.test(key) && typeof value === "string" && value.trim() !== "" && [...value].length <= 100);
  if (!valid) return undefined;
  const scope = Object.fromEntries(entries.sort(([a], [b]) => (a < b ? -1 : 1)).map(([key, value]) => [key, (value as string).trim()]));
  return JSON.stringify(scope).length > 255 ? undefined : scope;
}

let active: FakeBackend | null = null;

export function installFakePb(seed: FakeSeed = {}): FakeBackend {
  active?.restore();

  // let: pb.auth.signOut() turns the person into an anonymous visitor.
  let user: User | null = seed.user === null ? null : { ...DEFAULT_USER, ...seed.user };
  let userId = user?.id ?? null;
  let userRoles = user?.roles ?? [];
  const tables = new Map<string, StoredRow[]>();
  const columns = new Map<string, string[]>();
  const failures = new Map<string, { status: number; message: string }>();
  const calls: string[] = [];
  const emails: SentEmail[] = [];
  const roles: AppRole[] = Object.entries({ admin: "Atribui os papéis do app.", ...seed.roles }).map(([name, description]) => ({
    name,
    description,
    holders: name === "admin" && user !== null ? [{ email: user.email, groupId: null, groupName: null, scope: null, owner: true, canOpen: true }] : [],
  }));
  const originalFetch = globalThis.fetch;
  const now = () => new Date().toISOString();

  const tableRows = (name: string): StoredRow[] => {
    if (!tables.has(name)) tables.set(name, []);
    return tables.get(name) as StoredRow[];
  };

  const tableSource = (name: string): Source => ({
    operators: TABLE_OPERATORS,
    columns: columns.get(name) ?? null,
    key: "id",
    table: true,
  });

  // Kept like the gateway: in the tables a role manages, which have the column.
  const managed = (name: string): boolean => (seed.tableRules?.[name]?.managedBy ?? []).length > 0;
  const changedBy = (name: string): Data => (managed(name) ? { updated_by: userId } : {});
  const platformColumns = (name: string): string[] => (managed(name) ? [...SYSTEM_COLUMNS, "updated_by"] : SYSTEM_COLUMNS);
  // As the gateway: a held role with no condition manages every row; a condition on the profile
  // ("user.<field>", compared case-insensitively) manages the rows that meet it, never the person's
  // own. Scopes ("scope.<key>") and the rows a manager reads in per-user tables are not modeled here.
  const entries = (name: string) =>
    (seed.tableRules?.[name]?.managedBy ?? []).map((entry) => (typeof entry === "string" ? { role: entry, match: undefined } : entry));
  const managesEveryRow = (name: string): boolean =>
    entries(name).some(({ role, match }) => match === undefined && (role === undefined || userRoles.includes(role)));
  const managesRow = (name: string, row: StoredRow): boolean =>
    managesEveryRow(name) ||
    (row.owner_id !== userId &&
      entries(name).some(({ role, match }) =>
        match !== undefined && (role === undefined || userRoles.includes(role)) &&
        Object.entries(match).every(([column, source]) => {
          const [from, key] = source.split(".");
          const value = from === "user" ? (user as Record<string, unknown> | null)?.[key] : null;
          return typeof value === "string" && String(row[column] ?? "").toLowerCase() === value.toLowerCase();
        })));
  // Filing a row: the manager columns are locked. Changing one: the manager columns of rows the person
  // does not manage, and the matched columns unless they manage every row.
  const lockedColumns = (name: string, row?: StoredRow): string[] => {
    const rules = seed.tableRules?.[name];
    if (!rules || managesEveryRow(name)) return [];
    const managerColumns = row !== undefined && managesRow(name, row) ? [] : (rules.managerColumns ?? []);
    const viewers = (rules.viewedBy ?? []).map((entry) => (typeof entry === "string" ? { match: undefined } : entry));
    const matched = row === undefined ? [] : [...entries(name), ...viewers].flatMap(({ match }) => Object.keys(match ?? {}));
    return [...new Set([...managerColumns, ...matched])];
  };
  class Locked extends Error {}

  const insert = (name: string, data: Data, id: number): StoredRow => {
    const known = Object.fromEntries((columns.get(name) ?? []).map((column) => [column, null]));
    const row: StoredRow = { ...known, owner_id: userId, created_at: now(), updated_at: now(), ...changedBy(name), ...storable(data), id };
    tableRows(name).push(row);
    return row;
  };

  const nextId = (name: string): number => Math.max(0, ...tableRows(name).map((row) => row.id)) + 1;

  for (const [name, rows] of Object.entries(seed.tables ?? {})) {
    if (rows.length > 0) columns.set(name, [...new Set([...SYSTEM_COLUMNS, ...rows.flatMap((row) => Object.keys(row))])]);
    tableRows(name);
    rows.forEach((row) => insert(name, row, typeof row.id === "number" ? row.id : nextId(name)));
  }

  const json = (status: number, body: unknown): Response =>
    new Response(body === undefined ? null : JSON.stringify(body), {
      status,
      headers: { "Content-Type": "application/json" },
    });
  const error = (status: number, code: string, message: string): Response => json(status, { error: { code, message } });

  // Writable data: an object of the table's own columns; the platform's are ignored, as the gateway does.
  // A manager column sent back unchanged (current) is no write, as in the gateway.
  const writable = (name: string, body: Data | null, current?: StoredRow): Data => {
    const data = body?.data;
    if (data === null || typeof data !== "object" || Array.isArray(data)) throw new Invalid("data must be an object of column: value.");
    const own = Object.fromEntries(Object.entries(data as Data).filter(([column]) => !platformColumns(name).includes(column)));
    const known = columns.get(name);
    const unknown = known ? Object.keys(own).filter((column) => !known.includes(column)) : [];
    if (unknown.length > 0) throw new Invalid(`Unknown columns: ${unknown.join(", ")}.`);
    const stored = (value: unknown) => storable({ value } as Data).value;
    const locked = lockedColumns(name, current).filter((column) => column in own && (current === undefined || stored(own[column]) !== (current[column] ?? null)));
    if (locked.length > 0) throw new Locked(`Only the roles that manage "${name}" write ${locked.join(", ")}. Leave them out for everyone else.`);
    for (const column of lockedColumns(name, current)) delete own[column];
    return own;
  };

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

    try {
      if (method === "GET" && path === "/me") return json(200, user);
      if (method === "POST" && path === "/__pb/logout") {
        user = null;
        userId = null;
        userRoles = [];
        return new Response(null, { status: 204 });
      }
      if (user === null && (path.startsWith("/roles") || path.startsWith("/emails") || path.startsWith("/source-app"))) {
        return error(403, "sign_in_required", "Sign in to use this: anonymous visitors of a public app cannot. Offer pb.auth.signIn().");
      }
      if (method === "GET" && path === "/roles") return json(200, { data: roles });
      if (method === "GET" && path === "/roles/groups") return json(200, { data: seed.groups ?? [] });
      if (method === "POST" && (path === "/roles/assign" || path === "/roles/revoke")) {
        if (!userRoles.includes("admin")) return error(403, "forbidden", "Only the admins of the app assign and take back its roles.");
        const email = typeof body?.email === "string" ? body.email.trim().toLowerCase() : null;
        const groupId = typeof body?.groupId === "number" ? body.groupId : null;
        const scope = scopeOf(body?.scope);
        if (scope === undefined) throw new Invalid("scope must map up to 5 column names to texts of up to 100 characters, 255 in all.");
        const same = (holder: RoleHolder) =>
          !holder.owner && holder.email === email && holder.groupId === groupId && JSON.stringify(holder.scope) === JSON.stringify(scope);
        const role = roles.find((candidate) => candidate.name === body?.role);
        if (path === "/roles/revoke") {
          if (role) role.holders = role.holders.filter((holder) => !same(holder));
          return new Response(null, { status: 204 });
        }
        if (!role) throw new Invalid(`The app does not declare the role "${String(body?.role)}".`);
        const domains = seed.companyDomains ?? ["promofarma.com.br"];
        if (email !== null && !domains.includes(email.split("@").pop() ?? "")) throw new Invalid(`Roles go only to emails of ${domains.join(", ")}.`);
        if (groupId !== null && !(seed.groups ?? []).some((group) => group.id === groupId)) throw new Invalid(`There is no group ${groupId}.`);
        if (role.holders.some(same)) return json(200, { role: role.name, email, groupId, scope });
        const groupName = (seed.groups ?? []).find((group) => group.id === groupId)?.name ?? null;
        role.holders.push({ email, groupId, groupName, scope, owner: false, canOpen: true });
        return json(201, { role: role.name, email, groupId, scope });
      }

      // The app a deck was made from: read-only, with the rows the seed says the person sees.
      let match = path.match(/^\/source-app\/tables\/([^/]+)(?:\/(\d+))?$/);
      if (match) {
        const name = decodeURIComponent(match[1]);
        const rows = seed.sourceTables?.[name];
        if (method !== "GET") return error(405, "error", "The app a deck was made from is read-only.");
        if (!rows) return error(404, "table_not_declared", `Table ${name} is not declared by the app.`);
        if (!match[2]) return json(200, list(rows, url, { operators: TABLE_OPERATORS, columns: rows.length > 0 ? Object.keys(rows[0]) : null, key: "id", table: true }));
        const row = rows.find((candidate) => candidate.id === Number(match![2]));
        return row ? json(200, row) : error(404, "not_found", `Registro ${match[2]} não encontrado em ${name}.`);
      }

      match = path.match(/^\/source-app\/queries\/([^/]+)$/);
      if (match && method === "POST") {
        return runQuery(seed.sourceQueries, decodeURIComponent(match[1]), body) ?? error(404, "query_not_found", `Query ${match[1]} não existe no fake.`);
      }

      match = path.match(/^\/db\/tables\/([^/]+)(?:\/(\d+))?$/);
      if (match) {
        const name = decodeURIComponent(match[1]);
        const id = match[2] ? Number(match[2]) : null;
        const rows = tableRows(name);
        const index = id === null ? -1 : rows.findIndex((row) => row.id === id);

        if (method === "GET" && id === null) return json(200, list(rows, url, tableSource(name)));
        if (method === "POST" && id === null) return json(201, insert(name, writable(name, body), nextId(name)));
        if (index === -1) return error(404, "not_found", `Registro ${id} não encontrado em ${name}.`);
        if (method === "GET") return json(200, rows[index]);
        if (method === "PATCH") {
          const changes = writable(name, body, rows[index]);
          if (Object.keys(changes).length > 0) rows[index] = { ...rows[index], ...storable(changes), updated_at: now(), ...changedBy(name) };
          return json(200, rows[index]);
        }
        if (method === "DELETE") {
          // As the gateway: nobody deletes someone else's row in a per-user table, and in a managed
          // shared table only the creator or a manager of every row does.
          const perUser = seed.tableRules?.[name]?.access === "per-user";
          if ((perUser || (managed(name) && !managesEveryRow(name))) && (userId === null || rows[index].owner_id !== userId)) {
            return error(404, "not_found", `Registro ${id} não encontrado em ${name}.`);
          }
          rows.splice(index, 1);
          return new Response(null, { status: 204 });
        }
      }

      match = path.match(/^\/db\/queries\/([^/]+)$/);
      if (match && method === "POST") {
        return runQuery(seed.queries, decodeURIComponent(match[1]), body) ?? error(404, "query_not_found", `Query ${match[1]} não existe no fake.`);
      }

      match = path.match(/^\/datasets\/([^/]+)$/);
      if (match && method === "GET") {
        const rows = seed.datasets?.[decodeURIComponent(match[1])];
        if (!rows) return error(403, "not_granted", `Dataset ${match[1]} não aprovado para este projeto.`);
        const known = rows.length > 0 ? Object.keys(rows[0]) : null;
        return json(200, list(rows, url, { operators: DATASET_OPERATORS, columns: known, key: known?.[0] ?? "id", table: false }));
      }

      if (method === "POST" && path === "/emails") {
        const template = body?.template;
        const to = body?.to;
        if (typeof template !== "string" || template === "") throw new Invalid("template is required.");
        if (to === undefined || (Array.isArray(to) && to.length === 0)) throw new Invalid("to is required.");
        const email = { ...(body as SendEmailOptions), template, id: `email-${emails.length + 1}` };
        emails.push(email);
        return json(202, { id: email.id, status: "queued" });
      }

      match = path.match(/^\/emails\/([^/]+)$/);
      if (match && method === "GET") {
        const email = emails.find((sent) => sent.id === decodeURIComponent(match![1]));
        return email ? json(200, { id: email.id, status: "sent", sentAt: now() }) : error(404, "not_found", `E-mail ${match[1]} não existe.`);
      }

      match = path.match(/^\/queries\/([^/]+)$/);
      if (match && method === "POST") {
        return runQuery(seed.companyQueries, decodeURIComponent(match[1]), body) ?? error(403, "not_granted", `Query ${match[1]} não aprovada para este projeto.`);
      }
    } catch (exception) {
      if (exception instanceof Invalid) return error(422, "invalid", exception.message);
      if (exception instanceof Locked) return error(403, "forbidden", exception.message);
      throw exception;
    }

    return error(404, "not_found", `Sem fake para ${key}.`);
  };

  const runQuery = (handlers: Record<string, QueryHandler> | undefined, name: string, body: Data | null): Response | null => {
    const handler = handlers?.[name];
    if (!handler) return null;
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
    emails,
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

/** Restores fetch if a test installed the fake. */
export function restoreFakePb(): void {
  active?.restore();
}

function storable(data: Data): Data {
  return Object.fromEntries(
    Object.entries(data).map(([column, value]) => [
      column,
      typeof value === "boolean" ? Number(value) : value !== null && typeof value === "object" ? JSON.stringify(value) : value,
    ]),
  );
}

function integer(url: URL, name: string, fallback: number, max: number): number {
  const raw = url.searchParams.get(name);
  if (raw === null) return fallback;
  const value = Number(raw);
  if (!Number.isInteger(value) || value < 1 || value > max) throw new Invalid(`${name} must be an integer from 1 to ${max}.`);
  return value;
}

function list<T extends Data>(rows: T[], url: URL, source: Source): ListPage<Data> {
  const page = integer(url, "page", 1, MAX_PAGE);
  const perPage = integer(url, "perPage", DEFAULT_PAGE_SIZE, MAX_PAGE_SIZE);
  const known = (column: string) => source.columns === null || source.columns.includes(column);

  const order = url.searchParams.get("order") ?? "asc";
  if (order !== "asc" && order !== "desc") throw new Invalid("order must be asc or desc.");
  const orderBy = url.searchParams.get("orderBy") ?? source.key;
  if (!known(orderBy)) throw new Invalid(`orderBy must be one of the columns.`);

  const select = source.table ? (url.searchParams.get("select") ?? "").split(",").map((column) => column.trim()).filter(Boolean) : [];
  const unknownSelect = select.filter((column) => !known(column));
  if (unknownSelect.length > 0) throw new Invalid(`Unknown columns in select: ${unknownSelect.join(", ")}.`);

  const raw = url.searchParams.get("where");
  let where: unknown = {};
  try {
    where = raw === null ? {} : JSON.parse(raw);
  } catch {
    throw new Invalid("where must be valid JSON.");
  }
  const conditions = validWhere(where, source, known);

  const direction = order === "desc" ? -1 : 1;
  const sorted = rows
    .filter((row) => conditions.every(([column, operator, operand]) => matches(row[column] ?? null, operator, operand, source.table)))
    .sort((a, b) => (compare(a[orderBy], b[orderBy]) || compare(a[source.key], b[source.key])) * direction);

  const start = (page - 1) * perPage;
  const data = sorted
    .slice(start, start + perPage)
    .map((row) => (select.length > 0 ? Object.fromEntries(select.map((column) => [column, row[column] ?? null])) : row));

  return { data, page, perPage, hasMore: sorted.length > start + perPage };
}

function validWhere(where: unknown, source: Source, known: (column: string) => boolean): [string, string, unknown][] {
  if (where === null || typeof where !== "object" || Array.isArray(where)) {
    throw new Invalid("where must be a JSON object of column: value or column: {operator: value}.");
  }

  const conditions: [string, string, unknown][] = [];

  for (const [column, condition] of Object.entries(where)) {
    if (!known(column)) throw new Invalid(`Column "${column}" is not a column of this source.`);

    if (condition === null || typeof condition !== "object") {
      conditions.push([column, "eq", condition]);
      continue;
    }

    if (Array.isArray(condition) || Object.keys(condition).length === 0) {
      throw new Invalid(`Filter of "${column}" must be a value or {operator: value}.`);
    }

    for (const [operator, operand] of Object.entries(condition)) {
      if (!source.operators.includes(operator)) throw new Invalid(`Unknown operator "${operator}". Use: ${source.operators.join(", ")}.`);
      if (!accepts(operator, operand)) throw new Invalid(`Invalid value for "${column}" ${operator}.`);
      conditions.push([column, operator, operand]);
    }
  }

  return conditions;
}

function isScalar(value: unknown): boolean {
  return ["string", "number", "boolean"].includes(typeof value);
}

function accepts(operator: string, operand: unknown): boolean {
  switch (operator) {
    case "in":
      return Array.isArray(operand) && operand.length > 0 && operand.length <= MAX_IN_VALUES && operand.every(isScalar);
    case "isNull":
      return typeof operand === "boolean";
    case "eq":
    case "ne":
      return operand === null || isScalar(operand);
    default:
      return isScalar(operand);
  }
}

function matches(value: unknown, operator: string, operand: unknown, table: boolean): boolean {
  // App tables store booleans as 0/1, so a boolean operand compares as one.
  const expected = table && typeof operand === "boolean" ? Number(operand) : operand;
  const lower = (text: unknown) => (table ? String(text).replace(/[A-Z]/g, (c) => c.toLowerCase()) : String(text).toLowerCase());

  switch (operator) {
    case "eq":
      return expected === null ? value === null : value === expected;
    case "ne":
      // App tables keep rows whose column is NULL; datasets (plain SQL "<>") drop them.
      return expected === null ? value !== null : table ? value !== expected : value !== null && value !== expected;
    case "gt":
      return value !== null && compare(value, expected) > 0;
    case "gte":
      return value !== null && compare(value, expected) >= 0;
    case "lt":
      return value !== null && compare(value, expected) < 0;
    case "lte":
      return value !== null && compare(value, expected) <= 0;
    case "contains":
      return value !== null && lower(value).includes(lower(expected));
    case "startsWith":
      return value !== null && lower(value).startsWith(lower(expected));
    case "in":
      return (expected as unknown[]).some((item) => (table && typeof item === "boolean" ? Number(item) : item) === value);
    case "isNull":
      return (value === null) === Boolean(expected);
    default:
      return false;
  }
}

/** SQL order: NULL first, numbers before text, text by code point. */
function compare(a: unknown, b: unknown): number {
  const rank = (value: unknown) => (value === null || value === undefined ? 0 : typeof value === "number" ? 1 : 2);
  if (rank(a) !== rank(b)) return rank(a) - rank(b);
  if (typeof a === "number" && typeof b === "number") return a - b;
  const [x, y] = [String(a ?? ""), String(b ?? "")];
  return x < y ? -1 : x > y ? 1 : 0;
}
