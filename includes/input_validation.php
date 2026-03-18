<?php
require_once __DIR__ . '/app_bootstrap.php';

function joynestSupportedDocumentTypes(): array
{
    return [
        'nida' => 'NIDA',
        'passport' => 'Passport',
        'driving_license' => 'Driving License',
        'voter_id' => 'Voter ID',
        'other' => 'Other Document',
    ];
}

function joynestNormalizeDocumentType(string $documentType): string
{
    $normalized = strtolower(trim($documentType));
    return array_key_exists($normalized, joynestSupportedDocumentTypes()) ? $normalized : '';
}

function joynestDocumentTypeLabel(string $documentType): string
{
    $normalized = joynestNormalizeDocumentType($documentType);
    return joynestSupportedDocumentTypes()[$normalized] ?? 'Document';
}

function joynestDocumentPlaceholder(string $documentType): string
{
    $normalized = joynestNormalizeDocumentType($documentType);
    $map = [
        'nida' => '19901234-12345-00001-00',
        'passport' => 'AB1234567',
        'driving_license' => 'TZ-DL-1234567',
        'voter_id' => 'VOTER-123456789',
        'other' => 'Enter document number',
    ];

    return $map[$normalized] ?? 'Enter document number';
}

function joynestValidateDocumentSelection(string $documentType, string $documentNumber): ?string
{
    $documentType = joynestNormalizeDocumentType($documentType);
    $documentNumber = trim($documentNumber);

    if ($documentType === '' && $documentNumber === '') {
        return null;
    }

    if ($documentType === '') {
        return 'Please choose the correct document type.';
    }

    if ($documentNumber === '') {
        return 'Please enter the selected document number.';
    }

    if (!preg_match('/^[A-Za-z0-9\/\-]{4,40}$/', $documentNumber)) {
        return 'Document number may contain only letters, numbers, slashes, and hyphens.';
    }

    return null;
}

function joynestNormalizeTanzaniaPhone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', trim($phone));
    if ($digits === null || $digits === '') {
        return '';
    }

    if (strpos($digits, '255') === 0 && strlen($digits) === 12) {
        return '+' . $digits;
    }

    if (strpos($digits, '0') === 0 && strlen($digits) === 10) {
        return '+255' . substr($digits, 1);
    }

    if (strlen($digits) === 9) {
        return '+255' . $digits;
    }

    return '';
}

function joynestIsValidTanzaniaPhone(string $phone): bool
{
    return joynestNormalizeTanzaniaPhone($phone) !== '';
}

function joynestPhoneForInput(?string $phone): string
{
    $normalized = joynestNormalizeTanzaniaPhone((string) $phone);
    if ($normalized === '') {
        return trim((string) $phone);
    }

    return ltrim($normalized, '+');
}

function joynestPhoneValidationMessage(): string
{
    return 'Phone number must be a valid Tanzania number starting with country code 255.';
}
