// "Instalar" in Chrome for a published app (ADR 0023): the manifest link and an empty service worker,
// both served by the platform under /__pb/. A presentation is not installed.
const TAGS = `<link rel="manifest" href="/__pb/manifest.webmanifest"><meta name="theme-color" content="#ffffff"><script>if ("serviceWorker" in navigator) navigator.serviceWorker.register("/__pb/sw.js", { scope: "/" }).catch(function () {});</script>`;

export function withInstallTags(html, kind) {
  return kind === "app" ? html.replace(/<\/head>/i, (match) => TAGS + match) : html;
}
