<?php
session_start();

// Set timezone to Indonesia
date_default_timezone_set('Asia/Jakarta');

// Include database connection
require 'C:/xampp/htdocs/binarekaweb/koneksi.php';

// Function to format datetime consistently
function formatDateTime($timestamp) {
    return date('M d, Y \a\t H:i', strtotime($timestamp));
}

function formatDate($timestamp) {
    return date('M d, Y', strtotime($timestamp));
}

// Initialize session data for engineers
if (!isset($_SESSION['visit_engineers'])) {
    $_SESSION['visit_engineers'] = [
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

// Function to check if column exists in table
function columnExists($conn, $table, $column) {
    $result = $conn->query("SHOW COLUMNS FROM $table LIKE '$column'");
    return $result->num_rows > 0;
}

// Check and add completion_notes column if not exists
function checkAndAddCompletionNotesColumn($conn) {
    if (!columnExists($conn, 'visit', 'completion_notes')) {
        $alterQuery = "ALTER TABLE visit ADD COLUMN completion_notes TEXT AFTER status";
        $conn->query($alterQuery);
    }
}

// Check and add rejection columns if not exists
function checkAndAddRejectionColumns($conn) {
    // Check for rejection_notes
    if (!columnExists($conn, 'visit', 'rejection_notes')) {
        $alterQuery = "ALTER TABLE visit ADD COLUMN rejection_notes TEXT AFTER completion_notes";
        $conn->query($alterQuery);
    }
    
    // Check for rejection_file
    if (!columnExists($conn, 'visit', 'rejection_file')) {
        $alterQuery = "ALTER TABLE visit ADD COLUMN rejection_file VARCHAR(255) AFTER rejection_notes";
        $conn->query($alterQuery);
    }
    
    // Check for rejected_by
    if (!columnExists($conn, 'visit', 'rejected_by')) {
        $alterQuery = "ALTER TABLE visit ADD COLUMN rejected_by VARCHAR(255) AFTER rejection_file";
        $conn->query($alterQuery);
    }
    
    // Check for rejected_at
    if (!columnExists($conn, 'visit', 'rejected_at')) {
        $alterQuery = "ALTER TABLE visit ADD COLUMN rejected_at DATETIME AFTER rejected_by";
        $conn->query($alterQuery);
    }
    
    // Check if status enum has 'rejected' value
    $result = $conn->query("SHOW COLUMNS FROM visit LIKE 'status'");
    if ($result && $row = $result->fetch_assoc()) {
        $type = $row['Type'];
        if (strpos($type, "'rejected'") === false) {
            // Get current enum values
            preg_match("/enum\((.*)\)$/", $type, $matches);
            if (isset($matches[1])) {
                $enumValues = $matches[1];
                // Check if rejected is not already in enum
                if (strpos($enumValues, "'rejected'") === false) {
                    // Add 'rejected' to enum
                    $newType = "enum('active','inprogress','completed','rejected')";
                    $alterQuery = "ALTER TABLE visit MODIFY COLUMN status $newType NOT NULL DEFAULT 'active'";
                    $conn->query($alterQuery);
                }
            }
        }
    }
}

// Check and add columns for mgvisit table
function checkAndAddMgVisitColumns($conn) {
    $columns = [
        'completion_notes' => 'TEXT',
        'trouble_notes' => 'TEXT',
        'completion_file' => 'VARCHAR(255)',
        'trouble_file' => 'VARCHAR(255)',
        'monitoring_status' => 'VARCHAR(20) DEFAULT NULL',
        'task_type' => 'VARCHAR(255) DEFAULT "General Task"',
        'accepted_at' => 'DATETIME',
        'accepted_by' => 'VARCHAR(255)',
        'rejection_notes' => 'TEXT',
        'rejection_file' => 'VARCHAR(255)',
        'rejected_by' => 'VARCHAR(255)',
        'rejected_at' => 'DATETIME'
    ];
    
    foreach ($columns as $column => $type) {
        if (!columnExists($conn, 'mgvisit', $column)) {
            $alterQuery = "ALTER TABLE mgvisit ADD COLUMN $column $type";
            $conn->query($alterQuery);
        }
    }
}

// Panggil fungsi ini setelah koneksi database
checkAndAddCompletionNotesColumn($conn);
checkAndAddRejectionColumns($conn);
checkAndAddMgVisitColumns($conn);

// FUNCTION: Save history to database
function saveHistoryToDatabase($conn, $historyRecord) {
    $ticket_id = $historyRecord['ticket_id'];
    $ticket_type = $historyRecord['ticket_type'];
    $company_name = $historyRecord['company_name'];
    $company_id = $historyRecord['company_id'];
    $old_engineers = json_encode($historyRecord['old_engineers']);
    $new_engineers = json_encode($historyRecord['new_engineers']);
    $changed_by = $historyRecord['changed_by'];
    $change_reason = $historyRecord['change_reason'];
    $timestamp = $historyRecord['timestamp'];
    
    $query = "INSERT INTO engineer_history (ticket_id, ticket_type, company_name, company_id, old_engineers, new_engineers, changed_by, change_reason, timestamp) 
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("sssisssss", $ticket_id, $ticket_type, $company_name, $company_id, $old_engineers, $new_engineers, $changed_by, $change_reason, $timestamp);
    
    return $stmt->execute();
}

// FUNCTION: Add engineer change history
function addEngineerHistory($conn, $ticketId, $ticketType, $companyName, $companyId, $oldEngineers, $newEngineers, $changedBy, $changeReason = 'Assignment Update') {
    $timestamp = date('Y-m-d H:i:s');
    
    $historyRecord = [
        'ticket_id' => $ticketId,
        'ticket_type' => $ticketType,
        'company_name' => $companyName,
        'company_id' => $companyId,
        'old_engineers' => $oldEngineers,
        'new_engineers' => $newEngineers,
        'changed_by' => $changedBy,
        'change_reason' => $changeReason,
        'timestamp' => $timestamp
    ];
    
    // Save to database
    $result = saveHistoryToDatabase($conn, $historyRecord);
    
    // Also save to session for backward compatibility
    if ($result) {
        $_SESSION['engineer_history'][] = $historyRecord;
    }
    
    return $result;
}

// Function untuk sinkronisasi ke mgvisit table
function syncToMgVisit($conn, $ticketId, $status, $additionalData = []) {
    // Check if ticket exists in mgvisit
    $checkQuery = "SELECT id FROM mgvisit WHERE id = ?";
    $checkStmt = $conn->prepare($checkQuery);
    $checkStmt->bind_param("s", $ticketId);
    $checkStmt->execute();
    $result = $checkStmt->get_result();
    
    $currentTime = date('Y-m-d H:i:s');
    
    if ($result->num_rows === 0) {
        // Insert new ticket to mgvisit
        $visitQuery = "SELECT * FROM visit WHERE id = ?";
        $visitStmt = $conn->prepare($visitQuery);
        $visitStmt->bind_param("s", $ticketId);
        $visitStmt->execute();
        $visitResult = $visitStmt->get_result();
        
        if ($visitResult->num_rows > 0) {
            $ticketData = $visitResult->fetch_assoc();
            
            $insertQuery = "INSERT INTO mgvisit (
                id, nama_perusahaan, nama_engineer, tanggal_mulai, 
                tanggal_berakhir, deskripsi, status, monitoring_status, task_type, 
                accepted_at, accepted_by, created_at, updated_at,
                rejection_notes, rejection_file, rejected_by, rejected_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $insertStmt = $conn->prepare($insertQuery);
            
            // Set values based on status
            $acceptedAt = ($status == 'inprogress') ? $currentTime : null;
            $acceptedBy = ($status == 'inprogress') ? 'Visit System' : null;
            $taskType = $ticketData['task_type'] ?? 'General Task';
            $createdAt = $ticketData['created_at'] ?? $currentTime;
            $updatedAt = $currentTime;
            
            // Untuk ticket baru, monitoring_status null
            $monitoringStatus = null;
            
            // Handle rejection data
            $rejectionNotes = $additionalData['rejection_notes'] ?? null;
            $rejectionFile = $additionalData['rejection_file'] ?? null;
            $rejectedBy = ($status == 'rejected') ? 'Visit System' : null;
            $rejectedAt = ($status == 'rejected') ? $currentTime : null;
            
            // Handle nama_engineer field
            $namaEngineer = $ticketData['nama_engineer'];
            if (is_array($namaEngineer)) {
                $namaEngineer = json_encode($namaEngineer);
            }
            
            $insertStmt->bind_param(
                "sssssssssssssssss",
                $ticketData['id'],
                $ticketData['nama_perusahaan'],
                $namaEngineer,
                $ticketData['tanggal_mulai'],
                $ticketData['tanggal_berakhir'],
                $ticketData['deskripsi'],
                $status,
                $monitoringStatus,
                $taskType,
                $acceptedAt,
                $acceptedBy,
                $createdAt,
                $updatedAt,
                $rejectionNotes,
                $rejectionFile,
                $rejectedBy,
                $rejectedAt
            );
            
            $insertStmt->execute();
            $insertStmt->close();
        }
        $visitStmt->close();
    } else {
        // Update existing ticket in mgvisit
        if ($status == 'rejected') {
            // Update with rejection data
            $updateQuery = "UPDATE mgvisit SET 
                           status = ?, 
                           rejection_notes = ?, 
                           rejection_file = ?, 
                           rejected_by = 'Visit System', 
                           rejected_at = NOW(), 
                           updated_at = NOW() 
                           WHERE id = ?";
            
            $updateStmt = $conn->prepare($updateQuery);
            $rejectionNotes = $additionalData['rejection_notes'] ?? '';
            $rejectionFile = $additionalData['rejection_file'] ?? '';
            $updateStmt->bind_param("ssss", $status, $rejectionNotes, $rejectionFile, $ticketId);
        } elseif ($status == 'inprogress') {
            $updateQuery = "UPDATE mgvisit SET status = ?, accepted_at = NOW(), accepted_by = 'Visit System', updated_at = NOW() WHERE id = ?";
            $updateStmt = $conn->prepare($updateQuery);
            $updateStmt->bind_param("ss", $status, $ticketId);
        } else {
            $updateQuery = "UPDATE mgvisit SET status = ?, updated_at = NOW() WHERE id = ?";
            $updateStmt = $conn->prepare($updateQuery);
            $updateStmt->bind_param("ss", $status, $ticketId);
        }
        
        $updateStmt->execute();
        $updateStmt->close();
    }
    
    $checkStmt->close();
    return true;
}

// Function to get companies from database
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

// Function to get all visit tickets from database with search
function getVisitTickets($conn, $searchTerm = '') {
    $query = "SELECT *, completion_notes, rejection_notes, rejection_file, rejected_by, rejected_at FROM visit";
    
    if (!empty($searchTerm)) {
        $searchTerm = "%" . $conn->real_escape_string($searchTerm) . "%";
        $query .= " WHERE (nama_perusahaan LIKE ? OR deskripsi LIKE ? OR task_type LIKE ?)";
    }
    
    $query .= " ORDER BY 
              CASE status 
                WHEN 'active' THEN 1 
                WHEN 'inprogress' THEN 2 
                WHEN 'rejected' THEN 3
                WHEN 'completed' THEN 4 
              END, created_at DESC";
    
    $stmt = $conn->prepare($query);
    
    if (!empty($searchTerm)) {
        $stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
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

// Function to save ticket to database - DENGAN HISTORY
function saveTicketToDatabase($conn, $ticket) {
    $id = $ticket['id'];
    $company_id = $ticket['company_id'];
    $nama_perusahaan = $ticket['nama_perusahaan'];
    $task_type = $ticket['task_type'];
    $nama_engineer = json_encode($ticket['nama_engineer']);
    $tanggal_mulai = $ticket['tanggal_mulai'];
    $tanggal_berakhir = $ticket['tanggal_berakhir'];
    $deskripsi = $ticket['deskripsi'];
    $status = $ticket['status'];
    $created_at = $ticket['created_at'];
    $updated_at = $ticket['updated_at'];
    
    // Check if ticket exists
    $checkQuery = "SELECT id, nama_engineer, company_id FROM visit WHERE id = ?";
    $checkStmt = $conn->prepare($checkQuery);
    $checkStmt->bind_param("s", $id);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        // Get old engineers for history
        $oldRow = $checkResult->fetch_assoc();
        $oldEngineers = json_decode($oldRow['nama_engineer'], true);
        $company_id_old = $oldRow['company_id'];
        
        // Update existing ticket
        $query = "UPDATE visit SET company_id = ?, nama_perusahaan = ?, task_type = ?, nama_engineer = ?, tanggal_mulai = ?, tanggal_berakhir = ?, deskripsi = ?, status = ?, updated_at = ? WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("isssssssss", $company_id, $nama_perusahaan, $task_type, $nama_engineer, $tanggal_mulai, $tanggal_berakhir, $deskripsi, $status, $updated_at, $id);
        
        $result = $stmt->execute();
        
        // Log engineer changes if engineers were modified
        if ($result && $oldEngineers != $ticket['nama_engineer']) {
            addEngineerHistory(
                $conn,
                $id,
                'Visit',
                $nama_perusahaan,
                $company_id,
                $oldEngineers,
                $ticket['nama_engineer'],
                'System User',
                'Engineer Assignment Updated'
            );
        }
        
        return $result;
    } else {
        // Insert new ticket
        $query = "INSERT INTO visit (id, company_id, nama_perusahaan, task_type, nama_engineer, tanggal_mulai, tanggal_berakhir, deskripsi, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("sisssssssss", $id, $company_id, $nama_perusahaan, $task_type, $nama_engineer, $tanggal_mulai, $tanggal_berakhir, $deskripsi, $status, $created_at, $updated_at);
        
        $result = $stmt->execute();
        
        // Log initial engineer assignment for new tickets
        if ($result && !empty($ticket['nama_engineer'])) {
            addEngineerHistory(
                $conn,
                $id,
                'Visit',
                $nama_perusahaan,
                $company_id,
                [],
                $ticket['nama_engineer'],
                'System User',
                'Initial Engineer Assignment'
            );
        }
        
        return $result;
    }
}

// Function to delete ticket from database
function deleteTicketFromDatabase($conn, $ticketId) {
    $query = "DELETE FROM visit WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $ticketId);
    return $stmt->execute();
}

// Function to complete ticket with notes
function completeTicketInDatabase($conn, $ticketId, $completionNotes) {
    $query = "UPDATE visit SET status = 'completed', completion_notes = ?, updated_at = NOW() WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $completionNotes, $ticketId);
    
    return $stmt->execute();
}

// Function to accept ticket (change status to inprogress)
function acceptTicketInDatabase($conn, $ticketId) {
    $query = "UPDATE visit SET status = 'inprogress', accepted_at = NOW(), accepted_by = 'System', updated_at = NOW() WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $ticketId);
    
    return $stmt->execute();
}

// Function to restore ticket from rejected status
function restoreTicketFromRejected($conn, $ticketId, $newStatus = 'active') {
    $query = "UPDATE visit SET status = ?, rejection_notes = NULL, rejection_file = NULL, rejected_by = NULL, rejected_at = NULL, updated_at = ? WHERE id = ?";
    $stmt = $conn->prepare($query);
    $updatedAt = date('Y-m-d H:i:s');
    $stmt->bind_param("sss", $newStatus, $updatedAt, $ticketId);
    
    return $stmt->execute();
}

// Function to check if ticket is ending soon
function isTicketEndingSoon($ticket) {
    $endDate = strtotime($ticket['tanggal_berakhir']);
    $currentTime = time();
    
    // Jika sudah expired, return false
    if ($endDate < $currentTime) {
        return false;
    }
    
    // Hitung durasi ticket dalam hari
    $startDate = strtotime($ticket['tanggal_mulai']);
    $durationDays = ceil(($endDate - $startDate) / (60 * 60 * 24));
    
    // Hanya periksa ending soon untuk ticket dengan durasi 4+ hari
    if ($durationDays >= 4) {
        // Hitung jam tersisa sampai end date
        $hoursRemaining = ($endDate - $currentTime) / (60 * 60);
        
        // Untuk ticket durasi panjang (4+ hari): ending soon 1 hari sebelum berakhir
        return $hoursRemaining <= 24;
    }
    
    // Untuk ticket durasi 1-3 hari, TIDAK ADA ending soon
    return false;
}

// Get companies from database
$companies = getCompanies($conn);

// Handle search
$searchTerm = isset($_GET['search']) ? $_GET['search'] : '';

// Get tickets from database with search
$tickets = getVisitTickets($conn, $searchTerm);

// Task types for Visit Tickets
$taskTypes = [
    'Installation',
    'Upgrade', 
    'Configuration',
    'User Support',
    'Audit/Documentation',
    'Troubleshooting'
];

// Function to count active tickets for an engineer
function countEngineerTickets($conn, $engineerName, $excludeTicketId = null) {
    $count = 0;
    $tickets = getVisitTickets($conn);
    
    foreach ($tickets as $ticket) {
        // Skip the ticket we're currently editing
        if ($excludeTicketId && $ticket['id'] === $excludeTicketId) {
            continue;
        }
        if (in_array($engineerName, $ticket['nama_engineer']) && $ticket['status'] !== 'completed' && $ticket['status'] !== 'rejected') {
            $count++;
        }
    }
    return $count;
}

// Handle form submission for both create and update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle complete ticket with notes
    if (isset($_POST['complete_ticket'])) {
        $ticketId = $_POST['ticket_id'];
        $completionNotes = $_POST['completion_notes'] ?? '';
        
        if (completeTicketInDatabase($conn, $ticketId, $completionNotes)) {
            // Sync to mgvisit table
            syncToMgVisit($conn, $ticketId, 'completed');
            
            $_SESSION['message'] = [
                'type' => 'success',
                'text' => 'Ticket marked as completed successfully!'
            ];
            
            // Refresh tickets from database
            $tickets = getVisitTickets($conn, $searchTerm);
        } else {
            $_SESSION['message'] = [
                'type' => 'danger',
                'text' => 'Error updating ticket status.'
            ];
        }
        
        header('Location: ' . $_SERVER['PHP_SELF'] . (!empty($searchTerm) ? '?search=' . urlencode($searchTerm) . '&tab=completed' : '?tab=completed'));
        exit;
    }
    
    // Handle accept ticket
    if (isset($_POST['accept_ticket'])) {
        $ticketId = $_POST['ticket_id'];
        
        if (acceptTicketInDatabase($conn, $ticketId)) {
            // Sync to mgvisit table
            syncToMgVisit($conn, $ticketId, 'inprogress');
            
            $_SESSION['message'] = [
                'type' => 'success',
                'text' => 'Ticket accepted successfully! Status changed to In Progress.'
            ];
            
            // Refresh tickets from database
            $tickets = getVisitTickets($conn, $searchTerm);
        } else {
            $_SESSION['message'] = [
                'type' => 'danger',
                'text' => 'Error accepting ticket.'
            ];
        }
        
        header('Location: ' . $_SERVER['PHP_SELF'] . (!empty($searchTerm) ? '?search=' . urlencode($searchTerm) . '&tab=inprogress' : '?tab=inprogress'));
        exit;
    }
    
    // Handle restore ticket from rejected
    if (isset($_POST['restore_ticket'])) {
        $ticketId = $_POST['ticket_id'];
        $newStatus = $_POST['new_status'] ?? 'active';
        
        if (restoreTicketFromRejected($conn, $ticketId, $newStatus)) {
            // Sync to mgvisit table
            syncToMgVisit($conn, $ticketId, $newStatus);
            
            $_SESSION['message'] = [
                'type' => 'success',
                'text' => 'Ticket has been restored to ' . $newStatus . ' status.'
            ];
            
            // Refresh tickets from database
            $tickets = getVisitTickets($conn, $searchTerm);
        } else {
            $_SESSION['message'] = [
                'type' => 'danger',
                'text' => 'Error restoring ticket.'
            ];
        }
        
        header('Location: ' . $_SERVER['PHP_SELF'] . (!empty($searchTerm) ? '?search=' . urlencode($searchTerm) . '&tab=' . $newStatus : '?tab=' . $newStatus));
        exit;
    }
    
    // Handle regular form submission for create/update
    if (isset($_POST['id'])) {
        $id = $_POST['id'] ?? uniqid();
        $company_id = $_POST['company_id'] ?? '';
        $task_type = $_POST['task_type'] ?? '';
        $engineer_1 = $_POST['engineer_1'] ?? '';
        $engineer_2 = $_POST['engineer_2'] ?? '';
        $engineer_3 = $_POST['engineer_3'] ?? '';
        $tanggal_mulai = $_POST['tanggal_mulai'] ?? '';
        $tanggal_berakhir = $_POST['tanggal_berakhir'] ?? '';
        $deskripsi = $_POST['deskripsi'] ?? '';
        
        // Validate required fields
        if (empty($company_id) || empty($task_type) || empty($tanggal_mulai) || empty($tanggal_berakhir) || empty($deskripsi)) {
            $_SESSION['message'] = [
                'type' => 'danger',
                'text' => 'Please fill all required fields.'
            ];
            header('Location: ' . $_SERVER['PHP_SELF'] . (!empty($searchTerm) ? '?search=' . urlencode($searchTerm) . '&tab=' . $currentTab : '?tab=' . $currentTab));
            exit;
        }
        
        // Validate at least one engineer is selected
        $selectedEngineers = array_filter([$engineer_1, $engineer_2, $engineer_3]);
        if (empty($selectedEngineers)) {
            $_SESSION['message'] = [
                'type' => 'danger',
                'text' => 'Please select at least one engineer.'
            ];
            header('Location: ' . $_SERVER['PHP_SELF'] . (!empty($searchTerm) ? '?search=' . urlencode($searchTerm) . '&tab=' . $currentTab : '?tab=' . $currentTab));
            exit;
        }
        
        // Validate dates
        if (strtotime($tanggal_berakhir) < strtotime($tanggal_mulai)) {
            $_SESSION['message'] = [
                'type' => 'danger',
                'text' => 'End date cannot be before start date.'
            ];
            header('Location: ' . $_SERVER['PHP_SELF'] . (!empty($searchTerm) ? '?search=' . urlencode($searchTerm) . '&tab=' . $currentTab : '?tab=' . $currentTab));
            exit;
        }
        
        // Get company name from selected ID
        $nama_perusahaan = '';
        foreach ($companies as $company) {
            if ($company['id'] == $company_id) {
                $nama_perusahaan = $company['nama_perusahaan'];
                break;
            }
        }
        
        if (empty($nama_perusahaan)) {
            $_SESSION['message'] = [
                'type' => 'danger',
                'text' => 'Invalid company selected.'
            ];
            header('Location: ' . $_SERVER['PHP_SELF'] . (!empty($searchTerm) ? '?search=' . urlencode($searchTerm) . '&tab=' . $currentTab : '?tab=' . $currentTab));
            exit;
        }
        
        // Combine selected engineers into array, filter out empty values
        $nama_engineer = array_filter([$engineer_1, $engineer_2, $engineer_3], function($value) {
            return !empty($value);
        });
        
        $isEdit = isset($_POST['edit_mode']);
        $excludeTicketId = $isEdit ? $id : null;
        
        // Check if any engineer already has 3 active tickets (for new tickets only)
        if (!$isEdit) {
            $overloadedEngineers = [];
            foreach ($nama_engineer as $engineer) {
                if (countEngineerTickets($conn, $engineer, $excludeTicketId) >= 3) {
                    $overloadedEngineers[] = $engineer;
                }
            }
            
            if (!empty($overloadedEngineers)) {
                $engineerList = implode(', ', $overloadedEngineers);
                $_SESSION['message'] = [
                    'type' => 'danger',
                    'text' => "Engineer(s) $engineerList already have 3 active projects. Please select other engineers."
                ];
                header('Location: ' . $_SERVER['PHP_SELF'] . (!empty($searchTerm) ? '?search=' . urlencode($searchTerm) . '&tab=' . $currentTab : '?tab=' . $currentTab));
                exit;
            }
        } else {
            // For edit mode, check if newly assigned engineers are overloaded
            // But exclude the current ticket from the count for engineers who were already assigned
            $overloadedEngineers = [];
            $currentTicket = null;
            foreach ($tickets as $ticket) {
                if ($ticket['id'] === $id) {
                    $currentTicket = $ticket;
                    break;
                }
            }
            
            if ($currentTicket) {
                foreach ($nama_engineer as $engineer) {
                    // If this engineer was not in the original assignment, check their workload
                    if (!in_array($engineer, $currentTicket['nama_engineer'])) {
                        if (countEngineerTickets($conn, $engineer, $excludeTicketId) >= 3) {
                            $overloadedEngineers[] = $engineer;
                        }
                    }
                }
                
                if (!empty($overloadedEngineers)) {
                    $engineerList = implode(', ', $overloadedEngineers);
                    $_SESSION['message'] = [
                        'type' => 'danger',
                        'text' => "Engineer(s) $engineerList already have 3 active projects. Please select other engineers."
                    ];
                    header('Location: ' . $_SERVER['PHP_SELF'] . (!empty($searchTerm) ? '?search=' . urlencode($searchTerm) . '&tab=' . $currentTab : '?tab=' . $currentTab));
                    exit;
                }
            }
        }
        
        // Prepare ticket data for database
        $ticketData = [
            'id' => $id,
            'company_id' => $company_id,
            'nama_perusahaan' => $nama_perusahaan,
            'task_type' => $task_type,
            'nama_engineer' => $nama_engineer,
            'tanggal_mulai' => $tanggal_mulai,
            'tanggal_berakhir' => $tanggal_berakhir,
            'deskripsi' => $deskripsi,
            'status' => 'active',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];
        
        // Save to database (history akan ditangani di dalam saveTicketToDatabase)
        if (saveTicketToDatabase($conn, $ticketData)) {
            $_SESSION['message'] = [
                'type' => 'success',
                'text' => 'Visit ticket ' . ($isEdit ? 'updated' : 'created') . ' successfully!'
            ];
            
            // Refresh tickets from database
            $tickets = getVisitTickets($conn, $searchTerm);
        } else {
            $_SESSION['message'] = [
                'type' => 'danger',
                'text' => 'Error saving ticket to database. Please try again.'
            ];
        }
        
        // Reset form
        header('Location: ' . $_SERVER['PHP_SELF'] . (!empty($searchTerm) ? '?search=' . urlencode($searchTerm) . '&tab=' . $currentTab : '?tab=' . $currentTab));
        exit;
    }
}

// Handle delete ticket
if (isset($_GET['delete'])) {
    $ticketId = $_GET['delete'];
    
    if (deleteTicketFromDatabase($conn, $ticketId)) {
        $_SESSION['message'] = [
            'type' => 'success',
            'text' => 'Ticket deleted successfully!'
        ];
        
        // Refresh tickets from database
        $tickets = getVisitTickets($conn, $searchTerm);
    } else {
        $_SESSION['message'] = [
            'type' => 'danger',
            'text' => 'Error deleting ticket from database.'
        ];
    }
    
    header('Location: ' . $_SERVER['PHP_SELF'] . (!empty($searchTerm) ? '?search=' . urlencode($searchTerm) . '&tab=' . $currentTab : '?tab=' . $currentTab));
    exit;
}

// Handle edit ticket - populate form
$editTicket = null;
if (isset($_GET['edit'])) {
    $ticketId = $_GET['edit'];
    
    foreach ($tickets as $ticket) {
        if ($ticket['id'] === $ticketId) {
            $editTicket = $ticket;
            break;
        }
    }
}

$engineers = $_SESSION['visit_engineers'];

// Determine active tab based on URL parameter
$currentTab = isset($_GET['tab']) ? $_GET['tab'] : 'active';

// Get counts for each tab
$activeCount = 0;
$inprogressCount = 0;
$completedCount = 0;
$rejectedCount = 0;

foreach ($tickets as $ticket) {
    switch ($ticket['status']) {
        case 'active':
            $activeCount++;
            break;
        case 'inprogress':
            $inprogressCount++;
            break;
        case 'completed':
            $completedCount++;
            break;
        case 'rejected':
            $rejectedCount++;
            break;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Visit Ticketing System</title>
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
            --inprogress: #8B5CF6;
            --rejected: #DC2626;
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
            --rejected-bg: #FEE2E2;
            --rejected-text: #B91C1C;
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
            max-width: 1200px;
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
            flex-wrap: wrap;
            gap: 1rem;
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
            padding: 2rem;
        }
        
        .form-section {
            margin-bottom: 2rem;
        }
        
        .form-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid var(--gray-light);
        }
        
        .form-title i {
            color: var(--primary);
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
        }
        
        .form-group {
            margin-bottom: 1.25rem;
        }
        
        .form-label {
            font-weight: 500;
            margin-bottom: 0.5rem;
            color: var(--dark);
            font-size: 0.875rem;
            display: block;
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
        
        textarea.form-control {
            min-height: 120px;
            resize: vertical;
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
        
        .btn-danger {
            background-color: var(--danger);
            color: white;
        }
        
        .btn-danger:hover {
            background-color: #DC2626;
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
        
        .alert i {
            font-size: 1.25rem;
        }
        
        .tickets-section {
            margin-top: 2rem;
        }
        
        .tickets-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }
        
        .ticket-card {
            background: white;
            border-radius: 8px;
            padding: 1.5rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            border: 1px solid var(--gray-light);
            position: relative;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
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
            font-size: 1.125rem;
            color: var(--primary);
        }
        
        .ticket-status {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .status-active {
            background-color: var(--success-bg);
            color: var(--success-text);
        }
        
        .status-inprogress {
            background-color: var(--inprogress-bg);
            color: var(--inprogress-text);
        }
        
        .status-completed {
            background-color: var(--success-bg);
            color: var(--success-text);
        }
        
        .status-rejected {
            background-color: var(--rejected-bg);
            color: var(--rejected-text);
        }
        
        .status-expired {
            background-color: var(--danger-bg);
            color: var(--danger-text);
        }
        
        .status-ending {
            background-color: var(--warning-bg);
            color: var(--warning-text);
        }
        
        .ticket-detail {
            margin-bottom: 0.75rem;
        }
        
        .ticket-label {
            font-size: 0.75rem;
            color: var(--gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 0.25rem;
        }
        
        .ticket-value {
            font-size: 0.9375rem;
            color: var(--dark);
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
            border-radius: 6px;
        }
        
        .ticket-actions {
            display: flex;
            gap: 0.5rem;
            margin-top: 1rem;
            border-top: 1px solid var(--gray-light);
            padding-top: 1rem;
        }
        
        .action-btn {
            padding: 0.5rem 1rem;
            border-radius: 6px;
            font-size: 0.875rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border: none;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        
        .btn-edit {
            background-color: var(--info-bg);
            color: var(--info-text);
        }
        
        .btn-edit:hover {
            background-color: var(--info);
            color: white;
        }
        
        .btn-delete {
            background-color: var(--danger-bg);
            color: var(--danger-text);
        }
        
        .btn-delete:hover {
            background-color: var(--danger);
            color: white;
        }
        
        .btn-complete {
            background-color: var(--success-bg);
            color: var(--success-text);
        }
        
        .btn-complete:hover {
            background-color: var(--secondary);
            color: white;
        }
        
        .btn-restore {
            background-color: var(--info-bg);
            color: var(--info-text);
        }
        
        .btn-restore:hover {
            background-color: var(--info);
            color: white;
        }
        
        .btn-accept {
            background-color: var(--secondary);
            color: white;
        }
        
        .btn-accept:hover {
            background-color: #059669;
            color: white;
        }
        
        .expired-notice {
            position: absolute;
            top: -10px;
            right: -10px;
            background: var(--danger);
            color: white;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.875rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
            animation: pulse 2s infinite;
        }
        
        .ending-notice {
            position: absolute;
            top: -10px;
            right: -10px;
            background: var(--warning);
            color: white;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.875rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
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
        
        .form-actions {
            display: flex;
            gap: 1rem;
        }
        
        .engineer-list {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 0.5rem;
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
        
        .engineer-tag i {
            font-size: 0.625rem;
        }
        
        .engineer-dropdowns {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .engineer-dropdown {
            position: relative;
        }
        
        .engineer-dropdown-label {
            font-size: 0.75rem;
            color: var(--gray);
            margin-bottom: 0.25rem;
            display: block;
        }
        
        .task-type-badge {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.75rem;
            font-weight: 500;
            margin-bottom: 0.5rem;
            background-color: var(--info-bg);
            color: var(--info-text);
        }
        
        .no-companies-alert {
            background-color: var(--warning-bg);
            color: var(--warning-text);
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            text-align: center;
        }
        
        .no-companies-alert a {
            color: var(--warning-text);
            font-weight: 500;
            text-decoration: underline;
        }
        
        .nav-buttons {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .required-field::after {
            content: " *";
            color: var(--danger);
        }
        
        .tabs {
            display: flex;
            margin-bottom: 1.5rem;
            border-bottom: 2px solid #eaeaea;
            background: white;
            border-radius: 8px;
            padding: 0.5rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }
        
        .tab {
            padding: 0.75rem 1.5rem;
            cursor: pointer;
            font-weight: 500;
            color: #6b7280;
            border-radius: 6px;
            transition: all 0.3s ease;
            margin: 0 0.25rem;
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

        .inprogress-info {
            background-color: var(--inprogress-bg);
            color: var(--inprogress-text);
            padding: 0.75rem;
            border-radius: 8px;
            font-size: 0.875rem;
            text-align: center;
            margin-top: 1rem;
            font-weight: 500;
            border: 1px solid var(--inprogress-bg);
        }
        
        .completed-info {
            background-color: var(--success-bg);
            color: var(--success-text);
            padding: 0.75rem;
            border-radius: 8px;
            font-size: 0.875rem;
            text-align: center;
            margin-top: 1rem;
            font-weight: 500;
            border: 1px solid var(--success-bg);
        }
        
        .rejected-info {
            background-color: var(--rejected-bg);
            color: var(--rejected-text);
            padding: 0.75rem;
            border-radius: 8px;
            font-size: 0.875rem;
            text-align: center;
            margin-top: 1rem;
            font-weight: 500;
            border: 1px solid var(--rejected-bg);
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
        }
        
        .clear-search:hover {
            background-color: var(--gray);
            color: white;
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            padding: 2rem;
            border-radius: 12px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
            max-height: 80vh;
            overflow-y: auto;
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
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 0.75rem;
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

        .completion-notes,
        .rejection-notes {
            padding: 1rem;
            border-radius: 4px;
            margin-top: 1rem;
        }
        
        .completion-notes {
            background-color: var(--success-bg);
            border-left: 4px solid var(--secondary);
        }
        
        .rejection-notes {
            background-color: var(--rejected-bg);
            border-left: 4px solid var(--rejected);
        }

        .notes-label {
            font-weight: 600;
            margin-bottom: 0.5rem;
            display: block;
        }
        
        .completion-notes .notes-label {
            color: var(--success-text);
        }
        
        .rejection-notes .notes-label {
            color: var(--rejected-text);
        }

        .notes-content {
            line-height: 1.5;
        }
        
        .completion-notes .notes-content {
            color: var(--success-text);
        }
        
        .rejection-notes .notes-content {
            color: var(--rejected-text);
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

        .file-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--info-text);
            text-decoration: none;
            font-weight: 500;
            padding: 0.5rem;
            background: white;
            border-radius: 6px;
            border: 1px solid var(--gray-light);
            margin-top: 0.5rem;
            transition: all 0.3s ease;
        }

        .file-link:hover {
            background-color: var(--info-bg);
        }

        .restore-status {
            background-color: var(--gray-lighter);
            padding: 0.75rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .restore-status label {
            font-weight: 500;
            margin-bottom: 0.5rem;
            display: block;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .engineer-dropdowns {
                grid-template-columns: 1fr;
            }
            
            .tickets-grid {
                grid-template-columns: 1fr;
            }
            
            body {
                padding: 1rem;
            }
            
            .ticket-dates {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .ticket-actions {
                flex-wrap: wrap;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .nav-buttons {
                flex-direction: column;
            }
            
            .tabs {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .tab {
                text-align: center;
            }

            .modal-content {
                padding: 1.5rem;
                margin: 1rem;
            }

            .search-container {
                flex-direction: column;
            }
            
            .search-box {
                min-width: 100%;
            }
            
            .header-content {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <div class="header-content">
                <h1 class="header-title">
                    <i class="fas fa-plane"></i>
                    Visit Ticketing System
                </h1>
                <div class="search-container">
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <form method="GET" id="searchForm" style="display: contents;">
                            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($currentTab); ?>">
                            <input type="text" name="search" placeholder="Search tickets by company, description, or task type..." value="<?php echo htmlspecialchars($searchTerm); ?>">
                        </form>
                    </div>
                    <?php if (!empty($searchTerm)): ?>
                        <a href="?tab=<?php echo htmlspecialchars($currentTab); ?>" class="btn btn-secondary clear-search">
                            <i class="fas fa-times"></i>
                            Clear Search
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Content -->
        <div class="content">
            <!-- Navigation Buttons -->
            <div class="nav-buttons">
                <a href="resident.php" class="btn btn-secondary">
                    <i class="fas fa-house-user"></i>
                    Resident Tickets
                </a>
                <a href="engineerhistory.php" class="btn btn-info">
                    <i class="fas fa-history"></i>
                    Engineer History
                </a>
            </div>

            <!-- Flash Message -->
            <?php if (isset($_SESSION['message'])): ?>
                <div class="alert alert-<?php echo $_SESSION['message']['type'] ?>">
                    <i class="fas <?php echo $_SESSION['message']['type'] === 'success' ? 'fa-check-circle' : ($_SESSION['message']['type'] === 'warning' ? 'fa-exclamation-triangle' : 'fa-exclamation-circle') ?>"></i>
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
                        <small>Found <?php echo count($tickets); ?> ticket(s)</small>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Ticket Form -->
            <div class="form-section">
                <h3 class="form-title">
                    <i class="fas <?php echo $editTicket ? 'fa-edit' : 'fa-plus-circle' ?>"></i>
                    <?php echo $editTicket ? 'Edit Visit Ticket' : 'Create New Visit Ticket' ?>
                </h3>
                
                <?php if (empty($companies)): ?>
                    <div class="no-companies-alert">
                        <i class="fas fa-exclamation-triangle"></i>
                        <div>
                            <strong>No companies found!</strong> Please add companies first in the 
                            <a href="dataclient.php" target="_blank">Client Management System</a>.
                        </div>
                    </div>
                <?php endif; ?>
                
                <form method="POST" id="ticketForm">
                    <?php if ($editTicket): ?>
                        <input type="hidden" name="id" value="<?php echo $editTicket['id'] ?>">
                        <input type="hidden" name="edit_mode" value="true">
                    <?php endif; ?>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label required-field">Company Name</label>
                            <select name="company_id" class="form-select" required <?php echo empty($companies) ? 'disabled' : '' ?>>
                                <option value="">-- Select Company --</option>
                                <?php foreach ($companies as $company): ?>
                                    <option value="<?php echo $company['id'] ?>" 
                                        <?php echo ($editTicket && $editTicket['company_id'] == $company['id']) ? 'selected' : '' ?>>
                                        <?php echo htmlspecialchars($company['nama_perusahaan']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (empty($companies)): ?>
                                <small class="text-muted">Please add companies first in the Client Management System.</small>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label class="form-label required-field">Task Type</label>
                            <select name="task_type" class="form-select" required <?php echo empty($companies) ? 'disabled' : '' ?>>
                                <option value="">-- Select Task Type --</option>
                                <?php foreach ($taskTypes as $type): ?>
                                    <option value="<?php echo $type ?>" 
                                        <?php echo ($editTicket && $editTicket['task_type'] === $type) ? 'selected' : '' ?>>
                                        <?php echo $type ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group" style="grid-column: span 2;">
                            <label class="form-label required-field">Engineers (Select 1-3)</label>
                            <div class="engineer-dropdowns">
                                <?php 
                                $selectedEngineers = $editTicket ? $editTicket['nama_engineer'] : [];
                                for ($i = 1; $i <= 3; $i++): 
                                    $selectedValue = isset($selectedEngineers[$i-1]) ? $selectedEngineers[$i-1] : '';
                                ?>
                                    <div class="engineer-dropdown">
                                        <span class="engineer-dropdown-label">Engineer <?php echo $i ?></span>
                                        <select name="engineer_<?php echo $i ?>" class="form-select engineer-select" onchange="validateEngineerSelection()" <?php echo empty($companies) ? 'disabled' : '' ?>>
                                            <option value="">-- Select Engineer --</option>
                                            <?php foreach ($engineers as $engineer): 
                                                $excludeTicketId = $editTicket ? $editTicket['id'] : null;
                                                $activeTickets = countEngineerTickets($conn, $engineer['nama_engineer'], $excludeTicketId);
                                                $isSelected = ($selectedValue === $engineer['nama_engineer']);
                                                $disabled = ($activeTickets >= 3 && !$isSelected) ? 'disabled' : '';
                                            ?>
                                                <option value="<?php echo $engineer['nama_engineer'] ?>" 
                                                        <?php echo $disabled ?> 
                                                        <?php echo $isSelected ? 'selected' : '' ?>>
                                                    <?php echo $engineer['nama_engineer'] ?>
                                                    <?php if ($activeTickets >= 3 && !$isSelected): ?>
                                                        (3 active projects)
                                                    <?php endif; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endfor; ?>
                            </div>
                            <small class="text-muted">Select 1-3 engineers. Each engineer can only have 3 active projects at a time.</small>
                            <div id="engineer-error" class="text-danger" style="display: none; margin-top: 0.5rem; font-size: 0.875rem;"></div>
                        </div>

                        <div class="form-group">
                            <label class="form-label required-field">Start Date</label>
                            <input type="date" name="tanggal_mulai" class="form-control" 
                                   value="<?php echo $editTicket ? $editTicket['tanggal_mulai'] : date('Y-m-d') ?>" required <?php echo empty($companies) ? 'disabled' : '' ?>>
                        </div>

                        <div class="form-group">
                            <label class="form-label required-field">End Date</label>
                            <input type="date" name="tanggal_berakhir" class="form-control" 
                                   value="<?php echo $editTicket ? $editTicket['tanggal_berakhir'] : '' ?>" required <?php echo empty($companies) ? 'disabled' : '' ?>>
                        </div>

                        <div class="form-group" style="grid-column: span 2;">
                            <label class="form-label required-field">Description</label>
                            <textarea name="deskripsi" class="form-control" rows="4" required <?php echo empty($companies) ? 'disabled' : '' ?> placeholder="Describe the visit task details..."><?php echo $editTicket ? $editTicket['deskripsi'] : '' ?></textarea>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" id="submit-btn" <?php echo empty($companies) ? 'disabled' : '' ?>>
                            <i class="fas <?php echo $editTicket ? 'fa-save' : 'fa-plus' ?>"></i>
                            <?php echo $editTicket ? 'Update Ticket' : 'Create Visit Ticket' ?>
                        </button>
                        
                        <?php if ($editTicket): ?>
                            <a href="<?php echo !empty($searchTerm) ? '?search=' . urlencode($searchTerm) . '&tab=' . $currentTab : '?tab=' . $currentTab; ?>" class="btn btn-secondary">
                                <i class="fas fa-times"></i>
                                Cancel Edit
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Tabs -->
            <div class="tabs">
                <div class="tab <?php echo $currentTab === 'active' ? 'active' : ''; ?>" data-tab="active">
                    Active Tickets 
                    <span class="tabs-count"><?php echo $activeCount; ?></span>
                </div>
                <div class="tab <?php echo $currentTab === 'inprogress' ? 'active' : ''; ?>" data-tab="inprogress">
                    In Progress Tickets 
                    <span class="tabs-count"><?php echo $inprogressCount; ?></span>
                </div>
                <div class="tab <?php echo $currentTab === 'completed' ? 'active' : ''; ?>" data-tab="completed">
                    Completed Tickets 
                    <span class="tabs-count"><?php echo $completedCount; ?></span>
                </div>
                <div class="tab <?php echo $currentTab === 'rejected' ? 'active' : ''; ?>" data-tab="rejected">
                    Rejected Tickets 
                    <span class="tabs-count"><?php echo $rejectedCount; ?></span>
                </div>
            </div>

            <!-- Active Tickets Tab -->
            <div class="tab-content <?php echo $currentTab === 'active' ? 'active' : '' ?>" id="active-tab">
                <h3 class="form-title">
                    <i class="fas fa-ticket-alt"></i>
                    Active Visit Tickets (<?php echo $activeCount; ?>)
                </h3>
                
                <?php 
                $activeTickets = array_filter($tickets, function($ticket) {
                    return $ticket['status'] === 'active';
                });
                
                if (count($activeTickets) > 0): 
                ?>
                    <div class="tickets-grid">
                        <?php 
                        foreach ($activeTickets as $ticket): 
                            $isExpired = strtotime($ticket['tanggal_berakhir']) < time();
                            $isEndingSoon = isTicketEndingSoon($ticket);
                        ?>
                            <div class="ticket-card">
                                <?php if ($isExpired): ?>
                                    <div class="expired-notice" title="Ticket has expired!">
                                        <i class="fas fa-exclamation"></i>
                                    </div>
                                <?php elseif ($isEndingSoon): ?>
                                    <div class="ending-notice" title="Ticket ending soon!">
                                        <i class="fas fa-clock"></i>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan']) ?></div>
                                    <div class="ticket-status <?php echo $isExpired ? 'status-expired' : ($isEndingSoon ? 'status-ending' : 'status-active') ?>">
                                        <?php echo $isExpired ? 'Expired' : ($isEndingSoon ? 'Ending Soon' : 'Active') ?>
                                    </div>
                                </div>
                                
                                <div class="task-type-badge">
                                    <?php echo $ticket['task_type'] ?>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">Engineers</div>
                                    <div class="engineer-list">
                                        <?php foreach ($ticket['nama_engineer'] as $engineer): ?>
                                            <span class="engineer-tag">
                                                <i class="fas fa-user"></i> <?php echo $engineer ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                
                                <div class="ticket-dates">
                                    <div class="date-box">
                                        <div class="ticket-label">Start Date</div>
                                        <div class="ticket-value"><?php echo formatDate($ticket['tanggal_mulai']) ?></div>
                                    </div>
                                    <div class="date-box">
                                        <div class="ticket-label">End Date</div>
                                        <div class="ticket-value"><?php echo formatDate($ticket['tanggal_berakhir']) ?></div>
                                    </div>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">Description</div>
                                    <div class="ticket-value"><?php echo $ticket['deskripsi'] ?></div>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">Last Updated</div>
                                    <div class="ticket-value"><?php echo formatDateTime($ticket['updated_at']) ?></div>
                                </div>
                                
                                <div class="ticket-actions">
                                    <a href="<?php echo '?edit=' . $ticket['id'] . (!empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '') . '&tab=' . $currentTab; ?>" class="action-btn btn-edit">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                    <a href="<?php echo '?delete=' . $ticket['id'] . (!empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '') . '&tab=' . $currentTab; ?>" class="action-btn btn-delete" onclick="return confirm('Are you sure you want to delete this ticket?')">
                                        <i class="fas fa-trash"></i> Delete
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-ticket-alt"></i>
                        <h3>No Active Tickets</h3>
                        <p>There are no active visit tickets at the moment.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- In Progress Tickets Tab -->
            <div class="tab-content <?php echo $currentTab === 'inprogress' ? 'active' : '' ?>" id="inprogress-tab">
                <h3 class="form-title">
                    <i class="fas fa-spinner"></i>
                    In Progress Tickets (<?php echo $inprogressCount; ?>)
                </h3>
                
                <?php 
                $inprogressTickets = array_filter($tickets, function($ticket) {
                    return $ticket['status'] === 'inprogress';
                });
                
                if (count($inprogressTickets) > 0): 
                ?>
                    <div class="tickets-grid">
                        <?php 
                        foreach ($inprogressTickets as $ticket): 
                            $isExpired = strtotime($ticket['tanggal_berakhir']) < time();
                            $isEndingSoon = isTicketEndingSoon($ticket);
                        ?>
                            <div class="ticket-card">
                                <?php if ($isExpired): ?>
                                    <div class="expired-notice" title="Ticket has expired!">
                                        <i class="fas fa-exclamation"></i>
                                    </div>
                                <?php elseif ($isEndingSoon): ?>
                                    <div class="ending-notice" title="Ticket ending soon!">
                                        <i class="fas fa-clock"></i>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan']) ?></div>
                                    <div class="ticket-status status-inprogress">
                                        In Progress
                                    </div>
                                </div>
                                
                                <div class="task-type-badge">
                                    <?php echo $ticket['task_type'] ?>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">Engineers</div>
                                    <div class="engineer-list">
                                        <?php foreach ($ticket['nama_engineer'] as $engineer): ?>
                                            <span class="engineer-tag">
                                                <i class="fas fa-user"></i> <?php echo $engineer ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                
                                <div class="ticket-dates">
                                    <div class="date-box">
                                        <div class="ticket-label">Start Date</div>
                                        <div class="ticket-value"><?php echo formatDate($ticket['tanggal_mulai']) ?></div>
                                    </div>
                                    <div class="date-box">
                                        <div class="ticket-label">End Date</div>
                                        <div class="ticket-value"><?php echo formatDate($ticket['tanggal_berakhir']) ?></div>
                                    </div>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">Description</div>
                                    <div class="ticket-value"><?php echo $ticket['deskripsi'] ?></div>
                                </div>
                                
                                <div class="inprogress-info">
                                    <i class="fas fa-spinner"></i> 
                                    In Progress since 
                                    <?php 
                                    if (isset($ticket['accepted_at']) && !empty($ticket['accepted_at'])) {
                                        echo formatDateTime($ticket['accepted_at']);
                                    } else {
                                        echo formatDateTime($ticket['updated_at']);
                                    }
                                    ?>
                                </div>
                                
                                <div class="ticket-actions">
                                    <a href="<?php echo '?edit=' . $ticket['id'] . (!empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '') . '&tab=' . $currentTab; ?>" class="action-btn btn-edit">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                    <button type="button" class="action-btn btn-complete" onclick="openCompletionModal('<?php echo $ticket['id'] ?>')">
                                        <i class="fas fa-check"></i> Complete
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-spinner"></i>
                        <h3>No In Progress Tickets</h3>
                        <p>You don't have any tickets in progress.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Completed Tickets Tab -->
            <div class="tab-content <?php echo $currentTab === 'completed' ? 'active' : '' ?>" id="completed-tab">
                <h3 class="form-title">
                    <i class="fas fa-clipboard-check"></i>
                    Completed Tickets (<?php echo $completedCount; ?>)
                </h3>
                
                <?php 
                $completedTickets = array_filter($tickets, function($ticket) {
                    return $ticket['status'] === 'completed';
                });
                
                if (count($completedTickets) > 0): 
                ?>
                    <div class="tickets-grid">
                        <?php 
                        foreach ($completedTickets as $ticket): 
                        ?>
                            <div class="ticket-card">
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan']) ?></div>
                                    <div class="ticket-status status-completed">
                                        Completed
                                    </div>
                                </div>
                                
                                <div class="task-type-badge">
                                    <?php echo $ticket['task_type'] ?>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">Engineers</div>
                                    <div class="engineer-list">
                                        <?php foreach ($ticket['nama_engineer'] as $engineer): ?>
                                            <span class="engineer-tag">
                                                <i class="fas fa-user"></i> <?php echo $engineer ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                
                                <div class="ticket-dates">
                                    <div class="date-box">
                                        <div class="ticket-label">Start Date</div>
                                        <div class="ticket-value"><?php echo formatDate($ticket['tanggal_mulai']) ?></div>
                                    </div>
                                    <div class="date-box">
                                        <div class="ticket-label">End Date</div>
                                        <div class="ticket-value"><?php echo formatDate($ticket['tanggal_berakhir']) ?></div>
                                    </div>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">Description</div>
                                    <div class="ticket-value"><?php echo $ticket['deskripsi'] ?></div>
                                </div>
                                
                                <?php if (!empty($ticket['completion_notes'])): ?>
                                <div class="completion-notes">
                                    <span class="notes-label">
                                        <i class="fas fa-sticky-note"></i> Completion Notes:
                                    </span>
                                    <div class="notes-content"><?php echo nl2br(htmlspecialchars($ticket['completion_notes'])) ?></div>
                                </div>
                                <?php endif; ?>
                                
                                <div class="completed-info">
                                    <i class="fas fa-clipboard-check"></i> 
                                    Completed on <?php echo formatDateTime($ticket['updated_at']) ?>
                                </div>
                                
                                <div class="ticket-actions">
                                    <a href="<?php echo '?edit=' . $ticket['id'] . (!empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '') . '&tab=' . $currentTab; ?>" class="action-btn btn-edit">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                    <a href="<?php echo '?delete=' . $ticket['id'] . (!empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '') . '&tab=' . $currentTab; ?>" class="action-btn btn-delete" onclick="return confirm('Are you sure you want to delete this ticket?')">
                                        <i class="fas fa-trash"></i> Delete
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-check"></i>
                        <h3>No Completed Tickets</h3>
                        <p>You haven't completed any tickets yet.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Rejected Tickets Tab -->
            <div class="tab-content <?php echo $currentTab === 'rejected' ? 'active' : '' ?>" id="rejected-tab">
                <h3 class="form-title">
                    <i class="fas fa-times-circle"></i>
                    Rejected Tickets (<?php echo $rejectedCount; ?>)
                </h3>
                
                <?php 
                $rejectedTickets = array_filter($tickets, function($ticket) {
                    return $ticket['status'] === 'rejected';
                });
                
                if (count($rejectedTickets) > 0): 
                ?>
                    <div class="tickets-grid">
                        <?php 
                        foreach ($rejectedTickets as $ticket): 
                        ?>
                            <div class="ticket-card">
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan']) ?></div>
                                    <div class="ticket-status status-rejected">
                                        Rejected
                                    </div>
                                </div>
                                
                                <div class="task-type-badge">
                                    <?php echo $ticket['task_type'] ?>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">Engineers</div>
                                    <div class="engineer-list">
                                        <?php foreach ($ticket['nama_engineer'] as $engineer): ?>
                                            <span class="engineer-tag">
                                                <i class="fas fa-user"></i> <?php echo $engineer ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                
                                <div class="ticket-dates">
                                    <div class="date-box">
                                        <div class="ticket-label">Start Date</div>
                                        <div class="ticket-value"><?php echo formatDate($ticket['tanggal_mulai']) ?></div>
                                    </div>
                                    <div class="date-box">
                                        <div class="ticket-label">End Date</div>
                                        <div class="ticket-value"><?php echo formatDate($ticket['tanggal_berakhir']) ?></div>
                                    </div>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">Description</div>
                                    <div class="ticket-value"><?php echo $ticket['deskripsi'] ?></div>
                                </div>
                                
                                <?php if (!empty($ticket['rejection_notes'])): ?>
                                <div class="rejection-notes">
                                    <span class="notes-label">
                                        <i class="fas fa-sticky-note"></i> Rejection Notes:
                                    </span>
                                    <div class="notes-content"><?php echo nl2br(htmlspecialchars($ticket['rejection_notes'])) ?></div>
                                    
                                    <?php if (!empty($ticket['rejection_file'])): ?>
                                    <div style="margin-top: 0.5rem;">
                                        <a href="uploads/rejections/<?php echo htmlspecialchars($ticket['rejection_file']) ?>" 
                                           target="_blank" 
                                           class="file-link">
                                            <i class="fas fa-paperclip"></i>
                                            View Rejection Evidence
                                        </a>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($ticket['rejected_by']) || !empty($ticket['rejected_at'])): ?>
                                <div class="rejected-info">
                                    <i class="fas fa-times-circle"></i> 
                                    Rejected by <?php echo $ticket['rejected_by'] ?? 'System' ?> on <?php echo formatDateTime($ticket['rejected_at'] ?? $ticket['updated_at']) ?>
                                </div>
                                <?php endif; ?>
                                
                                <div class="ticket-actions">
                                    <button type="button" class="action-btn btn-restore" onclick="openRestoreModal('<?php echo $ticket['id'] ?>')">
                                        <i class="fas fa-undo"></i> Restore Ticket
                                    </button>
                                    <a href="<?php echo '?delete=' . $ticket['id'] . (!empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '') . '&tab=' . $currentTab; ?>" class="action-btn btn-delete" onclick="return confirm('Are you sure you want to delete this ticket?')">
                                        <i class="fas fa-trash"></i> Delete
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-times-circle"></i>
                        <h3>No Rejected Tickets</h3>
                        <p>No tickets have been rejected.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Completion Notes Modal -->
    <div id="completionModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-check-circle"></i>
                    Complete Ticket
                </h3>
                <button type="button" class="close-modal">&times;</button>
            </div>
            <form method="POST" id="completionForm">
                <input type="hidden" name="ticket_id" id="complete_ticket_id">
                <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm); ?>">
                <input type="hidden" name="tab" value="<?php echo htmlspecialchars($currentTab); ?>">
                <div class="form-group">
                    <label class="form-label">Completion Notes</label>
                    <textarea name="completion_notes" class="form-control" rows="6" placeholder="Add notes about the completion, what was done, any issues encountered, final status, etc."></textarea>
                </div>
                <div class="form-actions">
                    <button type="submit" name="complete_ticket" class="btn btn-success">
                        <i class="fas fa-check"></i> Mark as Completed
                    </button>
                    <button type="button" id="cancelCompletion" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Restore Ticket Modal -->
    <div id="restoreModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-undo"></i>
                    Restore Ticket
                </h3>
                <button type="button" class="close-modal">&times;</button>
            </div>
            <form method="POST" id="restoreForm">
                <input type="hidden" name="ticket_id" id="restore_ticket_id">
                <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm); ?>">
                <input type="hidden" name="tab" value="<?php echo htmlspecialchars($currentTab); ?>">
                
                <div class="restore-status">
                    <label class="form-label" for="new_status">Restore Ticket to Status</label>
                    <select name="new_status" id="new_status" class="form-select">
                        <option value="active">Active</option>
                        <option value="inprogress">In Progress</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Restore Notes (Optional)</label>
                    <textarea name="restore_notes" class="form-control" rows="4" placeholder="Add notes about why this ticket is being restored..."></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="restore_ticket" class="btn btn-info">
                        <i class="fas fa-undo"></i> Restore Ticket
                    </button>
                    <button type="button" id="cancelRestore" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Cancel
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
        
        // Form validation
        document.getElementById('ticketForm').addEventListener('submit', function(e) {
            // Validate dates
            const startDate = new Date(document.querySelector('input[name="tanggal_mulai"]').value);
            const endDate = new Date(document.querySelector('input[name="tanggal_berakhir"]').value);
            
            if (endDate < startDate) {
                e.preventDefault();
                alert('End date cannot be before start date.');
                return;
            }
            
            // Validate engineer selection
            const selectedEngineers = getSelectedEngineers();
            if (selectedEngineers.length === 0) {
                e.preventDefault();
                alert('Please select at least one engineer.');
                return;
            }
            
            // Check for duplicates
            if (hasDuplicateEngineers(selectedEngineers)) {
                e.preventDefault();
                alert('Please select different engineers for each field.');
                return;
            }
        });
        
        // Tab functionality with URL parameter support
        document.addEventListener('DOMContentLoaded', function() {
            const tabs = document.querySelectorAll('.tab');
            const tabContents = document.querySelectorAll('.tab-content');
            
            // Check URL parameters untuk menentukan tab mana yang harus dibuka
            const urlParams = new URLSearchParams(window.location.search);
            const tabParam = urlParams.get('tab');
            
            // Tentukan tab target
            let targetTab = 'active';
            if (tabParam === 'inprogress') {
                targetTab = 'inprogress';
            } else if (tabParam === 'completed') {
                targetTab = 'completed';
            } else if (tabParam === 'rejected') {
                targetTab = 'rejected';
            }
            
            // Hapus class active dari semua tab dan konten
            tabs.forEach(t => t.classList.remove('active'));
            tabContents.forEach(c => c.classList.remove('active'));
            
            // Tambah class active ke tab dan konten target
            const targetTabElement = document.querySelector(`.tab[data-tab="${targetTab}"]`);
            const targetContentElement = document.getElementById(`${targetTab}-tab`);
            
            if (targetTabElement && targetContentElement) {
                targetTabElement.classList.add('active');
                targetContentElement.classList.add('active');
            }
            
            // Event listener untuk klik tab
            tabs.forEach(tab => {
                tab.addEventListener('click', function() {
                    const tabId = this.getAttribute('data-tab');
                    
                    // Update URL parameter
                    const searchTerm = '<?php echo addslashes($searchTerm); ?>';
                    let url = `?tab=${tabId}`;
                    if (searchTerm) {
                        url += `&search=${encodeURIComponent(searchTerm)}`;
                    }
                    
                    window.location.href = url;
                });
            });
            
            // Validate initial engineer selection
            validateEngineerSelection();
        });
        
        // Get selected engineers from dropdowns
        function getSelectedEngineers() {
            const selects = document.querySelectorAll('.engineer-select');
            const selected = [];
            selects.forEach(select => {
                if (select.value) {
                    selected.push(select.value);
                }
            });
            return selected;
        }
        
        // Check for duplicate engineers
        function hasDuplicateEngineers(engineers) {
            return new Set(engineers).size !== engineers.length;
        }
        
        // Validate engineer selection
        function validateEngineerSelection() {
            const selectedEngineers = getSelectedEngineers();
            const errorDiv = document.getElementById('engineer-error');
            const submitBtn = document.getElementById('submit-btn');
            
            if (selectedEngineers.length === 0) {
                errorDiv.textContent = 'Please select at least one engineer.';
                errorDiv.style.display = 'block';
                if (submitBtn) submitBtn.disabled = true;
            } else if (hasDuplicateEngineers(selectedEngineers)) {
                errorDiv.textContent = 'Please select different engineers for each field.';
                errorDiv.style.display = 'block';
                if (submitBtn) submitBtn.disabled = true;
            } else {
                errorDiv.style.display = 'none';
                if (submitBtn) submitBtn.disabled = false;
            }
            
            // Update dropdown options to prevent duplicates
            updateDropdownOptions();
        }
        
        // Update dropdown options to prevent selecting the same engineer twice
        function updateDropdownOptions() {
            const selects = document.querySelectorAll('.engineer-select');
            const selectedValues = getSelectedEngineers();
            
            selects.forEach(select => {
                const currentValue = select.value;
                const options = select.querySelectorAll('option');
                
                options.forEach(option => {
                    if (option.value === '') return; // Don't disable the empty option
                    
                    if (option.value !== currentValue && selectedValues.includes(option.value)) {
                        option.disabled = true;
                    } else {
                        option.disabled = false;
                    }
                });
            });
        }
        
        // Real-time date validation
        const startDateInput = document.querySelector('input[name="tanggal_mulai"]');
        const endDateInput = document.querySelector('input[name="tanggal_berakhir"]');
        
        if (startDateInput && endDateInput) {
            startDateInput.addEventListener('change', validateDates);
            endDateInput.addEventListener('change', validateDates);
        }
        
        function validateDates() {
            const startDate = new Date(startDateInput.value);
            const endDate = new Date(endDateInput.value);
            
            if (startDate && endDate && endDate < startDate) {
                endDateInput.setCustomValidity('End date cannot be before start date.');
            } else {
                endDateInput.setCustomValidity('');
            }
        }

        // Modal functionality
        const completionModal = document.getElementById('completionModal');
        const completionForm = document.getElementById('completionForm');
        const cancelCompletion = document.getElementById('cancelCompletion');
        const closeModalBtns = document.querySelectorAll('.close-modal');
        const restoreModal = document.getElementById('restoreModal');
        const restoreForm = document.getElementById('restoreForm');
        const cancelRestore = document.getElementById('cancelRestore');

        // Function to open completion modal
        function openCompletionModal(ticketId) {
            document.getElementById('complete_ticket_id').value = ticketId;
            completionModal.style.display = 'flex';
        }

        // Function to open restore modal
        function openRestoreModal(ticketId) {
            document.getElementById('restore_ticket_id').value = ticketId;
            restoreModal.style.display = 'flex';
        }

        // Function to close modals
        function closeModal(modalElement) {
            modalElement.style.display = 'none';
            // Reset form
            const form = modalElement.querySelector('form');
            if (form) form.reset();
        }

        // Event listeners for modals
        cancelCompletion.addEventListener('click', function() {
            closeModal(completionModal);
        });

        cancelRestore.addEventListener('click', function() {
            closeModal(restoreModal);
        });

        closeModalBtns.forEach(btn => {
            btn.addEventListener('click', function() {
                const modal = this.closest('.modal');
                if (modal) closeModal(modal);
            });
        });

        // Close modal when clicking outside the modal content
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    closeModal(this);
                }
            });
        });

        // Form submission for completion
        completionForm.addEventListener('submit', function(e) {
            const notes = document.querySelector('#completionForm textarea[name="completion_notes"]').value;
            if (!notes.trim()) {
                if (!confirm('You haven\'t added any completion notes. Are you sure you want to complete this ticket without notes?')) {
                    e.preventDefault();
                    return;
                }
            }
        });

        // Form submission for restore
        restoreForm.addEventListener('submit', function(e) {
            const status = document.querySelector('#new_status').value;
            if (!confirm(`Are you sure you want to restore this ticket to ${status} status?`)) {
                e.preventDefault();
                return;
            }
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
    </script>
</body>
</html>