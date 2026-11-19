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
import ExpenseCard from '../components/ExpenseCard';
import Header from '../components/Header';
import LoadingIndicator from '../components/LoadingIndicator';
import { APP_CONSTANTS, EXPENSE_CATEGORIES, PAYMENT_MODES, THEME } from '../constants/config';
import { api } from '../services/api';
import { useAuth } from '../services/auth';
import { useSync } from '../services/sync';
import { formatINR, generateClientUuid, todayISO } from '../utils/formatting';
import { isPositiveNumber, isValidISODate } from '../utils/validation';

export default function ExpensesScreen() {
  const { isDemo } = useAuth();
  const { isOnline, enqueueOfflineRecord } = useSync();

  const [expenses, setExpenses] = useState([]);
  const [totalInr, setTotalInr] = useState(0);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [editingId, setEditingId] = useState(null);
  const [filterCat, setFilterCat] = useState('');
  const [form, setForm] = useState({
    expense_date: todayISO(),
    category: 'cattle_feed',
    amount: '',
    payment_mode: 'cash',
    description: '',
  });

  const loadExpenses = useCallback(async () => {
    setLoading(true);
    const q = filterCat ? `?category=${encodeURIComponent(filterCat)}` : '';
    const res = await api.get(`/expenses${q}`);
    if (res.ok) {
      setExpenses(res.data.expenses || []);
      setTotalInr(res.data.total_amount_inr || 0);
    }
    setLoading(false);
  }, [filterCat]);

  useEffect(() => {
    loadExpenses();
  }, [loadExpenses]);

  const resetForm = () => {
    setEditingId(null);
    setForm({
      expense_date: todayISO(),
      category: 'cattle_feed',
      amount: '',
      payment_mode: 'cash',
      description: '',
    });
  };

  const handleSave = async () => {
    if (isDemo) return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    if (!isValidISODate(form.expense_date)) return Alert.alert('Validation', 'Enter valid date (YYYY-MM-DD).');
    if (!isPositiveNumber(form.amount)) return Alert.alert('Validation', 'Enter valid expense amount in ₹.');

    const payload = {
      expense_date: form.expense_date,
      category: form.category,
      amount: Number(form.amount),
      payment_mode: form.payment_mode,
      description: form.description.trim(),
      ...(editingId ? {} : { client_uuid: generateClientUuid('exp') }),
    };

    if (!isOnline && !editingId) {
      const queued = await enqueueOfflineRecord('expense', payload);
      Alert.alert('Saved Offline', queued.message);
      if (queued.ok) resetForm();
      return;
    }

    setSaving(true);
    const res = editingId ? await api.put(`/expenses/${editingId}`, payload) : await api.post('/expenses', payload);
    setSaving(false);

    if (!res.ok) {
      if (res.isNetworkError && !editingId) {
        const queued = await enqueueOfflineRecord('expense', payload);
        Alert.alert('Saved Offline', queued.message);
        if (queued.ok) resetForm();
        return;
      }
      return Alert.alert('Error', res.message || 'Unable to save expense.');
    }

    Alert.alert('Success', editingId ? 'Expense updated.' : 'Expense saved.');
    resetForm();
    loadExpenses();
  };

  const handleEdit = (ex) => {
    setEditingId(ex.id);
    setForm({
      expense_date: ex.expense_date,
      category: ex.category,
      amount: String(ex.amount),
      payment_mode: ex.payment_mode || 'cash',
      description: ex.description || '',
    });
  };

  const handleDelete = (ex) => {
    if (isDemo) return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    Alert.alert('Delete Expense', 'Delete this expense entry?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete',
        style: 'destructive',
        onPress: async () => {
          const res = await api.del(`/expenses/${ex.id}`);
          if (!res.ok) return Alert.alert('Error', res.message);
          loadExpenses();
        },
      },
    ]);
  };

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <Header title="Expenses" subtitle={`Total: ${formatINR(totalInr)}`} />
      <ScrollView
        contentContainerStyle={styles.body}
        refreshControl={<RefreshControl refreshing={loading} onRefresh={loadExpenses} colors={[THEME.colors.green700]} />}
        keyboardShouldPersistTaps="handled"
      >
        <View style={styles.card}>
          <View style={styles.cardHead}>
            <Text style={styles.cardTitle}>{editingId ? `Edit Expense #${editingId}` : 'Add Farm Expense'}</Text>
            {editingId && (
              <TouchableOpacity onPress={resetForm}>
                <Text style={styles.cancelLink}>Cancel</Text>
              </TouchableOpacity>
            )}
          </View>

          {isDemo && <Text style={styles.demoNote}>{APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE}</Text>}

          <Text style={styles.label}>Category *</Text>
          <View style={styles.chipWrap}>
            {EXPENSE_CATEGORIES.map((cat) => (
              <TouchableOpacity
                key={cat.code}
                disabled={isDemo}
                style={[styles.chip, form.category === cat.code && styles.chipActive]}
                onPress={() => setForm((p) => ({ ...p, category: cat.code }))}
              >
                <Text style={[styles.chipText, form.category === cat.code && styles.chipTextActive]}>{cat.label}</Text>
              </TouchableOpacity>
            ))}
          </View>

          <View style={styles.twoCol}>
            <View style={{ flex: 1 }}>
              <Text style={styles.label}>Date (YYYY-MM-DD)</Text>
              <TextInput style={styles.input} editable={!isDemo} value={form.expense_date} onChangeText={(v) => setForm((p) => ({ ...p, expense_date: v }))} />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={styles.label}>Amount (₹) *</Text>
              <TextInput style={styles.input} editable={!isDemo} keyboardType="decimal-pad" placeholder="1500" value={form.amount} onChangeText={(v) => setForm((p) => ({ ...p, amount: v }))} />
            </View>
          </View>

          <Text style={styles.label}>Payment Mode</Text>
          <View style={styles.chipWrap}>
            {PAYMENT_MODES.map((m) => (
              <TouchableOpacity
                key={m.code}
                disabled={isDemo}
                style={[styles.chip, form.payment_mode === m.code && styles.chipActive]}
                onPress={() => setForm((p) => ({ ...p, payment_mode: m.code }))}
              >
                <Text style={[styles.chipText, form.payment_mode === m.code && styles.chipTextActive]}>{m.label}</Text>
              </TouchableOpacity>
            ))}
          </View>

          <Text style={styles.label}>Description</Text>
          <TextInput style={styles.input} editable={!isDemo} placeholder="e.g., 4 bags cattle feed" value={form.description} onChangeText={(v) => setForm((p) => ({ ...p, description: v }))} />

          <TouchableOpacity
            style={[styles.primaryBtn, (isDemo || saving) && { opacity: 0.55 }]}
            disabled={isDemo || saving}
            onPress={handleSave}
          >
            <Text style={styles.primaryBtnText}>{saving ? 'Saving...' : editingId ? 'Update Expense' : 'Save Expense'}</Text>
          </TouchableOpacity>
        </View>

        <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginBottom: 12 }}>
          <TouchableOpacity style={[styles.chip, filterCat === '' && styles.chipActive, { marginRight: 6 }]} onPress={() => setFilterCat('')}>
            <Text style={[styles.chipText, filterCat === '' && styles.chipTextActive]}>All</Text>
          </TouchableOpacity>
          {EXPENSE_CATEGORIES.map((c) => (
            <TouchableOpacity
              key={c.code}
              style={[styles.chip, filterCat === c.code && styles.chipActive, { marginRight: 6 }]}
              onPress={() => setFilterCat(c.code)}
            >
              <Text style={[styles.chipText, filterCat === c.code && styles.chipTextActive]}>{c.label}</Text>
            </TouchableOpacity>
          ))}
        </ScrollView>

        {loading ? (
          <LoadingIndicator message="Loading expenses..." />
        ) : expenses.length === 0 ? (
          <Text style={styles.empty}>No expenses found.</Text>
        ) : (
          expenses.map((ex) => (
            <ExpenseCard key={ex.id} expense={ex} isDemo={isDemo} onEdit={handleEdit} onDelete={handleDelete} />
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
  demoNote: { backgroundColor: THEME.colors.amber50, color: THEME.colors.amber700, padding: 10, borderRadius: 8, fontSize: 12, marginBottom: 10 },
  label: { fontSize: 12, fontWeight: '700', color: THEME.colors.slate700, marginBottom: 6, marginTop: 10 },
  input: { borderWidth: 1, borderColor: THEME.colors.slate300, borderRadius: 8, paddingHorizontal: 12, paddingVertical: 10, fontSize: 15, backgroundColor: THEME.colors.white },
  twoCol: { flexDirection: 'row', gap: 10 },
  chipWrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { paddingHorizontal: 12, paddingVertical: 7, borderRadius: 99, borderWidth: 1, borderColor: THEME.colors.slate300, backgroundColor: THEME.colors.white },
  chipActive: { backgroundColor: THEME.colors.green700, borderColor: THEME.colors.green700 },
  chipText: { fontSize: 12, fontWeight: '700', color: THEME.colors.slate700 },
  chipTextActive: { color: THEME.colors.white },
  primaryBtn: { marginTop: 16, backgroundColor: THEME.colors.green700, paddingVertical: 14, borderRadius: 8, alignItems: 'center' },
  primaryBtnText: { color: THEME.colors.white, fontSize: 15, fontWeight: '700' },
  empty: { textAlign: 'center', color: THEME.colors.slate500, paddingVertical: 20 },
});
