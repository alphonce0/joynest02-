<?php
function ensureUserTrialStatus(mysqli $conn, int $userId): ?array {
    $stmt = $conn->prepare("SELECT id, trial_started_at, trial_ends_at, subscription_status FROM users WHERE id = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        return null;
    }

    $startedAt = $user['trial_started_at'];
    $endsAt = $user['trial_ends_at'];
    $status = $user['subscription_status'] ?: 'trial';

    if (empty($startedAt) || empty($endsAt)) {
        $start = date('Y-m-d H:i:s');
        $end = date('Y-m-d H:i:s', strtotime('+3 months'));
        $status = 'trial';

        $update = $conn->prepare("UPDATE users SET trial_started_at = ?, trial_ends_at = ?, subscription_status = ? WHERE id = ?");
        if ($update) {
            $update->bind_param('sssi', $start, $end, $status, $userId);
            $update->execute();
            $update->close();
        }

        $startedAt = $start;
        $endsAt = $end;
    }

    $now = time();
    $endTs = strtotime($endsAt);
    if ($endTs !== false && $endTs < $now && $status === 'trial') {
        $status = 'expired';
        $update = $conn->prepare("UPDATE users SET subscription_status = ? WHERE id = ?");
        if ($update) {
            $update->bind_param('si', $status, $userId);
            $update->execute();
            $update->close();
        }
    }

    $daysLeft = 0;
    if ($endTs !== false) {
        $daysLeft = max(0, (int) ceil(($endTs - $now) / 86400));
    }

    return [
        'trial_started_at' => $startedAt,
        'trial_ends_at' => $endsAt,
        'subscription_status' => $status,
        'days_left' => $daysLeft,
    ];
}
?>

