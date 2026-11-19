import React, { useEffect, useState } from 'react';
import { ScrollView, StyleSheet, Text, TextInput, TouchableOpacity, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { THEME } from '../constants/config';
import { useAuth } from '../services/auth';
import { isValidEmail, isValidOtp } from '../utils/validation';

export default function ForgotPasswordScreen({ navigation }) {
  const { forgotPassword, verifyResetOtp } = useAuth();
  const [step, setStep] = useState(1);
  const [email, setEmail] = useState('');
  const [maskedEmail, setMaskedEmail] = useState('');
  const [otp, setOtp] = useState('');
  const [cooldown, setCooldown] = useState(0);
  const [loading, setLoading] = useState(false);
  const [banner, setBanner] = useState({ type: '', text: '' });

  useEffect(() => {
    const id = setInterval(() => setCooldown((c) => (c > 0 ? c - 1 : 0)), 1000);
    return () => clearInterval(id);
  }, []);

  const handleSendOtp = async () => {
    setBanner({ type: '', text: '' });
    if (!isValidEmail(email)) {
      setBanner({ type: 'error', text: 'Please enter a valid registered email address.' });
      return;
    }

    setLoading(true);
    const res = await forgotPassword(email.trim().toLowerCase());
    setLoading(false);

    if (!res.ok) {
      if (res.errors && res.errors.retry_after) setCooldown(Number(res.errors.retry_after));
      setBanner({ type: res.status === 503 ? 'warning' : 'error', text: res.message });
      return;
    }

    setMaskedEmail(res.data.masked_email || email.trim());
    setCooldown(res.data.resend_cooldown_seconds || 60);
    setStep(2);
    setBanner({ type: 'success', text: res.message });
  };

  const handleVerifyOtp = async () => {
    setBanner({ type: '', text: '' });
    if (!isValidOtp(otp)) {
      setBanner({ type: 'error', text: 'Please enter the 6-digit recovery OTP.' });
      return;
    }

    setLoading(true);
    const res = await verifyResetOtp(email.trim().toLowerCase(), otp.trim());
    setLoading(false);

    if (!res.ok) {
      setBanner({ type: 'error', text: res.message || 'Invalid or expired OTP.' });
      return;
    }

    navigation.replace('ResetPassword', {
      email: email.trim().toLowerCase(),
      resetToken: res.data.reset_token,
    });
  };

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
        <Text style={styles.heading}>Password Recovery</Text>
        <Text style={styles.lead}>Reset your DairyMitra password using Email OTP verification.</Text>

        {banner.text ? (
          <View
            style={[
              styles.banner,
              banner.type === 'success'
                ? styles.bannerSuccess
                : banner.type === 'warning'
                  ? styles.bannerWarn
                  : styles.bannerErr,
            ]}
          >
            <Text style={styles.bannerText}>{banner.text}</Text>
          </View>
        ) : null}

        <View style={styles.card}>
          {step === 1 ? (
            <>
              <Text style={styles.label}>Registered Email Address *</Text>
              <TextInput
                style={styles.input}
                placeholder="farmer@example.com"
                keyboardType="email-address"
                autoCapitalize="none"
                value={email}
                onChangeText={setEmail}
              />
              <TouchableOpacity
                style={[styles.primaryBtn, loading && { opacity: 0.6 }]}
                disabled={loading}
                onPress={handleSendOtp}
              >
                <Text style={styles.primaryBtnText}>{loading ? 'Sending...' : 'Send Recovery OTP'}</Text>
              </TouchableOpacity>
            </>
          ) : (
            <>
              <Text style={styles.maskedInfo}>Recovery OTP sent for: {maskedEmail}</Text>
              <Text style={styles.label}>6-Digit Recovery OTP *</Text>
              <TextInput
                style={styles.otpInput}
                placeholder="000000"
                keyboardType="number-pad"
                maxLength={6}
                value={otp}
                onChangeText={setOtp}
              />
              <TouchableOpacity
                style={[styles.primaryBtn, loading && { opacity: 0.6 }]}
                disabled={loading}
                onPress={handleVerifyOtp}
              >
                <Text style={styles.primaryBtnText}>{loading ? 'Verifying...' : 'Verify OTP & Continue'}</Text>
              </TouchableOpacity>
              <View style={styles.rowBtns}>
                <TouchableOpacity
                  style={[styles.smallBtn, cooldown > 0 && { opacity: 0.5 }]}
                  disabled={cooldown > 0 || loading}
                  onPress={handleSendOtp}
                >
                  <Text style={styles.smallBtnText}>
                    {cooldown > 0 ? `Resend (${cooldown}s)` : 'Resend OTP'}
                  </Text>
                </TouchableOpacity>
                <TouchableOpacity style={styles.smallBtn} onPress={() => setStep(1)}>
                  <Text style={styles.smallBtnText}>Change Email</Text>
                </TouchableOpacity>
              </View>
            </>
          )}
        </View>

        <TouchableOpacity style={styles.backLink} onPress={() => navigation.navigate('Login')}>
          <Text style={styles.backText}>← Back to Login</Text>
        </TouchableOpacity>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: THEME.colors.green50 },
  container: { padding: 20 },
  heading: { fontSize: 24, fontWeight: '800', color: THEME.colors.green950, textAlign: 'center' },
  lead: { fontSize: 13, color: THEME.colors.slate600, textAlign: 'center', marginBottom: 16, marginTop: 4 },
  banner: { padding: 12, borderRadius: THEME.radius.sm, borderWidth: 1, marginBottom: 14 },
  bannerSuccess: { backgroundColor: THEME.colors.green50, borderColor: THEME.colors.green100 },
  bannerWarn: { backgroundColor: THEME.colors.amber50, borderColor: THEME.colors.amber100 },
  bannerErr: { backgroundColor: THEME.colors.red50, borderColor: THEME.colors.red100 },
  bannerText: { fontSize: 13, fontWeight: '600', color: THEME.colors.slate900 },
  card: {
    backgroundColor: THEME.colors.white,
    borderRadius: THEME.radius.lg,
    borderWidth: 1,
    borderColor: THEME.colors.slate200,
    padding: 18,
  },
  maskedInfo: { fontSize: 13, fontWeight: '700', color: THEME.colors.green800, marginBottom: 10 },
  label: { fontSize: 13, fontWeight: '700', color: THEME.colors.slate700, marginBottom: 6 },
  input: {
    borderWidth: 1,
    borderColor: THEME.colors.slate300,
    borderRadius: THEME.radius.sm,
    paddingHorizontal: 13,
    paddingVertical: 12,
    fontSize: 15,
    marginBottom: 16,
  },
  otpInput: {
    borderWidth: 1.5,
    borderColor: THEME.colors.green600,
    borderRadius: THEME.radius.sm,
    paddingVertical: 14,
    fontSize: 26,
    fontWeight: '800',
    letterSpacing: 10,
    textAlign: 'center',
    marginBottom: 16,
  },
  primaryBtn: {
    backgroundColor: THEME.colors.green700,
    paddingVertical: 14,
    borderRadius: THEME.radius.sm,
    alignItems: 'center',
  },
  primaryBtnText: { color: THEME.colors.white, fontSize: 16, fontWeight: '700' },
  rowBtns: { flexDirection: 'row', justifyContent: 'space-between', marginTop: 12, gap: 10 },
  smallBtn: {
    flex: 1,
    borderWidth: 1,
    borderColor: THEME.colors.slate300,
    paddingVertical: 10,
    borderRadius: THEME.radius.sm,
    alignItems: 'center',
  },
  smallBtnText: { fontSize: 13, fontWeight: '700', color: THEME.colors.slate700 },
  backLink: { alignItems: 'center', marginTop: 18, padding: 8 },
  backText: { color: THEME.colors.green700, fontWeight: '700', fontSize: 14 },
});
