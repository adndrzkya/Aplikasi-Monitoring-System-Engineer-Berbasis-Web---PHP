<?php
session_start();
require 'C:/xampp/htdocs/binarekaweb/koneksi.php';

// Inisialisasi session history jika belum ada
if (!isset($_SESSION['engineer_history'])) {
    $_SESSION['engineer_history'] = [];
}

// FUNCTION: Get history from database - HANYA yang ada PERGANTIAN engineer (BUKAN initial assignment)
function getHistoryFromDatabase($conn, $filters = []) {
    $query = "SELECT * FROM engineer_history WHERE 1=1";
    $params = [];
    $types = '';
    
    if (!empty($filters['engineer'])) {
        $query .= " AND (old_engineers LIKE ? OR new_engineers LIKE ?)";
        $searchTerm = '%' . $filters['engineer'] . '%';
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $types .= 'ss';
    }
    
    if (!empty($filters['ticket_type'])) {
        $query .= " AND ticket_type = ?";
        $params[] = $filters['ticket_type'];
        $types .= 's';
    }
    
    if (!empty($filters['company'])) {
        $query .= " AND company_name LIKE ?";
        $params[] = '%' . $filters['company'] . '%';
        $types .= 's';
    }
    
    if (!empty($filters['date_from'])) {
        $query .= " AND DATE(timestamp) >= ?";
        $params[] = $filters['date_from'];
        $types .= 's';
    }
    
    if (!empty($filters['date_to'])) {
        $query .= " AND DATE(timestamp) <= ?";
        $params[] = $filters['date_to'];
        $types .= 's';
    }
    
    $query .= " ORDER BY timestamp DESC";
    
    $stmt = $conn->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $history = [];
    while ($row = $result->fetch_assoc()) {
        // Decode JSON engineers array dengan error handling
        $old_engineers = json_decode($row['old_engineers'], true);
        $new_engineers = json_decode($row['new_engineers'], true);
        
        $row['old_engineers'] = is_array($old_engineers) ? $old_engineers : [];
        $row['new_engineers'] = is_array($new_engineers) ? $new_engineers : [];
        
        // HANYA tampilkan jika ada PERGANTIAN engineer DAN old engineers tidak kosong
        // (BUKAN initial assignment)
        if (!empty($row['old_engineers'])) {
            $added = array_diff($row['new_engineers'], $row['old_engineers']);
            $removed = array_diff($row['old_engineers'], $row['new_engineers']);
            
            if (!empty($added) || !empty($removed)) {
                // Ada pergantian engineer, tampilkan
                $history[] = $row;
            }
            // Jika tidak ada perubahan sama sekali, skip (tidak ditampilkan)
        }
        // Jika old engineers kosong (initial assignment), skip (tidak ditampilkan)
    }
    
    $stmt->close();
    return $history;
}

// FUNCTION: Update history reason
function updateHistoryReason($conn, $ticketId, $timestamp, $newReason) {
    $query = "UPDATE engineer_history SET change_reason = ? WHERE ticket_id = ? AND timestamp = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("sss", $newReason, $ticketId, $timestamp);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

// FUNCTION: Clear all history
function clearAllHistory($conn) {
    $query = "DELETE FROM engineer_history";
    $result = $conn->query($query);
    return $result;
}

// FUNCTION: Get statistics data - HANYA yang ada PERGANTIAN (BUKAN initial)
function getHistoryStatistics($conn, $filters = []) {
    $stats = [
        'total_changes' => 0,
        'total_engineers' => 0,
        'total_companies' => 0,
        'changes_today' => 0,
        'changes_this_week' => 0,
        'engineer_replacements' => 0
    ];
    
    // Build WHERE clause untuk filter
    $whereClause = "WHERE old_engineers != '[]' AND old_engineers IS NOT NULL AND old_engineers != ''";
    
    if (!empty($filters['engineer'])) {
        $whereClause .= " AND (old_engineers LIKE '%" . $conn->real_escape_string($filters['engineer']) . "%' OR new_engineers LIKE '%" . $conn->real_escape_string($filters['engineer']) . "%')";
    }
    if (!empty($filters['ticket_type'])) {
        $whereClause .= " AND ticket_type = '" . $conn->real_escape_string($filters['ticket_type']) . "'";
    }
    if (!empty($filters['company'])) {
        $whereClause .= " AND company_name LIKE '%" . $conn->real_escape_string($filters['company']) . "%'";
    }
    if (!empty($filters['date_from'])) {
        $whereClause .= " AND DATE(timestamp) >= '" . $conn->real_escape_string($filters['date_from']) . "'";
    }
    if (!empty($filters['date_to'])) {
        $whereClause .= " AND DATE(timestamp) <= '" . $conn->real_escape_string($filters['date_to']) . "'";
    }
    
    // Total changes (hanya pergantian, BUKAN initial assignment)
    $query = "SELECT COUNT(*) as total FROM engineer_history $whereClause";
    $result = $conn->query($query);
    if ($result && $row = $result->fetch_assoc()) {
        $stats['total_changes'] = $row['total'];
    }
    
    // Hitung engineer replacements (yang benar-benar ada perubahan)
    $queryReplacements = "SELECT * FROM engineer_history $whereClause";
    $resultReplacements = $conn->query($queryReplacements);
    $replacements = 0;
    $engineersSet = [];
    $companiesSet = [];
    
    if ($resultReplacements && $resultReplacements->num_rows > 0) {
        while ($row = $resultReplacements->fetch_assoc()) {
            $old_engineers = json_decode($row['old_engineers'], true);
            $new_engineers = json_decode($row['new_engineers'], true);
            
            $old_engineers = is_array($old_engineers) ? $old_engineers : [];
            $new_engineers = is_array($new_engineers) ? $new_engineers : [];
            
            // Cek apakah ada pergantian
            $added = array_diff($new_engineers, $old_engineers);
            $removed = array_diff($old_engineers, $new_engineers);
            
            if (!empty($added) || !empty($removed)) {
                $replacements++;
            }
            
            // Collect engineers
            foreach ($old_engineers as $eng) {
                if (!empty($eng)) $engineersSet[$eng] = true;
            }
            foreach ($new_engineers as $eng) {
                if (!empty($eng)) $engineersSet[$eng] = true;
            }
            
            // Collect companies
            if (!empty($row['company_name'])) {
                $companiesSet[$row['company_name']] = true;
            }
        }
        
        $stats['engineer_replacements'] = $replacements;
        $stats['total_engineers'] = count($engineersSet);
        $stats['total_companies'] = count($companiesSet);
    }
    
    // Changes today dalam filter
    $queryToday = "SELECT COUNT(*) as total FROM engineer_history $whereClause AND DATE(timestamp) = CURDATE()";
    $resultToday = $conn->query($queryToday);
    if ($resultToday && $rowToday = $resultToday->fetch_assoc()) {
        $stats['changes_today'] = $rowToday['total'];
    }
    
    // Changes this week dalam filter
    $queryWeek = "SELECT COUNT(*) as total FROM engineer_history $whereClause AND YEARWEEK(timestamp) = YEARWEEK(NOW())";
    $resultWeek = $conn->query($queryWeek);
    if ($resultWeek && $rowWeek = $resultWeek->fetch_assoc()) {
        $stats['changes_this_week'] = $rowWeek['total'];
    }
    
    return $stats;
}

// Initialize filter variables
$filterEngineer = $_GET['engineer'] ?? '';
$filterTicketType = $_GET['ticket_type'] ?? '';
$filterCompany = $_GET['company'] ?? '';
$filterDateFrom = $_GET['date_from'] ?? '';
$filterDateTo = $_GET['date_to'] ?? '';

// Handle POST request for editing reason
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_reason'])) {
    $ticketId = $_POST['ticket_id'];
    $timestamp = $_POST['timestamp'];
    $newReason = $_POST['new_reason'];
    
    if (updateHistoryReason($conn, $ticketId, $timestamp, $newReason)) {
        // Update session data juga
        foreach ($_SESSION['engineer_history'] as &$record) {
            if ($record['ticket_id'] == $ticketId && $record['timestamp'] == $timestamp) {
                $record['change_reason'] = htmlspecialchars($newReason);
                break;
            }
        }
        
        $_SESSION['message'] = [
            'type' => 'success',
            'text' => 'Reason updated successfully!'
        ];
    } else {
        $_SESSION['message'] = [
            'type' => 'danger',
            'text' => 'Error updating reason. Please try again.'
        ];
    }
    
    header('Location: engineerhistory.php');
    exit;
}

// Coba ambil data dari database terlebih dahulu
$filters = [
    'engineer' => $filterEngineer,
    'ticket_type' => $filterTicketType,
    'company' => $filterCompany,
    'date_from' => $filterDateFrom,
    'date_to' => $filterDateTo
];

$historyData = getHistoryFromDatabase($conn, $filters);

// Get statistics
$stats = getHistoryStatistics($conn, $filters);

// Ambil data untuk filter dropdown dari database (hanya engineer yang pernah mengalami pergantian)
$allEngineersQuery = "
    SELECT DISTINCT TRIM(JSON_UNQUOTE(JSON_EXTRACT(old_engineers, '$[*]'))) AS engineer 
    FROM engineer_history 
    WHERE old_engineers IS NOT NULL AND old_engineers != 'null' AND old_engineers != '[]' AND old_engineers != ''
    AND old_engineers != '[]' AND JSON_LENGTH(old_engineers) > 0
    UNION
    SELECT DISTINCT TRIM(JSON_UNQUOTE(JSON_EXTRACT(new_engineers, '$[*]'))) AS engineer 
    FROM engineer_history 
    WHERE new_engineers IS NOT NULL AND new_engineers != 'null' AND new_engineers != '[]' AND new_engineers != ''
    AND old_engineers != '[]' AND JSON_LENGTH(old_engineers) > 0
    ORDER BY engineer
";
$allEngineersResult = $conn->query($allEngineersQuery);
$allEngineers = [];
if ($allEngineersResult) {
    while ($row = $allEngineersResult->fetch_assoc()) {
        if (!empty($row['engineer']) && $row['engineer'] != 'null') {
            $allEngineers[] = $row['engineer'];
        }
    }
}
$allEngineers = array_unique($allEngineers);
sort($allEngineers);

$allTicketTypesQuery = "SELECT DISTINCT ticket_type FROM engineer_history WHERE ticket_type IS NOT NULL AND old_engineers != '[]' AND old_engineers IS NOT NULL ORDER BY ticket_type";
$allTicketTypesResult = $conn->query($allTicketTypesQuery);
$allTicketTypes = [];
if ($allTicketTypesResult) {
    while ($row = $allTicketTypesResult->fetch_assoc()) {
        $allTicketTypes[] = $row['ticket_type'];
    }
}

$allCompaniesQuery = "SELECT DISTINCT company_name FROM engineer_history WHERE company_name IS NOT NULL AND old_engineers != '[]' AND old_engineers IS NOT NULL ORDER BY company_name";
$allCompaniesResult = $conn->query($allCompaniesQuery);
$allCompanies = [];
if ($allCompaniesResult) {
    while ($row = $allCompaniesResult->fetch_assoc()) {
        $allCompanies[] = $row['company_name'];
    }
}

// Export to CSV functionality
if (isset($_GET['export_csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=engineer_changes_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    
    // Add BOM for UTF-8
    fputs($output, $bom = (chr(0xEF) . chr(0xBB) . chr(0xBF)));
    
    // Headers
    fputcsv($output, [
        'Timestamp', 
        'Ticket ID', 
        'Ticket Type', 
        'Company Name', 
        'Old Engineers', 
        'New Engineers', 
        'Changed By', 
        'Change Reason',
        'Change Type'
    ]);
    
    foreach ($historyData as $record) {
        $old_engineers = implode(', ', $record['old_engineers']);
        $new_engineers = implode(', ', $record['new_engineers']);
        
        // Tentukan jenis perubahan
        $changeType = '';
        $added = array_diff($record['new_engineers'], $record['old_engineers']);
        $removed = array_diff($record['old_engineers'], $record['new_engineers']);
        
        if (!empty($added) && !empty($removed)) {
            $changeType = 'Replacement';
        } elseif (!empty($added)) {
            $changeType = 'Addition';
        } elseif (!empty($removed)) {
            $changeType = 'Removal';
        }
        
        fputcsv($output, [
            $record['timestamp'],
            $record['ticket_id'],
            $record['ticket_type'],
            $record['company_name'],
            $old_engineers,
            $new_engineers,
            $record['changed_by'],
            $record['change_reason'],
            $changeType
        ]);
    }
    
    fclose($output);
    exit;
}

// Jika ada request clear history
if (isset($_GET['clear_history'])) {
    if (clearAllHistory($conn)) {
        $_SESSION['engineer_history'] = [];
        $_SESSION['message'] = [
            'type' => 'success',
            'text' => 'All history cleared successfully!'
        ];
    } else {
        $_SESSION['message'] = [
            'type' => 'danger',
            'text' => 'Error clearing history. Please try again.'
        ];
    }
    
    header('Location: engineerhistory.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Engineer Change History</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            overflow: hidden;
        }
        
        .header {
            background: var(--primary);
            color: white;
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header-title {
            font-size: 1.5rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .content {
            padding: 2rem;
        }
        
        .filters {
            background: var(--gray-lighter);
            padding: 1.5rem;
            border-radius: 8px;
            margin-bottom: 2rem;
        }
        
        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
        }
        
        .filter-label {
            font-weight: 500;
            margin-bottom: 0.5rem;
            color: var(--dark);
            font-size: 0.875rem;
        }
        
        .form-control, .form-select {
            border: 1px solid var(--gray-light);
            border-radius: 8px;
            padding: 0.75rem 1rem;
            transition: all 0.3s ease;
            width: 100%;
            font-size: 0.9375rem;
            background-color: white;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.15);
            outline: none;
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
        
        .btn-danger {
            background-color: var(--danger);
            color: white;
        }
        
        .btn-danger:hover {
            background-color: #DC2626;
        }
        
        .btn-warning {
            background-color: var(--warning);
            color: white;
        }
        
        .btn-warning:hover {
            background-color: #D97706;
        }
        
        .btn-success {
            background-color: var(--secondary);
            color: white;
        }
        
        .btn-success:hover {
            background-color: #059669;
        }
        
        .btn-info {
            background-color: var(--info);
            color: white;
        }
        
        .btn-info:hover {
            background-color: #2563EB;
        }
        
        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
        }
        
        .history-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }
        
        .history-table th {
            background: var(--primary);
            color: white;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .history-table td {
            padding: 1rem;
            border-bottom: 1px solid var(--gray-light);
            font-size: 0.9375rem;
        }
        
        .history-table tr:hover {
            background: var(--gray-lighter);
        }
        
        .engineer-list {
            display: flex;
            flex-wrap: wrap;
            gap: 0.25rem;
        }
        
        .engineer-tag {
            background-color: var(--primary-light);
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.75rem;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }
        
        .engineer-tag.removed {
            background-color: var(--danger);
            text-decoration: line-through;
        }
        
        .engineer-tag.added {
            background-color: var(--secondary);
        }
        
        .change-details {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .change-arrow {
            color: var(--gray);
            font-size: 0.875rem;
        }
        
        .ticket-type-badge {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .badge-resident {
            background-color: #DBEAFE;
            color: #1E40AF;
        }
        
        .badge-visit {
            background-color: #D1FAE5;
            color: #065F46;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--gray);
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: var(--gray-light);
        }
        
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            text-align: center;
            transition: transform 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            font-size: 0.875rem;
            color: var(--gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .action-buttons {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }
        
        .reason-edit-form {
            display: flex;
            gap: 0.5rem;
            margin-top: 0.5rem;
        }
        
        .reason-text {
            cursor: pointer;
            transition: all 0.3s ease;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            max-width: 300px;
            word-wrap: break-word;
        }
        
        .reason-text:hover {
            background-color: var(--gray-lighter);
        }
        
        .edit-reason-input {
            flex: 1;
            padding: 0.5rem;
            border: 1px solid var(--gray-light);
            border-radius: 4px;
            font-size: 0.875rem;
            font-family: inherit;
        }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background: white;
            padding: 2rem;
            border-radius: 8px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--gray-light);
        }
        
        .modal-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--dark);
        }
        
        .close-modal {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--gray);
            transition: color 0.3s ease;
        }
        
        .close-modal:hover {
            color: var(--danger);
        }
        
        .modal-actions {
            display: flex;
            gap: 0.5rem;
            justify-content: flex-end;
            margin-top: 1.5rem;
        }
        
        .alert {
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border: none;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .alert-success {
            background-color: var(--success-bg);
            color: var(--success-text);
        }
        
        .alert-danger {
            background-color: var(--danger-bg);
            color: var(--danger-text);
        }
        
        .alert-warning {
            background-color: var(--warning-bg);
            color: var(--warning-text);
        }
        
        .alert-info {
            background-color: var(--info-bg);
            color: var(--info-text);
        }
        
        .export-info {
            background-color: var(--info-bg);
            color: var(--info-text);
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .date-filter-group {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }
        
        .change-type-badge {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.7rem;
            font-weight: 500;
            margin-left: 0.5rem;
        }
        
        .badge-addition {
            background-color: var(--success-bg);
            color: var(--success-text);
        }
        
        .badge-removal {
            background-color: var(--danger-bg);
            color: var(--danger-text);
        }
        
        .badge-replacement {
            background-color: var(--warning-bg);
            color: var(--warning-text);
        }
        
        @media (max-width: 768px) {
            .filter-grid {
                grid-template-columns: 1fr;
            }
            
            .date-filter-group {
                grid-template-columns: 1fr;
            }
            
            .history-table {
                display: block;
                overflow-x: auto;
            }
            
            body {
                padding: 1rem;
            }
            
            .stats-cards {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .change-details {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .change-arrow {
                transform: rotate(90deg);
                margin: 0.25rem 0;
            }
            
            .modal-content {
                padding: 1.5rem;
                margin: 1rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1 class="header-title">
                <i class="fas fa-history"></i>
                Engineer Change History
                <span style="font-size: 0.875rem; background: rgba(255,255,255,0.2); padding: 0.25rem 0.5rem; border-radius: 12px;">
                    Engineer Replacements Only
                </span>
            </h1>
            <div>
                <a href="resident.php" class="btn btn-secondary">
                    <i class="fas fa-house-user"></i>
                    Resident
                </a>
                <a href="visit.php" class="btn btn-secondary">
                    <i class="fas fa-plane"></i>
                    Visit
                </a>
            </div>
        </div>

        <div class="content">
            <?php if (isset($_SESSION['message'])): ?>
                <div class="alert alert-<?php echo $_SESSION['message']['type'] === 'success' ? 'success' : 'danger' ?>">
                    <i class="fas <?php echo $_SESSION['message']['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
                    <div><?php echo $_SESSION['message']['text'] ?></div>
                </div>
                <?php unset($_SESSION['message']); ?>
            <?php endif; ?>

            <!-- Statistics -->
            <div class="stats-cards">
                <div class="stat-card">
                    <div class="stat-number"><?php echo $stats['total_changes']; ?></div>
                    <div class="stat-label">Total Changes</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $stats['engineer_replacements']; ?></div>
                    <div class="stat-label">Engineer Replacements</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $stats['total_engineers']; ?></div>
                    <div class="stat-label">Engineers Involved</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $stats['changes_today']; ?></div>
                    <div class="stat-label">Changes Today</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $stats['changes_this_week']; ?></div>
                    <div class="stat-label">Changes This Week</div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="action-buttons">
                <a href="?export_csv=true" class="btn btn-success">
                    <i class="fas fa-file-export"></i>
                    Export to CSV
                </a>
                <a href="?clear_history=true" class="btn btn-danger" onclick="return confirm('Are you sure you want to clear all history? This action cannot be undone.')">
                    <i class="fas fa-trash"></i>
                    Clear All History
                </a>
            </div>

            <!-- Filters Section -->
            <div class="filters">
                <h3 style="margin-bottom: 1rem; color: var(--dark);">
                    <i class="fas fa-filter"></i>
                    Filter History
                </h3>
                <form method="GET" action="">
                    <div class="filter-grid">
                        <div class="filter-group">
                            <label class="filter-label">Engineer</label>
                            <select name="engineer" class="form-select">
                                <option value="">All Engineers</option>
                                <?php foreach ($allEngineers as $engineer): ?>
                                    <option value="<?php echo $engineer; ?>" <?php echo $filterEngineer === $engineer ? 'selected' : ''; ?>>
                                        <?php echo $engineer; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label class="filter-label">Ticket Type</label>
                            <select name="ticket_type" class="form-select">
                                <option value="">All Types</option>
                                <?php foreach ($allTicketTypes as $type): ?>
                                    <option value="<?php echo $type; ?>" <?php echo $filterTicketType === $type ? 'selected' : ''; ?>>
                                        <?php echo $type; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label class="filter-label">Company</label>
                            <input type="text" name="company" class="form-control" placeholder="Search company..." value="<?php echo htmlspecialchars($filterCompany); ?>">
                        </div>
                        
                        <div class="filter-group date-filter-group">
                            <div>
                                <label class="filter-label">Date From</label>
                                <input type="date" name="date_from" class="form-control" value="<?php echo htmlspecialchars($filterDateFrom); ?>">
                            </div>
                            <div>
                                <label class="filter-label">Date To</label>
                                <input type="date" name="date_to" class="form-control" value="<?php echo htmlspecialchars($filterDateTo); ?>">
                            </div>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 1rem; margin-top: 1rem; flex-wrap: wrap;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i>
                            Apply Filters
                        </button>
                        <a href="engineerhistory.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i>
                            Clear Filters
                        </a>
                    </div>
                </form>
            </div>

            <!-- Results Section -->
            <h3 style="margin-bottom: 1rem; color: var(--dark);">
                <i class="fas fa-list"></i>
                Engineer Replacement History (<?php echo count($historyData); ?> changes)
                <?php if (!empty($filterEngineer) || !empty($filterTicketType) || !empty($filterCompany) || !empty($filterDateFrom) || !empty($filterDateTo)): ?>
                    <span style="font-size: 0.875rem; color: var(--gray); margin-left: 1rem;">
                        (Filtered)
                    </span>
                <?php endif; ?>
            </h3>
            
            <?php if (count($historyData) > 0): ?>
                <div style="overflow-x: auto;">
                    <table class="history-table">
                        <thead>
                            <tr>
                                <th>Timestamp</th>
                                <th>Ticket ID</th>
                                <th>Type</th>
                                <th>Company</th>
                                <th>Engineer Changes</th>
                                <th>Changed By</th>
                                <th>Reason</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($historyData as $record): 
                                $added = array_diff($record['new_engineers'], $record['old_engineers']);
                                $removed = array_diff($record['old_engineers'], $record['new_engineers']);
                                
                                // Tentukan jenis perubahan
                                $changeType = '';
                                $changeTypeBadge = '';
                                if (!empty($added) && !empty($removed)) {
                                    $changeType = 'Replacement';
                                    $changeTypeBadge = 'badge-replacement';
                                } elseif (!empty($added)) {
                                    $changeType = 'Addition';
                                    $changeTypeBadge = 'badge-addition';
                                } elseif (!empty($removed)) {
                                    $changeType = 'Removal';
                                    $changeTypeBadge = 'badge-removal';
                                }
                            ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 500;"><?php echo date('M d, Y', strtotime($record['timestamp'])); ?></div>
                                        <div style="font-size: 0.75rem; color: var(--gray);"><?php echo date('H:i:s', strtotime($record['timestamp'])); ?></div>
                                    </td>
                                    <td style="font-weight: 500;"><?php echo $record['ticket_id']; ?></td>
                                    <td>
                                        <span class="ticket-type-badge badge-<?php echo strtolower($record['ticket_type']); ?>">
                                            <?php echo $record['ticket_type']; ?>
                                        </span>
                                    </td>
                                    <td style="font-weight: 500;"><?php echo $record['company_name']; ?></td>
                                    <td>
                                        <div class="change-details">
                                            <div class="engineer-list">
                                                <?php foreach ($record['old_engineers'] as $engineer): ?>
                                                    <?php if (in_array($engineer, $removed)): ?>
                                                        <span class="engineer-tag removed" title="Removed: <?php echo $engineer; ?>">
                                                            <i class="fas fa-user-minus"></i> <?php echo $engineer; ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="engineer-tag" title="Maintained: <?php echo $engineer; ?>">
                                                            <i class="fas fa-user"></i> <?php echo $engineer; ?>
                                                        </span>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </div>
                                            
                                            <div class="change-arrow">
                                                <i class="fas fa-arrow-right"></i>
                                            </div>
                                            
                                            <div class="engineer-list">
                                                <?php foreach ($record['new_engineers'] as $engineer): ?>
                                                    <?php if (in_array($engineer, $added)): ?>
                                                        <span class="engineer-tag added" title="Added: <?php echo $engineer; ?>">
                                                            <i class="fas fa-user-plus"></i> <?php echo $engineer; ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="engineer-tag" title="Maintained: <?php echo $engineer; ?>">
                                                            <i class="fas fa-user"></i> <?php echo $engineer; ?>
                                                        </span>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        
                                        <!-- Summary perubahan -->
                                        <?php if (!empty($added) || !empty($removed)): ?>
                                            <div style="margin-top: 0.5rem;">
                                                <?php if (!empty($changeType)): ?>
                                                    <span class="change-type-badge <?php echo $changeTypeBadge; ?>">
                                                        <?php echo $changeType; ?>
                                                    </span>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($added)): ?>
                                                    <span style="font-size: 0.75rem; color: var(--success-text); margin-left: 0.5rem;">
                                                        <i class="fas fa-plus"></i> <?php echo implode(', ', $added); ?>
                                                    </span>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($removed)): ?>
                                                    <span style="font-size: 0.75rem; color: var(--danger-text); margin-left: 0.5rem;">
                                                        <i class="fas fa-minus"></i> <?php echo implode(', ', $removed); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $record['changed_by']; ?></td>
                                    <td>
                                        <div class="reason-text" onclick="openEditReasonModal('<?php echo $record['ticket_id']; ?>', '<?php echo $record['timestamp']; ?>', '<?php echo htmlspecialchars($record['change_reason'], ENT_QUOTES); ?>')">
                                            <?php echo !empty($record['change_reason']) ? $record['change_reason'] : '<span style="color: var(--gray); font-style: italic;">No reason provided</span>'; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <button class="btn btn-warning btn-sm" onclick="openEditReasonModal('<?php echo $record['ticket_id']; ?>', '<?php echo $record['timestamp']; ?>', '<?php echo htmlspecialchars($record['change_reason'], ENT_QUOTES); ?>')">
                                            <i class="fas fa-edit"></i>
                                            Edit Reason
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-history"></i>
                    <h3>No Engineer Replacement History</h3>
                    <p>No engineer replacement changes recorded yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Edit Reason Modal -->
    <div id="editReasonModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Edit Change Reason</h3>
                <button class="close-modal" onclick="closeEditReasonModal()">&times;</button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="edit_reason" value="1">
                <input type="hidden" id="editTicketId" name="ticket_id">
                <input type="hidden" id="editTimestamp" name="timestamp">
                
                <div class="filter-group">
                    <label class="filter-label">Change Reason</label>
                    <textarea id="editReasonText" name="new_reason" class="form-control" rows="4" placeholder="Enter the reason for this engineer change..."></textarea>
                </div>
                
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeEditReasonModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openEditReasonModal(ticketId, timestamp, currentReason) {
            document.getElementById('editTicketId').value = ticketId;
            document.getElementById('editTimestamp').value = timestamp;
            document.getElementById('editReasonText').value = currentReason;
            document.getElementById('editReasonModal').style.display = 'flex';
        }
        
        function closeEditReasonModal() {
            document.getElementById('editReasonModal').style.display = 'none';
        }
        
        window.onclick = function(event) {
            const modal = document.getElementById('editReasonModal');
            if (event.target === modal) {
                closeEditReasonModal();
            }
        }

        // Auto-refresh setiap 60 detik
        setTimeout(() => {
            window.location.reload();
        }, 60000);

        // Add confirmation for clear history
        document.addEventListener('DOMContentLoaded', function() {
            const clearHistoryLink = document.querySelector('a[href*="clear_history"]');
            if (clearHistoryLink) {
                clearHistoryLink.addEventListener('click', function(e) {
                    if (!confirm('Are you sure you want to clear ALL engineer change history? This action cannot be undone and will remove all records.')) {
                        e.preventDefault();
                    }
                });
            }
        });
    </script>
</body>
</html>