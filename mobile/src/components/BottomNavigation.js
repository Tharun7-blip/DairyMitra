import { Ionicons } from '@expo/vector-icons';
import React from 'react';
import { StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { THEME } from '../constants/config';

const TABS = [
  { name: 'DashboardTab', label: 'Home', icon: 'home-outline', activeIcon: 'home' },
  { name: 'MilkTab', label: 'Milk', icon: 'water-outline', activeIcon: 'water' },
  { name: 'SlipsTab', label: 'Slips', icon: 'receipt-outline', activeIcon: 'receipt' },
  { name: 'ExpensesTab', label: 'Expenses', icon: 'wallet-outline', activeIcon: 'wallet' },
  { name: 'ReportsTab', label: 'Reports', icon: 'bar-chart-outline', activeIcon: 'bar-chart' },
];

export default function BottomNavigation({ state, navigation }) {
  return (
    <View style={styles.container}>
      {state.routes.map((route, index) => {
        const isFocused = state.index === index;
        const tabMeta = TABS.find((t) => t.name === route.name) || {
          label: route.name,
          icon: 'ellipse-outline',
          activeIcon: 'ellipse',
        };

        const onPress = () => {
          const event = navigation.emit({
            type: 'tabPress',
            target: route.key,
            canPreventDefault: true,
          });
          if (!isFocused && !event.defaultPrevented) {
            navigation.navigate(route.name);
          }
        };

        return (
          <TouchableOpacity
            key={route.key}
            accessibilityRole="button"
            accessibilityState={isFocused ? { selected: true } : {}}
            onPress={onPress}
            style={styles.tabItem}
          >
            <Ionicons
              name={isFocused ? tabMeta.activeIcon : tabMeta.icon}
              size={22}
              color={isFocused ? THEME.colors.green700 : THEME.colors.slate500}
            />
            <Text style={[styles.label, isFocused && styles.labelActive]}>{tabMeta.label}</Text>
          </TouchableOpacity>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    flexDirection: 'row',
    backgroundColor: THEME.colors.white,
    borderTopWidth: 1,
    borderTopColor: THEME.colors.slate200,
    paddingBottom: 8,
    paddingTop: 8,
    elevation: 6,
  },
  tabItem: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    minHeight: 48,
  },
  label: {
    fontSize: 11,
    marginTop: 3,
    color: THEME.colors.slate500,
    fontWeight: '600',
  },
  labelActive: {
    color: THEME.colors.green700,
    fontWeight: '800',
  },
});
