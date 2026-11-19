import React, { useCallback, useEffect, useState } from 'react';
import {
  Alert,
  Image,
  Linking,
  Modal,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import * as ImagePicker from 'expo-image-picker';
import Header from '../components/Header';
import LoadingIndicator from '../components/LoadingIndicator';
import { APP_CONSTANTS, THEME } from '../constants/config';
import { api } from '../services/api';
import { useAuth } from '../services/auth';
import { formatINR, formatIndianDate, formatIndianDateTime } from '../utils/formatting';

export default function SubscriptionScreen({ navigation }) {
  const { isDemo } = useAuth();
  const [plans, setPlans] = useState([]);
  const [status, setStatus] = useState(null);
  const [payments, setPayments] = useState([]);
  const [paymentRequests, setPaymentRequests] = useState([]);
  const [paymentDetails, setPaymentDetails] = useState(null);
  const [loading, setLoading] = useState(true);

  // Manual Payment Modal State
  const [modalVisible, setModalVisible] = useState(false);
  const [selectedPlan, setSelectedPlan] = useState(null);
  const [paymentMethod, setPaymentMethod] = useState('upi'); // 'upi' | 'bank_transfer'
  const [utrNumber, setUtrNumber] = useState('');
  const [screenshotAsset, setScreenshotAsset] = useState(null);
  const [submitting, setSubmitting] = useState(false);

  const loadData = useCallback(async () => {
    setLoading(true);
    const [pRes, sRes, payRes, reqRes, detRes] = await Promise.all([
      api.get('/subscriptions/plans'),
      api.get('/subscriptions/status'),
      api.get('/subscriptions/payments'),
      api.get('/subscriptions/my-payment-requests'),
      api.get('/subscriptions/payment-details'),
    ]);
    if (pRes.ok) setPlans(pRes.data.plans || []);
    if (sRes.ok) setStatus(sRes.data.subscription || null);
    if (payRes.ok) setPayments(payRes.data.payments || []);
    if (reqRes.ok) setPaymentRequests(reqRes.data.requests || []);
    if (detRes.ok) setPaymentDetails(detRes.data || null);
    setLoading(false);
  }, []);

  useEffect(() => {
    loadData();
  }, [loadData]);

  const handleUpgradeClick = (plan) => {
    if (isDemo) {
      return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    }
    setSelectedPlan(plan);
    setPaymentMethod('upi');
    setUtrNumber('');
    setScreenshotAsset(null);
    setModalVisible(true);
  };

  const handlePickScreenshot = async () => {
    const perm = await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!perm.granted) {
      return Alert.alert('Permission Needed', 'Please allow gallery access to select your payment screenshot.');
    }

    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ['images'],
      quality: 0.8,
    });

    if (!result.canceled && result.assets && result.assets[0]) {
      setScreenshotAsset(result.assets[0]);
    }
  };

  const handleOpenUpiApp = async () => {
    if (!paymentDetails || !paymentDetails.upi_id || !selectedPlan) return;
    const upiId = paymentDetails.upi_id;
    const amount = String(selectedPlan.price_inr);
    const uri = `upi://pay?pa=${encodeURIComponent(upiId)}&pn=DairyMitra&am=${encodeURIComponent(amount)}&cu=INR&tn=${encodeURIComponent(selectedPlan.name + ' Subscription')}`;
    try {
      const supported = await Linking.canOpenURL(uri);
      if (supported) {
        await Linking.openURL(uri);
      } else {
        Alert.alert('No UPI App', 'Could not open UPI app automatically. Please use the UPI ID: ' + upiId);
      }
    } catch (_) {
      Alert.alert('UPI App', 'Please pay using your UPI app (GPay/PhonePe/Paytm) to: ' + upiId);
    }
  };

  const handleSubmitManualPayment = async () => {
    if (isDemo) return Alert.alert('Demo Account', APP_CONSTANTS.DEMO_RESTRICTION_MESSAGE);
    if (!selectedPlan) return;

    const utr = (utrNumber || '').trim();
    if (!utr || utr.length < 6) {
      return Alert.alert('Invalid UTR', 'Please enter a valid UTR or Transaction Reference number (minimum 6 characters).');
    }

    if (!screenshotAsset) {
      return Alert.alert('Screenshot Required', 'Please select a screenshot of your payment receipt.');
    }

    const fd = new FormData();
    fd.append('plan_code', selectedPlan.code);
    fd.append('payment_method', paymentMethod);
    fd.append('amount', String(selectedPlan.price_inr));
    fd.append('utr_number', utr);
    fd.append('payment_screenshot', {
      uri: screenshotAsset.uri,
      name: screenshotAsset.fileName || 'payment_receipt.jpg',
      type: screenshotAsset.mimeType || 'image/jpeg',
    });

    setSubmitting(true);
    const res = await api.post('/subscriptions/manual-payment', fd);
    setSubmitting(false);

    if (!res.ok) {
      return Alert.alert('Submission Error', res.message || 'Unable to submit payment request.');
    }

    setModalVisible(false);
    Alert.alert(
      'Payment Request Submitted',
      'Your payment request has been received. Your subscription will be activated after admin verification.'
    );
    loadData();
  };

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <Header title="Subscription" subtitle="Free & Premium plans" onBack={() => navigation.goBack()} />
      <ScrollView
        contentContainerStyle={styles.body}
        refreshControl={<RefreshControl refreshing={loading} onRefresh={loadData} colors={[THEME.colors.green700]} />}
      >
        {loading ? (
          <LoadingIndicator message="Loading subscription plans..." />
        ) : (
          <>
            <View style={styles.statusCard}>
              <Text style={styles.statusLabel}>Current Plan</Text>
              <Text style={styles.statusName}>{(status && status.plan_name) || 'Free Plan'}</Text>
              <Text style={styles.statusMeta}>
                Status: {String((status && status.status) || 'active').toUpperCase()} ·{' '}
                {status && status.expiry_date ? `Valid till ${formatIndianDate(status.expiry_date)}` : 'Free forever'}
              </Text>
            </View>

            {plans.map((p) => {
              const isCurrent = status && status.plan_code === p.code;
              return (
                <View key={p.code} style={[styles.planCard, p.code === 'premium_monthly' && styles.planHighlight]}>
                  <View style={styles.planHead}>
                    <Text style={styles.planTitle}>{p.name}</Text>
                    <View style={[styles.badge, p.is_premium ? styles.badgePrem : styles.badgeFree]}>
                      <Text style={[styles.badgeText, p.is_premium ? styles.textPrem : styles.textFree]}>
                        {p.is_premium ? 'PREMIUM' : 'FREE'}
                      </Text>
                    </View>
                  </View>
                  <Text style={styles.planDesc}>{p.description}</Text>
                  <Text style={styles.planPrice}>
                    {Number(p.price_inr) === 0 ? '₹0 / forever' : `${formatINR(p.price_inr)} / ${p.duration_days} days`}
                  </Text>
                  {(p.features || []).map((f, idx) => (
                    <Text key={idx} style={styles.feature}>✓ {f}</Text>
                  ))}
                  {isCurrent ? (
                    <View style={styles.currentBtn}><Text style={styles.currentBtnText}>Active Plan</Text></View>
                  ) : p.is_premium ? (
                    <TouchableOpacity
                      style={[styles.upgradeBtn, isDemo && { opacity: 0.78 }]}
                      onPress={() => handleUpgradeClick(p)}
                    >
                      <Text style={styles.upgradeBtnText}>Upgrade to {p.name}</Text>
                    </TouchableOpacity>
                  ) : null}
                </View>
              );
            })}

            {/* My Payment Requests Section */}
            <View style={[styles.card, { marginBottom: 14 }]}>
              <Text style={styles.cardTitle}>My Payment Requests (UPI / Bank)</Text>
              {paymentRequests.length === 0 ? (
                <Text style={styles.empty}>No manual payment requests submitted yet.</Text>
              ) : (
                paymentRequests.map((req) => {
                  let badgeStyle = styles.reqPending;
                  let badgeTextStyle = styles.reqPendingText;
                  let statusLabel = 'Pending Review';

                  if (req.verification_status === 'approved') {
                    badgeStyle = styles.reqApproved;
                    badgeTextStyle = styles.reqApprovedText;
                    statusLabel = 'Approved';
                  } else if (req.verification_status === 'rejected') {
                    badgeStyle = styles.reqRejected;
                    badgeTextStyle = styles.reqRejectedText;
                    statusLabel = 'Rejected';
                  }

                  return (
                    <View key={req.id} style={styles.reqRow}>
                      <View style={{ flex: 1, marginRight: 8 }}>
                        <Text style={styles.reqPlan}>{req.plan_name || req.plan_code}</Text>
                        <Text style={styles.reqMeta}>
                          UTR: {req.utr_number} · {req.payment_method === 'bank_transfer' ? 'Bank' : 'UPI'}
                        </Text>
                        <Text style={styles.reqDate}>{formatIndianDateTime(req.created_at)}</Text>
                        {req.rejection_reason ? (
                          <Text style={styles.reqReason}>Reason: {req.rejection_reason}</Text>
                        ) : null}
                      </View>
                      <View style={{ alignItems: 'flex-end' }}>
                        <Text style={styles.reqAmt}>{formatINR(req.submitted_amount)}</Text>
                        <View style={[styles.reqBadge, badgeStyle]}>
                          <Text style={[styles.reqBadgeText, badgeTextStyle]}>{statusLabel}</Text>
                        </View>
                      </View>
                    </View>
                  );
                })
              )}
            </View>

            {/* Verified Payment Gateway History */}
            <View style={styles.card}>
              <Text style={styles.cardTitle}>Verified Payment Transactions</Text>
              {payments.length === 0 ? (
                <Text style={styles.empty}>No payment transactions recorded yet.</Text>
              ) : (
                payments.map((pay) => (
                  <View key={pay.id} style={styles.payRow}>
                    <View>
                      <Text style={styles.payTitle}>{pay.plan_name}</Text>
                      <Text style={styles.paySub}>{pay.order_id} · {pay.status}</Text>
                    </View>
                    <Text style={styles.payAmt}>{formatINR(pay.amount_inr)}</Text>
                  </View>
                ))
              )}
            </View>
          </>
        )}
      </ScrollView>

      {/* Manual Payment Modal */}
      <Modal visible={modalVisible} animationType="slide" transparent onRequestClose={() => setModalVisible(false)}>
        <View style={styles.modalOverlay}>
          <View style={styles.modalContainer}>
            <View style={styles.modalHeader}>
              <Text style={styles.modalTitle}>Upgrade Subscription</Text>
              <TouchableOpacity onPress={() => setModalVisible(false)} hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}>
                <Text style={styles.modalClose}>✕</Text>
              </TouchableOpacity>
            </View>

            <ScrollView contentContainerStyle={styles.modalScroll}>
              {selectedPlan && (
                <View style={styles.planSummaryBox}>
                  <View>
                    <Text style={styles.boxPlanName}>{selectedPlan.name}</Text>
                    <Text style={styles.boxPlanDuration}>{selectedPlan.duration_days} Days Full Access</Text>
                  </View>
                  <Text style={styles.boxPlanPrice}>{formatINR(selectedPlan.price_inr)}</Text>
                </View>
              )}

              {/* Method Selector Tabs */}
              <View style={styles.tabRow}>
                <TouchableOpacity
                  style={[styles.tabBtn, paymentMethod === 'upi' && styles.tabBtnActive]}
                  onPress={() => setPaymentMethod('upi')}
                >
                  <Text style={[styles.tabBtnText, paymentMethod === 'upi' && styles.tabBtnTextActive]}>
                    UPI Payment
                  </Text>
                </TouchableOpacity>
                <TouchableOpacity
                  style={[styles.tabBtn, paymentMethod === 'bank_transfer' && styles.tabBtnActive]}
                  onPress={() => setPaymentMethod('bank_transfer')}
                >
                  <Text style={[styles.tabBtnText, paymentMethod === 'bank_transfer' && styles.tabBtnTextActive]}>
                    Bank Transfer
                  </Text>
                </TouchableOpacity>
              </View>

              {paymentMethod === 'upi' ? (
                <View style={styles.detailsBox}>
                  {paymentDetails && paymentDetails.upi_qr_url ? (
                    <View style={styles.qrBox}>
                      <Image source={{ uri: paymentDetails.upi_qr_url }} style={styles.qrImage} resizeMode="contain" />
                      <Text style={styles.qrHint}>Scan QR to pay using any UPI app</Text>
                    </View>
                  ) : null}

                  <Text style={styles.label}>UPI ID:</Text>
                  <Text style={styles.detailValue}>{(paymentDetails && paymentDetails.upi_id) || 'dairymitra@upi'}</Text>

                  <TouchableOpacity style={styles.upiAppBtn} onPress={handleOpenUpiApp}>
                    <Text style={styles.upiAppBtnText}>Pay via Installed UPI App</Text>
                  </TouchableOpacity>
                </View>
              ) : (
                <View style={styles.detailsBox}>
                  <Text style={styles.label}>Account Holder:</Text>
                  <Text style={styles.detailValue}>{(paymentDetails && paymentDetails.account_holder_name) || 'DairyMitra Pvt Ltd'}</Text>

                  <Text style={styles.label}>Bank Name:</Text>
                  <Text style={styles.detailValue}>{(paymentDetails && paymentDetails.bank_name) || 'State Bank of India'}</Text>

                  <Text style={styles.label}>Account Number:</Text>
                  <Text style={[styles.detailValue, { fontFamily: 'monospace' }]}>{(paymentDetails && paymentDetails.account_number) || '123456789012'}</Text>

                  <Text style={styles.label}>IFSC Code:</Text>
                  <Text style={[styles.detailValue, { fontFamily: 'monospace' }]}>{(paymentDetails && paymentDetails.ifsc_code) || 'SBIN0001234'}</Text>
                </View>
              )}

              {/* Instructions */}
              <View style={styles.noticeBox}>
                <Text style={styles.noticeText}>
                  After completing your payment, upload the transaction screenshot and enter your UTR number. Your subscription will be activated after admin verification.
                </Text>
              </View>

              {/* UTR Number Input */}
              <Text style={styles.inputLabel}>UTR / Reference Number *</Text>
              <TextInput
                style={styles.input}
                placeholder="12-digit UTR or Reference ID"
                value={utrNumber}
                onChangeText={setUtrNumber}
                autoCapitalize="characters"
              />

              {/* Screenshot Picker */}
              <Text style={styles.inputLabel}>Payment Screenshot / Receipt *</Text>
              <TouchableOpacity style={styles.pickBtn} onPress={handlePickScreenshot}>
                <Text style={styles.pickBtnText}>
                  {screenshotAsset ? 'Change Screenshot' : 'Choose Receipt Screenshot'}
                </Text>
              </TouchableOpacity>

              {screenshotAsset && (
                <View style={styles.previewBox}>
                  <Image source={{ uri: screenshotAsset.uri }} style={styles.previewImage} resizeMode="cover" />
                </View>
              )}

              <TouchableOpacity
                style={[styles.submitBtn, submitting && { opacity: 0.6 }]}
                onPress={handleSubmitManualPayment}
                disabled={submitting}
              >
                <Text style={styles.submitBtnText}>
                  {submitting ? 'Submitting...' : 'Submit Payment Request'}
                </Text>
              </TouchableOpacity>
            </ScrollView>
          </View>
        </View>
      </Modal>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: THEME.colors.slate50 },
  body: { padding: 14, paddingBottom: 32 },
  statusCard: { backgroundColor: THEME.colors.green700, borderRadius: 14, padding: 18, marginBottom: 14 },
  statusLabel: { color: THEME.colors.green100, fontSize: 12, fontWeight: '700' },
  statusName: { color: THEME.colors.white, fontSize: 22, fontWeight: '900', marginVertical: 4 },
  statusMeta: { color: THEME.colors.green100, fontSize: 12 },
  planCard: { backgroundColor: THEME.colors.white, borderRadius: 14, borderWidth: 1, borderColor: THEME.colors.slate200, padding: 16, marginBottom: 14 },
  planHighlight: { borderColor: THEME.colors.green600, borderWidth: 2 },
  planHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  planTitle: { fontSize: 17, fontWeight: '800', color: THEME.colors.slate900 },
  badge: { paddingHorizontal: 9, paddingVertical: 3, borderRadius: 99 },
  badgeFree: { backgroundColor: THEME.colors.green100 },
  badgePrem: { backgroundColor: THEME.colors.amber100 },
  badgeText: { fontSize: 10, fontWeight: '800' },
  textFree: { color: THEME.colors.green800 },
  textPrem: { color: THEME.colors.amber700 },
  planDesc: { fontSize: 13, color: THEME.colors.slate600, marginTop: 6 },
  planPrice: { fontSize: 20, fontWeight: '900', color: THEME.colors.green900, marginVertical: 10 },
  feature: { fontSize: 13, color: THEME.colors.slate700, marginBottom: 5 },
  currentBtn: { marginTop: 12, backgroundColor: THEME.colors.slate100, paddingVertical: 12, borderRadius: 8, alignItems: 'center' },
  currentBtnText: { fontWeight: '700', color: THEME.colors.slate600 },
  upgradeBtn: { marginTop: 12, backgroundColor: THEME.colors.green700, paddingVertical: 13, borderRadius: 8, alignItems: 'center' },
  upgradeBtnText: { color: THEME.colors.white, fontWeight: '700', fontSize: 15 },
  card: { backgroundColor: THEME.colors.white, borderRadius: 12, borderWidth: 1, borderColor: THEME.colors.slate200, padding: 16 },
  cardTitle: { fontSize: 15, fontWeight: '800', color: THEME.colors.slate900, marginBottom: 8 },
  payRow: { flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: THEME.colors.slate100 },
  payTitle: { fontWeight: '700', color: THEME.colors.slate900 },
  paySub: { fontSize: 12, color: THEME.colors.slate500 },
  payAmt: { fontWeight: '800', color: THEME.colors.green800 },
  empty: { color: THEME.colors.slate500, fontSize: 13, textAlign: 'center', paddingVertical: 10 },

  // Payment Requests Styles
  reqRow: { flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 10, borderBottomWidth: 1, borderBottomColor: THEME.colors.slate100 },
  reqPlan: { fontWeight: '700', color: THEME.colors.slate900, fontSize: 14 },
  reqMeta: { fontSize: 12, color: THEME.colors.slate600, marginTop: 2 },
  reqDate: { fontSize: 11, color: THEME.colors.slate400, marginTop: 2 },
  reqReason: { fontSize: 11, color: '#dc2626', marginTop: 3, fontWeight: '600' },
  reqAmt: { fontWeight: '800', color: THEME.colors.green800, fontSize: 15 },
  reqBadge: { paddingHorizontal: 7, paddingVertical: 2, borderRadius: 6, marginTop: 4 },
  reqBadgeText: { fontSize: 10, fontWeight: '700' },
  reqPending: { backgroundColor: '#fef3c7' },
  reqPendingText: { color: '#92400e' },
  reqApproved: { backgroundColor: '#dcfce7' },
  reqApprovedText: { color: '#166534' },
  reqRejected: { backgroundColor: '#fee2e2' },
  reqRejectedText: { color: '#991b1b' },

  // Modal Styles
  modalOverlay: { flex: 1, backgroundColor: 'rgba(15, 23, 42, 0.6)', justifyContent: 'flex-end' },
  modalContainer: { backgroundColor: THEME.colors.white, borderTopLeftRadius: 20, borderTopRightRadius: 20, maxHeight: '90%', paddingBottom: 24 },
  modalHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', padding: 16, borderBottomWidth: 1, borderBottomColor: THEME.colors.slate200 },
  modalTitle: { fontSize: 17, fontWeight: '800', color: THEME.colors.slate900 },
  modalClose: { fontSize: 18, color: THEME.colors.slate500, padding: 4 },
  modalScroll: { padding: 16 },
  planSummaryBox: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', backgroundColor: '#f0fdf4', borderWidth: 1, borderColor: '#bbf7d0', borderRadius: 10, padding: 12, marginBottom: 14 },
  boxPlanName: { fontSize: 16, fontWeight: '800', color: '#14532d' },
  boxPlanDuration: { fontSize: 12, color: '#4b5563', marginTop: 2 },
  boxPlanPrice: { fontSize: 20, fontWeight: '900', color: '#15803d' },
  tabRow: { flexDirection: 'row', borderWidth: 1, borderColor: THEME.colors.slate200, borderRadius: 8, overflow: 'hidden', marginBottom: 14 },
  tabBtn: { flex: 1, paddingVertical: 10, alignItems: 'center', backgroundColor: THEME.colors.slate50 },
  tabBtnActive: { backgroundColor: THEME.colors.green700 },
  tabBtnText: { fontSize: 13, fontWeight: '600', color: THEME.colors.slate600 },
  tabBtnTextActive: { color: THEME.colors.white },
  detailsBox: { backgroundColor: '#f8fafc', borderWidth: 1, borderColor: '#e2e8f0', borderRadius: 10, padding: 12, marginBottom: 14 },
  qrBox: { alignItems: 'center', marginBottom: 10 },
  qrImage: { width: 140, height: 140, borderRadius: 8 },
  qrHint: { fontSize: 11, color: THEME.colors.slate500, marginTop: 4 },
  label: { fontSize: 11, color: THEME.colors.slate500, fontWeight: '700', textTransform: 'uppercase' },
  detailValue: { fontSize: 14, fontWeight: '700', color: THEME.colors.slate900, marginBottom: 8 },
  upiAppBtn: { marginTop: 6, backgroundColor: '#0284c7', paddingVertical: 9, borderRadius: 6, alignItems: 'center' },
  upiAppBtnText: { color: THEME.colors.white, fontWeight: '700', fontSize: 13 },
  noticeBox: { backgroundColor: '#eff6ff', borderWidth: 1, borderColor: '#bfdbfe', borderRadius: 8, padding: 10, marginBottom: 14 },
  noticeText: { fontSize: 12, color: '#1e40af', lineHeight: 16 },
  inputLabel: { fontSize: 13, fontWeight: '700', color: THEME.colors.slate800, marginBottom: 6 },
  input: { borderWidth: 1, borderColor: THEME.colors.slate300, borderRadius: 8, paddingHorizontal: 12, paddingVertical: 9, fontSize: 14, color: THEME.colors.slate900, backgroundColor: THEME.colors.white, marginBottom: 14 },
  pickBtn: { borderWidth: 1, borderColor: THEME.colors.slate300, borderStyle: 'dashed', borderRadius: 8, paddingVertical: 12, alignItems: 'center', backgroundColor: '#f8fafc', marginBottom: 12 },
  pickBtnText: { fontSize: 13, fontWeight: '600', color: THEME.colors.green700 },
  previewBox: { alignItems: 'center', marginBottom: 14 },
  previewImage: { width: 100, height: 100, borderRadius: 8, borderWidth: 1, borderColor: THEME.colors.slate300 },
  submitBtn: { backgroundColor: THEME.colors.green700, paddingVertical: 14, borderRadius: 10, alignItems: 'center', marginTop: 4 },
  submitBtnText: { color: THEME.colors.white, fontWeight: '800', fontSize: 15 },
});
