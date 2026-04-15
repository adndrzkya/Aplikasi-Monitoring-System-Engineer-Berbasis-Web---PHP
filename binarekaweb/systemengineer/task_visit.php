<?php
session_start();

// Set timezone to Indonesia
date_default_timezone_set('Asia/Jakarta');

// Include database connection
require 'C:/xampp/htdocs/binarekaweb/koneksi.php';

// Get search parameter
$searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';
$activeTab = isset($_GET['tab']) ? $_GET['tab'] : 'active';

// Function to format datetime consistently
function formatDateTime($timestamp) {
    return date('M d, Y \a\t H:i', strtotime($timestamp));
}

function formatDate($timestamp) {
    return date('M d, Y', strtotime($timestamp));
}

// Initialize session data for engineers
if (!isset($_SESSION['visit_engineer_list'])) {
    $_SESSION['visit_engineer_list'] = [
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

// Initialize session for tracking accepted tickets
if (!isset($_SESSION['accepted_visit_tickets'])) {
    $_SESSION['accepted_visit_tickets'] = [];
}

if (!isset($_SESSION['completed_visit_tickets'])) {
    $_SESSION['completed_visit_tickets'] = [];
}

if (!isset($_SESSION['rejected_visit_tickets'])) {
    $_SESSION['rejected_visit_tickets'] = [];
}

// Function to check if column exists in table
function columnExists($conn, $table, $column) {
    $result = $conn->query("SHOW COLUMNS FROM $table LIKE '$column'");
    return $result->num_rows > 0;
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

// Check and add completion_notes column if not exists
function checkAndAddCompletionNotesColumn($conn) {
    if (!columnExists($conn, 'visit', 'completion_notes')) {
        $alterQuery = "ALTER TABLE visit ADD COLUMN completion_notes TEXT AFTER status";
        if ($conn->query($alterQuery)) {
            error_log("Added completion_notes column to visit table");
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
            if ($conn->query($alterQuery)) {
                error_log("Added column $column to mgvisit table");
            } else {
                error_log("Error adding column $column: " . $conn->error);
            }
        }
    }
}

// Panggil fungsi ini setelah koneksi database
checkAndAddCompletionNotesColumn($conn);
checkAndAddRejectionColumns($conn);
checkAndAddMgVisitColumns($conn);

// Function untuk sinkronisasi ke mgvisit table
function syncToMgVisit($conn, $ticketId, $status, $additionalData = []) {
    error_log("=== START SYNC TO MGVISIT ===");
    error_log("Syncing ticket $ticketId to mgvisit with status: $status");
    
    // Check if ticket exists in mgvisit
    $checkQuery = "SELECT id FROM mgvisit WHERE id = ?";
    $checkStmt = $conn->prepare($checkQuery);
    $checkStmt->bind_param("s", $ticketId);
    $checkStmt->execute();
    $result = $checkStmt->get_result();
    
    $currentTime = date('Y-m-d H:i:s');
    
    if ($result->num_rows === 0) {
        error_log("Ticket $ticketId not found in mgvisit, inserting new record");
        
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
            
            // Set values for the insert
            $acceptedAt = ($status == 'inprogress') ? $currentTime : null;
            $acceptedBy = ($status == 'inprogress') ? 'Engineer System' : null;
            $taskType = $ticketData['task_type'] ?? 'General Task';
            $createdAt = $ticketData['created_at'] ?? $currentTime;
            $updatedAt = $currentTime;
            
            // Untuk ticket baru, monitoring_status null
            $monitoringStatus = null;
            
            // Handle rejection data
            $rejectionNotes = $additionalData['rejection_notes'] ?? null;
            $rejectionFile = $additionalData['rejection_file'] ?? null;
            $rejectedBy = ($status == 'rejected') ? 'Engineer System' : null;
            $rejectedAt = ($status == 'rejected') ? $currentTime : null;
            
            // Handle nama_engineer field
            $namaEngineer = $ticketData['nama_engineer'];
            if (is_array($namaEngineer)) {
                $namaEngineer = json_encode($namaEngineer);
            } elseif (empty($namaEngineer)) {
                $namaEngineer = '[]';
            } else {
                // Jika string, coba decode dulu untuk memastikan formatnya benar
                $decoded = json_decode($namaEngineer, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $namaEngineer = json_encode($decoded);
                } else {
                    $namaEngineer = json_encode([$namaEngineer]);
                }
            }
            
            error_log("Inserting ticket data to mgvisit:");
            error_log("ID: " . $ticketData['id']);
            error_log("Company: " . $ticketData['nama_perusahaan']);
            error_log("Engineer: " . $namaEngineer);
            error_log("Status: " . $status);
            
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
            
            if ($insertStmt->execute()) {
                error_log("✅ Successfully inserted ticket $ticketId to mgvisit");
            } else {
                error_log("❌ Error inserting to mgvisit: " . $insertStmt->error);
            }
            
            $insertStmt->close();
        } else {
            error_log("❌ Ticket $ticketId not found in visit table");
        }
        $visitStmt->close();
    } else {
        error_log("Ticket $ticketId already exists in mgvisit, updating record");
        
        if ($status == 'rejected') {
            // Update with rejection data
            $updateQuery = "UPDATE mgvisit SET 
                           status = ?, 
                           rejection_notes = ?, 
                           rejection_file = ?, 
                           rejected_by = 'Engineer System', 
                           rejected_at = NOW(), 
                           updated_at = NOW() 
                           WHERE id = ?";
            
            $updateStmt = $conn->prepare($updateQuery);
            $rejectionNotes = $additionalData['rejection_notes'] ?? '';
            $rejectionFile = $additionalData['rejection_file'] ?? '';
            $updateStmt->bind_param("ssss", $status, $rejectionNotes, $rejectionFile, $ticketId);
        } elseif ($status == 'inprogress') {
            $updateQuery = "UPDATE mgvisit SET 
                           status = ?, 
                           accepted_at = NOW(), 
                           accepted_by = 'Engineer System', 
                           updated_at = NOW(),
                           monitoring_status = NULL 
                           WHERE id = ?";
            $updateStmt = $conn->prepare($updateQuery);
            $updateStmt->bind_param("ss", $status, $ticketId);
        } else {
            $updateQuery = "UPDATE mgvisit SET 
                           status = ?, 
                           updated_at = NOW() 
                           WHERE id = ?";
            $updateStmt = $conn->prepare($updateQuery);
            $updateStmt->bind_param("ss", $status, $ticketId);
        }
        
        if ($updateStmt->execute()) {
            error_log("✅ Successfully updated ticket $ticketId in mgvisit to status: $status");
        } else {
            error_log("❌ Error updating mgvisit: " . $updateStmt->error);
        }
        
        $updateStmt->close();
    }
    
    $checkStmt->close();
    error_log("=== END SYNC TO MGVISIT ===");
    return true;
}

// Function to get visit tickets from database with search
function getVisitTickets($conn, $status = null, $searchTerm = '') {
    $query = "SELECT *, completion_notes, rejection_notes, rejection_file, rejected_by, rejected_at FROM visit WHERE 1=1";
    
    if ($status) {
        $query .= " AND status = ?";
    }
    
    if (!empty($searchTerm)) {
        $searchTerm = "%" . $conn->real_escape_string($searchTerm) . "%";
        $query .= " AND (nama_perusahaan LIKE ? OR deskripsi LIKE ? OR task_type LIKE ? OR nama_engineer LIKE ?)";
    }
    
    $query .= " ORDER BY 
              CASE status 
                WHEN 'active' THEN 1 
                WHEN 'inprogress' THEN 2 
                WHEN 'rejected' THEN 3
                WHEN 'completed' THEN 4 
              END, created_at DESC";
    
    $stmt = null;
    $result = null;
    
    if (!empty($searchTerm)) {
        if ($status) {
            $stmt = $conn->prepare($query);
            if ($stmt) {
                $stmt->bind_param("sssss", $status, $searchTerm, $searchTerm, $searchTerm, $searchTerm);
                $stmt->execute();
                $result = $stmt->get_result();
            }
        } else {
            $stmt = $conn->prepare($query);
            if ($stmt) {
                $stmt->bind_param("ssss", $searchTerm, $searchTerm, $searchTerm, $searchTerm);
                $stmt->execute();
                $result = $stmt->get_result();
            }
        }
    } else {
        if ($status) {
            $stmt = $conn->prepare($query);
            if ($stmt) {
                $stmt->bind_param("s", $status);
                $stmt->execute();
                $result = $stmt->get_result();
            }
        } else {
            $result = $conn->query($query);
        }
    }
    
    $tickets = [];
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            // Handle nama_engineer field
            $namaEngineer = $row['nama_engineer'];
            
            if (is_string($namaEngineer)) {
                $decoded = json_decode($namaEngineer, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $row['nama_engineer'] = $decoded;
                } else {
                    $row['nama_engineer'] = [$namaEngineer];
                }
            } elseif (!is_array($namaEngineer)) {
                $row['nama_engineer'] = [];
            }
            
            $tickets[] = $row;
        }
    }
    
    if ($stmt) {
        $stmt->close();
    }
    
    return $tickets;
}

// Function to check if ticket is ending soon
function isTicketEndingSoon($ticket) {
    $endDate = strtotime($ticket['tanggal_berakhir']);
    $currentTime = time();
    
    if ($endDate < $currentTime) {
        return false;
    }
    
    $startDate = strtotime($ticket['tanggal_mulai']);
    $durationDays = ceil(($endDate - $startDate) / (60 * 60 * 24));
    
    if ($durationDays >= 4) {
        $hoursRemaining = ($endDate - $currentTime) / (60 * 60);
        return $hoursRemaining <= 24;
    }
    
    return false;
}

// Get all tickets for counting
$allTickets = getVisitTickets($conn, null, $searchTerm);

// Get filtered tickets based on current tab
$displayTickets = [
    'active' => [],
    'inprogress' => [],
    'completed' => [],
    'rejected' => []
];

$activeCount = 0;
$inprogressCount = 0;
$completedCount = 0;
$rejectedCount = 0;

// Handle different tabs
switch($activeTab) {
    case 'active':
        $displayTickets['active'] = getVisitTickets($conn, 'active', $searchTerm);
        $displayTickets['active'] = array_filter($displayTickets['active'], function($ticket) {
            return !isset($_SESSION['accepted_visit_tickets'][$ticket['id']]) && 
                   !isset($_SESSION['rejected_visit_tickets'][$ticket['id']]);
        });
        $activeCount = count($displayTickets['active']);
        $inprogressCount = count(getVisitTickets($conn, 'inprogress', $searchTerm));
        $completedCount = count(getVisitTickets($conn, 'completed', $searchTerm));
        $rejectedCount = count(getVisitTickets($conn, 'rejected', $searchTerm));
        break;
        
    case 'inprogress':
        $dbInprogressTickets = getVisitTickets($conn, 'inprogress', $searchTerm);
        
        // Filter tickets from session
        $sessionInprogressTickets = [];
        foreach ($_SESSION['accepted_visit_tickets'] as $ticketId => $sessionTicket) {
            $originalTicket = null;
            foreach ($dbInprogressTickets as $ticket) {
                if ($ticket['id'] == $ticketId) {
                    $originalTicket = $ticket;
                    break;
                }
            }
            
            if ($originalTicket) {
                $inProgressTicket = array_merge($originalTicket, [
                    'accepted_at' => $sessionTicket['accepted_at'],
                    'accepted_by' => $sessionTicket['accepted_by'],
                    'status' => 'inprogress'
                ]);
                $sessionInprogressTickets[] = $inProgressTicket;
            }
        }
        
        // Get tickets from database that are inprogress but not in session
        $dbOnlyInprogress = array_filter($dbInprogressTickets, function($ticket) {
            return !isset($_SESSION['accepted_visit_tickets'][$ticket['id']]);
        });
        
        $displayTickets['inprogress'] = array_merge($sessionInprogressTickets, $dbOnlyInprogress);
        $inprogressCount = count($displayTickets['inprogress']);
        $activeCount = count(getVisitTickets($conn, 'active', $searchTerm));
        $completedCount = count(getVisitTickets($conn, 'completed', $searchTerm));
        $rejectedCount = count(getVisitTickets($conn, 'rejected', $searchTerm));
        break;
        
    case 'completed':
        $dbCompletedTickets = getVisitTickets($conn, 'completed', $searchTerm);
        
        // Filter tickets from session
        $sessionCompletedTickets = [];
        foreach ($_SESSION['completed_visit_tickets'] as $ticketId => $sessionTicket) {
            $originalTicket = null;
            foreach ($dbCompletedTickets as $ticket) {
                if ($ticket['id'] == $ticketId) {
                    $originalTicket = $ticket;
                    break;
                }
            }
            
            if ($originalTicket) {
                $completedTicket = array_merge($originalTicket, [
                    'completed_at' => $sessionTicket['completed_at'] ?? $sessionTicket['accepted_at'],
                    'completion_notes' => $sessionTicket['completion_notes'] ?? '',
                    'status' => 'completed'
                ]);
                $sessionCompletedTickets[] = $completedTicket;
            }
        }
        
        // Get tickets from database that are completed but not in session
        $dbOnlyCompleted = array_filter($dbCompletedTickets, function($ticket) {
            return !isset($_SESSION['completed_visit_tickets'][$ticket['id']]);
        });
        
        $displayTickets['completed'] = array_merge($sessionCompletedTickets, $dbOnlyCompleted);
        $completedCount = count($displayTickets['completed']);
        $activeCount = count(getVisitTickets($conn, 'active', $searchTerm));
        $inprogressCount = count(getVisitTickets($conn, 'inprogress', $searchTerm));
        $rejectedCount = count(getVisitTickets($conn, 'rejected', $searchTerm));
        break;
        
    case 'rejected':
        $dbRejectedTickets = getVisitTickets($conn, 'rejected', $searchTerm);
        
        // Filter tickets from session
        $sessionRejectedTickets = [];
        foreach ($_SESSION['rejected_visit_tickets'] as $ticketId => $sessionTicket) {
            $originalTicket = null;
            foreach ($dbRejectedTickets as $ticket) {
                if ($ticket['id'] == $ticketId) {
                    $originalTicket = $ticket;
                    break;
                }
            }
            
            if ($originalTicket) {
                $rejectedTicket = array_merge($originalTicket, [
                    'rejected_at' => $sessionTicket['rejected_at'],
                    'rejected_by' => $sessionTicket['rejected_by'],
                    'rejection_notes' => $sessionTicket['rejection_notes'] ?? '',
                    'rejection_file' => $sessionTicket['rejection_file'] ?? '',
                    'status' => 'rejected'
                ]);
                $sessionRejectedTickets[] = $rejectedTicket;
            }
        }
        
        // Get tickets from database that are rejected but not in session
        $dbOnlyRejected = array_filter($dbRejectedTickets, function($ticket) {
            return !isset($_SESSION['rejected_visit_tickets'][$ticket['id']]);
        });
        
        $displayTickets['rejected'] = array_merge($sessionRejectedTickets, $dbOnlyRejected);
        $rejectedCount = count($displayTickets['rejected']);
        $activeCount = count(getVisitTickets($conn, 'active', $searchTerm));
        $inprogressCount = count(getVisitTickets($conn, 'inprogress', $searchTerm));
        $completedCount = count(getVisitTickets($conn, 'completed', $searchTerm));
        break;
        
    default:
        $displayTickets['active'] = getVisitTickets($conn, 'active', $searchTerm);
        $displayTickets['active'] = array_filter($displayTickets['active'], function($ticket) {
            return !isset($_SESSION['accepted_visit_tickets'][$ticket['id']]) && 
                   !isset($_SESSION['rejected_visit_tickets'][$ticket['id']]);
        });
        $activeCount = count($displayTickets['active']);
        $inprogressCount = count(getVisitTickets($conn, 'inprogress', $searchTerm));
        $completedCount = count(getVisitTickets($conn, 'completed', $searchTerm));
        $rejectedCount = count(getVisitTickets($conn, 'rejected', $searchTerm));
        break;
}

// Get engineers list
$engineers = $_SESSION['visit_engineer_list'] ?? [];

// Check if there's a recently accepted ticket for highlighting
$recentlyAccepted = isset($_GET['accepted']) ? $_GET['accepted'] : null;
$recentlyRejected = isset($_GET['rejected']) ? $_GET['rejected'] : null;

// Handle accept ticket using session
if (isset($_POST['accept_ticket'])) {
    $ticketId = $_POST['ticket_id'];
    
    // Find the ticket in active tickets
    $ticketToAccept = null;
    $activeTickets = getVisitTickets($conn, 'active', '');
    foreach ($activeTickets as $ticket) {
        if ($ticket['id'] == $ticketId) {
            $ticketToAccept = $ticket;
            break;
        }
    }
    
    if ($ticketToAccept) {
        // Remove from rejected tickets if exists
        if (isset($_SESSION['rejected_visit_tickets'][$ticketId])) {
            unset($_SESSION['rejected_visit_tickets'][$ticketId]);
        }
        
        // Add to accepted tickets in session
        $_SESSION['accepted_visit_tickets'][$ticketId] = [
            'ticket_data' => $ticketToAccept,
            'accepted_at' => date('Y-m-d H:i:s'),
            'accepted_by' => 'Engineer System'
        ];
        
        // Update database status to inprogress
        $query = "UPDATE visit SET status = 'inprogress', accepted_at = NOW(), accepted_by = 'Engineer System', updated_at = NOW() WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $ticketId);
        $stmt->execute();
        $stmt->close();
        
        // Sync to mgvisit table
        syncToMgVisit($conn, $ticketId, 'inprogress');
        
        $_SESSION['message'] = [
            'type' => 'success',
            'text' => 'Ticket accepted successfully! It will now appear in your In Progress tasks and Monitoring Visit.'
        ];
        
        // Redirect to inprogress tab with search parameter
        $redirectUrl = 'task_visit.php?tab=inprogress&accepted=' . $ticketId;
        if (!empty($searchTerm)) {
            $redirectUrl .= '&search=' . urlencode($searchTerm);
        }
        header('Location: ' . $redirectUrl);
        exit;
    } else {
        $_SESSION['message'] = [
            'type' => 'warning',
            'text' => 'Ticket could not be accepted. It may have already been accepted or does not exist.'
        ];
    }
}

// Handle reject ticket
if (isset($_POST['reject_ticket'])) {
    $ticketId = $_POST['ticket_id'];
    $rejectionNotes = $_POST['rejection_notes'] ?? '';
    
    // Handle file upload
    $rejectionFile = '';
    if (isset($_FILES['rejection_file']) && $_FILES['rejection_file']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = 'uploads/rejections/';
        
        // Create directory if not exists
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $fileName = time() . '_' . basename($_FILES['rejection_file']['name']);
        $uploadFile = $uploadDir . $fileName;
        
        if (move_uploaded_file($_FILES['rejection_file']['tmp_name'], $uploadFile)) {
            $rejectionFile = $fileName;
        }
    }
    
    // Find the ticket in active tickets
    $ticketToReject = null;
    $activeTickets = getVisitTickets($conn, 'active', '');
    foreach ($activeTickets as $ticket) {
        if ($ticket['id'] == $ticketId) {
            $ticketToReject = $ticket;
            break;
        }
    }
    
    if ($ticketToReject) {
        // Remove from accepted tickets if exists
        if (isset($_SESSION['accepted_visit_tickets'][$ticketId])) {
            unset($_SESSION['accepted_visit_tickets'][$ticketId]);
        }
        
        // Add to rejected tickets in session
        $_SESSION['rejected_visit_tickets'][$ticketId] = [
            'ticket_data' => $ticketToReject,
            'rejected_at' => date('Y-m-d H:i:s'),
            'rejected_by' => 'Engineer System',
            'rejection_notes' => $rejectionNotes,
            'rejection_file' => $rejectionFile
        ];
        
        // Update database status to rejected
        $query = "UPDATE visit SET status = 'rejected', rejection_notes = ?, rejection_file = ?, rejected_by = 'Engineer System', rejected_at = NOW(), updated_at = NOW() WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("sss", $rejectionNotes, $rejectionFile, $ticketId);
        $stmt->execute();
        $stmt->close();
        
        // Sync to mgvisit table with rejection data
        syncToMgVisit($conn, $ticketId, 'rejected', [
            'rejection_notes' => $rejectionNotes,
            'rejection_file' => $rejectionFile
        ]);
        
        $_SESSION['message'] = [
            'type' => 'warning',
            'text' => 'Ticket rejected successfully! It will now appear in the Rejected tab.'
        ];
        
        // Redirect to rejected tab with search parameter
        $redirectUrl = 'task_visit.php?tab=rejected&rejected=' . $ticketId;
        if (!empty($searchTerm)) {
            $redirectUrl .= '&search=' . urlencode($searchTerm);
        }
        header('Location: ' . $redirectUrl);
        exit;
    } else {
        $_SESSION['message'] = [
            'type' => 'warning',
            'text' => 'Ticket could not be rejected. It may have already been rejected or does not exist.'
        ];
    }
}

// Handle complete ticket
if (isset($_POST['complete_ticket'])) {
    $ticketId = $_POST['ticket_id'];
    $completionNotes = $_POST['completion_notes'] ?? '';
    
    // Check if ticket is in accepted tickets
    if (isset($_SESSION['accepted_visit_tickets'][$ticketId])) {
        // Move to completed tickets
        $_SESSION['completed_visit_tickets'][$ticketId] = $_SESSION['accepted_visit_tickets'][$ticketId];
        $_SESSION['completed_visit_tickets'][$ticketId]['completed_at'] = date('Y-m-d H:i:s');
        $_SESSION['completed_visit_tickets'][$ticketId]['completion_notes'] = $completionNotes;
        
        // Remove from accepted tickets
        unset($_SESSION['accepted_visit_tickets'][$ticketId]);
        
        // Update database
        $query = "UPDATE visit SET status = 'completed', completion_notes = ?, updated_at = NOW() WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ss", $completionNotes, $ticketId);
        $stmt->execute();
        $stmt->close();
        
        // Sync to mgvisit
        syncToMgVisit($conn, $ticketId, 'completed');
        
        $_SESSION['message'] = [
            'type' => 'success',
            'text' => 'Ticket marked as completed successfully!'
        ];
        
        // Redirect to completed tab with search parameter
        $redirectUrl = 'task_visit.php?tab=completed';
        if (!empty($searchTerm)) {
            $redirectUrl .= '&search=' . urlencode($searchTerm);
        }
        header('Location: ' . $redirectUrl);
        exit;
    } else {
        $_SESSION['message'] = [
            'type' => 'warning',
            'text' => 'Ticket could not be completed. It may not be in your In Progress tasks.'
        ];
    }
}

// Debug info
error_log("Active tickets: " . count($displayTickets['active']));
error_log("Inprogress tickets: " . count($displayTickets['inprogress']));
error_log("Completed tickets: " . count($displayTickets['completed']));
error_log("Rejected tickets: " . count($displayTickets['rejected']));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Task Visit - Engineer View</title>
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
            --light: #f8f9fa;
            --dark: #212529;
            --success-bg: #d1fae5;
            --success-text: #065f46;
            --info-bg: #dbeafe;
            --info-text: #1e40af;
            --warning-bg: #fef3c7;
            --warning-text: #92400e;
            --danger-bg: #fecaca;
            --danger-text: #991b1b;
            --inprogress-bg: #ede9fe;
            --inprogress-text: #6d28d9;
            --rejected-bg: #fee2e2;
            --rejected-text: #991b1b;
            --gray: #6B7280;
            --gray-light: #E5E7EB;
            --gray-lighter: #F3F4F6;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f5f7fb;
            color: #333;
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

        .header-title i {
            font-size: 1.5rem;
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
            margin-bottom: 2rem;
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

        .tickets-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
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

        .ticket-card.recently-accepted {
            border: 2px solid var(--secondary);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
            animation: pulse 2s infinite;
        }

        .ticket-card.recently-rejected {
            border: 2px solid var(--rejected);
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.2);
            animation: pulse-rejected 2s infinite;
        }

        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        @keyframes pulse-rejected {
            0% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(220, 38, 38, 0); }
            100% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0); }
        }

        .expired-notice, .ending-notice {
            position: absolute;
            top: 0;
            right: 0;
            padding: 0.5rem 0.75rem;
            border-bottom-left-radius: 8px;
            font-size: 0.75rem;
            font-weight: 600;
            z-index: 2;
        }

        .expired-notice {
            background-color: var(--danger);
            color: white;
        }

        .ending-notice {
            background-color: var(--warning);
            color: white;
        }

        .ticket-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1rem;
        }

        .ticket-company {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--dark);
            flex: 1;
            margin-right: 1rem;
        }

        .ticket-status {
            padding: 0.375rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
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
            color: #6b7280;
            margin-bottom: 0.25rem;
            font-weight: 500;
        }

        .ticket-value {
            font-size: 1rem;
            color: var(--dark);
            font-weight: 500;
            word-wrap: break-word;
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
            padding: 3rem 1rem;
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

        .ticket-actions {
            display: flex;
            gap: 0.75rem;
            margin-top: auto;
            border-top: 1px solid var(--gray-light);
            padding-top: 1rem;
            flex-wrap: wrap;
        }

        .action-btn {
            flex: 1;
            min-width: 120px;
            padding: 0.75rem 1rem;
            border-radius: 8px;
            font-size: 0.875rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            text-decoration: none;
            font-family: 'Poppins', sans-serif;
            border: none;
            font-weight: 600;
            text-align: center;
        }

        .btn-accept {
            background-color: var(--secondary);
            color: white;
        }
        
        .btn-accept:hover {
            background-color: #059669;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(16, 185, 129, 0.3);
        }

        .btn-reject {
            background-color: var(--warning);
            color: white;
        }
        
        .btn-reject:hover {
            background-color: #D97706;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(245, 158, 11, 0.3);
        }

        .btn-complete {
            background-color: var(--info);
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-size: 0.875rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            text-decoration: none;
            font-family: 'Poppins', sans-serif;
            width: 100%;
            font-weight: 600;
            margin-top: 1rem;
        }
        
        .btn-complete:hover {
            background-color: #2563EB;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(37, 99, 235, 0.3);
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

        .nav-buttons {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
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

        .btn-primary {
            background-color: var(--primary);
            color: white;
        }

        .btn-primary:hover {
            background-color: var(--primary-dark);
        }

        .btn-secondary {
            background-color: var(--info);
            color: white;
        }

        .btn-secondary:hover {
            background-color: #2563EB;
        }

        .btn-success {
            background-color: var(--success);
            color: white;
        }

        .btn-success:hover {
            background-color: #059669;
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

        /* Notes Styles */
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
            font-size: 0.875rem;
        }
        
        .completion-notes .notes-label {
            color: var(--success-text);
        }
        
        .rejection-notes .notes-label {
            color: var(--rejected-text);
        }

        .notes-content {
            line-height: 1.5;
            font-size: 0.875rem;
        }
        
        .completion-notes .notes-content {
            color: var(--success-text);
        }
        
        .rejection-notes .notes-content {
            color: var(--rejected-text);
        }

        /* File Download Link */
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
        }

        .file-link:hover {
            background-color: var(--info-bg);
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
            padding: 1rem;
        }

        .modal-content {
            background: white;
            padding: 2rem;
            border-radius: 12px;
            width: 100%;
            max-width: 500px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
            max-height: 90vh;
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

        .modal-form-group {
            margin-bottom: 1.5rem;
        }

        .modal-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: var(--dark);
        }

        .modal-textarea {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid var(--gray-light);
            border-radius: 8px;
            font-family: 'Poppins', sans-serif;
            resize: vertical;
            min-height: 120px;
        }

        .modal-textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.15);
        }

        .file-input {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid var(--gray-light);
            border-radius: 8px;
            background: white;
        }

        .file-input:focus {
            outline: none;
            border-color: var(--primary);
        }

        .file-info {
            font-size: 0.875rem;
            color: var(--gray);
            margin-top: 0.5rem;
        }

        .modal-actions {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }

        .modal-btn {
            flex: 1;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            border: none;
            transition: all 0.3s ease;
        }

        .modal-btn-primary {
            background-color: var(--warning);
            color: white;
        }

        .modal-btn-primary:hover {
            background-color: #D97706;
        }

        .modal-btn-secondary {
            background-color: var(--gray-light);
            color: var(--dark);
        }

        .modal-btn-secondary:hover {
            background-color: var(--gray);
            color: white;
        }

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
            }
            
            .tabs {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .tab {
                min-width: auto;
            }
            
            .ticket-dates {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .ticket-actions {
                flex-direction: column;
            }
            
            .action-btn {
                min-width: 100%;
            }
            
            .modal-content {
                padding: 1.5rem;
            }
            
            .modal-actions {
                flex-direction: column;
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
                    <i class="fas fa-tasks"></i>
                    Task Visit - Engineer View
                </h1>
                <div class="search-container">
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <form method="GET" id="searchForm" style="display: contents;">
                            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab); ?>">
                            <input type="text" name="search" 
                                   placeholder="Search tickets by company name, description, or task type..." 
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

        <!-- Content -->
        <div class="content">
            <!-- Flash Message -->
            <?php if (isset($_SESSION['message'])): ?>
                <div class="alert alert-<?php echo $_SESSION['message']['type'] ?>">
                    <i class="fas <?php 
                        if ($_SESSION['message']['type'] === 'success') echo 'fa-check-circle';
                        elseif ($_SESSION['message']['type'] === 'danger') echo 'fa-exclamation-circle';
                        elseif ($_SESSION['message']['type'] === 'warning') echo 'fa-exclamation-triangle';
                        else echo 'fa-info-circle';
                    ?>"></i>
                    <div><?php echo htmlspecialchars($_SESSION['message']['text']) ?></div>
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
                            Found <?php echo count($allTickets); ?> total ticket(s) 
                            (<?php echo $activeCount; ?> active, <?php echo $inprogressCount; ?> in progress, <?php echo $completedCount; ?> completed, <?php echo $rejectedCount; ?> rejected)
                        </small>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Information Note -->
            <div class="info-note">
                <i class="fas fa-info-circle"></i>
                <strong>Engineer Access Only:</strong> You can accept or reject tickets. Only Project Managers can mark tickets as completed.
            </div>

            <!-- Tabs -->
            <div class="tabs">
                <div class="tab <?php echo $activeTab === 'active' ? 'active' : '' ?>" data-tab="active">
                    <i class="fas fa-ticket-alt"></i> Active Tickets 
                    <span class="tabs-count"><?php echo $activeCount; ?></span>
                </div>
                <div class="tab <?php echo $activeTab === 'inprogress' ? 'active' : '' ?>" data-tab="inprogress">
                    <i class="fas fa-spinner"></i> My In Progress Tickets 
                    <span class="tabs-count"><?php echo $inprogressCount; ?></span>
                </div>
                <div class="tab <?php echo $activeTab === 'completed' ? 'active' : '' ?>" data-tab="completed">
                    <i class="fas fa-clipboard-check"></i> Completed Tickets 
                    <span class="tabs-count"><?php echo $completedCount; ?></span>
                </div>
                <div class="tab <?php echo $activeTab === 'rejected' ? 'active' : '' ?>" data-tab="rejected">
                    <i class="fas fa-times-circle"></i> Rejected Tickets 
                    <span class="tabs-count"><?php echo $rejectedCount; ?></span>
                </div>
            </div>

            <!-- Active Tickets Tab -->
            <div class="tab-content <?php echo $activeTab === 'active' ? 'active' : '' ?>" id="active-tab">
                <h3 class="form-title">
                    <i class="fas fa-ticket-alt"></i>
                    Available Tickets (<?php echo $activeCount; ?>)
                </h3>
                
                <?php if ($activeCount > 0): ?>
                    <div class="tickets-grid">
                        <?php foreach ($displayTickets['active'] as $ticket): 
                            $isExpired = strtotime($ticket['tanggal_berakhir']) < time();
                            $isEndingSoon = isTicketEndingSoon($ticket);
                        ?>
                            <div class="ticket-card">
                                <?php if ($isExpired): ?>
                                    <div class="expired-notice" title="Ticket has expired!">
                                        <i class="fas fa-exclamation-triangle"></i> Expired
                                    </div>
                                <?php elseif ($isEndingSoon): ?>
                                    <div class="ending-notice" title="Ticket ending soon!">
                                        <i class="fas fa-clock"></i> Ending Soon
                                    </div>
                                <?php endif; ?>
                                
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan'] ?? 'Unknown Company') ?></div>
                                    <div class="ticket-status <?php echo $isExpired ? 'status-expired' : ($isEndingSoon ? 'status-ending' : 'status-active') ?>">
                                        <?php echo $isExpired ? 'Expired' : ($isEndingSoon ? 'Ending Soon' : 'Active') ?>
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
                                        if (is_array($ticket['nama_engineer']) && !empty($ticket['nama_engineer'])) {
                                            foreach ($ticket['nama_engineer'] as $engineer): 
                                                if (!empty($engineer)):
                                        ?>
                                            <span class="engineer-tag">
                                                <i class="fas fa-user"></i> <?php echo htmlspecialchars($engineer) ?>
                                            </span>
                                        <?php 
                                                endif;
                                            endforeach;
                                        } else {
                                            echo '<span class="engineer-tag"><i class="fas fa-user"></i> ' . htmlspecialchars($ticket['nama_engineer'] ?? 'No Engineer') . '</span>';
                                        }
                                        ?>
                                    </div>
                                </div>
                                
                                <div class="ticket-dates">
                                    <div class="date-box">
                                        <div class="ticket-label">
                                            <i class="fas fa-play-circle"></i> Start Date
                                        </div>
                                        <div class="ticket-value"><?php echo !empty($ticket['tanggal_mulai']) ? formatDate($ticket['tanggal_mulai']) : 'Not set' ?></div>
                                    </div>
                                    <div class="date-box">
                                        <div class="ticket-label">
                                            <i class="fas fa-flag-checkered"></i> End Date
                                        </div>
                                        <div class="ticket-value"><?php echo !empty($ticket['tanggal_berakhir']) ? formatDate($ticket['tanggal_berakhir']) : 'Not set' ?></div>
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
                                        <i class="fas fa-calendar-plus"></i> Created
                                    </div>
                                    <div class="ticket-value"><?php echo !empty($ticket['created_at']) ? formatDateTime($ticket['created_at']) : 'Unknown' ?></div>
                                </div>
                                
                                <!-- Ticket Actions -->
                                <div class="ticket-actions">
                                    <!-- Form untuk menerima ticket -->
                                    <form method="POST" class="accept-form" style="flex: 1;">
                                        <input type="hidden" name="ticket_id" value="<?php echo htmlspecialchars($ticket['id']) ?>">
                                        <?php if (!empty($searchTerm)): ?>
                                            <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm) ?>">
                                        <?php endif; ?>
                                        <?php if (!empty($activeTab)): ?>
                                            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab) ?>">
                                        <?php endif; ?>
                                        <button type="submit" name="accept_ticket" class="action-btn btn-accept">
                                            <i class="fas fa-check-circle"></i> Accept
                                        </button>
                                    </form>
                                    
                                    <!-- Button untuk menolak ticket -->
                                    <button type="button" class="action-btn btn-reject" onclick="openRejectionModal('<?php echo htmlspecialchars($ticket['id']) ?>')">
                                        <i class="fas fa-times-circle"></i> Reject
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-ticket-alt"></i>
                        <h3>No Active Tickets</h3>
                        <p><?php echo !empty($searchTerm) ? 'No active tickets found matching your search criteria.' : 'There are no active visit tickets available at the moment.' ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- In Progress Tickets Tab -->
            <div class="tab-content <?php echo $activeTab === 'inprogress' ? 'active' : '' ?>" id="inprogress-tab">
                <h3 class="form-title">
                    <i class="fas fa-spinner"></i>
                    My In Progress Tickets (<?php echo $inprogressCount; ?>)
                </h3>
                
                <?php if ($inprogressCount > 0): ?>
                    <div class="tickets-grid">
                        <?php foreach ($displayTickets['inprogress'] as $ticket): 
                            $isExpired = strtotime($ticket['tanggal_berakhir']) < time();
                            $isEndingSoon = isTicketEndingSoon($ticket);
                            $isRecentlyAccepted = ($recentlyAccepted && $ticket['id'] == $recentlyAccepted);
                        ?>
                            <div class="ticket-card <?php echo $isRecentlyAccepted ? 'recently-accepted' : '' ?>">
                                <?php if ($isExpired): ?>
                                    <div class="expired-notice" title="Ticket has expired!">
                                        <i class="fas fa-exclamation-triangle"></i> Expired
                                    </div>
                                <?php elseif ($isEndingSoon): ?>
                                    <div class="ending-notice" title="Ticket ending soon!">
                                        <i class="fas fa-clock"></i> Ending Soon
                                    </div>
                                <?php endif; ?>
                                
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan'] ?? 'Unknown Company') ?></div>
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
                                        if (is_array($ticket['nama_engineer']) && !empty($ticket['nama_engineer'])) {
                                            foreach ($ticket['nama_engineer'] as $engineer): 
                                                if (!empty($engineer)):
                                        ?>
                                            <span class="engineer-tag">
                                                <i class="fas fa-user"></i> <?php echo htmlspecialchars($engineer) ?>
                                            </span>
                                        <?php 
                                                endif;
                                            endforeach;
                                        } else {
                                            echo '<span class="engineer-tag"><i class="fas fa-user"></i> ' . htmlspecialchars($ticket['nama_engineer'] ?? 'No Engineer') . '</span>';
                                        }
                                        ?>
                                    </div>
                                </div>
                                
                                <div class="ticket-dates">
                                    <div class="date-box">
                                        <div class="ticket-label">
                                            <i class="fas fa-play-circle"></i> Start Date
                                        </div>
                                        <div class="ticket-value"><?php echo !empty($ticket['tanggal_mulai']) ? formatDate($ticket['tanggal_mulai']) : 'Not set' ?></div>
                                    </div>
                                    <div class="date-box">
                                        <div class="ticket-label">
                                            <i class="fas fa-flag-checkered"></i> End Date
                                        </div>
                                        <div class="ticket-value"><?php echo !empty($ticket['tanggal_berakhir']) ? formatDate($ticket['tanggal_berakhir']) : 'Not set' ?></div>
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
                                    <div class="ticket-value"><?php echo htmlspecialchars($ticket['accepted_by'] ?? 'Engineer System') ?></div>
                                </div>
                                
                                <div class="ticket-detail">
                                    <div class="ticket-label">
                                        <i class="fas fa-clock"></i> Accepted At
                                    </div>
                                    <div class="ticket-value"><?php echo !empty($ticket['accepted_at']) ? formatDateTime($ticket['accepted_at']) : 'Not set' ?></div>
                                </div>
                                
                                <div class="inprogress-info">
                                    <i class="fas fa-spinner"></i> 
                                    <?php if ($isRecentlyAccepted): ?>
                                        <strong>Newly Accepted!</strong> Working on this since <?php echo isset($ticket['accepted_at']) ? formatDateTime($ticket['accepted_at']) : formatDateTime($ticket['updated_at']) ?>
                                    <?php else: ?>
                                        In Progress since <?php echo isset($ticket['accepted_at']) ? formatDateTime($ticket['accepted_at']) : formatDateTime($ticket['updated_at']) ?>
                                    <?php endif; ?>
                                </div>
                                
                                <button type="button" class="btn-complete" onclick="openCompletionModal('<?php echo $ticket['id'] ?>')">
                                    <i class="fas fa-check-circle"></i> Mark as Completed
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-spinner"></i>
                        <h3>No In Progress Tickets</h3>
                        <p><?php echo !empty($searchTerm) ? 'No in progress tickets found matching your search criteria.' : 'You don\'t have any tickets in progress. Accept tickets from the Active tab to see them here.' ?></p>
                        <?php if (!empty($searchTerm)): ?>
                            <a href="?tab=active" class="nav-btn btn-primary" style="margin-top: 1rem;">
                                <i class="fas fa-ticket-alt"></i> View Active Tickets
                            </a>
                        <?php else: ?>
                            <a href="?tab=active" class="nav-btn btn-primary" style="margin-top: 1rem;">
                                <i class="fas fa-ticket-alt"></i> View Active Tickets
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Completed Tickets Tab -->
            <div class="tab-content <?php echo $activeTab === 'completed' ? 'active' : '' ?>" id="completed-tab">
                <h3 class="form-title">
                    <i class="fas fa-clipboard-check"></i>
                    Completed Tickets (<?php echo $completedCount; ?>)
                </h3>
                
                <?php if ($completedCount > 0): ?>
                    <div class="tickets-grid">
                        <?php foreach ($displayTickets['completed'] as $ticket): ?>
                            <div class="ticket-card">
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan'] ?? 'Unknown Company') ?></div>
                                    <div class="ticket-status status-completed">
                                        <i class="fas fa-check-circle"></i> Completed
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
                                        if (is_array($ticket['nama_engineer']) && !empty($ticket['nama_engineer'])) {
                                            foreach ($ticket['nama_engineer'] as $engineer): 
                                                if (!empty($engineer)):
                                        ?>
                                            <span class="engineer-tag">
                                                <i class="fas fa-user"></i> <?php echo htmlspecialchars($engineer) ?>
                                            </span>
                                        <?php 
                                                endif;
                                            endforeach;
                                        } else {
                                            echo '<span class="engineer-tag"><i class="fas fa-user"></i> ' . htmlspecialchars($ticket['nama_engineer'] ?? 'No Engineer') . '</span>';
                                        }
                                        ?>
                                    </div>
                                </div>
                                
                                <div class="ticket-dates">
                                    <div class="date-box">
                                        <div class="ticket-label">
                                            <i class="fas fa-play-circle"></i> Start Date
                                        </div>
                                        <div class="ticket-value"><?php echo !empty($ticket['tanggal_mulai']) ? formatDate($ticket['tanggal_mulai']) : 'Not set' ?></div>
                                    </div>
                                    <div class="date-box">
                                        <div class="ticket-label">
                                            <i class="fas fa-flag-checkered"></i> End Date
                                        </div>
                                        <div class="ticket-value"><?php echo !empty($ticket['tanggal_berakhir']) ? formatDate($ticket['tanggal_berakhir']) : 'Not set' ?></div>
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
                                    <span class="notes-label">
                                        <i class="fas fa-sticky-note"></i> Completion Notes:
                                    </span>
                                    <div class="notes-content"><?php echo nl2br(htmlspecialchars($ticket['completion_notes'])) ?></div>
                                </div>
                                <?php endif; ?>
                                
                                <div class="completed-info">
                                    <i class="fas fa-clipboard-check"></i> 
                                    Completed on <?php echo !empty($ticket['completed_at']) ? formatDateTime($ticket['completed_at']) : formatDateTime($ticket['updated_at']) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-check"></i>
                        <h3>No Completed Tickets</h3>
                        <p><?php echo !empty($searchTerm) ? 'No completed tickets found matching your search criteria.' : 'There are no completed tickets yet.' ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Rejected Tickets Tab -->
            <div class="tab-content <?php echo $activeTab === 'rejected' ? 'active' : '' ?>" id="rejected-tab">
                <h3 class="form-title">
                    <i class="fas fa-times-circle"></i>
                    Rejected Tickets (<?php echo $rejectedCount; ?>)
                </h3>
                
                <?php if ($rejectedCount > 0): ?>
                    <div class="tickets-grid">
                        <?php foreach ($displayTickets['rejected'] as $ticket): 
                            $isRecentlyRejected = ($recentlyRejected && $ticket['id'] == $recentlyRejected);
                        ?>
                            <div class="ticket-card <?php echo $isRecentlyRejected ? 'recently-rejected' : '' ?>">
                                <div class="ticket-header">
                                    <div class="ticket-company"><?php echo htmlspecialchars($ticket['nama_perusahaan'] ?? 'Unknown Company') ?></div>
                                    <div class="ticket-status status-rejected">
                                        <i class="fas fa-times-circle"></i> Rejected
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
                                        if (is_array($ticket['nama_engineer']) && !empty($ticket['nama_engineer'])) {
                                            foreach ($ticket['nama_engineer'] as $engineer): 
                                                if (!empty($engineer)):
                                        ?>
                                            <span class="engineer-tag">
                                                <i class="fas fa-user"></i> <?php echo htmlspecialchars($engineer) ?>
                                            </span>
                                        <?php 
                                                endif;
                                            endforeach;
                                        } else {
                                            echo '<span class="engineer-tag"><i class="fas fa-user"></i> ' . htmlspecialchars($ticket['nama_engineer'] ?? 'No Engineer') . '</span>';
                                        }
                                        ?>
                                    </div>
                                </div>
                                
                                <div class="ticket-dates">
                                    <div class="date-box">
                                        <div class="ticket-label">
                                            <i class="fas fa-play-circle"></i> Start Date
                                        </div>
                                        <div class="ticket-value"><?php echo !empty($ticket['tanggal_mulai']) ? formatDate($ticket['tanggal_mulai']) : 'Not set' ?></div>
                                    </div>
                                    <div class="date-box">
                                        <div class="ticket-label">
                                            <i class="fas fa-flag-checkered"></i> End Date
                                        </div>
                                        <div class="ticket-value"><?php echo !empty($ticket['tanggal_berakhir']) ? formatDate($ticket['tanggal_berakhir']) : 'Not set' ?></div>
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
                                
                                <!-- Rejection Notes Section -->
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
                                
                                <div class="rejected-info">
                                    <i class="fas fa-times-circle"></i> 
                                    Rejected by <?php echo htmlspecialchars($ticket['rejected_by'] ?? 'Engineer System') ?> on <?php echo !empty($ticket['rejected_at']) ? formatDateTime($ticket['rejected_at']) : formatDateTime($ticket['updated_at']) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-times-circle"></i>
                        <h3>No Rejected Tickets</h3>
                        <p><?php echo !empty($searchTerm) ? 'No rejected tickets found matching your search criteria.' : 'There are no rejected tickets.' ?></p>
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
                <button type="button" class="close-modal" onclick="closeModal('completionModal')">&times;</button>
            </div>
            <form method="POST" id="completionForm">
                <input type="hidden" name="ticket_id" id="complete_ticket_id">
                <?php if (!empty($searchTerm)): ?>
                    <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm) ?>">
                <?php endif; ?>
                <?php if (!empty($activeTab)): ?>
                    <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab) ?>">
                <?php endif; ?>
                <div class="modal-form-group">
                    <label class="modal-label" for="completion_notes">Completion Notes (Optional)</label>
                    <textarea name="completion_notes" id="completion_notes" class="modal-textarea" 
                              placeholder="Add notes about the completion, what was done, any issues encountered, final status, etc."></textarea>
                </div>
                <div class="modal-actions">
                    <button type="submit" name="complete_ticket" class="modal-btn" style="background-color: var(--info); color: white;">
                        <i class="fas fa-check"></i> Mark as Completed
                    </button>
                    <button type="button" class="modal-btn modal-btn-secondary" onclick="closeModal('completionModal')">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Rejection Modal -->
    <div id="rejectionModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-times-circle"></i>
                    Reject Ticket
                </h3>
                <button type="button" class="close-modal" onclick="closeModal('rejectionModal')">&times;</button>
            </div>
            <form method="POST" id="rejectionForm" enctype="multipart/form-data">
                <input type="hidden" name="ticket_id" id="reject_ticket_id">
                <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm); ?>">
                <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab); ?>">
                
                <div class="modal-form-group">
                    <label class="modal-label" for="rejection_notes">Rejection Notes *</label>
                    <textarea name="rejection_notes" id="rejection_notes" class="modal-textarea" 
                              placeholder="Please explain why you are rejecting this ticket. Include any issues, concerns, or reasons for rejection."
                              required></textarea>
                </div>
                
                <div class="modal-form-group">
                    <label class="modal-label" for="rejection_file">Rejection Evidence (Optional)</label>
                    <input type="file" name="rejection_file" id="rejection_file" class="file-input" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx">
                    <div class="file-info">
                        <i class="fas fa-info-circle"></i>
                        Supported formats: JPG, PNG, PDF, DOC, DOCX (Max: 5MB)
                    </div>
                </div>
                
                <div class="modal-actions">
                    <button type="submit" name="reject_ticket" class="modal-btn modal-btn-primary">
                        <i class="fas fa-times-circle"></i> Reject Ticket
                    </button>
                    <button type="button" class="modal-btn modal-btn-secondary" onclick="closeModal('rejectionModal')">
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

        // Tab functionality with URL parameter support
        document.addEventListener('DOMContentLoaded', function() {
            const tabs = document.querySelectorAll('.tab');
            const tabContents = document.querySelectorAll('.tab-content');
            
            tabs.forEach(tab => {
                tab.addEventListener('click', function() {
                    const tabId = this.getAttribute('data-tab');
                    const searchTerm = '<?php echo addslashes($searchTerm); ?>';
                    
                    // Build URL with tab and search parameters
                    let url = `?tab=${tabId}`;
                    if (searchTerm) {
                        url += `&search=${encodeURIComponent(searchTerm)}`;
                    }
                    
                    window.location.href = url;
                });
            });
        });

        // Form submission confirmation for accept ticket
        document.addEventListener('DOMContentLoaded', function() {
            const acceptForms = document.querySelectorAll('.accept-form');
            acceptForms.forEach(form => {
                form.addEventListener('submit', function(e) {
                    if (!confirm('Are you sure you want to accept this ticket? The ticket will be moved to In Progress tab and appear in Monitoring Visit.')) {
                        e.preventDefault();
                    }
                });
            });
        });

        // Check for expired and ending soon tickets and show alerts
        document.addEventListener('DOMContentLoaded', function() {
            const expiredNotices = document.querySelectorAll('.expired-notice');
            const endingNotices = document.querySelectorAll('.ending-notice');
            
            if (expiredNotices.length > 0) {
                setTimeout(() => {
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-danger';
                    alert.innerHTML = `<i class="fas fa-exclamation-triangle"></i><div>Warning: ${expiredNotices.length} ticket(s) have expired! Please review them.</div>`;
                    document.querySelector('.content').insertBefore(alert, document.querySelector('.info-note'));
                    
                    setTimeout(() => alert.remove(), 8000);
                }, 1000);
            }
            
            if (endingNotices.length > 0) {
                setTimeout(() => {
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-warning';
                    alert.innerHTML = `<i class="fas fa-clock"></i><div>Notice: ${endingNotices.length} ticket(s) are ending soon! Please check them.</div>`;
                    document.querySelector('.content').insertBefore(alert, document.querySelector('.info-note'));
                    
                    setTimeout(() => alert.remove(), 8000);
                }, 1500);
            }
        });

        // Remove highlight animation after 5 seconds
        setTimeout(() => {
            const highlightedCards = document.querySelectorAll('.recently-accepted, .recently-rejected');
            highlightedCards.forEach(card => {
                card.classList.remove('recently-accepted', 'recently-rejected');
            });
        }, 5000);

        // Modal Functions
        function openRejectionModal(ticketId) {
            document.getElementById('reject_ticket_id').value = ticketId;
            document.getElementById('rejectionModal').style.display = 'flex';
        }

        function openCompletionModal(ticketId) {
            document.getElementById('complete_ticket_id').value = ticketId;
            document.getElementById('completionModal').style.display = 'flex';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
            // Reset form
            const form = document.querySelector(`#${modalId} form`);
            if (form) {
                form.reset();
            }
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
                // Reset forms
                const forms = event.target.querySelectorAll('form');
                forms.forEach(form => form.reset());
            }
        }

        // Form validation for rejection
        document.getElementById('rejectionForm').addEventListener('submit', function(e) {
            const notes = document.getElementById('rejection_notes').value.trim();
            if (!notes) {
                e.preventDefault();
                alert('Please provide rejection notes before submitting.');
                document.getElementById('rejection_notes').focus();
                return;
            }
            
            if (!confirm('Are you sure you want to reject this ticket? This action will move it to the rejected tab.')) {
                e.preventDefault();
                return;
            }
        });

        // Form submission for completion
        document.getElementById('completionForm').addEventListener('submit', function(e) {
            const notes = document.getElementById('completion_notes').value;
            if (!notes.trim()) {
                if (!confirm('You haven\'t added any completion notes. Are you sure you want to complete this ticket without notes?')) {
                    e.preventDefault();
                    return;
                }
            }
            
            if (!confirm('Are you sure you want to mark this ticket as completed?')) {
                e.preventDefault();
                return;
            }
        });

        // File size validation for rejection evidence
        document.getElementById('rejection_file').addEventListener('change', function() {
            const file = this.files[0];
            if (file) {
                const maxSize = 5 * 1024 * 1024; // 5MB
                if (file.size > maxSize) {
                    alert('File size exceeds 5MB limit. Please choose a smaller file.');
                    this.value = '';
                }
            }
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
        console.log('Active tickets:', <?php echo $activeCount; ?>);
        console.log('Inprogress tickets:', <?php echo $inprogressCount; ?>);
        console.log('Completed tickets:', <?php echo $completedCount; ?>);
        console.log('Rejected tickets:', <?php echo $rejectedCount; ?>);
        console.log('Recently accepted:', '<?php echo $recentlyAccepted; ?>');
        console.log('Recently rejected:', '<?php echo $recentlyRejected; ?>');
        console.log('Search term:', '<?php echo addslashes($searchTerm); ?>');
    </script>
</body>
</html>