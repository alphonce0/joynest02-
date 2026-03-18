<?php
require_once __DIR__ . '/input_validation.php';

function paymentGatewayMethods(): array
{
    return [
        'cash' => ['label' => 'Cash', 'requires_phone' => false, 'integrated' => false],
        'bank_transfer' => ['label' => 'Bank Transfer', 'requires_phone' => false, 'integrated' => true],
        'mpesa' => ['label' => 'M-Pesa', 'requires_phone' => true, 'integrated' => true],
        'tigo_pesa' => ['label' => 'Tigo Pesa', 'requires_phone' => true, 'integrated' => true],
        'airtel_money' => ['label' => 'Airtel Money', 'requires_phone' => true, 'integrated' => true],
        'other' => ['label' => 'Other', 'requires_phone' => false, 'integrated' => false],
    ];
}

function paymentGatewayModeOptions(): array
{
    return [
        'manual' => 'Manual Record',
        'sandbox' => 'Sandbox Integration',
    ];
}

function paymentGatewayStatusLabel(string $status): string
{
    $normalized = strtolower(trim($status));
    $map = [
        'manual' => 'Manual',
        'initiated' => 'Initiated',
        'pending' => 'Pending Confirmation',
        'success' => 'Successful',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
    ];

    return $map[$normalized] ?? ucfirst(str_replace('_', ' ', $normalized));
}

function paymentGatewayReference(string $prefix): string
{
    return strtoupper($prefix) . '-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function paymentGatewayNormalizePhone(string $phone): string
{
    return joynestNormalizeTanzaniaPhone($phone);
}

function paymentGatewaySimulate(string $method, float $amount, ?string $phone = null): array
{
    $methods = paymentGatewayMethods();
    $config = $methods[$method] ?? ['label' => ucfirst($method)];

    return [
        'gateway_name' => $config['label'],
        'gateway_mode' => 'sandbox',
        'gateway_status' => 'success',
        'checkout_request_id' => paymentGatewayReference('CHK'),
        'provider_reference' => paymentGatewayReference('TXN'),
        'message' => ($config['label'] ?? 'Payment') . ' sandbox request simulated successfully for ' . number_format($amount, 2) . ' TZS.',
        'payer_phone' => $phone,
        'raw_response' => json_encode([
            'provider' => $method,
            'mode' => 'sandbox',
            'amount' => $amount,
            'phone' => $phone,
            'status' => 'success',
            'timestamp' => date(DATE_ATOM),
        ]),
    ];
}
