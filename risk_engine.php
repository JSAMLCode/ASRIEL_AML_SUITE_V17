<?php
class RiskEngine
{
    private $matrix;
    private $factors;

    public function __construct($schemaPath = 'risk_matrix_schema_v16.json')
    {
        if (!file_exists($schemaPath)) {
            // Fallback empty schema if file missing to avoid crash, or die.
            // Die is safer for GRC.
            die("Error crítico: No se encuentra el esquema de la matriz de riesgo ($schemaPath).");
        }
        $json = file_get_contents($schemaPath);
        $this->matrix = json_decode($json, true);
        $this->factors = [];
        if (isset($this->matrix['factors'])) {
            foreach ($this->matrix['factors'] as $factor) {
                $this->factors[$factor['id']] = $factor;
            }
        }
    }

    public function calculateScore($data)
    {
        $totalWeight = 0;
        $weightedSum = 0;
        $details = [];
        $isPep = false;

        // --- Regla de Oro 2 (PEP) ---
        if (isset($data['pep']) && (stripos($data['pep'], 'si') !== false || $data['pep'] === 'YES' || $data['pep'] == 1)) {
            $isPep = true;
        }

        foreach ($this->factors as $factor) {
            $factorId = $factor['id'];
            $score = 0;
            $weight = $factor['weight'];
            $note = "";
            $selectedLabel = "No Seleccionado / Datos Faltantes";

            // NEW LOGIC: Simple Weighted Sum based on 5 Factors Schema
            // Default to safe score (1)
            $score = 1;

            // Check manual score override
            if (isset($data[$factorId . '_score'])) {
                $score = (float) $data[$factorId . '_score'];
                $selectedLabel = "Manual Override: $score";
            }
            // Check value selection mapping
            elseif (isset($data[$factorId]) && isset($factor['options'])) {
                foreach ($factor['options'] as $opt) {
                    // Loose comparison for values (int vs string)
                    if ($opt['value'] == $data[$factorId]) {
                        $score = $opt['score'];
                        $selectedLabel = $opt['label'];

                        // Detect PEP from Option Label or Value (Specific to factor_profile value 5)
                        if (stripos($opt['label'], 'PEP') !== false || ($factorId === 'factor_profile' && $opt['value'] == '5')) {
                            $isPep = true;
                        }
                        break;
                    }
                }
            } else {
                // Fallback if data missing: Medium Risk (3) to avoid False Negatives
                $score = 3;
            }

            // Cap between 1 and 5
            $score = max(1, min(5, $score));


            $details[$factorId] = [
                'name' => $factor['name'],
                'score' => $score,
                'weight' => $weight,
                'weighted_score' => $score * $weight,
                'selected_label' => $selectedLabel,
                'note' => $note
            ];

            $weightedSum += $score * $weight;
            $totalWeight += $weight;
        }

        $finalScore = ($totalWeight > 0) ? $weightedSum / $totalWeight : 1;

        if ($isPep) {
            $finalScore = 5; // Force High Risk
            $details['factor_profile']['note'] = "PEP TRIGGER ACTIVATED"; // Attach note to profile
        }

        return [
            'score' => number_format($finalScore, 2),
            'level' => $this->getRiskLevel($finalScore),
            'details' => $details,
            'is_pep' => $isPep
        ];
    }

    public function getRiskLevel($score)
    {
        // Escala de Clasificación Final (1-5)
        if ($score <= 2.50)
            return 'Bajo';
        if ($score <= 3.99)
            return 'Medio';
        // 4.00 - 5.00
        return 'Alto';
    }

    public function logEvaluation($data, $result)
    {
        $user = $_SESSION['username'] ?? 'System';
        $timestamp = date('Y-m-d H:i:s');
        $action = "Evaluación Individual";

        $clientId = $data['client_id'] ?? 'N/A';
        $clientName = $data['client_name'] ?? 'Desconocido';
        $monto = $data['monto'] ?? 0;
        $pais = $data['pais'] ?? 'Panamá';

        $detailStr = "Cliente: $clientName ($clientId) - Riesgo: " . $result['level'] . " (" . $result['score'] . ")";

        $logLine = [$timestamp, $user, $action, $detailStr];
        $this->writeCsvLine('bitacora_evaluaciones.csv', $logLine);

        // Helper for CSV details
        $fmtDetail = function ($key) use ($result) {
            if (!isset($result['details'][$key]))
                return '-';
            $d = $result['details'][$key];
            return $d['score'] . " - " . strip_tags($d['selected_label']);
        };

        $resultLine = [
            $clientId,
            $clientName,
            $result['score'],
            $result['level'],
            $monto,
            $pais,
            $fmtDetail('factor_profile'),
            $fmtDetail('factor_product'),
            $fmtDetail('factor_channel'),
            $fmtDetail('factor_jurisdiction'),
            $fmtDetail('factor_history'),
            $timestamp,
            $user
        ];
        $this->writeCsvLine('resultado_matriz_riesgo.csv', $resultLine);
    }

    private function writeCsvLine($filename, $fields)
    {
        $fp = fopen($filename, 'a');
        if (flock($fp, LOCK_EX)) {
            fputcsv($fp, $fields);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }

    public function getFactors()
    {
        return $this->factors;
    }

    // --- BATCH PROCESSING ---
    public function runBatch($inputFile = 'reporte_clientes_historico.csv', $outputFile = 'resultado_matriz_riesgo.csv')
    {
        file_put_contents('debug_engine.txt', date('Y-m-d H:i:s') . " - Entering runBatch\n", FILE_APPEND);

        if (!file_exists($inputFile)) {
            file_put_contents('debug_engine.txt', " - Input file missing\n", FILE_APPEND);
            return ['status' => 'error', 'msg' => "No existe el archivo de entrada: $inputFile"];
        }

        $fpIn = fopen($inputFile, 'r');
        if (!$fpIn) {
            file_put_contents('debug_engine.txt', " - Cannot open input\n", FILE_APPEND);
            return ['status' => 'error', 'msg' => "No se pudo abrir $inputFile"];
        }

        $tempOutput = $outputFile . '.tmp';
        $fpOut = fopen($tempOutput, 'w');

        // Headers Detect
        $first = fgets($fpIn);
        rewind($fpIn);
        $delim = (substr_count($first, ';') > substr_count($first, ',')) ? ';' : ',';
        $headers = fgetcsv($fpIn, 0, $delim);

        // Map Headers
        $map = [];
        $clean = function ($s) {
            return strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $s)));
        };
        foreach ($headers as $i => $h)
            $map[$clean($h)] = $i;

        $find = function ($keywords) use ($map, $clean) {
            foreach ($map as $colName => $idx) {
                foreach ($keywords as $kw) {
                    if (strpos($colName, $kw) !== false)
                        return $idx;
                }
            }
            return -1;
        };

        // Indices
        $idx_id = $find(['identifica', 'cedula', 'id']);
        $idx_nom = $find(['nombre', 'cliente']);
        $idx_pep = $find(['pep']);
        $idx_ocup = $find(['ocup', 'cargo', 'profes', 'actividad']); // Added actividad
        $idx_pais = $find(['pais', 'nacional', 'nacionalidad']);
        $idx_vinc = $find(['vinculacion', 'canal', 'producto']);
        $idx_monto = $find(['monto de aprobacion', 'aprobacion', 'monto aprobado', 'original amount', 'monto']);
        $idx_source = $find(['origen', 'fuente', 'source', 'ingreso']);
        $idx_pay = $find(['metodo', 'pay', 'canal', 'via']);
        $idx_trans = $find(['pagadas', 'cuotas pagadas', 'transacciones pagadas']);
        $idx_addr = $find(['direccion', 'address', 'ubicacion', 'residencia']); // New: Address for Zoning
        $idx_type = $find(['tipo', 'person', 'naturaleza']); // New: Natural/Juridica

        // Write Output Header
        fputcsv($fpOut, [
            'ID',
            'Nombre',
            'Score',
            'Riesgo',
            'Monto',
            'Pais',
            'F1: Cliente',
            'F2: Producto',
            'F3: Canal',
            'F4: Jurisdiccion',
            'F5: Historia', // New detailed columns
            'Fecha',
            'Evaluador'
        ]);

        $stats = ['total' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'pep' => 0];
        $user = $_SESSION['username'] ?? 'BatchProcess';

        // Fix Timezone to Panama
        date_default_timezone_set('America/Panama');
        $date = date('Y-m-d H:i:s');

        while (($row = fgetcsv($fpIn, 0, $delim)) !== false) {
            // Check for valid row
            if (count($row) < 3)
                continue;

            // Extract Raw Data
            $rawPep = ($idx_pep >= 0) ? ($row[$idx_pep] ?? 'No') : 'No';
            $rawMonto = ($idx_monto >= 0) ? (float) str_replace(['$', ',', ''], '', $row[$idx_monto] ?? '0') : 0;
            $rawOcup = ($idx_ocup >= 0) ? ($row[$idx_ocup] ?? '') : '';
            $rawPais = ($idx_pais >= 0) ? ($row[$idx_pais] ?? 'Panamá') : 'Panamá';
            $transCount = ($idx_trans >= 0) ? (int) ($row[$idx_trans] ?? 0) : 0;
            $rawSource = ($idx_source >= 0) ? ($row[$idx_source] ?? '') : '';
            $rawAddr = ($idx_addr >= 0) ? ($row[$idx_addr] ?? '') : '';
            $rawType = ($idx_type >= 0) ? ($row[$idx_type] ?? 'Natural') : 'Natural';

            // Sanitize Country
            $cleanPais = trim(mb_convert_encoding($rawPais, 'UTF-8', 'ISO-8859-1'));
            // Logic for visual clean
            $cleanPais = trim(preg_replace('/[^\p{L}\s]/u', '', $cleanPais));
            if (empty($cleanPais))
                $cleanPais = 'Panama';

            // Build Data Array for calculateScore
            $data = [];
            $data['client_name'] = ($idx_nom >= 0) ? ($row[$idx_nom] ?? 'Unknown') : 'Unknown';
            $data['client_id'] = ($idx_id >= 0) ? ($row[$idx_id] ?? 'N/A') : 'N/A';
            $data['pep'] = $rawPep; // Keeps PEP trigger logic working

            // --- MAP TO RISK FACTORS (LOGICA DETALLADA) ---
            $lowerOcup = mb_strtolower($rawOcup, 'UTF-8');
            $lowerSource = mb_strtolower($rawSource, 'UTF-8');
            $lowerAddr = mb_strtolower($rawAddr, 'UTF-8');
            $lowerType = mb_strtolower($rawType, 'UTF-8');
            $lowerPais = mb_strtolower($rawPais, 'UTF-8');

            // 1. FACTOR PERFIL (Cliente)
            // Default: 2 (Asalariado Pyme / Privado)
            $data['factor_profile'] = '2';

            if (stripos($rawPep, 'si') !== false || stripos($rawPep, 'yes') !== false) {
                $data['factor_profile'] = '5'; // PEP
            } elseif (stripos($lowerOcup, 'jubilado') !== false || stripos($lowerOcup, 'pensionado') !== false) {
                $data['factor_profile'] = '1'; // Riesgo Bajo - Jubilado
            } elseif (stripos($lowerOcup, 'independiente') !== false || stripos($lowerOcup, 'comerciante') !== false || stripos($lowerOcup, 'abogado') !== false) {
                $data['factor_profile'] = '4'; // Independiente (Mayor Riesgo)
            } elseif (stripos($lowerOcup, 'gobierno') !== false || stripos($lowerOcup, 'ministerio') !== false || stripos($lowerOcup, 'acp') !== false || stripos($lowerOcup, 'municipio') !== false || stripos($lowerOcup, 'estatal') !== false) {
                $data['factor_profile'] = '1'; // Gobierno strict match (Riesgo Bajo)
            } elseif (stripos($lowerOcup, 'sin ocupacion') !== false || stripos($lowerOcup, 'desempleado') !== false) {
                $data['factor_profile'] = '5'; // Sin ingresos claros
            }

            // 2. FACTOR PRODUCTO (Monto & Tipo)
            // Rules: <1000 (1), 1000-5000 (3), >5000 (5)
            // Special: Commercial (Juridica) -> 5
            if (stripos($lowerType, 'juridica') !== false || stripos($lowerType, 'sociedad') !== false) {
                $data['factor_product'] = '5_commercial'; // Factoring Comercial
            } elseif ($rawMonto > 5000) {
                $data['factor_product'] = '5_high';
            } elseif ($rawMonto >= 1000) {
                $data['factor_product'] = '3';
            } else {
                $data['factor_product'] = '1';
            }

            // 3. FACTOR CANAL
            // Default: 1 (Descuento Directo)
            $data['factor_channel'] = '1';

            // Inference from Source of Funds if Channel missing
            if (stripos($lowerSource, 'salario') !== false) {
                $data['factor_channel'] = '1'; // Planilla
            } elseif (stripos($lowerSource, 'independiente') !== false || stripos($lowerSource, 'comercial') !== false || stripos($lowerSource, 'negocio') !== false) {
                $data['factor_channel'] = '3'; // Likely ACH/Transfer or more manual
            }

            // Explicit overrides from Pay Method column
            if (stripos($row[$idx_pay] ?? '', 'ventanilla') !== false || stripos($row[$idx_pay] ?? '', 'banco') !== false) {
                $data['factor_channel'] = '3'; // Pago Ventanilla
            } elseif (stripos($row[$idx_pay] ?? '', 'efectivo') !== false) {
                $data['factor_channel'] = '5'; // Efectivo
            } elseif (stripos($row[$idx_pay] ?? '', 'ach') !== false || stripos($row[$idx_pay] ?? '', 'transferencia') !== false) {
                $data['factor_channel'] = '2'; // ACH
            }

            // 4. FACTOR JURISDICCION (Address & Country)
            // Default: 2 (Panama Urbano)
            if (stripos($lowerPais, 'venezuela') !== false || stripos($lowerPais, 'colombia') !== false || stripos($lowerPais, 'nicaragua') !== false) {
                $data['factor_jurisdiction'] = '3'; // Extranjero Riesgo Medio
            } elseif (stripos($lowerPais, 'panam') === false) {
                // Cualquier otro pais no Panama
                $data['factor_jurisdiction'] = '3';
            } else {
                // Es Panama - Check Address for High Risk Zones
                if (stripos($lowerAddr, 'darien') !== false || stripos($lowerAddr, 'colon') !== false || stripos($lowerAddr, 'guna') !== false || stripos($lowerAddr, 'embera') !== false) {
                    $data['factor_jurisdiction'] = '4'; // Zona Riesgo
                } else {
                    $data['factor_jurisdiction'] = '2'; // Urbano
                }
            }

            // 5. FACTOR HISTORIA
            // Logic: Based on transaction count
            if ($transCount > 12) {
                $data['factor_history'] = '1'; // Recurrente
            } elseif ($transCount > 0) {
                $data['factor_history'] = '2'; // Nuevo / Poco Historial
            } else {
                $data['factor_history'] = '2'; // Default New
            }


            $res = $this->calculateScore($data);

            // Helper to format detail: Score - Label
            $fmtDetail = function ($key) use ($res) {
                $d = $res['details'][$key];
                return $d['score'] . " - " . strip_tags($d['selected_label']);
            };

            fputcsv($fpOut, [
                $data['client_id'],
                $data['client_name'],
                $res['score'],
                $res['level'],
                $rawMonto, // Add Monto to output
                $cleanPais, // Add Pais to output
                $fmtDetail('factor_profile'),
                $fmtDetail('factor_product'),
                $fmtDetail('factor_channel'),
                $fmtDetail('factor_jurisdiction'),
                $fmtDetail('factor_history'),
                $date,
                $user
            ]);

            $stats['total']++;
            if ($res['level'] === 'Alto')
                $stats['high']++;
            elseif ($res['level'] === 'Medio')
                $stats['medium']++;
            else
                $stats['low']++;

            // PEP Check for stats
            if (stripos($rawPep, 'si') !== false || stripos($rawPep, 'yes') !== false) {
                $stats['pep']++;
            }
        }

        fclose($fpIn);
        fclose($fpOut);

        file_put_contents('debug_engine.txt', " - Finished reading/writing temp file. Stats: " . print_r($stats, true) . "\n", FILE_APPEND);

        // Atomic Replace
        if (copy($tempOutput, $outputFile)) {
            unlink($tempOutput);
            file_put_contents('debug_engine.txt', " - Success copying to $outputFile\n", FILE_APPEND);
            return ['status' => 'success', 'stats' => $stats];
        } else {
            file_put_contents('debug_engine.txt', " - Failed copying to $outputFile\n", FILE_APPEND);
            return ['status' => 'error', 'msg' => 'Error escribiendo archivo final'];
        }
    }
}
?>