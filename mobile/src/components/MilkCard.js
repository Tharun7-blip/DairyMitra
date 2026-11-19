import React from 'react';
import { StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { THEME } from '../constants/config';
import { formatINR, formatIndianDate, formatLitres } from '../utils/formatting';

export default function MilkCard({ record, isDemo, onEdit, onDelete }) {
  const isMorning = record.session === 'morning';

  return (
    <View style={styles.card}>
      <View style={styles.topRow}>
        <View style={styles.dateRow}>
          <Text style={styles.dateText}>{formatIndianDate(record.record_date || record.slip_date)}</Text>
          <View style={[styles.badge, isMorning ? styles.badgeMorning : styles.badgeEvening]}>
            <Text style={[styles.badgeText, isMorning ? styles.morningText : styles.eveningText]}>
              {String(record.session || '').toUpperCase()}
            </Text>
          </View>
          {record.entry_type ? (
            <View style={styles.typeBadge}>
              <Text style={styles.typeText}>{String(record.entry_type).toUpperCase()}</Text>
            </View>
          ) : null}
        </View>
        <Text style={styles.amountText}>{formatINR(record.total_amount)}</Text>
      </View>

      <View style={styles.metricsRow}>
        <Text style={styles.metric}>Qty: <Text style={styles.metricVal}>{formatLitres(record.quantity_litres)}</Text></Text>
        <Text style={styles.metric}>Rate: <Text style={styles.metricVal}>{formatINR(record.rate_per_litre)}/L</Text></Text>
        <Text style={styles.metric}>
          Fat/SNF:{' '}
          <Text style={styles.metricVal}>
            {record.fat_percentage != null ? `${Number(record.fat_percentage).toFixed(1)}%` : '-'} /{' '}
            {record.snf_percentage != null ? `${Number(record.snf_percentage).toFixed(1)}%` : '-'}
          </Text>
        </Text>
      </View>

      {record.notes ? <Text style={styles.notes}>{record.notes}</Text> : null}

      {(onEdit || onDelete) && (
        <View style={styles.actions}>
          {onEdit && (
            <TouchableOpacity
              style={[styles.btnOutline, isDemo && styles.btnDisabled]}
              disabled={isDemo}
              onPress={() => onEdit(record)}
            >
              <Text style={styles.btnOutlineText}>Edit</Text>
            </TouchableOpacity>
          )}
          {onDelete && (
            <TouchableOpacity
              style={[styles.btnDanger, isDemo && styles.btnDisabled]}
              disabled={isDemo}
              onPress={() => onDelete(record)}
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
    marginBottom: 8,
  },
  dateRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    flexWrap: 'wrap',
  },
  dateText: {
    fontSize: 14,
    fontWeight: '700',
    color: THEME.colors.slate900,
  },
  badge: {
    paddingHorizontal: 8,
    paddingVertical: 2,
    borderRadius: 99,
  },
  badgeMorning: {
    backgroundColor: THEME.colors.green100,
  },
  badgeEvening: {
    backgroundColor: THEME.colors.blue50,
  },
  badgeText: {
    fontSize: 10,
    fontWeight: '800',
  },
  morningText: {
    color: THEME.colors.green800,
  },
  eveningText: {
    color: THEME.colors.blue700,
  },
  typeBadge: {
    backgroundColor: THEME.colors.amber100,
    paddingHorizontal: 7,
    paddingVertical: 2,
    borderRadius: 99,
  },
  typeText: {
    fontSize: 10,
    fontWeight: '700',
    color: THEME.colors.amber700,
  },
  amountText: {
    fontSize: 16,
    fontWeight: '800',
    color: THEME.colors.green800,
  },
  metricsRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 12,
  },
  metric: {
    fontSize: 13,
    color: THEME.colors.slate600,
  },
  metricVal: {
    fontWeight: '700',
    color: THEME.colors.slate900,
  },
  notes: {
    marginTop: 6,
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
