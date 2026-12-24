# Format CLIF — Spécification CritiCare (v1.0)

> Référence normative : **CLIF 2.1.0 Data Dictionary** — https://clif-icu.com/data-dictionary/data-dictionary-2.1.0
> Ce document fige comment CritiCare se conforme au *Common Longitudinal ICU data Format* (CLIF).
> Toute nouvelle table/colonne de l'application DOIT respecter ces règles.

## 1. Principes CLIF applicables à CritiCare

1. **Format longitudinal** : une ligne par événement daté (pas de colonnes « jour 1, jour 2… »).
2. **Clés** : `patient_id` (individu) et `hospitalization_id` (séjour). Dans CritiCare : `patients.record_number` (IPP) et `hospitalizations.id`.
3. **Double colonne systématique** : `*_name` = libellé brut saisi dans l'application ; `*_category` = valeur standardisée issue des listes mCIDE (minimum Common ICU Data Elements). Toute liste déroulante CritiCare doit définir ses deux versions.
4. **Dates/heures** : datetime conscient du fuseau, exporté en UTC au format `YYYY-MM-DD HH:MM:SS+00:00` ; dates seules `YYYY-MM-DD`. Stockage applicatif en heure locale (Africa/Algiers), conversion UTC à l'export.
5. **Sémantique** : en CLIF strict, une `hospitalization` couvre tout le séjour hospitalier ; les mouvements internes (entrée/sortie de réanimation) vivent dans la table `adt`. CritiCare v1 modélise le **séjour de réanimation** comme unité principale — voir §4 pour la règle d'export.
6. **Mortalité** : définie par `discharge_category = "Expired"`.
7. **Désidentification à l'export** : `first_name`, `last_name`, `phone`, `address` ne sont JAMAIS exportés ; seul `patient_id` (= IPP pseudonymisé) sort de l'application.

## 2. Tables CLIF 2.1.0 et périmètre CritiCare

| Table CLIF | Contenu | Statut CritiCare |
|---|---|---|
| `patient` | Démographie invariante | ✅ Existe (`patients`) |
| `hospitalization` | Une ligne par séjour | ✅ Existe (`hospitalizations`) |
| `adt` | Mouvements (lit, unité, entrée/sortie) | ✅ Existe (`adt`, alignée CLIF 3.0 : `room_id`, `bed_id`) |
| `vitals` | Signes vitaux horodatés | ✅ Existe (`vitals`, CLIF 3.0) |
| `respiratory_support` | Ventilation (device, mode, FiO2, PEEP…) | ⏳ Planifié |
| `medication_admin_continuous` | Perfusion continue (catécholamines, sédation) | ⏳ Planifié |
| `medication_admin_intermittent` | Doses discrètes (ATB, bolus) | ⏳ Planifié |
| `labs` | Biologie horodatée, unités de référence | ⏳ Planifié |
| `patient_assessments` | Scores et évaluations (GCS, RASS, douleur…) | ⏳ Planifié |
| `position` | Décubitus / prone | ⏳ Planifié |
| `crrt_therapy` | Épuration extrarénale continue | ⏳ Planifié |
| `microbiology_culture` / `microbiology_susceptibility` | Microbiologie | 🔵 Plus tard |
| `hospital_diagnosis` / `patient_procedures` | Diagnostics/procédures codés (CIM-10) | 🔵 Plus tard |
| `code_status` | Limitations thérapeutiques | ✅ Existe (`code_status`, CLIF 3.0) |

Tables applicatives **hors périmètre CLIF** (jamais exportées) : `audit_logs` (traçabilité), `settings` (paramétrage du service : nom hôpital/service, nombre de lits, listes de services).

## 3. Correspondance schéma CritiCare ↔ CLIF

### `patients` ↔ table CLIF `patient`

| CritiCare | CLIF | Règle |
|---|---|---|
| `record_number` | `patient_id` | IPP unique, pseudonyme d'export |
| `birth_date` | `birth_date` | Identique (`YYYY-MM-DD`) |
| `sex_category` | `sex_category` | Mapping : `M → Male`, `F → Female`, `X → Unknown` |
| — | `death_dttm` | À ajouter : renseigné à la clôture « décès » |
| `first_name`, `last_name`, `phone`, `address` | — | Champs locaux uniquement, jamais exportés |

### `hospitalizations` ↔ table CLIF `hospitalization`

| CritiCare | CLIF | Règle |
|---|---|---|
| `id` | `hospitalization_id` | Identifiant du séjour de réanimation |
| `admission_dttm` | `admission_dttm` | Identique (entrée en réanimation) |
| `discharge_dttm` | `discharge_dttm` | Identique (sortie de réanimation) |
| `admission_source` (services paramétrables) | `admission_type_name` | Libellé brut conservé tel quel ; liste éditée dans /admin/settings |
| — | `admission_type_category` | À dériver : mapping des services + admissions directes vers les catégories mCIDE |
| `status` / `discharge_destination` | `discharge_category` | Mapping ci-dessous |
| `death_cause` | — | Champ local sans équivalent CLIF 2.1.0 : texte libre obligatoire si décès ; pourra alimenter `hospital_diagnosis` |
| `bed_number` | `adt.bed_id` | Lit courant (copie du dernier segment `adt`) |
| — | `age_at_admission` | Calculé à l'export depuis `birth_date` |

**Mapping `status` + destination → `discharge_category` :**

| CritiCare | `discharge_category` CLIF |
|---|---|
| `active` | `Still Admitted` |
| `deceased` | `Expired` |
| `transferred` → Domicile | `Home` |
| `transferred` → Autre hôpital | `Acute Care Hospital` |
| `transferred` → autre service du même hôpital | Voir §4 (mouvement `adt`, le séjour hospitalier CLIF continue) |

## 4. Écart conceptuel connu (décision v1)

CritiCare est une application **périmètre réanimation** : sa `hospitalization` = le séjour en réanimation, pas le séjour hospitalier complet. En CLIF strict, un transfert réanimation → service du même hôpital ne clôt PAS l'hospitalization : c'est une ligne `adt` (`out_dttm` de l'ICU, `location_category = "ward"` ensuite).

Règle d'export figée pour CritiCare v1 :
- chaque séjour de réanimation exporte une ligne `hospitalization` + une ligne `adt` (`location_name = bed_number`, `location_category = "icu"`, `in_dttm = admission_dttm`, `out_dttm = discharge_dttm`) ;
- `discharge_category` suit le mapping du §3 ; le cas « autre service du même hôpital » sera raffiné en v2 si un jour l'application couvre l'aval hospitalier.

## 5. Conventions pour les prochaines tables

Noms de tables et colonnes **identiques** au dictionnaire CLIF 2.1.0 (snake_case). Points de vigilance par table :

- **`vitals`** : `hospitalization_id`, `recorded_dttm`, `vital_name`, `vital_category`, `vital_value`, `meas_site_name`. Les 9 `vital_category` mCIDE : `heart_rate`, `resp_rate`, `sbp`, `dbp`, `map`, `spo2`, `temp_c`, `height_cm`, `weight_kg`.
- **`respiratory_support`** : table large, une ligne par relevé horodaté. `device_category` ∈ {`IMV`, `NIPPV`, `CPAP`, `High Flow NC`, `Face Mask`, `Trach Collar`, `Nasal Cannula`, `Room Air`, `Other`} ; `mode_category` standardisé (Assist Control, SIMV, Pression support/CPAP…) ; champs `fio2_set`, `peep_set`, `resp_rate_set`, `lpm_set`, `tracheostomy`.
- **`medication_admin_continuous`** : `med_category` = principe actif standardisé (`norepinephrine`, `epinephrine`, `vasopressin`, `propofol`, `midazolam`…) ; `med_group` (`vasoactives`, `sedation`, `anticoagulation`…) ; `med_dose` + `med_dose_unit` ; **l'arrêt d'une perfusion = une ligne `med_dose = 0` avec `mar_action_category = "stopped"`** (pas de colonne end_dttm).
- **`labs`** : une ligne par résultat ; `lab_category` mCIDE, `lab_value` (brut) + `lab_value_numeric`, `reference_unit` imposée par catégorie (convertir à la saisie si besoin).
- **`patient_assessments`** : `assessment_category` (`gcs_total`, `gcs_eye`, `gcs_verbal`, `gcs_motor`, `rass`…), `assessment_group` (`Neurological`, `Sedation`, `Pain`…), résultat dans `numerical_value` / `categorical_value` / `text_value`.

## 6. Check-list avant toute nouvelle fonctionnalité

- [ ] Le nom de table/colonne suit le dictionnaire CLIF 2.1.0
- [ ] Chaque liste déroulante a son couple `*_name` / `*_category`
- [ ] Les horodatages sont des `datetime` (pas de `date` tronquée pour les événements)
- [ ] La clé de rattachement est `hospitalization_id` (jamais `patient_id` seul pour les événements de séjour, sauf `code_status` et `microbiology_culture`)
- [ ] La migration est versionnée + ce document mis à jour si nouvelle table


## 5. Table `adt` (CLIF 3.0) — implémentée

Référence : https://clif-icu.com/data-dictionary/data-dictionary-3.0.0 (section `adt`).
Une ligne = un segment de localisation physique (start-stop). L'`adt` décrit **où** est le patient, pas son statut.

| CritiCare `adt` | CLIF 3.0 | Règle |
|---|---|---|
| `hospitalization_id` | `hospitalization_id` | Séjour de réanimation |
| `in_dttm` / `out_dttm` | `in_dttm` / `out_dttm` | `out_dttm` vide = segment en cours ; export en UTC |
| `location_name` | `location_name` | Nom du service (paramètre `service_name`) |
| `location_category` | `location_category` | `icu` pour la réanimation ; valeurs mCIDE : ed, ward, stepdown, icu, procedural, l_and_d, hospice, psych, rehab, radiology, dialysis, other |
| `location_type` | `location_type` | Paramètre `icu_location_type` (défaut `medical_icu`), selon les capacités infirmières de l'unité |
| `room_id` | `room_id` | Chambre / box, texte libre (facultatif) |
| `bed_id` | `bed_id` | Numéro de lit |
| — | `hospital_id`, `hospital_type` | Ajoutés à l'export (`academic` pour un CHU) |

Règles applicatives :
- **Admission** → ouverture automatique d'un segment `icu` (`in_dttm = admission_dttm`).
- **Changement de lit** (écran « Changer de lit », rôles ADMIN/SENIOR/JUNIOR/NURSE) → clôture du segment en cours et ouverture d'un nouveau ; `hospitalizations.bed_number` est mis à jour ; action tracée `adt.bed_changed`.
- **Sortie (transfert/décès)** → clôture du segment en cours à `discharge_dttm`.
- **Contrôles** : `out_dttm > in_dttm`, lit cible libre, aucun mouvement sur un séjour clôturé.
- La migration reprend les séjours existants (un segment par séjour).


## 6. Table `code_status` (CLIF 3.0) — implémentée

Référence : https://clif-icu.com/data-dictionary/data-dictionary-3.0.0 (section `code_status`).
En CLIF 3.0, la table est rattachée au **patient** (`patient_id`, pas de `hospitalization_id`). Elle représente l'intention du clinicien en matière de limitation des soins.

| CritiCare `code_status` | CLIF 3.0 | Règle |
|---|---|---|
| `patient_id` | `patient_id` | Exporté via l'IPP pseudonymisé |
| `start_dttm` | `start_dttm` | Heure de la décision ; export en UTC |
| `code_status_name` | `code_status_name` | Libellé français saisi (ou texte libre si « Autre ») |
| `code_status_category` | `code_status_category` | mCIDE : dnr, dnar, udnr, dnr_or_dni, dnar_or_dni, dni_only, and, full, presume_full, other |
| `hospitalization_id` | — | Local : séjour pendant lequel la décision a été prise (non exporté) |
| `comment` | — | Local : contexte de la décision (non exporté) |

Choix proposés à la saisie (catégorie CLIF) :

| Libellé CritiCare | Catégorie |
|---|---|
| Réanimation complète | `full` |
| Pas d'intubation (DNI) | `dni_only` |
| Pas de réanimation cardio-pulmonaire en cas d'arrêt (DNR) | `dnr` |
| Ni réanimation cardio-pulmonaire ni intubation (DNR + DNI) | `dnr_or_dni` |
| Soins de confort exclusifs (arrêt des thérapeutiques actives) | `and` |
| Autre limitation (à préciser) | `other` |
| Aucune décision saisie pendant le séjour (affichage seulement) | `presume_full` |

Règles applicatives :
- Saisie réservée aux rôles **SENIOR** et **ADMIN** ; consultation par tous ; action tracée `code_status.changed`.
- Historique en écriture seule : une nouvelle décision remplace la précédente, rien n'est modifié ni supprimé.
- Le statut affiché pour un séjour est la dernière décision prise **depuis l'admission** : une limitation d'un séjour antérieur n'est jamais reprise automatiquement.
- Aucune saisie sur un séjour clôturé ; la décision ne peut pas précéder l'admission.


## 7. Table `vitals` (CLIF 3.0) — implémentée

Référence : https://clif-icu.com/data-dictionary/data-dictionary-3.0.0 (section `vitals`).
Format long : **une mesure par ligne**. Un relevé saisi à l'écran produit autant de lignes que de paramètres renseignés.

| CritiCare `vitals` | CLIF 3.0 | Règle |
|---|---|---|
| `hospitalization_id` | `hospitalization_id` | Séjour de réanimation |
| `recorded_dttm` | `recorded_dttm` | Heure de saisie (automatique) ; export UTC |
| `measured_dttm` | `measured_dttm` | Heure de la mesure au lit (saisie, défaut = maintenant) ; export UTC |
| `vital_name` | `vital_name` | Libellé français |
| `vital_category` | `vital_category` | 11 valeurs CLIF (ci-dessous) |
| `vital_value` | `vital_value` | Unité de référence CLIF |
| `meas_site_name` | `meas_site_name` | PA : `cuff` (brassard) ou `arterial` (cathéter) ; autres : `unspecified` |
| `entered_in_error_at/_by` | — | Local : mesure barrée, **exclue de l'export** |

| Catégorie | Libellé | Unité | Bornes acceptées |
|---|---|---|---|
| `heart_rate` | FC | bpm | 0–300 |
| `sbp` / `dbp` / `map` | PAS / PAD / PAM | mmHg | 0–300 / 0–250 / 0–250 |
| `respiratory_rate` | FR | /min | 0–80 |
| `spo2` | SpO2 | % | 0–100 |
| `temp_c` | Température | °C | 25–45 |
| `weight_kg` | Poids | kg | 0,5–400 |
| `height_cm` | Taille | cm | 30–250 |
| `intracranial_pressure` | PIC | mmHg | −10–100 |
| `pulse_pressure_variation` | VPP | % | 0–100 |

Règles applicatives :
- Saisie : tous les rôles cliniques (ADMIN, SENIOR, JUNIOR, INTERN, NURSE) ; consultation : tous.
- PAS > PAD obligatoire ; la PAM n'est jamais calculée automatiquement (CLIF : ligne `map` propre).
- Mesure ni antérieure à l'admission, ni dans le futur ; aucune saisie sur un séjour clôturé.
- Correction : une mesure erronée est **barrée** (auteur de la saisie, SENIOR ou ADMIN), jamais supprimée ; tracé `vitals.entered_in_error`.
- Courbes (Chart.js embarqué dans le build, fonctionne sans Internet) : 24 h, 72 h, 7 jours ou séjour entier.
