<?php
session_start();
require 'C:/xampp/htdocs/binarekaweb/koneksi.php'; 

// Inisialisasi pesan sesi
if (!isset($_SESSION['success_message'])) {
    $_SESSION['success_message'] = null;
}
if (!isset($_SESSION['error_message'])) {
    $_SESSION['error_message'] = null;
}

// Fungsi untuk mendapatkan semua client dengan SEMUA kolom
function getAllClients($conn) {
    $query = "SELECT * FROM client ORDER BY created_at DESC";
    $result = $conn->query($query);
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

// Fungsi untuk mendapatkan client berdasarkan ID dengan SEMUA kolom
function getClientById($conn, $id) {
    $stmt = $conn->prepare("SELECT * FROM client WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result ? $result->fetch_assoc() : null;
}

// Fungsi untuk membersihkan input
function cleanInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

// Fungsi untuk mendapatkan nama kolom dari tabel
function getTableColumns($conn, $tableName) {
    $query = "SHOW COLUMNS FROM $tableName";
    $result = $conn->query($query);
    $columns = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $columns[] = $row['Field'];
        }
    }
    return $columns;
}

// PROSES TAMBAH/EDIT DATA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add'])) {
    try {
        // Validasi input
        $nama_perusahaan = cleanInput($_POST['nama_perusahaan'] ?? '');
        $lokasi = cleanInput($_POST['lokasi'] ?? '');
        $tanggal = $_POST['tanggal'] ?? '';
        
        // Validasi wajib diisi
        if (empty($nama_perusahaan) || empty($lokasi) || empty($tanggal)) {
            throw new Exception("Semua field harus diisi");
        }
        
        // Validasi panjang input
        if (strlen($nama_perusahaan) > 100) {
            throw new Exception("Nama perusahaan maksimal 100 karakter");
        }
        
        if (strlen($lokasi) > 100) {
            throw new Exception("Lokasi maksimal 100 karakter");
        }
        
        // Validasi format tanggal
        $date_check = DateTime::createFromFormat('Y-m-d', $tanggal);
        if (!$date_check || $date_check->format('Y-m-d') !== $tanggal) {
            throw new Exception("Format tanggal tidak valid");
        }
        
        // Validasi tanggal tidak boleh lebih dari hari ini
        $today = new DateTime();
        $input_date = new DateTime($tanggal);
        if ($input_date > $today) {
            throw new Exception("Tanggal kerjasama tidak boleh lebih dari hari ini");
        }

        // PROSES EDIT DATA
        if (isset($_POST['edit_id'])) {
            $edit_id = (int)$_POST['edit_id'];
            
            // Cek apakah data exists
            $existingData = getClientById($conn, $edit_id);
            if (!$existingData) {
                throw new Exception("Data tidak ditemukan");
            }
            
            $stmt = $conn->prepare("UPDATE client SET 
                nama_perusahaan = ?,
                lokasi = ?,
                tanggal_kerjasama = ?,
                updated_at = CURRENT_TIMESTAMP
                WHERE id = ?");
                
            $stmt->bind_param("sssi",
                $nama_perusahaan,
                $lokasi,
                $tanggal,
                $edit_id
            );
            
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Data client '{$nama_perusahaan}' berhasil diperbarui";
            } else {
                throw new Exception("Gagal memperbarui data: " . $stmt->error);
            }
            
            $stmt->close();
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
            
        } 
        // PROSES TAMBAH DATA
        else {
            $stmt = $conn->prepare("INSERT INTO client (
                nama_perusahaan, 
                lokasi, 
                tanggal_kerjasama
            ) VALUES (?, ?, ?)");
            
            $stmt->bind_param("sss",
                $nama_perusahaan,
                $lokasi,
                $tanggal
            );
            
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Data client '{$nama_perusahaan}' berhasil ditambahkan";
            } else {
                throw new Exception("Gagal menambahkan data: " . $stmt->error);
            }
            
            $stmt->close();
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        }
        
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
        $redirectUrl = $_SERVER['PHP_SELF'];
        if (isset($_GET['edit'])) {
            $redirectUrl .= "?edit=" . (int)$_GET['edit'];
        }
        header("Location: " . $redirectUrl);
        exit;
    }
}

// PROSES HAPUS DATA
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    try {
        // Validasi apakah data exists sebelum menghapus
        $existingData = getClientById($conn, $id);
        if (!$existingData) {
            throw new Exception("Data tidak ditemukan");
        }
        
        $stmt = $conn->prepare("DELETE FROM client WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Data client '".htmlspecialchars($existingData['nama_perusahaan'], ENT_QUOTES, 'UTF-8')."' berhasil dihapus";
        } else {
            throw new Exception("Gagal menghapus data: " . $stmt->error);
        }
        
        $stmt->close();
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    }
}

// SET MODE EDIT
$isEditing = false;
$editData = [];
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $editData = getClientById($conn, $id);
    
    if ($editData) {
        $isEditing = true;
    } else {
        $_SESSION['error_message'] = "Data tidak ditemukan";
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    }
}

// GET ALL CLIENTS dengan SEMUA kolom
$clients = getAllClients($conn);

// GET SEMUA KOLOM dari tabel client
$allColumns = getTableColumns($conn, 'client');

// Filter kolom yang ingin ditampilkan - menggunakan SEMUA kolom
$displayColumns = $allColumns; // Ini akan menampilkan SEMUA kolom

// PROSES EKSPOR DATA dengan SEMUA kolom
if (isset($_GET['export'])) {
    $exportType = $_GET['export'];
    $filename = "Data_Client_" . date("Ymd_His");
    
    if ($exportType === 'excel') {
        // EKSPOR EXCEL (CSV)
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        
        $output = fopen('php://output', 'w');
        
        // Header kolom untuk Excel
        $excelHeaders = array('No');
        foreach ($displayColumns as $column) {
            if ($column !== 'id') {
                $excelHeaders[] = ucwords(str_replace('_', ' ', $column));
            }
        }
        
        fputcsv($output, $excelHeaders);
        
        // Data
        $counter = 1;
        foreach ($clients as $client) {
            $row = array($counter);
            foreach ($displayColumns as $column) {
                if ($column === 'id') continue;
                
                if (isset($client[$column])) {
                    // Format khusus untuk kolom tanggal
                    if (in_array($column, ['tanggal_kerjasama', 'created_at', 'updated_at'])) {
                        if (!empty($client[$column]) && $client[$column] != '0000-00-00 00:00:00') {
                            if (strpos($client[$column], ':') !== false) {
                                $row[] = date('d/m/Y H:i', strtotime($client[$column]));
                            } else {
                                $row[] = date('d/m/Y', strtotime($client[$column]));
                            }
                        } else {
                            $row[] = '-';
                        }
                    } else {
                        $row[] = $client[$column];
                    }
                } else {
                    $row[] = '-';
                }
            }
            fputcsv($output, $row);
            $counter++;
        }
        
        fclose($output);
        exit;
        
    } elseif ($exportType === 'word') {
        // EKSPOR WORD (HTML dengan MIME type Word)
        header("Content-type: application/vnd.ms-word");
        header("Content-Disposition: attachment; filename=" . $filename . ".doc");
        header("Pragma: no-cache");
        header("Expires: 0");
        
        echo '<!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Data Client</title>
            <style>
                body { font-family: Arial, sans-serif; }
                h2 { color: #2c3e50; border-bottom: 2px solid #3498db; padding-bottom: 10px; }
                table { border-collapse: collapse; width: 100%; margin-top: 20px; }
                th { background-color: #3498db; color: white; padding: 10px; text-align: left; }
                td { padding: 8px; border: 1px solid #ddd; }
                tr:nth-child(even) { background-color: #f9f9f9; }
                .header-info { margin-bottom: 20px; padding: 10px; background-color: #f8f9fa; border-left: 4px solid #3498db; }
            </style>
        </head>
        <body>';
        
        echo '<h2>Data Client - Semua Perusahaan</h2>';
        echo '<div class="header-info">
                <strong>Tanggal Export:</strong> ' . date('d/m/Y H:i:s') . '<br>
                <strong>Total Data:</strong> ' . count($clients) . ' Perusahaan
              </div>';
        
        echo '<table border="1">
                <thead>
                    <tr>
                        <th>No</th>';
        
        foreach ($displayColumns as $column) {
            if ($column === 'id') continue;
            echo '<th>' . ucwords(str_replace('_', ' ', $column)) . '</th>';
        }
        
        echo '</tr>
                </thead>
                <tbody>';
        
        $counter = 1;
        foreach ($clients as $client) {
            echo '<tr>';
            echo '<td>' . $counter . '</td>';
            
            foreach ($displayColumns as $column) {
                if ($column === 'id') continue;
                
                echo '<td>';
                if (isset($client[$column])) {
                    if (in_array($column, ['tanggal_kerjasama', 'created_at', 'updated_at'])) {
                        if (!empty($client[$column]) && $client[$column] != '0000-00-00 00:00:00') {
                            if (strpos($client[$column], ':') !== false) {
                                echo date('d/m/Y H:i', strtotime($client[$column]));
                            } else {
                                echo date('d/m/Y', strtotime($client[$column]));
                            }
                        } else {
                            echo '-';
                        }
                    } else {
                        echo htmlspecialchars($client[$column], ENT_QUOTES, 'UTF-8');
                    }
                } else {
                    echo '-';
                }
                echo '</td>';
            }
            
            echo '</tr>';
            $counter++;
        }
        
        echo '</tbody>
            </table>
            <div style="margin-top: 30px; font-size: 12px; color: #7f8c8d;">
                <i>Dokumen ini dihasilkan secara otomatis oleh Client Management System</i>
            </div>
        </body>
        </html>';
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Management System - Semua Perusahaan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #1e3c72;
            --primary-hover: #3a5bc7;
            --secondary-color: #f8f9fc;
            --accent-color: #2e59d9;
            --text-color: #2d3748;
            --light-text: #718096;
            --border-radius: 0.75rem;
            --box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            --transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
        }
        
        body {
            background-color: #f5f7fb;
            color: var(--text-color);
            font-family: 'Poppins', sans-serif;
            line-height: 1.6;
            min-height: 100vh;
        }
        
        .app-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 1.5rem;
        }
        
        .app-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%);
            color: white;
            padding: 1.5rem 2rem;
            border-radius: var(--border-radius);
            margin-bottom: 2rem;
            box-shadow: var(--box-shadow);
        }
        
        .app-title {
            font-weight: 700;
            font-size: 1.75rem;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .app-title i {
            margin-right: 0.75rem;
            font-size: 2rem;
        }
        
        .card {
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            border: none;
            margin-bottom: 2rem;
            transition: var(--transition);
        }
        
        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }
        
        .card-header {
            background-color: white;
            color: var(--primary-color);
            font-weight: 600;
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .card-header h5 {
            margin: 0;
            font-weight: 600;
            color: var(--primary-color);
            display: flex;
            align-items: center;
        }
        
        .card-body {
            padding: 1.5rem;
        }
        
        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
            padding: 0.625rem 1.5rem;
            font-weight: 500;
            border-radius: 0.5rem;
            transition: var(--transition);
        }
        
        .btn-primary:hover {
            background-color: var(--primary-hover);
            border-color: var(--primary-hover);
            transform: translateY(-1px);
        }
        
        .btn-outline-secondary {
            border-radius: 0.5rem;
        }
        
        .form-control, .form-select {
            border-radius: 0.5rem;
            padding: 0.625rem 1rem;
            border: 1px solid #e2e8f0;
            transition: var(--transition);
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(78, 115, 223, 0.25);
        }
        
        .table-responsive {
            border-radius: var(--border-radius);
            overflow-x: auto;
            border: 1px solid #e2e8f0;
        }
        
        .table {
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
            width: 100%;
        }
        
        .table thead th {
            background-color: var(--primary-color);
            color: white;
            font-weight: 600;
            padding: 1rem;
            border: none;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        
        .table tbody tr {
            transition: var(--transition);
        }
        
        .table tbody tr:hover {
            background-color: rgba(78, 115, 223, 0.05);
        }
        
        .table td {
            padding: 1rem;
            vertical-align: middle;
            border-top: 1px solid #edf2f7;
        }
        
        .badge {
            font-weight: 500;
            padding: 0.5em 0.75em;
            border-radius: 0.5rem;
        }
        
        .action-buttons .btn {
            border-radius: 0.5rem;
            padding: 0.5rem;
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
        }
        
        .action-buttons .btn:hover {
            transform: scale(1.1);
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem 2rem;
        }
        
        .empty-state-icon {
            font-size: 5rem;
            color: #e2e8f0;
            margin-bottom: 1.5rem;
            opacity: 0.7;
        }
        
        .empty-state-title {
            font-weight: 600;
            color: var(--text-color);
            margin-bottom: 0.5rem;
        }
        
        .empty-state-description {
            color: var(--light-text);
            font-size: 1.1rem;
            max-width: 500px;
            margin: 0 auto;
        }
        
        .alert {
            border-radius: 0.5rem;
            padding: 1rem 1.5rem;
            border: none;
        }
        
        .alert-success {
            background-color: #d1e7dd;
            color: #0a3622;
        }
        
        .alert-danger {
            background-color: #f8d7da;
            color: #58151c;
        }
        
        .alert-info {
            background-color: #d1ecf1;
            color: #055160;
        }
        
        .data-info {
            background-color: rgba(255, 255, 255, 0.2);
            padding: 0.25rem 0.75rem;
            border-radius: 1rem;
            font-size: 0.875rem;
            margin-left: 1rem;
        }
        
        .export-buttons {
            display: flex;
            gap: 0.5rem;
        }
        
        .btn-success {
            background-color: #198754;
            border-color: #198754;
        }
        
        .btn-danger {
            background-color: #dc3545;
            border-color: #dc3545;
        }
        
        .company-name {
            font-weight: 600;
            color: var(--primary-color);
        }
        
        .no-badge {
            background-color: #6c757d;
            color: white;
            min-width: 40px;
            display: inline-block;
            text-align: center;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .fade-in {
            animation: fadeIn 0.5s ease-out;
        }
        
        @media (max-width: 768px) {
            .app-container {
                padding: 1rem;
            }
            
            .app-header {
                padding: 1rem;
            }
            
            .app-title {
                font-size: 1.5rem;
            }
            
            .card-body {
                padding: 1rem;
            }
            
            .export-buttons {
                flex-direction: column;
                width: 100%;
            }
            
            .export-buttons a {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="app-container fade-in">
        <header class="app-header">
            <h1 class="app-title">
                <i class="bi bi-building"></i>
                Client Management System
                <span class="data-info">
                    <i class="bi bi-building me-1"></i><?= count($clients) ?> Perusahaan
                </span>
            </h1>
        </header>

        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i>
                <?= htmlspecialchars($_SESSION['success_message'], ENT_QUOTES, 'UTF-8') ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <?= htmlspecialchars($_SESSION['error_message'], ENT_QUOTES, 'UTF-8') ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['error_message']); ?>
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-12">
                <!-- FORM TAMBAH/EDIT DATA -->
                <div class="card">
                    <div class="card-header">
                        <h5><i class="bi bi-plus-circle me-2"></i><?= $isEditing ? 'Edit Data Perusahaan' : 'Tambah Data Perusahaan Baru' ?></h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" class="row g-3 needs-validation" novalidate>
                            <?php if ($isEditing): ?>
                                <input type="hidden" name="edit_id" value="<?= $editData['id'] ?>">
                            <?php endif; ?>

                            <div class="col-md-6">
                                <label for="nama_perusahaan" class="form-label">Nama Perusahaan <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="nama_perusahaan" name="nama_perusahaan" 
                                       value="<?= htmlspecialchars($editData['nama_perusahaan'] ?? '', ENT_QUOTES, 'UTF-8') ?>" 
                                       required maxlength="100" 
                                       placeholder="Contoh: PT. Contoh Perusahaan">
                                <div class="invalid-feedback">
                                    Harap isi nama perusahaan (maksimal 100 karakter)
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="lokasi" class="form-label">Lokasi <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="lokasi" name="lokasi" 
                                       value="<?= htmlspecialchars($editData['lokasi'] ?? '', ENT_QUOTES, 'UTF-8') ?>" 
                                       required maxlength="100" 
                                       placeholder="Contoh: Jakarta Pusat">
                                <div class="invalid-feedback">
                                    Harap isi lokasi perusahaan (maksimal 100 karakter)
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="tanggal" class="form-label">Tanggal Kerjasama <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="tanggal" name="tanggal" 
                                       value="<?= isset($editData['tanggal_kerjasama']) ? $editData['tanggal_kerjasama'] : date('Y-m-d') ?>" 
                                       required max="<?= date('Y-m-d') ?>">
                                <div class="invalid-feedback">
                                    Harap pilih tanggal kerjasama (tidak boleh lebih dari hari ini)
                                </div>
                            </div>
                            
                            <div class="col-12">
                                <button type="submit" name="add" class="btn btn-primary">
                                    <i class="bi bi-save-fill me-1"></i> <?= $isEditing ? 'Update Data' : 'Simpan Data' ?>
                                </button>
                                <button type="reset" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Form
                                </button>
                                <?php if ($isEditing): ?>
                                    <a href="<?= $_SERVER['PHP_SELF'] ?>" class="btn btn-outline-danger">
                                        <i class="bi bi-x-circle-fill me-1"></i> Batal Edit
                                    </a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- DAFTAR SEMUA PERUSAHAAN -->
                <div class="card">
                    <div class="card-header">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">
                                <i class="bi bi-buildings me-2"></i>Daftar Semua Perusahaan
                                <span class="data-info">
                                    <i class="bi bi-table me-1"></i><?= count($clients) ?> Data
                                </span>
                            </h5>
                            <?php if (!empty($clients)): ?>
                            <div class="export-buttons">
                                <a href="?export=excel" class="btn btn-success btn-sm">
                                    <i class="bi bi-file-earmark-excel me-1"></i> Excel (CSV)
                                </a>
                                <a href="?export=word" class="btn btn-primary btn-sm">
                                    <i class="bi bi-file-earmark-word me-1"></i> Word (DOC)
                                </a>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <?php if (!empty($clients)): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th style="width: 60px;">No</th>
                                            <?php foreach ($displayColumns as $column): ?>
                                                <?php 
                                                    // Skip kolom id karena kita ganti dengan No
                                                    if ($column === 'id') continue;
                                                    
                                                    $columnName = ucwords(str_replace('_', ' ', $column));
                                                ?>
                                                <th><?= $columnName ?></th>
                                            <?php endforeach; ?>
                                            <th style="width: 100px;">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $counter = 1; ?>
                                        <?php foreach ($clients as $client): ?>
                                            <tr>
                                                <td>
                                                    <span class="no-badge"><?= $counter ?></span>
                                                </td>
                                                <?php foreach ($displayColumns as $column): ?>
                                                    <?php if ($column === 'id') continue; ?>
                                                    
                                                    <td>
                                                        <?php if (isset($client[$column])): ?>
                                                            <?php if (in_array($column, ['tanggal_kerjasama', 'created_at', 'updated_at'])): ?>
                                                                <?php if (!empty($client[$column]) && $client[$column] != '0000-00-00 00:00:00'): ?>
                                                                    <?php if (strpos($client[$column], ':') !== false): ?>
                                                                        <?= date('d/m/Y H:i', strtotime($client[$column])) ?>
                                                                    <?php else: ?>
                                                                        <?= date('d/m/Y', strtotime($client[$column])) ?>
                                                                    <?php endif; ?>
                                                                <?php else: ?>
                                                                    <span class="text-muted">-</span>
                                                                <?php endif; ?>
                                                            <?php elseif ($column === 'nama_perusahaan'): ?>
                                                                <span class="company-name"><?= htmlspecialchars($client[$column], ENT_QUOTES, 'UTF-8') ?></span>
                                                            <?php elseif ($column === 'status'): ?>
                                                                <?php 
                                                                    $statusClass = $client[$column] == 'aktif' ? 'badge bg-success' : 
                                                                                   ($client[$column] == 'nonaktif' ? 'badge bg-danger' : 'badge bg-secondary');
                                                                ?>
                                                                <span class="<?= $statusClass ?>"><?= htmlspecialchars($client[$column], ENT_QUOTES, 'UTF-8') ?></span>
                                                            <?php else: ?>
                                                                <?= htmlspecialchars($client[$column], ENT_QUOTES, 'UTF-8') ?>
                                                            <?php endif; ?>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                <?php endforeach; ?>
                                                <td class="action-buttons">
                                                    <a href="?edit=<?= $client['id'] ?>" class="btn btn-primary btn-sm" 
                                                       data-bs-toggle="tooltip" title="Edit">
                                                        <i class="bi bi-pencil"></i>
                                                    </a>
                                                    <a href="?delete=<?= $client['id'] ?>" 
                                                       class="btn btn-danger btn-sm delete-btn" 
                                                       data-client-name="<?= htmlspecialchars($client['nama_perusahaan'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                       data-bs-toggle="tooltip" title="Hapus">
                                                        <i class="bi bi-trash"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                            <?php $counter++; ?>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- INFO KOLOM -->
                            <div class="alert alert-info mt-3">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-info-circle me-2"></i>
                                    <div>
                                        <strong>Menampilkan semua kolom dari tabel client:</strong><br>
                                        <?php 
                                            $columnNames = [];
                                            foreach ($displayColumns as $column) {
                                                if ($column !== 'id') {
                                                    $columnNames[] = ucwords(str_replace('_', ' ', $column));
                                                }
                                            }
                                            echo implode(', ', $columnNames);
                                        ?>
                                    </div>
                                </div>
                            </div>
                            
                        <?php else: ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">
                                    <i class="bi bi-buildings"></i>
                                </div>
                                <h5 class="empty-state-title">Belum Ada Data Perusahaan</h5>
                                <p class="empty-state-description">
                                    Mulai dengan menambahkan data perusahaan baru menggunakan form di atas.
                                </p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Form validation
        (function () {
            'use strict'
            
            var forms = document.querySelectorAll('.needs-validation')
            
            Array.prototype.slice.call(forms)
                .forEach(function (form) {
                    form.addEventListener('submit', function (event) {
                        if (!form.checkValidity()) {
                            event.preventDefault()
                            event.stopPropagation()
                        }
                        
                        form.classList.add('was-validated')
                    }, false)
                })
        })()
        
        // Initialize tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        })
        
        // Auto close alerts after 5 seconds
        setTimeout(function() {
            var alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                var bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
        // Delete confirmation
        document.querySelectorAll('.delete-btn').forEach(button => {
            button.addEventListener('click', function(e) {
                const clientName = this.getAttribute('data-client-name');
                if (!confirm(`Apakah Anda yakin ingin menghapus data perusahaan:\n\n"${clientName}"?`)) {
                    e.preventDefault();
                }
            });
        });
        
        // Date validation
        const tanggalInput = document.getElementById('tanggal');
        if (tanggalInput) {
            // Set max date to today
            const today = new Date().toISOString().split('T')[0];
            tanggalInput.max = today;
            
            tanggalInput.addEventListener('change', function() {
                const selectedDate = new Date(this.value);
                const today = new Date();
                
                if (selectedDate > today) {
                    alert('Tanggal kerjasama tidak boleh lebih dari hari ini');
                    this.value = today.toISOString().split('T')[0];
                }
            });
        }
        
        // Prevent form submission on Enter key in input fields
        document.querySelectorAll('input[type="text"], input[type="date"]').forEach(input => {
            input.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                }
            });
        });
        
        // Focus on first input field when page loads (if not editing)
        window.addEventListener('load', function() {
            const urlParams = new URLSearchParams(window.location.search);
            if (!urlParams.has('edit')) {
                document.getElementById('nama_perusahaan')?.focus();
            }
        });
        
        // Export confirmation
        document.querySelectorAll('.export-buttons a').forEach(link => {
            link.addEventListener('click', function(e) {
                const exportType = this.href.includes('excel') ? 'Excel (CSV)' : 'Word (DOC)';
                if (!confirm(`Apakah Anda yakin ingin mengexport data ke format ${exportType}?\n\nFile akan berisi ${<?= count($clients) ?>} data perusahaan.`)) {
                    e.preventDefault();
                }
            });
        });
    </script>
</body>
</html>