import type { Router } from 'vue-router';

const recoveryKeyPrefix = 'smart:chunk-recovery:';
type RecoveryMarker = 'retry' | 'exhausted';

const memoryRecoveryMarkers = new Map<string, RecoveryMarker>();
let preloadRecoveryListener: ((event: Event) => void) | null = null;
let preloadRecoveryUsers = 0;

interface PreloadErrorEvent extends Event {
  payload?: unknown;
}

function currentRecoveryKey(appIdentity = 'smart'): string {
  if (typeof window === 'undefined') {
    return `${recoveryKeyPrefix}${appIdentity}:server`;
  }

  return `${recoveryKeyPrefix}${appIdentity}:${window.location.pathname}${window.location.search}${window.location.hash}`;
}

function isChunkLoadError(error: unknown): boolean {
  const message = error instanceof Error
    ? error.message
    : typeof error === 'object' && error !== null && 'message' in error
      ? String((error as { message?: unknown }).message || '')
      : String(error || '');

  return /(?:dynamically imported module|importing a module script|loading chunk|chunkloaderror|preload(?:ing|ed)?|module script)/iu.test(message);
}

function readRecoveryMarker(key: string): string | null {
  const memoryMarker = memoryRecoveryMarkers.get(key);
  if (memoryMarker) {
    return memoryMarker;
  }

  try {
    return window.sessionStorage.getItem(key);
  } catch {
    return null;
  }
}

function writeRecoveryMarker(key: string): void {
  memoryRecoveryMarkers.set(key, 'retry');
  try {
    window.sessionStorage.setItem(key, 'retry');
  } catch {
    // 受限浏览器没有 sessionStorage 时使用当前页面内存标记。
  }
}

function exhaustRecoveryMarker(key: string): void {
  memoryRecoveryMarkers.set(key, 'exhausted');
  try {
    window.sessionStorage.setItem(key, 'exhausted');
  } catch {
    // 忽略不可用的 sessionStorage。
  }
}

function clearRecoveryMarker(appIdentity = 'smart'): void {
  const key = currentRecoveryKey(appIdentity);
  memoryRecoveryMarkers.delete(key);
  try {
    window.sessionStorage.removeItem(key);
  } catch {
    // 忽略不可用的 sessionStorage。
  }
}

function reloadAfterChunkError(error: unknown, appIdentity = 'smart'): boolean {
  if (typeof window === 'undefined' || !isChunkLoadError(error)) {
    return false;
  }

  const key = currentRecoveryKey(appIdentity);
  const marker = readRecoveryMarker(key);
  if (marker === 'retry') {
    exhaustRecoveryMarker(key);
    return false;
  }
  if (marker === 'exhausted') {
    return false;
  }

  writeRecoveryMarker(key);
  window.location.reload();
  return true;
}

function installChunkRecovery(router?: Router, appIdentity = 'smart'): () => void {
  if (typeof window === 'undefined') {
    return () => {};
  }

  const onPreloadError = (event: Event) => {
    const payload = (event as PreloadErrorEvent).payload;
    if (isChunkLoadError(payload)) {
      event.preventDefault();
      reloadAfterChunkError(payload, appIdentity);
    }
  };
  if (preloadRecoveryListener === null) {
    preloadRecoveryListener = onPreloadError;
    window.addEventListener('vite:preloadError', preloadRecoveryListener);
  }
  preloadRecoveryUsers += 1;

  const removeRouterError = router?.onError((error) => {
    reloadAfterChunkError(error, appIdentity);
  });
  const removeAfterEach = router?.afterEach((_to, _from, failure) => {
    if (!failure) {
      clearRecoveryMarker(appIdentity);
    }
  });

  let cleaned = false;
  return () => {
    if (cleaned) {
      return;
    }
    cleaned = true;
    preloadRecoveryUsers -= 1;
    if (preloadRecoveryUsers === 0 && preloadRecoveryListener !== null) {
      window.removeEventListener('vite:preloadError', preloadRecoveryListener);
      preloadRecoveryListener = null;
    }
    removeRouterError?.();
    removeAfterEach?.();
  };
}

export {
  clearRecoveryMarker,
  currentRecoveryKey,
  installChunkRecovery,
  isChunkLoadError,
  reloadAfterChunkError,
};
