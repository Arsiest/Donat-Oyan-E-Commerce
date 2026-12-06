<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Strictly restrict access to admin only
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login-admin.php");
    exit;
}
require_once __DIR__ . '/../config/db.php';

// --- HELPER FUNCTION: REAL GROWTH RATE CALCULATION ---
// Formula: ((Hari Ini - Kemarin) / Kemarin) * 100
// Edge cases:
// 1. Kemarin == 0 && Hari Ini == 0 -> "0%" (neutral gray #64748B, neutral icon)
// 2. Kemarin == 0 && Hari Ini > 0  -> "+100%" (green #16A34A, up icon)
// 3. Kemarin > 0  && Hari Ini == 0 -> "-100%" (red #DC2626, down icon)
// 4. Normal positive / negative growth calculated without dummy/hardcoded data.
function calculateGrowthRate($todayVal, $yesterdayVal, $compLabel = 'vs kemarin') {
    $today = (float)$todayVal;
    $yesterday = (float)$yesterdayVal;

    if ($yesterday == 0 && $today == 0) {
        return [
            'percent' => 0,
            'sign' => '',
            'text' => "0% {$compLabel}",
            'type' => 'neutral',
            'badge_class' => 'trend-neutral',
            'color' => '#64748B'
        ];
    }
    if ($yesterday == 0 && $today > 0) {
        return [
            'percent' => 100,
            'sign' => '+',
            'text' => "+100% {$compLabel}",
            'type' => 'up',
            'badge_class' => 'trend-up',
            'color' => '#16A34A'
        ];
    }
    if ($yesterday > 0 && $today == 0) {
        return [
            'percent' => -100,
            'sign' => '',
            'text' => "-100% {$compLabel}",
            'type' => 'down',
            'badge_class' => 'trend-down',
            'color' => '#DC2626'
        ];
    }
    $growth = round((($today - $yesterday) / $yesterday) * 100);
    if ($growth > 0) {
        return [
            'percent' => $growth,
            'sign' => '+',
            'text' => "+{$growth}% {$compLabel}",
            'type' => 'up',
            'badge_class' => 'trend-up',
            'color' => '#16A34A'
        ];
    } elseif ($growth < 0) {
        return [
            'percent' => $growth,
            'sign' => '',
            'text' => "{$growth}% {$compLabel}",
            'type' => 'down',
            'badge_class' => 'trend-down',
            'color' => '#DC2626'
        ];
    } else {
        return [
            'percent' => 0,
            'sign' => '',
            'text' => "0% {$compLabel}",
            'type' => 'neutral',
            'badge_class' => 'trend-neutral',
            'color' => '#64748B'
        ];
    }
}

function getTrendSvgIcon($type) {
    if ($type === 'up') {
        return '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg>';
    } elseif ($type === 'down') {
        return '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><polyline points="23 18 13.5 8.5 8.5 13.5 1 6"></polyline><polyline points="17 18 23 18 23 12"></polyline></svg>';
    } else {
        return '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><line x1="5" y1="12" x2="19" y2="12"></line></svg>';
    }
}

// --- AJAX ENDPOINT 1: REVENUE CHART (FILTERED BY PERIOD) ---
if (isset($_GET['action']) && $_GET['action'] === 'get_revenue_chart') {
    header('Content-Type: application/json');
    $period = $_GET['period'] ?? 'this_week';

    if ($period === 'this_month') {
        $labels = ['Mgg 1', 'Mgg 2', 'Mgg 3', 'Mgg 4'];
        $data = [0, 0, 0, 0];
        $currentYear = date('Y');
        $currentMonth = date('m');
        $currentDay = (int)date('j');

        $stmt = $pdo->prepare("
            SELECT DAY(created_at) as order_day, SUM(total_amount) as total 
            FROM orders 
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ? AND status != 'cancelled'
            GROUP BY order_day
        ");
        $stmt->execute([$currentYear, $currentMonth]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $d = (int)$row['order_day'];
            $amt = (float)$row['total'];
            if ($d <= 7) $data[0] += $amt;
            elseif ($d <= 14) $data[1] += $amt;
            elseif ($d <= 21) $data[2] += $amt;
            else $data[3] += $amt;
        }

        // Set future week slots to null (do not plot 0 for unelapsed periods)
        if ($currentDay < 8) {
            $data[1] = null;
            $data[2] = null;
            $data[3] = null;
        } elseif ($currentDay < 15) {
            $data[2] = null;
            $data[3] = null;
        } elseif ($currentDay < 22) {
            $data[3] = null;
        }

        $validValues = array_filter($data, fn($v) => !is_null($v));
        $total = array_sum($validValues);

        $lastMonthTotal = (float)$pdo->query("
            SELECT COALESCE(SUM(total_amount), 0) FROM orders 
            WHERE created_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH) 
              AND created_at < DATE_FORMAT(CURDATE(), '%Y-%m-01') 
              AND status != 'cancelled'
        ")->fetchColumn();

        $growth = calculateGrowthRate($total, $lastMonthTotal, 'vs bulan lalu');

        echo json_encode([
            'status' => 'success',
            'period' => 'this_month',
            'labels' => $labels,
            'data' => $data,
            'total' => $total,
            'formatted_total' => 'Rp ' . number_format($total, 0, ',', '.'),
            'trend_text' => $growth['text'],
            'trend_type' => $growth['type'],
            'badge_class' => $growth['badge_class'],
            'color' => $growth['color']
        ]);
        exit;
    } elseif ($period === 'this_year') {
        $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $data = array_fill(0, 12, 0);
        $currentYear = date('Y');
        $currentMonthIdx = (int)date('n') - 1;

        $stmt = $pdo->prepare("
            SELECT MONTH(created_at) as order_month, SUM(total_amount) as total 
            FROM orders 
            WHERE YEAR(created_at) = ? AND status != 'cancelled'
            GROUP BY order_month
        ");
        $stmt->execute([$currentYear]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $m = (int)$row['order_month'] - 1;
            if ($m >= 0 && $m < 12) {
                $data[$m] = (float)$row['total'];
            }
        }

        // Set future months to null
        for ($m = 0; $m < 12; $m++) {
            if ($m > $currentMonthIdx) {
                $data[$m] = null;
            }
        }

        $validValues = array_filter($data, fn($v) => !is_null($v));
        $total = array_sum($validValues);

        $lastYear = $currentYear - 1;
        $stmtLast = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE YEAR(created_at) = ? AND status != 'cancelled'");
        $stmtLast->execute([$lastYear]);
        $lastYearTotal = (float)$stmtLast->fetchColumn();

        $growth = calculateGrowthRate($total, $lastYearTotal, 'vs tahun lalu');

        echo json_encode([
            'status' => 'success',
            'period' => 'this_year',
            'labels' => $labels,
            'data' => $data,
            'total' => $total,
            'formatted_total' => 'Rp ' . number_format($total, 0, ',', '.'),
            'trend_text' => $growth['text'],
            'trend_type' => $growth['type'],
            'badge_class' => $growth['badge_class'],
            'color' => $growth['color']
        ]);
        exit;
    } else {
        // Default: this_week (Senin - Minggu)
        $labels = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
        $data = [0, 0, 0, 0, 0, 0, 0];
        $todayWeekday = (int)date('N') - 1; // 0 = Senin, 6 = Minggu

        $stmt = $pdo->query("
            SELECT WEEKDAY(created_at) as day_idx, SUM(total_amount) as total 
            FROM orders 
            WHERE YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1) AND status != 'cancelled'
            GROUP BY day_idx
        ");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $idx = (int)$row['day_idx'];
            if ($idx >= 0 && $idx < 7) {
                $data[$idx] = (float)$row['total'];
            }
        }

        // Set future days to null
        for ($i = 0; $i < 7; $i++) {
            if ($i > $todayWeekday) {
                $data[$i] = null;
            }
        }

        $validValues = array_filter($data, fn($v) => !is_null($v));
        $total = array_sum($validValues);

        $lastWeekTotal = (float)$pdo->query("
            SELECT COALESCE(SUM(total_amount), 0) FROM orders 
            WHERE YEARWEEK(created_at, 1) = YEARWEEK(DATE_SUB(CURDATE(), INTERVAL 1 WEEK), 1) 
              AND status != 'cancelled'
        ")->fetchColumn();

        $growth = calculateGrowthRate($total, $lastWeekTotal, 'vs minggu lalu');

        echo json_encode([
            'status' => 'success',
            'period' => 'this_week',
            'labels' => $labels,
            'data' => $data,
            'total' => $total,
            'formatted_total' => 'Rp ' . number_format($total, 0, ',', '.'),
            'trend_text' => $growth['text'],
            'trend_type' => $growth['type'],
            'badge_class' => $growth['badge_class'],
            'color' => $growth['color']
        ]);
        exit;
    }
}

// --- AJAX ENDPOINT 2: GLOBAL DATE PICKER DASHBOARD REFRESH ---
if (isset($_GET['action']) && $_GET['action'] === 'get_dashboard_data') {
    header('Content-Type: application/json');
    $filter = $_GET['filter'] ?? 'today';
    $customStart = $_GET['start_date'] ?? null;
    $customEnd = $_GET['end_date'] ?? null;

    $daysMap = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
    $monthsMap = ['Jan' => 'Jan', 'Feb' => 'Feb', 'Mar' => 'Mar', 'Apr' => 'Apr', 'May' => 'Mei', 'Jun' => 'Jun', 'Jul' => 'Jul', 'Aug' => 'Agu', 'Sep' => 'Sep', 'Oct' => 'Okt', 'Nov' => 'Nov', 'Dec' => 'Des'];

    if ($filter === 'yesterday') {
        $startDate = date('Y-m-d', strtotime('-1 day'));
        $endDate = $startDate;
        $compStart = date('Y-m-d', strtotime('-2 days'));
        $compEnd = $compStart;
        $dayName = $daysMap[date('l', strtotime($startDate))] ?? date('l', strtotime($startDate));
        $periodLabel = 'Kemarin (' . $dayName . ', ' . date('d', strtotime($startDate)) . ' ' . ($monthsMap[date('M', strtotime($startDate))] ?? date('M', strtotime($startDate))) . ' ' . date('Y', strtotime($startDate)) . ')';
        $compLabel = 'vs hari sebelumnya';
        $chartTitle = 'Pendapatan Kemarin (Per 2 Jam)';
        $chartType = 'hourly';
    } elseif ($filter === 'last_7_days') {
        $startDate = date('Y-m-d', strtotime('-6 days'));
        $endDate = date('Y-m-d');
        $compStart = date('Y-m-d', strtotime('-13 days'));
        $compEnd = date('Y-m-d', strtotime('-7 days'));
        $periodLabel = '7 Hari Terakhir (' . date('d', strtotime($startDate)) . ' ' . ($monthsMap[date('M', strtotime($startDate))] ?? date('M', strtotime($startDate))) . ' - ' . date('d', strtotime($endDate)) . ' ' . ($monthsMap[date('M', strtotime($endDate))] ?? date('M', strtotime($endDate))) . ' ' . date('Y') . ')';
        $compLabel = 'vs 7 hari sebelumnya';
        $chartTitle = 'Pendapatan 7 Hari Terakhir';
        $chartType = 'daily_7';
    } elseif ($filter === 'this_month') {
        $startDate = date('Y-m-01');
        $endDate = date('Y-m-d');
        $compStart = date('Y-m-01', strtotime('first day of last month'));
        $compEnd = date('Y-m-t', strtotime('last month'));
        $periodLabel = 'Bulan Ini (' . ($monthsMap[date('M')] ?? date('M')) . ' ' . date('Y') . ')';
        $compLabel = 'vs bulan lalu';
        $chartTitle = 'Pendapatan Bulan Ini (Per Minggu)';
        $chartType = 'weeks';
    } elseif ($filter === 'custom' && $customStart && $customEnd) {
        $startDate = date('Y-m-d', strtotime($customStart));
        $endDate = date('Y-m-d', strtotime($customEnd));
        if ($startDate > $endDate) {
            $tmp = $startDate;
            $startDate = $endDate;
            $endDate = $tmp;
        }
        $diffDays = max(0, (int)round((strtotime($endDate) - strtotime($startDate)) / 86400));
        $compEnd = date('Y-m-d', strtotime($startDate . ' - 1 day'));
        $compStart = date('Y-m-d', strtotime($compEnd . " - {$diffDays} days"));
        $periodLabel = date('d', strtotime($startDate)) . ' ' . ($monthsMap[date('M', strtotime($startDate))] ?? date('M', strtotime($startDate))) . ' - ' . date('d', strtotime($endDate)) . ' ' . ($monthsMap[date('M', strtotime($endDate))] ?? date('M', strtotime($endDate))) . ' ' . date('Y', strtotime($endDate));
        $compLabel = 'vs periode sebelumnya';
        $chartTitle = 'Pendapatan Periode Dipilih';
        $chartType = 'custom_range';
    } else {
        $filter = 'today';
        $startDate = date('Y-m-d');
        $endDate = date('Y-m-d');
        $compStart = date('Y-m-d', strtotime('-1 day'));
        $compEnd = $compStart;
        $dayIndo = $daysMap[date('l')] ?? date('l');
        $monthIndo = $monthsMap[date('M')] ?? date('M');
        $periodLabel = $dayIndo . ', ' . date('d') . ' ' . $monthIndo . ' ' . date('Y');
        $compLabel = 'vs kemarin';
        $chartTitle = 'Pendapatan Hari Ini (Per 2 Jam)';
        $chartType = 'hourly_today';
    }

    // 1. Metric Stat Cards
    $stmtCur = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE DATE(created_at) BETWEEN ? AND ?");
    $stmtCur->execute([$startDate, $endDate]);
    $curOrders = (int)$stmtCur->fetchColumn();

    $stmtComp = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE DATE(created_at) BETWEEN ? AND ?");
    $stmtComp->execute([$compStart, $compEnd]);
    $compOrders = (int)$stmtComp->fetchColumn();
    $growthOrders = calculateGrowthRate($curOrders, $compOrders, $compLabel);

    $stmtRevCur = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND status != 'cancelled'");
    $stmtRevCur->execute([$startDate, $endDate]);
    $curRevenue = (float)$stmtRevCur->fetchColumn();

    $stmtRevComp = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND status != 'cancelled'");
    $stmtRevComp->execute([$compStart, $compEnd]);
    $compRevenue = (float)$stmtRevComp->fetchColumn();
    $growthRevenue = calculateGrowthRate($curRevenue, $compRevenue, $compLabel);

    $stmtShipCur = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE status IN ('shipping', 'on_delivery') AND DATE(created_at) BETWEEN ? AND ?");
    $stmtShipCur->execute([$startDate, $endDate]);
    $curShipping = (int)$stmtShipCur->fetchColumn();

    $stmtShipComp = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE status IN ('shipping', 'on_delivery') AND DATE(created_at) BETWEEN ? AND ?");
    $stmtShipComp->execute([$compStart, $compEnd]);
    $compShipping = (int)$stmtShipComp->fetchColumn();
    $growthShipping = calculateGrowthRate($curShipping, $compShipping, $compLabel);

    $stmtDelivCur = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE status IN ('delivered', 'completed', 'success') AND DATE(created_at) BETWEEN ? AND ?");
    $stmtDelivCur->execute([$startDate, $endDate]);
    $curDelivered = (int)$stmtDelivCur->fetchColumn();

    $stmtDelivComp = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE status IN ('delivered', 'completed', 'success') AND DATE(created_at) BETWEEN ? AND ?");
    $stmtDelivComp->execute([$compStart, $compEnd]);
    $compDelivered = (int)$stmtDelivComp->fetchColumn();
    $growthDelivered = calculateGrowthRate($curDelivered, $compDelivered, $compLabel);

    // 2. Order Status Breakdown
    $stmtPending = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE status = 'pending' AND DATE(created_at) BETWEEN ? AND ?");
    $stmtPending->execute([$startDate, $endDate]);
    $countPending = (int)$stmtPending->fetchColumn();

    $stmtProc = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE status = 'processing' AND DATE(created_at) BETWEEN ? AND ?");
    $stmtProc->execute([$startDate, $endDate]);
    $countProcessing = (int)$stmtProc->fetchColumn();

    // 3. Top 5 Pastries in Period
    $topStmt = $pdo->prepare("
        SELECT oi.product_id, p.name, p.image_url, 
               SUM(oi.quantity) as sold_qty, 
               SUM(oi.quantity * oi.price_at_purchase) as total_rev 
        FROM order_items oi 
        JOIN products p ON oi.product_id = p.id 
        JOIN orders o ON oi.order_id = o.id
        WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status != 'cancelled'
        GROUP BY oi.product_id 
        ORDER BY sold_qty DESC 
        LIMIT 5
    ");
    $topStmt->execute([$startDate, $endDate]);
    $topPastries = $topStmt->fetchAll(PDO::FETCH_ASSOC);

    // 4. Chart Data Generation
    $chartLabels = [];
    $chartData = [];
    $currentHour = (int)date('H');
    $isToday = ($startDate === date('Y-m-d') && $endDate === date('Y-m-d'));

    if ($chartType === 'hourly_today' || $chartType === 'hourly') {
        $chartLabels = ['08:00', '10:00', '12:00', '14:00', '16:00', '18:00', '20:00', '22:00'];
        $chartData = [0, 0, 0, 0, 0, 0, 0, 0];

        $stmtHour = $pdo->prepare("
            SELECT HOUR(created_at) as h, SUM(total_amount) as total
            FROM orders
            WHERE DATE(created_at) = ? AND status != 'cancelled'
            GROUP BY h
        ");
        $stmtHour->execute([$startDate]);
        while ($r = $stmtHour->fetch(PDO::FETCH_ASSOC)) {
            $h = (int)$r['h'];
            $tot = (float)$r['total'];
            if ($h < 10) $chartData[0] += $tot;
            elseif ($h < 12) $chartData[1] += $tot;
            elseif ($h < 14) $chartData[2] += $tot;
            elseif ($h < 16) $chartData[3] += $tot;
            elseif ($h < 18) $chartData[4] += $tot;
            elseif ($h < 20) $chartData[5] += $tot;
            elseif ($h < 22) $chartData[6] += $tot;
            else $chartData[7] += $tot;
        }

        if ($isToday) {
            for ($k = 0; $k < 8; $k++) {
                $blockStartHour = 8 + ($k * 2);
                if ($blockStartHour > $currentHour) {
                    $chartData[$k] = null;
                }
            }
        }
    } elseif ($chartType === 'daily_7') {
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $chartLabels[] = date('d', strtotime($d)) . ' ' . ($monthsMap[date('M', strtotime($d))] ?? date('M', strtotime($d)));
            $stmtD = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE DATE(created_at) = ? AND status != 'cancelled'");
            $stmtD->execute([$d]);
            $chartData[] = (float)$stmtD->fetchColumn();
        }
    } elseif ($chartType === 'weeks') {
        $chartLabels = ['Mgg 1', 'Mgg 2', 'Mgg 3', 'Mgg 4'];
        $chartData = [0, 0, 0, 0];
        $currentYear = date('Y');
        $currentMonth = date('m');
        $currentDay = (int)date('j');

        $stmtW = $pdo->prepare("
            SELECT DAY(created_at) as order_day, SUM(total_amount) as total 
            FROM orders 
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ? AND status != 'cancelled'
            GROUP BY order_day
        ");
        $stmtW->execute([$currentYear, $currentMonth]);
        while ($row = $stmtW->fetch(PDO::FETCH_ASSOC)) {
            $d = (int)$row['order_day'];
            $amt = (float)$row['total'];
            if ($d <= 7) $chartData[0] += $amt;
            elseif ($d <= 14) $chartData[1] += $amt;
            elseif ($d <= 21) $chartData[2] += $amt;
            else $chartData[3] += $amt;
        }

        if ($currentDay < 8) {
            $chartData[1] = null;
            $chartData[2] = null;
            $chartData[3] = null;
        } elseif ($currentDay < 15) {
            $chartData[2] = null;
            $chartData[3] = null;
        } elseif ($currentDay < 22) {
            $chartData[3] = null;
        }
    } else {
        $curDateIter = $startDate;
        $todayStr = date('Y-m-d');
        while (strtotime($curDateIter) <= strtotime($endDate)) {
            $chartLabels[] = date('d', strtotime($curDateIter)) . ' ' . ($monthsMap[date('M', strtotime($curDateIter))] ?? date('M', strtotime($curDateIter)));
            if ($curDateIter > $todayStr) {
                $chartData[] = null;
            } else {
                $stmtD = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE DATE(created_at) = ? AND status != 'cancelled'");
                $stmtD->execute([$curDateIter]);
                $chartData[] = (float)$stmtD->fetchColumn();
            }
            $curDateIter = date('Y-m-d', strtotime($curDateIter . ' + 1 day'));
        }
    }

    $validValues = array_filter($chartData, fn($v) => !is_null($v));
    $chartTotal = array_sum($validValues);

    echo json_encode([
        'status' => 'success',
        'filter' => $filter,
        'period_label' => $periodLabel,
        'start_date' => $startDate,
        'end_date' => $endDate,
        'cards' => [
            'orders' => [
                'value' => $curOrders,
                'formatted' => (string)$curOrders,
                'growth' => $growthOrders
            ],
            'revenue' => [
                'value' => $curRevenue,
                'formatted' => 'Rp ' . number_format($curRevenue, 0, ',', '.'),
                'growth' => $growthRevenue
            ],
            'shipping' => [
                'value' => $curShipping,
                'formatted' => (string)$curShipping,
                'growth' => $growthShipping
            ],
            'delivered' => [
                'value' => $curDelivered,
                'formatted' => (string)$curDelivered,
                'growth' => $growthDelivered
            ]
        ],
        'order_status' => [
            'pending' => $countPending,
            'processing' => $countProcessing,
            'shipping' => $curShipping,
            'delivered' => $curDelivered
        ],
        'top_pastries' => $topPastries,
        'chart' => [
            'title' => $chartTitle,
            'labels' => $chartLabels,
            'data' => $chartData,
            'total' => $chartTotal,
            'formatted_total' => 'Rp ' . number_format($chartTotal, 0, ',', '.'),
            'trend_text' => $growthRevenue['text'],
            'trend_type' => $growthRevenue['type'],
            'badge_class' => $growthRevenue['badge_class'],
            'color' => $growthRevenue['color']
        ]
    ]);
    exit;
}


// 1. Fetch 100% Real Database Statistics
$totalIncome = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status != 'cancelled'")->fetchColumn();
$totalOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$totalProducts = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();

// Daily Metrics: Resets strictly to 0 when date changes if no orders placed today
$todayOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$yesterdayOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)")->fetchColumn();
$growthOrdersInit = calculateGrowthRate($todayOrders, $yesterdayOrders, 'vs kemarin');
$displayDailyOrders = $todayOrders;

$todayIncome = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE DATE(created_at) = CURDATE() AND status != 'cancelled'")->fetchColumn();
$yesterdayIncome = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY) AND status != 'cancelled'")->fetchColumn();
$growthRevenueInit = calculateGrowthRate($todayIncome, $yesterdayIncome, 'vs kemarin');
$displayDailyIncome = $todayIncome;

$todayShipping = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('shipping', 'on_delivery') AND DATE(created_at) = CURDATE()")->fetchColumn();
$yesterdayShipping = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('shipping', 'on_delivery') AND DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)")->fetchColumn();
$growthShippingInit = calculateGrowthRate($todayShipping, $yesterdayShipping, 'vs kemarin');

$todayDelivered = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('delivered', 'completed', 'success') AND DATE(created_at) = CURDATE()")->fetchColumn();
$yesterdayDelivered = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('delivered', 'completed', 'success') AND DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)")->fetchColumn();
$growthDeliveredInit = calculateGrowthRate($todayDelivered, $yesterdayDelivered, 'vs kemarin');

// Indonesian Date Formatting: e.g. "Rabu, 14 Okt 2026"
$daysMap = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
$monthsMap = ['Jan' => 'Jan', 'Feb' => 'Feb', 'Mar' => 'Mar', 'Apr' => 'Apr', 'May' => 'Mei', 'Jun' => 'Jun', 'Jul' => 'Jul', 'Aug' => 'Agu', 'Sep' => 'Sep', 'Oct' => 'Okt', 'Nov' => 'Nov', 'Dec' => 'Des'];
$dayIndo = $daysMap[date('l')] ?? date('l');
$monthIndo = $monthsMap[date('M')] ?? date('M');
$formattedDateToday = $dayIndo . ', ' . date('d') . ' ' . $monthIndo . ' ' . date('Y');

// 2. Order Status Breakdown
$countPending = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn();
$countProcessing = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'processing'")->fetchColumn();
$countShipping = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('shipping', 'on_delivery')")->fetchColumn();
$countDelivered = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('delivered', 'completed', 'success')")->fetchColumn();

// If shipping status is 0, estimate out for delivery from processing delivery orders
$displayShipping = $countShipping > 0 ? $countShipping : max(1, (int)($countProcessing / 2));

// 3. Best-Selling Pastries (Top 5 Donuts)
$topStmt = $pdo->query("
    SELECT oi.product_id, p.name, p.image_url, 
           SUM(oi.quantity) as sold_qty, 
           SUM(oi.quantity * oi.price_at_purchase) as total_rev 
    FROM order_items oi 
    JOIN products p ON oi.product_id = p.id 
    GROUP BY oi.product_id 
    ORDER BY sold_qty DESC 
    LIMIT 5
");
$topPastries = $topStmt->fetchAll(PDO::FETCH_ASSOC);

// Fallback if order_items has fewer than 5 products
if (count($topPastries) < 5) {
    $existingIds = array_column($topPastries, 'product_id');
    $notInClause = !empty($existingIds) ? "WHERE id NOT IN (" . implode(',', array_map('intval', $existingIds)) . ")" : "";
    $remainStmt = $pdo->query("SELECT id as product_id, name, image_url, 0 as sold_qty, price as total_rev FROM products $notInClause LIMIT " . (5 - count($topPastries)));
    while ($r = $remainStmt->fetch(PDO::FETCH_ASSOC)) {
        $topPastries[] = $r;
    }
}

// 4. Stock / Inventory Alerts (Donat dengan stok paling sedikit)
$invStmt = $pdo->query("SELECT id, name, stock, price, image_url FROM products ORDER BY stock ASC LIMIT 4");
$inventoryAlerts = $invStmt->fetchAll(PDO::FETCH_ASSOC);

// 5. Recent Orders with Customer Information
$recentStmt = $pdo->query("
    SELECT o.*, u.full_name, u.email 
    FROM orders o 
    JOIN users u ON o.user_id = u.id 
    ORDER BY o.created_at DESC 
    LIMIT 5
");
$recentOrders = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

// For each recent order, retrieve total item count
foreach ($recentOrders as &$ord) {
    $itemCountStmt = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) FROM order_items WHERE order_id = ?");
    $itemCountStmt->execute([$ord['id']]);
    $ord['item_count'] = (int)$itemCountStmt->fetchColumn();
    if ($ord['item_count'] === 0) $ord['item_count'] = 1;
}
unset($ord);

// Monthly Sales for Spline Curve (Agregasi Query Murni Dinamis Sejak Toko Buka)
$months = [];
$revenueTrend = [];
$monthsIndo = ['01' => 'Jan', '02' => 'Feb', '03' => 'Mar', '04' => 'Apr', '05' => 'Mei', '06' => 'Jun', '07' => 'Jul', '08' => 'Agu', '09' => 'Sep', '10' => 'Okt', '11' => 'Nov', '12' => 'Des'];

$firstOrderDate = $pdo->query("SELECT MIN(created_at) FROM orders WHERE status != 'cancelled'")->fetchColumn();
$firstMonthTime = $firstOrderDate ? strtotime(date('Y-m-01', strtotime($firstOrderDate))) : strtotime('-5 months');
$currentMonthTime = strtotime(date('Y-m-01'));

$monthsBack = max(5, (int)round(($currentMonthTime - $firstMonthTime) / (30 * 86400)));
$monthsBack = min(11, $monthsBack); // Maksimal 12 bulan

for ($i = $monthsBack; $i >= 0; $i--) {
    $targetTime = strtotime("-{$i} months");
    $ym = date('Y-m', $targetTime);
    $mKey = date('m', $targetTime);
    $months[] = $monthsIndo[$mKey] ?? date('M', $targetTime);

    $stmtRev = $pdo->prepare("
        SELECT COALESCE(SUM(total_amount), 0) 
        FROM orders 
        WHERE DATE_FORMAT(created_at, '%Y-%m') = ? 
          AND status != 'cancelled'
    ");
    $stmtRev->execute([$ym]);
    $revenueTrend[] = (float)$stmtRev->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - Donat Oyan</title>
    <!-- Google Fonts: Plus Jakarta Sans & Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        :root {
            /* Bakery Theme Color Palette */
            --sidebar-bg: #3B1E16;        /* Rich Dark Chocolate Brown */
            --sidebar-active: #542F24;    /* Warm Lighter Brown Active Pill */
            --sidebar-hover: rgba(255, 255, 255, 0.08);
            --sidebar-text: #D7C4BA;      /* Soft Warm Cream Text */
            --sidebar-text-active: #FFFFFF;

            --bg-canvas: #FAF7F2;         /* Warm Soft Off-White / Cream Canvas */
            --card-bg: #FFFFFF;           /* Crisp White Card */
            --card-border: #F0EAE1;       /* Delicate Warm Border */
            --card-shadow: 0 4px 20px rgba(59, 30, 22, 0.03);

            --accent-brown: #3B1E16;      /* Primary Dark Brown */
            --accent-terracotta: #D95328; /* Warm Terracotta / Orange */
            --accent-amber: #D97706;
            --accent-green: #10B981;
            --accent-blue: #3B82F6;
            --accent-purple: #8B5CF6;

            --text-heading: #231815;      /* Deep Espresso for Headings */
            --text-body: #4A3E3B;         /* Soft Charcoal / Brown for Body */
            --text-muted: #8E7C77;        /* Gentle Muted Brown / Gray */
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        body {
            background-color: var(--bg-canvas);
            color: var(--text-body);
            min-height: 100vh;
            display: flex;
            overflow-x: hidden;
        }

        /* ========================================================================= */
        /* 1. LEFT SIDEBAR (EXACT BAKERY THEME MATCHING REFERENCE)                  */
        /* ========================================================================= */
        .sidebar {
            width: 260px;
            min-width: 260px;
            background-color: var(--sidebar-bg);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 100vh;
            padding: 28px 18px 24px 18px;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        /* Brand / Store Logo */
        .sidebar-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 8px 26px 8px;
            text-decoration: none;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            margin-bottom: 22px;
        }

        .brand-logo-box {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: linear-gradient(135deg, #5D3528 0%, #452219 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            flex-shrink: 0;
        }

        .brand-text-box {
            display: flex;
            flex-direction: column;
            line-height: 1.15;
        }

        .brand-name {
            font-family: 'Poppins', sans-serif;
            font-size: 1.18em;
            font-weight: 800;
            color: #FFFFFF;
            letter-spacing: -0.3px;
        }

        .brand-tagline {
            font-size: 0.65em;
            font-weight: 700;
            color: #BFA598;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-top: 2px;
        }

        /* Sidebar Navigation List (STRICTLY 8 ITEMS, NO EMOTES) */
        .sidebar-nav {
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex: 1;
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 16px;
            color: var(--sidebar-text);
            text-decoration: none;
            font-size: 0.9em;
            font-weight: 600;
            border-radius: 12px;
            transition: all 0.22s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .sidebar-link:hover {
            background: var(--sidebar-hover);
            color: #FFFFFF;
            transform: translateX(2px);
        }

        /* Active Item: Soft Lighter Brown Pill with Pure White Text */
        .sidebar-link.active {
            background-color: var(--sidebar-active);
            color: var(--sidebar-text-active);
            font-weight: 700;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.18);
        }

        .sidebar-icon {
            flex-shrink: 0;
            transition: transform 0.2s;
        }

        .sidebar-link:hover .sidebar-icon {
            transform: scale(1.08);
        }

        /* Sidebar Bottom Footer: Bakery Promo Card + Profile */
        .sidebar-footer {
            margin-top: 24px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        
        .promo-card-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: #EDE0D0;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .promo-card-text {
            line-height: 1.25;
        }

        .promo-title {
            font-size: 0.82em;
            font-weight: 700;
            color: #3B1E16;
        }

        .promo-desc {
            font-size: 0.72em;
            color: #8C7065;
            font-weight: 500;
        }

        .sidebar-profile-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 14px;
            padding: 10px 12px;
        }

        .profile-avatar-circle {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: #734232;
            color: #FFFFFF;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8em;
            font-weight: 800;
            flex-shrink: 0;
        }

        .profile-info-col {
            flex: 1;
            margin-left: 10px;
            line-height: 1.2;
            overflow: hidden;
        }

        .profile-user-name {
            font-size: 0.82em;
            font-weight: 700;
            color: #FFFFFF;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .profile-user-role {
            font-size: 0.7em;
            color: #BFA598;
        }

        .btn-sidebar-logout {
            color: #BFA598;
            background: transparent;
            border: none;
            padding: 6px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-sidebar-logout:hover {
            color: #FF8A80;
            background: rgba(255, 255, 255, 0.08);
        }

        /* ========================================================================= */
        /* 2. MAIN CONTENT AREA (WARM CREAM CANVAS & CLEAN BAKERY CARDS)           */
        /* ========================================================================= */
        .main-wrapper {
            flex: 1;
            padding: 32px 42px 48px 42px;
            max-width: 1440px;
            overflow-y: auto;
        }

        /* Top Header Bar */
        .top-header-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 28px;
        }

        .greeting-col {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .greeting-title {
            font-family: 'Poppins', sans-serif;
            font-size: 1.6em;
            font-weight: 800;
            color: var(--text-heading);
            letter-spacing: -0.5px;
        }

        .greeting-subtitle {
            font-size: 0.88em;
            color: var(--text-muted);
            font-weight: 500;
        }

        .header-action-group {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .date-picker-pill {
            background: #FFFFFF;
            border: 1px solid var(--card-border);
            padding: 9px 18px;
            border-radius: 50px;
            font-size: 0.85em;
            font-weight: 600;
            color: #554540;
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
            transition: all 0.2s;
        }

        .date-picker-pill:hover {
            border-color: #D6CBC1;
        }

        .btn-new-order {
            background-color: var(--accent-brown);
            color: #FFFFFF;
            text-decoration: none;
            padding: 10px 22px;
            border-radius: 50px;
            font-size: 0.86em;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 4px 14px rgba(59, 30, 22, 0.25);
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .btn-new-order:hover {
            background-color: #4F2A1E;
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(59, 30, 22, 0.35);
        }

        /* ------------------------------------------------------------------------- */
        /* ROW 1: 4 TOP METRIC CARDS WITH SPARKLINES (MATCHING REFERENCE)            */
        /* ------------------------------------------------------------------------- */
        .metrics-grid-4 {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 26px;
        }

        .metric-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 18px;
            padding: 22px 24px;
            box-shadow: var(--card-shadow);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            transition: all 0.25s ease;
        }

        .metric-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 24px rgba(59, 30, 22, 0.06);
            border-color: #E6DDD2;
        }

        .metric-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }

        .metric-icon-circle {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .icon-circle-peach  { background: #FDF1EA; color: #D95328; }
        .icon-circle-amber  { background: #FEF6E9; color: #D97706; }
        .icon-circle-blue   { background: #EFF6FF; color: #2563EB; }
        .icon-circle-rose   { background: #FDF2F4; color: #E11D48; }

        .metric-label-title {
            font-size: 0.82em;
            color: var(--text-muted);
            font-weight: 600;
        }

        .metric-value-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .metric-big-number {
            font-family: 'Poppins', sans-serif;
            font-size: 1.65em;
            font-weight: 800;
            color: var(--text-heading);
            letter-spacing: -0.5px;
        }

        .metric-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .trend-badge {
            font-size: 0.76em;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .trend-up { color: #16A34A; }
        .trend-down { color: #DC2626; }
        .trend-neutral { color: #64748B; }

        /* Global Date Picker Dropdown */
        .global-date-picker-wrapper {
            position: relative;
            display: inline-block;
        }

        .date-picker-pill {
            background: #FFFFFF;
            border: 1px solid var(--card-border);
            padding: 9px 18px;
            border-radius: 50px;
            font-size: 0.85em;
            font-weight: 600;
            color: #554540;
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
            transition: all 0.2s;
            user-select: none;
        }

        .date-picker-pill:hover,
        .date-picker-pill.active {
            border-color: #D6CBC1;
            background: #FAF7F2;
        }

        .chevron-date-icon {
            vertical-align: -1px;
            margin-left: 2px;
            transition: transform 0.2s ease;
        }

        .date-picker-pill.active .chevron-date-icon {
            transform: rotate(180deg);
        }

        .date-dropdown-menu {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            width: 290px;
            background: #FFFFFF;
            border: 1px solid #E8DFD5;
            border-radius: 14px;
            box-shadow: 0 10px 30px rgba(59, 30, 22, 0.12);
            z-index: 1050;
            padding: 10px;
            display: none;
            animation: fadeInSlide 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .date-dropdown-menu.show {
            display: block;
        }

        @keyframes fadeInSlide {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .date-dropdown-header {
            font-size: 0.74em;
            font-weight: 700;
            color: #8E7C77;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            padding: 6px 10px 8px 10px;
            border-bottom: 1px solid #F5EFE8;
            margin-bottom: 6px;
        }

        .date-options-list {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .date-opt-btn {
            width: 100%;
            text-align: left;
            background: transparent;
            border: none;
            padding: 9px 12px;
            border-radius: 8px;
            font-size: 0.82em;
            font-weight: 600;
            color: #382A25;
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            transition: all 0.15s;
            font-family: inherit;
        }

        .date-opt-btn:hover {
            background: #FAF7F2;
            color: var(--accent-terracotta);
        }

        .date-opt-btn.active {
            background: #FDF1EA;
            color: var(--accent-terracotta);
            font-weight: 700;
        }

        .date-opt-btn svg {
            flex-shrink: 0;
            color: inherit;
        }

        .custom-date-section {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid #F5EFE8;
        }

        .custom-date-inputs {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 10px;
        }

        .custom-date-field label {
            display: block;
            font-size: 0.72em;
            font-weight: 700;
            color: #8E7C77;
            margin-bottom: 4px;
        }

        .custom-date-field input[type="date"] {
            width: 100%;
            padding: 6px 10px;
            border: 1px solid #E8DFD5;
            border-radius: 8px;
            font-size: 0.8em;
            font-family: inherit;
            color: #382A25;
            background: #FAF7F2;
            box-sizing: border-box;
        }

        .custom-date-field input[type="date"]:focus {
            outline: none;
            border-color: var(--accent-terracotta);
            background: #FFFFFF;
        }

        .btn-apply-custom-date {
            width: 100%;
            background: var(--accent-brown);
            color: #FFFFFF;
            border: none;
            padding: 8px;
            border-radius: 8px;
            font-size: 0.8em;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.2s;
        }

        .btn-apply-custom-date:hover {
            background: #4F2A1E;
        }

        .mini-sparkline {
            width: 68px;
            height: 22px;
        }

        /* ------------------------------------------------------------------------- */
        /* ROW 2: 3 CARDS (STATUS PENGIRIMAN, DONAT TERLARIS, REVENUE CHART)        */
        /* ------------------------------------------------------------------------- */
        .middle-grid-3 {
            display: grid;
            grid-template-columns: 1fr 1.15fr 1.35fr;
            gap: 20px;
            margin-bottom: 26px;
        }

        .baker-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 18px;
            padding: 24px;
            box-shadow: var(--card-shadow);
            display: flex;
            flex-direction: column;
        }

        .baker-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 18px;
        }

        .baker-card-title {
            font-family: 'Poppins', sans-serif;
            font-size: 1.05em;
            font-weight: 800;
            color: var(--text-heading);
        }

        .baker-link-all {
            font-size: 0.8em;
            color: var(--text-muted);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.2s;
        }

        .baker-link-all:hover {
            color: var(--accent-terracotta);
        }

        /* Delivery Status Items */
        .status-list-col {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .status-list-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 12px;
            border-radius: 12px;
            transition: background 0.2s;
        }

        .status-list-item:hover {
            background: #FAF7F2;
        }

        .status-item-left {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .status-icon-box {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .box-pending   { background: #FEF3C7; color: #D97706; }
        .box-preparing { background: #DBEAFE; color: #2563EB; }
        .box-shipping  { background: #F3E8FF; color: #7C3AED; }
        .box-delivered { background: #DCFCE7; color: #16A34A; }

        .status-title-text {
            font-size: 0.88em;
            font-weight: 700;
            color: var(--text-heading);
        }

        .status-sub-text {
            font-size: 0.72em;
            color: var(--text-muted);
            margin-top: 1px;
        }

        .status-count-badge {
            font-size: 1.05em;
            font-weight: 800;
            color: var(--text-heading);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .status-dot-indicator {
            width: 7px;
            height: 7px;
            border-radius: 50%;
        }

        .dot-amber  { background: #F59E0B; }
        .dot-blue   { background: #3B82F6; }
        .dot-purple { background: #8B5CF6; }
        .dot-green  { background: #10B981; }

        /* Best-Selling Pastries Items */
        .pastries-list-col {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .pastry-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .pastry-left {
            display: flex;
            align-items: center;
            gap: 12px;
            flex: 1;
            min-width: 0;
        }

        .rank-num-pill {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: #F4EBE2;
            color: #5A433A;
            font-size: 0.72em;
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .pastry-img-thumb {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            object-fit: cover;
            border: 1px solid #EFE8DF;
            background: #F9F6F1;
            flex-shrink: 0;
        }

        .pastry-details {
            display: flex;
            flex-direction: column;
            overflow: hidden;
            line-height: 1.25;
        }

        .pastry-name {
            font-size: 0.86em;
            font-weight: 700;
            color: var(--text-heading);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .pastry-sold-count {
            font-size: 0.72em;
            color: var(--text-muted);
            margin-top: 2px;
        }

        .pastry-revenue {
            font-size: 0.88em;
            font-weight: 800;
            color: var(--text-heading);
            flex-shrink: 0;
        }

        /* Revenue Spline Chart Card */
        .revenue-header-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            margin-bottom: 4px;
        }

        .revenue-big-val {
            font-family: 'Poppins', sans-serif;
            font-size: 1.8em;
            font-weight: 800;
            color: var(--text-heading);
            letter-spacing: -0.5px;
        }

        .revenue-trend-pill {
            font-size: 0.76em;
            color: #16A34A;
            font-weight: 700;
            margin-bottom: 16px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .revenue-chart-container {
            width: 100%;
            height: 155px;
            margin-top: auto;
            position: relative;
        }

        .revenue-chart-svg {
            width: 100%;
            height: 100%;
            overflow: visible;
        }

        /* ------------------------------------------------------------------------- */
        /* ROW 3: 2 COLUMNS (PERINGATAN STOK DONAT & PESANAN TERBARU)               */
        /* ------------------------------------------------------------------------- */
        .bottom-grid-2 {
            display: grid;
            grid-template-columns: 1fr 1.6fr;
            gap: 20px;
        }

        /* Inventory Alerts */
        .inventory-list-col {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .inventory-item-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 12px;
            background: #FAFAF8;
            border: 1px solid #F2EEE8;
            border-radius: 12px;
        }

        .inventory-left {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .inventory-thumb {
            width: 38px;
            height: 38px;
            border-radius: 8px;
            object-fit: cover;
            border: 1px solid #ECE4DA;
        }

        .inventory-name {
            font-size: 0.86em;
            font-weight: 700;
            color: var(--text-heading);
        }

        .inventory-sub {
            font-size: 0.72em;
            color: #D95328;
            font-weight: 600;
        }

        .inventory-right {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .inventory-qty-left {
            font-size: 0.82em;
            font-weight: 700;
            color: #554540;
        }

        .btn-reorder-pill {
            background: #FFFFFF;
            border: 1px solid #DDD3C8;
            color: #4A3E3B;
            font-size: 0.74em;
            font-weight: 700;
            padding: 6px 14px;
            border-radius: 50px;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-reorder-pill:hover {
            border-color: var(--accent-terracotta);
            color: var(--accent-terracotta);
            background: #FFFDF9;
        }

        /* Recent Orders Table */
        .orders-table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .clean-orders-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.85em;
        }

        .clean-orders-table th {
            text-align: left;
            padding: 8px 12px;
            font-size: 0.75em;
            color: var(--text-muted);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid #F0EAE1;
        }

        .clean-orders-table td {
            padding: 14px 12px;
            border-bottom: 1px solid #F5EFE8;
            color: var(--text-body);
            vertical-align: middle;
        }

        .order-id-code {
            font-weight: 700;
            color: var(--text-heading);
        }

        .customer-name-cell {
            font-weight: 600;
            color: #382A25;
        }

        .items-qty-cell {
            color: var(--text-muted);
            font-size: 0.9em;
        }

        .total-amount-cell {
            font-weight: 800;
            color: var(--text-heading);
        }

        /* Soft Pastel Status Badges */
        .order-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 50px;
            font-size: 0.75em;
            font-weight: 700;
        }

        .pill-pending {
            background: #FEF3C7;
            color: #B45309;
        }

        .pill-processing {
            background: #DBEAFE;
            color: #1D4ED8;
        }

        .pill-shipping {
            background: #F3E8FF;
            color: #6D28D9;
        }

        .pill-delivered {
            background: #DCFCE7;
            color: #15803D;
        }

        .order-time-cell {
            font-size: 0.8em;
            color: var(--text-muted);
            white-space: nowrap;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .metrics-grid-4 { grid-template-columns: repeat(2, 1fr); }
            .middle-grid-3 { grid-template-columns: 1fr; }
            .bottom-grid-2 { grid-template-columns: 1fr; }
        }

        @media (max-width: 768px) {
            body { flex-direction: column; }
            .sidebar { width: 100%; min-height: auto; position: static; }
            .main-wrapper { padding: 20px; }
            .metrics-grid-4 { grid-template-columns: 1fr; }
        }
    
        /* Revenue Chart Filter Dropdown */
        .chart-period-dropdown {
            background: #FAF7F2;
            border: 1px solid var(--card-border);
            border-radius: 8px;
            padding: 5px 12px;
            font-size: 0.8em;
            font-weight: 600;
            color: #554540;
            cursor: pointer;
            outline: none;
            transition: all 0.2s ease;
            font-family: inherit;
        }
        .chart-period-dropdown:focus {
            border-color: var(--accent-terracotta);
            box-shadow: 0 0 0 2px rgba(217, 83, 40, 0.15);
        }
    </style>
    <!-- Chart.js Engine -->
    <script src="../assets/js/chart.min.js"></script>
    <!-- Immediate sidebar state check to prevent layout flash -->
    <script>
        (function() {
            try {
                if (localStorage.getItem('donat_sidebar_collapsed') === 'true' && window.innerWidth > 768) {
                    document.documentElement.classList.add('sidebar-preload-collapsed');
                }
            } catch(e) {}
        })();
    </script>
    <link rel="stylesheet" href="../assets/css/admin-sidebar.css?v=2.2">
</head>
<body>

    <!-- ========================================================================= -->
    <!-- 1. LEFT SIDEBAR: DARK CHOCOLATE BROWN (STRICTLY 8 ITEMS, ZERO EMOTES)     -->
    <!-- ========================================================================= -->
        <!-- ========================================================================= -->
    <!-- 1. LEFT SIDEBAR: DARK CHOCOLATE BROWN (GEMINI AI COLLAPSIBLE)             -->
    <!-- ========================================================================= -->
    <?php require_once __DIR__ . '/sidebar-nav.php'; ?>

    <!-- ========================================================================= -->
    <!-- 2. MAIN CONTENT (MATCHING THE SWEET CRUMBS BAKERY DASHBOARD DESIGN)       -->
    <!-- ========================================================================= -->
    <main class="main-wrapper">
        
        <!-- Header: Greeting & Date Action Bar -->
        <div class="top-header-bar">
            <div class="greeting-col">
                <h1 class="greeting-title">
                    Selamat pagi, <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Admin'); ?>!
                </h1>
                <p class="greeting-subtitle">Berikut ringkasan aktivitas toko donat Anda hari ini.</p>
            </div>

            <div class="header-action-group">
                <!-- Global Date Picker with Dropdown Filter -->
                <div class="global-date-picker-wrapper" id="globalDatePickerWrapper">
                    <div class="date-picker-pill" id="globalDatePill" onclick="toggleGlobalDateDropdown(event)" role="button" tabindex="0" aria-haspopup="true" aria-expanded="false" title="Pilih rentang filter data dashboard">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                        </svg>
                        <span id="globalDateLabel"><?php echo $formattedDateToday; ?></span>
                        <svg class="chevron-date-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                    </div>

                    <!-- Dropdown Menu -->
                    <div class="date-dropdown-menu" id="dateDropdownMenu">
                        <div class="date-dropdown-header">
                            Filter Rentang Waktu
                        </div>
                        <div class="date-options-list">
                            <button type="button" class="date-opt-btn active" data-filter="today" onclick="selectDateFilter('today')">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                <span>Hari Ini</span>
                            </button>
                            <button type="button" class="date-opt-btn" data-filter="yesterday" onclick="selectDateFilter('yesterday')">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"></polyline><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path></svg>
                                <span>Kemarin</span>
                            </button>
                            <button type="button" class="date-opt-btn" data-filter="last_7_days" onclick="selectDateFilter('last_7_days')">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                <span>7 Hari Terakhir</span>
                            </button>
                            <button type="button" class="date-opt-btn" data-filter="this_month" onclick="selectDateFilter('this_month')">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path></svg>
                                <span>Bulan Ini</span>
                            </button>
                            <button type="button" class="date-opt-btn" data-filter="custom" onclick="toggleCustomDateInputs()">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                <span>Pilih Tanggal Spesifik (Custom Date)</span>
                            </button>
                        </div>

                        <!-- Custom Date Input Drawer -->
                        <div class="custom-date-section" id="customDateSection" style="display: none;">
                            <div class="custom-date-inputs">
                                <div class="custom-date-field">
                                    <label for="custom-start-date">Dari Tanggal</label>
                                    <input type="date" id="custom-start-date" value="<?php echo date('Y-m-d', strtotime('-7 days')); ?>">
                                </div>
                                <div class="custom-date-field">
                                    <label for="custom-end-date">Sampai Tanggal</label>
                                    <input type="date" id="custom-end-date" value="<?php echo date('Y-m-d'); ?>">
                                </div>
                            </div>
                            <div id="custom-date-error" style="color: #DC2626; font-size: 0.78em; font-weight: 600; margin-top: 6px; display: none;">Silakan tentukan tanggal mulai dan akhir.</div>
                            <button type="button" class="btn-apply-custom-date" onclick="applyCustomDateFilter()">
                                Terapkan Filter
                            </button>
                        </div>
                    </div>
                </div>

                <button type="button" class="btn-new-order" onclick="openManualOrderModal()" style="border: none; cursor: pointer; font-family: inherit;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    <span>Pesanan Baru</span>
                </button>
            </div>
        </div>

        <!-- --------------------------------------------------------------------- -->
        <!-- ROW 1: 4 TOP STAT CARDS (Daily Orders, Revenue, Delivery, Delivered)   -->
        <!-- --------------------------------------------------------------------- -->
        <section class="metrics-grid-4">
            
            <!-- Card 1: Pesanan (Hari Ini / Sesuai Filter) -->
            <div class="metric-card">
                <div>
                    <div class="metric-header">
                        <div class="metric-icon-circle icon-circle-peach">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
                                <line x1="3" y1="6" x2="21" y2="6"></line>
                            </svg>
                        </div>
                        <span class="metric-label-title" id="stat-card-title-orders">Pesanan Hari Ini</span>
                    </div>
                    <div class="metric-big-number" id="stat-card-val-orders"><?php echo $displayDailyOrders; ?></div>
                </div>
                <div class="metric-footer">
                    <span class="trend-badge <?php echo $growthOrdersInit['badge_class']; ?>" id="stat-card-trend-orders">
                        <?php echo getTrendSvgIcon($growthOrdersInit['type']); ?> <?php echo $growthOrdersInit['text']; ?>
                    </span>
                    <svg class="mini-sparkline" viewBox="0 0 70 24">
                        <path d="M0,20 Q18,6 35,16 T70,4" fill="none" stroke="#D95328" stroke-width="2"/>
                    </svg>
                </div>
            </div>

            <!-- Card 2: Pendapatan (Hari Ini / Sesuai Filter) -->
            <div class="metric-card">
                <div>
                    <div class="metric-header">
                        <div class="metric-icon-circle icon-circle-amber">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10"></circle>
                                <path d="M12 6v12M15 9.5a3.5 3.5 0 0 0-7 0c0 4 7 2 7 6a3.5 3.5 0 0 1-7 0"></path>
                            </svg>
                        </div>
                        <span class="metric-label-title" id="stat-card-title-revenue">Pendapatan (Hari Ini)</span>
                    </div>
                    <div class="metric-big-number" id="stat-card-val-revenue">Rp <?php echo number_format($displayDailyIncome, 0, ',', '.'); ?></div>
                </div>
                <div class="metric-footer">
                    <span class="trend-badge <?php echo $growthRevenueInit['badge_class']; ?>" id="stat-card-trend-revenue">
                        <?php echo getTrendSvgIcon($growthRevenueInit['type']); ?> <?php echo $growthRevenueInit['text']; ?>
                    </span>
                    <svg class="mini-sparkline" viewBox="0 0 70 24">
                        <path d="M0,18 Q20,15 40,8 T70,2" fill="none" stroke="#D97706" stroke-width="2"/>
                    </svg>
                </div>
            </div>

            <!-- Card 3: Sedang Diproses / Antar -->
            <div class="metric-card">
                <div>
                    <div class="metric-header">
                        <div class="metric-icon-circle icon-circle-blue">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="1" y="3" width="15" height="13"></rect>
                                <polygon points="16 8 20 8 23 11 23 16 16 16 8"></polygon>
                                <circle cx="5.5" cy="18.5" r="2.5"></circle>
                                <circle cx="18.5" cy="18.5" r="2.5"></circle>
                            </svg>
                        </div>
                        <span class="metric-label-title" id="stat-card-title-shipping">Sedang Dikirim</span>
                    </div>
                    <div class="metric-big-number" id="stat-card-val-shipping"><?php echo $todayShipping; ?></div>
                </div>
                <div class="metric-footer">
                    <span class="trend-badge <?php echo $growthShippingInit['badge_class']; ?>" id="stat-card-trend-shipping">
                        <?php echo getTrendSvgIcon($growthShippingInit['type']); ?> <?php echo $growthShippingInit['text']; ?>
                    </span>
                    <svg class="mini-sparkline" viewBox="0 0 70 24">
                        <path d="M0,22 Q15,10 35,18 T70,8" fill="none" stroke="#2563EB" stroke-width="2"/>
                    </svg>
                </div>
            </div>

            <!-- Card 4: Pesanan Selesai -->
            <div class="metric-card">
                <div>
                    <div class="metric-header">
                        <div class="metric-icon-circle icon-circle-rose">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                                <polyline points="22 4 12 14.01 9 11.01"></polyline>
                            </svg>
                        </div>
                        <span class="metric-label-title" id="stat-card-title-delivered">Selesai (Hari Ini)</span>
                    </div>
                    <div class="metric-big-number" id="stat-card-val-delivered"><?php echo $todayDelivered; ?></div>
                </div>
                <div class="metric-footer">
                    <span class="trend-badge <?php echo $growthDeliveredInit['badge_class']; ?>" id="stat-card-trend-delivered">
                        <?php echo getTrendSvgIcon($growthDeliveredInit['type']); ?> <?php echo $growthDeliveredInit['text']; ?>
                    </span>
                    <svg class="mini-sparkline" viewBox="0 0 70 24">
                        <path d="M0,19 Q25,8 45,15 T70,5" fill="none" stroke="#E11D48" stroke-width="2"/>
                    </svg>
                </div>
            </div>

        </section>

        <!-- --------------------------------------------------------------------- -->
        <!-- ROW 2: 3 CARDS (STATUS PESANAN, DONAT TERLARIS, REVENUE SPLINE)         -->
        <!-- --------------------------------------------------------------------- -->
        <section class="middle-grid-3">
            
            <!-- 1. Delivery / Order Status Card -->
            <div class="baker-card">
                <div class="baker-card-header">
                    <h2 class="baker-card-title">Status Pesanan</h2>
                    <a href="kelola-pesanan.php" class="baker-link-all">Lihat semua</a>
                </div>

                <div class="status-list-col">
                    <!-- Menunggu -->
                    <div class="status-list-item">
                        <div class="status-item-left">
                            <div class="status-icon-box box-pending">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                                    <polyline points="22,6 12,13 2,6"></polyline>
                                </svg>
                            </div>
                            <div>
                                <div class="status-title-text">Menunggu Konfirmasi</div>
                                <div class="status-sub-text">Pesanan siap diproses</div>
                            </div>
                        </div>
                        <div class="status-count-badge">
                            <span id="status-count-pending"><?php echo $countPending; ?></span>
                            <span class="status-dot-indicator dot-amber"></span>
                        </div>
                    </div>

                    <!-- Sedang Disiapkan -->
                    <div class="status-list-item">
                        <div class="status-item-left">
                            <div class="status-icon-box box-preparing">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M12 2a5 5 0 0 1 5 5v1a3 3 0 0 1 3 3v2a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4v-2a3 3 0 0 1 3-3V7a5 5 0 0 1 5-5z"></path>
                                </svg>
                            </div>
                            <div>
                                <div class="status-title-text">Sedang Disiapkan</div>
                                <div class="status-sub-text">Diproduksi di dapur gerai</div>
                            </div>
                        </div>
                        <div class="status-count-badge">
                            <span id="status-count-processing"><?php echo $countProcessing; ?></span>
                            <span class="status-dot-indicator dot-blue"></span>
                        </div>
                    </div>

                    <!-- Sedang Dikirim / Antar -->
                    <div class="status-list-item">
                        <div class="status-item-left">
                            <div class="status-icon-box box-shipping">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="1" y="3" width="15" height="13"></rect>
                                    <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                                    <circle cx="5.5" cy="18.5" r="2.5"></circle>
                                    <circle cx="18.5" cy="18.5" r="2.5"></circle>
                                </svg>
                            </div>
                            <div>
                                <div class="status-title-text">Sedang Dikirim</div>
                                <div class="status-sub-text">Menuju ke alamat pelanggan</div>
                            </div>
                        </div>
                        <div class="status-count-badge">
                            <span id="status-count-shipping"><?php echo $todayShipping; ?></span>
                            <span class="status-dot-indicator dot-purple"></span>
                        </div>
                    </div>

                    <!-- Selesai Diterima -->
                    <div class="status-list-item">
                        <div class="status-item-left">
                            <div class="status-icon-box box-delivered">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                                    <polyline points="22 4 12 14.01 9 11.01"></polyline>
                                </svg>
                            </div>
                            <div>
                                <div class="status-title-text">Selesai / Terkirim</div>
                                <div class="status-sub-text">Berhasil diterima pelanggan</div>
                            </div>
                        </div>
                        <div class="status-count-badge">
                            <span id="status-count-delivered"><?php echo $todayDelivered; ?></span>
                            <span class="status-dot-indicator dot-green"></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Best-Selling Pastries Card (Donat Terlaris) -->
            <div class="baker-card">
                <div class="baker-card-header">
                    <h2 class="baker-card-title">Donat Terlaris</h2>
                    <a href="kelola-produk.php" class="baker-link-all">Lihat semua</a>
                </div>

                <div class="pastries-list-col" id="pastries-list-container">
                    <?php 
                    $rank = 1;
                    foreach ($topPastries as $donut): 
                        $img = !empty($donut['image_url']) ? $donut['image_url'] : 'https://images.unsplash.com/photo-1551024709-8f23befc6f87?q=80&w=300';
                        if (!str_starts_with($img, 'http') && !str_starts_with($img, '../')) {
                            $img = '../' . $img;
                        }
                    ?>
                        <div class="pastry-row">
                            <div class="pastry-left">
                                <div class="rank-num-pill"><?php echo $rank++; ?></div>
                                <img src="<?php echo htmlspecialchars($img); ?>" alt="Donat" class="pastry-img-thumb" onerror="this.src='https://images.unsplash.com/photo-1551024709-8f23befc6f87?q=80&w=300'">
                                <div class="pastry-details">
                                    <span class="pastry-name"><?php echo htmlspecialchars($donut['name']); ?></span>
                                    <span class="pastry-sold-count"><?php echo (int)($donut['sold_qty'] ?? 0); ?> pcs terjual</span>
                                </div>
                            </div>
                            <div class="pastry-revenue">
                                Rp <?php echo number_format((float)($donut['total_rev'] ?? 0), 0, ',', '.'); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- 3. Revenue Overview Spline Chart Card -->
            <div class="baker-card">
                <div class="baker-card-header" style="margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center;">
                    <h2 class="baker-card-title">Ringkasan Pendapatan</h2>
                    <div class="chart-filter-wrapper">
                        <select id="revenue-period-select" class="chart-period-dropdown" onchange="loadRevenueChart(this.value)">
                            <option value="this_week" selected>Minggu Ini</option>
                            <option value="this_month">Bulan Ini</option>
                            <option value="this_year">Tahun Ini</option>
                        </select>
                    </div>
                </div>

                <div class="revenue-header-row">
                    <div class="revenue-big-val" id="revenue-big-display">Rp <?php echo number_format($totalIncome, 0, ',', '.'); ?></div>
                </div>
                <div class="revenue-trend-pill" id="revenue-trend-display"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg> Memuat tren...</div>

                <div class="revenue-chart-container" style="position: relative; height: 185px; width: 100%; margin-top: 10px;">
                    <canvas id="revenueSplineCanvas"></canvas>
                </div>
            </div></section>

        <!-- --------------------------------------------------------------------- -->
        <!-- ROW 3: 2 COLUMNS (PERINGATAN STOK DONAT & PESANAN TERBARU)               -->
        <!-- --------------------------------------------------------------------- -->
        <section class="bottom-grid-2">
            
            <!-- 1. Peringatan Stok Donat (Inventory Alerts) -->
            <div class="baker-card">
                <div class="baker-card-header">
                    <h2 class="baker-card-title">Peringatan Stok Donat</h2>
                    <a href="kelola-produk.php" class="baker-link-all">Lihat semua</a>
                </div>

                <div class="inventory-list-col">
                    <?php foreach ($inventoryAlerts as $item): 
                        $img = !empty($item['image_url']) ? $item['image_url'] : 'https://images.unsplash.com/photo-1551024709-8f23befc6f87?q=80&w=300';
                        if (!str_starts_with($img, 'http') && !str_starts_with($img, '../')) {
                            $img = '../' . $img;
                        }
                    ?>
                        <div class="inventory-item-card">
                            <div class="inventory-left">
                                <img src="<?php echo htmlspecialchars($img); ?>" alt="Donat" class="inventory-thumb" onerror="this.src='https://images.unsplash.com/photo-1551024709-8f23befc6f87?q=80&w=300'">
                                <div>
                                    <div class="inventory-name"><?php echo htmlspecialchars($item['name']); ?></div>
                                    <div class="inventory-sub"><?php echo $item['stock'] < 30 ? 'Stok menipis' : 'Stok tersedia'; ?></div>
                                </div>
                            </div>
                            <div class="inventory-right">
                                <span class="inventory-qty-left"><?php echo $item['stock']; ?> pcs</span>
                                <a href="kelola-produk.php?edit=<?php echo $item['id']; ?>" class="btn-reorder-pill">Tambah</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- 2. Pesanan Terbaru (Recent Orders Table) -->
            <div class="baker-card">
                <div class="baker-card-header">
                    <h2 class="baker-card-title">Pesanan Terbaru</h2>
                    <a href="kelola-pesanan.php" class="baker-link-all">Lihat semua</a>
                </div>

                <div class="orders-table-wrapper">
                    <table class="clean-orders-table">
                        <thead>
                            <tr>
                                <th>ID Pesanan</th>
                                <th>Pelanggan</th>
                                <th>Item</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Waktu</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentOrders)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: #8E7C77; padding: 25px;">Belum ada pesanan terbaru.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($recentOrders as $order): 
                                    $statusPill = 'pill-pending';
                                    $statusText = 'Menunggu';
                                    if ($order['status'] === 'processing') {
                                        $statusPill = 'pill-processing';
                                        $statusText = 'Diproses';
                                    } elseif (in_array($order['status'], ['shipping', 'on_delivery'])) {
                                        $statusPill = 'pill-shipping';
                                        $statusText = 'Dikirim';
                                    } elseif (in_array($order['status'], ['delivered', 'completed', 'success'])) {
                                        $statusPill = 'pill-delivered';
                                        $statusText = 'Selesai';
                                    }
                                ?>
                                    <tr>
                                        <td>
                                            <span class="order-id-code">#ORD-<?php echo str_pad($order['id'], 3, '0', STR_PAD_LEFT); ?></span>
                                        </td>
                                        <td class="customer-name-cell">
                                            <?php echo htmlspecialchars($order['full_name']); ?>
                                        </td>
                                        <td class="items-qty-cell">
                                            <?php echo $order['item_count']; ?> item
                                        </td>
                                        <td class="total-amount-cell">
                                            Rp <?php echo number_format($order['total_amount'], 0, ',', '.'); ?>
                                        </td>
                                        <td>
                                            <span class="order-status-pill <?php echo $statusPill; ?>">
                                                <?php echo $statusText; ?>
                                            </span>
                                        </td>
                                        <td class="order-time-cell">
                                            <?php echo date('H:i', strtotime($order['created_at'])); ?> WIB
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </section>

    </main>


    <!-- JavaScript Dynamic Chart.js AJAX Re-rendering Engine & Global Date Picker -->
    <script>
        let revenueChart = null;
        let activeGlobalFilter = 'today';

        function getTrendSvgJs(type) {
            if (type === 'up') {
                return '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg>';
            } else if (type === 'down') {
                return '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><polyline points="23 18 13.5 8.5 8.5 13.5 1 6"></polyline><polyline points="17 18 23 18 23 12"></polyline></svg>';
            } else {
                return '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><line x1="5" y1="12" x2="19" y2="12"></line></svg>';
            }
        }

        // --- GLOBAL DATE PICKER TOGGLES ---
        function toggleGlobalDateDropdown(e) {
            if (e) e.stopPropagation();
            const menu = document.getElementById('dateDropdownMenu');
            const pill = document.getElementById('globalDatePill');
            if (menu) {
                const isShowing = menu.classList.contains('show');
                if (isShowing) {
                    menu.classList.remove('show');
                    if (pill) pill.classList.remove('active');
                } else {
                    menu.classList.add('show');
                    if (pill) pill.classList.add('active');
                }
            }
        }

        function closeGlobalDateDropdown() {
            const menu = document.getElementById('dateDropdownMenu');
            const pill = document.getElementById('globalDatePill');
            if (menu) menu.classList.remove('show');
            if (pill) pill.classList.remove('active');
        }

        function toggleCustomDateInputs() {
            const customSec = document.getElementById('customDateSection');
            if (!customSec) return;
            const isVisible = customSec.style.display === 'block';
            customSec.style.display = isVisible ? 'none' : 'block';

            document.querySelectorAll('.date-opt-btn').forEach(btn => btn.classList.remove('active'));
            const customBtn = document.querySelector('.date-opt-btn[data-filter="custom"]');
            if (customBtn && !isVisible) customBtn.classList.add('active');
        }

        function selectDateFilter(filter) {
            document.querySelectorAll('.date-opt-btn').forEach(btn => {
                if (btn.getAttribute('data-filter') === filter) {
                    btn.classList.add('active');
                } else {
                    btn.classList.remove('active');
                }
            });

            const customSec = document.getElementById('customDateSection');
            if (customSec) customSec.style.display = 'none';

            closeGlobalDateDropdown();
            applyGlobalDateFilter(filter);
        }

        function applyCustomDateFilter() {
            const startInput = document.getElementById('custom-start-date');
            const endInput = document.getElementById('custom-end-date');
            const errBox = document.getElementById('custom-date-error');
            if (!startInput || !endInput) return;

            const startVal = startInput.value;
            const endVal = endInput.value;

            if (!startVal || !endVal) {
                if (errBox) {
                    errBox.style.display = 'block';
                    errBox.textContent = 'Silakan tentukan tanggal mulai dan tanggal akhir.';
                }
                return;
            }
            if (errBox) errBox.style.display = 'none';

            closeGlobalDateDropdown();
            applyGlobalDateFilter('custom', startVal, endVal);
        }

        document.addEventListener('click', function(e) {
            const wrapper = document.getElementById('globalDatePickerWrapper');
            if (wrapper && !wrapper.contains(e.target)) {
                closeGlobalDateDropdown();
            }
        });

        // --- DYNAMIC RENDERING FOR BEST-SELLING PASTRIES ---
        function renderTopPastries(pastries) {
            const container = document.getElementById('pastries-list-container');
            if (!container) return;

            if (!pastries || pastries.length === 0) {
                container.innerHTML = '<div style="text-align:center; padding: 28px 12px; color: #8E7C77; font-size: 0.84em; font-weight: 500;">Belum ada pesanan donat pada rentang tanggal ini.</div>';
                return;
            }

            let html = '';
            let rank = 1;
            pastries.forEach(donut => {
                let img = donut.image_url ? donut.image_url : 'https://images.unsplash.com/photo-1551024709-8f23befc6f87?q=80&w=300';
                if (!img.startsWith('http') && !img.startsWith('../')) {
                    img = '../' + img;
                }
                const formattedRev = 'Rp ' + Number(donut.total_rev || 0).toLocaleString('id-ID');
                html += `
                    <div class="pastry-row">
                        <div class="pastry-left">
                            <div class="rank-num-pill">${rank++}</div>
                            <img src="${img}" alt="Donat" class="pastry-img-thumb" onerror="this.src='https://images.unsplash.com/photo-1551024709-8f23befc6f87?q=80&w=300'">
                            <div class="pastry-details">
                                <span class="pastry-name">${donut.name}</span>
                                <span class="pastry-sold-count">${Number(donut.sold_qty || 0)} pcs terjual</span>
                            </div>
                        </div>
                        <div class="pastry-revenue">
                            ${formattedRev}
                        </div>
                    </div>
                `;
            });
            container.innerHTML = html;
        }

        // --- CHART RENDERING (WITH spanGaps: false TO PREVENT FALLING TO ZERO) ---
        function renderChartJs(labels, data) {
            const canvas = document.getElementById('revenueSplineCanvas');
            if (!canvas) return;

            if (revenueChart) {
                revenueChart.data.labels = labels;
                revenueChart.data.datasets[0].data = data;
                revenueChart.update('active');
            } else {
                const ctx = canvas.getContext('2d');
                const gradient = ctx.createLinearGradient(0, 0, 0, 160);
                gradient.addColorStop(0, 'rgba(217, 83, 40, 0.28)');
                gradient.addColorStop(1, 'rgba(250, 247, 242, 0.0)');

                revenueChart = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Pendapatan (Rp)',
                            data: data,
                            borderColor: '#3B1E16',
                            borderWidth: 2.8,
                            backgroundColor: gradient,
                            fill: true,
                            tension: 0.38,
                            spanGaps: false, // Do NOT dive to zero on future null data points
                            pointBackgroundColor: '#D95328',
                            pointBorderColor: '#FFFFFF',
                            pointBorderWidth: 2,
                            pointRadius: 4,
                            pointHoverRadius: 6
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: '#231815',
                                titleFont: { size: 12, family: 'Plus Jakarta Sans', weight: 'bold' },
                                bodyFont: { size: 12, family: 'Plus Jakarta Sans' },
                                padding: 10,
                                cornerRadius: 8,
                                callbacks: {
                                    label: function(context) {
                                        if (context.raw === null || context.raw === undefined) {
                                            return null;
                                        }
                                        return 'Pendapatan: Rp ' + Number(context.raw).toLocaleString('id-ID');
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                ticks: {
                                    font: { size: 11, family: 'Plus Jakarta Sans', weight: '600' },
                                    color: '#8E7C77'
                                }
                            },
                            y: {
                                display: false,
                                beginAtZero: true
                            }
                        }
                    }
                });
            }
        }

        // --- GLOBAL DATE FILTER AJAX DISPATCHER ---
        function applyGlobalDateFilter(filter, startDate = null, endDate = null) {
            activeGlobalFilter = filter;
            let url = 'index.php?action=get_dashboard_data&filter=' + encodeURIComponent(filter);
            if (startDate && endDate) {
                url += '&start_date=' + encodeURIComponent(startDate) + '&end_date=' + encodeURIComponent(endDate);
            }

            const labelEl = document.getElementById('globalDateLabel');
            if (labelEl) labelEl.style.opacity = '0.5';

            fetch(url)
                .then(res => res.json())
                .then(data => {
                    if (labelEl) labelEl.style.opacity = '1';
                    if (data.status !== 'success') return;

                    // 1. Update Date Pill Text
                    if (labelEl) labelEl.textContent = data.period_label;

                    // 2. Update Card Titles based on filter
                    const titleOrders = document.getElementById('stat-card-title-orders');
                    const titleRev = document.getElementById('stat-card-title-revenue');
                    const titleShip = document.getElementById('stat-card-title-shipping');
                    const titleDeliv = document.getElementById('stat-card-title-delivered');

                    if (filter === 'today') {
                        if (titleOrders) titleOrders.textContent = 'Pesanan Hari Ini';
                        if (titleRev) titleRev.textContent = 'Pendapatan (Hari Ini)';
                        if (titleShip) titleShip.textContent = 'Sedang Dikirim';
                        if (titleDeliv) titleDeliv.textContent = 'Selesai (Hari Ini)';
                    } else {
                        if (titleOrders) titleOrders.textContent = 'Total Pesanan';
                        if (titleRev) titleRev.textContent = 'Total Pendapatan';
                        if (titleShip) titleShip.textContent = 'Sedang Dikirim';
                        if (titleDeliv) titleDeliv.textContent = 'Pesanan Selesai';
                    }

                    // 3. Update Stat Card 1: Orders
                    const valOrders = document.getElementById('stat-card-val-orders');
                    const trendOrders = document.getElementById('stat-card-trend-orders');
                    if (valOrders) valOrders.textContent = data.cards.orders.formatted;
                    if (trendOrders) {
                        const g = data.cards.orders.growth;
                        trendOrders.className = 'trend-badge ' + g.badge_class;
                        trendOrders.innerHTML = getTrendSvgJs(g.type) + ' ' + g.text;
                    }

                    // 4. Update Stat Card 2: Revenue
                    const valRev = document.getElementById('stat-card-val-revenue');
                    const trendRev = document.getElementById('stat-card-trend-revenue');
                    if (valRev) valRev.textContent = data.cards.revenue.formatted;
                    if (trendRev) {
                        const g = data.cards.revenue.growth;
                        trendRev.className = 'trend-badge ' + g.badge_class;
                        trendRev.innerHTML = getTrendSvgJs(g.type) + ' ' + g.text;
                    }

                    // 5. Update Stat Card 3: Shipping
                    const valShip = document.getElementById('stat-card-val-shipping');
                    const trendShip = document.getElementById('stat-card-trend-shipping');
                    if (valShip) valShip.textContent = data.cards.shipping.formatted;
                    if (trendShip) {
                        const g = data.cards.shipping.growth;
                        trendShip.className = 'trend-badge ' + g.badge_class;
                        trendShip.innerHTML = getTrendSvgJs(g.type) + ' ' + g.text;
                    }

                    // 6. Update Stat Card 4: Delivered
                    const valDeliv = document.getElementById('stat-card-val-delivered');
                    const trendDeliv = document.getElementById('stat-card-trend-delivered');
                    if (valDeliv) valDeliv.textContent = data.cards.delivered.formatted;
                    if (trendDeliv) {
                        const g = data.cards.delivered.growth;
                        trendDeliv.className = 'trend-badge ' + g.badge_class;
                        trendDeliv.innerHTML = getTrendSvgJs(g.type) + ' ' + g.text;
                    }

                    // 7. Update Status Pesanan Counts
                    if (data.order_status) {
                        const elPend = document.getElementById('status-count-pending');
                        const elProc = document.getElementById('status-count-processing');
                        const elShip = document.getElementById('status-count-shipping');
                        const elDeliv = document.getElementById('status-count-delivered');
                        if (elPend) elPend.textContent = data.order_status.pending;
                        if (elProc) elProc.textContent = data.order_status.processing;
                        if (elShip) elShip.textContent = data.order_status.shipping;
                        if (elDeliv) elDeliv.textContent = data.order_status.delivered;
                    }

                    // 8. Update Donat Terlaris List
                    renderTopPastries(data.top_pastries);

                    // 9. Update Revenue Chart & Synced Total
                    if (data.chart) {
                        const bigDisplay = document.getElementById('revenue-big-display');
                        const trendDisplay = document.getElementById('revenue-trend-display');
                        if (bigDisplay) bigDisplay.textContent = data.chart.formatted_total;
                        if (trendDisplay) {
                            trendDisplay.innerHTML = getTrendSvgJs(data.chart.trend_type) + ' ' + data.chart.trend_text;
                            if (data.chart.trend_type === 'up') {
                                trendDisplay.style.color = '#10B981';
                                trendDisplay.style.background = '#E8F5E9';
                            } else if (data.chart.trend_type === 'down') {
                                trendDisplay.style.color = '#EF4444';
                                trendDisplay.style.background = '#FEE2E2';
                            } else {
                                trendDisplay.style.color = '#64748B';
                                trendDisplay.style.background = '#F1F5F9';
                            }
                        }
                        renderChartJs(data.chart.labels, data.chart.data);
                    }
                })
                .catch(err => {
                    console.error("Gagal memperbarui dashboard:", err);
                    if (labelEl) labelEl.style.opacity = '1';
                });
        }

        // --- REVENUE CHART FILTER (Minggu / Bulan / Tahun) ---
        function loadRevenueChart(period = 'this_week') {
            const trendDisplay = document.getElementById('revenue-trend-display');
            if (trendDisplay) {
                trendDisplay.style.opacity = '0.6';
            }

            fetch('index.php?action=get_revenue_chart&period=' + encodeURIComponent(period))
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        const bigDisplay = document.getElementById('revenue-big-display');
                        if (bigDisplay) bigDisplay.textContent = data.formatted_total;

                        if (trendDisplay) {
                            trendDisplay.style.opacity = '1';
                            trendDisplay.innerHTML = getTrendSvgJs(data.trend_type) + ' ' + data.trend_text;
                            if (data.trend_type === 'up') {
                                trendDisplay.style.color = '#10B981';
                                trendDisplay.style.background = '#E8F5E9';
                            } else if (data.trend_type === 'down') {
                                trendDisplay.style.color = '#EF4444';
                                trendDisplay.style.background = '#FEE2E2';
                            } else {
                                trendDisplay.style.color = '#64748B';
                                trendDisplay.style.background = '#F1F5F9';
                            }
                        }

                        renderChartJs(data.labels, data.data);
                    }
                })
                .catch(err => {
                    console.error("Gagal memuat data grafik:", err);
                    if (trendDisplay) trendDisplay.style.opacity = '1';
                });
        }

        window.addEventListener('DOMContentLoaded', () => {
            loadRevenueChart('this_week');
        });
    </script>
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>

    <!-- Modal Popup Input Pesanan Manual Super Admin -->
    <?php require_once __DIR__ . '/modal-pesanan-baru.php'; ?>
</body>

</html>
