<?php
session_start();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Project Manager Dashboard</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f0f2f5;
            margin: 0;
        }

        .sidebar {
            height: 100vh;
            background-color: #1e3c72;
            color: white;
            padding: 20px;
            position: fixed;
            width: 250px;
            display: flex;
            flex-direction: column;
            z-index: 1000;
            overflow-y: auto;
        }

        .sidebar h4 {
            font-weight: bold;
            margin-bottom: 30px;
        }

        .sidebar a {
            color: white;
            text-decoration: none;
            display: block;
            padding: 10px;
            border-radius: 8px;
            transition: 0.3s;
            margin-bottom: 5px;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background-color: #2a5298;
        }

        .content {
            margin-left: 270px;
            padding: 30px;
        }

        .submenu {
            padding-left: 20px;
        }

        .submenu a {
            font-size: 14px;
        }

        .toggle-btn {
            cursor: pointer;
        }

        .submenu.collapse.show {
            margin-bottom: 10px;
        }

        .logout-link {
            margin-top: auto;
            color: white;
        }

        .logout-link:hover {
            background-color: #c0392b !important;
        }

        iframe {
            width: 100%;
            height: 800px;
            border: none;
            border-radius: 12px;
            background-color: white;
        }

        .sidebar-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1100;
            background: #1e3c72;
            color: white;
            border: none;
            border-radius: 5px;
            padding: 10px;
        }

        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
                width: 220px;
            }
            
            .sidebar.show {
                transform: translateX(0);
            }
            
            .content {
                margin-left: 0;
                padding: 20px;
            }
            
            .sidebar-toggle {
                display: block;
            }
        }
    </style>
</head>
<body>

<button class="sidebar-toggle" id="sidebarToggle">
    <i class="fas fa-bars"></i>
</button>

<div class="sidebar" id="sidebar">
    <div>
        <h4><i class="fas fa-user-tie me-2"></i>Project Manager</h4>

        <a href="#" onclick="loadPage('homedashboardpm.php')" class="active"><i class="fas fa-home me-2"></i>Dashboard</a>
        
        <a class="toggle-btn" data-bs-toggle="collapse" href="#ticketingSubmenu" role="button" aria-expanded="false" aria-controls="ticketingSubmenu">
            <i class="fas fa-ticket-alt me-2"></i>System Ticketing <i class="fas fa-chevron-down float-end mt-1"></i>
        </a>
        <div class="collapse submenu show" id="ticketingSubmenu">
            <a href="#" onclick="loadPage('resident.php')" class="active">Resident</a>
            <a href="#" onclick="loadPage('visit.php')">Visit</a>
            <a href="#" onclick="loadPage('engineerhistory.php')">Engineer Assignment History</a>
            <a href="#" onclick="loadPage('engineerworkload.php')"> Engineer Workload Overview</a>
        </div>

        <a href="#" onclick="loadPage('dataclient.php')"><i class="fas fa-database me-2"></i>Client Data</a>

        <a class="toggle-btn" data-bs-toggle="collapse" href="#monitoringSubmenu" role="button" aria-expanded="false" aria-controls="monitoringSubmenu">
            <i class="fas fa-tasks me-2"></i>Monitoring Tasks <i class="fas fa-chevron-down float-end mt-1"></i>
        </a>
        <div class="collapse submenu" id="monitoringSubmenu">
            <a href="#" onclick="loadPage('resident_monitoring.php')">Resident</a>
            <a href="#" onclick="loadPage('visit_monitoring.php')">Visit</a>
        </div>

    </div>

    <a href="loginpm.php" class="logout-link mt-auto"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
</div>

<div class="content">
    <iframe id="mainFrame" src="homedashboardpm.php"></iframe>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    window.onload = function() {
        document.getElementById('mainFrame').src = 'homedashboardpm.php';
        
        const links = document.querySelectorAll('.sidebar a');
        links.forEach(link => {
            if(link.textContent.includes('Dashboard')) {
                link.classList.add('active');
            } else {
                link.classList.remove('active');
            }
        });
    };

    function loadPage(page) {
        document.getElementById('mainFrame').src = page;

        const links = document.querySelectorAll('.sidebar a');
        links.forEach(link => link.classList.remove('active'));
        event.currentTarget.classList.add('active');
        
        if (window.innerWidth < 992) {
            document.getElementById('sidebar').classList.remove('show');
        }
    }
    
    document.getElementById('sidebarToggle').addEventListener('click', function() {
        document.getElementById('sidebar').classList.toggle('show');
    });
    
    document.addEventListener('click', function(event) {
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        
        if (window.innerWidth < 992 && 
            !sidebar.contains(event.target) && 
            !sidebarToggle.contains(event.target) &&
            sidebar.classList.contains('show')) {
            sidebar.classList.remove('show');
        }
    });
</script>

</body>
</html>