import React, { useEffect, useState } from 'react';
import { Alert, ScrollView, StyleSheet, Text, TextInput, TouchableOpacity, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { THEME } from '../constants/config';
import { useAuth } from '../services/auth';
import { isValidEmail, isValidOtp } from '../utils/validation';

export default function VerifyEmailScreen({ navigation, route }) {
  const params = route.params || {};
  const { verifyEmail, resendEmailOtp } = useAuth();

  const [email, setEmail] = useState(params.email || '');
  const [maskedEmail, setMaskedEmail] = useState(params.maskedEmail || params.email || '');
  const [showEmailEdit, setShowEmailEdit] = useState(!params.email);
  const [otp, setOtp] = useState('');
  const [expirySec, setExpirySec] = useState(params.otpSent ? params.expiresInSeconds || 300 : 0);
  const [cooldownSec, setCooldownSec] = useState(params.otpSent ? params.cooldownSeconds || 60 : 0);
  const [statusMsg, setStatusMsg] = useState(
    params.otpSent
      ? 'A 6-digit OTP was sent to your registered email address.'
      : params.otpDeliveryError || 'Enter your registered email and tap Resend OTP if you have not received a code.'
  );
  const [statusType, setStatusType] = useState(params.otpSent ? 'success' : 'warning');
  const [submitting, setSubmitting] = useState(false);
  const [resending, setResending] = useState(false);

  useEffect(() => {
    const id = setInterval(() => {
      setExpirySec((s) => (s > 0 ? s - 1 : 0));
      setCooldownSec((s) => (s > 0 ? s - 1 : 0));
    }, 1000);
    return () => clearInterval(id);
  }, []);

  const formatTimer = (sec) => {
    const m = Math.floor(sec / 60);
    const s = sec % 60;
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
  };

  const handleVerify = async () => {
    if (!isValidEmail(email)) {
      setStatusType('error');
      setStatusMsg('Please enter a valid registered email address.');
      return;
    }
    if (!isValidOtp(otp)) {
      setStatusType('error');
      setStatusMsg('Please enter the 6-digit numeric OTP.');
      return;
    }

    setSubmitting(true);
    const res = await verifyEmail(email.trim(), otp.trim());
    setSubmitting(false);

    if (!res.ok) {
      setStatusType('error');
      setStatusMsg(res.message || 'Verification failed.');
      return;
    }

    Alert.alert('Email Verified', 'Your DairyMitra account is now active! Please log in.', [
      { text: 'Go to Login', onPress: () => navigation.replace('Login') },
    ]);
  };

  const handleResend = async () => {
    if (!isValidEmail(email)) {
      setStatusType('error');
      setStatusMsg('Please enter your registered email address first.');
      return;
    }
    setResending(true);
    const res = await resendEmailOtp(email.trim());
    setResending(false);

    if (!res.ok) {
      if (res.errors && res.errors.retry_after) {
        setCooldownSec(Number(res.errors.retry_after));
      }
      setStatusType(res.status === 503 ? 'warning' : 'error');
      setStatusMsg(res.message || 'Unable to resend OTP.');
      return;
    }

    setMaskedEmail(res.data.masked_email || email);
    setExpirySec(res.data.expires_in_seconds || 300);
    setCooldownSec(res.data.resend_cooldown_seconds || 60);
    setStatusType('success');
    setStatusMsg(res.message || 'A new 6-digit OTP has been sent to your email.');
  };

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
        <Text style={styles.heading}>Email OTP Verification</Text>
        <Text style={styles.lead}>Verify your email to activate your DairyMitra account.</Text>

        {maskedEmail ? (
          <View style={styles.maskedBox}>
            <Text style={styles.maskedLabel}>Verification Email</Text>
            <Text style={styles.maskedVal}>{maskedEmail}</Text>
            <TouchableOpacity onPress={() => setShowEmailEdit((v) => !v)}>
              <Text style={styles.changeLink}>{showEmailEdit ? 'Hide email input' : 'Change email'}</Text>
            </TouchableOpacity>
          </View>
        ) : null}

        {statusMsg ? (
          <View
            style={[
              styles.alertBox,
              statusType === 'success'
                ? styles.alertSuccess
                : statusType === 'warning'
                  ? styles.alertWarn
                  : styles.alertErr,
            ]}
          >
            <Text style={styles.alertText}>{statusMsg}</Text>
          </View>
        ) : null}

        <View style={styles.timerBar}>
          <Text style={styles.timerText}>OTP Expires: {expirySec > 0 ? formatTimer(expirySec) : 'Expired'}</Text>
          <Text style={styles.timerText}>
            {cooldownSec > 0 ? `Resend in ${cooldownSec}s` : 'Resend ready'}
          </Text>
        </View>

        <View style={styles.card}>
          {showEmailEdit && (
            <>
              <Text style={styles.label}>Registered Email Address</Text>
              <TextInput
                style={styles.input}
                placeholder="farmer@example.com"
                keyboardType="email-address"
                autoCapitalize="none"
                value={email}
                onChangeText={setEmail}
              />
            </>
          )}

          <Text style={styles.label}>Enter 6-Digit OTP</Text>
          <TextInput
            style={styles.otpInput}
            placeholder="000000"
            keyboardType="number-pad"
            maxLength={6}
            value={otp}
            onChangeText={setOtp}
          />

          <TouchableOpacity
            style={[styles.primaryBtn, submitting && { opacity: 0.6 }]}
            disabled={submitting}
            onPress={handleVerify}
          >
            <Text style={styles.primaryBtnText}>{submitting ? 'Verifying...' : 'Verify Email'}</Text>
          </TouchableOpacity>

          <TouchableOpacity
            style={[styles.outlineBtn, (cooldownSec > 0 || resending) && { opacity: 0.5 }]}
            disabled={cooldownSec > 0 || resending}
            onPress={handleResend}
          >
            <Text style={styles.outlineBtnText}>
              {resending ? 'Sending...' : cooldownSec > 0 ? `Resend OTP (${cooldownSec}s)` : 'Resend OTP'}
            </Text>
          </TouchableOpacity>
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
  maskedBox: {
    backgroundColor: THEME.colors.white,
    borderWidth: 1,
    borderColor: THEME.colors.slate200,
    borderRadius: THEME.radius.md,
    padding: 12,
    marginBottom: 12,
    alignItems: 'center',
  },
  maskedLabel: { fontSize: 12, color: THEME.colors.slate500 },
  maskedVal: { fontSize: 15, fontWeight: '800', color: THEME.colors.slate900, marginVertical: 4 },
  changeLink: { fontSize: 13, fontWeight: '700', color: THEME.colors.green700 },
  alertBox: { padding: 12, borderRadius: THEME.radius.sm, borderWidth: 1, marginBottom: 12 },
  alertSuccess: { backgroundColor: THEME.colors.green50, borderColor: THEME.colors.green100 },
  alertWarn: { backgroundColor: THEME.colors.amber50, borderColor: THEME.colors.amber100 },
  alertErr: { backgroundColor: THEME.colors.red50, borderColor: THEME.colors.red100 },
  alertText: { fontSize: 13, color: THEME.colors.slate900, fontWeight: '600' },
  timerBar: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    backgroundColor: THEME.colors.green100,
    paddingHorizontal: 14,
    paddingVertical: 10,
    borderRadius: THEME.radius.sm,
    marginBottom: 14,
  },
  timerText: { fontSize: 12, fontWeight: '700', color: THEME.colors.green900 },
  card: {
    backgroundColor: THEME.colors.white,
    borderRadius: THEME.radius.lg,
    borderWidth: 1,
    borderColor: THEME.colors.slate200,
    padding: 18,
  },
  label: { fontSize: 13, fontWeight: '700', color: THEME.colors.slate700, marginBottom: 6, marginTop: 6 },
  input: {
    borderWidth: 1,
    borderColor: THEME.colors.slate300,
    borderRadius: THEME.radius.sm,
    paddingHorizontal: 13,
    paddingVertical: 11,
    fontSize: 15,
    marginBottom: 10,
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
    color: THEME.colors.green950,
    marginBottom: 16,
  },
  primaryBtn: {
    backgroundColor: THEME.colors.green700,
    paddingVertical: 14,
    borderRadius: THEME.radius.sm,
    alignItems: 'center',
    marginBottom: 10,
  },
  primaryBtnText: { color: THEME.colors.white, fontSize: 16, fontWeight: '700' },
  outlineBtn: {
    borderWidth: 1.5,
    borderColor: THEME.colors.slate300,
    paddingVertical: 13,
    borderRadius: THEME.radius.sm,
    alignItems: 'center',
  },
  outlineBtnText: { color: THEME.colors.slate700, fontSize: 14, fontWeight: '700' },
  backLink: { alignItems: 'center', marginTop: 18, padding: 8 },
  backText: { color: THEME.colors.green700, fontWeight: '700', fontSize: 14 },
});
