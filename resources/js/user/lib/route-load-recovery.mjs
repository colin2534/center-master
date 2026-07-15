const recoverableMessages = [
  'failed to fetch dynamically imported module',
  'importing a module script failed',
  'error loading dynamically imported module',
  'unable to preload css',
];

export function isRecoverableRouteLoadError(error) {
  const message = String(error?.message || error || '').trim().toLowerCase();
  return message === 'load failed' || recoverableMessages.some((item) => message.includes(item));
}
