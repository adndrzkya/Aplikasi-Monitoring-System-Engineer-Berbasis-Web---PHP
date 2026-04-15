<?php
session_start();

require 'C:/xampp/htdocs/binarekaweb/koneksi.php';

function getCompanies($conn) {
    $query = "SELECT id, nama_perusahaan FROM client ORDER BY nama_perusahaan ASC";
    $result = $conn->query($query);
    $companies = [];
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $companies[] = $row;
        }
    }
    
    return $companies;
}

function getResidentTickets($conn) {
    $query = "SELECT * FROM resident WHERE status != 'completed' ORDER BY created_at DESC";
    $result = $conn->query($query);
    $tickets = [];
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            // Decode JSON engineers array
            $engineers = json_decode($row['nama_engineer'], true);
            $row['nama_engineer'] = is_array($engineers) ? $engineers : [$engineers];
            $tickets[] = $row;
        }
    }
    
    return $tickets;
}

function getVisitTickets($conn) {
    $query = "SELECT * FROM visit WHERE status != 'completed' ORDER BY created_at DESC";
    $result = $conn->query($query);
    $tickets = [];
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            // Decode JSON engineers array
            $engineers = json_decode($row['nama_engineer'], true);
            $row['nama_engineer'] = is_array($engineers) ? $engineers : [$engineers];
            $tickets[] = $row;
        }
    }
    
    return $tickets;
}

$companies = getCompanies($conn);

$residentTickets = getResidentTickets($conn);
$visitTickets = getVisitTickets($conn);

if (!isset($_SESSION['engineers'])) {
    $_SESSION['engineers'] = [
        ['id' => 1, 'nama_engineer' => 'Julius Peter'],
        ['id' => 2, 'nama_engineer' => 'Zulkifli'],
        ['id' => 3, 'nama_engineer' => 'Deny Setiadi'],
        ['id' => 4, 'nama_engineer' => 'Bayu Abimana'],
        ['id' => 5, 'nama_engineer' => 'Reza putrahari'],
        ['id' => 6, 'nama_engineer' => 'Made'],
        ['id' => 7, 'nama_engineer' => 'Rozi Syahputra'],
        ['id' => 8, 'nama_engineer' => 'Awaludin Umar'],
        ['id' => 9, 'nama_engineer' => 'Amrizal'],
        ['id' => 10, 'nama_engineer' => 'Ghofur'],
        ['id' => 11, 'nama_engineer' => 'Andryan'],
        ['id' => 12, 'nama_engineer' => 'Erwin Hermawan'],
        ['id' => 13, 'nama_engineer' => 'Jaka Suryana'],
        ['id' => 14, 'nama_engineer' => 'Ary'],
        ['id' => 15, 'nama_engineer' => 'Azwar Cahya permana'],
        ['id' => 16, 'nama_engineer' => 'Dome'],
        ['id' => 17, 'nama_engineer' => 'Vevri'],
        ['id' => 18, 'nama_engineer' => 'Dadan ramadan'],
        ['id' => 19, 'nama_engineer' => 'Aji nurhalimi'],
        ['id' => 20, 'nama_engineer' => 'Mingwu tjiang']
    ];
}

function countEngineerWorkload($conn, $engineerName) {
    $residentCount = 0;
    $visitCount = 0;
    
    try {
        $residentQuery = "SELECT nama_engineer FROM resident WHERE status != 'completed'";
        $residentResult = $conn->query($residentQuery);
        
        if ($residentResult && $residentResult->num_rows > 0) {
            while ($row = $residentResult->fetch_assoc()) {
                $engineers = json_decode($row['nama_engineer'], true);
                if (is_array($engineers) && in_array($engineerName, $engineers)) {
                    $residentCount++;
                }
            }
        }
        
        $visitQuery = "SELECT nama_engineer FROM visit WHERE status != 'completed'";
        $visitResult = $conn->query($visitQuery);
        
        if ($visitResult && $visitResult->num_rows > 0) {
            while ($row = $visitResult->fetch_assoc()) {
                $engineers = json_decode($row['nama_engineer'], true);
                if (is_array($engineers) && in_array($engineerName, $engineers)) {
                    $visitCount++;
                }
            }
        }
    } catch (Exception $e) {
        error_log("Error counting engineer workload: " . $e->getMessage());
    }
    
    return [
        'resident' => $residentCount,
        'visit' => $visitCount,
        'total' => $residentCount + $visitCount
    ];
}

function getEngineerWorkloadDistribution($conn) {
    $engineers = $_SESSION['engineers'];
    $workloadData = [];
    
    foreach ($engineers as $engineer) {
        $workload = countEngineerWorkload($conn, $engineer['nama_engineer']);
        $workloadData[] = [
            'id' => $engineer['id'],
            'nama_engineer' => $engineer['nama_engineer'],
            'resident_tickets' => $workload['resident'],
            'visit_tickets' => $workload['visit'],
            'total_tickets' => $workload['total'],
            'workload_percentage' => 0, 
            'status' => getWorkloadStatus($workload['total'])
        ];
    }
    
    $maxWorkload = max(array_column($workloadData, 'total_tickets'));
    if ($maxWorkload > 0) {
        foreach ($workloadData as &$engineer) {
            $engineer['workload_percentage'] = round(($engineer['total_tickets'] / $maxWorkload) * 100);
        }
    }
    
    usort($workloadData, function($a, $b) {
        return $b['total_tickets'] - $a['total_tickets'];
    });
    
    return $workloadData;
}

function getWorkloadStatus($totalTickets) {
    if ($totalTickets >= 5) {
        return 'overloaded';
    } elseif ($totalTickets >= 3) {
        return 'high';
    } elseif ($totalTickets >= 1) {
        return 'medium';
    } else {
        return 'low';
    }
}

function getWorkloadStatistics($conn) {
    $workloadData = getEngineerWorkloadDistribution($conn);
    $stats = [
        'total_engineers' => count($workloadData),
        'total_active_tickets' => 0,
        'average_per_engineer' => 0,
        'overloaded_count' => 0,
        'high_count' => 0,
        'medium_count' => 0,
        'low_count' => 0
    ];
    
    foreach ($workloadData as $engineer) {
        $stats['total_active_tickets'] += $engineer['total_tickets'];
        
        switch ($engineer['status']) {
            case 'overloaded': $stats['overloaded_count']++; break;
            case 'high': $stats['high_count']++; break;
            case 'medium': $stats['medium_count']++; break;
            case 'low': $stats['low_count']++; break;
        }
    }
    
    if ($stats['total_engineers'] > 0) {
        $stats['average_per_engineer'] = round($stats['total_active_tickets'] / $stats['total_engineers'], 1);
    }
    
    return $stats;
}

function getTicketStatistics($conn) {
    $stats = [
        'resident' => [
            'active' => 0,
            'inprogress' => 0,
            'pending' => 0,
            'total' => 0
        ],
        'visit' => [
            'active' => 0,
            'inprogress' => 0,
            'pending' => 0,
            'total' => 0
        ]
    ];
    
    $residentQuery = "SELECT status, COUNT(*) as count FROM resident GROUP BY status";
    $residentResult = $conn->query($residentQuery);
    
    if ($residentResult && $residentResult->num_rows > 0) {
        while ($row = $residentResult->fetch_assoc()) {
            $stats['resident'][$row['status']] = $row['count'];
            $stats['resident']['total'] += $row['count'];
        }
    }
    
    $visitQuery = "SELECT status, COUNT(*) as count FROM visit GROUP BY status";
    $visitResult = $conn->query($visitQuery);
    
    if ($visitResult && $visitResult->num_rows > 0) {
        while ($row = $visitResult->fetch_assoc()) {
            $stats['visit'][$row['status']] = $row['count'];
            $stats['visit']['total'] += $row['count'];
        }
    }
    
    return $stats;
}

$workloadData = getEngineerWorkloadDistribution($conn);
$stats = getWorkloadStatistics($conn);
$ticketStats = getTicketStatistics($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Engineer Workload Overview</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary: #1e3c72;
            --primary-light: #6366F1;
            --primary-dark: #4338CA;
            --secondary: #10B981;
            --danger: #EF4444;
            --warning: #F59E0B;
            --info: #3B82F6;
            --light: #F9FAFB;
            --dark: #111827;
            --gray: #6B7280;
            --gray-light: #E5E7EB;
            --gray-lighter: #F3F4F6;
            --success-bg: #D1FAE5;
            --success-text: #065F46;
            --danger-bg: #FEE2E2;
            --danger-text: #B91C1C;
            --warning-bg: #FEF3C7;
            --warning-text: #92400E;
            --info-bg: #DBEAFE;
            --info-text: #1E40AF;
        }
        
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f5f7fa;
            color: var(--dark);
            line-height: 1.6;
            min-height: 100vh;
            padding: 2rem;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .header {
            background: var(--primary);
            color: white;
            padding: 1.5rem 2rem;
            border-radius: 12px 12px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        
        .header-title {
            font-size: 1.5rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .nav-buttons {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .btn {
            border-radius: 8px;
            padding: 0.75rem 1.5rem;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            cursor: pointer;
            border: none;
            font-size: 0.9375rem;
            text-decoration: none;
        }
        
        .btn-primary {
            background-color: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background-color: var(--primary-dark);
        }
        
        .btn-secondary {
            background-color: var(--gray-light);
            color: var(--dark);
        }
        
        .btn-secondary:hover {
            background-color: var(--gray);
        }
        
        .btn-info {
            background-color: var(--info);
            color: white;
        }
        
        .btn-info:hover {
            background-color: #2563EB;
        }
        
        /* Statistics Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            border-left: 4px solid var(--primary);
        }
        
        .stat-card.overloaded { border-left-color: var(--danger); }
        .stat-card.high { border-left-color: var(--warning); }
        .stat-card.medium { border-left-color: var(--info); }
        .stat-card.low { border-left-color: var(--secondary); }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            font-size: 0.875rem;
            color: var(--gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        /* Ticket Statistics */
        .ticket-stats {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        .ticket-type-stats {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }
        
        .ticket-type-title {
            font-size: 1.125rem;
            font-weight: 600;
            margin-bottom: 1rem;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .ticket-status-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
        }
        
        .ticket-status-item {
            text-align: center;
            padding: 1rem;
            border-radius: 8px;
            background: var(--gray-lighter);
        }
        
        .ticket-status-value {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }
        
        .ticket-status-label {
            font-size: 0.75rem;
            color: var(--gray);
            text-transform: uppercase;
        }
        
        .status-active .ticket-status-value { color: var(--success-text); }
        .status-inprogress .ticket-status-value { color: var(--info-text); }
        .status-pending .ticket-status-value { color: var(--warning-text); }
        
        /* Workload Grid */
        .workload-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .engineer-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .engineer-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.1);
        }
        
        .engineer-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .engineer-name {
            font-weight: 600;
            font-size: 1.125rem;
            color: var(--primary);
        }
        
        .workload-status {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .status-overloaded {
            background-color: var(--danger-bg);
            color: var(--danger-text);
        }
        
        .status-high {
            background-color: var(--warning-bg);
            color: var(--warning-text);
        }
        
        .status-medium {
            background-color: var(--info-bg);
            color: var(--info-text);
        }
        
        .status-low {
            background-color: var(--success-bg);
            color: var(--success-text);
        }
        
        .workload-bar {
            height: 8px;
            background-color: var(--gray-lighter);
            border-radius: 4px;
            margin: 1rem 0;
            overflow: hidden;
        }
        
        .workload-progress {
            height: 100%;
            border-radius: 4px;
            transition: width 0.5s ease;
        }
        
        .progress-overloaded { background-color: var(--danger); }
        .progress-high { background-color: var(--warning); }
        .progress-medium { background-color: var(--info); }
        .progress-low { background-color: var(--secondary); }
        
        .ticket-counts {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .count-box {
            text-align: center;
            padding: 0.75rem;
            border-radius: 8px;
            background: var(--gray-lighter);
        }
        
        .count-value {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }
        
        .count-label {
            font-size: 0.75rem;
            color: var(--gray);
            text-transform: uppercase;
        }
        
        .count-resident .count-value { color: var(--info); }
        .count-visit .count-value { color: var(--primary); }
        .count-total .count-value { color: var(--dark); }
        
        .charts-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        .chart-container {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }
        
        .chart-title {
            font-size: 1.125rem;
            font-weight: 600;
            margin-bottom: 1rem;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--gray);
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: var(--gray-light);
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .charts-section {
                grid-template-columns: 1fr;
            }
            
            .ticket-stats {
                grid-template-columns: 1fr;
            }
            
            .workload-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            body {
                padding: 1rem;
            }
            
            .nav-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1 class="header-title">
                <i class="fas fa-chart-bar"></i>
                Engineer Workload Overview
            </h1>
        </div>

        <div class="nav-buttons">
            <a href="resident.php" class="btn btn-secondary">
                <i class="fas fa-house-user"></i>
                Resident Tickets
            </a>
            <a href="visit.php" class="btn btn-secondary">
                <i class="fas fa-plane"></i>
                Visit Tickets
            </a>
            <a href="engineerhistory.php" class="btn btn-info">
                <i class="fas fa-history"></i>
                Engineer History
            </a>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total_engineers']; ?></div>
                <div class="stat-label">Total Engineers</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total_active_tickets']; ?></div>
                <div class="stat-label">Active Tickets</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['average_per_engineer']; ?></div>
                <div class="stat-label">Average per Engineer</div>
            </div>
            <div class="stat-card overloaded">
                <div class="stat-value"><?php echo $stats['overloaded_count']; ?></div>
                <div class="stat-label">Overloaded Engineers</div>
            </div>
            <div class="stat-card high">
                <div class="stat-value"><?php echo $stats['high_count']; ?></div>
                <div class="stat-label">High Workload</div>
            </div>
            <div class="stat-card medium">
                <div class="stat-value"><?php echo $stats['medium_count']; ?></div>
                <div class="stat-label">Medium Workload</div>
            </div>
            <div class="stat-card low">
                <div class="stat-value"><?php echo $stats['low_count']; ?></div>
                <div class="stat-label">Low Workload</div>
            </div>
        </div>

        <div class="ticket-stats">
            <div class="ticket-type-stats">
                <h3 class="ticket-type-title">
                    <i class="fas fa-house-user"></i>
                    Resident Tickets
                </h3>
                <div class="ticket-status-grid">
                    <div class="ticket-status-item status-active">
                        <div class="ticket-status-value"><?php echo $ticketStats['resident']['active'] ?? 0; ?></div>
                        <div class="ticket-status-label">Active</div>
                    </div>
                    <div class="ticket-status-item status-inprogress">
                        <div class="ticket-status-value"><?php echo $ticketStats['resident']['inprogress'] ?? 0; ?></div>
                        <div class="ticket-status-label">In Progress</div>
                    </div>
                    <div class="ticket-status-item status-pending">
                        <div class="ticket-status-value"><?php echo $ticketStats['resident']['pending'] ?? 0; ?></div>
                        <div class="ticket-status-label">Pending</div>
                    </div>
                </div>
            </div>
            
            <div class="ticket-type-stats">
                <h3 class="ticket-type-title">
                    <i class="fas fa-plane"></i>
                    Visit Tickets
                </h3>
                <div class="ticket-status-grid">
                    <div class="ticket-status-item status-active">
                        <div class="ticket-status-value"><?php echo $ticketStats['visit']['active'] ?? 0; ?></div>
                        <div class="ticket-status-label">Active</div>
                    </div>
                    <div class="ticket-status-item status-inprogress">
                        <div class="ticket-status-value"><?php echo $ticketStats['visit']['inprogress'] ?? 0; ?></div>
                        <div class="ticket-status-label">In Progress</div>
                    </div>
                    <div class="ticket-status-item status-pending">
                        <div class="ticket-status-value"><?php echo $ticketStats['visit']['pending'] ?? 0; ?></div>
                        <div class="ticket-status-label">Pending</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="charts-section">
            <div class="chart-container">
                <h3 class="chart-title">
                    <i class="fas fa-chart-pie"></i>
                    Workload Distribution
                </h3>
                <canvas id="workloadChart"></canvas>
            </div>
            <div class="chart-container">
                <h3 class="chart-title">
                    <i class="fas fa-chart-bar"></i>
                    Top 10 Engineers by Workload
                </h3>
                <canvas id="topEngineersChart"></canvas>
            </div>
        </div>

        <h2 style="margin-bottom: 1rem; color: var(--dark);">
            <i class="fas fa-users"></i>
            Engineer Workload Details
        </h2>

        <?php if (count($workloadData) > 0): ?>
            <div class="workload-grid">
                <?php foreach ($workloadData as $engineer): ?>
                    <div class="engineer-card">
                        <div class="engineer-header">
                            <div class="engineer-name"><?php echo $engineer['nama_engineer']; ?></div>
                            <div class="workload-status status-<?php echo $engineer['status']; ?>">
                                <?php echo ucfirst($engineer['status']); ?> Workload
                            </div>
                        </div>
                        
                        <div class="workload-bar">
                            <div class="workload-progress progress-<?php echo $engineer['status']; ?>" 
                                 style="width: <?php echo $engineer['workload_percentage']; ?>%"></div>
                        </div>
                        
                        <div class="ticket-counts">
                            <div class="count-box count-resident">
                                <div class="count-value"><?php echo $engineer['resident_tickets']; ?></div>
                                <div class="count-label">Resident</div>
                            </div>
                            <div class="count-box count-visit">
                                <div class="count-value"><?php echo $engineer['visit_tickets']; ?></div>
                                <div class="count-label">Visit</div>
                            </div>
                            <div class="count-box count-total">
                                <div class="count-value"><?php echo $engineer['total_tickets']; ?></div>
                                <div class="count-label">Total</div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-users"></i>
                <h3>No Engineer Data Available</h3>
                <p>Create some tickets in Resident or Visit systems to see workload distribution.</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
        const workloadCtx = document.getElementById('workloadChart').getContext('2d');
        const workloadChart = new Chart(workloadCtx, {
            type: 'pie',
            data: {
                labels: ['Overloaded', 'High', 'Medium', 'Low'],
                datasets: [{
                    data: [
                        <?php echo $stats['overloaded_count']; ?>,
                        <?php echo $stats['high_count']; ?>,
                        <?php echo $stats['medium_count']; ?>,
                        <?php echo $stats['low_count']; ?>
                    ],
                    backgroundColor: [
                        '#EF4444', 
                        '#F59E0B', 
                        '#3B82F6', 
                        '#10B981'  
                    ],
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom',
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                const value = context.raw || 0;
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = Math.round((value / total) * 100);
                                return `${label}: ${value} engineers (${percentage}%)`;
                            }
                        }
                    }
                }
            }
        });

        const topEngineersCtx = document.getElementById('topEngineersChart').getContext('2d');
        const topEngineersChart = new Chart(topEngineersCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_slice(array_column($workloadData, 'nama_engineer'), 0, 10)); ?>,
                datasets: [
                    {
                        label: 'Resident Tickets',
                        data: <?php echo json_encode(array_slice(array_column($workloadData, 'resident_tickets'), 0, 10)); ?>,
                        backgroundColor: '#3B82F6',
                        borderColor: '#3B82F6',
                        borderWidth: 1
                    },
                    {
                        label: 'Visit Tickets',
                        data: <?php echo json_encode(array_slice(array_column($workloadData, 'visit_tickets'), 0, 10)); ?>,
                        backgroundColor: '#6366F1',
                        borderColor: '#6366F1',
                        borderWidth: 1
                    }
                ]
            },
            options: {
                responsive: true,
                scales: {
                    x: {
                        grid: {
                            display: false
                        }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'top',
                    }
                }
            }
        });

        setTimeout(() => {
            location.reload();
        }, 30000);
    </script>
</body>
</html>