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

export default function LoginScreen({ navigation }) {
  const { login, demoLogin } = useAuth();
  const [mobile, setMobile] = useState('');
  const [password, setPassword] = useState('');
  const [loading, setLoading] = useState(false);
  const [demoLoading, setDemoLoading] = useState(false);
  const [errorMsg, setErrorMsg] = useState('');
  const [needsVerify, setNeedsVerify] = useState(false);

  const handleLogin = async () => {
    setErrorMsg('');
    setNeedsVerify(false);
    if (!mobile.trim() || !password) {
      setErrorMsg('Please enter your mobile number and password.');
      return;
    }

    setLoading(true);
    const res = await login(mobile.trim(), password);
    setLoading(false);

    if (!res.ok) {
      setErrorMsg(res.message || 'Login failed.');
      if (res.status === 403 && res.errors && res.errors.email_verification === 'pending') {
        setNeedsVerify(true);
      }
    }
  };

  const handleDemoLogin = async () => {
    setErrorMsg('');
    setDemoLoading(true);
    const res = await demoLogin();
    setDemoLoading(false);
    if (!res.ok) {
      setErrorMsg(res.message || 'Demo login is unavailable right now.');
    }
  };

  return (
    <SafeAreaView style={styles.safe}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
          <Text style={styles.brand}>DairyMitra</Text>
          <Text style={styles.heading}>Farmer Login</Text>
          <Text style={styles.lead}>Sign in with your mobile number and password.</Text>

          {errorMsg ? (
            <View style={styles.errorBox}>
              <Text style={styles.errorText}>{errorMsg}</Text>
              {needsVerify && (
                <TouchableOpacity
                  style={styles.verifyLinkBtn}
                  onPress={() => navigation.navigate('VerifyEmail', { email: '' })}
                >
                  <Text style={styles.verifyLinkText}>Verify Email OTP Now →</Text>
                </TouchableOpacity>
              )}
            </View>
          ) : null}

          <View style={styles.card}>
            <Text style={styles.label}>Mobile Number *</Text>
            <TextInput
              style={styles.input}
              placeholder="10-digit Indian mobile number"
              keyboardType="phone-pad"
              value={mobile}
              onChangeText={setMobile}
              maxLength={15}
            />

            <Text style={styles.label}>Password *</Text>
            <TextInput
              style={styles.input}
              placeholder="Enter your password"
              secureTextEntry
              value={password}
              onChangeText={setPassword}
            />

            <View style={styles.linkRow}>
              <TouchableOpacity onPress={() => navigation.navigate('ForgotPassword')}>
                <Text style={styles.linkText}>Forgot Password?</Text>
              </TouchableOpacity>
              <TouchableOpacity onPress={() => navigation.navigate('Register')}>
                <Text style={styles.linkText}>Register Free</Text>
              </TouchableOpacity>
            </View>

            <TouchableOpacity
              style={[styles.primaryBtn, loading && { opacity: 0.6 }]}
              disabled={loading}
              onPress={handleLogin}
            >
              <Text style={styles.primaryBtnText}>{loading ? 'Signing in...' : 'Login'}</Text>
            </TouchableOpacity>

            <View style={styles.dividerRow}>
              <View style={styles.dividerLine} />
              <Text style={styles.dividerText}>OR</Text>
              <View style={styles.dividerLine} />
            </View>

            <View style={styles.demoBox}>
              <Text style={styles.demoHeading}>Explore DairyMitra</Text>
              <Text style={styles.demoDesc}>
                Want to explore DairyMitra before creating an account? Try our demo account and experience the main features.
              </Text>
              <TouchableOpacity
                style={[styles.demoBtn, demoLoading && { opacity: 0.6 }]}
                disabled={demoLoading}
                onPress={handleDemoLogin}
              >
                <Text style={styles.demoBtnText}>
                  {demoLoading ? 'Starting Demo...' : 'Continue with Demo Account'}
                </Text>
              </TouchableOpacity>
            </View>
          </View>

          <TouchableOpacity style={styles.configLink} onPress={() => navigation.navigate('ServerConfig')}>
            <Text style={styles.configLinkText}>Server / LAN IP Settings</Text>
          </TouchableOpacity>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: THEME.colors.green50 },
  container: { padding: 20 },
  brand: { fontSize: 18, fontWeight: '900', color: THEME.colors.green700, textAlign: 'center', marginBottom: 4 },
  heading: { fontSize: 24, fontWeight: '800', color: THEME.colors.green950, textAlign: 'center' },
  lead: { fontSize: 14, color: THEME.colors.slate600, textAlign: 'center', marginBottom: 18 },
  card: {
    backgroundColor: THEME.colors.white,
    borderRadius: THEME.radius.lg,
    borderWidth: 1,
    borderColor: THEME.colors.slate200,
    padding: 18,
  },
  errorBox: {
    backgroundColor: THEME.colors.red50,
    borderColor: THEME.colors.red100,
    borderWidth: 1,
    borderRadius: THEME.radius.sm,
    padding: 12,
    marginBottom: 14,
  },
  errorText: { color: THEME.colors.red700, fontSize: 13, fontWeight: '600' },
  verifyLinkBtn: { marginTop: 8 },
  verifyLinkText: { color: THEME.colors.green700, fontWeight: '700', fontSize: 13 },
  label: { fontSize: 13, fontWeight: '700', color: THEME.colors.slate700, marginBottom: 6, marginTop: 8 },
  input: {
    borderWidth: 1,
    borderColor: THEME.colors.slate300,
    borderRadius: THEME.radius.sm,
    paddingHorizontal: 14,
    paddingVertical: 12,
    fontSize: 15,
    backgroundColor: THEME.colors.white,
    color: THEME.colors.slate900,
  },
  linkRow: { flexDirection: 'row', justifyContent: 'space-between', marginVertical: 14 },
  linkText: { color: THEME.colors.green700, fontWeight: '700', fontSize: 13 },
  primaryBtn: {
    backgroundColor: THEME.colors.green700,
    paddingVertical: 14,
    borderRadius: THEME.radius.sm,
    alignItems: 'center',
  },
  primaryBtnText: { color: THEME.colors.white, fontSize: 16, fontWeight: '700' },
  dividerRow: { flexDirection: 'row', alignItems: 'center', marginVertical: 18 },
  dividerLine: { flex: 1, height: 1, backgroundColor: THEME.colors.slate200 },
  dividerText: { marginHorizontal: 10, fontSize: 12, fontWeight: '700', color: THEME.colors.slate500 },
  demoBox: {
    backgroundColor: THEME.colors.green50,
    borderWidth: 1,
    borderColor: THEME.colors.green100,
    borderRadius: THEME.radius.md,
    padding: 14,
  },
  demoHeading: { fontSize: 16, fontWeight: '800', color: THEME.colors.green900, marginBottom: 4 },
  demoDesc: { fontSize: 13, color: THEME.colors.slate600, marginBottom: 12, lineHeight: 19 },
  demoBtn: {
    backgroundColor: THEME.colors.white,
    borderWidth: 1.5,
    borderColor: THEME.colors.green700,
    paddingVertical: 13,
    borderRadius: THEME.radius.sm,
    alignItems: 'center',
  },
  demoBtnText: { color: THEME.colors.green800, fontSize: 15, fontWeight: '700' },
  configLink: { alignItems: 'center', marginTop: 16, padding: 8 },
  configLinkText: { fontSize: 13, color: THEME.colors.slate600, textDecorationLine: 'underline' },
});
