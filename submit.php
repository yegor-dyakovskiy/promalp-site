<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, string $message): void
{
    http_response_code($status);
    echo json_encode([
        'ok' => $status === 200,
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, 'Используйте POST.');
}

$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
if ($contentType !== 'application/json') {
    respond(415, 'Ожидается JSON.');
}

$body = file_get_contents('php://input', false, null, 0, 4097);
if ($body === false) {
    respond(400, 'Не удалось прочитать заявку.');
}
if (strlen($body) > 4096) {
    respond(413, 'Заявка слишком большая.');
}
$data = json_decode($body, true);
if (!is_array($data)) {
    respond(400, 'Некорректные данные заявки.');
}

$name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
$phone = is_string($data['phone'] ?? null) ? trim($data['phone']) : '';
$normalizedPhone = preg_replace('/[\s().-]+/u', '', $phone);

if (!preg_match('/\A[^\p{C}]{1,100}\z/u', $name) || !preg_match('/\S/u', $name)) {
    respond(422, 'Введите имя длиной до 100 символов.');
}
if (!preg_match('/\A\+?[0-9]{10,15}\z/', $normalizedPhone ?? '')) {
    respond(422, 'Введите корректный номер телефона.');
}

$token = '8108797063:AAGsQXnJ1aWfok0Inan3AVRNQHhHctxU5Lw';
$chatId = '598045397';
if (
    !$token || !$chatId || !preg_match('/\A[0-9]+:[A-Za-z0-9_-]+\z/', $token)
    || !function_exists('curl_init')
) {
    error_log('Lead form: BOT_TOKEN, CHAT_ID or PHP cURL is unavailable.');
    respond(500, 'Не удалось отправить заявку. Попробуйте позже.');
}

$telegram = curl_init('https://api.telegram.org/bot' . $token . '/sendMessage');
if ($telegram === false) {
    respond(500, 'Не удалось отправить заявку. Попробуйте позже.');
}

curl_setopt_array($telegram, [
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode([
        'chat_id' => $chatId,
        'text' => "Новая заявка:\nИмя: {$name}\nТелефон: {$normalizedPhone}",
        'link_preview_options' => ['is_disabled' => true],
    ], JSON_UNESCAPED_UNICODE),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_TIMEOUT => 10,
]);

$result = curl_exec($telegram);
$status = (int) curl_getinfo($telegram, CURLINFO_HTTP_CODE);
$errorNumber = curl_errno($telegram);
curl_close($telegram);

$reply = is_string($result) ? json_decode($result, true) : null;
if ($status !== 200 || ($reply['ok'] ?? false) !== true) {
    error_log("Lead form: Telegram delivery failed (HTTP {$status}, cURL {$errorNumber}).");
    respond(502, 'Не удалось подтвердить отправку заявки. Попробуйте позже.');
}

respond(200, 'Ваша заявка отправлена, мы свяжемся с вами в ближайшее время.');
