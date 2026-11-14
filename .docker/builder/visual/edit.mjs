// Visual Edits without the LLM: reads and changes one JSX element of a source file, found by the
// position its data-src mark carries. recast reprints only what changed, so the rest of the file
// keeps its formatting.
import recast from "recast";
import { elementName, PARSER_OPTIONS, walk } from "./parse.mjs";
import { parse as babelParse } from "@babel/parser";

const b = recast.types.builders;
const MAX_SNIPPET_LINES = 60;
// Characters that would end or open JSX text: such text goes in as {"..."} instead.
const JSX_TEXT_SPECIAL = /[{}<>]/;

export class VisualEditError extends Error {
  constructor(reason, message) {
    super(message);
    this.reason = reason;
  }
}

function parseFile(source) {
  try {
    return recast.parse(source, { parser: { parse: (code) => babelParse(code, { ...PARSER_OPTIONS, tokens: true }) } });
  } catch (error) {
    throw new VisualEditError("unparsable", `The file could not be parsed: ${error.message}`);
  }
}

function findElement(ast, line, column) {
  let found = null;
  walk(ast.program, (node) => {
    if (found === null && node.type === "JSXElement") {
      const start = node.openingElement.loc?.start;
      if (start && start.line === line && start.column === column) {
        found = node;
      }
    }
  });
  if (found === null) {
    throw new VisualEditError("not_found", `No JSX element starts at ${line}:${column}.`);
  }
  return found;
}

function isBlank(child) {
  return child.type === "JSXText" && child.value.trim() === "";
}

// The only meaningful child, when it is static text: "Salvar" or {"Salvar"}.
function textChild(element) {
  const meaningful = element.children.filter((child) => !isBlank(child));
  if (meaningful.length !== 1) {
    return null;
  }
  const [child] = meaningful;
  if (child.type === "JSXText") {
    return { node: child, text: child.value.replace(/\s+/g, " ").trim() };
  }
  if (child.type === "JSXExpressionContainer" && child.expression.type === "StringLiteral") {
    return { node: child, text: child.expression.value };
  }
  return null;
}

function classAttribute(element) {
  const attribute = element.openingElement.attributes.find(
    (item) => item.type === "JSXAttribute" && item.name?.name === "className",
  );
  if (!attribute) {
    return { attribute: null, editable: true, value: "" };
  }
  const value = attribute.value;
  if (value?.type === "StringLiteral") {
    return { attribute, editable: true, value: value.value };
  }
  if (value?.type === "JSXExpressionContainer" && value.expression.type === "StringLiteral") {
    return { attribute, editable: true, value: value.expression.value };
  }
  return { attribute, editable: false, value: null };
}

function snippet(source, element) {
  const lines = source.split("\n");
  const first = element.loc.start.line - 1;
  const last = Math.min(element.loc.end.line, first + MAX_SNIPPET_LINES);
  return lines.slice(first, last).join("\n");
}

export function inspect(source, line, column) {
  const ast = parseFile(source);
  const element = findElement(ast, line, column);
  const text = textChild(element);
  const classes = classAttribute(element);

  return {
    tag: elementName(element.openingElement.name),
    text: text?.text ?? null,
    classEditable: classes.editable,
    className: classes.value,
    snippet: snippet(source, element),
  };
}

export function apply(source, line, column, { text, className } = {}) {
  const ast = parseFile(source);
  const element = findElement(ast, line, column);

  if (typeof text === "string") {
    const child = textChild(element);
    if (child === null) {
      throw new VisualEditError("unsupported", "The element has no static text to edit.");
    }
    const replacement = JSX_TEXT_SPECIAL.test(text) || text.trim() !== text || text === ""
      ? b.jsxExpressionContainer(b.stringLiteral(text))
      : b.jsxText(text);
    element.children[element.children.indexOf(child.node)] = replacement;
  }

  if (typeof className === "string") {
    if (/["\\\n\r]/.test(className)) {
      throw new VisualEditError("unsupported", "Classes cannot contain quotes, backslashes or line breaks.");
    }
    const classes = classAttribute(element);
    if (!classes.editable) {
      throw new VisualEditError("unsupported", "The element builds its classes in code.");
    }
    if (classes.attribute) {
      classes.attribute.value = b.stringLiteral(className);
    } else if (className !== "") {
      element.openingElement.attributes.push(b.jsxAttribute(b.jsxIdentifier("className"), b.stringLiteral(className)));
    }
  }

  return recast.print(ast, { quote: "double" }).code;
}
