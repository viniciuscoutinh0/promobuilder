import { StrictMode } from "react"
import { createRoot } from "react-dom/client"
import "./index.css"
import App from "./App.tsx"
import deck from "./deck"
import { applyTheme } from "./lib/theme"

// One theme for the whole deck, set before the first paint.
applyTheme(deck.theme ?? "claro")
document.title = deck.title

createRoot(document.getElementById("root")!).render(
  <StrictMode>
    <App />
  </StrictMode>,
)
