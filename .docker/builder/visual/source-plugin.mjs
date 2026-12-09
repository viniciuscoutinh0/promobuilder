// Vite plugin for preview builds only: marks every JSX element of the project's own code with
// data-src="file:line:column" (line 1-based, column 0-based, as Babel reports them), so a click in
// the preview maps back to the source. shadcn/ui primitives are skipped: the mark of the place
// that uses them reaches the DOM through their props.
import path from "node:path";
import MagicString from "magic-string";
import { elementName, parse, walk } from "./parse.mjs";

export const ATTRIBUTE = "data-src";
// src/deck/ holds the deck's platform layouts: their texts carry data-deck-field marks instead.
const SKIPPED_DIRS = ["src/components/ui/", "src/deck/"];

export function markSource(code, relativePath) {
  const ast = parse(code);
  const output = new MagicString(code);
  let changed = false;

  walk(ast.program, (node) => {
    if (node.type !== "JSXOpeningElement") {
      return;
    }
    const name = elementName(node.name);
    if (name === "" || name === "Fragment" || name.endsWith(".Fragment")) {
      return;
    }
    const alreadyMarked = node.attributes.some((attribute) => attribute.type === "JSXAttribute" && attribute.name?.name === ATTRIBUTE);
    if (alreadyMarked) {
      return;
    }
    const { line, column } = node.loc.start;
    // After the name and any type arguments (<Select<string> ...>).
    const insertAt = (node.typeArguments ?? node.typeParameters ?? node.name).end;
    output.appendLeft(insertAt, ` ${ATTRIBUTE}="${relativePath}:${line}:${column}"`);
    changed = true;
  });

  return changed ? { code: output.toString(), map: output.generateMap({ hires: true, source: relativePath }) } : null;
}

export function visualSourcePlugin(root) {
  const sourceRoot = path.join(root, "src") + path.sep;

  return {
    name: "promobuilder-visual-source",
    enforce: "pre",
    transform(code, id) {
      const file = id.split("?")[0];
      if (!file.startsWith(sourceRoot) || !/\.[jt]sx$/.test(file) || file.includes(`${path.sep}node_modules${path.sep}`)) {
        return null;
      }
      const relativePath = path.relative(root, file).split(path.sep).join("/");
      if (SKIPPED_DIRS.some((dir) => relativePath.startsWith(dir))) {
        return null;
      }
      return markSource(code, relativePath);
    },
  };
}
