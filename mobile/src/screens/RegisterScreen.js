import React, { useState } from 'react';
import {
  KeyboardAvoidingView,
  Platform,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { THEME } from '../constants/config';
import { useAuth } from '../services/auth';
import { isStrongPassword, isValidEmail, isValidIndianMobile } from '../utils/validation';

export default function RegisterScreen({ navigation }) {
  const { register } = useAuth();
  const [form, setForm] = useState({
    full_name: '',
    mobile: '',
    email: '',
    password: '',
    confirm_password: '',
    village: '',
    district: '',
    state: '',
  });
  const [loading, setLoading] = useState(false);
  const [errorMsg, setErrorMsg] = useState('');

  const update = (k, v) => setForm((prev) => ({ ...prev, [k]: v }));

  const handleRegister = async () => {
    setErrorMsg('');
    if (form.full_name.trim().length < 2) return setErrorMsg('Please enter your full name.');
    if (!isValidIndianMobile(form.mobile)) return setErrorMsg('Please enter a valid 10-digit Indian mobile number.');
    if (!isValidEmail(form.email)) return setErrorMsg('Please enter a valid email address.');
    if (!isStrongPassword(form.password)) {
      return setErrorMsg('Password must be at least 8 characters and include letters and numbers.');
    }
    if (form.password !== form.confirm_password) return setErrorMsg('Passwords do not match.');

    setLoading(true);
    const res = await register({
      ...form,
      full_name: form.full_name.trim(),
      mobile: form.mobile.trim(),
      email: form.email.trim().toLowerCase(),
    });
    setLoading(false);

    if (!res.ok) {
      const firstErr = res.errors && Object.values(res.errors)[0];
      setErrorMsg(firstErr ? `${res.message}: ${firstErr}` : res.message);
      return;
    }

    navigation.replace('VerifyEmail', {
      email: form.email.trim().toLowerCase(),
      maskedEmail: res.data.masked_email || form.email.trim().toLowerCase(),
      otpSent: Boolean(res.data.otp_sent),
      otpDeliveryError: res.data.otp_delivery_error || '',
      expiresInSeconds: res.data.expires_in_seconds || 300,
      cooldownSeconds: res.data.resend_cooldown_seconds || 60,
    });
  };

  return (
    <SafeAreaView style={styles.safe}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
          <Text style={styles.heading}>Create Free Account</Text>
          <Text style={styles.lead}>Register to manage your milk records, free manual slips, and farm expenses.</Text>

          {errorMsg ? (
            <View style={styles.errorBox}>
              <Text style={styles.errorText}>{errorMsg}</Text>
            </View>
          ) : null}

          <View style={styles.card}>
            <Text style={styles.label}>Full Name *</Text>
            <TextInput style={styles.input} placeholder="e.g., Ramesh Patil" value={form.full_name} onChangeText={(v) => update('full_name', v)} />

            <Text style={styles.label}>Mobile Number *</Text>
            <TextInput style={styles.input} placeholder="10-digit Indian mobile" keyboardType="phone-pad" value={form.mobile} onChangeText={(v) => update('mobile', v)} />

            <Text style={styles.label}>Email Address *</Text>
            <TextInput style={styles.input} placeholder="farmer@example.com" keyboardType="email-address" autoCapitalize="none" value={form.email} onChangeText={(v) => update('email', v)} />

            <Text style={styles.label}>Password *</Text>
            <TextInput style={styles.input} placeholder="Min 8 chars (letters + numbers)" secureTextEntry value={form.password} onChangeText={(v) => update('password', v)} />

            <Text style={styles.label}>Confirm Password *</Text>
            <TextInput style={styles.input} placeholder="Re-enter password" secureTextEntry value={form.confirm_password} onChangeText={(v) => update('confirm_password', v)} />

            <Text style={styles.label}>Village (Optional)</Text>
            <TextInput style={styles.input} placeholder="e.g., Baramati" value={form.village} onChangeText={(v) => update('village', v)} />

            <Text style={styles.label}>District (Optional)</Text>
            <TextInput style={styles.input} placeholder="e.g., Pune" value={form.district} onChangeText={(v) => update('district', v)} />

            <Text style={styles.label}>State (Optional)</Text>
            <TextInput style={styles.input} placeholder="e.g., Maharashtra" value={form.state} onChangeText={(v) => update('state', v)} />

            <TouchableOpacity
              style={[styles.primaryBtn, loading && { opacity: 0.6 }]}
              disabled={loading}
              onPress={handleRegister}
            >
              <Text style={styles.primaryBtnText}>{loading ? 'Creating Account...' : 'Create Free Account'}</Text>
            </TouchableOpacity>
          </View>

          <TouchableOpacity style={styles.footerLink} onPress={() => navigation.navigate('Login')}>
            <Text style={styles.footerText}>
              Already registered? <Text style={styles.footerBold}>Login</Text>
            </Text>
          </TouchableOpacity>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: THEME.colors.green50 },
  container: { padding: 20 },
  heading: { fontSize: 24, fontWeight: '800', color: THEME.colors.green950, textAlign: 'center' },
  lead: { fontSize: 13, color: THEME.colors.slate600, textAlign: 'center', marginBottom: 16, marginTop: 4 },
  errorBox: {
    backgroundColor: THEME.colors.red50,
    borderWidth: 1,
    borderColor: THEME.colors.red100,
    borderRadius: THEME.radius.sm,
    padding: 12,
    marginBottom: 14,
  },
  errorText: { color: THEME.colors.red700, fontSize: 13, fontWeight: '600' },
  card: {
    backgroundColor: THEME.colors.white,
    borderRadius: THEME.radius.lg,
    borderWidth: 1,
    borderColor: THEME.colors.slate200,
    padding: 18,
  },
  label: { fontSize: 13, fontWeight: '700', color: THEME.colors.slate700, marginBottom: 5, marginTop: 10 },
  input: {
    borderWidth: 1,
    borderColor: THEME.colors.slate300,
    borderRadius: THEME.radius.sm,
    paddingHorizontal: 13,
    paddingVertical: 11,
    fontSize: 15,
    color: THEME.colors.slate900,
    backgroundColor: THEME.colors.white,
  },
  primaryBtn: {
    marginTop: 20,
    backgroundColor: THEME.colors.green700,
    paddingVertical: 15,
    borderRadius: THEME.radius.sm,
    alignItems: 'center',
  },
  primaryBtnText: { color: THEME.colors.white, fontSize: 16, fontWeight: '700' },
  footerLink: { alignItems: 'center', marginTop: 16, padding: 8 },
  footerText: { color: THEME.colors.slate600, fontSize: 14 },
  footerBold: { color: THEME.colors.green700, fontWeight: '800' },
});
