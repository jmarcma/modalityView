# ANONIMITZADOR DICOM - INTEGRACIÓ AMB BASE DE DADES

## 📋 RESUM DE LA IMPLEMENTACIÓ

### 🎯 Objectiu
Integrar el mòdul d'anonimització amb la base de dades `bdcodifica` per:
1. Validar processos contra `tb_processos`
2. Obtenir el hash automàticament
3. Registrar dades del pacient i estudi

---

## 🔄 FLUX COMPLET

### 1. **Usuari selecciona estudi i introdueix nom del procés**
   - Camp únic: **"Nom del Procés"** (proces_id)
   - Màxim 10 caràcters
   - Exemple: `1`, `2`, `teledermato`, `ms-line`

### 2. **Sistema valida el procés**
   ```sql
   SELECT proces_hash FROM tb_processos WHERE proces_id = 'nom_introduit'
   ```
   - ✅ Si existeix: Obté el hash i continua
   - ❌ Si NO existeix: Mostra modal d'error i atura el procés

### 3. **Sistema llegeix primer fitxer DICOM**
   - Busca recursivament el primer fitxer DICOM de l'estudi
   - Executa `dcmdump` per extreure tags

### 4. **Tags extrets del DICOM**
   ```
   (0010,0020) Patient ID          → NHC original
   (0010,0010) Patient Name        → Nom i cognoms (format: COGNOMS^NOM)
   (0010,0040) Patient Sex         → Sexe
   (0010,0030) Patient Birth Date  → Data naixement
   (0008,0050) Accession Number    → ACN
   (0020,000d) Study Instance UID  → UID de l'estudi
   (0020,000e) Series Instance UID → UID de la sèrie
   (0008,0020) Study Date          → Data de l'estudi
   (0008,0060) Modality            → Modalitat (CT, MR, etc.)
   ```

### 5. **Sistema guarda a `tb_individus`**
   ```sql
   INSERT INTO tb_individus (
       id_proces,
       hash_proces,
       id_nhc,
       nhc,
       nom,
       cognoms,
       sexe,
       datanaix,
       acn
   ) VALUES (
       'proces_id',           -- Nom del procés introduït
       'hash_obtingut',       -- Hash de tb_processos
       'NHC_original',        -- Patient ID del DICOM
       'NHC_original',        -- Patient ID del DICOM (duplicat)
       'NOM',                 -- Part NOM de Patient Name
       'COGNOMS',             -- Part COGNOMS de Patient Name
       'M/F',                 -- Patient Sex
       '19800101',            -- Patient Birth Date
       'ACN123'               -- Accession Number
   );
   ```
   - **Nota**: Només s'insereix si NO existeix ja (evita duplicats)

### 6. **Sistema guarda a `tb_estudis`**
   ```sql
   INSERT INTO tb_estudis (
       id_nhc,
       id_proces,
       hash_proces,
       acn,
       study_instance_uid,
       serie_instance_uid,
       data_estudi,
       modalitat
   ) VALUES (
       'NHC_original',
       'proces_id',
       'hash_obtingut',
       'ACN123',
       '1.2.3.4.5.6.7.8',
       '1.2.3.4.5.6.7.8.9',
       '20241113',
       'MR'
   );
   ```
   - **Nota**: Només s'insereix si NO existeix ja (per Study Instance UID)

### 7. **Sistema anonimitza fitxers DICOM**
   ```bash
   dcmodify -ie -nb \
     -m "(0010,0010)=proces_id" \
     -m "(0010,0020)=hash_obtingut" \
     fitxer.dcm
   ```
   - **Patient Name (0010,0010)**: `proces_id` (ex: "1", "teledermato")
   - **Patient ID (0010,0020)**: `hash_obtingut` (ex: "6b766445e554ce94...")

### 8. **Sistema crea ZIP i permet descàrrega**
   - Fitxer ZIP amb tots els DICOMs anonimitzats
   - Disponible durant 1 hora

---

## 🗄️ BASE DE DADES

### Connexió
```php
Host:     localhost
User:     codifica
Password: CodificaHash
Database: bdcodifica
```

### Taules Utilitzades

#### `tb_processos`
```sql
proces_id (VARCHAR 10)      PRIMARY KEY
proces_desc (VARCHAR 100)
proces_data (DATE)
proces_hash (VARCHAR 80)    ← Hash que s'utilitza per anonimitzar
proces_observacions (VARCHAR 2000)
```

**Dades actuals**:
| proces_id | proces_desc   | proces_hash              |
|-----------|---------------|--------------------------|
| 1         | teledermato   | 1fdfef52cb4cd685...      |
| 2         | ms-line       | 6b766445e554ce94...      |

#### `tb_individus`
```sql
id (INT 11)                 PRIMARY KEY AUTO_INCREMENT
id_proces (VARCHAR 50)
hash_proces (VARCHAR 50)
id_nhc (VARCHAR 50)         ← NHC original del pacient
nhc (VARCHAR 50)
nom (VARCHAR 50)            ← Nom del pacient
cognoms (VARCHAR 50)        ← Cognoms del pacient
sexe (VARCHAR 14)
datanaix (VARCHAR 50)
acn (VARCHAR 50)            ← Accession Number
data_update (TIMESTAMP)
```

#### `tb_estudis`
```sql
id (INT 11)                 PRIMARY KEY AUTO_INCREMENT
id_nhc (VARCHAR 50)
id_proces (VARCHAR 50)
hash_proces (VARCHAR 50)
acn (VARCHAR 50)
study_instance_uid (VARCHAR 300)
serie_instance_uid (VARCHAR 300)
data_estudi (VARCHAR 50)
modalitat (VARCHAR 50)
```

---

## 💻 FITXERS MODIFICATS

### 1. `/app/Config/Database.php`
- Afegida connexió `codifica`:
  ```php
  public array $codifica = [
      'hostname' => 'localhost',
      'username' => 'codifica',
      'password' => 'CodificaHash',
      'database' => 'bdcodifica',
      ...
  ];
  ```

### 2. `/app/Controllers/AnonymizeController.php`
- **Funció `anonymizeStudy()`**: Modificada per:
  - Acceptar només `proces_id` (abans era hash_id + study_name)
  - Consultar `tb_processos` per obtenir hash
  - Validar existència del procés
  - Llegir primer DICOM de l'estudi
  - Guardar dades a `tb_individus` i `tb_estudis`
  - Anonimitzar amb proces_id i hash obtingut

- **Nova funció `findFirstDicomFile()`**:
  - Busca recursivament el primer fitxer DICOM
  - Suporta fitxers sense extensió, .dcm, .dicom

- **Nova funció `extractDicomTags()`**:
  - Executa `dcmdump` sobre un fitxer DICOM
  - Parseja la sortida per extreure tags rellevants
  - Retorna array amb tots els tags necessaris

### 3. `/app/Views/anonymize/index.php`
- **Formulari**: Canviat de 2 camps a 1:
  - ❌ Eliminat: "Hash ID"
  - ❌ Eliminat: "Nom de l'Estudi"
  - ✅ Nou: "Nom del Procés" (proces_id)

- **Missatges d'ajuda**: Actualitzats per explicar:
  - Consulta automàtica a BD
  - Guardat automàtic de dades
  - Relació entre proces_id i hash

- **JavaScript**: Afegit control per modal d'error quan el procés no existeix

---

## ✅ TESTS REALITZATS

### Test 1: Connexió BD
```bash
php test_bd_codifica.php
```
- ✅ Connexió establerta
- ✅ Taula `tb_processos`: 2 registres
- ✅ Taula `tb_individus`: 2 registres
- ✅ Taula `tb_estudis`: 35,859 registres

### Test 2: Extreure tags DICOM
```bash
dcmdump /media/dicomAnonimidzed/senseAnonimitzar/10811419/.../1780
```
- ✅ Patient Name: `VELAZQUEZ RAMIREZ^CRISTINA`
- ✅ Patient ID: `VERA1740217008`
- ✅ Accession Number: Detectat
- ✅ Study/Series UIDs: Detectats

---

## 📝 EXEMPLES D'ÚS

### Exemple 1: Anonimitzar amb procés "1" (teledermato)

1. **Seleccionar estudi**: `/media/dicomAnonimidzed/senseAnonimitzar/10811419/`
2. **Introduir nom del procés**: `1`
3. **Sistema consulta**:
   ```sql
   SELECT proces_hash FROM tb_processos WHERE proces_id = '1'
   → Retorna: '1fdfef52cb4cd685...'
   ```
4. **Sistema llegeix DICOM**: Obté dades del pacient
5. **Sistema guarda**:
   - `tb_individus`: NHC original + dades pacient + proces=1
   - `tb_estudis`: Study UID + proces=1
6. **Sistema anonimitza**:
   - Patient Name → `1`
   - Patient ID → `1fdfef52cb4cd685...`
7. **Descarrega ZIP** amb estudis anonimitzats

### Exemple 2: Error de validació

1. **Introduir procés inexistent**: `PROC999`
2. **Sistema consulta**: No troba el procés
3. **Sistema mostra modal**:
   ```
   ⚠️ Error de Validació

   El procés "PROC999" no existeix a la base de dades

   Si us plau, verifica que el nom del procés existeix...
   ```
4. **Procés s'atura** (no es fa anonimització)

---

## 🔒 SEGURETAT

- ✅ Validació obligatòria del proces_id contra BD
- ✅ Evita duplicats a tb_individus i tb_estudis
- ✅ Logs d'operacions a Apache error.log
- ✅ Estudi original MAI es modifica
- ✅ Transaccions de BD amb try/catch per evitar errors crítics

---

## 📊 ESTAT ACTUAL

**Data implementació**: 13 novembre 2024
**Versió**: 2.0
**Estat**: ✅ Implementat i llest per provar

**Pendent**:
- [ ] Test complet amb usuari real
- [ ] Verificar inserció correcta a tb_individus
- [ ] Verificar inserció correcta a tb_estudis
- [ ] Validar anonimització amb dcmdump després del procés

---

**Autor**: Equip ConsultWL
**Última actualització**: 13/11/2024 14:30
