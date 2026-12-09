// Injected into preview builds only. While the PromoBuilder page turns on visual editing, it
// outlines the element under the pointer and, on click, sends that element's data-src mark to
// the page. Listens only to the embedding page, and only when its origin is known.
(function () {
  var ORIGIN = "__PLATFORM_ORIGIN__";
  // Version this preview was built from: marks of other versions point at other code.
  var VERSION = Number("__VERSION__");
  if (window.parent === window || ORIGIN === "*") return;
  var enabled = false;
  var box = null;

  // The nearest element with a source mark: a JSX position (data-src) or a deck field
  // (data-deck-field, the path of a text in src/deck.ts).
  function marked(node) {
    while (node && node.nodeType === 1 && !node.hasAttribute("data-src") && !node.hasAttribute("data-deck-field")) node = node.parentElement;
    return node && node.nodeType === 1 ? node : null;
  }

  function source(node) {
    var field = node.getAttribute("data-deck-field");
    return field !== null ? "src/deck.ts#" + field : String(node.getAttribute("data-src"));
  }

  function outline(node) {
    if (!box) {
      box = document.createElement("div");
      box.setAttribute("data-promobuilder-outline", "");
      box.style.cssText = "position:fixed;pointer-events:none;z-index:2147483647;border:2px solid #e11d48;border-radius:4px;background:rgba(225,29,72,.06);transition:all 60ms";
      document.documentElement.appendChild(box);
    }
    if (!node) {
      box.style.display = "none";
      return;
    }
    var rect = node.getBoundingClientRect();
    box.style.display = "block";
    box.style.top = rect.top - 2 + "px";
    box.style.left = rect.left - 2 + "px";
    box.style.width = rect.width + 4 + "px";
    box.style.height = rect.height + 4 + "px";
  }

  window.addEventListener("message", function (event) {
    if (event.origin !== ORIGIN || event.source !== window.parent) return;
    if (!event.data || event.data.type !== "promobuilder:visual-mode") return;
    enabled = !!event.data.enabled;
    document.documentElement.style.cursor = enabled ? "crosshair" : "";
    if (!enabled) outline(null);
  });

  document.addEventListener("mousemove", function (event) {
    if (enabled) outline(marked(event.target));
  }, true);

  document.addEventListener("click", function (event) {
    if (!enabled) return;
    var node = marked(event.target);
    if (!node) return;
    event.preventDefault();
    event.stopPropagation();
    window.parent.postMessage({
      type: "promobuilder:element-selected",
      src: source(node).slice(0, 300),
      tag: node.tagName.toLowerCase(),
      version: VERSION,
    }, ORIGIN);
  }, true);

  // A reloaded preview asks the page whether visual editing is on.
  window.parent.postMessage({ type: "promobuilder:ready" }, ORIGIN);
})();
