<?php
session_start();
require 'C:/xampp/htdocs/binarekaweb/koneksi.php';

// Function untuk mendapatkan statistik keseluruhan
function getDashboardStatistics($conn) {
    $stats = [
        'total_companies' => 0,
        'total_resident_tickets' => 0,
        'total_visit_tickets' => 0,
        'active_resident_tickets' => 0,
        'active_visit_tickets' => 0,
        'completed_tickets' => 0,
        'inprogress_tickets' => 0,
        'trouble_tickets' => 0,
        'recent_activity' => [],
        'engineer_stats' => [],
        'urgent_tickets' => [],
        'engineer_distribution' => []
    ];
    
    // Total Companies
    $companyQuery = "SELECT COUNT(*) as total FROM client";
    $result = $conn->query($companyQuery);
    if ($result && $row = $result->fetch_assoc()) {
        $stats['total_companies'] = $row['total'];
    }
    
    // Resident Tickets
    $residentQuery = "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN status = 'inprogress' THEN 1 ELSE 0 END) as inprogress
        FROM resident";
    $result = $conn->query($residentQuery);
    if ($result && $row = $result->fetch_assoc()) {
        $stats['total_resident_tickets'] = $row['total'];
        $stats['active_resident_tickets'] = $row['active'];
        $stats['completed_tickets'] += $row['completed'];
        $stats['inprogress_tickets'] += $row['inprogress'];
    }
    
    // Visit Tickets
    $visitQuery = "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN status = 'inprogress' THEN 1 ELSE 0 END) as inprogress
        FROM visit";
    $result = $conn->query($visitQuery);
    if ($result && $row = $result->fetch_assoc()) {
        $stats['total_visit_tickets'] = $row['total'];
        $stats['active_visit_tickets'] = $row['active'];
        $stats['completed_tickets'] += $row['completed'];
        $stats['inprogress_tickets'] += $row['inprogress'];
    }
    
    // Trouble Tickets
    $troubleQuery = "SELECT COUNT(*) as total FROM mgresident WHERE monitoring_status = 'trouble' 
                    UNION ALL 
                    SELECT COUNT(*) as total FROM mgvisit WHERE monitoring_status = 'trouble'";
    $result = $conn->query($troubleQuery);
    if ($result) {
        $total = 0;
        while ($row = $result->fetch_assoc()) {
            $total += $row['total'];
        }
        $stats['trouble_tickets'] = $total;
    }
    
    // Recent Activity (Last 7 days)
    $recentQuery = "(
        SELECT 'resident' as type, id, nama_perusahaan, 'Created' as activity, created_at as date
        FROM resident 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ) UNION ALL (
        SELECT 'visit' as type, id, nama_perusahaan, 'Created' as activity, created_at as date
        FROM visit 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ) UNION ALL (
        SELECT 'resident' as type, ticket_id as id, company_name, 'Engineer Changed' as activity, timestamp as date
        FROM engineer_history 
        WHERE ticket_type = 'Resident' AND timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ) UNION ALL (
        SELECT 'visit' as type, ticket_id as id, company_name, 'Engineer Changed' as activity, timestamp as date
        FROM engineer_history 
        WHERE ticket_type = 'Visit' AND timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ) ORDER BY date DESC LIMIT 10";
    
    $result = $conn->query($recentQuery);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $stats['recent_activity'][] = $row;
        }
    }
    
    // Engineer Statistics dengan workload detail
    $engineers = isset($_SESSION['engineers']) ? $_SESSION['engineers'] : [];
    $engineerData = [];
    
    foreach ($engineers as $engineer) {
        $name = $engineer['nama_engineer'];
        
        // Hitung Resident Tickets
        $residentCount = 0;
        $residentResult = $conn->query("SELECT COUNT(*) as count FROM resident 
                                      WHERE JSON_CONTAINS(nama_engineer, '\"$name\"') AND status != 'completed'");
        if ($residentResult && $row = $residentResult->fetch_assoc()) {
            $residentCount = $row['count'];
        }
        
        // Hitung Visit Tickets
        $visitCount = 0;
        $visitResult = $conn->query("SELECT COUNT(*) as count FROM visit 
                                   WHERE JSON_CONTAINS(nama_engineer, '\"$name\"') AND status != 'completed'");
        if ($visitResult && $row = $visitResult->fetch_assoc()) {
            $visitCount = $row['count'];
        }
        
        $total = $residentCount + $visitCount;
        
        $engineerData[] = [
            'name' => $name,
            'resident_tickets' => $residentCount,
            'visit_tickets' => $visitCount,
            'total_tickets' => $total,
            'workload_level' => $total >= 5 ? 'high' : ($total >= 3 ? 'medium' : 'low')
        ];
    }
    
    // Sort by total tickets
    usort($engineerData, function($a, $b) {
        return $b['total_tickets'] - $a['total_tickets'];
    });
    
    $stats['engineer_stats'] = $engineerData;
    
    // Untuk chart engineer distribution (top 10)
    $stats['engineer_distribution'] = array_slice($engineerData, 0, 10);
    
    // Urgent Tickets (ending within 2 days)
    $urgentQuery = "(
        SELECT id, nama_perusahaan, 'Resident' as type, tanggal_berakhir, status
        FROM resident 
        WHERE status = 'active' 
        AND tanggal_berakhir <= DATE_ADD(CURDATE(), INTERVAL 2 DAY)
        AND tanggal_berakhir >= CURDATE()
    ) UNION ALL (
        SELECT id, nama_perusahaan, 'Visit' as type, tanggal_berakhir, status
        FROM visit 
        WHERE status = 'active' 
        AND tanggal_berakhir <= DATE_ADD(CURDATE(), INTERVAL 2 DAY)
        AND tanggal_berakhir >= CURDATE()
    ) ORDER BY tanggal_berakhir ASC LIMIT 5";
    
    $result = $conn->query($urgentQuery);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $stats['urgent_tickets'][] = $row;
        }
    }
    
    return $stats;
}

$stats = getDashboardStatistics($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Project Manager Dashboard</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary: #1e3c72;
            --primary-light: #4e73df;
            --primary-dark: #2a4bb9;
            --secondary: #1cc88a;
            --info: #36b9cc;
            --warning: #f6c23e;
            --danger: #e74a3b;
            --light: #f8f9fc;
            --dark: #000000; /* Teks hitam */
            --gray: #666666;
            --success-bg: #d1fae5;
            --success-text: #065f46;
            --danger-bg: #fee2e2;
            --danger-text: #991b1b;
            --warning-bg: #fef3c7;
            --warning-text: #92400e;
            --info-bg: #dbeafe;
            --info-text: #1e40af;
            --card-bg: #ffffff;
            --shadow-color: rgba(0, 0, 0, 0.1);
        }
        
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: #f5f7fa;
            color: var(--dark); /* Semua teks hitam */
            line-height: 1.6;
            min-height: 100vh;
        }
        
        .dashboard-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
        }
        
        /* Header */
        .dashboard-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 2rem;
            border-radius: 20px;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(30, 60, 114, 0.2);
            position: relative;
            overflow: hidden;
        }
        
        .dashboard-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 300px;
            height: 300px;
            background: linear-gradient(135deg, rgba(255,255,255,0.1) 0%, transparent 100%);
            border-radius: 0 0 0 300px;
        }
        
        .header-content {
            position: relative;
            z-index: 1;
        }
        
        .greeting {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: white;
        }
        
        .dashboard-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 1rem;
            color: white;
        }
        
        .date-time {
            font-size: 1rem;
            opacity: 0.9;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: white;
        }
        
        /* Quick Stats */
        .quick-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: var(--card-bg);
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px var(--shadow-color);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px var(--shadow-color);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 5px;
            height: 100%;
        }
        
        .stat-card.companies::before { background: var(--primary); }
        .stat-card.resident::before { background: var(--info); }
        .stat-card.visit::before { background: var(--secondary); }
        .stat-card.active::before { background: var(--warning); }
        .stat-card.completed::before { background: var(--success-text); }
        .stat-card.inprogress::before { background: var(--info-text); }
        .stat-card.trouble::before { background: var(--danger); }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem;
            font-size: 1.5rem;
        }
        
        .stat-card.companies .stat-icon { background: rgba(78, 115, 223, 0.1); color: var(--primary); }
        .stat-card.resident .stat-icon { background: rgba(54, 185, 204, 0.1); color: var(--info); }
        .stat-card.visit .stat-icon { background: rgba(28, 200, 138, 0.1); color: var(--secondary); }
        .stat-card.active .stat-icon { background: rgba(246, 194, 62, 0.1); color: var(--warning); }
        .stat-card.completed .stat-icon { background: rgba(28, 200, 138, 0.1); color: var(--success-text); }
        .stat-card.inprogress .stat-icon { background: rgba(78, 115, 223, 0.1); color: var(--info-text); }
        .stat-card.trouble .stat-icon { background: rgba(231, 74, 59, 0.1); color: var(--danger); }
        
        .stat-value {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
            line-height: 1;
            color: var(--dark);
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: var(--dark); /* Label hitam */
            font-weight: 500;
            opacity: 0.8;
        }
        
        .stat-change {
            display: flex;
            align-items: center;
            gap: 0.25rem;
            font-size: 0.875rem;
            margin-top: 0.5rem;
            font-weight: 500;
        }
        
        .stat-change.positive { color: var(--success-text); }
        .stat-change.negative { color: var(--danger-text); }
        
        /* Main Content Grid */
        .dashboard-content {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        .chart-container {
            background: var(--card-bg);
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px var(--shadow-color);
        }
        
        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .chart-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .chart-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        .chart-btn {
            padding: 0.5rem 1rem;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
            background: white;
            color: var(--dark);
            font-size: 0.875rem;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .chart-btn:hover,
        .chart-btn.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        .chart-wrapper {
            position: relative;
            height: 300px;
        }
        
        /* Activity Feed */
        .activity-container {
            background: var(--card-bg);
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px var(--shadow-color);
            grid-column: span 2;
        }
        
        .activity-list {
            list-style: none;
            margin-top: 1rem;
        }
        
        .activity-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem 0;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--primary-light);
            color: white;
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-title {
            font-weight: 500;
            margin-bottom: 0.25rem;
            color: var(--dark);
        }
        
        .activity-time {
            font-size: 0.875rem;
            color: var(--dark);
            opacity: 0.7;
        }
        
        .activity-type {
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
            border-radius: 12px;
            font-weight: 500;
        }
        
        .activity-type.resident { background: var(--info-bg); color: var(--info-text); }
        .activity-type.visit { background: var(--success-bg); color: var(--success-text); }
        
        /* Urgent Tickets */
        .urgent-container {
            background: var(--card-bg);
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px var(--shadow-color);
            grid-column: span 2;
        }
        
        .urgent-list {
            margin-top: 1rem;
        }
        
        .urgent-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            background: linear-gradient(135deg, #fff5f5 0%, #fed7d7 100%);
            border-radius: 10px;
            margin-bottom: 0.75rem;
            border-left: 4px solid var(--danger);
            transition: transform 0.3s ease;
        }
        
        .urgent-item:hover {
            transform: translateX(5px);
        }
        
        .urgent-icon {
            color: var(--danger);
            font-size: 1.25rem;
        }
        
        .urgent-content {
            flex: 1;
        }
        
        .urgent-title {
            font-weight: 600;
            margin-bottom: 0.25rem;
            color: var(--danger-text);
        }
        
        .urgent-deadline {
            font-size: 0.875rem;
            color: var(--dark);
            opacity: 0.7;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        /* Engineer Status */
        .engineer-container {
            background: var(--card-bg);
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px var(--shadow-color);
        }
        
        .engineer-list {
            margin-top: 1rem;
        }
        
        .engineer-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 0.75rem;
            border-radius: 8px;
            margin-bottom: 0.5rem;
            background: #f8f9fc;
            transition: background 0.3s ease;
        }
        
        .engineer-item:hover {
            background: #f0f2f7;
        }
        
        .engineer-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }
        
        .engineer-info {
            flex: 1;
        }
        
        .engineer-name {
            font-weight: 500;
            margin-bottom: 0.25rem;
            color: var(--dark);
        }
        
        .engineer-workload {
            font-size: 0.875rem;
            color: var(--dark);
            opacity: 0.7;
        }
        
        .workload-badge {
            padding: 0.25rem 0.5rem;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .workload-low { background: var(--success-bg); color: var(--success-text); }
        .workload-medium { background: var(--warning-bg); color: var(--warning-text); }
        .workload-high { background: var(--danger-bg); color: var(--danger-text); }
        
        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 2rem;
        }
        
        .action-btn {
            background: var(--card-bg);
            border: 2px solid var(--primary-light);
            border-radius: 12px;
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            text-decoration: none;
            color: var(--dark);
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 5px 15px rgba(78, 115, 223, 0.1);
        }
        
        .action-btn:hover {
            background: var(--primary);
            color: white;
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(78, 115, 223, 0.2);
        }
        
        .action-btn i {
            font-size: 2rem;
        }
        
        /* Empty States */
        .empty-state {
            text-align: center;
            padding: 2rem;
            color: var(--dark);
            opacity: 0.5;
        }
        
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #e0e0e0;
        }
        
        /* Live Time */
        .live-time {
            font-size: 0.875rem;
            color: var(--dark);
            margin-top: 1rem;
            text-align: center;
            opacity: 0.7;
        }
        
        /* Two Column Layout for Engineer Chart */
        .chart-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        /* Responsive */
        @media (max-width: 1200px) {
            .chart-row {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 1024px) {
            .dashboard-content {
                grid-template-columns: 1fr;
            }
            
            .activity-container,
            .urgent-container {
                grid-column: span 1;
            }
        }
        
        @media (max-width: 768px) {
            .dashboard-container {
                padding: 1rem;
            }
            
            .quick-stats {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .quick-actions {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .chart-wrapper {
                height: 250px;
            }
        }
        
        @media (max-width: 480px) {
            .quick-stats {
                grid-template-columns: 1fr;
            }
            
            .quick-actions {
                grid-template-columns: 1fr;
            }
            
            .dashboard-title {
                font-size: 2rem;
            }
            
            .stat-value {
                font-size: 2rem;
            }
        }
        
        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .animate-in {
            animation: fadeIn 0.5s ease forwards;
        }
        
        .delay-1 { animation-delay: 0.1s; }
        .delay-2 { animation-delay: 0.2s; }
        .delay-3 { animation-delay: 0.3s; }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Header -->
        <div class="dashboard-header animate-in">
            <div class="header-content">
                <div class="greeting">
                    <i class="fas fa-sun"></i> Good 
                    <?php 
                    $hour = date('H');
                    if ($hour < 12) echo 'Morning';
                    elseif ($hour < 18) echo 'Afternoon';
                    else echo 'Evening';
                    ?>, Project Manager!
                </div>
                <h1 class="dashboard-title">Project Management Dashboard</h1>
                <div class="date-time">
                    <i class="far fa-calendar"></i>
                    <span id="currentDate"><?php echo date('l, F j, Y'); ?></span>
                    <i class="far fa-clock ml-3"></i>
                    <span id="currentTime"><?php echo date('H:i:s'); ?></span>
                </div>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="quick-stats">
            <div class="stat-card companies animate-in delay-1">
                <div class="stat-icon">
                    <i class="fas fa-building"></i>
                </div>
                <div class="stat-value"><?php echo $stats['total_companies']; ?></div>
                <div class="stat-label">Total Companies</div>
            </div>
            
            <div class="stat-card resident animate-in delay-1">
                <div class="stat-icon">
                    <i class="fas fa-house-user"></i>
                </div>
                <div class="stat-value"><?php echo $stats['total_resident_tickets']; ?></div>
                <div class="stat-label">Resident Tickets</div>
                <div class="stat-change positive">
                    <i class="fas fa-arrow-up"></i>
                    <?php echo $stats['active_resident_tickets']; ?> Active
                </div>
            </div>
            
            <div class="stat-card visit animate-in delay-2">
                <div class="stat-icon">
                    <i class="fas fa-plane"></i>
                </div>
                <div class="stat-value"><?php echo $stats['total_visit_tickets']; ?></div>
                <div class="stat-label">Visit Tickets</div>
                <div class="stat-change positive">
                    <i class="fas fa-arrow-up"></i>
                    <?php echo $stats['active_visit_tickets']; ?> Active
                </div>
            </div>
            
            <div class="stat-card active animate-in delay-2">
                <div class="stat-icon">
                    <i class="fas fa-play-circle"></i>
                </div>
                <div class="stat-value"><?php echo $stats['active_resident_tickets'] + $stats['active_visit_tickets']; ?></div>
                <div class="stat-label">Active Tickets</div>
            </div>
            
            <div class="stat-card completed animate-in delay-3">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-value"><?php echo $stats['completed_tickets']; ?></div>
                <div class="stat-label">Completed</div>
            </div>
            
            <div class="stat-card inprogress animate-in delay-3">
                <div class="stat-icon">
                    <i class="fas fa-spinner"></i>
                </div>
                <div class="stat-value"><?php echo $stats['inprogress_tickets']; ?></div>
                <div class="stat-label">In Progress</div>
            </div>
            
            <div class="stat-card trouble animate-in">
                <div class="stat-icon">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <div class="stat-value"><?php echo $stats['trouble_tickets']; ?></div>
                <div class="stat-label">Trouble Tickets</div>
                <div class="stat-change negative">
                    <i class="fas fa-eye"></i>
                    Needs Attention
                </div>
            </div>
        </div>

        <!-- Chart Row - Two Charts Side by Side -->
        <div class="chart-row">
            <!-- Ticket Distribution Chart -->
            <div class="chart-container animate-in">
                <div class="chart-header">
                    <h3 class="chart-title">
                        <i class="fas fa-chart-pie"></i>
                        Ticket Distribution
                    </h3>
                    <div class="chart-actions">
                        <button class="chart-btn active" onclick="updateTicketChart('month')">Month</button>
                        <button class="chart-btn" onclick="updateTicketChart('quarter')">Quarter</button>
                    </div>
                </div>
                <div class="chart-wrapper">
                    <canvas id="ticketChart"></canvas>
                </div>
            </div>

            <!-- Engineer Workload Chart -->
            <div class="chart-container animate-in">
                <div class="chart-header">
                    <h3 class="chart-title">
                        <i class="fas fa-users"></i>
                        Engineer Workload
                    </h3>
                    <div class="chart-actions">
                        <button class="chart-btn active" onclick="updateEngineerChart('top10')">Top 10</button>
                        <button class="chart-btn" onclick="updateEngineerChart('all')">All</button>
                    </div>
                </div>
                <div class="chart-wrapper">
                    <canvas id="engineerChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Activity and Urgent Sections -->
        <div class="dashboard-content">
            <!-- Recent Activity -->
            <div class="activity-container animate-in">
                <h3 class="chart-title">
                    <i class="fas fa-history"></i>
                    Recent Activity
                </h3>
                <ul class="activity-list">
                    <?php if (!empty($stats['recent_activity'])): ?>
                        <?php foreach ($stats['recent_activity'] as $activity): ?>
                            <li class="activity-item">
                                <div class="activity-icon">
                                    <i class="fas fa-<?php echo $activity['type'] == 'resident' ? 'house-user' : 'plane'; ?>"></i>
                                </div>
                                <div class="activity-content">
                                    <div class="activity-title">
                                        <?php echo htmlspecialchars($activity['nama_perusahaan']); ?>
                                        <span class="activity-type <?php echo $activity['type']; ?>">
                                            <?php echo ucfirst($activity['type']); ?>
                                        </span>
                                    </div>
                                    <div class="activity-time">
                                        <i class="far fa-clock"></i>
                                        <?php echo date('M j, H:i', strtotime($activity['date'])); ?>
                                        • <?php echo $activity['activity']; ?>
                                    </div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-history"></i>
                            <p>No recent activity</p>
                        </div>
                    <?php endif; ?>
                </ul>
            </div>

            <!-- Urgent Tickets -->
            <div class="urgent-container animate-in">
                <h3 class="chart-title">
                    <i class="fas fa-exclamation-circle"></i>
                    Urgent Deadlines
                </h3>
                <div class="urgent-list">
                    <?php if (!empty($stats['urgent_tickets'])): ?>
                        <?php foreach ($stats['urgent_tickets'] as $ticket): ?>
                            <div class="urgent-item">
                                <div class="urgent-icon">
                                    <i class="fas fa-clock"></i>
                                </div>
                                <div class="urgent-content">
                                    <div class="urgent-title"><?php echo htmlspecialchars($ticket['nama_perusahaan']); ?></div>
                                    <div class="urgent-deadline">
                                        <i class="far fa-calendar-alt"></i>
                                        Due: <?php echo date('M j', strtotime($ticket['tanggal_berakhir'])); ?>
                                        <span class="activity-type"><?php echo $ticket['type']; ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="far fa-check-circle"></i>
                            <p>No urgent deadlines</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Engineer Status -->
        <div class="engineer-container animate-in">
            <h3 class="chart-title">
                <i class="fas fa-users"></i>
                Engineer Performance
            </h3>
            <div class="engineer-list">
                <?php if (!empty($stats['engineer_stats'])): ?>
                    <?php foreach (array_slice($stats['engineer_stats'], 0, 5) as $engineer): ?>
                        <div class="engineer-item">
                            <div class="engineer-avatar">
                                <?php echo substr($engineer['name'], 0, 1); ?>
                            </div>
                            <div class="engineer-info">
                                <div class="engineer-name"><?php echo htmlspecialchars($engineer['name']); ?></div>
                                <div class="engineer-workload">
                                    <?php echo $engineer['resident_tickets']; ?> Resident • 
                                    <?php echo $engineer['visit_tickets']; ?> Visit • 
                                    Total: <?php echo $engineer['total_tickets']; ?>
                                </div>
                            </div>
                            <span class="workload-badge workload-<?php echo $engineer['workload_level']; ?>">
                                <?php echo ucfirst($engineer['workload_level']); ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-users"></i>
                        <p>No engineer data</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="resident.php" class="action-btn animate-in delay-1">
                <i class="fas fa-house-user"></i>
                Resident Tickets
            </a>
            <a href="visit.php" class="action-btn animate-in delay-2">
                <i class="fas fa-plane"></i>
                Visit Tickets
            </a>
            <a href="dataclient.php" class="action-btn animate-in delay-1">
                <i class="fas fa-database"></i>
                Client Data
            </a>
            <a href="engineerhistory.php" class="action-btn animate-in delay-2">
                <i class="fas fa-history"></i>
                Engineer History
            </a>
            <a href="engineerworkload.php" class="action-btn animate-in delay-3">
                <i class="fas fa-chart-bar"></i>
                Workload Overview
            </a>
            <a href="resident_monitoring.php" class="action-btn animate-in delay-3">
                <i class="fas fa-tasks"></i>
                Monitor Resident
            </a>
            <a href="visit_monitoring.php" class="action-btn animate-in">
                <i class="fas fa-tasks"></i>
                Monitor Visit
            </a>
        </div>

        <div class="live-time animate-in">
            <i class="fas fa-sync-alt"></i> Auto-refresh in <span id="refreshCountdown">30</span> seconds
        </div>
    </div>

    <script>
        // Update Time
        function updateTime() {
            const now = new Date();
            const dateOptions = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
            const timeOptions = { hour: '2-digit', minute: '2-digit', second: '2-digit' };
            
            document.getElementById('currentDate').textContent = 
                now.toLocaleDateString('en-US', dateOptions);
            document.getElementById('currentTime').textContent = 
                now.toLocaleTimeString('en-US', timeOptions);
        }
        
        setInterval(updateTime, 1000);
        
        // Auto-refresh
        let refreshCountdown = 30;
        const countdownElement = document.getElementById('refreshCountdown');
        
        function updateCountdown() {
            refreshCountdown--;
            countdownElement.textContent = refreshCountdown;
            
            if (refreshCountdown <= 0) {
                location.reload();
            }
        }
        
        setInterval(updateCountdown, 1000);
        
        // Ticket Distribution Chart
        const ticketChartCtx = document.getElementById('ticketChart').getContext('2d');
        const ticketChart = new Chart(ticketChartCtx, {
            type: 'doughnut',
            data: {
                labels: ['Resident Active', 'Visit Active', 'In Progress', 'Completed'],
                datasets: [{
                    data: [
                        <?php echo $stats['active_resident_tickets']; ?>,
                        <?php echo $stats['active_visit_tickets']; ?>,
                        <?php echo $stats['inprogress_tickets']; ?>,
                        <?php echo $stats['completed_tickets']; ?>
                    ],
                    backgroundColor: [
                        '#4e73df',  // Resident Active - Blue
                        '#1cc88a',  // Visit Active - Green
                        '#f6c23e',  // In Progress - Yellow
                        '#36b9cc'   // Completed - Cyan
                    ],
                    borderWidth: 1,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '70%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#000000',
                            font: {
                                size: 11
                            }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                const value = context.raw || 0;
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = Math.round((value / total) * 100);
                                return `${label}: ${value} (${percentage}%)`;
                            }
                        }
                    }
                }
            }
        });
        
        // Engineer Workload Chart (Horizontal Bar Chart)
        <?php
        $engineerNames = [];
        $engineerResident = [];
        $engineerVisit = [];
        $engineerTotal = [];
        
        foreach ($stats['engineer_distribution'] as $engineer) {
            $engineerNames[] = $engineer['name'];
            $engineerResident[] = $engineer['resident_tickets'];
            $engineerVisit[] = $engineer['visit_tickets'];
            $engineerTotal[] = $engineer['total_tickets'];
        }
        ?>
        
        const engineerChartCtx = document.getElementById('engineerChart').getContext('2d');
        const engineerChart = new Chart(engineerChartCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($engineerNames); ?>,
                datasets: [
                    {
                        label: 'Resident Tickets',
                        data: <?php echo json_encode($engineerResident); ?>,
                        backgroundColor: '#4e73df',
                        borderColor: '#4e73df',
                        borderWidth: 1
                    },
                    {
                        label: 'Visit Tickets',
                        data: <?php echo json_encode($engineerVisit); ?>,
                        backgroundColor: '#1cc88a',
                        borderColor: '#1cc88a',
                        borderWidth: 1
                    }
                ]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: {
                        beginAtZero: true,
                        ticks: {
                            color: '#000000',
                            stepSize: 1
                        },
                        grid: {
                            color: 'rgba(0,0,0,0.05)'
                        }
                    },
                    y: {
                        ticks: {
                            color: '#000000'
                        },
                        grid: {
                            display: false
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            color: '#000000'
                        }
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                        callbacks: {
                            label: function(context) {
                                let label = context.dataset.label || '';
                                if (label) {
                                    label += ': ';
                                }
                                label += context.parsed.x;
                                return label;
                            }
                        }
                    }
                }
            }
        });
        
        function updateTicketChart(period) {
            const btns = document.querySelectorAll('#ticketChart').closest('.chart-container').querySelectorAll('.chart-btn');
            btns.forEach(btn => btn.classList.remove('active'));
            event.target.classList.add('active');
            
            // Update chart based on period
            console.log('Updating ticket chart for:', period);
            // In real implementation, you would make an AJAX call here
        }
        
        function updateEngineerChart(view) {
            const btns = document.querySelectorAll('#engineerChart').closest('.chart-container').querySelectorAll('.chart-btn');
            btns.forEach(btn => btn.classList.remove('active'));
            event.target.classList.add('active');
            
            // Update chart based on view
            console.log('Updating engineer chart view:', view);
            // In real implementation, you would make an AJAX call here
        }
        
        // Animation on scroll
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };
        
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }
            });
        }, observerOptions);
        
        // Observe all animate-in elements
        document.querySelectorAll('.animate-in').forEach((el) => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(20px)';
            el.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
            observer.observe(el);
        });
        
        // Smooth hover effects
        document.querySelectorAll('.stat-card, .action-btn').forEach(card => {
            card.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-5px)';
            });
            
            card.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0)';
            });
        });
        
        // Chart button active state
        document.querySelectorAll('.chart-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const container = this.closest('.chart-actions');
                container.querySelectorAll('.chart-btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
            });
        });
    </script>
</body>
</html>