/**
 * Trie une liste par ordre alphabétique français (insensible aux accents et à la casse).
 */
export function alphaCompare(a: unknown, b: unknown): number {
  return String(a ?? '').localeCompare(String(b ?? ''), 'fr', {
    sensitivity: 'base',
    numeric: true,
  });
}

export function sortAlpha<T>(
  items: T[] | null | undefined,
  getKey: (item: T) => unknown,
): T[] {
  return [...(items ?? [])].sort((a, b) => alphaCompare(getKey(a), getKey(b)));
}
