import React, { useState } from 'react';
import { Alert, ScrollView, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { THEME } from '../constants/config';
import { useAuth } from '../services/auth';

export default function WelcomeScreen({ navigation }) {
  const { demoLogin } = useAuth();
  const [demoLoading, setDemoLoading] = useState(false);

  const handleDemo = async () => {
    setDemoLoading(true);
    const res = await demoLogin();
    setDemoLoading(false);
    if (!res.ok) {
      Alert.alert('Demo Unavailable', res.message || 'Unable to start demo session.');
    }
  };

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.container}>
        <View style={styles.badgeBox}>
          <Text style={styles.badgeText}>Built for Indian Dairy Farmers</Text>
        </View>

        <View style={styles.logoMark}>
          <Text style={styles.logoMarkText}>DM</Text>
        </View>

        <Text style={styles.title}>Welcome to DairyMitra</Text>
        <Text style={styles.desc}>
          Record morning and evening milk in litres, enter dairy slips manually for free, track farm expenses in ₹, and monitor monthly profit — even when offline.
        </Text>

        <View style={styles.featureBox}>
          <Text style={styles.featureItem}>✓ Free manual milk slip entry forever</Text>
          <Text style={styles.featureItem}>✓ Instant ₹ calculations &amp; Fat / SNF tracking</Text>
          <Text style={styles.featureItem}>✓ Offline entry with automatic sync</Text>
          <Text style={styles.featureItem}>✓ Premium OCR slip scanning available</Text>
        </View>

        <TouchableOpacity style={styles.primaryBtn} onPress={() => navigation.navigate('Register')}>
          <Text style={styles.primaryBtnText}>Create Free Farmer Account</Text>
        </TouchableOpacity>

        <TouchableOpacity style={styles.secondaryBtn} onPress={() => navigation.navigate('Login')}>
          <Text style={styles.secondaryBtnText}>Login with Mobile &amp; Password</Text>
        </TouchableOpacity>

        <View style={styles.demoCard}>
          <Text style={styles.demoTitle}>Explore DairyMitra First</Text>
          <Text style={styles.demoDesc}>
            Try our read-only demo account with realistic Indian dairy records before signing up.
          </Text>
          <TouchableOpacity
            style={[styles.demoBtn, demoLoading && { opacity: 0.6 }]}
            disabled={demoLoading}
            onPress={handleDemo}
          >
            <Text style={styles.demoBtnText}>
              {demoLoading ? 'Opening Demo...' : 'Continue with Demo Account'}
            </Text>
          </TouchableOpacity>
        </View>

        <TouchableOpacity style={styles.serverLink} onPress={() => navigation.navigate('ServerConfig')}>
          <Text style={styles.serverLinkText}>Configure Local Server / Wi-Fi IP Address</Text>
        </TouchableOpacity>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: THEME.colors.green50 },
  container: { padding: 24, alignItems: 'center' },
  badgeBox: {
    backgroundColor: THEME.colors.green100,
    paddingHorizontal: 14,
    paddingVertical: 6,
    borderRadius: 99,
    marginBottom: 18,
  },
  badgeText: { color: THEME.colors.green900, fontWeight: '700', fontSize: 12 },
  logoMark: {
    width: 68,
    height: 68,
    borderRadius: 18,
    backgroundColor: THEME.colors.green700,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 14,
  },
  logoMarkText: { color: THEME.colors.white, fontSize: 26, fontWeight: '900' },
  title: { fontSize: 26, fontWeight: '900', color: THEME.colors.green950, textAlign: 'center' },
  desc: {
    fontSize: 15,
    color: THEME.colors.slate600,
    textAlign: 'center',
    marginTop: 10,
    marginBottom: 20,
    lineHeight: 22,
  },
  featureBox: {
    width: '100%',
    backgroundColor: THEME.colors.white,
    borderRadius: THEME.radius.md,
    borderWidth: 1,
    borderColor: THEME.colors.green100,
    padding: 16,
    marginBottom: 20,
    gap: 8,
  },
  featureItem: { fontSize: 14, color: THEME.colors.slate700, fontWeight: '600' },
  primaryBtn: {
    width: '100%',
    backgroundColor: THEME.colors.green700,
    paddingVertical: 15,
    borderRadius: THEME.radius.md,
    alignItems: 'center',
    marginBottom: 12,
  },
  primaryBtnText: { color: THEME.colors.white, fontSize: 16, fontWeight: '700' },
  secondaryBtn: {
    width: '100%',
    backgroundColor: THEME.colors.white,
    borderWidth: 1.5,
    borderColor: THEME.colors.green700,
    paddingVertical: 14,
    borderRadius: THEME.radius.md,
    alignItems: 'center',
    marginBottom: 18,
  },
  secondaryBtnText: { color: THEME.colors.green800, fontSize: 15, fontWeight: '700' },
  demoCard: {
    width: '100%',
    backgroundColor: THEME.colors.amber50,
    borderWidth: 1,
    borderColor: THEME.colors.amber100,
    borderRadius: THEME.radius.md,
    padding: 16,
  },
  demoTitle: { fontSize: 16, fontWeight: '800', color: THEME.colors.green900, marginBottom: 4 },
  demoDesc: { fontSize: 13, color: THEME.colors.slate700, marginBottom: 12 },
  demoBtn: {
    backgroundColor: THEME.colors.amber600,
    paddingVertical: 13,
    borderRadius: THEME.radius.sm,
    alignItems: 'center',
  },
  demoBtnText: { color: THEME.colors.white, fontSize: 15, fontWeight: '700' },
  serverLink: { marginTop: 18, padding: 8 },
  serverLinkText: { color: THEME.colors.green700, fontSize: 13, fontWeight: '600', textDecorationLine: 'underline' },
});
