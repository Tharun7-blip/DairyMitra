import React from 'react';
import { StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { THEME } from '../constants/config';
import { useAuth } from '../services/auth';
import { useSync } from '../services/sync';

export default function Header({ title, subtitle, onBack, rightAction }) {
  const { isDemo, logout } = useAuth();
  const { isOnline, pendingCount, isSyncing, syncNow } = useSync();

  return (
    <View>
      {isDemo && (
        <View style={styles.demoBanner}>
          <View style={styles.demoLeft}>
            <Text style={styles.demoTag}>DEMO ACCOUNT</Text>
            <Text style={styles.demoText}>Read-only preview mode</Text>
          </View>
          <TouchableOpacity style={styles.demoCta} onPress={logout}>
            <Text style={styles.demoCtaText}>Register Free</Text>
          </TouchableOpacity>
        </View>
      )}

      {(!isOnline || pendingCount > 0) && !isDemo && (
        <View style={[styles.syncBanner, !isOnline ? styles.offlineBg : styles.pendingBg]}>
          <Text style={styles.syncText}>
            {!isOnline
              ? `Offline mode · ${pendingCount} pending record(s) saved locally`
              : isSyncing
                ? `Synchronizing ${pendingCount} pending record(s)...`
                : `${pendingCount} record(s) waiting to sync`}
          </Text>
          {isOnline && pendingCount > 0 && !isSyncing && (
            <TouchableOpacity style={styles.syncBtn} onPress={syncNow}>
              <Text style={styles.syncBtnText}>Sync Now</Text>
            </TouchableOpacity>
          )}
        </View>
      )}

      <View style={styles.bar}>
        <View style={styles.barLeft}>
          {onBack && (
            <TouchableOpacity style={styles.backBtn} onPress={onBack} accessibilityLabel="Go back">
              <Text style={styles.backText}>←</Text>
            </TouchableOpacity>
          )}
          <View style={{ flexShrink: 1 }}>
            <Text style={styles.title} numberOfLines={1}>
              {title}
            </Text>
            {subtitle ? (
              <Text style={styles.subtitle} numberOfLines={1}>
                {subtitle}
              </Text>
            ) : null}
          </View>
        </View>
        {rightAction ? <View>{rightAction}</View> : null}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  demoBanner: {
    backgroundColor: THEME.colors.amber700,
    paddingHorizontal: 14,
    paddingVertical: 8,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 8,
  },
  demoLeft: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    flex: 1,
  },
  demoTag: {
    backgroundColor: 'rgba(255,255,255,0.22)',
    color: THEME.colors.white,
    fontWeight: '800',
    fontSize: 11,
    paddingHorizontal: 7,
    paddingVertical: 2,
    borderRadius: 4,
  },
  demoText: {
    color: THEME.colors.white,
    fontSize: 12,
    fontWeight: '600',
  },
  demoCta: {
    backgroundColor: THEME.colors.white,
    paddingHorizontal: 10,
    paddingVertical: 5,
    borderRadius: 6,
  },
  demoCtaText: {
    color: THEME.colors.amber700,
    fontSize: 12,
    fontWeight: '700',
  },
  syncBanner: {
    paddingHorizontal: 14,
    paddingVertical: 7,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 8,
  },
  offlineBg: {
    backgroundColor: THEME.colors.slate700,
  },
  pendingBg: {
    backgroundColor: THEME.colors.blue700,
  },
  syncText: {
    color: THEME.colors.white,
    fontSize: 12,
    fontWeight: '600',
    flex: 1,
  },
  syncBtn: {
    backgroundColor: THEME.colors.white,
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: 6,
  },
  syncBtnText: {
    color: THEME.colors.blue700,
    fontSize: 12,
    fontWeight: '700',
  },
  bar: {
    backgroundColor: THEME.colors.green700,
    paddingHorizontal: 16,
    paddingVertical: 14,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  barLeft: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    flex: 1,
  },
  backBtn: {
    width: 36,
    height: 36,
    borderRadius: 8,
    backgroundColor: 'rgba(255,255,255,0.18)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  backText: {
    color: THEME.colors.white,
    fontSize: 20,
    fontWeight: '700',
  },
  title: {
    color: THEME.colors.white,
    fontSize: 18,
    fontWeight: '800',
  },
  subtitle: {
    color: THEME.colors.green100,
    fontSize: 12,
    marginTop: 2,
  },
});
