import { beforeEach, describe, expect, it, vi } from 'vitest';

import {
  clearRecoveryMarker,
  currentRecoveryKey,
  installChunkRecovery,
  isChunkLoadError,
  reloadAfterChunkError,
} from '../chunk-recovery';

describe('chunk recovery', () => {
  const storage = new Map<string, string>();

  beforeEach(() => {
    storage.clear();
    vi.restoreAllMocks();
    vi.stubGlobal('window', {
      location: {
        origin: 'http://localhost:9502',
        pathname: '/',
        search: '',
        hash: '#/system/dashboard',
        reload: vi.fn(),
      },
      sessionStorage: {
        getItem: (key: string) => storage.get(key) ?? null,
        setItem: (key: string, value: string) => storage.set(key, value),
        removeItem: (key: string) => storage.delete(key),
      },
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
    });
    clearRecoveryMarker('test');
  });

  it('recognizes dynamic module loading failures', () => {
    expect(isChunkLoadError(new Error('Failed to fetch dynamically imported module'))).toBe(true);
    expect(isChunkLoadError({ message: 'Importing a module script failed' })).toBe(true);
    expect(isChunkLoadError(new Error('Failed to fetch /api/user'))).toBe(false);
    expect(isChunkLoadError(new Error('request failed'))).toBe(false);
  });

  it('reloads once and exhausts the marker after a repeated failure', () => {
    const error = new Error('Failed to fetch dynamically imported module');
    const key = currentRecoveryKey('test');

    expect(reloadAfterChunkError(error, 'test')).toBe(true);
    expect(window.location.reload).toHaveBeenCalledTimes(1);
    expect(storage.get(key)).toBe('retry');

    expect(reloadAfterChunkError(error, 'test')).toBe(false);
    expect(window.location.reload).toHaveBeenCalledTimes(1);
    expect(storage.get(key)).toBe('exhausted');

    expect(reloadAfterChunkError(error, 'test')).toBe(false);
    expect(window.location.reload).toHaveBeenCalledTimes(1);
  });

  it('clears the marker after a successful navigation', () => {
    clearRecoveryMarker('test');
    reloadAfterChunkError(new Error('Failed to fetch dynamically imported module'), 'test');
    expect(storage.size).toBe(1);

    clearRecoveryMarker('test');
    expect(storage.size).toBe(0);
  });

  it('uses an in-memory marker when sessionStorage is unavailable', () => {
    vi.stubGlobal('window', {
      location: {
        pathname: '/',
        search: '',
        hash: '#/system/dashboard',
        reload: vi.fn(),
      },
      sessionStorage: {
        getItem: () => {
          throw new Error('storage unavailable');
        },
        setItem: () => {
          throw new Error('storage unavailable');
        },
        removeItem: () => {
          throw new Error('storage unavailable');
        },
      },
    });
    clearRecoveryMarker('test');
    const error = new Error('Failed to fetch dynamically imported module');

    expect(reloadAfterChunkError(error, 'test')).toBe(true);
    expect(reloadAfterChunkError(error, 'test')).toBe(false);
    expect(window.location.reload).toHaveBeenCalledTimes(1);
  });

  it('wires router errors and clears the marker after successful navigation', () => {
    let onErrorHandler: ((error: unknown) => void) | undefined;
    let afterEachHandler: ((_to: unknown, _from: unknown, failure?: unknown) => void) | undefined;
    const router = {
      onError: vi.fn((handler: (error: unknown) => void) => {
        onErrorHandler = handler;
        return vi.fn();
      }),
      afterEach: vi.fn((handler: (_to: unknown, _from: unknown, failure?: unknown) => void) => {
        afterEachHandler = handler;
        return vi.fn();
      }),
    };
    const cleanup = installChunkRecovery(router as any, 'test');
    const key = currentRecoveryKey('test');
    const error = new Error('Failed to fetch dynamically imported module');

    onErrorHandler?.(error);
    expect(window.location.reload).toHaveBeenCalledTimes(1);
    expect(storage.get(key)).toBe('retry');

    afterEachHandler?.({}, {});
    expect(storage.has(key)).toBe(false);

    cleanup();
    expect(window.removeEventListener).toHaveBeenCalledTimes(1);
  });
});
