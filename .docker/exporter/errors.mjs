import { contract } from "./contract.mjs";

/**
 * A failure the exporter answers with. The platform reads only `code` (ExporterClient) and writes
 * what the person sees; the detail goes to the log.
 */
export class ExportError extends Error {
  /**
   * @param {"invalid_json" | "too_large" | "invalid_request" | "timeout" | "deck_unavailable" | "unsupported_deck" | "failed"} code
   * @param {number} status
   * @param {string} [detail]
   */
  constructor(code, status, detail) {
    super(detail ? `${code}: ${detail}` : code);
    this.code = code;
    this.status = status;
  }
}

// The codes the platform words for the person; any other one reads as an unexpected failure.
const { errors } = contract.export;

export const timeout = () => new ExportError(errors.timeout, 504);

export const deckUnavailable = (detail) => new ExportError(errors.deckUnavailable, 502, detail);

export const unsupported = (detail) => new ExportError(errors.unsupportedDeck, 422, detail);
