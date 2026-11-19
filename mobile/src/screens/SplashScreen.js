import React from 'react';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import { THEME } from '../constants/config';

export default function SplashScreen() {
  return (
    <View style={styles.container}>
      <View style={styles.logoBox}>
        <Text style={styles.logoText}>DM</Text>
      </View>
      <Text style={styles.title}>DairyMitra</Text>
      <Text style={styles.subtitle}>Smart Dairy Management for Indian Farmers</Text>
      <ActivityIndicator size="large" color={THEME.colors.white} style={{ marginTop: 28 }} />
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: THEME.colors.green700,
    alignItems: 'center',
    justifyContent: 'center',
    padding: 24,
  },
  logoBox: {
    width: 78,
    height: 78,
    borderRadius: 20,
    backgroundColor: THEME.colors.white,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 16,
  },
  logoText: {
    fontSize: 30,
    fontWeight: '900',
    color: THEME.colors.green700,
  },
  title: {
    fontSize: 30,
    fontWeight: '900',
    color: THEME.colors.white,
  },
  subtitle: {
    fontSize: 14,
    color: THEME.colors.green100,
    marginTop: 6,
    textAlign: 'center',
  },
});
