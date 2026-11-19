/**
 * Indian Currency (₹), Litres & Date Formatting Utilities
 */

export function formatINR(amount) {
  const num = Number(amount || 0);
  const fixed = num.toFixed(2);
  const parts = fixed.split('.');
  const isNeg = parts[0].startsWith('-');
  const intPart = isNeg ? parts[0].slice(1) : parts[0];
  let formattedInt = intPart;
  if (intPart.length > 3) {
    const lastThree = intPart.slice(-3);
    const other = intPart.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',');
    formattedInt = `${other},${lastThree}`;
  }
  return `${isNeg ? '-' : ''}₹${formattedInt}.${parts[1]}`;
}

export function formatLitres(litres) {
  return `${Number(litres || 0).toFixed(2)} L`;
}

export function formatIndianDate(dateStr) {
  if (!dateStr) return '-';
  const raw = String(dateStr).slice(0, 10);
  const parts = raw.split('-');
  if (parts.length === 3) {
    return `${parts[2]}/${parts[1]}/${parts[0]}`;
  }
  return raw;
}

export function formatIndianDateTime(dtStr) {
  if (!dtStr) return '-';
  const d = new Date(String(dtStr).replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return String(dtStr);
  const day = String(d.getDate()).padStart(2, '0');
  const month = String(d.getMonth() + 1).padStart(2, '0');
  const year = d.getFullYear();
  const hrs = String(d.getHours()).padStart(2, '0');
  const mins = String(d.getMinutes()).padStart(2, '0');
  return `${day}/${month}/${year} ${hrs}:${mins}`;
}

export function todayISO() {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  const d = String(now.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

export function currentMonthISO() {
  return todayISO().slice(0, 7);
}

export function generateClientUuid(prefix = 'mob') {
  const rand = Math.random().toString(36).slice(2, 10);
  const rand2 = Math.random().toString(36).slice(2, 10);
  return `${prefix}_${Date.now()}_${rand}${rand2}`;
}
