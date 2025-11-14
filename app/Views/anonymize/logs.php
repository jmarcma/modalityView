<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Logs Anonimitzador - Temps Real</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Courier New', monospace;
            background: #1e1e1e;
            color: #d4d4d4;
            padding: 20px;
        }
        
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
        }
        
        .header h1 {
            color: white;
            margin-bottom: 5px;
        }
        
        .header p {
            color: #f0f0f0;
            font-size: 14px;
        }
        
        .controls {
            background: #252526;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .btn {
            padding: 8px 15px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
            transition: all 0.3s;
        }
        
        .btn-refresh {
            background: #4CAF50;
            color: white;
        }
        
        .btn-refresh:hover {
            background: #45a049;
        }
        
        .btn-clear {
            background: #f44336;
            color: white;
        }
        
        .btn-clear:hover {
            background: #da190b;
        }
        
        .btn-pause {
            background: #ff9800;
            color: white;
        }
        
        .status {
            margin-left: auto;
            padding: 8px 15px;
            background: #333;
            border-radius: 5px;
            font-size: 12px;
        }
        
        .status.active {
            background: #4CAF50;
            color: white;
        }
        
        .log-container {
            background: #1e1e1e;
            border: 2px solid #333;
            border-radius: 8px;
            padding: 20px;
            max-height: 70vh;
            overflow-y: auto;
            font-size: 13px;
            line-height: 1.6;
        }
        
        .log-line {
            margin: 5px 0;
            padding: 5px 10px;
            border-left: 3px solid transparent;
        }
        
        .log-line.info {
            color: #4fc3f7;
            border-left-color: #4fc3f7;
        }
        
        .log-line.success {
            color: #81c784;
            border-left-color: #81c784;
        }
        
        .log-line.warning {
            color: #ffb74d;
            border-left-color: #ffb74d;
        }
        
        .log-line.error {
            color: #e57373;
            border-left-color: #e57373;
            background: rgba(229, 115, 115, 0.1);
        }
        
        .log-line.separator {
            color: #7c4dff;
            font-weight: bold;
            font-size: 14px;
            border-left-color: #7c4dff;
            background: rgba(124, 77, 255, 0.1);
        }
        
        .timestamp {
            color: #666;
            font-size: 11px;
        }
        
        ::-webkit-scrollbar {
            width: 10px;
        }
        
        ::-webkit-scrollbar-track {
            background: #252526;
        }
        
        ::-webkit-scrollbar-thumb {
            background: #555;
            border-radius: 5px;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: #777;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>📋 Monitorització Logs Anonimitzador DICOM</h1>
        <p>Visualització en temps real dels processos d'anonimització</p>
    </div>
    
    <div class="controls">
        <button class="btn btn-refresh" onclick="refreshLogs()">🔄 Actualitzar</button>
        <button class="btn btn-pause" onclick="toggleAutoRefresh()">⏸️ Pausar Auto-Refresh</button>
        <button class="btn btn-clear" onclick="clearLogs()">🗑️ Netejar Vista</button>
        <div class="status active" id="status">● Actualització Activa (5s)</div>
    </div>
    
    <div class="log-container" id="logContainer">
        <div class="log-line info">⏳ Carregant logs...</div>
    </div>
    
    <script>
        let autoRefresh = true;
        let refreshInterval = null;
        
        function parseLogLine(line) {
            const timestamp = line.match(/\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/);
            
            let cssClass = 'info';
            let icon = '•';
            
            if (line.includes('ERROR') || line.includes('CRITICAL')) {
                cssClass = 'error';
                icon = '❌';
            } else if (line.includes('INICI ANONIMITZACIÓ') || line.includes('FI ANONIMITZACIÓ')) {
                cssClass = 'separator';
                icon = line.includes('INICI') ? '🚀' : '✅';
            } else if (line.includes('trobat') || line.includes('guardat') || line.includes('creat') || line.includes('completada')) {
                cssClass = 'success';
                icon = '✓';
            } else if (line.includes('Processats') || line.includes('WARNING')) {
                cssClass = 'warning';
                icon = '⚠';
            }
            
            return `<div class="log-line ${cssClass}">${icon} ${line}</div>`;
        }
        
        async function refreshLogs() {
            try {
                const response = await fetch('<?= site_url('anonymize/getLogs') ?>');
                const data = await response.json();
                
                if (data.success) {
                    const container = document.getElementById('logContainer');
                    container.innerHTML = data.logs.map(parseLogLine).join('');
                    
                    // Scroll automàtic al final
                    container.scrollTop = container.scrollHeight;
                }
            } catch (error) {
                console.error('Error carregant logs:', error);
            }
        }
        
        function toggleAutoRefresh() {
            autoRefresh = !autoRefresh;
            const btn = event.target;
            const status = document.getElementById('status');
            
            if (autoRefresh) {
                btn.textContent = '⏸️ Pausar Auto-Refresh';
                status.textContent = '● Actualització Activa (5s)';
                status.classList.add('active');
                startAutoRefresh();
            } else {
                btn.textContent = '▶️ Reprendre Auto-Refresh';
                status.textContent = '⏸ Actualització Pausada';
                status.classList.remove('active');
                if (refreshInterval) {
                    clearInterval(refreshInterval);
                }
            }
        }
        
        function clearLogs() {
            document.getElementById('logContainer').innerHTML = '<div class="log-line info">📝 Vista netejada. Esperant nous logs...</div>';
        }
        
        function startAutoRefresh() {
            if (refreshInterval) {
                clearInterval(refreshInterval);
            }
            refreshInterval = setInterval(() => {
                if (autoRefresh) {
                    refreshLogs();
                }
            }, 5000);
        }
        
        // Iniciar
        refreshLogs();
        startAutoRefresh();
    </script>
</body>
</html>
