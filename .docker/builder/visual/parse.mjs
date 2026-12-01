// Shared parser setup for Visual Edits: generated apps are TypeScript + JSX modules.
import { parse as babelParse } from "@babel/parser";

export const PARSER_OPTIONS = {
  sourceType: "module",
  plugins: ["jsx", "typescript"],
  errorRecovery: false,
};

export function parse(source, options = {}) {
  return babelParse(source, { ...PARSER_OPTIONS, ...options });
}

// Depth-first walk over a Babel AST, calling visit(node) for every node.
export function walk(node, visit) {
  if (!node || typeof node.type !== "string") {
    return;
  }
  visit(node);
  for (const key of Object.keys(node)) {
    if (key === "loc" || key === "start" || key === "end" || key === "extra" || key === "comments" || key === "tokens") {
      continue;
    }
    const value = node[key];
    if (Array.isArray(value)) {
      for (const child of value) {
        walk(child, visit);
      }
    } else if (value && typeof value === "object") {
      walk(value, visit);
    }
  }
}

export function elementName(name) {
  switch (name?.type) {
    case "JSXIdentifier":
      return name.name;
    case "JSXMemberExpression":
      return `${elementName(name.object)}.${elementName(name.property)}`;
    case "JSXNamespacedName":
      return `${name.namespace.name}:${name.name.name}`;
    default:
      return "";
  }
}
