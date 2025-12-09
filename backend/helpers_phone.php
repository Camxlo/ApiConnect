<?php
// backend/helpers_phone.php
declare(strict_types=1);

function phone_normalize_e164_co(string $raw): ?string {
  $raw = trim($raw);
  if ($raw === '') return null;

  // Si ya viene con + y sólo dígitos
  if ($raw[0] === '+') {
    $digits = preg_replace('/\D+/', '', $raw);
    if ($digits === '') return null;
    $e164 = '+' . $digits;
    if (strlen($e164) >= 10 && strlen($e164) <= 16) return $e164;
    return null;
  }

  // Quita no-dígitos
  $digits = preg_replace('/\D+/', '', $raw);
  if ($digits === '') return null;

  // Colombia: móviles empiezan en 3 y tienen 10 dígitos
  if (strlen($digits) === 10 && $digits[0] === '3') {
    return '+57' . $digits;
  }

  // Si ya trae 57xxxxxxxxxx
  if (strlen($digits) === 12 && str_starts_with($digits, '57') && $digits[2] === '3') {
    return '+' . $digits;
  }

  // Como fallback, si parece un E.164 sin + (10-15 dígitos), agrégalo
  if (strlen($digits) >= 10 && strlen($digits) <= 15) {
    return '+' . $digits;
  }

  return null;
}

function phone_mask(string $e164): string {
  $len = strlen($e164);
  if ($len <= 6) return $e164;
  return substr($e164, 0, $len - 4) . '••••';
}
