// Visual Edits of a deck (ADR 0015): the layouts mark each text with its path in src/deck.ts
// ("slides.3.title"), and this edits that string in the deck's object, without the agent.
// Only literal strings are edited; a field built in code or loaded from data goes to the agent.
import recast from "recast";
import { parse as babelParse } from "@babel/parser";
import { PARSER_OPTIONS } from "./parse.mjs";
import { VisualEditError } from "./edit.mjs";

const b = recast.types.builders;
const MAX_SNIPPET_LINES = 60;
// "slides.3.title", "slides.2.before.bullets.0": property names and array indexes only.
const PATH = /^[A-Za-z][A-Za-z0-9]{0,31}(\.(?:[A-Za-z][A-Za-z0-9]{0,31}|\d{1,4})){0,8}$/;
const WRAPPERS = new Set(["TSAsExpression", "TSSatisfiesExpression", "TSNonNullExpression", "ParenthesizedExpression", "TSTypeAssertion"]);

function parseFile(source) {
  try {
    return recast.parse(source, { parser: { parse: (code) => babelParse(code, { ...PARSER_OPTIONS, tokens: true }) } });
  } catch (error) {
    throw new VisualEditError("unparsable", `src/deck.ts could not be parsed: ${error.message}`);
  }
}

function unwrap(node) {
  while (node && WRAPPERS.has(node.type)) node = node.expression;
  return node;
}

// The deck object: export default defineDeck({...}), export default {...}, or a const exported as default.
function deckObject(ast) {
  const body = ast.program.body;
  const exported = body.find((node) => node.type === "ExportDefaultDeclaration")?.declaration;
  let node = unwrap(exported);
  if (node?.type === "Identifier") {
    const name = node.name;
    for (const statement of body) {
      const declaration = statement.type === "ExportNamedDeclaration" ? statement.declaration : statement;
      const found = declaration?.type === "VariableDeclaration" && declaration.declarations.find((item) => item.id.type === "Identifier" && item.id.name === name);
      if (found) node = unwrap(found.init);
    }
  }
  if (node?.type === "CallExpression" && node.arguments.length === 1) node = unwrap(node.arguments[0]);
  if (node?.type !== "ObjectExpression") {
    throw new VisualEditError("not_found", "src/deck.ts has no default export with the deck's object.");
  }
  return node;
}

function keyName(property) {
  if (property.computed) return null;
  if (property.key.type === "Identifier") return property.key.name;
  if (property.key.type === "StringLiteral") return property.key.value;
  return null;
}

// Walks the path. Returns the leaf's holder and the slide it belongs to; null leaf when a step is
// code (a function, a call, a variable) rather than a literal object or array.
function locate(source, path) {
  if (typeof path !== "string" || !PATH.test(path)) {
    throw new VisualEditError("not_found", "Unknown deck field.");
  }
  const ast = parseFile(source);
  let node = deckObject(ast);
  let slide = null;
  const steps = path.split(".");
  let holder = null;

  for (const [index, step] of steps.entries()) {
    if (node.type === "ObjectExpression") {
      if (/^\d/.test(step)) throw new VisualEditError("not_found", `No field ${path} in the deck.`);
      // The last property with the name wins, as in JavaScript; a spread may hide it: code.
      const property = [...node.properties].reverse().find((item) => item.type === "ObjectProperty" && keyName(item) === step);
      if (!property) {
        if (node.properties.some((item) => item.type === "SpreadElement")) return { ast, slide, holder: null };
        throw new VisualEditError("not_found", `No field ${path} in the deck.`);
      }
      holder = { set: (value) => (property.value = value) };
      node = unwrap(property.value);
    } else if (node.type === "ArrayExpression") {
      if (!/^\d+$/.test(step)) throw new VisualEditError("not_found", `No field ${path} in the deck.`);
      const position = Number(step);
      if (node.elements.slice(0, position + 1).some((item) => item?.type === "SpreadElement")) return { ast, slide, holder: null };
      const element = node.elements[position];
      if (!element) throw new VisualEditError("not_found", `No field ${path} in the deck.`);
      const elements = node.elements;
      holder = { set: (value) => (elements[position] = value) };
      node = unwrap(element);
    } else {
      // A function, call or variable: the value is built in code or loaded from data.
      return { ast, slide, holder: null };
    }
    if (index === 1 && steps[0] === "slides") slide = node;
  }

  return { ast, slide, holder, leaf: node };
}

function literalText(node) {
  if (node?.type === "StringLiteral") return node.value;
  if (node?.type === "TemplateLiteral" && node.expressions.length === 0) return node.quasis[0].value.cooked;
  return null;
}

function snippet(source, node) {
  if (!node?.loc) return "";
  const lines = source.split("\n");
  const first = node.loc.start.line - 1;
  return lines.slice(first, Math.min(node.loc.end.line, first + MAX_SNIPPET_LINES)).join("\n");
}

export function inspectField(source, path) {
  const { slide, holder, leaf } = locate(source, path);
  return {
    tag: "deck",
    text: holder === null ? null : literalText(leaf),
    classEditable: false,
    className: null,
    snippet: snippet(source, slide ?? leaf),
  };
}

export function applyField(source, path, text) {
  if (typeof text !== "string") {
    throw new VisualEditError("unsupported", "Only the text of a deck field can change.");
  }
  const { ast, holder, leaf } = locate(source, path);
  if (holder === null || literalText(leaf) === null) {
    throw new VisualEditError("unsupported", "The field is built in code or loaded from data.");
  }
  holder.set(b.stringLiteral(text));
  return recast.print(ast, { quote: "double" }).code;
}
