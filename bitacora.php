<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require_once 'auth.php';
checkLogin();

// Reset Bitacora Logic
if (isset($_GET['action']) && $_GET['action'] === 'reset_bitacora') {
    if (file_exists('bitacora_evaluaciones.csv')) {
        if (!is_dir('history'))
            mkdir('history');
        $backupName = 'history/bitacora_evaluaciones_' . date('Ymd_His') . '.csv';
        copy('bitacora_evaluaciones.csv', $backupName);

        // Wipe file
        $fp = fopen('bitacora_evaluaciones.csv', 'w');
        fclose($fp);
    }
    header("Location: bitacora.php?msg=log_reset");
    exit();
}

$logEntries = [];
if (file_exists('bitacora_evaluaciones.csv')) {
    $file = fopen('bitacora_evaluaciones.csv', 'r');
    while (($line = fgetcsv($file)) !== FALSE) {
        // Formato: Timestamp, User, Action, Details
        if (count($line) >= 4) {
            $logEntries[] = $line;
        }
    }
    fclose($file);
    // Ordenar por fecha descendente (asumiendo formato Y-m-d H:i:s al inicio)
    usort($logEntries, function ($a, $b) {
        return strcmp($b[0] ?? '', $a[0] ?? '');
    });
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bitácora - ASRIEL AML SUITE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">

    <style>
        body {
            background-color: #f8f9fa;
        }

        .sidebar {
            min-height: 100vh;
            width: 250px;
            position: fixed;
            top: 0;
            left: 0;
            background-color: #2c3e50;
            color: white;
            transition: all 0.3s;
            z-index: 1000;
        }

        .sidebar a {
            color: rgba(255, 255, 255, 0.9) !important;
            text-decoration: none;
            padding: 12px 20px;
            display: block;
            border-left: 4px solid transparent;
            transition: all 0.2s;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background-color: #34495e;
            color: #fff !important;
            border-left-color: #3498db;
        }

        .sidebar .text-muted {
            color: rgba(255, 255, 255, 0.6) !important;
        }

        .sidebar-header {
            padding: 20px;
            background-color: #1a252f;
            border-bottom: 1px solid #34495e;
        }

        .content {
            margin-left: 250px;
            padding: 20px;
        }

        /* Responsive Sidebar */
        @media (max-width: 768px) {
            .sidebar {
                margin-left: -250px;
            }

            .sidebar.active {
                margin-left: 0;
            }

            .content {
                margin-left: 0;
            }
        }
    </style>
</head>

<body>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h4 class="mb-0 fw-bold">ASRIEL <span class="text-info">AML SUITE</span></h4>
            <small class="text-muted" style="font-size: 0.75rem;">Compliance & GRC V17.1</small>
        </div>
        <a href="index.php"><i class="fas fa-chart-pie me-2"></i> Dashboard</a>
        <a href="evaluar.php"><i class="fas fa-user-check me-2"></i> Evaluación Individual</a>
        <a href="bitacora.php" class="active"><i class="fas fa-history me-2"></i> Bitácora Auditoría</a>
        <a href="resultado_matriz_riesgo.csv" target="_blank"><i class="fas fa-file-csv me-2"></i> Descargar Data</a>

        <div class="mt-auto p-3 fixed-bottom" style="width: 250px; border-top: 1px solid #465a6e;">
            <div class="d-flex align-items-center text-light">
                <div class="flex-grow-1">
                    <div class="fw-bold small"><?php echo htmlspecialchars($_SESSION['username'] ?? 'Oficial'); ?></div>
                    <div class="small text-muted">En Línea</div>
                </div>
                <a href="index.php?action=logout" class="text-white p-0 border-0" title="Cerrar Sesión"><i
                        class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </div>

    <!-- Content -->
    <div class="content">
        <!-- Mobile Toggle -->
        <button class="btn btn-primary d-md-none mb-3"
            onclick="document.getElementById('sidebar').classList.toggle('active')">
            <i class="fas fa-bars"></i> Menú
        </button>

        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="fw-bold text-dark mb-1">Bitácora de Auditoría</h2>
                    <p class="text-muted mb-0 small">Registro inmutable de evaluaciones</p>
                </div>
                <a href="bitacora.php?action=reset_bitacora" class="btn btn-outline-danger btn-sm"
                    onclick="return confirm('¿Archivar log actual e iniciar uno nuevo?')">
                    <i class="fas fa-archive me-2"></i> Resetear y Archivar Log
                </a>
            </div>

            <?php if (isset($_GET['msg']) && $_GET['msg'] === 'log_reset'): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> Log archivado correctamente.</div>
            <?php endif; ?>

            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body">
                    <div class="table-responsive">
                        <table id="auditTable" class="table table-hover align-middle mb-0" style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th>Fecha</th>
                                    <th>Usuario</th>
                                    <th>Acción</th>
                                    <th>Detalles</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($logEntries as $entry): ?>
                                    <tr>
                                        <td style="width: 15%"><small
                                                class="text-muted"><?php echo htmlspecialchars($entry[0] ?? ''); ?></small>
                                        </td>
                                        <td style="width: 15%">
                                            <strong><?php echo htmlspecialchars($entry[1] ?? ''); ?></strong>
                                        </td>
                                        <td style="width: 15%"><span
                                                class="badge bg-light text-dark border"><?php echo htmlspecialchars($entry[2] ?? ''); ?></span>
                                        </td>
                                        <td class="small"><?php echo htmlspecialchars($entry[3] ?? ''); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- History Section -->
            <div class="card border-0 shadow-sm mt-4">
                <div class="card-header bg-white fw-bold text-secondary">
                    <i class="fas fa-history me-2"></i> Archivos Históricos
                </div>
                <ul class="list-group list-group-flush">
                    <?php
                    if (is_dir('history')) {
                        $files = scandir('history');
                        $found = false;
                        foreach ($files as $f) {
                            if (strpos($f, 'bitacora_evaluaciones') !== false) {
                                $found = true;
                                echo '<li class="list-group-item d-flex justify-content-between align-items-center">';
                                echo '<span><i class="fas fa-file-csv me-2 text-success"></i> ' . $f . '</span>';
                                echo '<a href="history/' . $f . '" class="btn btn-sm btn-light" download><i class="fas fa-download"></i></a>';
                                echo '</li>';
                            }
                        }
                        if (!$found)
                            echo '<li class="list-group-item text-muted">No hay archivos históricos.</li>';
                    }
                    ?>
                </ul>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function () {
            $('#auditTable').DataTable({
                language: {
                    url: '//cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json'
                },
                order: [[0, 'desc']]
            });
        });
    </script>
</body>

</html>