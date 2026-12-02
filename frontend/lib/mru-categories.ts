const KEY = "et.mru.categories";

export function getMruCategoryIds(): string[] {
  if (typeof window === "undefined") return [];
  try {
    const raw = localStorage.getItem(KEY);
    if (!raw) return [];
    const parsed = JSON.parse(raw) as unknown;
    return Array.isArray(parsed)
      ? parsed.filter((v): v is string => typeof v === "string")
      : [];
  } catch {
    return [];
  }
}

export function rememberCategory(id: string) {
  if (typeof window === "undefined") return;
  const next = [id, ...getMruCategoryIds().filter((x) => x !== id)].slice(0, 20);
  localStorage.setItem(KEY, JSON.stringify(next));
}

export function sortCategoriesByMru<T extends { id: string; name: string }>(
  categories: T[],
  type: "expense" | "income",
): T[] {
  const mru = getMruCategoryIds();
  const rank = new Map(mru.map((id, i) => [id, i]));
  return [...categories].sort((a, b) => {
    if (type === "expense") {
      if (a.name === "Others" && b.name !== "Others") return 1;
      if (b.name === "Others" && a.name !== "Others") return -1;
    }
    const ra = rank.has(a.id) ? rank.get(a.id)! : 1000;
    const rb = rank.has(b.id) ? rank.get(b.id)! : 1000;
    if (ra !== rb) return ra - rb;
    return a.name.localeCompare(b.name);
  });
}
