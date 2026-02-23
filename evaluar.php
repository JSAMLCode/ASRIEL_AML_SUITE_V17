<?php
require_once 'auth.php';
require_once 'risk_engine.php';

checkLogin();

$riskEngine = new RiskEngine();
$factors = $riskEngine->getFactors();
$result = null;

// Helper to get selected attributes for re-filling form
$getVal = function ($key) use ($result) {
    if ($result && isset($result['details'][$key])) return $result['details'][$key]['score']; // Value used map 
    return '';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    // Calculate Score
    $calculation = $riskEngine->calculateScore($data);

    // Prepare Data for Log
    $logData = [
        'client_name' => $_POST['client_name'] ?? 'Cliente Desconocido',
        'client_id' => $_POST['client_id'] ?? 'N/A',
        'monto' => $_POST['monto'] ?? 0,
        'pais' => $_POST['pais'] ?? 'Panamá'
    ];

    $riskEngine->logEvaluation($logData, $calculation);
    $result = $calculation;
    // Merge result data back into post for form persistence if needed, or just show result.
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Evaluación Individual - ASRIEL AML SUITE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
    <style>
        body { background-color: #f8f9fa; }
        .sidebar { min-height: 100vh; width: 250px; position: fixed; top: 0; left: 0; background-color: #2c3e50; color: white; transition: all 0.3s; z-index: 1000;}
        /* Sidebar Text Overrides */
        .sidebar a { color: rgba(255, 255, 255, 0.9) !important; text-decoration: none; padding: 12px 20px; display: block; border-left: 4px solid transparent; transition: all 0.2s; }
        .sidebar a:hover, .sidebar a.active { background-color: #34495e; color: #fff !important; border-left-color: #3498db; }
        .sidebar .text-muted { color: rgba(255, 255, 255, 0.6) !important; }
        .sidebar-header { padding: 20px; background-color: #1a252f; border-bottom: 1px solid #34495e; }
        
        .content { margin-left: 250px; padding: 20px; }
        
        /* Print Styles */
        /* Print Styles Optimized for Single Page */
        @media print {
            @page { margin: 0.3cm; size: auto; }
            body { background: white; font-size: 10px; -webkit-print-color-adjust: exact; }
            
            .sidebar, .d-print-none, .btn, .text-muted.small.fst-italic { display: none !important; }
            .content { margin: 0; padding: 0; width: 100%; }
            .container-fluid { padding: 0; max-width: 100%; }
            
            .card { border: none !important; box-shadow: none !important; margin-bottom: 0 !important; }
            .card-header { padding: 2px 0 !important; border-bottom: 1px solid #000 !important; background: none !important; }
            .card-body { padding: 0 !important; }
            
            h5, h4 { font-size: 11px !important; margin: 0 !important; }
            h6 { font-size: 10px !important; margin-top: 2px !important; margin-bottom: 2px !important; }
            
            .form-control, .form-select { 
                border: none; padding: 0 !important; height: auto !important; background: none !important; 
                font-size: 10px !important; font-weight: bold; color: #000;
                appearance: none; -webkit-appearance: none; pointer-events: none;
                margin-bottom: 0 !important;
            }
            .input-group-text { display: none; }
            
            /* Compact Risk Factors Grid */
            .mb-4 { margin-bottom: 10px !important; }
            .p-2.bg-light { padding: 2px !important; background: none !important; border: none !important; margin-bottom: 5px !important; }
            .border-start { border: none !important; }
            
            .active-factor-grid {
                display: grid;
                grid-template-columns: repeat(2, 1fr); /* 2 Columns */
                gap: 8px;
            }
            .active-factor-grid .col-md-12 { width: 100% !important; }
            .active-factor-grid .card { border: 1px solid #eee !important; padding: 5px; }
            .active-factor-grid label { font-size: 10px; margin-bottom: 0; }
            
            /* Signatures Compact */
            .signature-section { margin-top: 20px !important; padding-top: 10px; }
            .signature-line { border-bottom: 1px solid #000; width: 70%; margin: 0 auto 5px; }
            
            .client-info-grid {
                display: grid !important;
                grid-template-columns: repeat(6, 1fr) !important;
                gap: 10px !important;
            }
            .client-info-grid .col-md-6 { grid-column: span 3 !important; width: 100% !important; margin: 0 !important; }
            .client-info-grid .col-md-4 { grid-column: span 2 !important; width: 100% !important; margin: 0 !important; }

            /* Footer Compact */
            .print-summary { 
                padding: 2px !important; margin-bottom: 5px !important; border: 1px solid #ccc !important;
                font-size: 9px;
            }
            .print-summary table { margin: 0; }
            .print-summary td { padding: 4px 2px !important; }
            
            .risk-value-print {
                font-weight: 900 !important;
                font-size: 14px !important;
                text-transform: uppercase;
                border: 2px solid #000 !important;
                padding: 4px 12px !important;
                display: inline-block !important;
                margin-top: 2px;
                color: #000;
            }
            .risk-low { background-color: #d1e7dd !important; border-color: #0f5132 !important; color: #0f5132 !important; }
            .risk-medium { background-color: #fff3cd !important; border-color: #856404 !important; color: #856404 !important; }
            .risk-high { background-color: #f8d7da !important; border-color: #721c24 !important; color: #721c24 !important; }
            
            .print-comments {
                min-height: 40px !important;
                margin-top: 5px !important;
                padding: 4px !important;
                font-size: 10px;
                border: 1px solid #ccc !important;
            }
            
            /* Hide empty spacing */
            hr { margin: 5px 0; }
            .alert { padding: 5px; margin-bottom: 10px; }
            .alert i { font-size: 1.2rem !important; }
        }

        /* Responsive Sidebar */
        @media (max-width: 768px) {
            .sidebar { margin-left: -250px; }
            .sidebar.active { margin-left: 0; }
            .content { margin-left: 0; }
        }
    </style>
</head>

<body>

    <!-- Sidebar -->
    <div class="sidebar d-print-none" id="sidebar">
        <div class="sidebar-header">
            <h4 class="mb-0 fw-bold">ASRIEL <span class="text-info">AML SUITE</span></h4>
            <small class="text-muted" style="font-size: 0.75rem;">Compliance & GRC V17.1</small>
        </div>
        <a href="index.php"><i class="fas fa-chart-pie me-2"></i> Dashboard</a>
        <a href="evaluar.php" class="active"><i class="fas fa-user-check me-2"></i> Evaluación Individual</a>
        <a href="bitacora.php"><i class="fas fa-history me-2"></i> Bitácora Auditoría</a>
        <a href="resultado_matriz_riesgo.csv" target="_blank"><i class="fas fa-file-csv me-2"></i> Descargar Data</a>

        <div class="mt-auto p-3 fixed-bottom" style="width: 250px; border-top: 1px solid #465a6e;">
            <div class="d-flex align-items-center text-light">
                <div class="flex-grow-1">
                    <div class="fw-bold small"><?php echo htmlspecialchars($_SESSION['username'] ?? 'Oficial'); ?></div>
                    <div class="small text-muted">En Línea</div>
                </div>
                <a href="index.php?action=logout" class="text-white p-0 border-0" title="Cerrar Sesión"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </div>

    <!-- Content -->
    <div class="content">
        <!-- Mobile Toggle -->
        <button class="btn btn-primary d-md-none mb-3 d-print-none" onclick="document.getElementById('sidebar').classList.toggle('active')">
            <i class="fas fa-bars"></i> Menú
        </button>

        <div class="container-fluid">
            
            <!-- Result Alert -->
            <?php if ($result): ?>
                <div class="alert alert-<?php echo ($result['level'] == 'Alto') ? 'danger' : (($result['level'] == 'Medio') ? 'warning' : 'success'); ?> border-0 shadow-sm mb-4 d-print-none">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-shield-alt fs-1 me-4"></i>
                        <div>
                            <h4 class="alert-heading fw-bold mb-1">Riesgo <?php echo $result['level']; ?> Confirmado</h4>
                            <p class="mb-0">Score Calculado: <strong><?php echo $result['score']; ?></strong> | Fecha: <?php echo date('d/m/Y H:i:s'); ?></p>
                        </div>
                        <div class="ms-auto d-print-none">
                            <button onclick="window.print()" class="btn btn-light fw-bold shadow-sm">
                                <i class="fas fa-print me-2"></i> Imprimir Informe
                            </button>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Form -->
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3 border-bottom">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0 fw-bold text-primary"><i class="fas fa-file-contract me-2"></i> Formulario de Debida Diligencia (DDR)</h5>
                        <img src="https://via.placeholder.com/100x30?text=ASRIEL+GRC" alt="Logo" class="d-none d-print-block" style="height: 30px;">
                    </div>
                </div>
                <div class="card-body p-4">
                    <form method="POST">
                        <!-- Client Info -->
                        <h6 class="text-secondary text-uppercase fw-bold mb-3 small pt-2">Información del Cliente</h6>
                        <div class="row g-3 mb-4 client-info-grid">
                            <div class="col-md-6">
                                <label class="form-label fw-bold small">Nombre Completo</label>
                                <input type="text" name="client_name" class="form-control" required 
                                       value="<?php echo htmlspecialchars($_POST['client_name'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small">Identificación / RUC</label>
                                <input type="text" name="client_id" class="form-control" required
                                       value="<?php echo htmlspecialchars($_POST['client_id'] ?? ''); ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold small">Monto Solicitado (USD)</label>
                                <div class="input-group">
                                    <span class="input-group-text">$</span>
                                    <input type="number" step="0.01" name="monto" class="form-control" placeholder="0.00"
                                           value="<?php echo htmlspecialchars($_POST['monto'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold small">País de Residencia</label>
                                <input type="text" name="pais" class="form-control" placeholder="Ej. Panamá" 
                                       value="<?php echo htmlspecialchars($_POST['pais'] ?? 'Panamá'); ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold small">Producto</label>
                                <select class="form-select" disabled>
                                    <option>Factoring / Préstamo</option>
                                </select>
                            </div>
                        </div>

                        <hr class="my-4 text-muted">

                        <!-- Risk Factors -->
                        <h6 class="text-secondary text-uppercase fw-bold mb-3 small">Evaluación de Factores de Riesgo</h6>
                        
                        <?php 
                        // Group factors
                        $grouped = [];
                        foreach ($factors as $f) { $grouped[$f['category'] ?? 'General'][] = $f; }
                        ?>

                        <?php foreach ($grouped as $cat => $items): ?>
                            <div class="mb-4">
                                <div class="p-2 bg-light rounded border-start border-4 border-primary mb-3">
                                    <span class="fw-bold text-dark"><?php echo $cat; ?></span>
                                </div>
                                <div class="row g-3 active-factor-grid">
                                    <?php foreach ($items as $item): ?>
                                        <div class="col-md-12">
                                            <div class="card h-100 border-0 shadow-sm bg-white">
                                                <div class="card-body p-3">
                                                    <label class="form-label fw-bold text-dark mb-1">
                                                        <?php echo $item['name']; ?>
                                                    </label>
                                                    <p class="text-muted small mb-2 fst-italic">Seleccione el criterio técnico aplicable.</p>
                                                    
                                                    <select name="<?php echo $item['id']; ?>" class="form-select border-secondary-subtle">
                                                        <option value="" disabled selected>-- Seleccionar Criterio --</option>
                                                        <?php foreach ($item['options'] as $opt): ?>
                                                            <option value="<?php echo $opt['value']; ?>" 
                                                                <?php echo (isset($_POST[$item['id']]) && $_POST[$item['id']] == $opt['value']) ? 'selected' : ''; ?>>
                                                                <?php echo $opt['label']; ?> (<?php echo $opt['score']; ?> pts)
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <!-- Buttons -->
                        <div class="d-grid gap-2 d-md-flex justify-content-md-end mt-4 d-print-none">
                            <a href="evaluar.php" class="btn btn-outline-secondary me-md-2">Limpiar</a>
                            <button type="submit" class="btn btn-primary px-5 fw-bold shadow">
                                <i class="fas fa-calculator me-2"></i> Calcular Riesgo
                            </button>
                        </div>
                    </form>

                    <!-- Print Only: Signatures -->
                    <div class="d-none d-print-block mt-5 pt-5">
                         <!-- Result Summary for Print -->
                         <div class="print-summary rounded">
                            <h5 class="fw-bold fs-6 mb-1">Resumen de Evaluación</h5>
                            <table class="table table-sm table-borderless mb-0">
                                <tr>
                                    <td><strong>Nivel de Riesgo Calculado:</strong></td>
                                    <td>
                                        <?php 
                                            $riskLevel = $result['level'] ?? 'N/A';
                                            $riskClass = 'risk-low';
                                            if ($riskLevel === 'Medio') $riskClass = 'risk-medium';
                                            if ($riskLevel === 'Alto' || $riskLevel === 'PEP') $riskClass = 'risk-high';
                                        ?>
                                        <div class="risk-value-print <?php echo $riskClass; ?>">
                                            <?php echo $riskLevel; ?> (Score: <?php echo $result['score'] ?? '0'; ?>)
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <td><strong>Evaluado Por:</strong></td>
                                    <td><?php echo htmlspecialchars($_SESSION['username']); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Fecha:</strong></td>
                                    <td><?php echo date('d/m/Y H:i:s'); ?></td>
                                </tr>
                            </table>
                         </div>

                        <div class="row signature-section">
                            <div class="col-6 text-center">
                                <div class="signature-line"></div>
                                <p class="mb-0 fw-bold">Oficial de Cumplimiento</p>
                                <small class="text-muted">Firma y Sello</small>
                            </div>
                            <div class="col-6 text-center">
                                <div class="signature-line"></div>
                                <p class="mb-0 fw-bold">Oficial de Crédito / Gerencia</p>
                                <small class="text-muted">Aprobación Final</small>
                            </div>
                        </div>
                        <div class="print-comments rounded">
                            <strong>Comentarios Finales:</strong>
                        </div>
                        <div class="text-center mt-3">
                            <small class="text-muted">ASRIEL AML SUITE - Reporte Generado Automáticamente</small>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>