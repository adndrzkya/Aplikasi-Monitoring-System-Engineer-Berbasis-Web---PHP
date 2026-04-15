<?php
session_start();
require 'C:/xampp/htdocs/binarekaweb/koneksi.php';

// Get search parameter
$searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';
$activeTab = isset($_GET['tab']) ? $_GET['tab'] : 'inprogress';

// Initialize session data if not exists
if (!isset($_SESSION['tickets'])) {
    $_SESSION['tickets'] = [];
}

// Function to check if column exists in table
function columnExists($conn, $table, $column) {
    $result = $conn->query("SHOW COLUMNS FROM $table LIKE '$column'");
    return $result->num_rows > 0;
}

// Check and add completion_notes column if not exists
function checkAndAddCompletionNotesColumn($conn) {
    if (!columnExists($conn, 'mgresident', 'completion_notes')) {
        $alterQuery = "ALTER TABLE mgresident ADD COLUMN completion_notes TEXT AFTER status";
        if ($conn->query($alterQuery)) {
            error_log("completion_notes column added successfully");
        } else {
            error_log("Error adding completion_notes: " . $conn->error);
        }
    }
}

// Check and add trouble_notes column if not exists
function checkAndAddTroubleNotesColumn($conn) {
    if (!columnExists($conn, 'mgresident', 'trouble_notes')) {
        $alterQuery = "ALTER TABLE mgresident ADD COLUMN trouble_notes TEXT AFTER completion_notes";
        if ($conn->query($alterQuery)) {
            error_log("trouble_notes column added successfully");
        } else {
            error_log("Error adding trouble_notes: " . $conn->error);
        }
    }
}

// Check and add completion_file column if not exists
function checkAndAddCompletionFileColumn($conn) {
    if (!columnExists($conn, 'mgresident', 'completion_file')) {
        $alterQuery = "ALTER TABLE mgresident ADD COLUMN completion_file VARCHAR(255) AFTER completion_notes";
        if ($conn->query($alterQuery)) {
            error_log("completion_file column added successfully");
        } else {
            error_log("Error adding completion_file: " . $conn->error);
        }
    }
}

// Check and add trouble_file column if not exists
function checkAndAddTroubleFileColumn($conn) {
    if (!columnExists($conn, 'mgresident', 'trouble_file')) {
        $alterQuery = "ALTER TABLE mgresident ADD COLUMN trouble_file VARCHAR(255) AFTER trouble_notes";
        if ($conn->query($alterQuery)) {
            error_log("trouble_file column added successfully");
        } else {
            error_log("Error adding trouble_file: " . $conn->error);
        }
    }
}

// Check and add monitoring_status column if not exists - KOLOM BARU UNTUK STATUS DI MONITORING
function checkAndAddMonitoringStatusColumn($conn) {
    if (!columnExists($conn, 'mgresident', 'monitoring_status')) {
        $alterQuery = "ALTER TABLE mgresident ADD COLUMN monitoring_status VARCHAR(20) DEFAULT NULL AFTER status";
        if ($conn->query($alterQuery)) {
            error_log("monitoring_status column added successfully");
        } else {
            error_log("Error adding monitoring_status: " . $conn->error);
        }
    }
}

// Panggil fungsi ini setelah koneksi database
checkAndAddCompletionNotesColumn($conn);
checkAndAddTroubleNotesColumn($conn);
checkAndAddCompletionFileColumn($conn);
checkAndAddTroubleFileColumn($conn);
checkAndAddMonitoringStatusColumn($conn);

// Function untuk sinkronisasi DELETE - HAPUS ticket yang ada di mgresident tapi tidak ada di resident
function syncDeletedTickets($conn) {
    // Cari ticket yang ada di mgresident tapi tidak ada di resident
    $query = "SELECT mg.id FROM mgresident mg 
              LEFT JOIN resident r ON mg.id = r.id 
              WHERE r.id IS NULL";
    
    $result = $conn->query($query);
    
    if ($result && $result->num_rows > 0) {
        error_log("Found " . $result->num_rows . " orphaned tickets in mgresident to delete");
        
        $deletedCount = 0;
        while ($row = $result->fetch_assoc()) {
            $ticketId = $row['id'];
            
            // Delete dari mgresident
            $deleteQuery = "DELETE FROM mgresident WHERE id = ?";
            $deleteStmt = $conn->prepare($deleteQuery);
            $deleteStmt->bind_param("s", $ticketId);
            
            if ($deleteStmt->execute()) {
                $deletedCount++;
                error_log("Successfully deleted orphaned ticket {$ticketId} from mgresident");
            } else {
                error_log("Failed to delete orphaned ticket {$ticketId}: " . $deleteStmt->error);
            }
            
            $deleteStmt->close();
        }
        
        if ($deletedCount > 0) {
            error_log("Successfully deleted {$deletedCount} orphaned tickets from mgresident");
            return $deletedCount;
        }
    } else {
        error_log("No orphaned tickets found in mgresident");
    }
    
    return 0;
}

// Function untuk sinkronisasi STATUS - Update status di mgresident sesuai dengan resident TAPI jaga monitoring_status
function syncTicketStatus($conn) {
    // Ambil semua ticket dari resident
    $query = "SELECT id, status FROM resident WHERE status IN ('active', 'inprogress', 'completed', 'trouble')";
    $result = $conn->query($query);
    
    if ($result && $result->num_rows > 0) {
        $updatedCount = 0;
        
        while ($row = $result->fetch_assoc()) {
            $ticketId = $row['id'];
            $newStatus = $row['status'];
            
            // Check current status in mgresident
            $checkQuery = "SELECT status, monitoring_status FROM mgresident WHERE id = ?";
            $checkStmt = $conn->prepare($checkQuery);
            $checkStmt->bind_param("s", $ticketId);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            
            if ($checkResult->num_rows > 0) {
                $mgTicket = $checkResult->fetch_assoc();
                $currentStatus = $mgTicket['status'];
                $monitoringStatus = $mgTicket['monitoring_status'];
                
                // Jika ticket sudah memiliki monitoring_status (done/trouble), hanya update status utama
                // TAPI monitoring_status tetap dipertahankan
                if ($monitoringStatus !== null) {
                    // Update status utama tapi pertahankan monitoring_status
                    if ($currentStatus !== $newStatus) {
                        $updateQuery = "UPDATE mgresident SET status = ?, updated_at = NOW() WHERE id = ?";
                        $updateStmt = $conn->prepare($updateQuery);
                        $updateStmt->bind_param("ss", $newStatus, $ticketId);
                        
                        if ($updateStmt->execute()) {
                            $updatedCount++;
                            error_log("Updated ticket {$ticketId} main status from {$currentStatus} to {$newStatus} (monitoring_status: {$monitoringStatus})");
                        } else {
                            error_log("Failed to update ticket {$ticketId} main status: " . $updateStmt->error);
                        }
                        
                        $updateStmt->close();
                    }
                } else if ($currentStatus !== $newStatus) {
                    // Jika belum ada monitoring_status, update seperti biasa
                    $updateQuery = "UPDATE mgresident SET status = ?, updated_at = NOW() WHERE id = ?";
                    $updateStmt = $conn->prepare($updateQuery);
                    $updateStmt->bind_param("ss", $newStatus, $ticketId);
                    
                    if ($updateStmt->execute()) {
                        $updatedCount++;
                        error_log("Updated ticket {$ticketId} status from {$currentStatus} to {$newStatus}");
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

// Function to sync ALL tickets from resident to mgresident (HANYA yang belum ada)
function syncNewTicketsToMgResident($conn) {
    // Get tickets from resident table that don't exist in mgresident
    $query = "SELECT r.* FROM resident r 
              LEFT JOIN mgresident mg ON r.id = mg.id 
              WHERE mg.id IS NULL 
              AND r.status IN ('active', 'inprogress', 'completed', 'trouble')";
    
    $result = $conn->query($query);
    
    if ($result && $result->num_rows > 0) {
        error_log("Found " . $result->num_rows . " new tickets to sync from resident to mgresident");
        
        $syncedCount = 0;
        while ($row = $result->fetch_assoc()) {
            $ticketId = $row['id'];
            
            // Insert into mgresident
            $insertQuery = "INSERT INTO mgresident (
                id, nama_perusahaan, nama_engineer, tanggal_mulai, 
                tanggal_berakhir, deskripsi, status, monitoring_status, task_type, 
                accepted_at, accepted_by, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $insertStmt = $conn->prepare($insertQuery);
            
            // Set default values for missing fields
            $acceptedAt = $row['accepted_at'] ?? ($row['status'] == 'inprogress' ? date('Y-m-d H:i:s') : null);
            $acceptedBy = $row['accepted_by'] ?? ($row['status'] == 'inprogress' ? 'Resident' : null);
            $taskType = $row['task_type'] ?? 'General Task';
            $createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');
            $updatedAt = $row['updated_at'] ?? date('Y-m-d H:i:s');
            
            // Untuk ticket baru, monitoring_status null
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
                error_log("Successfully synced NEW ticket {$ticketId} to mgresident with status: {$row['status']}");
            } else {
                error_log("Error syncing NEW ticket {$ticketId}: " . $insertStmt->error);
            }
            
            $insertStmt->close();
        }
        
        error_log("Successfully synced {$syncedCount} NEW tickets to mgresident");
        return $syncedCount;
    } else {
        error_log("No NEW tickets found in resident table to sync");
        return 0;
    }
}

// Sync processes - urutan penting!
// 1. Hapus ticket yang sudah tidak ada di resident
$deletedCount = syncDeletedTickets($conn);

// 2. Sync status ticket yang sudah ada
$statusUpdatedCount = syncTicketStatus($conn);

// 3. Sync hanya ticket baru (yang belum ada di mgresident)
$syncedCount = syncNewTicketsToMgResident($conn);

// Show sync message if any sync happened
if ($deletedCount > 0 || $statusUpdatedCount > 0 || $syncedCount > 0) {
    error_log("Sync completed: {$syncedCount} new tickets synced, {$statusUpdatedCount} statuses updated, {$deletedCount} orphaned tickets deleted");
}

// Handle form submission for Done and Trouble
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ticketId = $_POST['ticket_id'] ?? '';
    $action = $_POST['action'] ?? '';
    $notes = $_POST['notes'] ?? '';
    
    error_log("Form submitted - Ticket ID: {$ticketId}, Action: {$action}");
    
    if ($ticketId && $action) {
        // Handle file upload
        $fileField = '';
        $uploadDir = 'uploads/';
        
        // Create uploads directory if it doesn't exist
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $uploadedFile = null;
        $maxSize = 0;
        
        if ($action === 'done') {
            $fileField = 'completion_file';
            $maxSize = 3 * 1024 * 1024 * 1024; // 3GB
        } elseif ($action === 'trouble') {
            $fileField = 'trouble_file';
            $maxSize = 1 * 1024 * 1024 * 1024; // 1GB
        }
        
        // Process file upload
        if (isset($_FILES[$fileField]) && $_FILES[$fileField]['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES[$fileField];
            
            // Check file size
            if ($file['size'] > $maxSize) {
                $_SESSION['message'] = [
                    'type' => 'danger',
                    'text' => "File size exceeds maximum limit of " . ($maxSize / (1024 * 1024 * 1024)) . "GB"
                ];
                header("Location: monitoring_resident.php?tab={$activeTab}" . (!empty($searchTerm) ? "&search=" . urlencode($searchTerm) : ""));
                exit();
            }
            
            // Generate unique filename
            $fileExtension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $fileName = uniqid() . '_' . time() . '.' . $fileExtension;
            $filePath = $uploadDir . $fileName;
            
            // Move uploaded file
            if (move_uploaded_file($file['tmp_name'], $filePath)) {
                $uploadedFile = $fileName;
                error_log("File uploaded successfully: {$fileName}");
            } else {
                $_SESSION['message'] = [
                    'type' => 'danger',
                    'text' => "Failed to upload file"
                ];
                header("Location: monitoring_resident.php?tab={$activeTab}" . (!empty($searchTerm) ? "&search=" . urlencode($searchTerm) : ""));
                exit();
            }
        }
        
        // Update database based on action
        if ($action === 'done') {
            // Set monitoring_status to 'done' dan status utama tetap sesuai dengan resident
            $monitoringStatus = 'done';
            
            if ($uploadedFile) {
                $query = "UPDATE mgresident SET monitoring_status = ?, completion_notes = ?, completion_file = ?, updated_at = NOW() WHERE id = ?";
                $stmt = $conn->prepare($query);
                if ($stmt) {
                    $stmt->bind_param("ssss", $monitoringStatus, $notes, $uploadedFile, $ticketId);
                } else {
                    $_SESSION['message'] = [
                        'type' => 'danger',
                        'text' => "Database error: " . $conn->error
                    ];
                    header("Location: monitoring_resident.php?tab={$activeTab}" . (!empty($searchTerm) ? "&search=" . urlencode($searchTerm) : ""));
                    exit();
                }
            } else {
                $query = "UPDATE mgresident SET monitoring_status = ?, completion_notes = ?, updated_at = NOW() WHERE id = ?";
                $stmt = $conn->prepare($query);
                if ($stmt) {
                    $stmt->bind_param("sss", $monitoringStatus, $notes, $ticketId);
                } else {
                    $_SESSION['message'] = [
                        'type' => 'danger',
                        'text' => "Database error: " . $conn->error
                    ];
                    header("Location: monitoring_resident.php?tab={$activeTab}" . (!empty($searchTerm) ? "&search=" . urlencode($searchTerm) : ""));
                    exit();
                }
            }
            
            if ($stmt->execute()) {
                // JANGAN update resident table - biarkan PM yang update di task_resident
                $_SESSION['message'] = [
                    'type' => 'success',
                    'text' => "Ticket successfully marked as Done! Waiting for PM confirmation."
                ];
                
                error_log("Ticket {$ticketId} marked as Done in monitoring with monitoring_status: {$monitoringStatus}");
                
                header("Location: monitoring_resident.php?done_ticket=" . $ticketId . "&tab=done" . (!empty($searchTerm) ? "&search=" . urlencode($searchTerm) : ""));
                exit();
            } else {
                $_SESSION['message'] = [
                    'type' => 'danger',
                    'text' => "Failed to update ticket: " . $conn->error
                ];
                error_log("Failed to mark ticket {$ticketId} as Done: " . $conn->error);
            }
            
        } elseif ($action === 'trouble') {
            // Set monitoring_status to 'trouble' dan status utama tetap sesuai dengan resident
            $monitoringStatus = 'trouble';
            
            if ($uploadedFile) {
                $query = "UPDATE mgresident SET monitoring_status = ?, trouble_notes = ?, trouble_file = ?, updated_at = NOW() WHERE id = ?";
                $stmt = $conn->prepare($query);
                if ($stmt) {
                    $stmt->bind_param("ssss", $monitoringStatus, $notes, $uploadedFile, $ticketId);
                } else {
                    $_SESSION['message'] = [
                        'type' => 'danger',
                        'text' => "Database error: " . $conn->error
                    ];
                    header("Location: monitoring_resident.php?tab={$activeTab}" . (!empty($searchTerm) ? "&search=" . urlencode($searchTerm) : ""));
                    exit();
                }
            } else {
                $query = "UPDATE mgresident SET monitoring_status = ?, trouble_notes = ?, updated_at = NOW() WHERE id = ?";
                $stmt = $conn->prepare($query);
                if ($stmt) {
                    $stmt->bind_param("sss", $monitoringStatus, $notes, $ticketId);
                } else {
                    $_SESSION['message'] = [
                        'type' => 'danger',
                        'text' => "Database error: " . $conn->error
                    ];
                    header("Location: monitoring_resident.php?tab={$activeTab}" . (!empty($searchTerm) ? "&search=" . urlencode($searchTerm) : ""));
                    exit();
                }
            }
            
            if ($stmt->execute()) {
                // JANGAN update resident table - biarkan PM yang update di task_resident
                $_SESSION['message'] = [
                    'type' => 'warning',
                    'text' => "Ticket marked as Trouble! Waiting for PM review."
                ];
                
                error_log("Ticket {$ticketId} marked as Trouble in monitoring with monitoring_status: {$monitoringStatus}");
                
                header("Location: monitoring_resident.php?trouble_ticket=" . $ticketId . "&tab=trouble" . (!empty($searchTerm) ? "&search=" . urlencode($searchTerm) : ""));
                exit();
            } else {
                $_SESSION['message'] = [
                    'type' => 'danger',
                    'text' => "Failed to update ticket: " . $conn->error
                ];
                error_log("Failed to mark ticket {$ticketId} as Trouble: " . $conn->error);
            }
        }
        
        header("Location: monitoring_resident.php?tab={$activeTab}" . (!empty($searchTerm) ? "&search=" . urlencode($searchTerm) : ""));
        exit();
    }
}

// Function to get in-progress tickets from database - HANYA yang belum ada monitoring_status
function getInProgressTickets($conn, $searchTerm = '') {
    $query = "SELECT mg.* FROM mgresident mg 
              INNER JOIN resident r ON mg.id = r.id 
              WHERE mg.status = 'inprogress' AND r.status = 'inprogress' AND mg.monitoring_status IS NULL";
    
    if (!empty($searchTerm)) {
        $searchTerm = "%" . $conn->real_escape_string($searchTerm) . "%";
        $query .= " AND (mg.nama_perusahaan LIKE ? OR mg.deskripsi LIKE ? OR mg.task_type LIKE ? OR mg.nama_engineer LIKE ?)";
    }
    
    $query .= " ORDER BY mg.accepted_at DESC, mg.updated_at DESC";
    
    $stmt = null;
    $result = null;
    
    if (!empty($searchTerm)) {
        $stmt = $conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("ssss", $searchTerm, $searchTerm, $searchTerm, $searchTerm);
            $stmt->execute();
            $result = $stmt->get_result();
        } else {
            error_log("Error preparing query: " . $conn->error);
            $result = $conn->query(str_replace("?", "'$searchTerm'", $query));
        }
    } else {
        $result = $conn->query($query);
    }
    
    $tickets = [];
    
    if ($result) {
        if ($result->num_rows > 0) {
            error_log("Found " . $result->num_rows . " inprogress tickets in mgresident (no monitoring_status)");
            while ($row = $result->fetch_assoc()) {
                // Decode JSON engineers array
                $engineers = json_decode($row['nama_engineer'], true);
                $row['nama_engineer'] = is_array($engineers) ? $engineers : [$engineers];
                
                // Set default values for missing columns
                if (!isset($row['accepted_at']) || empty($row['accepted_at'])) {
                    $row['accepted_at'] = $row['updated_at'] ?? date('Y-m-d H:i:s');
                }
                if (!isset($row['accepted_by']) || empty($row['accepted_by'])) {
                    $row['accepted_by'] = 'Resident';
                }
                if (!isset($row['task_type']) || empty($row['task_type'])) {
                    $row['task_type'] = 'General Task';
                }
                
                $tickets[] = $row;
            }
        } else {
            error_log("No inprogress tickets found in mgresident (no monitoring_status)");
        }
    } else {
        error_log("Query error in getInProgressTickets: " . $conn->error);
    }
    
    if ($stmt) {
        $stmt->close();
    }
    
    return $tickets;
}

// Function to get done tickets from database - HANYA yang monitoring_status = 'done'
function getDoneTickets($conn, $searchTerm = '') {
    $query = "SELECT mg.*, mg.completion_notes, mg.completion_file FROM mgresident mg 
              INNER JOIN resident r ON mg.id = r.id 
              WHERE mg.monitoring_status = 'done'";
    
    if (!empty($searchTerm)) {
        $searchTerm = "%" . $conn->real_escape_string($searchTerm) . "%";
        $query .= " AND (mg.nama_perusahaan LIKE ? OR mg.deskripsi LIKE ? OR mg.task_type LIKE ? OR mg.nama_engineer LIKE ? OR mg.completion_notes LIKE ?)";
    }
    
    $query .= " ORDER BY mg.updated_at DESC";
    
    $stmt = null;
    $result = null;
    
    if (!empty($searchTerm)) {
        $stmt = $conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("sssss", $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm);
            $stmt->execute();
            $result = $stmt->get_result();
        } else {
            error_log("Error preparing query: " . $conn->error);
            $result = $conn->query(str_replace("?", "'$searchTerm'", $query));
        }
    } else {
        $result = $conn->query($query);
    }
    
    $tickets = [];
    
    if ($result) {
        if ($result->num_rows > 0) {
            error_log("Found " . $result->num_rows . " done tickets in mgresident (monitoring_status = done)");
            while ($row = $result->fetch_assoc()) {
                // Decode JSON engineers array
                $engineers = json_decode($row['nama_engineer'], true);
                $row['nama_engineer'] = is_array($engineers) ? $engineers : [$engineers];
                
                // Set default values for missing columns
                if (!isset($row['task_type']) || empty($row['task_type'])) {
                    $row['task_type'] = 'General Task';
                }
                
                $tickets[] = $row;
            }
        } else {
            error_log("No done tickets found in mgresident (monitoring_status = done)");
        }
    } else {
        error_log("Query error in getDoneTickets: " . $conn->error);
    }
    
    if ($stmt) {
        $stmt->close();
    }
    
    return $tickets;
}

// Function to get trouble tickets from database - HANYA yang monitoring_status = 'trouble'
function getTroubleTickets($conn, $searchTerm = '') {
    $query = "SELECT mg.*, mg.trouble_notes, mg.trouble_file FROM mgresident mg 
              INNER JOIN resident r ON mg.id = r.id 
              WHERE mg.monitoring_status = 'trouble'";
    
    if (!empty($searchTerm)) {
        $searchTerm = "%" . $conn->real_escape_string($searchTerm) . "%";
        $query .= " AND (mg.nama_perusahaan LIKE ? OR mg.deskripsi LIKE ? OR mg.task_type LIKE ? OR mg.nama_engineer LIKE ? OR mg.trouble_notes LIKE ?)";
    }
    
    $query .= " ORDER BY mg.updated_at DESC";
    
    $stmt = null;
    $result = null;
    
    if (!empty($searchTerm)) {
        $stmt = $conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("sssss", $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm);
            $stmt->execute();
            $result = $stmt->get_result();
        } else {
            error_log("Error preparing query: " . $conn->error);
            $result = $conn->query(str_replace("?", "'$searchTerm'", $query));
        }
    } else {
        $result = $conn->query($query);
    }
    
    $tickets = [];
    
    if ($result) {
        if ($result->num_rows > 0) {
            error_log("Found " . $result->num_rows . " trouble tickets in mgresident (monitoring_status = trouble)");
            while ($row = $result->fetch_assoc()) {
                // Decode JSON engineers array
                $engineers = json_decode($row['nama_engineer'], true);
                $row['nama_engineer'] = is_array($engineers) ? $engineers : [$engineers];
                
                // Set default values for missing columns
                if (!isset($row['task_type']) || empty($row['task_type'])) {
                    $row['task_type'] = 'General Task';
                }
                
                $tickets[] = $row;
            }
        } else {
            error_log("No trouble tickets found in mgresident (monitoring_status = trouble)");
        }
    } else {
        error_log("Query error in getTroubleTickets: " . $conn->error);
    }
    
    if ($stmt) {
        $stmt->close();
    }
    
    return $tickets;
}

// Get tickets from database with search
$inProgressTickets = getInProgressTickets($conn, $searchTerm);
$doneTickets = getDoneTickets($conn, $searchTerm);
$troubleTickets = getTroubleTickets($conn, $searchTerm);

// Get all tickets for counting
$allTicketsCount = [
    'inprogress' => count(getInProgressTickets($conn, '')),
    'done' => count(getDoneTickets($conn, '')),
    'trouble' => count(getTroubleTickets($conn, ''))
];

// Debug information
error_log("Search Term: " . $searchTerm);
error_log("Active Tab: " . $activeTab);
error_log("In Progress Tickets Count: " . count($inProgressTickets));
error_log("Done Tickets Count: " . count($doneTickets));
error_log("Trouble Tickets Count: " . count($troubleTickets));

// Handle ticket acceptance from task_resident.php redirect
$acceptedTicket = null;
if (isset($_GET['accepted_ticket'])) {
    $ticketId = $_GET['accepted_ticket'];
    
    // Get the ticket from mgresident for display
    $query = "SELECT * FROM mgresident WHERE id = ?";
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("s", $ticketId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $result->num_rows > 0) {
            $acceptedTicket = $result->fetch_assoc();
            // Decode JSON engineers array
            $engineers = json_decode($acceptedTicket['nama_engineer'], true);
            $acceptedTicket['nama_engineer'] = is_array($engineers) ? $engineers : [$engineers];
        }
    }
}

// Handle trouble ticket redirect
$troubleTicket = null;
if (isset($_GET['trouble_ticket'])) {
    $ticketId = $_GET['trouble_ticket'];
    $query = "SELECT * FROM mgresident WHERE id = ?";
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("s", $ticketId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $result->num_rows > 0) {
            $troubleTicket = $result->fetch_assoc();
            // Decode JSON engineers array
            $engineers = json_decode($troubleTicket['nama_engineer'], true);
            $troubleTicket['nama_engineer'] = is_array($engineers) ? $engineers : [$engineers];
        }
    }
}

// Handle done ticket redirect
$doneTicket = null;
if (isset($_GET['done_ticket'])) {
    $ticketId = $_GET['done_ticket'];
    $query = "SELECT * FROM mgresident WHERE id = ?";
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("s", $ticketId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $result->num_rows > 0) {
            $doneTicket = $result->fetch_assoc();
            // Decode JSON engineers array
            $engineers = json_decode($doneTicket['nama_engineer'], true);
            $doneTicket['nama_engineer'] = is_array($engineers) ? $engineers : [$engineers];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring Resident</title>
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
            --inprogress-bg: #EDE9FE;
            --inprogress-text: #6D28D9;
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
            background: var(--primary);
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
        
        /* Search Container Styles */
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

        /* Search Results Info */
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
        
        .content {
            background: white;
            padding: 2rem;
            border-radius: 0 0 12px 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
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
        
        .alert-info {
            background-color: var(--info-bg);
            color: var(--info-text);
            border-left-color: var(--info-text);
        }
        
        .alert-warning {
            background-color: var(--warning-bg);
            color: var(--warning-text);
            border-left-color: var(--warning-text);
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
        
        .status-inprogress {
            background-color: var(--inprogress-bg);
            color: var(--inprogress-text);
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
        
        .inprogress-info {
            background-color: var(--inprogress-bg);
            color: var(--inprogress-text);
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

        .accepted-highlight {
            border: 2px solid var(--secondary);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
            animation: pulse 2s infinite;
        }

        .trouble-highlight {
            border: 2px solid var(--warning);
            box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.2);
            animation: pulseTrouble 2s infinite;
        }

        .done-highlight {
            border: 2px solid var(--secondary);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        @keyframes pulseTrouble {
            0% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(245, 158, 11, 0); }
            100% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); }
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

        /* Completion Notes Styles */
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

        /* Trouble Notes Styles */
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

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 0.75rem;
            margin-top: 1rem;
        }

        .btn {
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            border: none;
            font-size: 0.875rem;
            text-decoration: none;
            flex: 1;
            justify-content: center;
        }

        .btn-success {
            background-color: var(--secondary);
            color: white;
        }

        .btn-success:hover {
            background-color: #059669;
        }

        .btn-warning {
            background-color: var(--warning);
            color: white;
        }

        .btn-warning:hover {
            background-color: #D97706;
        }

        /* Modal Styles */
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
            border-radius: 12px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
            animation: modalFadeIn 0.3s ease;
            max-height: 90vh;
            overflow-y: auto;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .modal-header {
            padding: 1.5rem;
            border-bottom: 1px solid var(--gray-light);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            background: white;
            border-radius: 12px 12px 0 0;
            z-index: 1;
        }

        .modal-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--gray);
            transition: color 0.3s ease;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-close:hover {
            color: var(--dark);
        }

        .modal-body {
            padding: 1.5rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: var(--dark);
        }

        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid var(--gray-light);
            border-radius: 6px;
            font-family: inherit;
            font-size: 0.875rem;
            transition: border-color 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(30, 60, 114, 0.1);
        }

        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }

        .file-info {
            font-size: 0.75rem;
            color: var(--gray);
            margin-top: 0.25rem;
        }

        .modal-footer {
            padding: 1rem 1.5rem;
            border-top: 1px solid var(--gray-light);
            display: flex;
            justify-content: flex-end;
            gap: 0.75rem;
            position: sticky;
            bottom: 0;
            background: white;
            border-radius: 0 0 12px 12px;
        }

        .btn-secondary {
            background-color: var(--gray);
            color: white;
        }

        .btn-secondary:hover {
            background-color: #4B5563;
        }

        /* File Download Styles */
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

        /* File Preview Styles */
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

        /* Responsive Design */
        @media (max-width: 768px) {
            .container {
                padding: 1rem;
            }
            
            .header {
                padding: 1rem;
            }
            
            .header-content {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }
            
            .search-container {
                flex-direction: column;
                width: 100%;
            }
            
            .search-box {
                min-width: 100%;
            }
            
            .tickets-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            
            .ticket-dates {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .nav-buttons {
                flex-direction: column;
            }
            
            .tabs {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .tab {
                min-width: auto;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .modal-content {
                width: 95%;
                margin: 1rem;
            }
        }

        @media (max-width: 480px) {
            .container {
                padding: 0.5rem;
            }
            
            .content {
                padding: 0.75rem;
            }
            
            .ticket-card {
                padding: 1rem;
            }
            
            .modal-body {
                padding: 1rem;
            }
            
            .modal-footer {
                padding: 0.75rem 1rem;
            }
        }

        /* Loading State */
        .loading {
            opacity: 0.7;
            pointer-events: none;
        }

        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        /* Print Styles */
        @media print {
            .nav-buttons,
            .action-buttons,
            .modal {
                display: none !important;
            }
            
            .ticket-card {
                break-inside: avoid;
                box-shadow: none;
                border: 1px solid #ccc;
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
                    Monitoring Resident - Engineer View
                </h1>
                <div class="search-container">
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <form method="GET" id="searchForm" style="display: contents;">
                            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab); ?>">
                            <input type="text" name="search" 
                                   placeholder="Search tickets by company name, description, task type, or notes..." 
                                   value="<?php echo htmlspecialchars($searchTerm); ?>">
                        </form>
                    </div>
                    <?php if (!empty($searchTerm)): ?>
                        <a href="?tab=<?php echo htmlspecialchars($activeTab); ?>" class="clear-search">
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

            <!-- Search Results Info -->
            <?php if (!empty($searchTerm)): ?>
                <div class="search-results-info">
                    <i class="fas fa-search"></i>
                    <div>
                        <strong>Search Results for:</strong> "<?php echo htmlspecialchars($searchTerm); ?>"
                        <br>
                        <small>
                            Found <?php echo count($inProgressTickets) + count($doneTickets) + count($troubleTickets); ?> ticket(s) 
                            (<?php echo count($inProgressTickets); ?> in progress, <?php echo count($doneTickets); ?> done, <?php echo count($troubleTickets); ?> trouble)
                        </small>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($acceptedTicket): ?>
                <div class="alert alert-info">
                    <i class="fas fa-check-circle"></i>
                    <div>You have successfully accepted a new ticket! It's now shown below in the In Progress section.</div>
                </div>
            <?php endif; ?>

            <?php if ($troubleTicket): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    <div>You have marked a ticket as Trouble! It's now shown in the Trouble section below.</div>
                </div>
            <?php endif; ?>

            <?php if ($doneTicket): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <div>You have successfully marked a ticket as Done! It's now shown in the Done section below.</div>
                </div>
            <?php endif; ?>

            <!-- Tabs -->
            <div class="tabs">
                <div class="tab <?php echo $activeTab === 'inprogress' ? 'active' : '' ?>" data-tab="inprogress">
                    <i class="fas fa-spinner"></i> In Progress 
                    <span class="tabs-count"><?php echo !empty($searchTerm) ? count($inProgressTickets) : $allTicketsCount['inprogress']; ?></span>
                </div>
                <div class="tab <?php echo $activeTab === 'done' ? 'active' : '' ?>" data-tab="done">
                    <i class="fas fa-clipboard-check"></i> Done 
                    <span class="tabs-count"><?php echo !empty($searchTerm) ? count($doneTickets) : $allTicketsCount['done']; ?></span>
                </div>
                <div class="tab <?php echo $activeTab === 'trouble' ? 'active' : '' ?>" data-tab="trouble">
                    <i class="fas fa-exclamation-triangle"></i> Trouble 
                    <span class="tabs-count"><?php echo !empty($searchTerm) ? count($troubleTickets) : $allTicketsCount['trouble']; ?></span>
                </div>
            </div>

            <!-- In Progress Tickets Tab -->
            <div class="tab-content <?php echo $activeTab === 'inprogress' ? 'active' : '' ?>" id="inprogress-tab">
                <h3 class="form-title">
                    <i class="fas fa-spinner"></i>
                    In Progress Tickets (<?php echo count($inProgressTickets); ?>)
                </h3>
                
                <?php if (count($inProgressTickets) > 0): ?>
                    <div class="tickets-grid">
                        <?php foreach ($inProgressTickets as $ticket): ?>
                            <div class="ticket-card <?php echo ($acceptedTicket && $acceptedTicket['id'] == $ticket['id']) ? 'accepted-highlight' : '' ?>">
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan']) ?></div>
                                    <div class="ticket-status status-inprogress">
                                        <i class="fas fa-spinner"></i> In Progress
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
                                        // Ensure nama_engineer is an array
                                        $engineers = is_array($ticket['nama_engineer'] ?? []) ? $ticket['nama_engineer'] : [$ticket['nama_engineer'] ?? 'Unknown Engineer'];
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
                                    <div class="ticket-value"><?php echo htmlspecialchars($ticket['accepted_by'] ?? 'Resident') ?></div>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-clock"></i> Accepted At
                                    </div>
                                    <div class="ticket-value"><?php echo !empty($ticket['accepted_at']) ? date('M d, Y H:i', strtotime($ticket['accepted_at'])) : date('M d, Y H:i') ?></div>
                                </div>
                                
                                <div class="inprogress-info">
                                    <i class="fas fa-clock"></i> 
                                    Working on this since <?php echo !empty($ticket['accepted_at']) ? date('M d, Y H:i', strtotime($ticket['accepted_at'])) : date('M d, Y H:i') ?>
                                </div>

                                <!-- Action Buttons -->
                                <div class="action-buttons">
                                    <button class="btn btn-success" onclick="openDoneModal('<?php echo $ticket['id']; ?>', '<?php echo htmlspecialchars($ticket['nama_perusahaan']); ?>')">
                                        <i class="fas fa-check"></i> Mark as Done
                                    </button>
                                    <button class="btn btn-warning" onclick="openTroubleModal('<?php echo $ticket['id']; ?>', '<?php echo htmlspecialchars($ticket['nama_perusahaan']); ?>')">
                                        <i class="fas fa-exclamation-triangle"></i> Report Trouble
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-spinner"></i>
                        <h3>No In Progress Tickets</h3>
                        <p><?php echo !empty($searchTerm) ? 'No in progress tickets found matching your search criteria.' : 'There are no tickets currently in progress. Accept tickets from Task Resident page to see them here.' ?></p>
                        <?php if (!empty($searchTerm)): ?>
                            <a href="?tab=inprogress" class="nav-btn btn-primary-nav" style="margin-top: 1rem;">
                                <i class="fas fa-times"></i> Clear Search
                            </a>
                        <?php else: ?>
                            <a href="task_resident.php" class="nav-btn btn-primary-nav" style="margin-top: 1rem;">
                                <i class="fas fa-tasks"></i> Go to Task Resident
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Done Tickets Tab -->
            <div class="tab-content <?php echo $activeTab === 'done' ? 'active' : '' ?>" id="done-tab">
                <h3 class="form-title">
                    <i class="fas fa-clipboard-check"></i>
                    Done Tickets (<?php echo count($doneTickets); ?>)
                </h3>
                
                <?php if (count($doneTickets) > 0): ?>
                    <div class="tickets-grid">
                        <?php foreach ($doneTickets as $ticket): 
                            // Tentukan status yang ditampilkan berdasarkan status di resident
                            $displayStatus = ($ticket['status'] === 'completed') ? 'Completed' : 'Done';
                            $statusClass = ($ticket['status'] === 'completed') ? 'status-completed' : 'status-done';
                            $statusIcon = ($ticket['status'] === 'completed') ? 'fa-check-double' : 'fa-check-circle';
                            $statusInfoClass = ($ticket['status'] === 'completed') ? 'completed-info' : 'done-info';
                            $statusInfoText = ($ticket['status'] === 'completed') ? 
                                'Completed by PM on ' . (!empty($ticket['updated_at']) ? date('M d, Y H:i', strtotime($ticket['updated_at'])) : date('M d, Y H:i')) :
                                'Marked as Done on ' . (!empty($ticket['updated_at']) ? date('M d, Y H:i', strtotime($ticket['updated_at'])) : date('M d, Y H:i'));
                        ?>
                            <div class="ticket-card <?php echo ($doneTicket && $doneTicket['id'] == $ticket['id']) ? 'done-highlight' : '' ?>">
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan']) ?></div>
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
                                        // Ensure nama_engineer is an array
                                        $engineers = is_array($ticket['nama_engineer'] ?? []) ? $ticket['nama_engineer'] : [$ticket['nama_engineer'] ?? 'Unknown Engineer'];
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

                                <!-- Completion Notes Section -->
                                <?php if (!empty($ticket['completion_notes'])): ?>
                                <div class="completion-notes">
                                    <span class="completion-notes-label">
                                        <i class="fas fa-sticky-note"></i> Completion Notes:
                                    </span>
                                    <div class="completion-notes-content"><?php echo nl2br(htmlspecialchars($ticket['completion_notes'])) ?></div>
                                </div>
                                <?php endif; ?>

                                <!-- Completion File Section -->
                                <?php if (!empty($ticket['completion_file'])): ?>
                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-paperclip"></i> Completion File
                                    </div>
                                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                                        <a href="uploads/<?php echo htmlspecialchars($ticket['completion_file']); ?>" class="file-download" download>
                                            <i class="fas fa-download"></i>
                                            Download File
                                        </a>
                                        <a href="uploads/<?php echo htmlspecialchars($ticket['completion_file']); ?>" class="file-preview" target="_blank">
                                            <i class="fas fa-external-link-alt"></i>
                                            Open File
                                        </a>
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
                        <p><?php echo !empty($searchTerm) ? 'No done tickets found matching your search criteria.' : 'There are no tickets marked as Done yet. Mark tickets as done to see them here.' ?></p>
                        <?php if (!empty($searchTerm)): ?>
                            <a href="?tab=done" class="nav-btn btn-primary-nav" style="margin-top: 1rem;">
                                <i class="fas fa-times"></i> Clear Search
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Trouble Tickets Tab -->
            <div class="tab-content <?php echo $activeTab === 'trouble' ? 'active' : '' ?>" id="trouble-tab">
                <h3 class="form-title">
                    <i class="fas fa-exclamation-triangle"></i>
                    Trouble Tickets (<?php echo count($troubleTickets); ?>)
                </h3>
                
                <?php if (count($troubleTickets) > 0): ?>
                    <div class="tickets-grid">
                        <?php foreach ($troubleTickets as $ticket): 
                            // Tentukan status yang ditampilkan berdasarkan status di resident
                            $displayStatus = ($ticket['status'] === 'completed') ? 'Completed' : 'Trouble';
                            $statusClass = ($ticket['status'] === 'completed') ? 'status-completed' : 'status-trouble';
                            $statusIcon = ($ticket['status'] === 'completed') ? 'fa-check-double' : 'fa-exclamation-triangle';
                            $statusInfoClass = ($ticket['status'] === 'completed') ? 'completed-info' : 'trouble-info';
                            $statusInfoText = ($ticket['status'] === 'completed') ? 
                                'Completed by PM on ' . (!empty($ticket['updated_at']) ? date('M d, Y H:i', strtotime($ticket['updated_at'])) : date('M d, Y H:i')) :
                                'Marked as Trouble on ' . (!empty($ticket['updated_at']) ? date('M d, Y H:i', strtotime($ticket['updated_at'])) : date('M d, Y H:i'));
                        ?>
                            <div class="ticket-card <?php echo ($troubleTicket && $troubleTicket['id'] == $ticket['id']) ? 'trouble-highlight' : '' ?>">
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan']) ?></div>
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
                                        // Ensure nama_engineer is an array
                                        $engineers = is_array($ticket['nama_engineer'] ?? []) ? $ticket['nama_engineer'] : [$ticket['nama_engineer'] ?? 'Unknown Engineer'];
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

                                <!-- Trouble Notes Section -->
                                <?php if (!empty($ticket['trouble_notes'])): ?>
                                <div class="trouble-notes">
                                    <span class="trouble-notes-label">
                                        <i class="fas fa-sticky-note"></i> Trouble Notes:
                                    </span>
                                    <div class="trouble-notes-content"><?php echo nl2br(htmlspecialchars($ticket['trouble_notes'])) ?></div>
                                </div>
                                <?php endif; ?>

                                <!-- Trouble File Section -->
                                <?php if (!empty($ticket['trouble_file'])): ?>
                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-paperclip"></i> Trouble File
                                    </div>
                                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                                        <a href="uploads/<?php echo htmlspecialchars($ticket['trouble_file']); ?>" class="file-download" download>
                                            <i class="fas fa-download"></i>
                                            Download File
                                        </a>
                                        <a href="uploads/<?php echo htmlspecialchars($ticket['trouble_file']); ?>" class="file-preview" target="_blank">
                                            <i class="fas fa-external-link-alt"></i>
                                            Open File
                                        </a>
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
                        <p><?php echo !empty($searchTerm) ? 'No trouble tickets found matching your search criteria.' : 'There are no trouble tickets yet.' ?></p>
                        <?php if (!empty($searchTerm)): ?>
                            <a href="?tab=trouble" class="nav-btn btn-primary-nav" style="margin-top: 1rem;">
                                <i class="fas fa-times"></i> Clear Search
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Done Modal -->
    <div class="modal" id="doneModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-check-circle"></i>
                    Mark as Done
                </h3>
                <button class="modal-close" onclick="closeDoneModal()">&times;</button>
            </div>
            <form id="doneForm" method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="ticket_id" id="doneTicketId">
                    <input type="hidden" name="action" value="done">
                    <?php if (!empty($searchTerm)): ?>
                        <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm) ?>">
                    <?php endif; ?>
                    <?php if (!empty($activeTab)): ?>
                        <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab) ?>">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label class="form-label" for="doneNotes">
                            <i class="fas fa-sticky-note"></i> Completion Notes <span style="color: var(--danger);">*</span>
                        </label>
                        <textarea class="form-control" id="doneNotes" name="notes" placeholder="Enter completion notes describing the work done, results achieved, and any important information..." required></textarea>
                        <div class="file-info">Please provide detailed completion notes. This information will be visible to project managers.</div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="doneFile">
                            <i class="fas fa-paperclip"></i> Completion File (Optional)
                        </label>
                        <input type="file" class="form-control" id="doneFile" name="completion_file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.txt,.zip,.rar">
                        <div class="file-info">Maximum file size: 3GB | Supported formats: PDF, DOC, DOCX, JPG, JPEG, PNG, TXT, ZIP, RAR</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeDoneModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-success" id="doneSubmitBtn">
                        <i class="fas fa-check"></i> Mark as Done
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Trouble Modal -->
    <div class="modal" id="troubleModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-exclamation-triangle"></i>
                    Report Trouble
                </h3>
                <button class="modal-close" onclick="closeTroubleModal()">&times;</button>
            </div>
            <form id="troubleForm" method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="ticket_id" id="troubleTicketId">
                    <input type="hidden" name="action" value="trouble">
                    <?php if (!empty($searchTerm)): ?>
                        <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm) ?>">
                    <?php endif; ?>
                    <?php if (!empty($activeTab)): ?>
                        <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab) ?>">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label class="form-label" for="troubleNotes">
                            <i class="fas fa-sticky-note"></i> Trouble Notes <span style="color: var(--danger);">*</span>
                        </label>
                        <textarea class="form-control" id="troubleNotes" name="notes" placeholder="Describe the issue or problem encountered, steps taken to resolve, and any error messages..." required></textarea>
                        <div class="file-info">Please provide detailed information about the trouble encountered. This will help in resolving the issue.</div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="troubleFile">
                            <i class="fas fa-paperclip"></i> Trouble File (Optional)
                        </label>
                        <input type="file" class="form-control" id="troubleFile" name="trouble_file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.txt,.zip,.rar">
                        <div class="file-info">Maximum file size: 1GB | Supported formats: PDF, DOC, DOCX, JPG, JPEG, PNG, TXT, ZIP, RAR</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeTroubleModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-warning" id="troubleSubmitBtn">
                        <i class="fas fa-exclamation-triangle"></i> Report Trouble
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Auto-dismiss alerts after 5 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);

        // Tab functionality dengan auto-switch ke tab yang sesuai
        document.addEventListener('DOMContentLoaded', function() {
            const tabs = document.querySelectorAll('.tab');
            const tabContents = document.querySelectorAll('.tab-content');
            
            // Check URL parameters untuk menentukan tab mana yang harus dibuka
            const urlParams = new URLSearchParams(window.location.search);
            const troubleTicket = urlParams.get('trouble_ticket');
            const doneTicket = urlParams.get('done_ticket');
            const tabParam = urlParams.get('tab');
            
            // Tentukan tab target
            let targetTab = 'inprogress';
            if (tabParam === 'trouble' || troubleTicket) {
                targetTab = 'trouble';
            } else if (tabParam === 'done' || doneTicket) {
                targetTab = 'done';
            }
            
            // Event listener untuk klik tab
            tabs.forEach(tab => {
                tab.addEventListener('click', function() {
                    const tabId = this.getAttribute('data-tab');
                    const searchTerm = '<?php echo addslashes($searchTerm); ?>';
                    
                    // Build URL dengan parameter tab dan search
                    let url = `?tab=${tabId}`;
                    if (searchTerm) {
                        url += `&search=${encodeURIComponent(searchTerm)}`;
                    }
                    
                    window.location.href = url;
                });
            });
        });

        // Hapus highlight animation setelah 5 detik
        setTimeout(() => {
            const highlightedCards = document.querySelectorAll('.accepted-highlight, .trouble-highlight, .done-highlight');
            highlightedCards.forEach(card => {
                card.classList.remove('accepted-highlight');
                card.classList.remove('trouble-highlight');
                card.classList.remove('done-highlight');
            });
        }, 5000);

        // Modal functions
        function openDoneModal(ticketId, companyName) {
            document.getElementById('doneTicketId').value = ticketId;
            document.getElementById('doneModal').style.display = 'flex';
            document.querySelector('#doneModal .modal-title').innerHTML = 
                '<i class="fas fa-check-circle"></i> Mark as Done - ' + companyName;
            
            // Reset form
            document.getElementById('doneNotes').value = '';
            document.getElementById('doneFile').value = '';
            
            // Enable submit button
            document.getElementById('doneSubmitBtn').disabled = false;
        }

        function closeDoneModal() {
            document.getElementById('doneModal').style.display = 'none';
            document.getElementById('doneForm').reset();
        }

        function openTroubleModal(ticketId, companyName) {
            document.getElementById('troubleTicketId').value = ticketId;
            document.getElementById('troubleModal').style.display = 'flex';
            document.querySelector('#troubleModal .modal-title').innerHTML = 
                '<i class="fas fa-exclamation-triangle"></i> Report Trouble - ' + companyName;
            
            // Reset form
            document.getElementById('troubleNotes').value = '';
            document.getElementById('troubleFile').value = '';
            
            // Enable submit button
            document.getElementById('troubleSubmitBtn').disabled = false;
        }

        function closeTroubleModal() {
            document.getElementById('troubleModal').style.display = 'none';
            document.getElementById('troubleForm').reset();
        }

        // File size validation
        document.getElementById('doneFile').addEventListener('change', function(e) {
            validateFileSize(this, 3 * 1024 * 1024 * 1024); // 3GB
        });

        document.getElementById('troubleFile').addEventListener('change', function(e) {
            validateFileSize(this, 1 * 1024 * 1024 * 1024); // 1GB
        });

        function validateFileSize(fileInput, maxSize) {
            if (fileInput.files.length > 0) {
                const fileSize = fileInput.files[0].size;
                if (fileSize > maxSize) {
                    const maxSizeGB = maxSize / (1024 * 1024 * 1024);
                    alert(`File size exceeds maximum limit of ${maxSizeGB}GB`);
                    fileInput.value = '';
                }
            }
        }

        // Tutup modal ketika klik di luar
        window.addEventListener('click', function(e) {
            const doneModal = document.getElementById('doneModal');
            const troubleModal = document.getElementById('troubleModal');
            
            if (e.target === doneModal) {
                closeDoneModal();
            }
            if (e.target === troubleModal) {
                closeTroubleModal();
            }
        });

        // Form validation and submission handling
        document.getElementById('doneForm').addEventListener('submit', function(e) {
            const notes = document.getElementById('doneNotes').value.trim();
            if (!notes) {
                e.preventDefault();
                alert('Please enter completion notes.');
                document.getElementById('doneNotes').focus();
                return false;
            }
            
            // Disable submit button to prevent double submission
            const submitBtn = document.getElementById('doneSubmitBtn');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
        });

        document.getElementById('troubleForm').addEventListener('submit', function(e) {
            const notes = document.getElementById('troubleNotes').value.trim();
            if (!notes) {
                e.preventDefault();
                alert('Please enter trouble notes.');
                document.getElementById('troubleNotes').focus();
                return false;
            }
            
            // Disable submit button to prevent double submission
            const submitBtn = document.getElementById('troubleSubmitBtn');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
        });

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeDoneModal();
                closeTroubleModal();
            }
        });

        // Print functionality
        function printTickets() {
            window.print();
        }

        // Refresh page data
        function refreshData() {
            window.location.reload();
        }

        // Add loading state to buttons when clicked
        document.addEventListener('DOMContentLoaded', function() {
            const buttons = document.querySelectorAll('.btn');
            buttons.forEach(button => {
                button.addEventListener('click', function() {
                    if (!this.disabled) {
                        this.classList.add('loading');
                    }
                });
            });
        });

        // Auto-save draft for forms (optional feature)
        let doneNotesDraft = localStorage.getItem('doneNotesDraft');
        let troubleNotesDraft = localStorage.getItem('troubleNotesDraft');
        
        if (doneNotesDraft) {
            document.getElementById('doneNotes').value = doneNotesDraft;
        }
        
        if (troubleNotesDraft) {
            document.getElementById('troubleNotes').value = troubleNotesDraft;
        }
        
        // Save draft on input
        document.getElementById('doneNotes').addEventListener('input', function() {
            localStorage.setItem('doneNotesDraft', this.value);
        });
        
        document.getElementById('troubleNotes').addEventListener('input', function() {
            localStorage.setItem('troubleNotesDraft', this.value);
        });
        
        // Clear draft when form is submitted
        document.getElementById('doneForm').addEventListener('submit', function() {
            localStorage.removeItem('doneNotesDraft');
        });
        
        document.getElementById('troubleForm').addEventListener('submit', function() {
            localStorage.removeItem('troubleNotesDraft');
        });

        // Auto-submit search form when typing stops (debounce)
        let searchTimeout;
        const searchInput = document.querySelector('input[name="search"]');
        const searchForm = document.getElementById('searchForm');
        
        if (searchInput && searchForm) {
            // Auto-submit on input with debounce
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

        // Debug info
        console.log('Search term:', '<?php echo addslashes($searchTerm); ?>');
        console.log('Active tab:', '<?php echo $activeTab; ?>');
        console.log('In progress tickets:', <?php echo count($inProgressTickets); ?>);
        console.log('Done tickets:', <?php echo count($doneTickets); ?>);
        console.log('Trouble tickets:', <?php echo count($troubleTickets); ?>);
    </script>
</body>
</html>