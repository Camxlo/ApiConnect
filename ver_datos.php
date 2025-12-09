<?php
/**
 * Visualización de datos guardados en la base de datos
 * Ubicación: C:\xampp\htdocs\api\ver_datos.php
 * URL: http://192.168.20.187/api/ver_datos.php
 */

require_once 'config.php';

// Obtener parámetros
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
$colmena_id = isset($_GET['colmena_id']) ? intval($_GET['colmena_id']) : null;
$format = isset($_GET['format']) && $_GET['format'] === 'json' ? 'json' : 'html';

// Validar límite
if ($limit > 1000) $limit = 1000;
if ($limit < 1) $limit = 10;

try {
    $pdo = getDBConnection();
    if (!$pdo) {
        throw new Exception('No se pudo conectar a la base de datos');
    }
    
    // Construir consulta
    $where_clause = $colmena_id ? "WHERE l.colmena_id = ?" : "";
    $params = $colmena_id ? [$colmena_id] : [];
    
    $sql = "SELECT 
                l.id,
                l.colmena_id,
                c.codigo as colmena_codigo,
                c.nombre as colmena_nombre,
                l.temperatura_externa,
                l.humedad,
                l.temperatura_interna,
                l.co2_level,
                l.timestamp_lectura
            FROM lecturas l
            INNER JOIN colmenas c ON l.colmena_id = c.id
            {$where_clause}
            ORDER BY l.timestamp_lectura DESC
            LIMIT ?";
    
    $params[] = $limit;
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $lecturas = $stmt->fetchAll();
    
    // También obtener información de colmenas
    $stmt_colmenas = $pdo->query("SELECT id, codigo, nombre, ubicacion FROM colmenas ORDER BY codigo");
    $colmenas = $stmt_colmenas->fetchAll();
    
    if ($format === 'json') {
        jsonResponse(true, 'Datos obtenidos correctamente', [
            'lecturas' => $lecturas,
            'colmenas' => $colmenas,
            'total_lecturas' => count($lecturas)
        ]);
    }
    
} catch (Exception $e) {
    if ($format === 'json') {
        jsonResponse(false, 'Error: ' . $e->getMessage(), null, 500);
    }
    $error = $e->getMessage();
}

// Función para traducir niveles de CO2
function translateCO2Level($level) {
    $translations = [
        'VL' => 'Muy Bajo',
        'LO' => 'Bajo',
        'MD' => 'Medio',
        'HI' => 'Alto',
        'VH' => 'Muy Alto',
        'ER' => 'Error'
    ];
    return $translations[$level] ?? $level;
}

// Función para obtener color del nivel CO2
function getCO2Color($level) {
    $colors = [
        'VL' => '#28a745', // Verde
        'LO' => '#6f42c1', // Morado
        'MD' => '#ffc107', // Amarillo
        'HI' => '#fd7e14', // Naranja
        'VH' => '#dc3545', // Rojo
        'ER' => '#6c757d'  // Gris
    ];
    return $colors[$level] ?? '#000000';
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitor de Sensores ESP32</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            background-color: #f5f5f5;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .header {
            text-align: center;
            color: #333;
            border-bottom: 2px solid #007bff;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        
        .stats {
            display: flex;
            justify-content: space-around;
            margin: 20px 0;
            padding: 15px;
            background: #e9ecef;
            border-radius: 5px;
        }
        
        .stat-item {
            text-align: center;
        }
        
        .stat-number {
            font-size: 24px;
            font-weight: bold;
            color: #007bff;
        }
        
        .controls {
            margin: 20px 0;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 5px;
        }
        
        .controls select, .controls button {
            margin: 5px;
            padding: 8px 12px;
            border: 1px solid #ced4da;
            border-radius: 4px;
        }
        
        .controls button {
            background: #007bff;
            color: white;
            cursor: pointer;
        }
        
        .controls button:hover {
            background: #0056b3;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        
        th {
            background-color: #007bff;
            color: white;
            font-weight: bold;
        }
        
        tr:nth-child(even) {
            background-color: #f2f2f2;
        }
        
        tr:hover {
            background-color: #e3f2fd;
        }
        
        .co2-badge {
            padding: 4px 8px;
            border-radius: 12px;
            color: white;
            font-size: 12px;
            font-weight: bold;
        }
        
        .temp-cell {
            font-weight: bold;
        }
        
        .temp-high { color: #dc3545; }
        .temp-low { color: #17a2b8; }
        .temp-normal { color: #28a745; }
        
        .error {
            color: #dc3545;
            text-align: center;
            padding: 20px;
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            border-radius: 5px;
        }
        
        .refresh-info {
            text-align: center;
            color: #6c757d;
            font-size: 14px;
            margin-top: 20px;
        }
        
        @media (max-width: 768px) {
            .container {
                margin: 10px;
                padding: 10px;
            }
            
            table {
                font-size: 12px;
            }
            
            th, td {
                padding: 6px;
            }
        }
    </style>
    <script>
        function refreshData() {
            location.reload();
        }
        
        function changeColmena() {
            const select = document.getElementById('colmenaSelect');
            const colmenaId = select.value;
            const url = new URL(window.location);
            
            if (colmenaId) {
                url.searchParams.set('colmena_id', colmenaId);
            } else {
                url.searchParams.delete('colmena_id');
            }
            
            window.location.href = url.toString();
        }
        
        function changeLimit() {
            const select = document.getElementById('limitSelect');
            const limit = select.value;
            const url = new URL(window.location);
            url.searchParams.set('limit', limit);
            window.location.href = url.toString();
        }
        
        // Auto-refresh cada 30 segundos
        setInterval(refreshData, 30000);
    </script>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🐝 Monitor de Sensores ESP32 - Colmenas</h1>
            <p>Sistema de Monitoreo Ambiental en Tiempo Real</p>
        </div>
        
        <?php if (isset($error)): ?>
            <div class="error">
                <strong>Error:</strong> <?= htmlspecialchars($error) ?>
            </div>
        <?php else: ?>
            
            <div class="stats">
                <div class="stat-item">
                    <div class="stat-number"><?= count($lecturas) ?></div>
                    <div>Lecturas Mostradas</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?= count($colmenas) ?></div>
                    <div>Colmenas Registradas</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?= $lecturas ? date('H:i:s', strtotime($lecturas[0]['timestamp_lectura'])) : 'N/A' ?></div>
                    <div>Última Lectura</div>
                </div>
            </div>
            
            <div class="controls">
                <label>Colmena:</label>
                <select id="colmenaSelect" onchange="changeColmena()">
                    <option value="">Todas las colmenas</option>
                    <?php foreach ($colmenas as $colmena): ?>
                        <option value="<?= $colmena['id'] ?>" <?= $colmena_id == $colmena['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($colmena['codigo']) ?> - <?= htmlspecialchars($colmena['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <label>Límite:</label>
                <select id="limitSelect" onchange="changeLimit()">
                    <option value="10" <?= $limit == 10 ? 'selected' : '' ?>>10</option>
                    <option value="25" <?= $limit == 25 ? 'selected' : '' ?>>25</option>
                    <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50</option>
                    <option value="100" <?= $limit == 100 ? 'selected' : '' ?>>100</option>
                </select>
                
                <button onclick="refreshData()">🔄 Actualizar</button>
                <a href="?format=json<?= $colmena_id ? "&colmena_id=$colmena_id" : '' ?>&limit=<?= $limit ?>" target="_blank">
                    <button type="button">📊 Ver JSON</button>
                </a>
            </div>
            
            <?php if (empty($lecturas)): ?>
                <div style="text-align: center; padding: 40px; color: #6c757d;">
                    <h3>No hay datos disponibles</h3>
                    <p>Verifique que el ESP32 esté enviando datos correctamente.</p>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Colmena</th>
                            <th>Temp Externa</th>
                            <th>Humedad</th>
                            <th>Temp Interna</th>
                            <th>CO2</th>
                            <th>Fecha/Hora</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lecturas as $lectura): ?>
                            <tr>
                                <td><?= $lectura['id'] ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($lectura['colmena_codigo']) ?></strong><br>
                                    <small><?= htmlspecialchars($lectura['colmena_nombre']) ?></small>
                                </td>
                                <td class="temp-cell <?= $lectura['temperatura_externa'] > 35 ? 'temp-high' : ($lectura['temperatura_externa'] < 10 ? 'temp-low' : 'temp-normal') ?>">
                                    <?= number_format($lectura['temperatura_externa'], 1) ?>°C
                                </td>
                                <td>
                                    <?= number_format($lectura['humedad'], 1) ?>%
                                </td>
                                <td class="temp-cell <?= $lectura['temperatura_interna'] > 35 ? 'temp-high' : ($lectura['temperatura_interna'] < 10 ? 'temp-low' : 'temp-normal') ?>">
                                    <?= number_format($lectura['temperatura_interna'], 1) ?>°C
                                </td>
                                <td>
                                    <span class="co2-badge" style="background-color: <?= getCO2Color($lectura['co2_level']) ?>">
                                        <?= translateCO2Level($lectura['co2_level']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?= date('d/m/Y H:i:s', strtotime($lectura['timestamp_lectura'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            
            <div class="refresh-info">
                <p>Última actualización: <?= date('d/m/Y H:i:s') ?> | Auto-refresh cada 30 segundos</p>
            </div>
            
        <?php endif; ?>
    </div>
</body>
</html>