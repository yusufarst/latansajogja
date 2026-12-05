/**
 * Fills the `{placeholders}` of a catalogue text (`actions.ts` confirmation, success and failure texts).
 * An unknown placeholder is left as written so a missing value is visible, never silently blank.
 */
export function fillCopy(text: string, values: Record<string, string | number>): string {
    return text.replace(/\{([^{}]+)\}/g, (match, key: string) => (key in values ? String(values[key]) : match));
}
