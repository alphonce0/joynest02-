<?php
require_once __DIR__ . '/africastalking/AfricasTalking/SDK/AfricasTalking.php';

$username = getenv('AFRICASTALKING_USERNAME') ?: '';
$apiKey = getenv('AFRICASTALKING_API_KEY') ?: '';

function sendSMS($to, $message) {
    global $username, $apiKey;

    if (trim((string) $to) === '' || trim((string) $message) === '') {
        return false;
    }

    if ($username === '' || $apiKey === '') {
        error_log("Africa's Talking SMS skipped: credentials are not configured.");
        return false;
    }

    try {
        $AT = new AfricasTalking($username, $apiKey);
        $sms = $AT->sms();
        $sms->send([
            'to' => $to,
            'message' => $message,
        ]);
        return true;
    } catch (Throwable $e) {
        error_log("Africa's Talking SMS failed: " . $e->getMessage());
        return false;
    }
}
?>
