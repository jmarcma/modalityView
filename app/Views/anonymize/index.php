 Error: No s'ha trobat cap fitxer DICOM a l'estudi seleccionat ç
 <?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="space-y-6">
    <!-- Header -->
    <div class="flex justify-between items-center">
        <div>
            <h2 class="text-3xl font-bold text-cyan-900 mb-2">Anonimitzador DICOM</h2>
            <p class="text-cyan-600">Selecciona un estudi DICOM per anonimitzar</p>
        </div>
        <div>
            <a href="<?= site_url('anonymize/logs') ?>" target="_blank" class="inline-flex items-center px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white rounded-lg transition duration-200 shadow">
                <i class="fas fa-file-alt mr-2"></i>
                Veure Logs
            </a>
        </div>
    </div>
    
    <!-- Alertes -->
    <?php if (session()->getFlashdata('success')): ?>
        <div class="bg-green-50 border-l-4 border-green-500 p-4 rounded-lg shadow" role="alert">
            <div class="flex items-start">
                <i class="fas fa-check-circle text-green-500 mt-0.5 mr-3"></i>
                <div>
                    <p class="font-semibold text-green-900">Èxit!</p>
                    <p class="text-green-700"><?= session()->getFlashdata('success') ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
    <?php if (session()->getFlashdata('error')): ?>
        <div class="bg-red-50 border-l-4 border-red-500 p-4 rounded-lg shadow" role="alert">
            <div class="flex items-start">
                <i class="fas fa-exclamation-triangle text-red-500 mt-0.5 mr-3"></i>
                <div>
                    <p class="font-semibold text-red-900">Error!</p>
                    <p class="text-red-700"><?= session()->getFlashdata('error') ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        
        <!-- Explorador de directoris -->
        <div class="bg-white rounded-lg shadow-lg p-6 border-t-4 border-yellow-500">
            <h3 class="text-xl font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-folder-open text-yellow-600 mr-2"></i>
                Explorador d'Estudis
            </h3>
            <!-- Instruccions d'ús -->
            <div class="mb-4 bg-blue-50 border-l-4 border-blue-500 p-3 text-sm rounded">
                <p class="text-blue-800">
                    <i class="fas fa-info-circle mr-1"></i>
                    <strong>Navegació:</strong> Clica sobre una carpeta per obrir-la · 
                    <strong>Selecció:</strong> Clica el botó verd "Seleccionar" per escollir el directori complet
                </p>
            </div>
                
                <!-- Barra de navegació -->
                <div class="mb-4 flex items-center space-x-2">
                    <button id="btnParentDir" class="bg-gray-200 hover:bg-gray-300 text-gray-700 px-3 py-2 rounded">
                        <i class="fas fa-arrow-up"></i>
                    </button>
                    <div id="currentPath" class="flex-1 bg-gray-100 px-3 py-2 rounded text-sm font-mono text-gray-700 overflow-x-auto whitespace-nowrap">
                        Loading...
                    </div>
                    <button id="btnRefresh" class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-2 rounded">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                </div>
                
                <!-- Loading -->
                <div id="loadingBrowser" class="hidden text-center py-8">
                    <i class="fas fa-spinner fa-spin text-4xl text-blue-500"></i>
                    <p class="text-gray-600 mt-2">Carregant...</p>
                </div>
                
                <!-- Llista de directoris/fitxers -->
                <div id="fileList" class="border rounded max-h-96 overflow-y-auto">
                    <!-- Contingut dinàmic -->
                </div>
            </div>
        <!-- Formulari d'anonimització -->
        <div class="bg-white rounded-lg shadow-lg p-6 border-t-4 border-green-500">
            <h3 class="text-xl font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-edit text-green-600 mr-2"></i>
                Paràmetres d'Anonimització
            </h3>
                
                <form id="formAnonymize">
                    <input type="hidden" id="studyPath" name="study_path">
                    
                    <!-- Estudi seleccionat -->
                    <div class="mb-4">
                        <label class="block text-gray-700 font-semibold mb-2">
                            <i class="fas fa-folder text-yellow-600"></i>
                            Estudi Seleccionat
                        </label>
                        <div id="selectedStudy" class="bg-gray-100 px-4 py-3 rounded text-gray-500 italic">
                            Cap estudi seleccionat
                        </div>
                        <div id="studyInfo" class="mt-2 text-sm text-gray-600 hidden">
                            <i class="fas fa-file-medical"></i>
                            <span id="dicomCount">0</span> fitxers DICOM detectats
                        </div>
                    </div>
                    
                    <!-- Nom del Procés (proces_desc) -->
                    <div class="mb-6">
                        <label for="procesId" class="block text-gray-700 font-semibold mb-2">
                            <i class="fas fa-project-diagram text-blue-600"></i>
                            Nom del Procés
                            <span class="text-red-500">*</span>
                        </label>
                        <input 
                            type="text" 
                            id="procesId" 
                            name="proces_id"
                            class="w-full px-4 py-2 border rounded focus:outline-none focus:ring-2 focus:ring-blue-500"
                            placeholder="Ex: ms-line, teledermato"
                            required
                            maxlength="100"
                        >
                        <p class="text-xs text-gray-500 mt-1">
                            <i class="fas fa-info-circle"></i>
                            Aquest nom s'utilitzarà per consultar la base de dades (camp <code class="bg-gray-100 px-1 rounded">proces_desc</code>)
                        </p>
                        <p class="text-xs text-blue-600 mt-1">
                            <i class="fas fa-lightbulb"></i>
                            <strong>Processos disponibles:</strong> <code class="bg-blue-50 px-2 py-0.5 rounded">ms-line</code>, <code class="bg-blue-50 px-2 py-0.5 rounded">teledermato</code>
                        </p>
                        <p class="text-xs text-gray-500 mt-1">
                            <i class="fas fa-tag"></i>
                            El proces_id obtingut s'assignarà al tag DICOM <code class="bg-gray-100 px-1 rounded">(0010,0010)</code> Patient Name
                        </p>
                    </div>
                    
                    <!-- Botons -->
                    <div class="flex space-x-3">
                        <button 
                            type="submit" 
                            id="btnAnonymize"
                            class="flex-1 bg-green-600 hover:bg-green-700 text-white font-semibold py-3 px-4 rounded disabled:opacity-50 disabled:cursor-not-allowed"
                            disabled
                        >
                            <i class="fas fa-user-secret mr-2"></i>
                            Anonimitzar i Generar ZIP
                        </button>
                    </div>
                </form>
                
                <!-- Resultat de l'anonimització -->
                <div id="resultContainer" class="mt-6 hidden">
                    <div class="border-t pt-4">
                        <h3 class="font-semibold text-gray-700 mb-2">
                            <i class="fas fa-check-circle text-green-600"></i>
                            Resultat
                        </h3>
                        <div id="resultMessage" class="bg-gray-50 p-4 rounded"></div>
                    </div>
                </div>
                </div>
                
                <!-- Loading anonimització -->
                <div id="loadingAnonymize" class="mt-6 hidden">
                    <div class="bg-blue-50 border border-blue-200 rounded p-4">
                        <div class="flex items-center">
                            <i class="fas fa-spinner fa-spin text-2xl text-blue-600 mr-3"></i>
                            <div>
                                <p class="font-semibold text-blue-800">Processant anonimització...</p>
                                <p class="text-sm text-blue-600">Això pot trigar uns minuts segons la mida de l'estudi</p>
                            </div>
                        </div>
                        <div class="mt-3">
                            <div class="w-full bg-blue-200 rounded-full h-2">
                                <div class="bg-blue-600 h-2 rounded-full animate-pulse" style="width: 100%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
    <!-- Informació addicional -->
    <div class="bg-cyan-50 border-l-4 border-cyan-500 p-6 rounded-lg shadow">
        <h3 class="font-semibold text-cyan-900 mb-3 flex items-center">
            <i class="fas fa-info-circle mr-2 text-cyan-600"></i>
            Informació del Sistema
        </h3>
        <ul class="text-sm text-cyan-800 space-y-2">
            <li class="flex items-start">
                <i class="fas fa-mouse-pointer mr-3 mt-0.5 text-cyan-600"></i>
                <span><strong>Navegació:</strong> Clica sobre el nom de la carpeta per navegar dins · Clica <span class="bg-green-500 text-white px-2 py-0.5 rounded text-xs font-semibold">Seleccionar</span> per escollir el directori complet</span>
            </li>
            <li class="flex items-start">
                <i class="fas fa-folder-tree mr-3 mt-0.5 text-cyan-600"></i>
                <span>Pots seleccionar <strong>qualsevol directori</strong>, l'anonimització processarà tots els fitxers DICOM recursivament</span>
            </li>
            <li class="flex items-start">
                <i class="fas fa-database mr-3 mt-0.5 text-cyan-600"></i>
                <span><strong>Integració BD:</strong> El nom del procés consulta <code class="bg-cyan-100 px-2 py-0.5 rounded">tb_processos</code> per obtenir el hash automàticament</span>
            </li>
            <li class="flex items-start">
                <i class="fas fa-save mr-3 mt-0.5 text-cyan-600"></i>
                <span><strong>Guardat de dades:</strong> Es registren dades del pacient a <code class="bg-cyan-100 px-2 py-0.5 rounded">tb_individus</code> i <code class="bg-cyan-100 px-2 py-0.5 rounded">tb_estudis</code></span>
            </li>
            <li class="flex items-start">
                <i class="fas fa-tags mr-3 mt-0.5 text-cyan-600"></i>
                <span><strong>Tags modificats:</strong> <code class="bg-cyan-100 px-2 py-0.5 rounded">(0010,0010)</code> = proces_id · <code class="bg-cyan-100 px-2 py-0.5 rounded">(0010,0020)</code> = Hash de BD</span>
            </li>
            <li class="flex items-start">
                <i class="fas fa-shield-alt mr-3 mt-0.5 text-cyan-600"></i>
                <span>L'estudi original <strong>NO es modifica</strong>, es crea una còpia anonimitzada</span>
            </li>
            <li class="flex items-start">
                <i class="fas fa-network-wired mr-3 mt-0.5 text-cyan-600"></i>
                <span>Els fitxers anonimitzats es guarden directament al recurs compartit Samba per a accés immediat</span>
            </li>
        </ul>
    </div>
</div>
    
    <script>
        let currentPath = ''; // S'inicialitzarà amb el directori per defecte del servidor
        
        // Carregar directori inicial
        document.addEventListener('DOMContentLoaded', () => {
            loadDirectory('');
        });
        
        // Navegar al directori pare
        document.getElementById('btnParentDir').addEventListener('click', () => {
            const parentPath = currentPath.split('/').slice(0, -1).join('/') || '/';
            loadDirectory(parentPath);
        });
        
        // Refrescar directori actual
        document.getElementById('btnRefresh').addEventListener('click', () => {
            loadDirectory(currentPath);
        });
        
        // Carregar contingut d'un directori
        async function loadDirectory(path) {
            const loadingEl = document.getElementById('loadingBrowser');
            const fileListEl = document.getElementById('fileList');
            
            loadingEl.classList.remove('hidden');
            fileListEl.innerHTML = '';
            
            try {
                const response = await fetch(`<?= site_url('/anonymize/browse') ?>?path=${encodeURIComponent(path)}`);
                const data = await response.json();
                
                if (!data.success) {
                    throw new Error(data.message);
                }
                
                currentPath = data.path;
                document.getElementById('currentPath').textContent = currentPath;
                
                // Renderitzar llista
                renderFileList(data.items);
                
            } catch (error) {
                console.error('Error carregant directori:', error);
                fileListEl.innerHTML = `
                    <div class="p-4 text-center text-red-600">
                        <i class="fas fa-exclamation-triangle"></i>
                        Error: ${error.message}
                    </div>
                `;
            } finally {
                loadingEl.classList.add('hidden');
            }
        }
        
        // Renderitzar llista de fitxers/directoris
        function renderFileList(items) {
            const fileListEl = document.getElementById('fileList');
            
            if (items.length === 0) {
                fileListEl.innerHTML = '<div class="p-4 text-center text-gray-500">Directori buit</div>';
                return;
            }
            
            let html = '<div class="divide-y">';
            
            items.forEach(item => {
                let icon, sizeText, clickAction, selectAction;
                
                if (item.type === 'directory') {
                    icon = 'fa-folder text-yellow-500';
                    sizeText = `<span class="text-xs text-blue-600">${item.dicom_count} DICOM</span>`;
                    clickAction = `ondblclick="loadDirectory('${item.path}')"`;
                    selectAction = `<button 
                        onclick="event.stopPropagation(); selectStudy('${item.path}', '${item.name}', ${item.dicom_count})"
                        class="bg-green-500 hover:bg-green-600 text-white text-xs px-3 py-1 rounded"
                        title="Seleccionar aquest directori per anonimitzar"
                    >
                        <i class="fas fa-check mr-1"></i>Seleccionar
                    </button>`;
                } else if (item.type === 'zip') {
                    icon = 'fa-file-archive text-purple-500';
                    sizeText = `<span class="text-xs text-purple-600">ZIP • ${formatBytes(item.size)}</span>`;
                    clickAction = '';
                    selectAction = `<button 
                        onclick="event.stopPropagation(); selectStudy('${item.path}', '${item.name}', 0)"
                        class="bg-purple-500 hover:bg-purple-600 text-white text-xs px-3 py-1 rounded"
                        title="Seleccionar aquest fitxer ZIP per anonimitzar"
                    >
                        <i class="fas fa-check mr-1"></i>Seleccionar ZIP
                    </button>`;
                } else {
                    icon = 'fa-file text-gray-400';
                    sizeText = `<span class="text-xs text-gray-500">${formatBytes(item.size)}</span>`;
                    clickAction = '';
                    selectAction = '';
                }
                
                html += `
                    <div class="p-3 hover:bg-gray-50 flex items-center justify-between group" ${clickAction}>
                        <div class="flex items-center space-x-3 flex-1 ${item.type === 'directory' ? 'cursor-pointer' : ''}" onclick="${item.type === 'directory' ? `loadDirectory('${item.path}')` : ''}">
                            <i class="fas ${icon} text-lg"></i>
                            <div>
                                <div class="font-medium text-gray-800">${item.name}</div>
                                ${sizeText}
                            </div>
                        </div>
                        ${selectAction}
                    </div>
                `;
            });
            
            html += '</div>';
            fileListEl.innerHTML = html;
        }
        
        // Seleccionar estudi per anonimitzar
        function selectStudy(path, name, dicomCount) {
            document.getElementById('studyPath').value = path;
            document.getElementById('selectedStudy').textContent = name;
            document.getElementById('selectedStudy').classList.remove('italic', 'text-gray-500');
            document.getElementById('selectedStudy').classList.add('font-semibold', 'text-green-700');
            
            document.getElementById('studyInfo').classList.remove('hidden');
            
            // Mostrar informació segons si hi ha DICOM detectats o no
            if (dicomCount > 0) {
                document.getElementById('dicomCount').textContent = dicomCount + ' (en aquest directori i subdirectoris)';
            } else {
                document.getElementById('dicomCount').textContent = 'es comptaran en processar (poden estar en subdirectoris)';
            }
            
            document.getElementById('btnAnonymize').disabled = false;
            
            // Scroll al formulari
            document.getElementById('formAnonymize').scrollIntoView({ behavior: 'smooth' });
        }
        
        // Processar formulari d'anonimització
        document.getElementById('formAnonymize').addEventListener('submit', async (e) => {
            e.preventDefault();
            
            const formData = new FormData(e.target);
            const loadingEl = document.getElementById('loadingAnonymize');
            const resultEl = document.getElementById('resultContainer');
            
            loadingEl.classList.remove('hidden');
            resultEl.classList.add('hidden');
            
            try {
                const response = await fetch('<?= site_url('/anonymize/process') ?>', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    // Mostrar resultat
                    document.getElementById('resultMessage').innerHTML = `
                        <p class="text-green-700 font-semibold mb-2">
                            <i class="fas fa-check-circle mr-2"></i>
                            ${data.message}
                        </p>
                        <div class="mt-3 p-3 bg-blue-50 border border-blue-200 rounded">
                            <p class="font-semibold text-blue-800 mb-2">
                                <i class="fas fa-network-wired mr-2"></i>
                                Fitxers anonimitzats guardats a:
                            </p>
                            <p class="font-mono text-sm text-blue-900 bg-white p-2 rounded border">
                                ${data.network_path}
                            </p>
                            ${data.zip_network_path ? `
                                <p class="font-semibold text-blue-800 mb-2 mt-3">
                                    <i class="fas fa-file-archive mr-2"></i>
                                    Fitxer ZIP comprimit:
                                </p>
                                <p class="font-mono text-sm text-blue-900 bg-white p-2 rounded border">
                                    ${data.zip_network_path}
                                </p>
                            ` : ''}
                            <p class="text-xs text-blue-600 mt-2">
                                <i class="fas fa-info-circle mr-1"></i>
                                Accedeix a aquesta ruta des de l'explorador de fitxers de Windows o connecta't al recurs compartit Samba
                            </p>
                        </div>
                        ${data.errors && data.errors.length > 0 ? `
                            <div class="mt-2 text-sm text-orange-600">
                                <p class="font-semibold">Advertències:</p>
                                <ul class="list-disc list-inside">
                                    ${data.errors.map(e => `<li>${e}</li>`).join('')}
                                </ul>
                            </div>
                        ` : ''}
                    `;
                    
                    resultEl.classList.remove('hidden');
                } else {
                    // Si show_modal és true, mostrar alert estil modal
                    if (data.show_modal) {
                        alert('⚠️ Error de Validació\n\n' + data.message + '\n\nSi us plau, verifica que el nom del procés existeix a la base de dades.');
                    }
                    throw new Error(data.message);
                }
                
            } catch (error) {
                console.error('Error anonimitzant:', error);
                document.getElementById('resultMessage').innerHTML = `
                    <p class="text-red-700 font-semibold">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        Error: ${error.message}
                    </p>
                `;
                resultEl.classList.remove('hidden');
            } finally {
                loadingEl.classList.add('hidden');
            }
        });
        
        // Formatar bytes
        function formatBytes(bytes) {
            if (bytes === 0) return '0 B';
            const k = 1024;
            const sizes = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }
    </script>

<?= $this->endSection() ?>
