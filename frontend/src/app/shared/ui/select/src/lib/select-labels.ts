/**
 * An `itemToString` for `hlm-select`, from the options it lists. Brain's select value shows
 * `itemToString(value)`, never the chosen item's text (the items only exist while the list is
 * open), so a select whose values are ids needs one, or its trigger shows the id. A value that
 * isn't among the options (they are still loading, say) shows nothing.
 *
 * ```html
 * <hlm-select [value]="projectId()" [itemToString]="projectLabel()">
 * ```
 * ```ts
 * projectLabel = computed(() => selectLabels(this.projects(), (p) => p.id, (p) => p.name));
 * ```
 */
export function selectLabels<T>(
  options: readonly T[],
  value: (option: T) => unknown,
  label: (option: T) => string,
): (selected: unknown) => string {
  const labels = new Map(options.map((option) => [value(option), label(option)]));
  return (selected) => labels.get(selected) ?? '';
}
