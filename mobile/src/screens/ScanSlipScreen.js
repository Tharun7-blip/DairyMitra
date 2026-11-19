import * as ImagePicker from 'expo-image-picker';
import React, { useState } from 'react';
import {
  Alert,
  Image,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import Header from '../components/Header';
import { APP_CONSTANTS, THEME } from '../constants/config';
import { api } from '../services/api';
import { useAuth } from '../services/auth';
import { todayISO } from '../utils/formatting';

export default function ScanSlipScreen({ navigation }) {
  const { isDemo, isPremium } = useAuth();
  const [imageAsset, setImageAsset] = useState(null);
  const [scanning, setScanning] = useState(false);
  const [errorMsg, setErrorMsg] = useState('');
  const [extracted, setExtracted] = useState(null);
  const [rawText, setRawText] = useState('');

  const pickImage = async (fromCamera) => {
    setErrorMsg('');
    if (isDemo) {
      Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
      return;
    }

    const perm = fromCamera
      ? await ImagePicker.requestCameraPermissionsAsync()
      : await ImagePicker.requestMediaLibraryPermissionsAsync();

    if (!perm.granted) {
      Alert.alert('Permission Needed', 'Please allow camera/gallery access to select a milk slip image.');
      return;
    }

    const result = fromCamera
      ? await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.8 })
      : await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.8 });

    if (!result.canceled && result.assets && result.assets[0]) {
      setImageAsset(result.assets[0]);
      setExtracted(null);
      setRawText('');
    }
  };

  const handleScan = async () => {
    setErrorMsg('');
    if (isDemo) return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    if (!imageAsset) return setErrorMsg('Please capture or choose a milk slip photo first.');

    const fd = new FormData();
    fd.append('slip_image', {
      uri: imageAsset.uri,
      name: imageAsset.fileName || 'milk_slip.jpg',
      type: imageAsset.mimeType || 'image/jpeg',
    });

    setScanning(true);
    const res = await api.post('/slips/ocr', fd);
    setScanning(false);

    if (!res.ok) {
      setErrorMsg(res.message || 'OCR scanning could not be completed.');
      setExtracted(null);
      return;
    }

    const ex = res.data.extracted || {};
    setRawText(res.data.raw_text || '');
    setExtracted({
      slip_date: ex.date || todayISO(),
      session: ex.session || 'morning',
      quantity_litres: ex.quantity_litres ? String(ex.quantity_litres) : '',
      fat_percentage: ex.fat_percentage ? String(ex.fat_percentage) : '',
      snf_percentage: ex.snf_percentage ? String(ex.snf_percentage) : '',
      rate_per_litre: ex.rate_per_litre ? String(ex.rate_per_litre) : '',
    });
  };

  const handleSaveVerified = async () => {
    if (!extracted) return;
    const res = await api.post('/slips/manual', {
      ...extracted,
      quantity_litres: Number(extracted.quantity_litres),
      rate_per_litre: Number(extracted.rate_per_litre),
      fat_percentage: extracted.fat_percentage !== '' ? Number(extracted.fat_percentage) : null,
      snf_percentage: extracted.snf_percentage !== '' ? Number(extracted.snf_percentage) : null,
      notes: 'Verified from OCR slip scan',
    });
    if (!res.ok) return Alert.alert('Error', res.message);
    Alert.alert('Saved', 'Verified milk slip saved successfully.');
    setExtracted(null);
    setImageAsset(null);
  };

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <Header title="OCR Slip Scanning" subtitle="Premium automated slip reader" onBack={() => navigation.goBack()} />

      <ScrollView contentContainerStyle={styles.body}>
        {(!isPremium || isDemo) && (
          <View style={styles.premiumBanner}>
            <Text style={styles.premiumTitle}>PREMIUM FEATURE</Text>
            <Text style={styles.premiumText}>
              {isDemo
                ? `${APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE} OCR scanning requires a Premium farmer account.`
                : 'Automated OCR slip scanning requires an active Premium plan (verified on the backend). Manual milk slip entry remains 100% FREE.'}
            </Text>
            <View style={styles.bannerBtns}>
              <TouchableOpacity style={styles.bannerBtnPrimary} onPress={() => navigation.navigate('Subscription')}>
                <Text style={styles.bannerBtnPrimaryText}>View Premium Plans</Text>
              </TouchableOpacity>
              <TouchableOpacity style={styles.bannerBtnOutline} onPress={() => navigation.navigate('SlipsTab')}>
                <Text style={styles.bannerBtnOutlineText}>Use Free Manual Entry</Text>
              </TouchableOpacity>
            </View>
          </View>
        )}

        {errorMsg ? (
          <View style={styles.errBox}>
            <Text style={styles.errText}>{errorMsg}</Text>
          </View>
        ) : null}

        <View style={styles.card}>
          <Text style={styles.cardTitle}>Capture or Upload Slip Image</Text>
          <View style={styles.pickerRow}>
            <TouchableOpacity style={[styles.pickBtn, isDemo && { opacity: 0.5 }]} disabled={isDemo} onPress={() => pickImage(true)}>
              <Text style={styles.pickBtnText}>Open Camera</Text>
            </TouchableOpacity>
            <TouchableOpacity style={[styles.pickBtn, isDemo && { opacity: 0.5 }]} disabled={isDemo} onPress={() => pickImage(false)}>
              <Text style={styles.pickBtnText}>Choose Gallery</Text>
            </TouchableOpacity>
          </View>

          {imageAsset ? <Image source={{ uri: imageAsset.uri }} style={styles.preview} resizeMode="contain" /> : null}

          <TouchableOpacity
            style={[styles.primaryBtn, (isDemo || scanning || !imageAsset) && { opacity: 0.55 }]}
            disabled={isDemo || scanning || !imageAsset}
            onPress={handleScan}
          >
            <Text style={styles.primaryBtnText}>{scanning ? 'Scanning Slip...' : 'Extract Details via OCR'}</Text>
          </TouchableOpacity>
        </View>

        {extracted && (
          <View style={styles.card}>
            <Text style={styles.cardTitle}>Verify &amp; Correct Extracted Values</Text>
            {rawText ? <Text style={styles.rawText}>{rawText}</Text> : null}

            <Text style={styles.label}>Date (YYYY-MM-DD)</Text>
            <TextInput style={styles.input} value={extracted.slip_date} onChangeText={(v) => setExtracted((p) => ({ ...p, slip_date: v }))} />
            <Text style={styles.label}>Quantity (L)</Text>
            <TextInput style={styles.input} keyboardType="decimal-pad" value={extracted.quantity_litres} onChangeText={(v) => setExtracted((p) => ({ ...p, quantity_litres: v }))} />
            <Text style={styles.label}>Rate (₹/L)</Text>
            <TextInput style={styles.input} keyboardType="decimal-pad" value={extracted.rate_per_litre} onChangeText={(v) => setExtracted((p) => ({ ...p, rate_per_litre: v }))} />
            <Text style={styles.label}>Fat %</Text>
            <TextInput style={styles.input} keyboardType="decimal-pad" value={extracted.fat_percentage} onChangeText={(v) => setExtracted((p) => ({ ...p, fat_percentage: v }))} />
            <Text style={styles.label}>SNF %</Text>
            <TextInput style={styles.input} keyboardType="decimal-pad" value={extracted.snf_percentage} onChangeText={(v) => setExtracted((p) => ({ ...p, snf_percentage: v }))} />

            <TouchableOpacity style={styles.primaryBtn} onPress={handleSaveVerified}>
              <Text style={styles.primaryBtnText}>Save Verified Record</Text>
            </TouchableOpacity>
          </View>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: THEME.colors.slate50 },
  body: { padding: 14, paddingBottom: 32 },
  premiumBanner: {
    backgroundColor: THEME.colors.amber50,
    borderWidth: 1,
    borderColor: THEME.colors.amber100,
    borderRadius: THEME.radius.md,
    padding: 14,
    marginBottom: 14,
  },
  premiumTitle: { fontSize: 12, fontWeight: '900', color: THEME.colors.amber700, marginBottom: 4 },
  premiumText: { fontSize: 13, color: THEME.colors.slate700, lineHeight: 19, marginBottom: 12 },
  bannerBtns: { flexDirection: 'row', gap: 10 },
  bannerBtnPrimary: { flex: 1, backgroundColor: THEME.colors.amber600, paddingVertical: 10, borderRadius: 8, alignItems: 'center' },
  bannerBtnPrimaryText: { color: THEME.colors.white, fontWeight: '700', fontSize: 13 },
  bannerBtnOutline: { flex: 1, backgroundColor: THEME.colors.white, borderWidth: 1, borderColor: THEME.colors.green700, paddingVertical: 10, borderRadius: 8, alignItems: 'center' },
  bannerBtnOutlineText: { color: THEME.colors.green800, fontWeight: '700', fontSize: 13 },
  errBox: { backgroundColor: THEME.colors.red50, borderWidth: 1, borderColor: THEME.colors.red100, padding: 12, borderRadius: 8, marginBottom: 12 },
  errText: { color: THEME.colors.red700, fontSize: 13, fontWeight: '600' },
  card: {
    backgroundColor: THEME.colors.white,
    borderRadius: THEME.radius.md,
    borderWidth: 1,
    borderColor: THEME.colors.slate200,
    padding: 16,
    marginBottom: 16,
  },
  cardTitle: { fontSize: 16, fontWeight: '800', color: THEME.colors.slate900, marginBottom: 12 },
  pickerRow: { flexDirection: 'row', gap: 10, marginBottom: 14 },
  pickBtn: { flex: 1, borderWidth: 1.5, borderColor: THEME.colors.green700, paddingVertical: 12, borderRadius: 8, alignItems: 'center' },
  pickBtnText: { color: THEME.colors.green800, fontWeight: '700' },
  preview: { width: '100%', height: 220, borderRadius: 8, marginBottom: 14, backgroundColor: THEME.colors.slate100 },
  primaryBtn: { backgroundColor: THEME.colors.green700, paddingVertical: 14, borderRadius: 8, alignItems: 'center', marginTop: 8 },
  primaryBtnText: { color: THEME.colors.white, fontSize: 15, fontWeight: '700' },
  rawText: { backgroundColor: THEME.colors.slate100, padding: 10, borderRadius: 8, fontSize: 12, marginBottom: 10 },
  label: { fontSize: 12, fontWeight: '700', color: THEME.colors.slate700, marginTop: 8, marginBottom: 4 },
  input: { borderWidth: 1, borderColor: THEME.colors.slate300, borderRadius: 8, paddingHorizontal: 12, paddingVertical: 10, fontSize: 15 },
});
