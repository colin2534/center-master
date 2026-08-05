export function splitStoryScriptText(text) {
  const normalized = String(text ?? '')
    .replace(/\r?\n/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();

  if (!normalized) return [];

  return Array.from(
    normalized.matchAll(/[^.!?。！？]+[.!?。！？]+(?:["”’」』】)]+)?|[^.!?。！？]+$/gu),
  )
    .map((match) => match[0].trim())
    .filter(Boolean);
}
