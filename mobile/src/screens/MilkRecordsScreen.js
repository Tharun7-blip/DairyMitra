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

export default function MilkRecordsScreen() {
  const { isDemo } = useAuth();
  const { isOnline, enqueueOfflineRecord } = useSync();

  const [records, setRecords] = useState([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [editingId, setEditingId] = useState(null);
  const [filterSession, setFilterSession] = useState('');
  const [searchQuery, setSearchQuery] = useState('');
  const [form, setForm] = useState({
    record_date: todayISO(),
    session: 'morning',
    quantity_litres: '',
    fat_percentage: '',
    snf_percentage: '',
    rate_per_litre: '',
    notes: '',
  });

  const loadRecords = useCallback(async () => {
    setLoading(true);
    const params = [];
    if (filterSession) params.push(`session=${encodeURIComponent(filterSession)}`);
    if (searchQuery.trim()) params.push(`search=${encodeURIComponent(searchQuery.trim())}`);
    const q = params.length ? `?${params.join('&')}` : '';

    const res = await api.get(`/milk${q}`);
    if (res.ok) {
      setRecords(res.data.records || []);
    }
    setLoading(false);
  }, [filterSession, searchQuery]);

  useEffect(() => {
    loadRecords();
  }, [loadRecords]);

  const resetForm = () => {
    setEditingId(null);
    setForm({
      record_date: todayISO(),
      session: 'morning',
      quantity_litres: '',
      fat_percentage: '',
      snf_percentage: '',
      rate_per_litre: '',
      notes: '',
    });
  };

  const handleSave = async () => {
    if (isDemo) {
      Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
      return;
    }
    if (!isValidISODate(form.record_date)) return Alert.alert('Validation', 'Enter date as YYYY-MM-DD.');
    if (!isPositiveNumber(form.quantity_litres)) return Alert.alert('Validation', 'Enter valid quantity in litres.');
    if (!isPositiveNumber(form.rate_per_litre)) return Alert.alert('Validation', 'Enter valid rate per litre in ₹.');

    const payload = {
      record_date: form.record_date,
      session: form.session,
      quantity_litres: Number(form.quantity_litres),
      fat_percentage: form.fat_percentage !== '' ? Number(form.fat_percentage) : null,
      snf_percentage: form.snf_percentage !== '' ? Number(form.snf_percentage) : null,
      rate_per_litre: Number(form.rate_per_litre),
      notes: form.notes.trim(),
      ...(editingId ? {} : { client_uuid: generateClientUuid('milk') }),
    };

    if (!isOnline && !editingId) {
      const queued = await enqueueOfflineRecord('milk_record', payload);
      Alert.alert(queued.ok ? 'Saved Offline' : 'Notice', queued.message);
      if (queued.ok) resetForm();
      return;
    }

    setSaving(true);
    const res = editingId ? await api.put(`/milk/${editingId}`, payload) : await api.post('/milk', payload);
    setSaving(false);

    if (!res.ok) {
      if (res.isNetworkError && !editingId) {
        const queued = await enqueueOfflineRecord('milk_record', payload);
        Alert.alert('Saved Offline', queued.message);
        if (queued.ok) resetForm();
        return;
      }
      Alert.alert('Error', res.message || 'Unable to save milk record.');
      return;
    }

    Alert.alert('Success', editingId ? 'Milk record updated.' : 'Milk record saved.');
    resetForm();
    loadRecords();
  };

  const handleEdit = (rec) => {
    setEditingId(rec.id);
    setForm({
      record_date: rec.record_date,
      session: rec.session,
      quantity_litres: String(rec.quantity_litres),
      fat_percentage: rec.fat_percentage != null ? String(rec.fat_percentage) : '',
      snf_percentage: rec.snf_percentage != null ? String(rec.snf_percentage) : '',
      rate_per_litre: String(rec.rate_per_litre),
      notes: rec.notes || '',
    });
  };

  const handleDelete = (rec) => {
    if (isDemo) return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    Alert.alert('Delete Record', 'Are you sure you want to delete this milk record?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete',
        style: 'destructive',
        onPress: async () => {
          const res = await api.del(`/milk/${rec.id}`);
          if (!res.ok) return Alert.alert('Error', res.message);
          loadRecords();
        },
      },
    ]);
  };

  const previewTotal = (parseFloat(form.quantity_litres) || 0) * (parseFloat(form.rate_per_litre) || 0);

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <Header title="Milk Records" subtitle="Morning & evening milk collection" />
      <ScrollView
        contentContainerStyle={styles.body}
        refreshControl={<RefreshControl refreshing={loading} onRefresh={loadRecords} colors={[THEME.colors.green700]} />}
        keyboardShouldPersistTaps="handled"
      >
        <View style={styles.card}>
          <View style={styles.cardHead}>
            <Text style={styles.cardTitle}>{editingId ? `Edit Record #${editingId}` : 'Add Milk Record'}</Text>
            {editingId && (
              <TouchableOpacity onPress={resetForm}>
                <Text style={styles.cancelLink}>Cancel</Text>
              </TouchableOpacity>
            )}
          </View>

          {isDemo && <Text style={styles.demoNote}>{APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE}</Text>}

          <Text style={styles.label}>Date (YYYY-MM-DD)</Text>
          <TextInput
            style={styles.input}
            editable={!isDemo}
            value={form.record_date}
            onChangeText={(v) => setForm((p) => ({ ...p, record_date: v }))}
          />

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
              <TextInput
                style={styles.input}
                editable={!isDemo}
                keyboardType="decimal-pad"
                placeholder="e.g., 18.5"
                value={form.quantity_litres}
                onChangeText={(v) => setForm((p) => ({ ...p, quantity_litres: v }))}
              />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={styles.label}>Rate (₹/L) *</Text>
              <TextInput
                style={styles.input}
                editable={!isDemo}
                keyboardType="decimal-pad"
                placeholder="e.g., 48"
                value={form.rate_per_litre}
                onChangeText={(v) => setForm((p) => ({ ...p, rate_per_litre: v }))}
              />
            </View>
          </View>

          <View style={styles.twoCol}>
            <View style={{ flex: 1 }}>
              <Text style={styles.label}>Fat %</Text>
              <TextInput
                style={styles.input}
                editable={!isDemo}
                keyboardType="decimal-pad"
                placeholder="4.8"
                value={form.fat_percentage}
                onChangeText={(v) => setForm((p) => ({ ...p, fat_percentage: v }))}
              />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={styles.label}>SNF %</Text>
              <TextInput
                style={styles.input}
                editable={!isDemo}
                keyboardType="decimal-pad"
                placeholder="8.6"
                value={form.snf_percentage}
                onChangeText={(v) => setForm((p) => ({ ...p, snf_percentage: v }))}
              />
            </View>
          </View>

          <Text style={styles.label}>Notes (Optional)</Text>
          <TextInput
            style={styles.input}
            editable={!isDemo}
            placeholder="Dairy society notes..."
            value={form.notes}
            onChangeText={(v) => setForm((p) => ({ ...p, notes: v }))}
          />

          <View style={styles.totalBar}>
            <Text style={styles.totalLabel}>Estimated Amount</Text>
            <Text style={styles.totalVal}>{formatINR(previewTotal)}</Text>
          </View>

          <TouchableOpacity
            style={[styles.primaryBtn, (isDemo || saving) && { opacity: 0.55 }]}
            disabled={isDemo || saving}
            onPress={handleSave}
          >
            <Text style={styles.primaryBtnText}>
              {saving ? 'Saving...' : editingId ? 'Update Milk Record' : 'Save Milk Record'}
            </Text>
          </TouchableOpacity>
        </View>

        {/* Filter Bar */}
        <View style={styles.filterRow}>
          {['', 'morning', 'evening'].map((sess) => (
            <TouchableOpacity
              key={sess || 'all'}
              style={[styles.chip, filterSession === sess && styles.chipActive]}
              onPress={() => setFilterSession(sess)}
            >
              <Text style={[styles.chipText, filterSession === sess && styles.chipTextActive]}>
                {sess === '' ? 'All' : sess === 'morning' ? 'Morning' : 'Evening'}
              </Text>
            </TouchableOpacity>
          ))}
        </View>

        <TextInput
          style={[styles.input, { marginBottom: 12 }]}
          placeholder="Search notes or date (YYYY-MM-DD)..."
          value={searchQuery}
          onChangeText={setSearchQuery}
          onSubmitEditing={loadRecords}
        />

        {loading ? (
          <LoadingIndicator message="Loading milk history..." />
        ) : records.length === 0 ? (
          <Text style={styles.empty}>No milk records found.</Text>
        ) : (
          records.map((rec) => (
            <MilkCard key={rec.id} record={rec} isDemo={isDemo} onEdit={handleEdit} onDelete={handleDelete} />
          ))
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: THEME.colors.slate50 },
  body: { padding: 14, paddingBottom: 32 },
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
  demoNote: {
    backgroundColor: THEME.colors.amber50,
    color: THEME.colors.amber700,
    padding: 10,
    borderRadius: 8,
    fontSize: 12,
    fontWeight: '600',
    marginBottom: 10,
  },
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
  toggleBtn: {
    flex: 1,
    paddingVertical: 11,
    borderRadius: THEME.radius.sm,
    borderWidth: 1,
    borderColor: THEME.colors.slate300,
    alignItems: 'center',
  },
  toggleBtnActive: { backgroundColor: THEME.colors.green700, borderColor: THEME.colors.green700 },
  toggleText: { fontWeight: '700', color: THEME.colors.slate700 },
  toggleTextActive: { color: THEME.colors.white },
  totalBar: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    backgroundColor: THEME.colors.green50,
    borderWidth: 1,
    borderColor: THEME.colors.green100,
    padding: 12,
    borderRadius: THEME.radius.sm,
    marginVertical: 14,
  },
  totalLabel: { fontSize: 13, fontWeight: '700', color: THEME.colors.green900 },
  totalVal: { fontSize: 18, fontWeight: '900', color: THEME.colors.green800 },
  primaryBtn: {
    backgroundColor: THEME.colors.green700,
    paddingVertical: 14,
    borderRadius: THEME.radius.sm,
    alignItems: 'center',
  },
  primaryBtnText: { color: THEME.colors.white, fontSize: 15, fontWeight: '700' },
  filterRow: { flexDirection: 'row', gap: 8, marginBottom: 10 },
  chip: {
    paddingHorizontal: 14,
    paddingVertical: 7,
    borderRadius: 99,
    borderWidth: 1,
    borderColor: THEME.colors.slate300,
    backgroundColor: THEME.colors.white,
  },
  chipActive: { backgroundColor: THEME.colors.green700, borderColor: THEME.colors.green700 },
  chipText: { fontSize: 13, fontWeight: '700', color: THEME.colors.slate700 },
  chipTextActive: { color: THEME.colors.white },
  empty: { textAlign: 'center', color: THEME.colors.slate500, paddingVertical: 24 },
});
