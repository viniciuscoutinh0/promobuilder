// PromoBuilder SDK: the signed-in user and the app's data, through the platform gateway (/_api).
// Managed by the platform: do not edit. Declare collections in app.config.json.
//
//   import { pb } from "@/lib/promobuilder";
//   const me = await pb.user.me();
//   const tasks = pb.db.collection<Task>("tasks");
//   const { data } = await tasks.list({ where: { done: false } });
//   await tasks.create({ title: "Comprar", done: false });
//   const produtos = await pb.api.dataset<Produto>("produtos").list({ where: { preco: { gte: 10 } } });
//   const { data } = await pb.api.query<VendaPorLoja>("vendas_por_loja", { loja: 12 });

export type User = { id: number; name: string; email: string };

/** Fields the platform adds to every record. */
export type RecordMeta = { id: string; ownerId: number | null; createdAt: string; updatedAt: string };

export type Stored<T> = T & RecordMeta;

export type Scalar = string | number | boolean | null;

export type ListOptions<T> = {
  /** Field equality; every pair must match. */
  where?: Partial<{ [K in keyof T]: Scalar }>;
  orderBy?: "createdAt" | "updatedAt";
  order?: "asc" | "desc";
  page?: number;
  /** 1 to 100, default 50. */
  perPage?: number;
};

export type Page<T> = { data: Stored<T>[]; page: number; perPage: number; hasMore: boolean };

export type DatasetOperator = "eq" | "ne" | "gt" | "gte" | "lt" | "lte" | "contains" | "startsWith" | "in";

export type DatasetCondition = Scalar | Partial<Record<Exclude<DatasetOperator, "in">, Scalar>> | { in: Scalar[] };

export type DatasetListOptions<T> = {
  /** Column: value (equality) or column: { operator: value }; every condition must match. */
  where?: Partial<Record<keyof T & string, DatasetCondition>>;
  orderBy?: keyof T & string;
  order?: "asc" | "desc";
  page?: number;
  /** 1 to 100, default 50. */
  perPage?: number;
};

export type DatasetPage<T> = { data: T[]; page: number; perPage: number; hasMore: boolean };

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

function collection<T extends Record<string, unknown>>(name: string) {
  const base = `/db/${encodeURIComponent(name)}`;

  return {
    list(options: ListOptions<T> = {}): Promise<Page<T>> {
      const query = new URLSearchParams();
      if (options.where) query.set("where", JSON.stringify(options.where));
      if (options.orderBy) query.set("orderBy", options.orderBy);
      if (options.order) query.set("order", options.order);
      if (options.page) query.set("page", String(options.page));
      if (options.perPage) query.set("perPage", String(options.perPage));
      const suffix = query.size > 0 ? `?${query}` : "";
      return request<Page<T>>("GET", `${base}${suffix}`);
    },
    get(id: string): Promise<Stored<T>> {
      return request<Stored<T>>("GET", `${base}/${encodeURIComponent(id)}`);
    },
    create(data: T): Promise<Stored<T>> {
      return request<Stored<T>>("POST", base, { data });
    },
    /** Merges the given fields into the record. */
    update(id: string, data: Partial<T>): Promise<Stored<T>> {
      return request<Stored<T>>("PATCH", `${base}/${encodeURIComponent(id)}`, { data });
    },
    delete(id: string): Promise<void> {
      return request<void>("DELETE", `${base}/${encodeURIComponent(id)}`);
    },
  };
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

export const pb = {
  user: {
    me: (): Promise<User> => request<User>("GET", "/me"),
  },
  db: { collection },
  api: { dataset, query },
};
