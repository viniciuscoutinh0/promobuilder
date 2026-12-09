// Where the presenter is: the slide number lives in the address (#/3), so a link or a reload opens
// that slide, and the presenter window follows the main one through a BroadcastChannel.

/** The 0-based slide of an address hash like "#/3"; the first slide when it has none. */
export function slideFromHash(hash: string, count: number): number {
  const match = /^#\/(\d+)/.exec(hash)
  const number = match ? Number(match[1]) : 1
  return clamp(number - 1, count)
}

export function hashOf(index: number): string {
  return `#/${index + 1}`
}

export function clamp(index: number, count: number): number {
  return Math.min(Math.max(index, 0), Math.max(count - 1, 0))
}

export type KeyAction = "next" | "previous" | "first" | "last" | "overview" | "fullscreen" | "presenter" | null

/** What a key does in the presenter. */
export function keyAction(key: string): KeyAction {
  switch (key) {
    case "ArrowRight":
    case "ArrowDown":
    case "PageDown":
    case " ":
    case "Enter":
      return "next"
    case "ArrowLeft":
    case "ArrowUp":
    case "PageUp":
    case "Backspace":
      return "previous"
    case "Home":
      return "first"
    case "End":
      return "last"
    case "o":
    case "O":
    case "Escape":
      return "overview"
    case "f":
    case "F":
      return "fullscreen"
    case "p":
    case "P":
      return "presenter"
    default:
      return null
  }
}

/** Messages between the main window and the presenter window of the same deck. */
export type SyncMessage = { type: "goto"; index: number }

export const SYNC_CHANNEL = "promobuilder-deck"

/** Opens (or brings back) the presenter window: timer, next slide and notes, in step with this one. */
/** The presenter window is the deck's own page with this in its address. */
export const PRESENTER_QUERY = "apresentador"

export function openPresenterWindow(index: number) {
  const url = `${window.location.pathname}?${PRESENTER_QUERY}${hashOf(index)}`
  window.open(url, "promobuilder-apresentador", "popup,width=1200,height=760")
}

// Controls that keep keys and clicks for themselves. Text fields keep every key. Links and whatever
// a "custom" slide or the overview grid marks with data-own-keys keep their clicks, Enter and
// Space; the arrows still move the deck. The deck's own buttons keep nothing: a Space after a click
// on "Tela cheia" still moves to the next slide.
const FIELDS = 'input, textarea, select, [contenteditable="true"]'
const CONTROLS = `${FIELDS}, a[href], [data-own-keys]`

/** True when a key (or, without a key, a click) belongs to the element it happened on, not to the deck. */
export function ownsInput(target: EventTarget | null, key?: string): boolean {
  if (!(target instanceof Element)) return false
  if (target.closest(FIELDS)) return true
  const activates = key === undefined || key === "Enter" || key === " "
  return activates && target.closest(CONTROLS) !== null
}
