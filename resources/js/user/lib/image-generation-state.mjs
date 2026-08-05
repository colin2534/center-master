export function isImageGenerationLocked(shot) {
  return Boolean(shot?.imageLoading) || shot?.imageTaskStatus === 'processing';
}
