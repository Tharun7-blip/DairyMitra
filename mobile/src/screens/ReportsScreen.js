import React, { useCallback, useEffect, useState } from 'react';
import {
  Alert,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TouchableOpacity,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import Header from '../components/Header';
import LoadingIndicator from '../components/LoadingIndicator';
import { THEME } from '../constants/config';
import { api } from '../services/api';
import { currentMonthISO, formatINR, formatIndianDate, formatLitres, todayISO } from '../utils/formatting';

export default function ReportsScreen() {
  const [tab, setTab] = useState('monthly');
  const [report, setReport] = useState(null);
  const [loading, setLoading] = useState(true);
  const [exporting, setExporting] = useState(false);

  const loadReport = useCallback(async () => {
    setLoading(true);
    let path = `/reports/monthly?month=${encodeURIComponent(currentMonthISO())}`;
    if (tab === 'daily') path = `/reports/daily?date=${encodeURIComponent(todayISO())}`;
    if (tab === 'weekly') path = `/reports/weekly?to_date=${encodeURIComponent(todayISO())}`;

    const res = await api.get(path);
    if (res.ok) setReport(res.data);
    setLoading(false);
  }, [tab]);

  useEffect(() => {
    loadReport();
  }, [loadReport]);

  const handleExportCsv = async () => {
    if (!report || !report.period) return;
    setExporting(true);
    const res = await api.exportCsvReport(report.period.from_date, report.period.to_date);
    setExporting(false);
    if (!res.ok) {
      Alert.alert('Export Error', res.message || 'Unable to export CSV report.');
    }
  };

  const milk = (report && report.milk) || {};
  const fin = (report && report.financials) || {};
  const daily = (report && report.daily_breakdown) || [];
  const cats = (report && report.expense_by_category) || [];

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <Header
        title="Reports & Analytics"
        subtitle={
          report && report.period
            ? `${formatIndianDate(report.period.from_date)} to ${formatIndianDate(report.period.to_date)}`
            : 'Live MySQL summaries'
        }
        rightAction={
          <TouchableOpacity style={styles.exportBtn} disabled={exporting || !report} onPress={handleExportCsv}>
            <Text style={styles.exportBtnText}>{exporting ? '...' : 'CSV'}</Text>
          </TouchableOpacity>
        }
      />

      <ScrollView
        contentContainerStyle={styles.body}
        refreshControl={<RefreshControl refreshing={loading} onRefresh={loadReport} colors={[THEME.colors.green700]} />}
      >
        <View style={styles.tabRow}>
          {[
            { key: 'daily', label: 'Daily' },
            { key: 'weekly', label: 'Weekly' },
            { key: 'monthly', label: 'Monthly' },
          ].map((t) => (
            <TouchableOpacity
              key={t.key}
              style={[styles.tabBtn, tab === t.key && styles.tabBtnActive]}
              onPress={() => setTab(t.key)}
            >
              <Text style={[styles.tabText, tab === t.key && styles.tabTextActive]}>{t.label}</Text>
            </TouchableOpacity>
          ))}
        </View>

        {loading ? (
          <LoadingIndicator message="Generating live report..." />
        ) : !report ? (
          <Text style={styles.empty}>Unable to load report data.</Text>
        ) : (
          <>
            <View style={styles.kpiRow}>
              <View style={[styles.kpiCard, styles.kpiGreen]}>
                <Text style={styles.kpiLabelLight}>Total Milk</Text>
                <Text style={styles.kpiValLight}>{formatLitres(milk.total_litres)}</Text>
                <Text style={styles.kpiSubLight}>
                  M: {formatLitres(milk.morning_litres)} · E: {formatLitres(milk.evening_litres)}
                </Text>
              </View>
              <View style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>Milk Income</Text>
                <Text style={styles.kpiVal}>{formatINR(fin.total_income_inr)}</Text>
                <Text style={styles.kpiSub}>Avg {formatINR(milk.avg_rate_inr)}/L</Text>
              </View>
            </View>

            <View style={styles.kpiRow}>
              <View style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>Expenses</Text>
                <Text style={[styles.kpiVal, { color: THEME.colors.red700 }]}>{formatINR(fin.total_expenses_inr)}</Text>
                <Text style={styles.kpiSub}>{fin.expense_entries_count || 0} entries</Text>
              </View>
              <View style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>Net Profit</Text>
                <Text style={[styles.kpiVal, { color: THEME.colors.green800 }]}>{formatINR(fin.net_profit_inr)}</Text>
                <Text style={styles.kpiSub}>
                  Fat {Number(milk.avg_fat || 0).toFixed(1)}% · SNF {Number(milk.avg_snf || 0).toFixed(1)}%
                </Text>
              </View>
            </View>

            <View style={styles.card}>
              <Text style={styles.cardTitle}>Expenses by Category</Text>
              {cats.length === 0 ? (
                <Text style={styles.empty}>No expenses in this period.</Text>
              ) : (
                cats.map((c) => (
                  <View key={c.category} style={styles.listRow}>
                    <Text style={styles.listLabel}>{c.label} ({c.count})</Text>
                    <Text style={styles.listVal}>{formatINR(c.total_inr)}</Text>
                  </View>
                ))
              )}
            </View>

            <View style={styles.card}>
              <Text style={styles.cardTitle}>Daily Milk Breakdown</Text>
              {daily.length === 0 ? (
                <Text style={styles.empty}>No milk entries in this period.</Text>
              ) : (
                daily.map((d) => (
                  <View key={d.date} style={styles.listRow}>
                    <View>
                      <Text style={styles.listLabel}>{formatIndianDate(d.date)}</Text>
                      <Text style={styles.listSub}>
                        M: {formatLitres(d.morning_litres)} · E: {formatLitres(d.evening_litres)}
                      </Text>
                    </View>
                    <View style={{ alignItems: 'flex-end' }}>
                      <Text style={styles.listVal}>{formatLitres(d.total_litres)}</Text>
                      <Text style={styles.listIncome}>{formatINR(d.income_inr)}</Text>
                    </View>
                  </View>
                ))
              )}
            </View>
          </>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: THEME.colors.slate50 },
  body: { padding: 14, paddingBottom: 32 },
  exportBtn: { backgroundColor: THEME.colors.white, paddingHorizontal: 12, paddingVertical: 6, borderRadius: 8 },
  exportBtnText: { color: THEME.colors.green800, fontWeight: '800', fontSize: 12 },
  tabRow: { flexDirection: 'row', backgroundColor: THEME.colors.slate200, padding: 4, borderRadius: 10, marginBottom: 14 },
  tabBtn: { flex: 1, paddingVertical: 9, borderRadius: 8, alignItems: 'center' },
  tabBtnActive: { backgroundColor: THEME.colors.white },
  tabText: { fontSize: 13, fontWeight: '700', color: THEME.colors.slate600 },
  tabTextActive: { color: THEME.colors.green800 },
  kpiRow: { flexDirection: 'row', gap: 10, marginBottom: 10 },
  kpiCard: { flex: 1, backgroundColor: THEME.colors.white, borderRadius: 12, borderWidth: 1, borderColor: THEME.colors.slate200, padding: 14 },
  kpiGreen: { backgroundColor: THEME.colors.green700, borderColor: THEME.colors.green700 },
  kpiLabel: { fontSize: 12, color: THEME.colors.slate500, fontWeight: '600' },
  kpiLabelLight: { fontSize: 12, color: THEME.colors.green100, fontWeight: '600' },
  kpiVal: { fontSize: 18, fontWeight: '900', color: THEME.colors.slate900, marginTop: 4 },
  kpiValLight: { fontSize: 18, fontWeight: '900', color: THEME.colors.white, marginTop: 4 },
  kpiSub: { fontSize: 11, color: THEME.colors.slate500, marginTop: 4 },
  kpiSubLight: { fontSize: 11, color: THEME.colors.green100, marginTop: 4 },
  card: { backgroundColor: THEME.colors.white, borderRadius: 12, borderWidth: 1, borderColor: THEME.colors.slate200, padding: 16, marginBottom: 14 },
  cardTitle: { fontSize: 15, fontWeight: '800', color: THEME.colors.slate900, marginBottom: 10 },
  listRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 9, borderBottomWidth: 1, borderBottomColor: THEME.colors.slate100 },
  listLabel: { fontSize: 14, fontWeight: '700', color: THEME.colors.slate900 },
  listSub: { fontSize: 12, color: THEME.colors.slate500 },
  listVal: { fontSize: 14, fontWeight: '800', color: THEME.colors.slate900 },
  listIncome: { fontSize: 12, fontWeight: '700', color: THEME.colors.green700 },
  empty: { textAlign: 'center', color: THEME.colors.slate500, paddingVertical: 14, fontSize: 13 },
});
