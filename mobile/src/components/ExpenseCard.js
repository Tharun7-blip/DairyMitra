import React from 'react';
import { StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { THEME } from '../constants/config';
import { formatINR, formatIndianDate } from '../utils/formatting';

export default function ExpenseCard({ expense, isDemo, onEdit, onDelete }) {
  return (
    <View style={styles.card}>
      <View style={styles.topRow}>
        <View style={styles.leftRow}>
          <View style={styles.catBadge}>
            <Text style={styles.catText}>{expense.category_label || expense.category}</Text>
          </View>
          <Text style={styles.dateText}>{formatIndianDate(expense.expense_date)}</Text>
        </View>
        <Text style={styles.amountText}>{formatINR(expense.amount)}</Text>
      </View>

      {expense.description ? <Text style={styles.desc}>{expense.description}</Text> : null}
      <Text style={styles.mode}>Payment Mode: {String(expense.payment_mode || 'cash').toUpperCase()}</Text>

      {(onEdit || onDelete) && (
        <View style={styles.actions}>
          {onEdit && (
            <TouchableOpacity
              style={[styles.btnOutline, isDemo && styles.btnDisabled]}
              disabled={isDemo}
              onPress={() => onEdit(expense)}
            >
              <Text style={styles.btnOutlineText}>Edit</Text>
            </TouchableOpacity>
          )}
          {onDelete && (
            <TouchableOpacity
              style={[styles.btnDanger, isDemo && styles.btnDisabled]}
              disabled={isDemo}
              onPress={() => onDelete(expense)}
            >
              <Text style={styles.btnDangerText}>Delete</Text>
            </TouchableOpacity>
          )}
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  card: {
    backgroundColor: THEME.colors.white,
    borderRadius: THEME.radius.md,
    borderWidth: 1,
    borderColor: THEME.colors.slate200,
    padding: 14,
    marginBottom: 10,
  },
  topRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 6,
  },
  leftRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    flexWrap: 'wrap',
  },
  catBadge: {
    backgroundColor: THEME.colors.amber100,
    paddingHorizontal: 8,
    paddingVertical: 3,
    borderRadius: 99,
  },
  catText: {
    color: THEME.colors.amber700,
    fontSize: 11,
    fontWeight: '700',
  },
  dateText: {
    fontSize: 13,
    color: THEME.colors.slate600,
    fontWeight: '600',
  },
  amountText: {
    fontSize: 16,
    fontWeight: '800',
    color: THEME.colors.red700,
  },
  desc: {
    fontSize: 14,
    color: THEME.colors.slate900,
    marginBottom: 4,
  },
  mode: {
    fontSize: 12,
    color: THEME.colors.slate500,
  },
  actions: {
    flexDirection: 'row',
    gap: 10,
    marginTop: 10,
    paddingTop: 10,
    borderTopWidth: 1,
    borderTopColor: THEME.colors.slate100,
  },
  btnOutline: {
    paddingHorizontal: 14,
    paddingVertical: 7,
    borderRadius: 8,
    borderWidth: 1,
    borderColor: THEME.colors.slate300,
  },
  btnOutlineText: {
    fontSize: 13,
    fontWeight: '600',
    color: THEME.colors.slate700,
  },
  btnDanger: {
    paddingHorizontal: 14,
    paddingVertical: 7,
    borderRadius: 8,
    backgroundColor: THEME.colors.red50,
    borderWidth: 1,
    borderColor: THEME.colors.red100,
  },
  btnDangerText: {
    fontSize: 13,
    fontWeight: '600',
    color: THEME.colors.red700,
  },
  btnDisabled: {
    opacity: 0.45,
  },
});
