// The deck contract the platform, the template and this exporter share. It sits at the same place
// relative to this file in the repository and in the image (Dockerfile).
import { readFileSync } from "node:fs";

export const contract = JSON.parse(readFileSync(new URL("../../resources/deck-template/src/deck/contract.json", import.meta.url), "utf8"));
