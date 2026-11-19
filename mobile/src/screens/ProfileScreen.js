import React, { useCallback, useEffect, useState } from 'react';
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
import LoadingIndicator from '../components/LoadingIndicator';
import { APP_CONSTANTS, THEME } from '../constants/config';
import { api } from '../services/api';
import { useAuth } from '../services/auth';
import { isValidEmail, isValidOtp } from '../utils/validation';

export default function ProfileScreen({ navigation }) {
  const { isDemo, refreshProfile } = useAuth();
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [profile, setProfile] = useState(null);
  const [form, setForm] = useState({
    full_name: '',
    dairy_name: '',
    village: '',
    district: '',
    state: '',
    pincode: '',
    cow_count: '0',
    buffalo_count: '0',
    default_rate_per_litre: '0',
  });
  const [newEmail, setNewEmail] = useState('');
  const [emailOtp, setEmailOtp] = useState('');
  const [awaitingEmailOtp, setAwaitingEmailOtp] = useState(false);

  const loadProfile = useCallback(async () => {
    setLoading(true);
    const res = await api.get('/farmers/profile');
    if (res.ok && res.data && res.data.user) {
      const u = res.data.user;
      setProfile(u);
      setForm({
        full_name: u.full_name || '',
        dairy_name: u.dairy_name || '',
        village: u.village || '',
        district: u.district || '',
        state: u.state || '',
        pincode: u.pincode || '',
        cow_count: String(u.cow_count || 0),
        buffalo_count: String(u.buffalo_count || 0),
        default_rate_per_litre: String(u.default_rate_per_litre || 0),
      });
      setAwaitingEmailOtp(Boolean(u.pending_email));
    }
    setLoading(false);
  }, []);

  useEffect(() => {
    loadProfile();
  }, [loadProfile]);

  const handleSaveProfile = async () => {
    if (isDemo) return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    setSaving(true);
    const res = await api.put('/farmers/profile', {
      ...form,
      cow_count: Number(form.cow_count || 0),
      buffalo_count: Number(form.buffalo_count || 0),
      default_rate_per_litre: Number(form.default_rate_per_litre || 0),
    });
    setSaving(false);

    if (!res.ok) return Alert.alert('Error', res.message || 'Unable to update profile.');
    Alert.alert('Saved', 'Your farmer profile has been updated.');
    await refreshProfile();
    loadProfile();
  };

  const handleRequestEmailChange = async () => {
    if (isDemo) return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    if (!isValidEmail(newEmail)) return Alert.alert('Validation', 'Enter a valid new email address.');
    const res = await api.post('/auth/change-email', { new_email: newEmail.trim().toLowerCase() });
    if (!res.ok) return Alert.alert('Notice', res.message || 'Unable to send OTP to new email.');
    setAwaitingEmailOtp(true);
    Alert.alert('OTP Sent', res.message);
    loadProfile();
  };

  const handleVerifyNewEmail = async () => {
    if (isDemo) return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    if (!isValidOtp(emailOtp)) return Alert.alert('Validation', 'Enter the 6-digit OTP.');
    const res = await api.post('/auth/verify-new-email', { otp: emailOtp.trim() });
    if (!res.ok) return Alert.alert('Error', res.message || 'OTP verification failed.');
    setEmailOtp('');
    setNewEmail('');
    setAwaitingEmailOtp(false);
    Alert.alert('Email Updated', res.message);
    await refreshProfile();
    loadProfile();
  };

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <Header title="My Profile" subtitle={profile ? profile.farmer_code : ''} onBack={() => navigation.goBack()} />
      <ScrollView contentContainerStyle={styles.body} keyboardShouldPersistTaps="handled">
        {loading ? (
          <LoadingIndicator message="Loading farmer profile..." />
        ) : (
          <>
            {profile && (
              <View style={styles.infoCard}>
                <Text style={styles.infoLine}>Mobile: <Text style={styles.infoBold}>{profile.mobile}</Text></Text>
                <Text style={styles.infoLine}>
                  Email: <Text style={styles.infoBold}>{profile.email || '-'}</Text>{' '}
                  ({profile.email_verified ? 'Verified' : 'Pending'})
                </Text>
                {profile.pending_email ? (
                  <Text style={styles.pendingNote}>Pending email change: {profile.pending_email}</Text>
                ) : null}
              </View>
            )}

            <View style={styles.card}>
              <Text style={styles.cardTitle}>Farmer Details</Text>
              {isDemo && <Text style={styles.demoNote}>{APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE}</Text>}

              {[
                ['Full Name *', 'full_name'],
                ['Dairy / Society Name', 'dairy_name'],
                ['Village', 'village'],
                ['District', 'district'],
                ['State', 'state'],
                ['Pincode (6 digits)', 'pincode'],
                ['Cow Count', 'cow_count'],
                ['Buffalo Count', 'buffalo_count'],
                ['Default Rate (₹/L)', 'default_rate_per_litre'],
              ].map(([label, key]) => (
                <View key={key}>
                  <Text style={styles.label}>{label}</Text>
                  <TextInput
                    style={styles.input}
                    editable={!isDemo}
                    value={form[key]}
                    onChangeText={(v) => setForm((p) => ({ ...p, [key]: v }))}
                  />
                </View>
              ))}

              <TouchableOpacity
                style={[styles.primaryBtn, (isDemo || saving) && { opacity: 0.55 }]}
                disabled={isDemo || saving}
                onPress={handleSaveProfile}
              >
                <Text style={styles.primaryBtnText}>{saving ? 'Saving...' : 'Save Profile'}</Text>
              </TouchableOpacity>
            </View>

            <View style={styles.card}>
              <Text style={styles.cardTitle}>Change Email (OTP Verified)</Text>
              <Text style={styles.subText}>
                Your existing verified email remains active until the new address is confirmed via 6-digit OTP.
              </Text>

              <Text style={styles.label}>New Email Address</Text>
              <TextInput
                style={styles.input}
                editable={!isDemo}
                keyboardType="email-address"
                autoCapitalize="none"
                placeholder="new.email@example.com"
                value={newEmail}
                onChangeText={setNewEmail}
              />

              <TouchableOpacity
                style={[styles.outlineBtn, isDemo && { opacity: 0.5 }]}
                disabled={isDemo}
                onPress={handleRequestEmailChange}
              >
                <Text style={styles.outlineBtnText}>Send OTP to New Email</Text>
              </TouchableOpacity>

              {awaitingEmailOtp && (
                <View style={{ marginTop: 14 }}>
                  <Text style={styles.label}>6-Digit Verification OTP</Text>
                  <TextInput
                    style={styles.input}
                    editable={!isDemo}
                    keyboardType="number-pad"
                    maxLength={6}
                    placeholder="000000"
                    value={emailOtp}
                    onChangeText={setEmailOtp}
                  />
                  <TouchableOpacity
                    style={[styles.primaryBtn, isDemo && { opacity: 0.5 }]}
                    disabled={isDemo}
                    onPress={handleVerifyNewEmail}
                  >
                    <Text style={styles.primaryBtnText}>Verify &amp; Update Email</Text>
                  </TouchableOpacity>
                </View>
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
  infoCard: { backgroundColor: THEME.colors.green50, borderWidth: 1, borderColor: THEME.colors.green100, borderRadius: 12, padding: 14, marginBottom: 14 },
  infoLine: { fontSize: 13, color: THEME.colors.slate700, marginBottom: 4 },
  infoBold: { fontWeight: '800', color: THEME.colors.green950 },
  pendingNote: { marginTop: 4, fontSize: 12, fontWeight: '700', color: THEME.colors.amber700 },
  card: { backgroundColor: THEME.colors.white, borderRadius: 12, borderWidth: 1, borderColor: THEME.colors.slate200, padding: 16, marginBottom: 14 },
  cardTitle: { fontSize: 16, fontWeight: '800', color: THEME.colors.slate900, marginBottom: 6 },
  subText: { fontSize: 12, color: THEME.colors.slate500, marginBottom: 10 },
  demoNote: { backgroundColor: THEME.colors.amber50, color: THEME.colors.amber700, padding: 10, borderRadius: 8, fontSize: 12, marginBottom: 10 },
  label: { fontSize: 12, fontWeight: '700', color: THEME.colors.slate700, marginTop: 8, marginBottom: 4 },
  input: { borderWidth: 1, borderColor: THEME.colors.slate300, borderRadius: 8, paddingHorizontal: 12, paddingVertical: 10, fontSize: 15, backgroundColor: THEME.colors.white },
  primaryBtn: { marginTop: 16, backgroundColor: THEME.colors.green700, paddingVertical: 14, borderRadius: 8, alignItems: 'center' },
  primaryBtnText: { color: THEME.colors.white, fontSize: 15, fontWeight: '700' },
  outlineBtn: { marginTop: 12, borderWidth: 1.5, borderColor: THEME.colors.green700, paddingVertical: 12, borderRadius: 8, alignItems: 'center' },
  outlineBtnText: { color: THEME.colors.green800, fontWeight: '700', fontSize: 14 },
});
