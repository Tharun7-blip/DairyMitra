<?php
$ch = curl_init('http://localhost/DairyMitra/backend/public/api/v1/auth/login');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['identifier' => '9876543210', 'password' => 'farmer@123', 'portal' => 'farmer']));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
$res = curl_exec($ch);
$data = json_decode($res, true);
echo 'Token: ' . substr($data['data']['token'] ?? '', 0, 20) . PHP_EOL;

$token = $data['data']['token'] ?? null;
if (!$token) {
    echo 'Login failed: ' . $res . PHP_EOL;
    exit(1);
}

$endpoints = [
  '/subscriptions/status',
  '/subscriptions/payments',
  '/subscriptions/my-payment-requests'
];
foreach ($endpoints as $ep) {
  $ch2 = curl_init('http://localhost/DairyMitra/backend/public/api/v1' . $ep);
  curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
  curl_setopt($ch2, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $token]);
  $r = curl_exec($ch2);
  $http = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
  echo $ep . ' -> HTTP ' . $http . ': ' . substr($r, 0, 100) . PHP_EOL;
}
