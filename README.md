# ProgrammePlus — Module Ianseo de mise en page avancée du programme (PDF)

**ProgrammePlus** est un module personnalisé pour **Ianseo** permettant de concevoir, enrichir et imprimer en PDF le **programme de la compétition**, la **liste des officiels** (affectés par départ) et le **Jury d’Appel** — tout en conservant **l’en-tête et le pied de page officiels Ianseo** (`OrisPDF`).

Il résout les limites d’affichage du programme natif (`Scheduler/index.php`) et de la feuille d’officiels (`Tournament/ManStaffField.php`) sans jamais modifier ni altérer les tables natives d’Ianseo.

---

## Fonctionnalités principales

### 1. Import intelligent depuis Ianseo ou création de zéro
- **Importer / Fusionner depuis le programme natif Ianseo** :
  - Lit automatiquement les tables natives (`Scheduler`, `Session`, `DistanceInformation`, `FinSchedule`, `FinWarmup`, `Events`, `Entries`).
  - Rattache chaque activité (greffe, qualifications, échauffements, duels, podiums) au bon **Départ**, supprime les doublons de libellés et remonte proprement les catégories dans l’en-tête de chaque départ.
  - **3 modes d’import des duels** :
    - *Simplifiés* : regroupe par créneau horaire avec mention des matchs de classement (`+ Matchs de classement (places 5 à 16)`) et fusion `Finales Or & Bronze`.
    - *Phases principales uniquement* : conserve uniquement le tableau principal (`1/8`, `1/4`, `1/2`, `Finales`).
    - *Détaillés* : importe chaque phase et match de classement ligne par ligne.
  - **Échauffements duels (`Final/ManTraining.php`)** : case à cocher pour importer tous les échauffements de `FinWarmup` (même si `FwMatchTime` ne correspond pas à `FsScheduledTime`).
  - **Numéros de cibles automatiques** : récupère les cibles affectées aux finales (`Final/Individual/ManTarget.php` & `Final/Team/ManTarget.php`) et aux échauffements (`FinWarmup.FwTargets`) directement dans le champ *Catégories concernées* au format unifié `SFBB (cibles 1 à 4), SHBB (cibles 5 à 8)…` (ou `cible X` pour une cible unique), triées par numéro croissant.
- **Créer de zéro** : démarrage sur un programme vierge ou un modèle concours type, entièrement personnalisable.

### 2. Éditeur visuel complet
- Organisation claire **Journées › Départs / Blocs › Étapes**.
- Réorganisation rapide par **glisser-déposer** (`⋮⋮`), boutons de tri par heure, duplication et mise en valeur (**★**).
- Calcul automatique de l’heure de fin et de la durée.
- **Détection automatique des créneaux simultanés (`En parallèle`)** : lorsque plusieurs activités partagent le même créneau horaire (ex. *Huitièmes de finale* + *Échauffement duels* de `12:45` à `13:15`), elles sont reliées visuellement dans l’éditeur, l’aperçu et le PDF.
- **Blocs intercalaires Titre / Description (`+ Titre / Bloc texte`)** :
  - Insertion libre entre n’importe quelles lignes du programme (position préservée lors du tri).
  - **3 niveaux d’importance** : Titre principal (grand), Sous-titre (moyen), Discret / Encadré note + mise en valeur dorée optionnelle (**★**).
  - **Titre et description tous deux optionnels** (titre seul, description seule multi-lignes, ou les deux).
- **Aperçu en direct confortable** : bascule instantanée entre *Aperçu rapide (HTML)* et *Aperçu PDF réel* (chargé directement dans l’iframe via `Blob URL` sans ouvrir d’onglet), colonne de droite à défilement indépendant et panneau d’options repliable (**`▾ Replier`**) pour agrandir l’aperçu sur toute la hauteur de l’écran.

### 3. Export PDF multi-mises en page (En-tête officiel Ianseo)
- **Périmètres d’impression** :
  - Programme complet de toute la compétition
  - Programme complet avec **1 page par journée**
  - Programme complet avec **1 page par départ**
  - Une journée précise au choix
  - Un départ précis au choix
- **Styles & orientations** :
  - **Tableau structuré** (Portrait A4 ou Paysage A4)
  - **Timeline verticale** (frise chronologique avec cartes groupées côte à côte pour les créneaux en parallèle)
  - **Timeline horizontale** (frise en cartes de gauche à droite en format Paysage)
- **Densité & colonnes** :
  - **Standard** ou **Compact**
  - **1 colonne** ou **2 colonnes côte à côte** (idéal pour afficher deux départs sur la même page)
- **Regroupement & personnalisation** :
  - Par **Départ / Bloc** ou **Chronologique par journée**
  - **5 palettes visuelles** (Bleu FFTA/Ianseo, Ardoise, Vert Tir à l’Arc, Bordeaux/Or, Noir & Blanc imprimante laser)
  - Affichage optionnel de l’heure de fin, de la durée, des badges de type et des catégories
  - **Note répétée en bas de chaque page** (ex. *« Horaires indicatifs susceptibles d’être ajustés selon le déroulement de la compétition. »*)
  - Préréglages rapides en 1 clic et gestion anti-coupure de blocs / anti-en-têtes orphelins

### 4. Gestion des Officiels de la compétition & PDF Jury d’Appel
- **Onglet dédié « Officiels de la compétition »** :
  - **Import / Fusion depuis Ianseo** (`Tournament/ManStaffField.php` → tables `TournamentInvolved`, `InvolvedType` et `Countries` pour les clubs/comités) ou ajout/édition manuelle.
  - Liste des fonctions structurée selon les **4 catégories officielles Ianseo** : *Corps arbitral*, *Direction des tirs*, *Jury d’Appel* et *Organisation & Officiels techniques*.
  - **Affectation par départ** en 1 clic par pastilles (*Tous les départs* ou sélection de départs précis : Départ 1, Départ 2, Départ 3…), glisser-déposer (`⋮⋮`) et tri automatique par fonction.
- **PDF dédié « Officiels de la compétition »** (`pdf_officials.php`) :
  - **3 modes de regroupement** : *Par catégorie de fonction*, *Par fonction exacte* ou *Par Départ*.
  - Périmètre (*Toute la compétition*, *1 page par départ*, *Un seul départ*), Portrait/Paysage, Standard/Compact, 1 ou 2 colonnes côte à côte.
  - Affichage optionnel du **n° de licence**, du **club / comité** et de la colonne **Départ(s) affecté(s)**.
- **Bouton dédié « PDF Jury d’Appel »** : génère en un clic une feuille officielle `JURY D'APPEL` contenant uniquement les membres du Jury d’Appel (*Président(e)*, *Membre*, *Suppléant*) avec respect des options choisies.
- **Intégration optionnelle sur le PDF du Programme** :
  - Case à cocher pour afficher les officiels directement **dans chaque bloc Départ** (filtrés sur les officiels affectés à ce départ) ou en **bloc récapitulatif** (début ou fin de programme).
  - Sélection libre des fonctions à afficher sur le programme via pastilles (**Arbitres & Délégué technique** par défaut, plus raccourcis *Défaut*, *Tous*, *Aucun*).

---

## Installation

1. Copiez le dossier `ProgrammePlus` dans le répertoire des modules personnalisés d’Ianseo :
   ```text
   <Racine Ianseo>/Modules/Custom/ProgrammePlus/
   ```
2. Aucune création de table SQL ni configuration supplémentaire n’est requise :
   - Le menu est détecté automatiquement par `Common/Menu.php` via `menu.php`.
   - Les programmes enregistrés sont stockés par compétition (`TourId`) dans la table standard `ModulesParameters` d’Ianseo (et donc inclus dans les sauvegardes/exports de compétition).
   - Aucune dépendance externe (CDN) : fonctionne **100 % hors ligne** sur serveur Ianseo standalone.

---

## Utilisation

1. Ouvrez une compétition dans Ianseo.
2. Allez dans le menu **Modules › Programme amélioré (PDF)**.
3. Au premier chargement, le module pré-charge automatiquement le programme natif de la compétition (sans rien enregistrer tant que vous ne cliquez pas sur **Enregistrer**).
4. Ajustez le contenu dans l’onglet **Programme** et/ou gérez les officiels par départ dans l’onglet **Officiels de la compétition**, vérifiez dans l’aperçu puis cliquez sur **Ouvrir PDF Programme**, **Ouvrir PDF Officiels** ou **PDF Jury d’Appel**.

---

## Structure des fichiers

```text
ProgrammePlus/
├── menu.php          # Déclaration de l'entrée dans le menu Modules d'Ianseo
├── index.php         # Interface principale (onglets Programme & Officiels, options PDF, aperçus)
├── ajax.php          # Endpoint JSON (chargement, sauvegarde, import natif programme & officiels)
├── pdf.php           # Générateur PDF multi-mises en page du Programme
├── pdf_officials.php # Générateur PDF dédié aux Officiels et au Jury d'Appel
├── inc/
│   ├── lib.php       # Modèle de données, persistance ModulesParameters, importateurs natifs
│   └── pdf_base.php  # Classe PDF commune (en-tête & pied de page officiels Ianseo OrisPDF)
└── assets/
    ├── app.js        # Logique interactive des éditeurs et aperçus live (Vanilla JS)
    └── style.css     # Styles isolés (.pp-wrap) compatibles avec l'interface Ianseo
```

---

## Prérequis & Permissions

- **Ianseo** (PHP 7.4 / 8.x, TCPDF / `OrisPDF` inclus dans Ianseo).
- Droits Ianseo requis :
  - Lecture / impression PDF : `AclCompetition` (`cSchedule`, `AclReadOnly`)
  - Sauvegarde des modifications : `AclCompetition` (`cSchedule`, `AclReadWrite`)
