import { useCallback, useEffect, useRef, useState } from "react"
import { footerLine, formatDataDate } from "@/deck/format"
import { clamp, hashOf, keyAction, ownsInput, slideFromHash, SYNC_CHANNEL, type KeyAction, type SyncMessage } from "@/deck/navigation"
import { resolveSlides } from "@/deck/resolve"
import type { Deck, ResolvedSlide } from "@/deck/types"

export type LoadedDeck = { status: "loading" } | { status: "ready"; slides: ResolvedSlide[]; dataDate: string; footer: string }

/** The deck's slides with their data loaded, when the data was read and the footer line that says so. */
export function useLoadedDeck(deck: Deck): LoadedDeck {
  const [loaded, setLoaded] = useState<LoadedDeck>({ status: "loading" })

  useEffect(() => {
    let active = true
    resolveSlides(deck.slides, deck.theme).then((slides) => {
      const dataDate = formatDataDate(new Date())
      if (active) setLoaded({ status: "ready", slides, dataDate, footer: footerLine(deck, dataDate) })
    })
    return () => {
      active = false
    }
  }, [deck])

  return loaded
}

/**
 * The current slide, kept in the address (#/3) and shared with the other windows of the deck: the
 * main window and the presenter window always show the same slide. Used once the slides are
 * loaded, so the count (table pages included) is final.
 */
export function useSlidePosition(count: number) {
  const [index, setIndex] = useState(() => slideFromHash(window.location.hash, count))
  const channel = useRef<BroadcastChannel | null>(null)

  const show = useCallback(
    (next: number) => {
      const target = clamp(next, count)
      setIndex(target)
      if (window.location.hash !== hashOf(target)) window.history.replaceState(null, "", hashOf(target))
    },
    [count],
  )

  const goTo = useCallback(
    (next: number) => {
      show(next)
      channel.current?.postMessage({ type: "goto", index: clamp(next, count) } satisfies SyncMessage)
    },
    [count, show],
  )

  useEffect(() => {
    const sync = new BroadcastChannel(SYNC_CHANNEL)
    channel.current = sync
    sync.onmessage = (event: MessageEvent<SyncMessage>) => {
      if (event.data?.type === "goto") show(event.data.index)
    }
    const onHash = () => goTo(slideFromHash(window.location.hash, count))
    window.addEventListener("hashchange", onHash)
    return () => {
      sync.close()
      channel.current = null
      window.removeEventListener("hashchange", onHash)
    }
  }, [count, goTo, show])

  return { index, goTo }
}

/**
 * The deck's keys: the action of each key goes to onAction, unless a modifier is held or the key
 * belongs to the element it was pressed on. onAction returns false for an action it does not take,
 * and the key then keeps its default.
 */
export function useDeckKeys(onAction: (action: NonNullable<KeyAction>, key: string) => boolean) {
  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.altKey || event.ctrlKey || event.metaKey) return
      if (ownsInput(event.target, event.key)) return
      const action = keyAction(event.key)
      if (action !== null && onAction(action, event.key)) event.preventDefault()
    }
    window.addEventListener("keydown", onKey)
    return () => window.removeEventListener("keydown", onKey)
  }, [onAction])
}
