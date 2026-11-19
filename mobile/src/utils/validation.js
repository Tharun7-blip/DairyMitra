/**
 * Client-side input validation helpers (always backed by server-side PHP validation)
 */

export function isValidIndianMobile(raw) {
  const digits = String(raw || '').replace(/\D+/g, '');
  let normalized = digits;
  if (digits.length === 12 && digits.startsWith('91')) normalized = digits.slice(2);
  if (digits.length === 11 && digits.startsWith('0')) normalized = digits.slice(1);
  return /^[6-9]\d{9}$/.test(normalized);
}

export function isValidEmail(raw) {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(raw || '').trim());
}

export function isStrongPassword(raw) {
  const str = String(raw || '');
  return str.length >= 8 && /[A-Za-z]/.test(str) && /\d/.test(str);
}

export function isValidOtp(raw) {
  return /^\d{6}$/.test(String(raw || '').trim());
}

export function isValidISODate(raw) {
  return /^\d{4}-\d{2}-\d{2}$/.test(String(raw || '').trim());
}

export function isPositiveNumber(raw) {
  const n = Number(raw);
  return Number.isFinite(n) && n > 0;
}
