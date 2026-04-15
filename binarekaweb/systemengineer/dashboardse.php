<?php
session_start();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard SE</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f5f6fa;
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
            justify-content: space-between;
            z-index: 1000;
        }

        .menu-top {
            flex-grow: 1;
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
            padding: 0;
        }

        .submenu {
            padding-left: 20px;
        }

        .submenu a {
            font-size: 14px;
        }

        .toggle-btn {
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .toggle-btn i.fa-chevron-down {
            transition: transform 0.3s;
        }

        .toggle-btn[aria-expanded="true"] i.fa-chevron-down {
            transform: rotate(180deg);
        }

        .submenu.collapse.show {
            margin-bottom: 10px;
        }

        .logout-link {
            font-size: 14px;
            color: white;
            margin-top: auto;
        }

        .logout-link:hover {
            background-color: #c0392b !important;
        }

        .logout-link i {
            margin-right: 6px;
        }

        iframe {
            width: 100%;
            height: 100vh;
            border: none;
        }

        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            
            .content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>

<div class="sidebar">
    <div class="menu-top">
        <h4><i class="fas fa-user-cog me-2"></i>System Engineer</h4>

        <a href="home.php" target="contentFrame" class="active"><i class="fas fa-home me-2"></i>Dashboard</a>
        
        <a class="toggle-btn" data-bs-toggle="collapse" href="#taskSubmenu" role="button" aria-expanded="false" aria-controls="taskSubmenu">
            <span><i class="fas fa-briefcase me-2"></i>Task Engineer</span>
            <i class="fas fa-chevron-down"></i>
        </a>
        <div class="collapse submenu" id="taskSubmenu">
            <a href="task_resident.php" target="contentFrame">Resident</a>
            <a href="task_visit.php" target="contentFrame">Visit</a>
        </div>

        <a href="dataclient.php" target="contentFrame"><i class="fas fa-database me-2"></i>Data Client</a>

        <a class="toggle-btn" data-bs-toggle="collapse" href="#monitoringSubmenu" role="button" aria-expanded="false" aria-controls="monitoringSubmenu">
            <span><i class="fas fa-tasks me-2"></i>Monitoring Tugas</span>
            <i class="fas fa-chevron-down"></i>
        </a>
        <div class="collapse submenu" id="monitoringSubmenu">
            <a href="monitoring_resident.php" target="contentFrame">Resident</a>
            <a href="monitoring_visit.php" target="contentFrame">Visit</a>
        </div>

        
    </div>

    <a href="loginse.php" class="logout-link"><i class="fas fa-sign-out-alt"></i>Exit</a>
</div>

<div class="content">
    <iframe name="contentFrame" src="home.php"></iframe>
</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    
    document.addEventListener('DOMContentLoaded', function() {
        const sidebarLinks = document.querySelectorAll('.sidebar a');
        
        sidebarLinks.forEach(link => {
            link.addEventListener('click', function() {

                if (!this.classList.contains('toggle-btn')) {
                    sidebarLinks.forEach(l => l.classList.remove('active'));
                    
                    this.classList.add('active');
                }
            });
        });
        
        const iframe = document.querySelector('iframe[name="contentFrame"]');
        iframe.addEventListener('load', function() {
            try {
                const currentPage = iframe.contentWindow.location.pathname.split('/').pop();
                sidebarLinks.forEach(link => {
                    if (link.getAttribute('href') === currentPage) {
                        sidebarLinks.forEach(l => l.classList.remove('active'));
                        
                        link.classList.add('active');
                        
                        const submenu = link.closest('.collapse');
                        if (submenu) {
                            const bsCollapse = new bootstrap.Collapse(submenu, {toggle: false});
                            bsCollapse.show();
                            
                            const toggleBtn = document.querySelector(`[href="#${submenu.id}"]`);
                            if (toggleBtn) {
                                toggleBtn.classList.add('active');
                            }
                        }
                    }
                });
            } catch (e) {
                console.log("Cannot access iframe content due to security restrictions");
            }
        });
        
        const toggleButtons = document.querySelectorAll('.toggle-btn');
        toggleButtons.forEach(button => {
            button.addEventListener('click', function() {
                const icon = this.querySelector('.fa-chevron-down');
                if (icon) {
                    const isExpanded = this.getAttribute('aria-expanded') === 'true';
                    icon.style.transform = isExpanded ? 'rotate(0deg)' : 'rotate(180deg)';
                }
            });
        });
    });
</script>

</body>
</html>