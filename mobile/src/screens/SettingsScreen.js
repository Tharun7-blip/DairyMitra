import React, { useEffect, useState } from 'react';
import {
  Alert,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import Header from '../components/Header';
import { API_ENVIRONMENTS, THEME } from '../constants/config';
import { api } from '../services/api';
import { useAuth } from '../services/auth';
import { storage } from '../services/storage';
import { useSync } from '../services/sync';

export default function SettingsScreen({ navigation }) {
  const { isAuthenticated, isDemo, user, logout } = useAuth();
  const { isOnline, pendingItems, isSyncing, syncNow } = useSync();

  const [apiUrl, setApiUrl] = useState('');
  const [testing, setTesting] = useState(false);
  const [healthResult, setHealthResult] = useState('');

  useEffect(() => {
    storage.getApiBaseUrl().then(setApiUrl);
  }, []);

  const applyPreset = async (url) => {
    const saved = await storage.setApiBaseUrl(url);
    setApiUrl(saved);
    setHealthResult('');
  };

  const handleSaveUrl = async () => {
    if (!apiUrl.trim().startsWith('http://') && !apiUrl.trim().startsWith('https://')) {
      Alert.alert('Invalid URL', 'API Base URL must start with http:// or https://');
      return;
    }
    const saved = await storage.setApiBaseUrl(apiUrl);
    setApiUrl(saved);
    Alert.alert('Saved', `API Base URL updated to:\n${saved}`);
  };

  const handleTestConnection = async () => {
    setTesting(true);
    setHealthResult('');
    await storage.setApiBaseUrl(apiUrl);
    const res = await api.get('/health', { skipAuth: true, ignoreUnauthorized: true });
    setTesting(false);
    if (res.ok) {
      setHealthResult(`Connected! Service: ${res.data.service} · DB: ${res.data.database}`);
    } else {
      setHealthResult(`Failed: ${res.message}`);
    }
  };

  const handleSyncNow = async () => {
    const result = await syncNow();
    Alert.alert('Sync Complete', `Synced: ${result.synced}, Pending/Failed: ${result.failed}`);
  };

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <Header
        title="Settings"
        subtitle={isAuthenticated && user ? user.full_name : 'API & Offline Sync'}
        onBack={() => navigation.goBack()}
      />

      <ScrollView contentContainerStyle={styles.body} keyboardShouldPersistTaps="handled">
        {isAuthenticated && (
          <View style={styles.card}>
            <Text style={styles.cardTitle}>Account Navigation</Text>
            <TouchableOpacity style={styles.menuRow} onPress={() => navigation.navigate('Profile')}>
              <Text style={styles.menuText}>My Profile &amp; Email Verification</Text>
              <Text style={styles.arrow}>→</Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.menuRow} onPress={() => navigation.navigate('Subscription')}>
              <Text style={styles.menuText}>Subscription Plans &amp; Payments</Text>
              <Text style={styles.arrow}>→</Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.menuRow} onPress={() => navigation.navigate('Notifications')}>
              <Text style={styles.menuText}>Notifications &amp; Alerts</Text>
              <Text style={styles.arrow}>→</Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.menuRow} onPress={() => navigation.navigate('ScanSlip')}>
              <Text style={styles.menuText}>Premium OCR Slip Scanner</Text>
              <Text style={styles.arrow}>→</Text>
            </TouchableOpacity>
          </View>
        )}

        {/* API Server Configuration (Emulator / Physical Phone LAN IPv4 / Production) */}
        <View style={styles.card}>
          <Text style={styles.cardTitle}>Backend API Configuration</Text>
          <Text style={styles.helpText}>
            For physical Android phones on Wi-Fi, replace YOUR_PC_LAN_IPV4 with your computer's IPv4 address from Windows `ipconfig` (never use localhost on a phone).
          </Text>

          <View style={styles.presetRow}>
            <TouchableOpacity style={styles.presetBtn} onPress={() => applyPreset(API_ENVIRONMENTS.emulator)}>
              <Text style={styles.presetText}>Android Emulator</Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.presetBtn} onPress={() => applyPreset(API_ENVIRONMENTS.physical_device)}>
              <Text style={styles.presetText}>Physical Phone Template</Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.presetBtn} onPress={() => applyPreset(API_ENVIRONMENTS.production)}>
              <Text style={styles.presetText}>Production</Text>
            </TouchableOpacity>
          </View>

          <Text style={styles.label}>Active API Base URL</Text>
          <TextInput
            style={styles.input}
            autoCapitalize="none"
            autoCorrect={false}
            value={apiUrl}
            onChangeText={setApiUrl}
          />

          <View style={styles.actionRow}>
            <TouchableOpacity style={styles.primaryBtn} onPress={handleSaveUrl}>
              <Text style={styles.primaryBtnText}>Save URL</Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.outlineBtn} disabled={testing} onPress={handleTestConnection}>
              <Text style={styles.outlineBtnText}>{testing ? 'Testing...' : 'Test /health'}</Text>
            </TouchableOpacity>
          </View>

          {healthResult ? <Text style={styles.healthBox}>{healthResult}</Text> : null}
        </View>

        {/* Offline Synchronization Status */}
        {isAuthenticated && (
          <View style={styles.card}>
            <Text style={styles.cardTitle}>Offline Synchronization</Text>
            <Text style={styles.helpText}>
              Network: {isOnline ? 'Online' : 'Offline'} · Pending Records: {pendingItems.length}
            </Text>

            {pendingItems.map((item) => (
              <View key={item.clientUuid} style={styles.queueItem}>
                <Text style={styles.queueTitle}>
                  {item.entityType} ({item.status})
                </Text>
                <Text style={styles.queueSub}>
                  Attempts: {item.attempts || 0} {item.lastError ? `· ${item.lastError}` : ''}
                </Text>
              </View>
            ))}

            <TouchableOpacity
              style={[styles.primaryBtn, (isDemo || isSyncing || pendingItems.length === 0) && { opacity: 0.5 }]}
              disabled={isDemo || isSyncing || pendingItems.length === 0}
              onPress={handleSyncNow}
            >
              <Text style={styles.primaryBtnText}>
                {isSyncing ? 'Synchronizing...' : 'Sync Pending Records Now'}
              </Text>
            </TouchableOpacity>
          </View>
        )}

        {isAuthenticated && (
          <TouchableOpacity style={styles.logoutBtn} onPress={logout}>
            <Text style={styles.logoutText}>{isDemo ? 'Exit Demo Account' : 'Sign Out'}</Text>
          </TouchableOpacity>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: THEME.colors.slate50 },
  body: { padding: 14, paddingBottom: 36 },
  card: { backgroundColor: THEME.colors.white, borderRadius: 12, borderWidth: 1, borderColor: THEME.colors.slate200, padding: 16, marginBottom: 14 },
  cardTitle: { fontSize: 16, fontWeight: '800', color: THEME.colors.slate900, marginBottom: 8 },
  menuRow: { flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 13, borderBottomWidth: 1, borderBottomColor: THEME.colors.slate100 },
  menuText: { fontSize: 14, fontWeight: '600', color: THEME.colors.slate900 },
  arrow: { fontSize: 16, color: THEME.colors.green700, fontWeight: '800' },
  helpText: { fontSize: 12, color: THEME.colors.slate600, marginBottom: 10, lineHeight: 18 },
  presetRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginBottom: 10 },
  presetBtn: { backgroundColor: THEME.colors.green50, borderWidth: 1, borderColor: THEME.colors.green100, paddingHorizontal: 10, paddingVertical: 7, borderRadius: 8 },
  presetText: { fontSize: 12, fontWeight: '700', color: THEME.colors.green800 },
  label: { fontSize: 12, fontWeight: '700', color: THEME.colors.slate700, marginBottom: 5 },
  input: { borderWidth: 1, borderColor: THEME.colors.slate300, borderRadius: 8, paddingHorizontal: 12, paddingVertical: 10, fontSize: 13, marginBottom: 12 },
  actionRow: { flexDirection: 'row', gap: 10 },
  primaryBtn: { flex: 1, backgroundColor: THEME.colors.green700, paddingVertical: 12, borderRadius: 8, alignItems: 'center' },
  primaryBtnText: { color: THEME.colors.white, fontWeight: '700', fontSize: 14 },
  outlineBtn: { flex: 1, borderWidth: 1.5, borderColor: THEME.colors.green700, paddingVertical: 12, borderRadius: 8, alignItems: 'center' },
  outlineBtnText: { color: THEME.colors.green800, fontWeight: '700', fontSize: 14 },
  healthBox: { marginTop: 10, padding: 10, borderRadius: 8, backgroundColor: THEME.colors.slate100, fontSize: 12, fontWeight: '600', color: THEME.colors.slate900 },
  queueItem: { paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: THEME.colors.slate100, marginBottom: 8 },
  queueTitle: { fontSize: 13, fontWeight: '700', color: THEME.colors.slate900 },
  queueSub: { fontSize: 11, color: THEME.colors.slate500 },
  logoutBtn: { backgroundColor: THEME.colors.red600, paddingVertical: 15, borderRadius: 10, alignItems: 'center', marginTop: 6 },
  logoutText: { color: THEME.colors.white, fontSize: 15, fontWeight: '800' },
});
