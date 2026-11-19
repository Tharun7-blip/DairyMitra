import React, { useCallback, useEffect, useState } from 'react';
import { Alert, RefreshControl, ScrollView, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import Header from '../components/Header';
import LoadingIndicator from '../components/LoadingIndicator';
import { APP_CONSTANTS, THEME } from '../constants/config';
import { api } from '../services/api';
import { useAuth } from '../services/auth';
import { formatIndianDateTime } from '../utils/formatting';

export default function NotificationsScreen({ navigation }) {
  const { isDemo } = useAuth();
  const [items, setItems] = useState([]);
  const [unread, setUnread] = useState(0);
  const [loading, setLoading] = useState(true);

  const loadAlerts = useCallback(async () => {
    setLoading(true);
    const res = await api.get('/notifications');
    if (res.ok) {
      setItems(res.data.notifications || []);
      setUnread(res.data.unread_count || 0);
    }
    setLoading(false);
  }, []);

  useEffect(() => {
    loadAlerts();
  }, [loadAlerts]);

  const handleMarkAll = async () => {
    if (isDemo) return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    const res = await api.patch('/notifications/read-all', {});
    if (!res.ok) return Alert.alert('Notice', res.message);
    loadAlerts();
  };

  const handleMarkOne = async (id) => {
    if (isDemo) return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    const res = await api.patch(`/notifications/${id}/read`, {});
    if (res.ok) loadAlerts();
  };

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <Header
        title="Notifications"
        subtitle={`${unread} unread`}
        onBack={() => navigation.goBack()}
        rightAction={
          <TouchableOpacity
            style={[styles.readAllBtn, isDemo && { opacity: 0.5 }]}
            disabled={isDemo}
            onPress={handleMarkAll}
          >
            <Text style={styles.readAllText}>Read All</Text>
          </TouchableOpacity>
        }
      />

      <ScrollView
        contentContainerStyle={styles.body}
        refreshControl={<RefreshControl refreshing={loading} onRefresh={loadAlerts} colors={[THEME.colors.green700]} />}
      >
        {loading ? (
          <LoadingIndicator message="Loading alerts..." />
        ) : items.length === 0 ? (
          <Text style={styles.empty}>No notifications yet.</Text>
        ) : (
          items.map((n) => (
            <View key={n.id} style={[styles.card, !n.is_read && styles.unreadCard]}>
              <View style={styles.rowHead}>
                <Text style={styles.title}>{n.title}</Text>
                <Text style={[styles.badge, n.is_read ? styles.badgeRead : styles.badgeNew]}>
                  {n.is_read ? 'READ' : 'NEW'}
                </Text>
              </View>
              <Text style={styles.msg}>{n.message}</Text>
              <View style={styles.rowFoot}>
                <Text style={styles.time}>{formatIndianDateTime(n.created_at)}</Text>
                {!n.is_read && !isDemo && (
                  <TouchableOpacity onPress={() => handleMarkOne(n.id)}>
                    <Text style={styles.markLink}>Mark read</Text>
                  </TouchableOpacity>
                )}
              </View>
            </View>
          ))
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: THEME.colors.slate50 },
  body: { padding: 14, paddingBottom: 32 },
  readAllBtn: { backgroundColor: 'rgba(255,255,255,0.2)', paddingHorizontal: 10, paddingVertical: 6, borderRadius: 8 },
  readAllText: { color: THEME.colors.white, fontWeight: '700', fontSize: 12 },
  card: { backgroundColor: THEME.colors.white, borderRadius: 12, borderWidth: 1, borderColor: THEME.colors.slate200, padding: 14, marginBottom: 10 },
  unreadCard: { backgroundColor: THEME.colors.green50, borderColor: THEME.colors.green100 },
  rowHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 4 },
  title: { fontSize: 14, fontWeight: '800', color: THEME.colors.slate900, flex: 1, marginRight: 8 },
  badge: { fontSize: 10, fontWeight: '800', paddingHorizontal: 7, paddingVertical: 2, borderRadius: 99 },
  badgeNew: { backgroundColor: THEME.colors.green100, color: THEME.colors.green800 },
  badgeRead: { backgroundColor: THEME.colors.slate200, color: THEME.colors.slate600 },
  msg: { fontSize: 13, color: THEME.colors.slate700, lineHeight: 19, marginBottom: 8 },
  rowFoot: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  time: { fontSize: 11, color: THEME.colors.slate500 },
  markLink: { fontSize: 12, fontWeight: '700', color: THEME.colors.green700 },
  empty: { textAlign: 'center', color: THEME.colors.slate500, paddingVertical: 30 },
});
