# Anonimitzador DICOM - Instruccions

## Descripció
Aquest mòdul permet anonimitzar estudis DICOM complets modificant els tags de pacient i generant un fitxer ZIP descarregable.

**Directori d'estudis**: `/media/dicomAnonimidzed/senseAnonimitzar/` (unitat Samba muntada)

**Unitat de xarxa**: `//10.80.70.40/multimedia/informatica/MarcM/imatgesDicom`

## Funcionalitats

### 1. Explorador de Directoris
- Navega pels directoris del servidor
- Mostra el nombre de fitxers DICOM en cada carpeta
- Suport per estructures recursives

### 2. Anonimització
Modifica els següents tags DICOM:
- **(0010,0010) Patient Name**: Es substitueix pel **Nom de l'Estudi**
- **(0010,0020) Patient ID**: Es substitueix pel **Hash ID**

### 3. Generació de ZIP
- Crea una còpia temporal de l'estudi
- Anonimitza tots els fitxers DICOM
- Genera un ZIP descarregable
- Elimina els fitxers temporals després

## Comanda dcmodify utilitzada

```bash
dcmodify -ie -nb \
  -m "(0010,0010)=NOM_ESTUDI" \
  -m "(0010,0020)=HASH_ID" \
  fitxer.dcm
```

Paràmetres:
- `-ie`: Ignore errors (continuar si hi ha errors)
- `-nb`: No backup (no crear còpia de seguretat .bak)
- `-m`: Modify tag (modificar tag DICOM)

## Exemples d'Ús

### Exemple 1: Estudi Cardíac
- **Hash ID**: `a3f2e9d8c1b4567890abcdef12345678`
- **Nom Estudi**: `CARDIAC_STUDY_001`

### Exemple 2: Estudi Neurològic
- **Hash ID**: `b7e4c2f1a9d3456789fedcba09876543`
- **Nom Estudi**: `NEURO_MRI_2024_001`

## Estudis Reals Disponibles

Directori: `/media/dicomAnonimidzed/senseAnonimitzar/`

**Estudi Real - 10811419**:
- **Localització**: `/media/dicomAnonimidzed/senseAnonimitzar/10811419/`
- **Fitxers DICOM**: 1,816 fitxers
- **Patient Name**: `VELAZQUEZ RAMIREZ^CRISTINA`
- **Patient ID**: `VERA1740217008`
- **Modalitat**: MR (Magnetic Resonance)
- **Data creació**: 2024-11-12

**Estudis de Prova** (si necessites testejar):
- Directori: `/writable/uploads/estudis_demo/`
- ESTUDI_001: 5 fitxers DICOM de prova

## Verificació d'Anonimització

Abans de l'anonimització:
```bash
dcmdump image_001.dcm | grep -E "(0010,0010|0010,0020)"
# (0010,0010) PN [PACIENT^ORIGINAL]
# (0010,0020) LO [PAC123456]
```

Després de l'anonimització:
```bash
dcmdump image_001.dcm | grep -E "(0010,0010|0010,0020)"
# (0010,0010) PN [NOM_ESTUDI]
# (0010,0020) LO [HASH_ID]
```

## Requisits Tècnics

### Software Necessari
- **DCMTK** (dcmodify, dcmdump)
  - Instal·lat a: `/usr/bin/dcmodify`
  - Versió: 3.6.7

- **PHP Extensions**
  - ZipArchive (per crear fitxers ZIP)

### Permisos
- Lectura en directoris d'estudis
- Escriptura en `/tmp` per fitxers temporals

## Seguretat

### Limitacions
- L'estudi original **NO es modifica**
- Es crea sempre una còpia temporal
- Els fitxers temporals s'eliminen després de generar el ZIP
- El ZIP es conserva durant **1 hora** màxim

### Tags Modificats
Només es modifiquen 2 tags:
- Patient Name (0010,0010)
- Patient ID (0010,0020)

**IMPORTANT**: Altres tags identificatius NO es modifiquen automàticament:
- Referring Physician Name (0008,0090)
- Operator's Name (0008,1070)
- Performing Physician Name (0008,1050)
- etc.

Si necessites una anonimització completa, considera utilitzar eines especialitzades com:
- DICOM Anonymizer
- CTP (Clinical Trial Processor)
- Orthanc amb plugin d'anonimització

## Troubleshooting

### Error: "dcmodify not found"
```bash
sudo apt-get install dcmtk
```

### Error: "ZipArchive no disponible"
```bash
sudo apt-get install php-zip
sudo systemctl restart apache2
```

### Error: "Permission denied"
```bash
# Permisos del directori writable
sudo chown -R www-data:www-data /var/www/consultWL/writable/
sudo chmod -R 755 /var/www/consultWL/writable/
```

## Desenvolupament

### Estructura de Fitxers
```
app/
├── Controllers/
│   └── AnonymizeController.php
├── Views/
│   └── anonymize/
│       └── index.php
└── Config/
    └── Routes.php

writable/
└── uploads/
    └── estudis_demo/
        ├── ESTUDI_001/
        └── ESTUDI_002/
```

### Rutes
- `GET /anonymize` - Pàgina principal
- `GET /anonymize/browse?path=X` - Explorar directori
- `POST /anonymize/process` - Processar anonimització
- `GET /anonymize/download` - Descarregar ZIP

## Autors
- Data: Novembre 2024
- Framework: CodeIgniter 4
- Frontend: Tailwind CSS + Font Awesome
