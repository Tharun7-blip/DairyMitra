import React, { useState } from 'react';
import { Alert, ScrollView, StyleSheet, Text, TextInput, TouchableOpacity, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { THEME } from '../constants/config';
import { useAuth } from '../services/auth';
import { isStrongPassword } from '../utils/validation';

export default function ResetPasswordScreen({ navigation, route }) {
  const { email = '', resetToken = '' } = route.params || {};
  const { resetPassword } = useAuth();
  const [newPassword, setNewPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [loading, setLoading] = useState(false);
  const [errorMsg, setErrorMsg] = useState('');

  const handleReset = async () => {
    setErrorMsg('');
    if (!email || !resetToken) {
      setErrorMsg('Password reset authorization is missing. Please restart Forgot Password.');
      return;
    }
    if (!isStrongPassword(newPassword)) {
      setErrorMsg('New password must be at least 8 characters and include letters and numbers.');
      return;
    }
    if (newPassword !== confirmPassword) {
      setErrorMsg('Confirm password does not match.');
      return;
    }

    setLoading(true);
    const res = await resetPassword(email, resetToken, newPassword, confirmPassword);
    setLoading(false);

    if (!res.ok) {
      setErrorMsg(res.message || 'Password reset failed.');
      return;
    }

    Alert.alert('Password Updated', 'Your password was updated and previous sessions were signed out. Please log in.', [
      { text: 'Login', onPress: () => navigation.replace('Login') },
    ]);
  };

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
        <Text style={styles.heading}>Create New Password</Text>
        <Text style={styles.lead}>Choose a strong new password for your DairyMitra account.</Text>

        {errorMsg ? (
          <View style={styles.errorBox}>
            <Text style={styles.errorText}>{errorMsg}</Text>
          </View>
        ) : null}

        <View style={styles.card}>
          <Text style={styles.label}>New Password *</Text>
          <TextInput
            style={styles.input}
            placeholder="Min 8 chars, letters + numbers"
            secureTextEntry
            value={newPassword}
            onChangeText={setNewPassword}
          />

          <Text style={styles.label}>Confirm New Password *</Text>
          <TextInput
            style={styles.input}
            placeholder="Re-enter new password"
            secureTextEntry
            value={confirmPassword}
            onChangeText={setConfirmPassword}
          />

          <TouchableOpacity
            style={[styles.primaryBtn, loading && { opacity: 0.6 }]}
            disabled={loading}
            onPress={handleReset}
          >
            <Text style={styles.primaryBtnText}>{loading ? 'Updating...' : 'Update Password'}</Text>
          </TouchableOpacity>
        </View>
      </ScrollView>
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
  label: { fontSize: 13, fontWeight: '700', color: THEME.colors.slate700, marginBottom: 6, marginTop: 8 },
  input: {
    borderWidth: 1,
    borderColor: THEME.colors.slate300,
    borderRadius: THEME.radius.sm,
    paddingHorizontal: 13,
    paddingVertical: 12,
    fontSize: 15,
    marginBottom: 8,
  },
  primaryBtn: {
    marginTop: 14,
    backgroundColor: THEME.colors.green700,
    paddingVertical: 14,
    borderRadius: THEME.radius.sm,
    alignItems: 'center',
  },
  primaryBtnText: { color: THEME.colors.white, fontSize: 16, fontWeight: '700' },
});
