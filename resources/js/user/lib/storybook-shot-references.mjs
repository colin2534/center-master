// Only confirmed images are inputs. Other assets remain text descriptions,
// rather than mandatory image-generation prerequisites.
export function resolveShotReferences(assets) {
  const references = assets.filter((item) => item.url && item.approved);
  return {
    references,
    describedAssets: assets.filter((item) => !references.includes(item)),
  };
}
