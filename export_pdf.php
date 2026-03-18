<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
require 'includes/db.php';
require 'fpdf/fpdf.php';
require_once 'includes/rental_application_helper.php';

if (!isset($_SESSION['user']) || !in_array($_SESSION['user']['user_type'], ['admin', 'landlord'], true)) {
    exit('Access Denied');
}

rentalApplicationEnsureSchema($conn);

$userType = $_SESSION['user']['user_type'];
$userId = (int) $_SESSION['user']['id'];
$report = trim((string) ($_GET['report'] ?? 'summary'));

class PDF extends FPDF {
    function Header()
    {
        if (file_exists('uploads/logo.png')) {
            $this->Image('uploads/logo.png', 10, 8, 24);
        }
        $this->SetFont('Arial', 'B', 15);
        $this->Cell(0, 12, 'JoyNest Rental Report', 0, 1, 'C');
        $this->Ln(2);
    }

    function Footer()
    {
        $this->SetY(-15);
        $this->SetFont('Arial', 'I', 8);
        $this->Cell(0, 10, 'Page ' . $this->PageNo(), 0, 0, 'C');
    }
}

function renderSimpleTable(PDF $pdf, array $headers, array $rows): void
{
    $pdf->SetFont('Arial', 'B', 10);
    $width = floor(190 / max(1, count($headers)));
    foreach ($headers as $header) {
        $pdf->Cell($width, 8, $header, 1, 0, 'C');
    }
    $pdf->Ln();

    $pdf->SetFont('Arial', '', 9);
    foreach ($rows as $row) {
        foreach ($row as $cell) {
            $pdf->Cell($width, 8, substr((string) $cell, 0, 28), 1);
        }
        $pdf->Ln();
    }
}

$pdf = new PDF();
$pdf->AddPage();
$pdf->SetFont('Arial', '', 11);

$landlordSql = $userType === 'landlord' ? ' AND h.owner_id = ' . $userId . ' ' : '';
$paymentsLandlordSql = $userType === 'landlord' ? ' AND rp.landlord_id = ' . $userId . ' ' : '';
$maintenanceLandlordSql = $userType === 'landlord' ? ' AND tsr.landlord_id = ' . $userId . ' ' : '';

if ($report === 'applications') {
    $rows = [];
    $res = $conn->query("
        SELECT b.application_code, h.title, u.name AS tenant_name, b.status, b.created_at
        FROM bookings b
        JOIN houses h ON h.id = b.house_id
        JOIN users u ON u.id = b.tenant_id
        WHERE 1=1 {$landlordSql}
        ORDER BY b.created_at DESC
        LIMIT 30
    ");
    while ($row = $res->fetch_assoc()) {
        $rows[] = [
            $row['application_code'] ?: '-',
            $row['title'],
            $row['tenant_name'],
            rentalApplicationStatusLabel((string) $row['status']),
            date('Y-m-d', strtotime($row['created_at'])),
        ];
    }
    $pdf->Cell(0, 10, 'Rental Applications', 0, 1);
    renderSimpleTable($pdf, ['Code', 'Property', 'Tenant', 'Status', 'Date'], $rows ?: [['-', 'No data', '-', '-', '-']]);
} elseif ($report === 'payments') {
    $rows = [];
    $res = $conn->query("
        SELECT h.title, u.name AS tenant_name, rp.amount_paid, rp.balance_amount, rp.payment_status
        FROM rent_payments rp
        JOIN bookings b ON b.id = rp.booking_id
        JOIN houses h ON h.id = b.house_id
        JOIN users u ON u.id = rp.tenant_id
        WHERE 1=1 {$paymentsLandlordSql}
        ORDER BY rp.created_at DESC
        LIMIT 30
    ");
    while ($row = $res->fetch_assoc()) {
        $rows[] = [
            $row['title'],
            $row['tenant_name'],
            number_format((float) $row['amount_paid'], 2),
            number_format((float) $row['balance_amount'], 2),
            paymentStatusLabel((string) $row['payment_status']),
        ];
    }
    $pdf->Cell(0, 10, 'Rent Payments', 0, 1);
    renderSimpleTable($pdf, ['Property', 'Tenant', 'Paid', 'Balance', 'Status'], $rows ?: [['No data', '-', '-', '-', '-']]);
} elseif ($report === 'maintenance') {
    $rows = [];
    $res = $conn->query("
        SELECT tsr.subject, h.title, u.name AS tenant_name, tsr.priority, tsr.status
        FROM tenant_service_requests tsr
        JOIN bookings b ON b.id = tsr.booking_id
        JOIN houses h ON h.id = b.house_id
        JOIN users u ON u.id = tsr.tenant_id
        WHERE 1=1 {$maintenanceLandlordSql}
        ORDER BY tsr.created_at DESC
        LIMIT 30
    ");
    while ($row = $res->fetch_assoc()) {
        $rows[] = [
            $row['subject'],
            $row['title'],
            $row['tenant_name'],
            ucfirst((string) $row['priority']),
            maintenanceStatusLabel((string) $row['status']),
        ];
    }
    $pdf->Cell(0, 10, 'Maintenance Requests', 0, 1);
    renderSimpleTable($pdf, ['Subject', 'Property', 'Tenant', 'Priority', 'Status'], $rows ?: [['No data', '-', '-', '-', '-']]);
} else {
    $applications = (int) ($conn->query("SELECT COUNT(*) AS total FROM bookings b JOIN houses h ON h.id = b.house_id WHERE 1=1 {$landlordSql}")->fetch_assoc()['total'] ?? 0);
    $approved = (int) ($conn->query("SELECT COUNT(*) AS total FROM bookings b JOIN houses h ON h.id = b.house_id WHERE b.status IN ('approved','completed') {$landlordSql}")->fetch_assoc()['total'] ?? 0);
    $payments = $conn->query("SELECT COALESCE(SUM(amount_paid),0) AS total_paid, COALESCE(SUM(balance_amount),0) AS total_balance FROM rent_payments rp WHERE 1=1 {$paymentsLandlordSql}")->fetch_assoc();
    $maintenance = (int) ($conn->query("SELECT COUNT(*) AS total FROM tenant_service_requests tsr WHERE tsr.status IN ('submitted','under_review','in_progress') {$maintenanceLandlordSql}")->fetch_assoc()['total'] ?? 0);

    $pdf->Cell(0, 10, 'Summary Report', 0, 1);
    $rows = [
        ['Applications', $applications],
        ['Approved / Active', $approved],
        ['Rent Collected (TZS)', number_format((float) ($payments['total_paid'] ?? 0), 2)],
        ['Outstanding Balance (TZS)', number_format((float) ($payments['total_balance'] ?? 0), 2)],
        ['Open Maintenance', $maintenance],
    ];

    $pdf->SetFont('Arial', 'B', 10);
    $pdf->Cell(100, 8, 'Metric', 1);
    $pdf->Cell(80, 8, 'Value', 1);
    $pdf->Ln();
    $pdf->SetFont('Arial', '', 10);
    foreach ($rows as $row) {
        $pdf->Cell(100, 8, (string) $row[0], 1);
        $pdf->Cell(80, 8, (string) $row[1], 1);
        $pdf->Ln();
    }
}

$pdf->Output('D', 'JoyNest_Report_' . $report . '_' . date('Ymd') . '.pdf');
exit;
