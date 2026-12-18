// Builder SDK: the signed-in user and the app's data, through the platform gateway (/_api).
// Managed by the platform: do not edit. Tables come from db/migrations and are declared in
// app.config.json; queries live in db/queries.
//
//   import { pb } from "@/lib/promobuilder";
//   const me = await pb.user.me();
//   const visitor = await pb.user.current(); // null for an anonymous visitor of a public app
//   if (visitor === null) pb.auth.signIn(); else await pb.auth.signOut();
//   const tasks = pb.db.table<Task>("tasks");
//   const { data } = await tasks.list({ where: { done: 0, due: { lte: "2026-12-31" } }, orderBy: "due" });
//   await tasks.create({ title: "Comprar", done: false });
//   const { data: report } = await pb.db.query<Row>("tarefas_por_status", { since: "2026-01-01" });
//   const produtos = await pb.api.dataset<Produto>("produtos").list({ where: { preco: { gte: 10 } } });
//   const { data } = await pb.api.query<VendaPorLoja>("vendas_por_loja", { loja: 12 });
//   await pb.email.send("pedido-confirmado", { to: "ana@promofarma.com.br", vars: { numero: 12 } });
//   const { data: pedidos } = await pb.sourceApp.query<Total>("total_pedidos"); // a deck made from an app

/** The signed-in person. The profile fields come from Entra and are null when Entra has nothing. */
export type User = {
  id: number;
  name: string;
  email: string;
  department: string | null;
  jobTitle: string | null;
  office: string | null;
  managerEmail: string | null;
  /** Roles of this app the person holds here: "admin" plus those app.config.json declares. Only hides screens; the tables' rules enforce access. */
  roles: string[];
};

/** Who holds a role: an email of the company or a group. The project owner always holds "admin". */
export type RoleHolder = {
  email: string | null;
  groupId: number | null;
  groupName: string | null;
  /** Values the role is limited to for this holder ({ setor: "Compras" }); null for the whole table. */
  scope: Record<string, string> | null;
  owner: boolean;
  canOpen: boolean;
};

export type AppRole = { name: string; description: string; holders: RoleHolder[] };

/** Who to give a role to, or take it from. */
export type RoleTarget = { email: string } | { groupId: number };

export type Group = { id: number; name: string };

/** Columns the platform fills in every table row. */
export type RowMeta = {
  id: number;
  owner_id: number | null;
  created_at: string;
  updated_at: string;
  /** Who changed the row last, in tables that have the column (required where a role manages the table). */
  updated_by?: number | null;
};

export type Row<T> = T & RowMeta;

export type Scalar = string | number | boolean | null;

export type Operator = "eq" | "ne" | "gt" | "gte" | "lt" | "lte" | "contains" | "startsWith" | "in" | "isNull";

export type Condition =
  | Scalar
  | Partial<Record<Exclude<Operator, "in" | "isNull">, Scalar>>
  | { in: Scalar[] }
  | { isNull: boolean };

export type ListOptions<T> = {
  /** Column: value (equality) or column: { operator: value }; every condition must match. */
  where?: Partial<Record<keyof Row<T> & string, Condition>>;
  /** Columns to return; all when omitted. */
  select?: (keyof Row<T> & string)[];
  /** Any column; default "id". */
  orderBy?: keyof Row<T> & string;
  order?: "asc" | "desc";
  page?: number;
  /** Capped by the platform. */
  perPage?: number;
};

/** One page of list(); hasMore tells whether another page exists. */
export type ListPage<R> = { data: R[]; page: number; perPage: number; hasMore: boolean };

export type Page<T> = ListPage<Row<T>>;

/** Values the app writes: booleans are stored as 0/1, arrays and objects as JSON text. */
export type Writable<T> = { [K in keyof T]?: T[K] | boolean | unknown[] | Record<string, unknown> };

export type DatasetOperator = "eq" | "ne" | "gt" | "gte" | "lt" | "lte" | "contains" | "startsWith" | "in";

export type DatasetCondition = Scalar | Partial<Record<Exclude<DatasetOperator, "in">, Scalar>> | { in: Scalar[] };

export type DatasetListOptions<T> = {
  /** Column: value (equality) or column: { operator: value }; every condition must match. */
  where?: Partial<Record<keyof T & string, DatasetCondition>>;
  orderBy?: keyof T & string;
  order?: "asc" | "desc";
  page?: number;
  /** Capped by the platform. */
  perPage?: number;
};

export type DatasetPage<T> = ListPage<T>;

/** Where an email is: the platform queues it and sends it in the background. */
export type EmailStatus = "queued" | "sent" | "failed" | "canceled";

export type SendEmailOptions = {
  /** Company addresses only (the platform refuses other domains); up to 10 with cc and bcc. */
  to: string | string[];
  cc?: string[];
  bcc?: string[];
  replyTo?: string;
  /** Values of the variables the template declares in emails/<template>.json, all of them. */
  vars?: Record<string, string | number>;
  /** Up to 3 files, 5 MB together: pdf, png, jpg, csv, xlsx or docx (checked by their content). */
  attachments?: EmailAttachment[];
};

/** A file the user picked (File) or the app generated (Blob), or its contents already in base64. */
export type EmailAttachment = { filename: string; content: Blob | string };

export type EmailSend = { id: string; status: EmailStatus };

export type EmailSendStatus = EmailSend & { sentAt: string | null };

export class PromoBuilderError extends Error {
  readonly status: number;
  readonly code: string;

  constructor(status: number, code: string, message: string) {
    super(message);
    this.name = "PromoBuilderError";
    this.status = status;
    this.code = code;
  }
}

async function request<R>(method: string, path: string, body?: unknown): Promise<R> {
  const response = await fetch(`/_api${path}`, {
    method,
    credentials: "same-origin",
    headers: {
      Accept: "application/json",
      "X-PromoBuilder": "1",
      ...(body === undefined ? {} : { "Content-Type": "application/json" }),
    },
    body: body === undefined ? undefined : JSON.stringify(body),
  });

  if (response.status === 204) {
    return undefined as R;
  }

  const payload = await response.json().catch(() => null);

  if (!response.ok) {
    const code = payload?.error?.code ?? (response.status === 422 ? "invalid" : "error");
    const message = payload?.error?.message ?? payload?.message ?? `Request failed with status ${response.status}`;
    throw new PromoBuilderError(response.status, code, message);
  }

  return payload as R;
}

/** Reads of a table: the app's own (prefix "/db") or the app a deck was made from ("/source-app"). */
function readTable<T extends Record<string, unknown>>(prefix: string, name: string) {
  const base = `${prefix}/tables/${encodeURIComponent(name)}`;

  return {
    list(options: ListOptions<T> = {}): Promise<Page<T>> {
      const query = new URLSearchParams();
      if (options.where) query.set("where", JSON.stringify(options.where));
      if (options.select) query.set("select", options.select.join(","));
      if (options.orderBy) query.set("orderBy", options.orderBy);
      if (options.order) query.set("order", options.order);
      if (options.page) query.set("page", String(options.page));
      if (options.perPage) query.set("perPage", String(options.perPage));
      const suffix = query.size > 0 ? `?${query}` : "";
      return request<Page<T>>("GET", `${base}${suffix}`);
    },
    get(id: number): Promise<Row<T>> {
      return request<Row<T>>("GET", `${base}/${id}`);
    },
  };
}

/** A table of the app's own database (created in db/migrations, declared in app.config.json). */
function table<T extends Record<string, unknown>>(name: string) {
  const base = `/db/tables/${encodeURIComponent(name)}`;

  return {
    ...readTable<T>("/db", name),
    create(data: Writable<T>): Promise<Row<T>> {
      return request<Row<T>>("POST", base, { data });
    },
    /** Changes only the given columns. */
    update(id: number, data: Writable<T>): Promise<Row<T>> {
      return request<Row<T>>("PATCH", `${base}/${id}`, { data });
    },
    delete(id: number): Promise<void> {
      return request<void>("DELETE", `${base}/${id}`);
    },
  };
}

/** Runs a query of db/queries (one SELECT); :current_user is filled by the platform. */
function appQuery<T extends Record<string, unknown>>(name: string, params: Record<string, Scalar> = {}): Promise<{ data: T[] }> {
  return request<{ data: T[] }>("POST", `/db/queries/${encodeURIComponent(name)}`, { params });
}

/** Read-only table or view of a company system, approved for this project by an admin. */
function dataset<T extends Record<string, unknown>>(name: string) {
  return {
    list(options: DatasetListOptions<T> = {}): Promise<DatasetPage<T>> {
      const query = new URLSearchParams();
      if (options.where) query.set("where", JSON.stringify(options.where));
      if (options.orderBy) query.set("orderBy", options.orderBy);
      if (options.order) query.set("order", options.order);
      if (options.page) query.set("page", String(options.page));
      if (options.perPage) query.set("perPage", String(options.perPage));
      const suffix = query.size > 0 ? `?${query}` : "";
      return request<DatasetPage<T>>("GET", `/datasets/${encodeURIComponent(name)}${suffix}`);
    },
  };
}

/** Runs a report written by an admin and approved for this project. */
function query<T extends Record<string, unknown>>(name: string, params: Record<string, Scalar> = {}): Promise<{ data: T[] }> {
  return request<{ data: T[] }>("POST", `/queries/${encodeURIComponent(name)}`, { params });
}

/**
 * Sends an email from a template of emails/ (the .html and .json pair). The project owner turns the
 * emails on; in the preview every email goes only to whoever is testing.
 */
async function sendEmail(template: string, options: SendEmailOptions): Promise<EmailSend> {
  const attachments = options.attachments
    ? await Promise.all(options.attachments.map(async ({ filename, content }) => ({ filename, content: typeof content === "string" ? content : await base64(content) })))
    : undefined;
  return request<EmailSend>("POST", "/emails", { template, ...options, attachments });
}

async function base64(blob: Blob): Promise<string> {
  const bytes = new Uint8Array(await blob.arrayBuffer());
  let binary = "";
  for (let i = 0; i < bytes.length; i += 0x8000) binary += String.fromCharCode(...bytes.subarray(i, i + 0x8000));
  return btoa(binary);
}

export const pb = {
  user: {
    /** The signed-in person. In a published app open to anyone, throws "sign_in_required" for an anonymous visitor. */
    me: async (): Promise<User> => {
      const user = await request<User | null>("GET", "/me");
      if (user === null) throw new PromoBuilderError(403, "sign_in_required", "Nobody is signed in: use pb.user.current() in a public app.");
      return user;
    },
    /** The signed-in person, or null for an anonymous visitor of a published app open to anyone. */
    current: (): Promise<User | null> => request<User | null>("GET", "/me"),
  },
  auth: {
    /** Sends the visitor of a public app to the company login, then back to the same page. */
    signIn: (): void => {
      const back = `${window.location.pathname}${window.location.search}${window.location.hash}`;
      window.location.assign(`/__pb/login?return=${encodeURIComponent(back)}`);
    },
    /** Ends this browser's session on the app: pb.user.current() is then null on a public app. Show "Sair" when it is not. */
    signOut: async (): Promise<void> => {
      const response = await fetch("/__pb/logout", { method: "POST", credentials: "same-origin", headers: { "X-PromoBuilder": "1" } });
      if (!response.ok) throw new PromoBuilderError(response.status, "sign_out_failed", "Could not sign out.");
    },
  },
  /** The app's roles; only holders of "admin" assign and take them back. */
  roles: {
    list: async (): Promise<AppRole[]> => (await request<{ data: AppRole[] }>("GET", "/roles")).data,
    groups: async (): Promise<Group[]> => (await request<{ data: Group[] }>("GET", "/roles/groups")).data,
    /** scope limits the role to rows whose columns match it, through "scope.<key>" in managedBy. */
    assign: async (target: RoleTarget, role: string, scope?: Record<string, string>): Promise<void> => {
      await request("POST", "/roles/assign", { role, ...target, scope });
    },
    revoke: async (target: RoleTarget, role: string, scope?: Record<string, string>): Promise<void> => {
      await request("POST", "/roles/revoke", { role, ...target, scope });
    },
  },
  db: { table, query: appQuery },
  /**
   * The app a presentation was made from: its published tables and db/queries, read-only, as the
   * person viewing the deck sees them in the app (rows of a per-user table are only theirs).
   */
  sourceApp: {
    table: <T extends Record<string, unknown>>(name: string) => readTable<T>("/source-app", name),
    query: <T extends Record<string, unknown>>(name: string, params: Record<string, Scalar> = {}): Promise<{ data: T[] }> =>
      request<{ data: T[] }>("POST", `/source-app/queries/${encodeURIComponent(name)}`, { params }),
  },
  api: { dataset, query },
  email: {
    send: sendEmail,
    /** Where an email sent by this app is; "failed" and "canceled" are final, like "sent". */
    status: (id: string): Promise<EmailSendStatus> => request<EmailSendStatus>("GET", `/emails/${encodeURIComponent(id)}`),
  },
};
