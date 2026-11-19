import React, { useCallback, useEffect, useState } from 'react';
import {
  Alert,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import Header from '../components/Header';
import LoadingIndicator from '../components/LoadingIndicator';
import MilkCard from '../components/MilkCard';
import { APP_CONSTANTS, THEME } from '../constants/config';
import { api } from '../services/api';
import { useAuth } from '../services/auth';
import { useSync } from '../services/sync';
import { formatINR, generateClientUuid, todayISO } from '../utils/formatting';
import { isPositiveNumber, isValidISODate } from '../utils/validation';

export default function ManualSlipScreen({ navigation }) {
  const { isDemo } = useAuth();
  const { isOnline, enqueueOfflineRecord } = useSync();

  const [slips, setSlips] = useState([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [editingId, setEditingId] = useState(null);
  const [form, setForm] = useState({
    slip_date: todayISO(),
    session: 'morning',
    quantity_litres: '',
    fat_percentage: '',
    snf_percentage: '',
    rate_per_litre: '',
    notes: '',
  });

  const loadSlips = useCallback(async () => {
    setLoading(true);
    const res = await api.get('/slips');
    if (res.ok) setSlips(res.data.slips || []);
    setLoading(false);
  }, []);

  useEffect(() => {
    loadSlips();
  }, [loadSlips]);

  const resetForm = () => {
    setEditingId(null);
    setForm({
      slip_date: todayISO(),
      session: 'morning',
      quantity_litres: '',
      fat_percentage: '',
      snf_percentage: '',
      rate_per_litre: '',
      notes: '',
    });
  };

  const handleSave = async () => {
    if (isDemo) return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    if (!isValidISODate(form.slip_date)) return Alert.alert('Validation', 'Enter valid date (YYYY-MM-DD).');
    if (!isPositiveNumber(form.quantity_litres)) return Alert.alert('Validation', 'Enter valid quantity in litres.');
    if (!isPositiveNumber(form.rate_per_litre)) return Alert.alert('Validation', 'Enter valid rate per litre in ₹.');

    const payload = {
      slip_date: form.slip_date,
      session: form.session,
      quantity_litres: Number(form.quantity_litres),
      fat_percentage: form.fat_percentage !== '' ? Number(form.fat_percentage) : null,
      snf_percentage: form.snf_percentage !== '' ? Number(form.snf_percentage) : null,
      rate_per_litre: Number(form.rate_per_litre),
      notes: form.notes.trim(),
      ...(editingId ? {} : { client_uuid: generateClientUuid('slip') }),
    };

    if (!isOnline && !editingId) {
      const queued = await enqueueOfflineRecord('manual_slip', payload);
      Alert.alert('Saved Offline', queued.message);
      if (queued.ok) resetForm();
      return;
    }

    setSaving(true);
    const res = editingId ? await api.put(`/slips/${editingId}`, payload) : await api.post('/slips/manual', payload);
    setSaving(false);

    if (!res.ok) {
      if (res.isNetworkError && !editingId) {
        const queued = await enqueueOfflineRecord('manual_slip', payload);
        Alert.alert('Saved Offline', queued.message);
        if (queued.ok) resetForm();
        return;
      }
      Alert.alert('Error', res.message || 'Unable to save manual slip.');
      return;
    }

    Alert.alert('Success', editingId ? 'Milk slip updated.' : 'Manual milk slip saved!');
    resetForm();
    loadSlips();
  };

  const handleEdit = (slip) => {
    setEditingId(slip.id);
    setForm({
      slip_date: slip.slip_date,
      session: slip.session,
      quantity_litres: String(slip.quantity_litres),
      fat_percentage: slip.fat_percentage != null ? String(slip.fat_percentage) : '',
      snf_percentage: slip.snf_percentage != null ? String(slip.snf_percentage) : '',
      rate_per_litre: String(slip.rate_per_litre),
      notes: slip.notes || '',
    });
  };

  const handleDelete = (slip) => {
    if (isDemo) return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    Alert.alert('Delete Slip', 'Delete this milk slip?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete',
        style: 'destructive',
        onPress: async () => {
          const res = await api.del(`/slips/${slip.id}`);
          if (!res.ok) return Alert.alert('Error', res.message);
          loadSlips();
        },
      },
    ]);
  };

  const previewTotal = (parseFloat(form.quantity_litres) || 0) * (parseFloat(form.rate_per_litre) || 0);

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <Header
        title="Manual Milk Slip"
        subtitle="100% Free for all registered farmers"
        rightAction={
          <TouchableOpacity style={styles.ocrPill} onPress={() => navigation.navigate('ScanSlip')}>
            <Text style={styles.ocrPillText}>OCR Scan</Text>
          </TouchableOpacity>
        }
      />
      <ScrollView
        contentContainerStyle={styles.body}
        refreshControl={<RefreshControl refreshing={loading} onRefresh={loadSlips} colors={[THEME.colors.green700]} />}
        keyboardShouldPersistTaps="handled"
      >
        <View style={styles.freeBanner}>
          <Text style={styles.freeBannerText}>
            FREE FOREVER: Manual milk slip entry is free for every registered DairyMitra farmer.
          </Text>
        </View>

        <View style={styles.card}>
          <View style={styles.cardHead}>
            <Text style={styles.cardTitle}>{editingId ? `Edit Slip #${editingId}` : 'New Manual Slip'}</Text>
            {editingId && (
              <TouchableOpacity onPress={resetForm}>
                <Text style={styles.cancelLink}>Cancel</Text>
              </TouchableOpacity>
            )}
          </View>

          {isDemo && <Text style={styles.demoNote}>{APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE}</Text>}

          <Text style={styles.label}>Slip Date (YYYY-MM-DD)</Text>
          <TextInput style={styles.input} editable={!isDemo} value={form.slip_date} onChangeText={(v) => setForm((p) => ({ ...p, slip_date: v }))} />

          <Text style={styles.label}>Session</Text>
          <View style={styles.toggleRow}>
            {['morning', 'evening'].map((sess) => (
              <TouchableOpacity
                key={sess}
                disabled={isDemo}
                style={[styles.toggleBtn, form.session === sess && styles.toggleBtnActive]}
                onPress={() => setForm((p) => ({ ...p, session: sess }))}
              >
                <Text style={[styles.toggleText, form.session === sess && styles.toggleTextActive]}>
                  {sess === 'morning' ? 'Morning' : 'Evening'}
                </Text>
              </TouchableOpacity>
            ))}
          </View>

          <View style={styles.twoCol}>
            <View style={{ flex: 1 }}>
              <Text style={styles.label}>Quantity (L) *</Text>
              <TextInput style={styles.input} editable={!isDemo} keyboardType="decimal-pad" placeholder="16.5" value={form.quantity_litres} onChangeText={(v) => setForm((p) => ({ ...p, quantity_litres: v }))} />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={styles.label}>Rate (₹/L) *</Text>
              <TextInput style={styles.input} editable={!isDemo} keyboardType="decimal-pad" placeholder="50.0" value={form.rate_per_litre} onChangeText={(v) => setForm((p) => ({ ...p, rate_per_litre: v }))} />
            </View>
          </View>

          <View style={styles.twoCol}>
            <View style={{ flex: 1 }}>
              <Text style={styles.label}>Fat %</Text>
              <TextInput style={styles.input} editable={!isDemo} keyboardType="decimal-pad" placeholder="5.2" value={form.fat_percentage} onChangeText={(v) => setForm((p) => ({ ...p, fat_percentage: v }))} />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={styles.label}>SNF %</Text>
              <TextInput style={styles.input} editable={!isDemo} keyboardType="decimal-pad" placeholder="8.7" value={form.snf_percentage} onChangeText={(v) => setForm((p) => ({ ...p, snf_percentage: v }))} />
            </View>
          </View>

          <Text style={styles.label}>Notes</Text>
          <TextInput style={styles.input} editable={!isDemo} placeholder="Receipt / society note" value={form.notes} onChangeText={(v) => setForm((p) => ({ ...p, notes: v }))} />

          <View style={styles.totalBar}>
            <Text style={styles.totalLabel}>Slip Total</Text>
            <Text style={styles.totalVal}>{formatINR(previewTotal)}</Text>
          </View>

          <TouchableOpacity
            style={[styles.primaryBtn, (isDemo || saving) && { opacity: 0.55 }]}
            disabled={isDemo || saving}
            onPress={handleSave}
          >
            <Text style={styles.primaryBtnText}>{saving ? 'Saving...' : 'Save Free Manual Slip'}</Text>
          </TouchableOpacity>
        </View>

        <Text style={styles.sectionTitle}>Slip History</Text>
        {loading ? (
          <LoadingIndicator message="Loading slip history..." />
        ) : slips.length === 0 ? (
          <Text style={styles.empty}>No slips recorded yet.</Text>
        ) : (
          slips.map((slip) => (
            <MilkCard key={slip.id} record={slip} isDemo={isDemo} onEdit={handleEdit} onDelete={handleDelete} />
          ))
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: THEME.colors.slate50 },
  body: { padding: 14, paddingBottom: 32 },
  ocrPill: { backgroundColor: THEME.colors.amber600, paddingHorizontal: 10, paddingVertical: 6, borderRadius: 8 },
  ocrPillText: { color: THEME.colors.white, fontSize: 12, fontWeight: '800' },
  freeBanner: {
    backgroundColor: THEME.colors.green100,
    borderRadius: THEME.radius.sm,
    padding: 11,
    marginBottom: 12,
  },
  freeBannerText: { color: THEME.colors.green900, fontSize: 12, fontWeight: '700' },
  card: {
    backgroundColor: THEME.colors.white,
    borderRadius: THEME.radius.md,
    borderWidth: 1,
    borderColor: THEME.colors.slate200,
    padding: 16,
    marginBottom: 16,
  },
  cardHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 },
  cardTitle: { fontSize: 16, fontWeight: '800', color: THEME.colors.slate900 },
  cancelLink: { color: THEME.colors.red600, fontWeight: '700' },
  demoNote: { backgroundColor: THEME.colors.amber50, color: THEME.colors.amber700, padding: 10, borderRadius: 8, fontSize: 12, marginBottom: 10 },
  label: { fontSize: 12, fontWeight: '700', color: THEME.colors.slate700, marginBottom: 4, marginTop: 8 },
  input: {
    borderWidth: 1,
    borderColor: THEME.colors.slate300,
    borderRadius: THEME.radius.sm,
    paddingHorizontal: 12,
    paddingVertical: 10,
    fontSize: 15,
    backgroundColor: THEME.colors.white,
  },
  twoCol: { flexDirection: 'row', gap: 10 },
  toggleRow: { flexDirection: 'row', gap: 10 },
  toggleBtn: { flex: 1, paddingVertical: 11, borderRadius: THEME.radius.sm, borderWidth: 1, borderColor: THEME.colors.slate300, alignItems: 'center' },
  toggleBtnActive: { backgroundColor: THEME.colors.green700, borderColor: THEME.colors.green700 },
  toggleText: { fontWeight: '700', color: THEME.colors.slate700 },
  toggleTextActive: { color: THEME.colors.white },
  totalBar: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    backgroundColor: THEME.colors.green50,
    padding: 12,
    borderRadius: THEME.radius.sm,
    marginVertical: 14,
  },
  totalLabel: { fontSize: 13, fontWeight: '700', color: THEME.colors.green900 },
  totalVal: { fontSize: 18, fontWeight: '900', color: THEME.colors.green800 },
  primaryBtn: { backgroundColor: THEME.colors.green700, paddingVertical: 14, borderRadius: THEME.radius.sm, alignItems: 'center' },
  primaryBtnText: { color: THEME.colors.white, fontSize: 15, fontWeight: '700' },
  sectionTitle: { fontSize: 16, fontWeight: '800', color: THEME.colors.slate900, marginBottom: 10 },
  empty: { textAlign: 'center', color: THEME.colors.slate500, paddingVertical: 20 },
});
