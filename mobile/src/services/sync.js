import NetInfo from '@react-native-community/netinfo';
import React, { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { APP_CONSTANTS } from '../constants/config';
import { generateClientUuid } from '../utils/formatting';
import { api } from './api';
import { useAuth } from './auth';
import { storage } from './storage';

const SyncContext = createContext(null);

/**
 * Offline Queue & Automatic Synchronization Manager
 *
 * Guarantees:
 * - Never silently discards unsynchronized local records.
 * - Never marks an item synchronized until the PHP server returns HTTP 200/201.
 * - Uses unique `client_uuid` per item to prevent duplicate server records on retries.
 * - Blocks offline queueing for read-only Demo sessions.
 */
export function SyncProvider({ children }) {
  const { isAuthenticated, isDemo } = useAuth();
  const [isOnline, setIsOnline] = useState(true);
  const [pendingItems, setPendingItems] = useState([]);
  const [isSyncing, setIsSyncing] = useState(false);
  const [lastSyncAt, setLastSyncAt] = useState(null);
  const syncingRef = useRef(false);

  const loadQueue = useCallback(async () => {
    const items = await storage.getPendingQueue();
    setPendingItems(items);
    return items;
  }, []);

  useEffect(() => {
    loadQueue();
  }, [loadQueue]);

  const syncNow = useCallback(async () => {
    if (!isAuthenticated || isDemo || syncingRef.current) {
      return { synced: 0, failed: 0 };
    }

    const currentQueue = await storage.getPendingQueue();
    if (!currentQueue.length) {
      return { synced: 0, failed: 0 };
    }

    syncingRef.current = true;
    setIsSyncing(true);

    let syncedCount = 0;
    let failedCount = 0;
    const remaining = [];

    for (const item of currentQueue) {
      let endpoint = null;
      if (item.entityType === 'milk_record') endpoint = '/milk';
      else if (item.entityType === 'manual_slip') endpoint = '/slips/manual';
      else if (item.entityType === 'expense') endpoint = '/expenses';

      if (!endpoint) {
        remaining.push({ ...item, status: 'failed', lastError: 'Unknown record type' });
        failedCount++;
        continue;
      }

      const payload = { ...item.payload, client_uuid: item.clientUuid };
      const res = await api.post(endpoint, payload, { ignoreUnauthorized: true });

      if (res.ok && (res.status === 200 || res.status === 201)) {
        // Server confirmed persistence: safe to remove from pending queue
        syncedCount++;
      } else {
        // Keep record safely in pending queue with error reason & attempt counter
        remaining.push({
          ...item,
          attempts: (item.attempts || 0) + 1,
          status: res.status === 409 ? 'conflict' : 'pending_retry',
          lastError: res.message || 'Synchronization failed',
          lastTriedAt: new Date().toISOString(),
        });
        failedCount++;
      }
    }

    await storage.savePendingQueue(remaining);
    setPendingItems(remaining);
    if (syncedCount > 0) {
      setLastSyncAt(new Date().toISOString());
    }

    syncingRef.current = false;
    setIsSyncing(false);
    return { synced: syncedCount, failed: failedCount };
  }, [isAuthenticated, isDemo]);

  useEffect(() => {
    const unsubscribe = NetInfo.addEventListener((state) => {
      const online = Boolean(state.isConnected && state.isInternetReachable !== false);
      setIsOnline(online);
      if (online && isAuthenticated && !isDemo) {
        syncNow();
      }
    });
    return () => unsubscribe();
  }, [isAuthenticated, isDemo, syncNow]);

  const enqueueOfflineRecord = useCallback(
    async (entityType, payload) => {
      if (isDemo) {
        return { ok: false, message: APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE };
      }

      const clientUuid = payload.client_uuid || generateClientUuid(entityType);
      const current = await storage.getPendingQueue();

      // Prevent local queue duplicates
      if (current.some((x) => x.clientUuid === clientUuid)) {
        return { ok: true, queued: true, clientUuid, message: 'Already queued for synchronization.' };
      }

      const entry = {
        clientUuid,
        entityType,
        payload: { ...payload, client_uuid: clientUuid },
        status: 'pending',
        attempts: 0,
        lastError: null,
        createdAt: new Date().toISOString(),
      };

      const next = [entry, ...current];
      await storage.savePendingQueue(next);
      setPendingItems(next);
      return {
        ok: true,
        queued: true,
        clientUuid,
        message: 'Saved locally offline. It will synchronize automatically when internet returns.',
      };
    },
    [isDemo]
  );

  const removePendingItem = useCallback(async (clientUuid) => {
    const current = await storage.getPendingQueue();
    const next = current.filter((x) => x.clientUuid !== clientUuid);
    await storage.savePendingQueue(next);
    setPendingItems(next);
  }, []);

  return (
    <SyncContext.Provider
      value={{
        isOnline,
        isSyncing,
        pendingItems,
        pendingCount: pendingItems.length,
        lastSyncAt,
        enqueueOfflineRecord,
        syncNow,
        removePendingItem,
        reloadQueue: loadQueue,
      }}
    >
      {children}
    </SyncContext.Provider>
  );
}

export function useSync() {
  const ctx = useContext(SyncContext);
  if (!ctx) {
    throw new Error('useSync must be used inside SyncProvider');
  }
  return ctx;
}
