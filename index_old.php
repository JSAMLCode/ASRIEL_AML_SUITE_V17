<?php
require_once 'auth.php';
checkLogin(); // Enforce Global Login

require_once 'risk_engine.php';

// Debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Lógica de Cerrar Sesión
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_destroy();
    header("Location: index.php");
    exit;
}

$msg = "";
$stats = ['total' => 0, 'bajo' => 0, 'medio' => 0, 'alto' => 0, 'pep' => 0, 'inusual' => 0];
$jurisdicciones = ['Panama' => 0, 'Extranjero' => 0];

// Logic to Clear Database (Reset)
if (isset($_GET['action']) && $_GET['action'] === 'reset_db') {
    if (file_exists('resultado_matriz_riesgo.csv')) {
        unlink('resultado_matriz_riesgo.csv');
    }
    header("Location: index.php?msg=db_reset");
    exit;
}

// 1. EJECUTAR PROCESO BATCH (Al presionar el botón)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_batch'])) {
    set_time_limit(300); // 5 Minutes
    file_put_contents('debug_batch.txt', date('Y-m-d H:i:s') . " - Inicio Batch Process\n", FILE_APPEND);

    try {
        // Instancia del motor V17 (Corrección: No llamar estáticamente)
        if (!class_exists('RiskEngine')) {
            throw new Exception("Clase RiskEngine no encontrada.");
        }
        $engine = new RiskEngine();
        $res = $engine->runBatch();

        file_put_contents('debug_batch.txt', date('Y-m-d H:i:s') . " - Resultado: " . print_r($res, true) . "\n", FILE_APPEND);

        if ($res['status'] == 'success') {
            $msg = "Proceso Batch Finalizado: " . $res['stats']['total'] . " expedientes actualizados.";
        } else {
            $msg = "Error: " . $res['msg'];
        }
    } catch (Throwable $e) {
        $msg = "Error Crítico: " . $e->getMessage();
        file_put_contents('debug_batch.txt', date('Y-m-d H:i:s') . " - Exception: " . $e->getMessage() . "\n", FILE_APPEND);
    }
}

// 2. LECTURA DE DATOS PARA DASHBOARD
// Leemos el CSV generado para nutrir las gráficas y KPIs
if (file_exists('resultado_matriz_riesgo.csv')) {
    $f = fopen('resultado_matriz_riesgo.csv', 'r');
    if ($f) {
        fgets($f); // Saltar encabezados

        while ($row = fgetcsv($f, 0, ',')) {
            if (count($row) < 4)
                continue;

            $stats['total']++;
            $riesgo = strtoupper($row[3]);
            // Limpieza del monto
            $montoRaw = $row[4] ?? '0';
            $monto = (float) str_replace([',', '$', ' '], '', $montoRaw);

            // Nueva Columna Pais (Index 5)
            $pais = mb_strtolower($row[5] ?? 'Panama');

            // Clasificación de Riesgo para Gráficos
            if (strpos($riesgo, 'BAJO') !== false) {
                $stats['bajo']++;
            } elseif (strpos($riesgo, 'MEDIO') !== false) {
                $stats['medio']++;
            } else {
                $stats['alto']++;
            }

            // Clasificación Geográfica REAL
            if (strpos($pais, 'panam') !== false) {
                $jurisdicciones['Panama']++;
            } else {
                $jurisdicciones['Extranjero']++;
            }

            // Contador de PEPs
            if (strpos($riesgo, 'PEP') !== false) {
                $stats['pep']++;
            }

            // ALERTA DE OPERACIÓN INUSUAL (Lógica Pirani/Auditoría)
            // Cliente de Riesgo ALTO con monto > $2,000
            if (strpos($riesgo, 'ALTO') !== false && $monto > 2000) {
                $stats['inusual']++;
            }
        }
        fclose($f);
    }
}

?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ASRIEL GRC | Dashboard</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        body {
            background-color: #f4f6f9;
            font-family: 'Segoe UI', sans-serif;
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Navigation */
        .sidebar {
            width: 260px;
            background: #2c3e50;
            color: #fff;
            padding-top: 20px;
            flex-shrink: 0;
            display: flex;
            flex-direction: column;
        }

        .sidebar-header {
            padding: 0 20px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 20px;
        }

        .sidebar a {
            display: block;
            color: #bdc3c7;
            padding: 12px 20px;
            text-decoration: none;
            border-left: 4px solid transparent;
            transition: 0.3s;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: #34495e;
            color: #fff;
            border-left-color: #3498db;
        }

        .sidebar i {
            margin-right: 10px;
            width: 20px;
            text-align: center;
        }

        /* Sidebar Text Overrides */
        .sidebar a {
            color: rgba(255, 255, 255, 0.9) !important;
        }

        .sidebar a:hover,
        .sidebar a.active {
            color: #fff !important;
        }

        .sidebar .text-muted {
            color: rgba(255, 255, 255, 0.6) !important;
        }

        .mt-auto {
            margin-top: auto;
        }

        /* Main Content */
        .content {
            flex: 1;
            padding: 30px;
            overflow-y: auto;
        }

        /* Cards & KPIs */
        .kpi-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            position: relative;
            overflow: hidden;
            height: 100%;
            border-left: 5px solid #ccc;
            transition: transform 0.2s;
        }

        .kpi-card:hover {
            transform: translateY(-3px);
        }

        .kpi-value {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 0;
            line-height: 1.2;
        }

        .kpi-label {
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #6c757d;
            font-weight: 600;
        }

        .kpi-icon {
            position: absolute;
            right: 20px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 3rem;
            opacity: 0.1;
        }

        /* Status Colors */
        .border-primary {
            border-color: #3498db !important;
        }

        .border-success {
            border-color: #27ae60 !important;
        }

        .border-warning {
            border-color: #f39c12 !important;
        }

        .border-danger {
            border-color: #c0392b !important;
        }

        .text-primary {
            color: #3498db !important;
        }

        .text-success {
            color: #27ae60 !important;
        }

        .text-warning {
            color: #f39c12 !important;
        }

        .text-danger {
            color: #c0392b !important;
        }

        /* Widgets */
        .widget-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            height: 100%;
        }

        .widget-title {
            font-size: 1rem;
            font-weight: 700;
            color: #34495e;
            margin-bottom: 15px;
            border-bottom: 2px solid #f0f2f5;
            padding-bottom: 10px;
        }
    </style>
</head>

<body>

    <!-- Sidebar Menu -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h4 class="mb-0 fw-bold">ASRIEL <span class="text-info">AML SUITE</span></h4>
            <small class="text-muted" style="font-size: 0.75rem;">Compliance & GRC V17.1</small>
        </div>
        <a href="index.php" class="active"><i class="fas fa-chart-pie"></i> Dashboard</a>
        <a href="evaluar.php"><i class="fas fa-user-check"></i> Evaluación Individual</a>
        <a href="bitacora.php"><i class="fas fa-history"></i> Bitácora Auditoría</a>
        <a href="resultado_matriz_riesgo.csv" target="_blank"><i class="fas fa-file-csv"></i> Descargar Data</a>

        <div class="mt-auto p-3 border-top border-secondary">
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

    <!-- Main Content Area -->
    <div class="content">

        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold text-dark mb-0">Panel de Control de Riesgo</h2>
                <p class="text-muted mb-0">Monitoreo de cartera y alertas tempranas</p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if (file_exists('resultado_matriz_riesgo.csv')): ?>
                    <a href="index.php?action=reset_db" class="btn btn-outline-danger shadow-sm fw-bold"
                        onclick="return confirm('¿Estás seguro de reiniciar la base de datos de riesgo? Esto borrará los resultados actuales.')">
                        <i class="fas fa-trash-alt me-2"></i> Reset
                    </a>
                <?php endif; ?>
                <form method="POST" id="batchForm" class="m-0" action="index.php">
                    <input type="hidden" name="run_batch" value="1">
                    <button type="button" class="btn btn-primary shadow-sm fw-bold" onclick="startBatchProcess()">
                        <i class="fas fa-sync-alt me-2"></i> Procesar Cartera
                    </button>
                </form>
            </div>
        </div>

        <!-- Feedback Message -->
        <?php if ($msg): ?>
            <div class="alert alert-success shadow-sm border-0 mb-4 d-flex align-items-center">
                <i class="fas fa-check-circle fs-4 me-3"></i>
                <div><?php echo $msg; ?></div>
            </div>
        <?php endif; ?>

        <!-- KPI Cards Row -->
        <div class="row g-4 mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="kpi-card border-primary">
                    <div class="kpi-value text-primary"><?php echo $stats['total']; ?></div>
                    <div class="kpi-label">Clientes Totales</div>
                    <i class="fas fa-users kpi-icon text-primary"></i>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="kpi-card border-success">
                    <div class="kpi-value text-success"><?php echo $stats['bajo']; ?></div>
                    <div class="kpi-label">Riesgo Bajo</div>
                    <i class="fas fa-shield-alt kpi-icon text-success"></i>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="kpi-card border-warning">
                    <div class="kpi-value text-warning"><?php echo $stats['medio']; ?></div>
                    <div class="kpi-label">Riesgo Medio</div>
                    <i class="fas fa-exclamation-triangle kpi-icon text-warning"></i>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="kpi-card border-danger">
                    <div class="kpi-value text-danger"><?php echo $stats['alto']; ?></div>
                    <div class="kpi-label">Riesgo Alto</div>
                    <i class="fas fa-radiation kpi-icon text-danger"></i>
                </div>
            </div>
        </div>

        <!-- Analytics Section -->
        <div class="row g-4">

            <!-- Risk Distribution Chart -->
            <div class="col-lg-5">
                <div class="widget-card">
                    <h5 class="widget-title">Distribución de la Cartera</h5>
                    <div style="height: 300px; position: relative;">
                        <canvas id="riskPieChart"></canvas>
                    </div>
                    <div class="mt-3 text-center small text-muted">
                        Distribución porcentual por nivel de riesgo calculado.
                    </div>
                </div>
            </div>

            <!-- Heatmap & Alerts -->
            <div class="col-lg-7">
                <div class="row g-4 h-100">

                    <!-- Heatmap Widget -->
                    <div class="col-12">
                        <div class="widget-card">
                            <h5 class="widget-title">Mapa de Calor: Jurisdicción</h5>
                            <div class="row g-2">
                                <div class="col-12 mb-2 small text-muted">Concentración de riesgo por nacionalidad:
                                </div>

                                <div class="col-md-6">
                                    <div
                                        class="p-3 bg-success bg-opacity-10 rounded border border-success text-center h-100">
                                        <h4 class="text-success fw-bold mb-0"><?php echo $jurisdicciones['Panama']; ?>
                                        </h4>
                                        <small class="fw-bold d-block text-uppercase">Panamá (Local)</small>
                                        <div class="progress mt-2" style="height: 6px;">
                                            <div class="progress-bar bg-success"
                                                style="width: <?php echo ($stats['total'] > 0 ? ($jurisdicciones['Panama'] / $stats['total']) * 100 : 0); ?>%">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div
                                        class="p-3 bg-danger bg-opacity-10 rounded border border-danger text-center h-100">
                                        <h4 class="text-danger fw-bold mb-0">
                                            <?php echo $jurisdicciones['Extranjero']; ?>
                                        </h4>
                                        <small class="fw-bold d-block text-uppercase">Extranjero (Otras)</small>
                                        <div class="progress mt-2" style="height: 6px;">
                                            <div class="progress-bar bg-danger"
                                                style="width: <?php echo ($stats['total'] > 0 ? ($jurisdicciones['Extranjero'] / $stats['total']) * 100 : 0); ?>%">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Critical Alerts Widget -->
                    <div class="col-12">
                        <div class="widget-card border-danger border-top border-4">
                            <h5 class="widget-title text-danger"><i class="fas fa-bell me-2"></i>Alertas de Operaciones
                                Inusuales</h5>

                            <div class="d-flex align-items-center mb-3">
                                <div class="display-4 fw-bold text-danger me-4"><?php echo $stats['inusual']; ?></div>
                                <div>
                                    <div class="fw-bold text-dark">Casos Detectados</div>
                                    <small class="text-muted">Perfil Alto Riesgo + Monto > $2,000</small>
                                </div>
                            </div>

                            <div class="alert alert-light border small mb-0">
                                <strong>Lógica de Detección Automática:</strong>
                                <ul class="mb-0 ps-3 mt-1">
                                    <li><strong>PEP Activo:</strong> <?php echo $stats['pep']; ?> casos identificados.
                                    </li>
                                    <li><strong>Mitigación Fallida:</strong> Clientes de factoring sin condiciones de
                                        seguridad.</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>

    </div>

    </div>

    <!-- Progress Modal -->
    <div class="modal fade" id="progressModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-body text-center p-5">
                    <div class="mb-4">
                        <i class="fas fa-circle-notch fa-spin fa-3x text-primary"></i>
                    </div>
                    <h4 class="fw-bold mb-3 text-dark">Procesando Cartera de Clientes</h4>
                    <p class="text-muted mb-4">Actualizando perfiles de riesgo y calculando matrices...</p>
                    <div class="progress" style="height: 25px;">
                        <div id="progressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success"
                            role="progressbar" style="width: 0%">0%</div>
                    </div>
                    <small id="progressText" class="text-muted mt-3 d-block">Iniciando motor de riesgo...</small>
                </div>
            </div>
        </div>
    </div>

    <script>
        const ctx = document.getElementById('riskPieChart').getContext('2d');
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['Bajo Riesgo', 'Medio Riesgo', 'Alto Riesgo'],
                datasets: [{
                    data: [<?php echo $stats['bajo']; ?>, <?php echo $stats['medio']; ?>, <?php echo $stats['alto']; ?>],
                    backgroundColor: [
                        '#27ae60', // Verde
                        '#f39c12', // Naranja
                        '#c0392b'  // Rojo
                    ],
                    borderWidth: 0,
                    hoverOffset: 10
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '60%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { usePointStyle: true, padding: 20, font: { size: 12 } }
                    }
                }
            }
        });



        // Progress Bar Logic - NEW FUNCTION
        function startBatchProcess() {
            const form = document.getElementById('batchForm');

            // Show Modal
            try {
                const modalEl = document.getElementById('progressModal');
                const modal = new bootstrap.Modal(modalEl);
                modal.show();
            } catch (err) {
                console.error("Modal Error:", err);
                form.submit();
                return;
            }

            const bar = document.getElementById('progressBar');
            const txt = document.getElementById('progressText');
            let width = 0;

            // Start Animation
            const interval = setInterval(function () {
                if (width >= 90) {
                    clearInterval(interval);
                    txt.innerText = "Procesando datos (Esto puede tardar unos segundos)...";
                } else {
                    width += 5;
                    bar.style.width = width + '%';
                    bar.innerText = width + '%';

                    if (width > 30) txt.innerText = "Analizando Transacciones (Factor Historia)...";
                    if (width > 60) txt.innerText = "Evaluando Riesgos (PEP / Jurisdicción)...";
                }
            }, 100);

            // Submit logic
            setTimeout(function () {
                form.submit();
            }, 1000);
        }
    </script>

</body>

</html>