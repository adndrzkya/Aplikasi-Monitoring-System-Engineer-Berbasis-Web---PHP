<?php
session_start();
require 'C:/xampp/htdocs/binarekaweb/koneksi.php';

if (!isset($_SESSION['tickets'])) {
    $_SESSION['tickets'] = [];
}

// Get search parameter
$searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';

function columnExists($conn, $table, $column) {
    $result = $conn->query("SHOW COLUMNS FROM $table LIKE '$column'");
    return $result->num_rows > 0;
}

function checkAndAddColumns($conn) {
    $columns = [
        'completion_notes' => 'TEXT',
        'trouble_notes' => 'TEXT', 
        'completion_file' => 'VARCHAR(255)',
        'trouble_file' => 'VARCHAR(255)',
        'monitoring_status' => 'VARCHAR(20) DEFAULT NULL',
        'task_type' => 'VARCHAR(255) DEFAULT "General Task"',
        'accepted_at' => 'DATETIME',
        'accepted_by' => 'VARCHAR(255)'
    ];
    
    foreach ($columns as $column => $type) {
        if (!columnExists($conn, 'mgvisit', $column)) {
            $alterQuery = "ALTER TABLE mgvisit ADD COLUMN $column $type";
            if ($conn->query($alterQuery)) {
                error_log("$column column added successfully to mgvisit");
            } else {
                error_log("Error adding $column to mgvisit: " . $conn->error);
            }
        }
    }
}

checkAndAddColumns($conn);

function syncDeletedTickets($conn) {
    $query = "SELECT mg.id FROM mgvisit mg 
              LEFT JOIN visit v ON mg.id = v.id 
              WHERE v.id IS NULL";
    
    $result = $conn->query($query);
    
    if ($result && $result->num_rows > 0) {
        error_log("Found " . $result->num_rows . " orphaned tickets in mgvisit to delete");
        
        $deletedCount = 0;
        while ($row = $result->fetch_assoc()) {
            $ticketId = $row['id'];
            
            $deleteQuery = "DELETE FROM mgvisit WHERE id = ?";
            $deleteStmt = $conn->prepare($deleteQuery);
            $deleteStmt->bind_param("s", $ticketId);
            
            if ($deleteStmt->execute()) {
                $deletedCount++;
                error_log("Successfully deleted orphaned ticket {$ticketId} from mgvisit");
            } else {
                error_log("Failed to delete orphaned ticket {$ticketId}: " . $deleteStmt->error);
            }
            
            $deleteStmt->close();
        }
        
        if ($deletedCount > 0) {
            error_log("Successfully deleted {$deletedCount} orphaned tickets from mgvisit");
            return $deletedCount;
        }
    } else {
        error_log("No orphaned tickets found in mgvisit");
    }
    
    return 0;
}

function syncTicketStatus($conn) {
    $query = "SELECT id, status FROM visit WHERE status IN ('active', 'inprogress', 'completed', 'trouble')";
    $result = $conn->query($query);
    
    if ($result && $result->num_rows > 0) {
        $updatedCount = 0;
        
        while ($row = $result->fetch_assoc()) {
            $ticketId = $row['id'];
            $newStatus = $row['status'];
            
            $checkQuery = "SELECT status, monitoring_status FROM mgvisit WHERE id = ?";
            $checkStmt = $conn->prepare($checkQuery);
            $checkStmt->bind_param("s", $ticketId);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            
            if ($checkResult->num_rows > 0) {
                $mgTicket = $checkResult->fetch_assoc();
                $currentStatus = $mgTicket['status'];
                $monitoringStatus = $mgTicket['monitoring_status'];
                
                if ($currentStatus !== $newStatus) {
                    $updateQuery = "UPDATE mgvisit SET status = ?, updated_at = NOW() WHERE id = ?";
                    $updateStmt = $conn->prepare($updateQuery);
                    $updateStmt->bind_param("ss", $newStatus, $ticketId);
                    
                    if ($updateStmt->execute()) {
                        $updatedCount++;
                        error_log("Updated ticket {$ticketId} status from {$currentStatus} to {$newStatus} (monitoring_status: {$monitoringStatus})");
                    } else {
                        error_log("Failed to update ticket {$ticketId} status: " . $updateStmt->error);
                    }
                    
                    $updateStmt->close();
                }
            }
            
            $checkStmt->close();
        }
        
        if ($updatedCount > 0) {
            error_log("Successfully updated {$updatedCount} ticket statuses");
            return $updatedCount;
        }
    }
    
    return 0;
}

function syncNewTicketsToMgVisit($conn) {
    $query = "SELECT v.* FROM visit v 
              LEFT JOIN mgvisit mg ON v.id = mg.id 
              WHERE mg.id IS NULL 
              AND v.status IN ('active', 'inprogress', 'completed', 'trouble')";
    
    $result = $conn->query($query);
    
    if ($result && $result->num_rows > 0) {
        error_log("Found " . $result->num_rows . " new tickets to sync from visit to mgvisit");
        
        $syncedCount = 0;
        while ($row = $result->fetch_assoc()) {
            $ticketId = $row['id'];
            
            $insertQuery = "INSERT INTO mgvisit (
                id, nama_perusahaan, nama_engineer, tanggal_mulai, 
                tanggal_berakhir, deskripsi, status, monitoring_status, task_type, 
                accepted_at, accepted_by, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $insertStmt = $conn->prepare($insertQuery);
            
            $acceptedAt = $row['accepted_at'] ?? ($row['status'] == 'inprogress' ? date('Y-m-d H:i:s') : null);
            $acceptedBy = $row['accepted_by'] ?? ($row['status'] == 'inprogress' ? 'Visit' : null);
            $taskType = $row['task_type'] ?? 'General Task';
            $createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');
            $updatedAt = $row['updated_at'] ?? date('Y-m-d H:i:s');
            
            $monitoringStatus = null;
            
            $insertStmt->bind_param(
                "sssssssssssss",
                $row['id'],
                $row['nama_perusahaan'],
                $row['nama_engineer'],
                $row['tanggal_mulai'],
                $row['tanggal_berakhir'],
                $row['deskripsi'],
                $row['status'],
                $monitoringStatus,
                $taskType,
                $acceptedAt,
                $acceptedBy,
                $createdAt,
                $updatedAt
            );
            
            if ($insertStmt->execute()) {
                $syncedCount++;
                error_log("Successfully synced NEW ticket {$ticketId} to mgvisit with status: {$row['status']}");
            } else {
                error_log("Error syncing NEW ticket {$ticketId}: " . $insertStmt->error);
            }
            
            $insertStmt->close();
        }
        
        error_log("Successfully synced {$syncedCount} NEW tickets to mgvisit");
        return $syncedCount;
    } else {
        error_log("No NEW tickets found in visit table to sync");
        return 0;
    }
}

$deletedCount = syncDeletedTickets($conn);
$statusUpdatedCount = syncTicketStatus($conn);
$syncedCount = syncNewTicketsToMgVisit($conn);

if ($deletedCount > 0 || $statusUpdatedCount > 0 || $syncedCount > 0) {
    error_log("Sync completed: {$syncedCount} new tickets synced, {$statusUpdatedCount} statuses updated, {$deletedCount} orphaned tickets deleted");
}

function getFilePath($filename, $type = 'completion') {
    if (empty($filename)) {
        return null;
    }
    
    $possiblePaths = [
        "uploads/$filename",
        "../uploads/$filename",
        "../../uploads/$filename",
        "binarekaweb/uploads/$filename",
        "../binarekaweb/uploads/$filename",
        "systemengineer/uploads/$filename",
        "../systemengineer/uploads/$filename",
        "binarekaweb/systemengineer/uploads/$filename",
        "../binarekaweb/systemengineer/uploads/$filename",
        "{$type}_uploads/$filename",
        "../{$type}_uploads/$filename",
        "binarekaweb/{$type}_uploads/$filename",
        $_SERVER['DOCUMENT_ROOT'] . "/binarekaweb/uploads/$filename",
        $_SERVER['DOCUMENT_ROOT'] . "/uploads/$filename",
        $_SERVER['DOCUMENT_ROOT'] . "/binarekaweb/systemengineer/uploads/$filename"
    ];
    
    if ($type === 'completion') {
        $possiblePaths = array_merge($possiblePaths, [
            "completion_files/$filename",
            "../completion_files/$filename"
        ]);
    } else if ($type === 'trouble') {
        $possiblePaths = array_merge($possiblePaths, [
            "trouble_files/$filename",
            "../trouble_files/$filename"
        ]);
    }
    
    foreach ($possiblePaths as $path) {
        if (file_exists($path)) {
            error_log("File found: $path");
            return $path;
        }
    }
    
    error_log("File not found: $filename - Checked paths: " . implode(', ', $possiblePaths));
    return null;
}

function getDoneTickets($conn, $searchTerm = '') {
    $query = "SELECT mg.*, mg.completion_notes, mg.completion_file FROM mgvisit mg 
              WHERE mg.monitoring_status = 'done'";
    
    if (!empty($searchTerm)) {
        $searchTerm = "%" . $conn->real_escape_string($searchTerm) . "%";
        $query .= " AND (mg.nama_perusahaan LIKE ? OR mg.deskripsi LIKE ? OR mg.task_type LIKE ?)";
    }
    
    $query .= " ORDER BY mg.updated_at DESC";
    
    $tickets = [];
    
    if (!empty($searchTerm)) {
        $stmt = $conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
            $stmt->execute();
            $result = $stmt->get_result();
        } else {
            error_log("Prepare failed in getDoneTickets: " . $conn->error);
            return $tickets;
        }
    } else {
        $result = $conn->query($query);
    }
    
    if ($result) {
        if ($result->num_rows > 0) {
            error_log("Found " . $result->num_rows . " done tickets in mgvisit (monitoring_status = done)");
            while ($row = $result->fetch_assoc()) {
                if (!empty($row['nama_engineer'])) {
                    $engineers = json_decode($row['nama_engineer'], true);
                    $row['nama_engineer'] = is_array($engineers) ? $engineers : 
                                           (is_string($row['nama_engineer']) ? [$row['nama_engineer']] : ['Unknown Engineer']);
                } else {
                    $row['nama_engineer'] = ['Unknown Engineer'];
                }
                
                if (!isset($row['task_type']) || empty($row['task_type'])) {
                    $row['task_type'] = 'General Task';
                }
                
                $row['completion_file_path'] = !empty($row['completion_file']) ? 
                    getFilePath($row['completion_file'], 'completion') : null;
                $row['completion_file_exists'] = $row['completion_file_path'] !== null;
                
                $tickets[] = $row;
            }
        } else {
            error_log("No done tickets found in mgvisit (monitoring_status = done)");
        }
    } else {
        error_log("Query error in getDoneTickets: " . $conn->error);
    }
    
    return $tickets;
}

function getTroubleTickets($conn, $searchTerm = '') {
    $query = "SELECT mg.*, mg.trouble_notes, mg.trouble_file FROM mgvisit mg 
              WHERE mg.monitoring_status = 'trouble'";
    
    if (!empty($searchTerm)) {
        $searchTerm = "%" . $conn->real_escape_string($searchTerm) . "%";
        $query .= " AND (mg.nama_perusahaan LIKE ? OR mg.deskripsi LIKE ? OR mg.task_type LIKE ?)";
    }
    
    $query .= " ORDER BY mg.updated_at DESC";
    
    $tickets = [];
    
    if (!empty($searchTerm)) {
        $stmt = $conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
            $stmt->execute();
            $result = $stmt->get_result();
        } else {
            error_log("Prepare failed in getTroubleTickets: " . $conn->error);
            return $tickets;
        }
    } else {
        $result = $conn->query($query);
    }
    
    if ($result) {
        if ($result->num_rows > 0) {
            error_log("Found " . $result->num_rows . " trouble tickets in mgvisit (monitoring_status = trouble)");
            while ($row = $result->fetch_assoc()) {
                if (!empty($row['nama_engineer'])) {
                    $engineers = json_decode($row['nama_engineer'], true);
                    $row['nama_engineer'] = is_array($engineers) ? $engineers : 
                                           (is_string($row['nama_engineer']) ? [$row['nama_engineer']] : ['Unknown Engineer']);
                } else {
                    $row['nama_engineer'] = ['Unknown Engineer'];
                }
                
                if (!isset($row['task_type']) || empty($row['task_type'])) {
                    $row['task_type'] = 'General Task';
                }
                
                $row['trouble_file_path'] = !empty($row['trouble_file']) ? 
                    getFilePath($row['trouble_file'], 'trouble') : null;
                $row['trouble_file_exists'] = $row['trouble_file_path'] !== null;
                
                $tickets[] = $row;
            }
        } else {
            error_log("No trouble tickets found in mgvisit (monitoring_status = trouble)");
        }
    } else {
        error_log("Query error in getTroubleTickets: " . $conn->error);
    }
    
    return $tickets;
}

$doneTickets = getDoneTickets($conn, $searchTerm);
$troubleTickets = getTroubleTickets($conn, $searchTerm);

error_log("Final Counts - Done: " . count($doneTickets) . ", Trouble: " . count($troubleTickets));

$completedTicket = null;
$troubleTicket = null;

if (isset($_GET['completed_ticket'])) {
    $ticketId = $_GET['completed_ticket'];
    $query = "SELECT * FROM mgvisit WHERE id = ?";
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("s", $ticketId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $completedTicket = $result->fetch_assoc();
            if (!empty($completedTicket['nama_engineer'])) {
                $engineers = json_decode($completedTicket['nama_engineer'], true);
                $completedTicket['nama_engineer'] = is_array($engineers) ? $engineers : 
                                                  (is_string($completedTicket['nama_engineer']) ? [$completedTicket['nama_engineer']] : ['Unknown Engineer']);
            } else {
                $completedTicket['nama_engineer'] = ['Unknown Engineer'];
            }
            $completedTicket['completion_file_path'] = !empty($completedTicket['completion_file']) ? 
                getFilePath($completedTicket['completion_file'], 'completion') : null;
            $completedTicket['completion_file_exists'] = $completedTicket['completion_file_path'] !== null;
        }
    }
}

if (isset($_GET['trouble_ticket'])) {
    $ticketId = $_GET['trouble_ticket'];
    $query = "SELECT * FROM mgvisit WHERE id = ?";
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("s", $ticketId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $troubleTicket = $result->fetch_assoc();
            if (!empty($troubleTicket['nama_engineer'])) {
                $engineers = json_decode($troubleTicket['nama_engineer'], true);
                $troubleTicket['nama_engineer'] = is_array($engineers) ? $engineers : 
                                                 (is_string($troubleTicket['nama_engineer']) ? [$troubleTicket['nama_engineer']] : ['Unknown Engineer']);
            } else {
                $troubleTicket['nama_engineer'] = ['Unknown Engineer'];
            }
            $troubleTicket['trouble_file_path'] = !empty($troubleTicket['trouble_file']) ? 
                getFilePath($troubleTicket['trouble_file'], 'trouble') : null;
            $troubleTicket['trouble_file_exists'] = $troubleTicket['trouble_file_path'] !== null;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring Project Manager - Visit</title>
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
            --trouble-bg: #FEF3C7;
            --trouble-text: #92400E;
            --done-bg: #D1FAE5;
            --done-text: #065F46;
            --completed-bg: #DBEAFE;
            --completed-text: #1E40AF;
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
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem;
        }
        
        .header {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-radius: 12px 12px 0 0;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            width: 100%;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .header-title {
            font-size: 1.5rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .content {
            background: white;
            padding: 2rem;
            border-radius: 0 0 12px 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }
        
        /* Search Box Styles */
        .search-container {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }
        
        .search-box {
            flex: 1;
            min-width: 300px;
            position: relative;
        }
        
        .search-box input {
            width: 100%;
            padding: 0.75rem 1rem 0.75rem 3rem;
            border: 1px solid var(--gray-light);
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background-color: white;
        }
        
        .search-box input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.15);
            outline: none;
        }
        
        .search-box i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray);
        }
        
        .clear-search {
            background-color: var(--gray-light);
            color: var(--dark);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        
        .clear-search:hover {
            background-color: var(--gray);
            color: white;
        }
        
        .alert {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            font-weight: 500;
            border-left: 4px solid;
        }
        
        .alert-success {
            background-color: var(--success-bg);
            color: var(--success-text);
            border-left-color: var(--success-text);
        }
        
        .alert-danger {
            background-color: var(--danger-bg);
            color: var(--danger-text);
            border-left-color: var(--danger-text);
        }
        
        .alert-warning {
            background-color: var(--warning-bg);
            color: var(--warning-text);
            border-left-color: var(--warning-text);
        }
        
        .alert-info {
            background-color: var(--info-bg);
            color: var(--info-text);
            border-left-color: var(--info-text);
        }
        
        .form-title {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 1.25rem;
            margin-bottom: 1.5rem;
            color: var(--dark);
            border-bottom: 2px solid #f0f0f0;
            padding-bottom: 0.75rem;
        }
        
        .tabs {
            display: flex;
            margin-bottom: 1.5rem;
            border-bottom: 2px solid #eaeaea;
            background: white;
            border-radius: 8px;
            padding: 0.5rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            flex-wrap: wrap;
        }
        
        .tab {
            padding: 0.75rem 1.5rem;
            cursor: pointer;
            font-weight: 500;
            color: #6b7280;
            border-radius: 6px;
            transition: all 0.3s ease;
            margin: 0.25rem;
            flex: 1;
            text-align: center;
            min-width: 150px;
        }
        
        .tab.active {
            background-color: var(--primary);
            color: white;
            box-shadow: 0 2px 4px rgba(30, 60, 114, 0.3);
        }
        
        .tab:hover:not(.active) {
            background-color: #f3f4f6;
            color: var(--dark);
        }
        
        .tab-content {
            display: none;
            animation: fadeIn 0.3s ease;
        }
        
        .tab-content.active {
            display: block;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .tabs-count {
            display: inline-block;
            background: rgba(255, 255, 255, 0.2);
            padding: 0.15rem 0.5rem;
            border-radius: 12px;
            font-size: 0.75rem;
            margin-left: 0.5rem;
        }

        .tab.active .tabs-count {
            background: rgba(255, 255, 255, 0.3);
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--gray);
            grid-column: 1 / -1;
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: var(--gray-light);
        }
        
        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
            color: var(--dark);
        }
        
        .empty-state p {
            color: var(--gray);
            max-width: 400px;
            margin: 0 auto;
        }
        
        .tickets-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }
        
        .ticket-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            border: 1px solid var(--gray-light);
            position: relative;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            display: flex;
            flex-direction: column;
        }
        
        .ticket-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.1);
        }
        
        .ticket-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1rem;
        }
        
        .ticket-company {
            font-weight: 600;
            font-size: 1.25rem;
            color: var(--primary);
        }
        
        .ticket-status {
            padding: 0.375rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        .status-done {
            background-color: var(--done-bg);
            color: var(--done-text);
        }
        
        .status-trouble {
            background-color: var(--trouble-bg);
            color: var(--trouble-text);
        }
        
        .status-completed {
            background-color: var(--completed-bg);
            color: var(--completed-text);
        }
        
        .task-type-badge {
            display: inline-block;
            background: linear-gradient(135deg, var(--primary), var(--info));
            color: white;
            padding: 0.375rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
            margin-bottom: 1rem;
            align-self: flex-start;
        }
        
        .ticket-detail {
            margin-bottom: 1rem;
        }
        
        .ticket-label {
            font-size: 0.875rem;
            color: var(--gray);
            margin-bottom: 0.25rem;
            font-weight: 500;
        }
        
        .ticket-value {
            font-size: 1rem;
            color: var(--dark);
            font-weight: 500;
        }
        
        .engineer-list {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 0.25rem;
        }
        
        .engineer-tag {
            background-color: var(--gray-lighter);
            color: var(--gray);
            padding: 0.25rem 0.5rem;
            border-radius: 6px;
            font-size: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }
        
        .ticket-dates {
            display: flex;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .date-box {
            flex: 1;
            background: var(--gray-lighter);
            padding: 0.75rem;
            border-radius: 8px;
            border: 1px solid var(--gray-light);
        }
        
        .done-info {
            background-color: var(--done-bg);
            color: var(--done-text);
            padding: 0.75rem;
            border-radius: 8px;
            font-size: 0.875rem;
            text-align: center;
            margin-top: 1rem;
            font-weight: 500;
        }
        
        .trouble-info {
            background-color: var(--trouble-bg);
            color: var(--trouble-text);
            padding: 0.75rem;
            border-radius: 8px;
            font-size: 0.875rem;
            text-align: center;
            margin-top: 1rem;
            font-weight: 500;
        }
        
        .completed-info {
            background-color: var(--completed-bg);
            color: var(--completed-text);
            padding: 0.75rem;
            border-radius: 8px;
            font-size: 0.875rem;
            text-align: center;
            margin-top: 1rem;
            font-weight: 500;
        }

        .nav-buttons {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }

        .nav-btn {
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            border: none;
            font-size: 0.9375rem;
            text-decoration: none;
        }

        .btn-primary-nav {
            background-color: var(--primary);
            color: white;
        }

        .btn-primary-nav:hover {
            background-color: var(--primary-dark);
        }

        .btn-secondary-nav {
            background-color: var(--info);
            color: white;
        }

        .btn-secondary-nav:hover {
            background-color: #2563EB;
        }

        .btn-success-nav {
            background-color: var(--secondary);
            color: white;
        }

        .btn-success-nav:hover {
            background-color: #059669;
        }

        .completion-notes {
            background-color: var(--success-bg);
            border-left: 4px solid var(--secondary);
            padding: 1rem;
            border-radius: 4px;
            margin-top: 1rem;
        }

        .completion-notes-label {
            font-weight: 600;
            color: var(--success-text);
            margin-bottom: 0.5rem;
            display: block;
            font-size: 0.875rem;
        }

        .completion-notes-content {
            color: var(--success-text);
            line-height: 1.5;
            font-size: 0.875rem;
        }

        .trouble-notes {
            background-color: var(--trouble-bg);
            border-left: 4px solid var(--warning);
            padding: 1rem;
            border-radius: 4px;
            margin-top: 1rem;
        }

        .trouble-notes-label {
            font-weight: 600;
            color: var(--trouble-text);
            margin-bottom: 0.5rem;
            display: block;
            font-size: 0.875rem;
        }

        .trouble-notes-content {
            color: var(--trouble-text);
            line-height: 1.5;
            font-size: 0.875rem;
        }

        .file-download {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--info);
            text-decoration: none;
            font-weight: 500;
            margin-top: 0.5rem;
            padding: 0.5rem;
            background: var(--info-bg);
            border-radius: 6px;
            font-size: 0.875rem;
            transition: all 0.3s ease;
        }

        .file-download:hover {
            background: var(--info);
            color: white;
        }

        .file-download.disabled {
            background: var(--gray-light);
            color: var(--gray);
            cursor: not-allowed;
            pointer-events: none;
        }

        .file-preview {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--info);
            text-decoration: none;
            font-weight: 500;
            margin-top: 0.5rem;
            padding: 0.5rem;
            background: var(--info-bg);
            border-radius: 6px;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .file-preview:hover {
            background: var(--info);
            color: white;
        }

        .file-preview.disabled {
            background: var(--gray-light);
            color: var(--gray);
            cursor: not-allowed;
            pointer-events: none;
        }

        .highlight-ticket {
            border: 2px solid var(--secondary);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        .info-note {
            background-color: var(--info-bg);
            color: var(--info-text);
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.875rem;
            border-left: 4px solid var(--info-text);
        }

        .info-note i {
            margin-right: 0.5rem;
        }

        .file-error {
            color: var(--danger);
            font-size: 0.875rem;
            margin-top: 0.5rem;
            background: var(--danger-bg);
            padding: 0.5rem;
            border-radius: 4px;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .search-results-info {
            background-color: var(--info-bg);
            color: var(--info-text);
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .debug-info {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            padding: 10px;
            margin: 10px 0;
            font-size: 12px;
            color: #6c757d;
        }

        @media (max-width: 768px) {
            .container {
                padding: 1rem;
            }
            
            .tickets-grid {
                grid-template-columns: 1fr;
            }
            
            .ticket-dates {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .tabs {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .tab {
                min-width: auto;
            }
            
            .nav-buttons {
                flex-direction: column;
            }
            
            .header-content {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .search-container {
                flex-direction: column;
            }
            
            .search-box {
                min-width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="header-content">
                <h1 class="header-title">
                    <i class="fas fa-chart-line"></i>
                    Monitoring Project Manager - Visit
                </h1>
                <div class="search-container">
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <form method="GET" id="searchForm" style="display: contents;">
                            <input type="text" name="search" placeholder="Search tickets by company name, description, or task type..." value="<?php echo htmlspecialchars($searchTerm); ?>">
                        </form>
                    </div>
                    <?php if (!empty($searchTerm)): ?>
                        <a href="?" class="btn btn-secondary clear-search">
                            <i class="fas fa-times"></i>
                            Clear Search
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="content">

            <?php if (isset($_SESSION['message'])): ?>
                <div class="alert alert-<?php echo $_SESSION['message']['type'] ?>">
                    <i class="fas <?php 
                        echo $_SESSION['message']['type'] === 'success' ? 'fa-check-circle' : 
                              ($_SESSION['message']['type'] === 'danger' ? 'fa-exclamation-circle' : 
                              ($_SESSION['message']['type'] === 'warning' ? 'fa-exclamation-triangle' : 'fa-info-circle')); 
                    ?>"></i>
                    <div><?php echo $_SESSION['message']['text'] ?></div>
                </div>
                <?php unset($_SESSION['message']); ?>
            <?php endif; ?>

            <?php if ($completedTicket): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <div>A ticket has been marked as completed! It's now shown in the Done section below.</div>
                </div>
            <?php endif; ?>

            <?php if ($troubleTicket): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    <div>A ticket has been marked as trouble! It's now shown in the Trouble section below.</div>
                </div>
            <?php endif; ?>

            <!-- Search Results Info -->
            <?php if (!empty($searchTerm)): ?>
                <div class="search-results-info">
                    <i class="fas fa-search"></i>
                    <div>
                        <strong>Search Results for:</strong> "<?php echo htmlspecialchars($searchTerm); ?>"
                        <br>
                        <small>
                            Found <?php echo count($doneTickets); ?> done ticket(s) and <?php echo count($troubleTickets); ?> trouble ticket(s)
                        </small>
                    </div>
                </div>
            <?php endif; ?>

            <div class="tabs">
                <div class="tab active" data-tab="done">
                    <i class="fas fa-clipboard-check"></i> Done Tickets 
                    <span class="tabs-count"><?php echo count($doneTickets); ?></span>
                </div>
                <div class="tab" data-tab="trouble">
                    <i class="fas fa-exclamation-triangle"></i> Trouble Tickets 
                    <span class="tabs-count"><?php echo count($troubleTickets); ?></span>
                </div>
            </div>

            <div class="tab-content active" id="done-tab">
                <h3 class="form-title">
                    <i class="fas fa-clipboard-check"></i>
                    Done Tickets (<?php echo count($doneTickets); ?>)
                </h3>
                
                <?php if (count($doneTickets) > 0): ?>
                    <div class="tickets-grid">
                        <?php foreach ($doneTickets as $ticket): 
                            $displayStatus = ($ticket['status'] === 'completed') ? 'Completed' : 'Done';
                            $statusClass = ($ticket['status'] === 'completed') ? 'status-completed' : 'status-done';
                            $statusIcon = ($ticket['status'] === 'completed') ? 'fa-check-double' : 'fa-check-circle';
                            $statusInfoClass = ($ticket['status'] === 'completed') ? 'completed-info' : 'done-info';
                            $statusInfoText = ($ticket['status'] === 'completed') ? 
                                'Completed on ' . (!empty($ticket['updated_at']) ? date('M d, Y H:i', strtotime($ticket['updated_at'])) : date('M d, Y H:i')) :
                                'Marked as Done on ' . (!empty($ticket['updated_at']) ? date('M d, Y H:i', strtotime($ticket['updated_at'])) : date('M d, Y H:i'));
                        ?>
                            <div class="ticket-card <?php echo ($completedTicket && $completedTicket['id'] == $ticket['id']) ? 'highlight-ticket' : '' ?>">
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan'] ?? 'No Company') ?></div>
                                    <div class="ticket-status <?php echo $statusClass ?>">
                                        <i class="fas <?php echo $statusIcon ?>"></i> <?php echo $displayStatus ?>
                                    </div>
                                </div>
                                
                                <?php if (!empty($ticket['task_type'])): ?>
                                <div class="task-type-badge">
                                    <i class="fas fa-tag"></i> <?php echo htmlspecialchars($ticket['task_type']) ?>
                                </div>
                                <?php endif; ?>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-users"></i> Assigned Engineers
                                    </div>
                                    <div class="engineer-list">
                                        <?php 
                                        $engineers = $ticket['nama_engineer'];
                                        foreach ($engineers as $engineer): 
                                            if (!empty($engineer)):
                                        ?>
                                            <span class="engineer-tag">
                                                <i class="fas fa-user"></i> <?php echo htmlspecialchars($engineer) ?>
                                            </span>
                                        <?php 
                                            endif;
                                        endforeach; ?>
                                    </div>
                                </div>
                                
                                <div class="ticket-dates">
                                    <div class="date-box">
                                        <div class="ticket-label">
                                            <i class="fas fa-play-circle"></i> Start Date
                                        </div>
                                        <div class="ticket-value"><?php echo !empty($ticket['tanggal_mulai']) ? date('M d, Y', strtotime($ticket['tanggal_mulai'])) : 'Not set' ?></div>
                                    </div>
                                    <div class="date-box">
                                        <div class="ticket-label">
                                            <i class="fas fa-flag-checkered"></i> End Date
                                        </div>
                                        <div class="ticket-value"><?php echo !empty($ticket['tanggal_berakhir']) ? date('M d, Y', strtotime($ticket['tanggal_berakhir'])) : 'Not set' ?></div>
                                    </div>
                                </div>
                                
                                <?php if (!empty($ticket['deskripsi'])): ?>
                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-file-alt"></i> Description
                                    </div>
                                    <div class="ticket-value"><?php echo htmlspecialchars($ticket['deskripsi']) ?></div>
                                </div>
                                <?php endif; ?>

                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-user-check"></i> Accepted By
                                    </div>
                                    <div class="ticket-value"><?php echo htmlspecialchars($ticket['accepted_by'] ?? 'Visit') ?></div>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-clock"></i> Accepted At
                                    </div>
                                    <div class="ticket-value"><?php echo !empty($ticket['accepted_at']) ? date('M d, Y H:i', strtotime($ticket['accepted_at'])) : date('M d, Y H:i') ?></div>
                                </div>

                                <?php if (!empty($ticket['completion_notes'])): ?>
                                <div class="completion-notes">
                                    <span class="completion-notes-label">
                                        <i class="fas fa-sticky-note"></i> Completion Notes:
                                    </span>
                                    <div class="completion-notes-content"><?php echo nl2br(htmlspecialchars($ticket['completion_notes'])) ?></div>
                                </div>
                                <?php endif; ?>

                                <?php if (!empty($ticket['completion_file'])): ?>
                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-paperclip"></i> Completion File
                                    </div>
                                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                                        <?php if ($ticket['completion_file_exists']): ?>
                                            <a href="<?php echo htmlspecialchars($ticket['completion_file_path']); ?>" class="file-download" download>
                                                <i class="fas fa-download"></i>
                                                Download File
                                            </a>
                                            <a href="<?php echo htmlspecialchars($ticket['completion_file_path']); ?>" class="file-preview" target="_blank">
                                                <i class="fas fa-external-link-alt"></i>
                                                Open File
                                            </a>
                                        <?php else: ?>
                                            <span class="file-download disabled">
                                                <i class="fas fa-download"></i>
                                                Download File (Not Found)
                                            </span>
                                            <span class="file-preview disabled">
                                                <i class="fas fa-external-link-alt"></i>
                                                Open File (Not Found)
                                            </span>
                                            <div class="file-error">
                                                <i class="fas fa-exclamation-triangle"></i>
                                                File not found on server: <?php echo htmlspecialchars($ticket['completion_file']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <div class="<?php echo $statusInfoClass ?>">
                                    <i class="fas <?php echo $statusIcon ?>"></i> 
                                    <?php echo $statusInfoText ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-check"></i>
                        <h3>No Done Tickets</h3>
                        <p><?php echo !empty($searchTerm) ? 'No done tickets found matching your search criteria.' : 'There are no tickets marked as Done yet. Engineers can mark tickets as done in their monitoring view.' ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="tab-content" id="trouble-tab">
                <h3 class="form-title">
                    <i class="fas fa-exclamation-triangle"></i>
                    Trouble Tickets (<?php echo count($troubleTickets); ?>)
                </h3>
                
                <?php if (count($troubleTickets) > 0): ?>
                    <div class="tickets-grid">
                        <?php foreach ($troubleTickets as $ticket): 
                            $displayStatus = ($ticket['status'] === 'completed') ? 'Completed' : 'Trouble';
                            $statusClass = ($ticket['status'] === 'completed') ? 'status-completed' : 'status-trouble';
                            $statusIcon = ($ticket['status'] === 'completed') ? 'fa-check-double' : 'fa-exclamation-triangle';
                            $statusInfoClass = ($ticket['status'] === 'completed') ? 'completed-info' : 'trouble-info';
                            $statusInfoText = ($ticket['status'] === 'completed') ? 
                                'Completed on ' . (!empty($ticket['updated_at']) ? date('M d, Y H:i', strtotime($ticket['updated_at'])) : date('M d, Y H:i')) :
                                'Marked as Trouble on ' . (!empty($ticket['updated_at']) ? date('M d, Y H:i', strtotime($ticket['updated_at'])) : date('M d, Y H:i'));
                        ?>
                            <div class="ticket-card <?php echo ($troubleTicket && $troubleTicket['id'] == $ticket['id']) ? 'highlight-ticket' : '' ?>">
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan'] ?? 'No Company') ?></div>
                                    <div class="ticket-status <?php echo $statusClass ?>">
                                        <i class="fas <?php echo $statusIcon ?>"></i> <?php echo $displayStatus ?>
                                    </div>
                                </div>
                                
                                <?php if (!empty($ticket['task_type'])): ?>
                                <div class="task-type-badge">
                                    <i class="fas fa-tag"></i> <?php echo htmlspecialchars($ticket['task_type']) ?>
                                </div>
                                <?php endif; ?>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-users"></i> Assigned Engineers
                                    </div>
                                    <div class="engineer-list">
                                        <?php 
                                        $engineers = $ticket['nama_engineer'];
                                        foreach ($engineers as $engineer): 
                                            if (!empty($engineer)):
                                        ?>
                                            <span class="engineer-tag">
                                                <i class="fas fa-user"></i> <?php echo htmlspecialchars($engineer) ?>
                                            </span>
                                        <?php 
                                            endif;
                                        endforeach; ?>
                                    </div>
                                </div>
                                
                                <div class="ticket-dates">
                                    <div class="date-box">
                                        <div class="ticket-label">
                                            <i class="fas fa-play-circle"></i> Start Date
                                        </div>
                                        <div class="ticket-value"><?php echo !empty($ticket['tanggal_mulai']) ? date('M d, Y', strtotime($ticket['tanggal_mulai'])) : 'Not set' ?></div>
                                    </div>
                                    <div class="date-box">
                                        <div class="ticket-label">
                                            <i class="fas fa-flag-checkered"></i> End Date
                                        </div>
                                        <div class="ticket-value"><?php echo !empty($ticket['tanggal_berakhir']) ? date('M d, Y', strtotime($ticket['tanggal_berakhir'])) : 'Not set' ?></div>
                                    </div>
                                </div>
                                
                                <?php if (!empty($ticket['deskripsi'])): ?>
                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-file-alt"></i> Description
                                    </div>
                                    <div class="ticket-value"><?php echo htmlspecialchars($ticket['deskripsi']) ?></div>
                                </div>
                                <?php endif; ?>

                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-user-check"></i> Accepted By
                                    </div>
                                    <div class="ticket-value"><?php echo htmlspecialchars($ticket['accepted_by'] ?? 'Visit') ?></div>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-clock"></i> Accepted At
                                    </div>
                                    <div class="ticket-value"><?php echo !empty($ticket['accepted_at']) ? date('M d, Y H:i', strtotime($ticket['accepted_at'])) : date('M d, Y H:i') ?></div>
                                </div>

                                <?php if (!empty($ticket['trouble_notes'])): ?>
                                <div class="trouble-notes">
                                    <span class="trouble-notes-label">
                                        <i class="fas fa-sticky-note"></i> Trouble Notes:
                                    </span>
                                    <div class="trouble-notes-content"><?php echo nl2br(htmlspecialchars($ticket['trouble_notes'])) ?></div>
                                </div>
                                <?php endif; ?>

                                <?php if (!empty($ticket['trouble_file'])): ?>
                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-paperclip"></i> Trouble File
                                    </div>
                                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                                        <?php if ($ticket['trouble_file_exists']): ?>
                                            <a href="<?php echo htmlspecialchars($ticket['trouble_file_path']); ?>" class="file-download" download>
                                                <i class="fas fa-download"></i>
                                                Download File
                                            </a>
                                            <a href="<?php echo htmlspecialchars($ticket['trouble_file_path']); ?>" class="file-preview" target="_blank">
                                                <i class="fas fa-external-link-alt"></i>
                                                Open File
                                            </a>
                                        <?php else: ?>
                                            <span class="file-download disabled">
                                                <i class="fas fa-download"></i>
                                                Download File (Not Found)
                                            </span>
                                            <span class="file-preview disabled">
                                                <i class="fas fa-external-link-alt"></i>
                                                Open File (Not Found)
                                            </span>
                                            <div class="file-error">
                                                <i class="fas fa-exclamation-triangle"></i>
                                                File not found on server: <?php echo htmlspecialchars($ticket['trouble_file']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <div class="<?php echo $statusInfoClass ?>">
                                    <i class="fas <?php echo $statusIcon ?>"></i> 
                                    <?php echo $statusInfoText ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-exclamation-triangle"></i>
                        <h3>No Trouble Tickets</h3>
                        <p><?php echo !empty($searchTerm) ? 'No trouble tickets found matching your search criteria.' : 'There are no trouble tickets at the moment.' ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);

        setTimeout(() => {
            const highlightedCards = document.querySelectorAll('.highlight-ticket');
            highlightedCards.forEach(card => {
                card.classList.remove('highlight-ticket');
            });
        }, 5000);

        document.addEventListener('DOMContentLoaded', function() {
            const tabs = document.querySelectorAll('.tab');
            const tabContents = document.querySelectorAll('.tab-content');
            
            const urlParams = new URLSearchParams(window.location.search);
            const troubleTicket = urlParams.get('trouble_ticket');
            const completedTicket = urlParams.get('completed_ticket');
            const tabParam = urlParams.get('tab');
            
            let targetTab = 'done';
            if (tabParam === 'trouble' || troubleTicket) {
                targetTab = 'trouble';
            }
            
            tabs.forEach(t => t.classList.remove('active'));
            tabContents.forEach(c => c.classList.remove('active'));
            
            const targetTabElement = document.querySelector(`.tab[data-tab="${targetTab}"]`);
            const targetContentElement = document.getElementById(`${targetTab}-tab`);
            
            if (targetTabElement && targetContentElement) {
                targetTabElement.classList.add('active');
                targetContentElement.classList.add('active');
            }
            
            tabs.forEach(tab => {
                tab.addEventListener('click', function() {
                    const tabId = this.getAttribute('data-tab');
                    
                    tabs.forEach(t => t.classList.remove('active'));
                    tabContents.forEach(c => c.classList.remove('active'));
                    
                    this.classList.add('active');
                    document.getElementById(`${tabId}-tab`).classList.add('active');
                    
                    // Update URL dengan parameter tab
                    const searchParams = new URLSearchParams(window.location.search);
                    searchParams.set('tab', tabId);
                    const newUrl = window.location.pathname + '?' + searchParams.toString();
                    window.history.pushState({}, '', newUrl);
                });
            });

            document.querySelectorAll('.file-download, .file-preview').forEach(link => {
                link.addEventListener('click', function(e) {
                    if (this.classList.contains('disabled')) {
                        e.preventDefault();
                        alert('File tidak ditemukan di server. Silakan hubungi administrator.');
                        return false;
                    }
                });
            });

            // Auto-submit search form when typing stops (debounce)
            let searchTimeout;
            const searchInput = document.querySelector('input[name="search"]');
            const searchForm = document.getElementById('searchForm');
            
            if (searchInput && searchForm) {
                searchInput.addEventListener('input', function() {
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(() => {
                        searchForm.submit();
                    }, 500);
                });
                
                // Also submit on Enter key
                searchInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        clearTimeout(searchTimeout);
                        searchForm.submit();
                    }
                });
            }
        });
    </script>
</body>
</html>