<?php

namespace App\Controllers;

use CodeIgniter\Controller;

class AnonymizeController extends Controller
{
    /**
     * Pàgina principal de l'anonimitzador
     */
    public function index(): string
    {
        $data = [
            'title' => 'Anonimitzador DICOM',
            'active_menu' => 'anonymize'
        ];
        
        return view('anonymize/index', $data);
    }
    
    /**
     * Explorador de directoris
     */
    public function browseDirectory()
    {
        log_message('info', '[BROWSE] Mètode browseDirectory() cridat');
        
        $request = \Config\Services::request();
        $path = $request->getGet('path') ?: '/media/dicomAnonimidzed/senseAnonimitzar'; // Directori Samba muntat
        
        log_message('info', "[BROWSE] Path rebut: {$path}");
        
        // Validar que el directori existeix
        if (!is_dir($path)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'El directori no existeix'
            ]);
        }
        
        // Llistar continguts del directori
        $items = [];
        $files = scandir($path);
        
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            
            $fullPath = $path . '/' . $file;
            $isDir = is_dir($fullPath);
            $isZip = !$isDir && strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'zip';
            
            // Comptar fitxers DICOM si és un directori
            $dicomCount = 0;
            if ($isDir) {
                $dicomCount = $this->countDicomFiles($fullPath);
            }
            
            // Determinar el tipus (directory, zip o file)
            $type = $isDir ? 'directory' : ($isZip ? 'zip' : 'file');
            
            $items[] = [
                'name' => $file,
                'path' => $fullPath,
                'type' => $type,
                'size' => $isDir ? null : filesize($fullPath),
                'dicom_count' => $dicomCount,
                'modified' => filemtime($fullPath)
            ];
        }
        
        // Ordenar: directoris primer, després ZIP, després fitxers
        usort($items, function($a, $b) {
            // Ordre de prioritat: directory > zip > file
            $priority = ['directory' => 1, 'zip' => 2, 'file' => 3];
            $aPrio = $priority[$a['type']] ?? 3;
            $bPrio = $priority[$b['type']] ?? 3;
            
            if ($aPrio !== $bPrio) {
                return $aPrio - $bPrio;
            }
            
            // Si són del mateix tipus, ordenar alfabèticament
            return strcmp($a['name'], $b['name']);
        });
        
        return $this->response->setJSON([
            'success' => true,
            'path' => $path,
            'parent' => dirname($path),
            'items' => $items
        ]);
    }
    
    /**
     * Comptar fitxers DICOM en un directori (recursiu)
     */
    private function countDicomFiles(string $dir): int
    {
        $count = 0;
        
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    // Considerar fitxer DICOM si no té extensió o té .dcm
                    $ext = strtolower($file->getExtension());
                    if (empty($ext) || $ext === 'dcm' || $ext === 'dicom') {
                        $count++;
                    }
                }
            }
        } catch (\Exception $e) {
            log_message('error', 'Error comptant DICOMs: ' . $e->getMessage());
        }
        
        return $count;
    }
    
    /**
     * Mostrar pàgina de logs
     */
    public function logs()
    {
        return view('anonymize/logs');
    }
    
    /**
     * Obtenir logs via AJAX
     */
    public function getLogs()
    {
        $logFile = WRITEPATH . 'logs/log-' . date('Y-m-d') . '.log';
        
        if (!file_exists($logFile)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'No hi ha logs per avui'
            ]);
        }
        
        // Llegir les últimes 200 línies del log
        $lines = [];
        $file = new \SplFileObject($logFile, 'r');
        $file->seek(PHP_INT_MAX);
        $lastLine = $file->key();
        $startLine = max(0, $lastLine - 200);
        
        $file->seek($startLine);
        while (!$file->eof()) {
            $line = trim($file->fgets());
            if (!empty($line) && !str_starts_with($line, '<?php')) {
                // Filtrar només línies rellevants per l'anonimitzador
                if (stripos($line, 'anonimitz') !== false || 
                    stripos($line, 'dicom') !== false ||
                    stripos($line, 'proces') !== false ||
                    stripos($line, 'study') !== false ||
                    stripos($line, 'individu') !== false ||
                    stripos($line, 'estudi') !== false ||
                    stripos($line, 'error') !== false ||
                    stripos($line, 'critical') !== false) {
                    $lines[] = $line;
                }
            }
        }
        
        return $this->response->setJSON([
            'success' => true,
            'logs' => $lines
        ]);
    }
    
    /**
     * Anonimitzar estudi DICOM
     */
    public function anonymizeStudy()
    {
        log_message('info', '========== INICI ANONIMITZACIÓ ==========');
        
        $request = \Config\Services::request();
        
        $studyPath = $request->getPost('study_path');
        $procesId = $request->getPost('proces_id'); // Nom del procés (abans era study_name)
        
        log_message('info', 'Study Path: ' . $studyPath);
        log_message('info', 'Procés ID (nom): ' . $procesId);
        
        // Variable per indicar si cal eliminar el directori temporal
        $isTemporaryDir = false;
        $originalPath = $studyPath;
        
        // Validacions bàsiques: acceptar directori o fitxer ZIP
        if (empty($studyPath)) {
            log_message('error', 'Path buit');
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Cal especificar un directori o fitxer ZIP'
            ]);
        }
        
        // Si és un fitxer ZIP, descomprimir-lo temporalment
        if (is_file($studyPath) && strtolower(pathinfo($studyPath, PATHINFO_EXTENSION)) === 'zip') {
            log_message('info', 'Descomprimint fitxer ZIP: ' . $studyPath);
            
            $zip = new \ZipArchive();
            if ($zip->open($studyPath) === TRUE) {
                // Crear directori temporal en el mateix directori Samba per evitar problemes de permisos
                $tmpExtractDir = '/media/dicomAnonimidzed/temp_extract_' . uniqid();
                
                log_message('info', "[ZIP] Creant directori temporal: {$tmpExtractDir}");
                $created = @mkdir($tmpExtractDir, 0755, true);
                
                if (!$created) {
                    log_message('error', "[ZIP] No s'ha pogut crear directori temporal: {$tmpExtractDir}");
                    return $this->response->setJSON([
                        'success' => false,
                        'message' => 'No s\'ha pogut crear directori temporal per descomprimir el ZIP'
                    ]);
                }
                
                log_message('info', "[ZIP] Descomprimint {$zip->numFiles} fitxers...");
                $extracted = $zip->extractTo($tmpExtractDir);
                $zip->close();
                
                if (!$extracted) {
                    log_message('error', "[ZIP] Error descomprimint el ZIP");
                    return $this->response->setJSON([
                        'success' => false,
                        'message' => 'Error descomprimint el fitxer ZIP'
                    ]);
                }
                
                log_message('info', "[ZIP] Descomprimit correctament a: {$tmpExtractDir}");
                
                // Verificar que el directori existeix i té contingut
                if (!is_dir($tmpExtractDir)) {
                    log_message('error', "[ZIP] El directori temporal no existeix després de descomprimir!");
                    return $this->response->setJSON([
                        'success' => false,
                        'message' => 'Error: directori temporal no creat'
                    ]);
                }
                
                $filesInTemp = scandir($tmpExtractDir);
                $fileCount = count($filesInTemp) - 2; // Restar . i ..
                log_message('info', "[ZIP] Fitxers/directoris al temporal: {$fileCount}");
                
                // Actualitzar studyPath al directori temporal
                $studyPath = $tmpExtractDir;
                $isTemporaryDir = true;
            } else {
                log_message('error', 'No s\'ha pogut obrir el fitxer ZIP: ' . $studyPath);
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'No s\'ha pogut obrir el fitxer ZIP'
                ]);
            }
        } elseif (!is_dir($studyPath)) {
            log_message('error', 'Path no vàlid (ni directori ni ZIP): ' . $studyPath);
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Cal especificar un directori vàlid o un fitxer ZIP'
            ]);
        }
        
        if (empty($procesId)) {
            log_message('error', 'Nom de procés buit');
            return $this->response->setJSON([
                'success' => false,
                'message' => 'El nom del procés és obligatori'
            ]);
        }
        
        log_message('info', 'Validacions bàsiques OK');
        
        // Connexió a la BD de codificació
        log_message('info', 'Connectant a BD codifica...');
        $dbCodifica = \Config\Database::connect('codifica');
        
        // 1. Verificar que el procés existeix (per proces_desc) i obtenir proces_id i hash
        log_message('info', 'Buscant procés per proces_desc: ' . $procesId);
        $query = $dbCodifica->query(
            'SELECT proces_id, proces_hash FROM tb_processos WHERE proces_desc = ?',
            [$procesId]
        );
        
        $proces = $query->getRow();
        
        if (!$proces) {
            log_message('error', 'Procés no trobat: ' . $procesId);
            return $this->response->setJSON([
                'success' => false,
                'message' => 'El procés "' . $procesId . '" no existeix a la base de dades',
                'show_modal' => true
            ]);
        }
        
        $procesIdReal = $proces->proces_id; // El ID real del procés (1, 2, etc.)
        $procesHash = $proces->proces_hash;
        
        log_message('info', 'Procés trobat! proces_id=' . $procesIdReal . ', hash=' . $procesHash);
        
        if (empty($procesHash)) {
            log_message('error', 'Hash buit per procés: ' . $procesId);
            return $this->response->setJSON([
                'success' => false,
                'message' => 'El procés "' . $procesId . '" no té un hash assignat',
                'show_modal' => true
            ]);
        }
        
        // 2. Llegir el primer fitxer DICOM per extreure dades del pacient
        log_message('info', 'Buscant primer fitxer DICOM...');
        $firstDicomFile = $this->findFirstDicomFile($studyPath);
        
        if (!$firstDicomFile) {
            log_message('error', 'Cap fitxer DICOM trobat a: ' . $studyPath);
            return $this->response->setJSON([
                'success' => false,
                'message' => 'No s\'ha trobat cap fitxer DICOM a l\'estudi seleccionat'
            ]);
        }
        
        log_message('info', 'Primer fitxer DICOM trobat: ' . $firstDicomFile);
        
        // Extreure tags del DICOM
        log_message('info', 'Extraient tags DICOM...');
        $dicomData = $this->extractDicomTags($firstDicomFile);
        
        if (!$dicomData['success']) {
            log_message('error', 'Error extraient tags: ' . $dicomData['message']);
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Error llegint el fitxer DICOM: ' . $dicomData['message']
            ]);
        }
        
        $tags = $dicomData['tags'];
        log_message('info', 'Tags extrets correctament: ' . json_encode($tags));
        
        // 3. Guardar dades a tb_estudis PRIMER (per obtenir l'ID)
        $idEstudiInsert = null;
        
        try {
            $acn = $tags['accession_number'] ?? '';
            $studyUID = $tags['study_instance_uid'] ?? '';
            
            // Verificar si ja existeix aquest estudi (per ACN o study_instance_uid)
            $existingEstudi = null;
            
            if (!empty($acn) && !empty($studyUID)) {
                // Verificar per ACN O study_instance_uid
                $existingEstudi = $dbCodifica->table('tb_estudis')
                    ->groupStart()
                        ->where('acn', $acn)
                        ->orWhere('study_instance_uid', $studyUID)
                    ->groupEnd()
                    ->get()
                    ->getRow();
            } elseif (!empty($acn)) {
                // Només verificar per ACN
                $existingEstudi = $dbCodifica->table('tb_estudis')
                    ->where('acn', $acn)
                    ->get()
                    ->getRow();
            } elseif (!empty($studyUID)) {
                // Només verificar per study_instance_uid
                $existingEstudi = $dbCodifica->table('tb_estudis')
                    ->where('study_instance_uid', $studyUID)
                    ->get()
                    ->getRow();
            }
            
            if (!$existingEstudi) {
                // Obtenir nom del fitxer/directori original
                $nomFit = basename($originalPath);
                if (strtolower(pathinfo($nomFit, PATHINFO_EXTENSION)) === 'zip') {
                    $nomFit = pathinfo($nomFit, PATHINFO_FILENAME); // Eliminar .zip
                }
                
                $dataToInsert = [
                    'id_nhc' => $tags['patient_id'],
                    'id_proces' => $procesIdReal,
                    'hash_proces' => $procesHash,
                    'acn' => $acn,
                    'study_instance_uid' => $studyUID,
                    'serie_instance_uid' => $tags['series_instance_uid'] ?? '',
                    'data_estudi' => $tags['study_date'] ?? '',
                    'modalitat' => $tags['modality'] ?? '',
                    'nom_fit' => $nomFit
                ];
                
                log_message('info', "[DB] Dades a inserir tb_estudis: " . json_encode($dataToInsert));
                
                $dbCodifica->table('tb_estudis')->insert($dataToInsert);
                
                // Obtenir l'ID de l'estudi acabat d'inserir
                $idEstudiInsert = $dbCodifica->insertID();
                
                log_message('info', "[DB] Estudi NOU guardat - ID: {$idEstudiInsert}, ACN: {$acn}, StudyUID: {$studyUID}, id_proces: {$procesIdReal}");
            } else {
                $idEstudiInsert = $existingEstudi->id;
                log_message('info', "[DB] Estudi JA EXISTEIX (no s'insereix) - ID: {$idEstudiInsert}, ACN: {$acn}, StudyUID: {$studyUID}");
            }
        } catch (\Exception $e) {
            log_message('error', 'Error guardant estudi: ' . $e->getMessage());
        }
        
        // 4. Guardar dades a tb_individus (relacionat amb tb_estudis)
        try {
            // Verificar si ja existeix aquest ACN (clau única)
            $existingIndividu = $dbCodifica->table('tb_individus')
                ->where('acn', $tags['accession_number'] ?? '')
                ->get()
                ->getRow();
            
            if (!$existingIndividu && !empty($tags['accession_number'])) {
                // Només inserir si l'ACN no existeix i no està buit
                $dataIndividu = [
                    'id_proces' => $procesIdReal,
                    'hash_proces' => $procesHash,
                    'id_nhc' => $tags['patient_id'], // NHC original
                    'nhc' => $tags['patient_id'], // NHC original (duplicat)
                    'nom' => $tags['patient_name_first'],
                    'cognoms' => $tags['patient_name_last'],
                    'sexe' => $tags['patient_sex'] ?? '',
                    'datanaix' => $tags['patient_birth_date'] ?? '',
                    'acn' => $tags['accession_number'],
                    'id_estudi' => $idEstudiInsert  // Relació amb tb_estudis
                ];
                
                $dbCodifica->table('tb_individus')->insert($dataIndividu);
                
                log_message('info', "[DB] Individu guardat: {$tags['patient_id']} (ACN: {$tags['accession_number']}) relacionat amb estudi ID: {$idEstudiInsert}");
            } else if ($existingIndividu) {
                // Si l'individu ja existeix, actualitzar id_estudi si cal
                if ($existingIndividu->id_estudi != $idEstudiInsert && !empty($idEstudiInsert)) {
                    $dbCodifica->table('tb_individus')
                        ->where('id', $existingIndividu->id)
                        ->update(['id_estudi' => $idEstudiInsert]);
                    
                    log_message('info', "[DB] Individu actualitzat amb nou id_estudi: {$idEstudiInsert}");
                } else {
                    log_message('info', "[DB] Individu ja existeix amb ACN: {$tags['accession_number']} - Saltant inserció");
                }
            }
        } catch (\Exception $e) {
            log_message('error', 'Error guardant individu: ' . $e->getMessage());
        }
        
        // 5. Crear directori a /media/dicomAnonimidzed/anonimitzada/
        log_message('info', 'Preparant directori d\'anonimització...');
        
        $baseAnonymizedDir = '/media/dicomAnonimidzed/anonimitzada';
        
        // Verificar que el directori base existeix
        if (!is_dir($baseAnonymizedDir)) {
            log_message('error', 'El directori base no existeix: ' . $baseAnonymizedDir);
            return $this->response->setJSON([
                'success' => false,
                'message' => 'El directori d\'anonimització no està muntat: ' . $baseAnonymizedDir
            ]);
        }
        
        // Obtenir nom del fitxer/directori original (sense extensió si és ZIP)
        $originalName = basename($originalPath);
        if (strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) === 'zip') {
            $originalName = pathinfo($originalName, PATHINFO_FILENAME); // Eliminar .zip
        }
        
        // Crear subdirectori: anonim_{nom-original}_{timestamp}
        $timestamp = date('Y-m-d_His');
        $tmpDir = $baseAnonymizedDir . '/anonim_' . $originalName . '_' . $timestamp;
        
        log_message('info', 'Directori d\'anonimització: ' . $tmpDir);
        
        // Crear el directori
        if (!is_dir($tmpDir)) {
            $created = @mkdir($tmpDir, 0755, true);
            if (!$created) {
                $error = error_get_last();
                log_message('error', 'No s\'ha pogut crear directori: ' . $tmpDir);
                log_message('error', 'Error: ' . ($error ? $error['message'] : 'Unknown'));
                
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'No s\'ha pogut crear el directori d\'anonimització'
                ]);
            }
            log_message('info', 'Directori creat correctament');
        }
        
        // Copiar fitxers
        log_message('info', 'Copiant fitxers de ' . $studyPath . ' a ' . $tmpDir);
        
        try {
            $this->copyDirectory($studyPath, $tmpDir);
            log_message('info', 'Fitxers copiats correctament');
        } catch (\Exception $e) {
            log_message('error', 'Error copiant fitxers: ' . $e->getMessage());
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Error copiant fitxers: ' . $e->getMessage()
            ]);
        }
        
        // Anonimitzar l'estructura de directoris: renombrar el subdirectori CIP pel hash
        log_message('info', 'Anonimitzant estructura de directoris (CIP -> hash)...');
        $this->anonymizeDirectoryStructure($tmpDir, $tags['patient_id'], $procesHash);
        
        // 6. Anonimitzar tots els fitxers DICOM
        log_message('info', 'Iniciant anonimització de fitxers DICOM...');
        $processedFiles = 0;
        $errors = [];
        
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($tmpDir, \RecursiveDirectoryIterator::SKIP_DOTS)
            );
            
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $filePath = $file->getPathname();
                    $fileName = basename($filePath);
                    
                    // Obviar el fitxer DICOMDIR (és un índex, no cal anonimitzar-lo)
                    if (strtoupper($fileName) === 'DICOMDIR') {
                        log_message('info', "[SKIP] Obviant fitxer DICOMDIR: {$filePath}");
                        continue;
                    }
                    
                    // Intentar anonimitzar el fitxer amb proces_id (Patient Name) i procesHash (Patient ID)
                    $result = $this->anonymizeDicomFile($filePath, $procesHash, $procesId);
                    
                    if ($result['success']) {
                        $processedFiles++;
                        if ($processedFiles % 100 == 0) {
                            log_message('info', 'Processats ' . $processedFiles . ' fitxers...');
                        }
                    } else {
                        $errors[] = basename($filePath) . ': ' . $result['message'];
                        log_message('warning', 'Error anonimitzant ' . basename($filePath) . ': ' . $result['message']);
                    }
                }
            }
            
            log_message('info', 'Anonimització completada. Total fitxers processats: ' . $processedFiles);
            
            // Eliminar fitxers DICOMDIR del directori anonimitzat (contenen metadades originals)
            $dicomdirPath = $tmpDir . '/DICOMDIR';
            if (file_exists($dicomdirPath)) {
                @unlink($dicomdirPath);
                log_message('info', '[CLEANUP] Fitxer DICOMDIR eliminat del directori anonimitzat');
            }
            
            // També buscar DICOMDIR en subdirectoris
            try {
                $dicomdirIterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($tmpDir, \RecursiveDirectoryIterator::SKIP_DOTS)
                );
                
                foreach ($dicomdirIterator as $file) {
                    if ($file->isFile() && strtoupper(basename($file->getPathname())) === 'DICOMDIR') {
                        @unlink($file->getPathname());
                        log_message('info', '[CLEANUP] DICOMDIR eliminat de: ' . dirname($file->getPathname()));
                    }
                }
            } catch (\Exception $e) {
                log_message('warning', '[CLEANUP] Error buscant DICOMDIR: ' . $e->getMessage());
            }
            
        } catch (\Exception $e) {
            log_message('error', 'Error anonimitzant estudi: ' . $e->getMessage());
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Error processant fitxers: ' . $e->getMessage()
            ]);
        }
        
        // Comprimir el directori anonimitzat en ZIP
        log_message('info', 'Comprimint directori anonimitzat en ZIP...');
        
        $zipFile = $tmpDir . '.zip';
        $zip = new \ZipArchive();
        
        if ($zip->open($zipFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === TRUE) {
            // Afegir tots els fitxers del directori al ZIP
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($tmpDir),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );
            
            $filesAdded = 0;
            foreach ($files as $file) {
                if (!$file->isDir()) {
                    $filePath = $file->getRealPath();
                    $relativePath = substr($filePath, strlen($tmpDir) + 1);
                    
                    $zip->addFile($filePath, $relativePath);
                    $filesAdded++;
                }
            }
            
            $zip->close();
            log_message('info', "ZIP creat correctament: {$zipFile} ({$filesAdded} fitxers)");
            
            // Eliminar el directori anonimitzat després de crear el ZIP
            log_message('info', '[CLEANUP] Eliminant directori anonimitzat (ja està al ZIP): ' . $tmpDir);
            $this->deleteDirectory($tmpDir);
            log_message('info', '[CLEANUP] Directori anonimitzat eliminat correctament');
            
        } else {
            log_message('error', 'No s\'ha pogut crear el fitxer ZIP: ' . $zipFile);
            $zipFile = null; // Indicar que no hi ha ZIP
        }
        
        // Netejar directori temporal si s'ha descomprimit un ZIP d'entrada
        if ($isTemporaryDir && is_dir($studyPath)) {
            log_message('info', 'Eliminant directori temporal: ' . $studyPath);
            $this->deleteDirectory($studyPath);
        }
        
        // Moure el fitxer/directori original a la carpeta "processats"
        $processedDir = '/media/dicomAnonimidzed/processats';
        if (!is_dir($processedDir)) {
            log_message('info', "[PROCESSAT] Creant directori processats: {$processedDir}");
            @mkdir($processedDir, 0755, true);
        }
        
        if (file_exists($originalPath)) {
            $originalBasename = basename($originalPath);
            $destinationPath = $processedDir . '/' . $originalBasename;
            
            // Si ja existeix al destí, afegir timestamp
            if (file_exists($destinationPath)) {
                $timestamp = date('YmdHis');
                if (is_dir($originalPath)) {
                    $destinationPath = $processedDir . '/' . $originalBasename . '_' . $timestamp;
                } else {
                    $ext = pathinfo($originalBasename, PATHINFO_EXTENSION);
                    $name = pathinfo($originalBasename, PATHINFO_FILENAME);
                    $destinationPath = $processedDir . '/' . $name . '_' . $timestamp . '.' . $ext;
                }
            }
            
            log_message('info', "[PROCESSAT] Movent {$originalPath} -> {$destinationPath}");
            
            $moved = @rename($originalPath, $destinationPath);
            
            if ($moved) {
                log_message('info', "[PROCESSAT] Fitxer/directori mogut correctament a processats");
            } else {
                log_message('warning', "[PROCESSAT] No s'ha pogut moure a processats (potser permisos o diferents sistemes de fitxers)");
                // Intentar copiar i eliminar com a alternativa
                try {
                    if (is_dir($originalPath)) {
                        $this->copyDirectory($originalPath, $destinationPath);
                        $this->deleteDirectory($originalPath);
                    } else {
                        copy($originalPath, $destinationPath);
                        unlink($originalPath);
                    }
                    log_message('info', "[PROCESSAT] Fitxer/directori copiat i eliminat de l'origen");
                } catch (\Exception $e) {
                    log_message('error', "[PROCESSAT] Error movent/copiant: " . $e->getMessage());
                }
            }
        }
        
        log_message('info', '========== FI ANONIMITZACIÓ (ÈXIT) ==========');
        
        return $this->response->setJSON([
            'success' => true,
            'message' => "Estudi anonimitzat correctament! $processedFiles fitxers processats." . ($zipFile ? " ZIP creat: " . basename($zipFile) : ""),
            'processed_files' => $processedFiles,
            'errors' => $errors,
            'output_dir' => $tmpDir,
            'zip_file' => $zipFile,
            'network_path' => str_replace('/media/dicomAnonimidzed', '//10.80.70.40/multimedia/informatica/MarcM/imatgesDicom', $tmpDir),
            'zip_network_path' => $zipFile ? str_replace('/media/dicomAnonimidzed', '//10.80.70.40/multimedia/informatica/MarcM/imatgesDicom', $zipFile) : null
        ]);
    }
    
    /**
     * Anonimitzar un fitxer DICOM individual
     */
    private function anonymizeDicomFile(string $filePath, string $hashId, string $studyName): array
    {
        // Comanda dcmodify per anonimitzar
        // -ie: ignore errors
        // -nb: no backup
        // -m: modify tag
        $command = sprintf(
            'dcmodify -ie -nb -m "(0010,0010)=%s" -m "(0010,0020)=%s" %s 2>&1',
            escapeshellarg($studyName),
            escapeshellarg($hashId),
            escapeshellarg($filePath)
        );
        
        log_message('info', 'Executant anonimització: ' . $command);
        
        $output = [];
        $returnCode = 0;
        exec($command, $output, $returnCode);
        
        if ($returnCode === 0) {
            return [
                'success' => true,
                'message' => 'Fitxer anonimitzat correctament'
            ];
        } else {
            return [
                'success' => false,
                'message' => 'Error: ' . implode("\n", $output)
            ];
        }
    }
    
    /**
     * Copiar directori recursivament
     */
    private function copyDirectory(string $source, string $dest): void
    {
        log_message('info', 'copyDirectory: ' . $source . ' -> ' . $dest);
        
        if (!is_dir($dest)) {
            $created = @mkdir($dest, 0755, true);
            if (!$created) {
                $error = error_get_last();
                log_message('error', 'No s\'ha pogut crear directori base: ' . $dest);
                log_message('error', 'Error: ' . ($error ? $error['message'] : 'Unknown'));
                throw new \Exception('No s\'ha pogut crear el directori de destinació: ' . $dest . ' - ' . ($error ? $error['message'] : ''));
            }
        }
        
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        
        foreach ($iterator as $item) {
            $destPath = $dest . '/' . $iterator->getSubPathName();
            
            if ($item->isDir()) {
                if (!is_dir($destPath)) {
                    // Assegurar que el directori pare existeix
                    $parentDir = dirname($destPath);
                    if (!is_dir($parentDir)) {
                        $created = @mkdir($parentDir, 0755, true);
                        if (!$created) {
                            $error = error_get_last();
                            log_message('error', 'No s\'ha pogut crear directori pare: ' . $parentDir . ' - ' . ($error ? $error['message'] : ''));
                            continue;
                        }
                    }
                    
                    $created = @mkdir($destPath, 0755, true);
                    if (!$created) {
                        $error = error_get_last();
                        log_message('error', 'No s\'ha pogut crear subdirectori: ' . $destPath . ' - ' . ($error ? $error['message'] : ''));
                        continue;
                    }
                }
            } else {
                // Assegurar que el directori pare del fitxer existeix
                $parentDir = dirname($destPath);
                if (!is_dir($parentDir)) {
                    $created = @mkdir($parentDir, 0755, true);
                    if (!$created) {
                        $error = error_get_last();
                        log_message('error', 'No s\'ha pogut crear directori pare per fitxer: ' . $parentDir . ' - ' . ($error ? $error['message'] : ''));
                        continue;
                    }
                }
                
                if (!@copy($item->getPathname(), $destPath)) {
                    $error = error_get_last();
                    log_message('error', 'Error copiant fitxer: ' . $item->getPathname() . ' -> ' . $destPath . ' - ' . ($error ? $error['message'] : ''));
                }
            }
        }
    }
    
    /**
     * Crear ZIP des d'un directori
     */
    private function createZipFromDirectory(string $sourceDir, string $zipPath): array
    {
        if (!class_exists('ZipArchive')) {
            return [
                'success' => false,
                'message' => 'ZipArchive no està disponible'
            ];
        }
        
        $zip = new \ZipArchive();
        
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return [
                'success' => false,
                'message' => 'No s\'ha pogut crear el fitxer ZIP'
            ];
        }
        
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceDir, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $filePath = $file->getPathname();
                $relativePath = substr($filePath, strlen($sourceDir) + 1);
                $zip->addFile($filePath, $relativePath);
            }
        }
        
        $zip->close();
        
        return [
            'success' => true,
            'path' => $zipPath
        ];
    }
    
    /**
     * Eliminar directori recursivament
     */
    private function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        
        foreach ($iterator as $file) {
            if ($file->isDir()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        
        rmdir($dir);
    }
    
    /**
     * Descarregar estudi anonimitzat
     */
    public function download()
    {
        $zipInfo = session()->get('anonymized_zip');
        
        if (!$zipInfo || !file_exists($zipInfo['path'])) {
            return redirect()->to('/anonymize')->with('error', 'Fitxer ZIP no trobat o expirat');
        }
        
        // Netejar ZIPs antics (més de 1 hora)
        if (time() - $zipInfo['created'] > 3600) {
            if (file_exists($zipInfo['path'])) {
                unlink($zipInfo['path']);
            }
            session()->remove('anonymized_zip');
            return redirect()->to('/anonymize')->with('error', 'El fitxer ZIP ha expirat');
        }
        
        // Descarregar fitxer
        return $this->response->download($zipInfo['path'], null)
                              ->setFileName($zipInfo['name']);
    }
    
    /**
     * Trobar el primer fitxer DICOM en un directori (recursiu)
     */
    private function findFirstDicomFile(string $dir): ?string
    {
        log_message('info', "[DICOM SEARCH] Buscant fitxers DICOM a: {$dir}");
        
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)
            );
            
            $filesChecked = 0;
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $filesChecked++;
                    $filePath = $file->getPathname();
                    $ext = strtolower($file->getExtension());
                    
                    // Prioritzar fitxers sense extensió o amb .dcm/.dicom
                    if (empty($ext) || $ext === 'dcm' || $ext === 'dicom') {
                        log_message('info', "[DICOM SEARCH] Primer DICOM trobat (per extensió): {$filePath}");
                        return $filePath;
                    }
                    
                    // Si té una extensió diferent, intentar verificar si és DICOM pel contingut
                    // (els fitxers DICOM comencen amb 128 bytes seguits de 'DICM')
                    if ($filesChecked <= 10) { // Només els primers 10 fitxers per no fer-ho lent
                        $handle = @fopen($filePath, 'rb');
                        if ($handle) {
                            fseek($handle, 128);
                            $magic = fread($handle, 4);
                            fclose($handle);
                            
                            if ($magic === 'DICM') {
                                log_message('info', "[DICOM SEARCH] Primer DICOM trobat (per magic bytes): {$filePath}");
                                return $filePath;
                            }
                        }
                    }
                }
            }
            
            log_message('warning', "[DICOM SEARCH] Cap fitxer DICOM trobat després de revisar {$filesChecked} fitxers");
        } catch (\Exception $e) {
            log_message('error', 'Error buscant fitxer DICOM: ' . $e->getMessage());
        }
        
        return null;
    }
    
    /**
     * Extreure tags rellevants d'un fitxer DICOM
     */
    private function extractDicomTags(string $filePath): array
    {
        // Executar dcmdump per extreure tags
        $command = sprintf('dcmdump %s 2>&1', escapeshellarg($filePath));
        
        exec($command, $output, $returnCode);
        
        if ($returnCode !== 0) {
            return [
                'success' => false,
                'message' => 'No s\'ha pogut llegir el fitxer DICOM'
            ];
        }
        
        $tags = [
            'patient_id' => '',
            'patient_name' => '',
            'patient_name_first' => '',
            'patient_name_last' => '',
            'patient_sex' => '',
            'patient_birth_date' => '',
            'accession_number' => '',
            'study_instance_uid' => '',
            'series_instance_uid' => '',
            'study_date' => '',
            'modality' => ''
        ];
        
        foreach ($output as $line) {
            // (0010,0020) Patient ID
            if (preg_match('/\(0010,0020\).*?\[(.*?)\]/', $line, $matches)) {
                $tags['patient_id'] = trim($matches[1]);
            }
            
            // (0010,0010) Patient Name
            if (preg_match('/\(0010,0010\).*?\[(.*?)\]/', $line, $matches)) {
                $fullName = trim($matches[1]);
                $tags['patient_name'] = $fullName;
                
                // Separar nom i cognoms (format DICOM: COGNOMS^NOM)
                $nameParts = explode('^', $fullName);
                if (count($nameParts) >= 2) {
                    $tags['patient_name_last'] = trim($nameParts[0]); // Cognoms
                    $tags['patient_name_first'] = trim($nameParts[1]); // Nom
                } else {
                    $tags['patient_name_last'] = $fullName;
                    $tags['patient_name_first'] = '';
                }
            }
            
            // (0010,0040) Patient Sex
            if (preg_match('/\(0010,0040\).*?\[(.*?)\]/', $line, $matches)) {
                $tags['patient_sex'] = trim($matches[1]);
            }
            
            // (0010,0030) Patient Birth Date
            if (preg_match('/\(0010,0030\).*?\[(.*?)\]/', $line, $matches)) {
                $tags['patient_birth_date'] = trim($matches[1]);
            }
            
            // (0008,0050) Accession Number
            if (preg_match('/\(0008,0050\).*?\[(.*?)\]/', $line, $matches)) {
                $tags['accession_number'] = trim($matches[1]);
            }
            
            // (0020,000d) Study Instance UID
            if (preg_match('/\(0020,000d\).*?\[(.*?)\]/', $line, $matches)) {
                $tags['study_instance_uid'] = trim($matches[1]);
            }
            
            // (0020,000e) Series Instance UID
            if (preg_match('/\(0020,000e\).*?\[(.*?)\]/', $line, $matches)) {
                $tags['series_instance_uid'] = trim($matches[1]);
            }
            
            // (0008,0020) Study Date
            if (preg_match('/\(0008,0020\).*?\[(.*?)\]/', $line, $matches)) {
                $tags['study_date'] = trim($matches[1]);
            }
            
            // (0008,0060) Modality
            if (preg_match('/\(0008,0060\).*?\[(.*?)\]/', $line, $matches)) {
                $tags['modality'] = trim($matches[1]);
            }
        }
        
        return [
            'success' => true,
            'tags' => $tags
        ];
    }
    
    /**
     * Anonimitzar l'estructura de directoris renombrant directoris amb CIP pel hash
     */
    private function anonymizeDirectoryStructure(string $baseDir, string $cipPatient, string $hash): void
    {
        try {
            // Buscar recursivament directoris que coincideixin amb el CIP del pacient
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($baseDir, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            
            $dirsToRename = [];
            
            foreach ($iterator as $item) {
                if ($item->isDir()) {
                    $dirName = basename($item->getPathname());
                    
                    // Si el nom del directori coincideix amb el CIP del pacient
                    if ($dirName === $cipPatient) {
                        $dirsToRename[] = $item->getPathname();
                        log_message('info', "[ANONIMITZA DIR] Trobat directori amb CIP: {$item->getPathname()}");
                    }
                }
            }
            
            // Renombrar els directoris trobats (de més profund a més superficial per evitar conflictes)
            rsort($dirsToRename); // Ordenar per path més llarg primer
            
            foreach ($dirsToRename as $oldPath) {
                $parentDir = dirname($oldPath);
                $newPath = $parentDir . '/' . $hash;
                
                log_message('info', "[ANONIMITZA DIR] Renombrant: {$oldPath} -> {$newPath}");
                
                if (file_exists($newPath)) {
                    log_message('warning', "[ANONIMITZA DIR] El directori destí ja existeix: {$newPath}");
                    continue;
                }
                
                $renamed = @rename($oldPath, $newPath);
                
                if ($renamed) {
                    log_message('info', "[ANONIMITZA DIR] Directori renombrat correctament");
                } else {
                    log_message('error', "[ANONIMITZA DIR] Error renombrant directori");
                }
            }
            
            if (empty($dirsToRename)) {
                log_message('info', "[ANONIMITZA DIR] No s'ha trobat cap directori amb el CIP del pacient ({$cipPatient})");
            }
            
        } catch (\Exception $e) {
            log_message('error', "[ANONIMITZA DIR] Error anonimitzant estructura: " . $e->getMessage());
        }
    }
}
