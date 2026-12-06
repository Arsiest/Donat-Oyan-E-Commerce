<?php
// includes/logger.php
// Central Security & Activity Logger Helper for Donat Oyan

if (!function_exists('getClientIp')) {
    function getClientIp() {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            return trim($ips[0]);
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            return $_SERVER['REMOTE_ADDR'];
        }
        return '127.0.0.1';
    }
}

if (!function_exists('logActivity')) {
    /**
     * Record an audit log entry to activity_logs table
     *
     * @param string $action    Action code, e.g. 'LOGIN', 'CREATE_ORDER', 'STOCK_IN', 'STOCK_OPNAME', 'PO_RECEIVED'
     * @param string $module    Module name, e.g. 'Autentikasi', 'Pesanan', 'Pengantaran', 'Inventaris', 'Pengadaan', 'Keamanan'
     * @param string|array $details Detailed human-readable description or array payload
     * @param string $severity  'info', 'warning', 'danger'
     * @param int|null $userId  Specific user ID or null for session user
     * @param string|null $userName Specific user name or null for session user
     * @param string|null $role Specific role or null for session role
     * @return bool
     */
    function logActivity($action, $module, $details, $severity = 'info', $userId = null, $userName = null, $role = null) {
        global $pdo;

        if (!$pdo) {
            return false;
        }

        try {
            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }

            $currentUserId = $userId ?? ($_SESSION['user_id'] ?? null);
            $currentUserName = $userName ?? ($_SESSION['user_name'] ?? ($_SESSION['full_name'] ?? 'Sistem / Anonim'));
            $currentRole = $role ?? ($_SESSION['role'] ?? 'guest');

            $ipAddress = getClientIp();
            $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown Agent', 0, 250);

            if (is_array($details) || is_object($details)) {
                $detailsText = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            } else {
                $detailsText = (string)$details;
            }

            $validSeverities = ['info', 'warning', 'danger'];
            if (!in_array($severity, $validSeverities)) {
                $severity = 'info';
            }

            $stmt = $pdo->prepare("
                INSERT INTO `activity_logs` 
                (`user_id`, `user_name`, `role`, `action`, `module`, `details`, `ip_address`, `user_agent`, `severity`, `created_at`) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");

            return $stmt->execute([
                $currentUserId,
                $currentUserName,
                $currentRole,
                $action,
                $module,
                $detailsText,
                $ipAddress,
                $userAgent,
                $severity
            ]);
        } catch (Exception $e) {
            // Fail silently to prevent disrupting main transactions
            error_log("Failed to write activity log: " . $e->getMessage());
            return false;
        }
    }
}
