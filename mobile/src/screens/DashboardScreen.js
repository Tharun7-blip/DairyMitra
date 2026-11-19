import React, { useCallback, useEffect, useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import Header from '../components/Header';
import LoadingIndicator from '../components/LoadingIndicator';
import MilkCard from '../components/MilkCard';
import { THEME } from '../constants/config';
import { api } from '../services/api';
import { useAuth } from '../services/auth';
import { formatINR, formatLitres } from '../utils/formatting';

export default function DashboardScreen({ navigation }) {
  const { user, isDemo } = useAuth();
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [errorMsg, setErrorMsg] = useState('');

  const loadDashboard = useCallback(async (isRefresh = false) => {
    if (isRefresh) setRefreshing(true);
    else setLoading(true);
    setErrorMsg('');

    const res = await api.get('/farmers/dashboard');
    if (res.ok) {
      setData(res.data);
    } else {
      setErrorMsg(res.message || 'Unable to load dashboard.');
    }

    setLoading(false);
    setRefreshing(false);
  }, []);

  useEffect(() => {
    loadDashboard();
  }, [loadDashboard]);

  const s = (data && data.summary) || {};
  const recent = (data && data.recent_milk_records) || [];

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <Header
        title="DairyMitra"
        subtitle={user ? `Namaste, ${user.full_name}` : 'Farmer Dashboard'}
        rightAction={
          <View style={styles.headerActions}>
            <TouchableOpacity style={styles.headerPill} onPress={() => navigation.navigate('Notifications')}>
              <Text style={styles.headerPillText}>Alerts{s.unread_notifications ? ` (${s.unread_notifications})` : ''}</Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.headerPill} onPress={() => navigation.navigate('Settings')}>
              <Text style={styles.headerPillText}>Menu</Text>
            </TouchableOpacity>
          </View>
        }
      />

      <ScrollView
        contentContainerStyle={styles.body}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => loadDashboard(true)} colors={[THEME.colors.green700]} />}
      >
        {loading && !data ? (
          <LoadingIndicator message="Loading your dairy dashboard..." />
        ) : (
          <>
            {errorMsg ? (
              <View style={styles.errBox}>
                <Text style={styles.errText}>{errorMsg}</Text>
              </View>
            ) : null}

            {/* Primary KPI Grid */}
            <View style={styles.kpiRow}>
              <View style={[styles.kpiCard, styles.kpiGreen]}>
                <Text style={styles.kpiLabelLight}>Today's Milk</Text>
                <Text style={styles.kpiValLight}>{formatLitres(s.today_milk_litres)}</Text>
                <Text style={styles.kpiSubLight}>Income: {formatINR(s.today_income_inr)}</Text>
              </View>
              <View style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>Monthly Income</Text>
                <Text style={styles.kpiVal}>{formatINR(s.monthly_income_inr)}</Text>
                <Text style={styles.kpiSub}>{formatLitres(s.monthly_milk_litres)} collected</Text>
              </View>
            </View>

            <View style={styles.kpiRow}>
              <View style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>Morning Milk</Text>
                <Text style={styles.kpiVal}>{formatLitres(s.morning_milk_litres)}</Text>
                <Text style={styles.kpiSub}>All morning entries</Text>
              </View>
              <View style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>Evening Milk</Text>
                <Text style={styles.kpiVal}>{formatLitres(s.evening_milk_litres)}</Text>
                <Text style={styles.kpiSub}>All evening entries</Text>
              </View>
            </View>

            <View style={styles.kpiRow}>
              <View style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>Total Expenses</Text>
                <Text style={[styles.kpiVal, { color: THEME.colors.red700 }]}>{formatINR(s.total_expenses_inr)}</Text>
                <Text style={styles.kpiSub}>This month: {formatINR(s.monthly_expenses_inr)}</Text>
              </View>
              <View style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>Monthly Profit</Text>
                <Text style={[styles.kpiVal, { color: THEME.colors.green800 }]}>{formatINR(s.monthly_net_profit_inr)}</Text>
                <Text style={styles.kpiSub}>
                  Fat {Number(s.avg_fat || 0).toFixed(1)}% · SNF {Number(s.avg_snf || 0).toFixed(1)}%
                </Text>
              </View>
            </View>

            {/* Quick Navigation Shortcuts */}
            <Text style={styles.sectionTitle}>Quick Actions</Text>
            <View style={styles.quickGrid}>
              <TouchableOpacity style={styles.quickBtn} onPress={() => navigation.navigate('SlipsTab')}>
                <Text style={styles.quickBtnTitle}>Manual Slip</Text>
                <Text style={styles.quickTagFree}>FREE</Text>
              </TouchableOpacity>
              <TouchableOpacity style={styles.quickBtn} onPress={() => navigation.navigate('ScanSlip')}>
                <Text style={styles.quickBtnTitle}>Scan Slip OCR</Text>
                <Text style={styles.quickTagPrem}>PREMIUM</Text>
              </TouchableOpacity>
              <TouchableOpacity style={styles.quickBtn} onPress={() => navigation.navigate('Subscription')}>
                <Text style={styles.quickBtnTitle}>Subscription</Text>
                <Text style={styles.quickSub}>{(data && data.subscription && data.subscription.plan_name) || 'Free Plan'}</Text>
              </TouchableOpacity>
              <TouchableOpacity style={styles.quickBtn} onPress={() => navigation.navigate('Profile')}>
                <Text style={styles.quickBtnTitle}>My Profile</Text>
                <Text style={styles.quickSub}>{isDemo ? 'Read-Only' : 'Edit & Email'}</Text>
              </TouchableOpacity>
            </View>

            {/* Recent Milk Records */}
            <View style={styles.sectionHead}>
              <Text style={styles.sectionTitle}>Recent Milk Records</Text>
              <TouchableOpacity onPress={() => navigation.navigate('MilkTab')}>
                <Text style={styles.seeAll}>See All →</Text>
              </TouchableOpacity>
            </View>

            {recent.length === 0 ? (
              <View style={styles.emptyBox}>
                <Text style={styles.emptyText}>No milk records found yet. Add your first entry in Milk Records.</Text>
              </View>
            ) : (
              recent.slice(0, 5).map((rec) => <MilkCard key={rec.id} record={rec} isDemo={isDemo} />)
            )}
          </>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: THEME.colors.slate50 },
  body: { padding: 14, paddingBottom: 32 },
  headerActions: { flexDirection: 'row', gap: 6 },
  headerPill: {
    backgroundColor: 'rgba(255,255,255,0.2)',
    paddingHorizontal: 10,
    paddingVertical: 6,
    borderRadius: 8,
  },
  headerPillText: { color: THEME.colors.white, fontSize: 12, fontWeight: '700' },
  errBox: { backgroundColor: THEME.colors.red50, padding: 12, borderRadius: 8, marginBottom: 12 },
  errText: { color: THEME.colors.red700, fontSize: 13, fontWeight: '600' },
  kpiRow: { flexDirection: 'row', gap: 10, marginBottom: 10 },
  kpiCard: {
    flex: 1,
    backgroundColor: THEME.colors.white,
    borderRadius: THEME.radius.md,
    borderWidth: 1,
    borderColor: THEME.colors.slate200,
    padding: 14,
  },
  kpiGreen: { backgroundColor: THEME.colors.green700, borderColor: THEME.colors.green700 },
  kpiLabel: { fontSize: 12, color: THEME.colors.slate500, fontWeight: '600' },
  kpiLabelLight: { fontSize: 12, color: THEME.colors.green100, fontWeight: '600' },
  kpiVal: { fontSize: 18, fontWeight: '900', color: THEME.colors.slate900, marginTop: 4 },
  kpiValLight: { fontSize: 18, fontWeight: '900', color: THEME.colors.white, marginTop: 4 },
  kpiSub: { fontSize: 11, color: THEME.colors.slate500, marginTop: 4 },
  kpiSubLight: { fontSize: 11, color: THEME.colors.green100, marginTop: 4 },
  sectionHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 10, marginBottom: 8 },
  sectionTitle: { fontSize: 16, fontWeight: '800', color: THEME.colors.slate900, marginTop: 8, marginBottom: 8 },
  seeAll: { color: THEME.colors.green700, fontWeight: '700', fontSize: 13 },
  quickGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginBottom: 10 },
  quickBtn: {
    width: '48%',
    backgroundColor: THEME.colors.white,
    borderWidth: 1,
    borderColor: THEME.colors.slate200,
    borderRadius: THEME.radius.md,
    padding: 13,
  },
  quickBtnTitle: { fontSize: 14, fontWeight: '800', color: THEME.colors.slate900, marginBottom: 4 },
  quickTagFree: { fontSize: 11, fontWeight: '800', color: THEME.colors.green700 },
  quickTagPrem: { fontSize: 11, fontWeight: '800', color: THEME.colors.amber700 },
  quickSub: { fontSize: 11, color: THEME.colors.slate500 },
  emptyBox: {
    backgroundColor: THEME.colors.white,
    padding: 20,
    borderRadius: THEME.radius.md,
    borderWidth: 1,
    borderColor: THEME.colors.slate200,
    alignItems: 'center',
  },
  emptyText: { color: THEME.colors.slate500, fontSize: 13, textAlign: 'center' },
});
