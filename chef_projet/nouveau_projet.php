<?php
session_start();
require_once '../config/connexion.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'chef_projet') {
    header('Location: ../auth/login.php');
    exit();
}

$message      = '';
$type_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code_projet    = $_POST['code_projet'] ?? '';
    $categorie      = $_POST['categorie'] ?? '';
    $titre          = $_POST['titre'] ?? '';
    $description    = $_POST['description'] ?? '';
    $localisation   = $_POST['localisation'] ?? '';
    $type           = $_POST['type'] ?? '';
    $priorite       = $_POST['priorite'] ?? '';
    $statut         = $_POST['statut'] ?? 'en_attente';
    $date_debut     = !empty($_POST['date_debut'])      ? $_POST['date_debut']      : null;
    $date_fin_prevue = !empty($_POST['date_fin_prevue']) ? $_POST['date_fin_prevue'] : null;
    $budget_prevu   = !empty($_POST['budget_prevu'])    ? (float)$_POST['budget_prevu'] : 0;

    $nom_prestataire  = $_POST['nom_prestataire'] ?? '';
    $ifu              = $_POST['ifu'] ?? '';
    $rccm             = $_POST['rccm'] ?? '';
    $domaine_activite = $_POST['domaine_activite'] ?? '';
    $telephone        = $_POST['telephone'] ?? '';
    $email            = $_POST['email'] ?? '';

    // Jalons soumis
    $phase_noms  = $_POST['phase_nom']  ?? [];
    $phase_poids = $_POST['phase_poids'] ?? [];

    // Filtrer les jalons vides
    $jalons_valides = [];
    for ($i = 0; $i < count($phase_noms); $i++) {
        $pnom   = trim($phase_noms[$i] ?? '');
        $ppoids = floatval($phase_poids[$i] ?? 0);
        if ($pnom !== '' && $ppoids > 0) {
            $jalons_valides[] = ['nom' => $pnom, 'poids' => $ppoids, 'ordre' => $i + 1];
        }
    }

    if (!empty($code_projet) && !empty($titre) && !empty($nom_prestataire) && !empty($ifu)) {
        if (empty($jalons_valides)) {
            $message      = "Veuillez définir au moins un jalon avec un poids valide.";
            $type_message = "warning";
        } else {
            $id_chef_projet = $_SESSION['id'] ?? null;
            try {
                $pdo->beginTransaction();

                $stmt_check = $pdo->prepare("SELECT id_prestataire FROM prestataires WHERE ifu = ?");
                $stmt_check->execute([$ifu]);
                $prestataire_existant = $stmt_check->fetch();

                if ($prestataire_existant) {
                    $id_prestataire = $prestataire_existant['id_prestataire'];
                } else {
                    $pdo->prepare("INSERT INTO prestataires (nom_prestataire, ifu, rccm, domaine_activite, telephone, email)
                                   VALUES (:nom, :ifu, :rccm, :domaine, :tel, :email)")
                        ->execute(['nom' => $nom_prestataire, 'ifu' => $ifu, 'rccm' => $rccm,
                                   'domaine' => $domaine_activite, 'tel' => $telephone, 'email' => $email]);
                    $id_prestataire = $pdo->lastInsertId();
                }

                $pdo->prepare("INSERT INTO projets (code_projet, categorie, titre, description, localisation, type, priorite, statut,
                               date_debut, date_fin_prevue, budget_prevu, id_chef_projet, id_prestataire, nom_prestataire)
                               VALUES (:code_projet, :categorie, :titre, :description, :localisation, :type, :priorite, :statut,
                               :date_debut, :date_fin_prevue, :budget_prevu, :id_chef_projet, :id_prestataire, :nom_prestataire)")
                    ->execute([
                        'code_projet' => $code_projet, 'categorie' => $categorie, 'titre' => $titre,
                        'description' => $description, 'localisation' => $localisation, 'type' => $type,
                        'priorite' => $priorite, 'statut' => $statut, 'date_debut' => $date_debut,
                        'date_fin_prevue' => $date_fin_prevue, 'budget_prevu' => $budget_prevu,
                        'id_chef_projet' => $id_chef_projet, 'id_prestataire' => $id_prestataire,
                        'nom_prestataire' => $nom_prestataire
                    ]);

                $id_projet_insere = $pdo->lastInsertId();

                // Enregistrement des jalons propres à ce projet
                $stmt_phase = $pdo->prepare("INSERT INTO projet_phases (id_projet, nom_phase, poids, ordre)
                                             VALUES (?, ?, ?, ?)");
                foreach ($jalons_valides as $jalon) {
                    $stmt_phase->execute([$id_projet_insere, $jalon['nom'], $jalon['poids'], $jalon['ordre']]);
                }

                $pdo->commit();

                $nom_chef = trim(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? ''));
                ajouterNotification($pdo, $_SESSION['id'],
                    "Nouveau projet : " . $titre,
                    "{$nom_chef} a créé un nouveau projet · " . count($jalons_valides) . " jalon(s) définis",
                    'creation');

                header("Location: upload_documents.php?id_projet=" . $id_projet_insere);
                exit();

            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $message      = "Erreur lors de l'enregistrement : " . $e->getMessage();
                $type_message = "danger";
            }
        }
    } else {
        $message      = "Veuillez remplir tous les champs obligatoires (*).";
        $type_message = "warning";
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nouveau Projet | DSI PAC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css?v=3">
    <link rel="stylesheet" href="../assets/css/sidebar.css?v=3">
</head>
<body>

<button class="sidebar-toggler" id="sidebarToggler"><i class="bi bi-list"></i></button>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<nav class="sidebar">
    <div class="sidebar-logo-area">
        <img src="../assets/image/logo-pac.jpeg" alt="Logo PAC" class="sidebar-logo">
        <div class="sidebar-brand">
            <span class="sidebar-brand-name">PAC</span>
            <span class="sidebar-brand-role">Chef de Projet</span>
        </div>
    </div>
    <div class="sidebar-nav">
        <a href="dashboard.php" class="sidebar-link">
            <i class="bi bi-grid-fill s-icon"></i>
            <span class="s-label">Tableau de bord</span>
        </a>
        <a href="nouveau_projet.php" class="sidebar-link active">
            <i class="bi bi-folder-plus s-icon"></i>
            <span class="s-label">Nouveau Projet</span>
            <span class="active-dot"></span>
        </a>
        <a href="mettre_a_jour_evolution.php" class="sidebar-link">
            <i class="bi bi-pencil-square s-icon"></i>
            <span class="s-label">Évaluation</span>
        </a>
        <a href="historique_evolution.php" class="sidebar-link">
            <i class="bi bi-clock-history s-icon"></i>
            <span class="s-label">Historique Évolutions</span>
        </a>
    </div>
    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="sidebar-avatar"><?= strtoupper(substr($_SESSION['prenom'] ?? 'C', 0, 1) . substr($_SESSION['nom'] ?? 'P', 0, 1)) ?></div>
            <span class="sidebar-user-name"><?= htmlspecialchars(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? '')) ?></span>
        </div>
        <a href="../auth/logout.php" class="btn-logout">
            <i class="bi bi-box-arrow-right"></i> Déconnexion
        </a>
    </div>
</nav>

<main class="main-content p-4">

    <div class="page-header">
        <h1 class="page-title">Nouveau Projet d'Infrastructure</h1>
        <p class="page-sub">Enregistrez un nouveau projet et définissez ses jalons d'avancement.</p>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?= $type_message ?> mb-4">
            <i class="bi bi-<?= $type_message === 'danger' ? 'exclamation-triangle-fill' : 'exclamation-circle' ?>"></i>
            <?= $message ?>
        </div>
    <?php endif; ?>

    <form action="nouveau_projet.php" method="POST" style="display:flex;flex-direction:column;gap:20px;">

        <!-- Volet 1 -->
        <div class="form-section">
            <div class="form-section-header">
                <i class="bi bi-file-earmark-text-fill"></i> Volet 1 — Identification du Projet
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Code Projet <span style="color:var(--red);">*</span></label>
                    <input type="text" class="form-control" name="code_projet" placeholder="Ex: PRJ-2026-001" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Catégorie</label>
                    <select class="form-select" name="categorie">
                        <option value="Infrastructure">Projet d'Infrastructure</option>
                        <option value="Attribution">Projet d'Attribution</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Intitulé / Titre <span style="color:var(--red);">*</span></label>
                    <input type="text" class="form-control" name="titre" placeholder="Nom complet du projet" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Type technique</label>
                    <input type="text" class="form-control" name="type" placeholder="Ex: Réseau, Génie Civil">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Localisation</label>
                    <input type="text" class="form-control" name="localisation" placeholder="Ex: Zone Nord-Quai 5">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Priorité</label>
                    <select class="form-select" name="priorite">
                        <option value="Faible">Faible</option>
                        <option value="Moyenne" selected>Moyenne</option>
                        <option value="Haute">Haute</option>
                        <option value="Critique">Critique</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Description détaillée</label>
                    <textarea class="form-control" name="description" rows="3" placeholder="Objectifs et périmètre du projet..."></textarea>
                </div>
            </div>
        </div>

        <!-- Volet 2 -->
        <div class="form-section">
            <div class="form-section-header">
                <i class="bi bi-building-fill"></i> Volet 2 — Informations du Prestataire
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Nom du Prestataire <span style="color:var(--red);">*</span></label>
                    <input type="text" class="form-control" name="nom_prestataire" placeholder="Raison Sociale" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Numéro IFU <span style="color:var(--red);">*</span></label>
                    <input type="text" class="form-control" name="ifu" placeholder="Identifiant Fiscal Unique" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">N° RCCM</label>
                    <input type="text" class="form-control" name="rccm" placeholder="Registre de Commerce">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Domaine d'Activité</label>
                    <input type="text" class="form-control" name="domaine_activite" placeholder="Ex: BTP, IT">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Téléphone Contact</label>
                    <input type="tel" class="form-control" name="telephone" placeholder="+229 XX XX XX XX">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Adresse Email</label>
                    <input type="email" class="form-control" name="email" placeholder="contact@entreprise.com">
                </div>
            </div>
        </div>

        <!-- Volet 3 -->
        <div class="form-section">
            <div class="form-section-header">
                <i class="bi bi-calendar-check-fill"></i> Volet 3 — Planification & Budget
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Budget Prévu (FCFA)</label>
                    <input type="number" step="0.01" class="form-control" name="budget_prevu" placeholder="Montant estimé">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Date de Début</label>
                    <input type="date" class="form-control" name="date_debut">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Date de Fin Prévue</label>
                    <input type="date" class="form-control" name="date_fin_prevue">
                </div>
            </div>
        </div>

        <!-- Volet 4 — Jalons -->
        <div class="form-section">
            <div class="form-section-header">
                <i class="bi bi-diagram-3-fill"></i> Volet 4 — Jalons d'Avancement du Projet
            </div>

            <div style="margin-bottom:16px;">
                <p style="font-size:0.875rem;color:var(--t-secondary);margin-bottom:12px;">
                    Définissez les phases propres à ce projet. Le taux d'avancement sera calculé automatiquement
                    selon les jalons complétés. <strong>La somme des poids doit être égale à 100%.</strong>
                </p>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <span style="font-size:0.8125rem;color:var(--t-muted);">Charger un modèle standard :</span>
                    <button type="button" class="btn btn-sm btn-outline" onclick="chargerTemplate('infrastructure')">
                        <i class="bi bi-building"></i> Infrastructure / Construction
                    </button>
                    <button type="button" class="btn btn-sm btn-outline" onclick="chargerTemplate('attribution')">
                        <i class="bi bi-file-earmark-check"></i> Attribution de marché
                    </button>
                </div>
            </div>

            <!-- En-tête des colonnes -->
            <div class="row g-2 mb-2" style="padding:0 4px;">
                <div class="col-7"><span style="font-size:0.75rem;font-weight:700;color:var(--t-muted);text-transform:uppercase;letter-spacing:.6px;">Intitulé du jalon</span></div>
                <div class="col-3"><span style="font-size:0.75rem;font-weight:700;color:var(--t-muted);text-transform:uppercase;letter-spacing:.6px;">Poids (%)</span></div>
                <div class="col-2"></div>
            </div>

            <!-- Lignes de jalons -->
            <div id="jalonsContainer" style="display:flex;flex-direction:column;gap:8px;">
                <!-- Ligne vide par défaut -->
                <div class="jalon-row row g-2 align-items-center">
                    <div class="col-7">
                        <input type="text" name="phase_nom[]" class="form-control" placeholder="Ex: Études préliminaires & conception">
                    </div>
                    <div class="col-3">
                        <input type="number" name="phase_poids[]" class="form-control phase-poids" min="1" max="100" placeholder="10" onchange="recalcTotal()">
                    </div>
                    <div class="col-2">
                        <button type="button" class="btn btn-sm btn-ghost" onclick="supprimerJalon(this)" title="Supprimer">
                            <i class="bi bi-trash3" style="color:var(--red);"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Actions + total -->
            <div style="display:flex;align-items:center;justify-content:space-between;margin-top:14px;flex-wrap:wrap;gap:10px;">
                <button type="button" class="btn btn-sm btn-outline" onclick="ajouterJalon()">
                    <i class="bi bi-plus-circle"></i> Ajouter un jalon
                </button>
                <div id="totalBlock" style="display:flex;align-items:center;gap:10px;">
                    <span style="font-size:0.8125rem;color:var(--t-muted);">Total :</span>
                    <span id="totalPoids" style="font-size:1.1rem;font-weight:800;color:var(--t-primary);">0%</span>
                    <span id="totalBadge" class="badge-pill bp-gray"><span class="dot"></span>À définir</span>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-3">
            <a href="dashboard.php" class="btn btn-outline">Annuler</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> Valider et Enregistrer
            </button>
        </div>

    </form>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sidebar.js"></script>
<script>
const TEMPLATES = {
    infrastructure: [
        { nom: "Études préliminaires & conception", poids: 10 },
        { nom: "Dossier d'appel d'offres & attribution du marché", poids: 5 },
        { nom: "Mobilisation & installation de chantier", poids: 10 },
        { nom: "Gros œuvre / Travaux principaux", poids: 35 },
        { nom: "Second œuvre & équipements", poids: 20 },
        { nom: "Finitions & aménagements", poids: 10 },
        { nom: "Réception provisoire & levée des réserves", poids: 7 },
        { nom: "Réception définitive & clôture administrative", poids: 3 }
    ],
    attribution: [
        { nom: "Identification du besoin & cahier des charges", poids: 15 },
        { nom: "Lancement de l'appel d'offres", poids: 10 },
        { nom: "Réception & analyse des offres", poids: 20 },
        { nom: "Négociation & sélection du prestataire", poids: 15 },
        { nom: "Rédaction & signature du contrat", poids: 15 },
        { nom: "Suivi & contrôle de l'exécution du marché", poids: 15 },
        { nom: "Réception & validation des livrables", poids: 10 }
    ]
};

function creerLigneJalon(nom, poids) {
    const div = document.createElement('div');
    div.className = 'jalon-row row g-2 align-items-center';
    div.innerHTML = `
        <div class="col-7">
            <input type="text" name="phase_nom[]" class="form-control" placeholder="Ex: Études préliminaires" value="${nom}">
        </div>
        <div class="col-3">
            <input type="number" name="phase_poids[]" class="form-control phase-poids" min="1" max="100" placeholder="10" value="${poids}" onchange="recalcTotal()">
        </div>
        <div class="col-2">
            <button type="button" class="btn btn-sm btn-ghost" onclick="supprimerJalon(this)" title="Supprimer">
                <i class="bi bi-trash3" style="color:var(--red);"></i>
            </button>
        </div>
    `;
    return div;
}

function ajouterJalon(nom = '', poids = '') {
    document.getElementById('jalonsContainer').appendChild(creerLigneJalon(nom, poids));
    recalcTotal();
}

function supprimerJalon(btn) {
    const rows = document.querySelectorAll('.jalon-row');
    if (rows.length <= 1) { alert('Il faut au moins un jalon.'); return; }
    btn.closest('.jalon-row').remove();
    recalcTotal();
}

function chargerTemplate(type) {
    if (!TEMPLATES[type]) return;
    const container = document.getElementById('jalonsContainer');
    container.innerHTML = '';
    TEMPLATES[type].forEach(j => container.appendChild(creerLigneJalon(j.nom, j.poids)));
    recalcTotal();
}

function recalcTotal() {
    const inputs = document.querySelectorAll('.phase-poids');
    let total = 0;
    inputs.forEach(i => { total += parseFloat(i.value) || 0; });
    total = Math.round(total * 100) / 100;

    document.getElementById('totalPoids').textContent = total + '%';
    const badge = document.getElementById('totalBadge');
    badge.innerHTML = '';
    const dot = document.createElement('span'); dot.className = 'dot';
    badge.appendChild(dot);

    if (Math.abs(total - 100) < 0.5) {
        badge.className = 'badge-pill bp-green';
        badge.appendChild(document.createTextNode('Parfait'));
    } else if (total > 100) {
        badge.className = 'badge-pill bp-red';
        badge.appendChild(document.createTextNode('Dépasse 100%'));
    } else {
        badge.className = 'badge-pill bp-yellow';
        badge.appendChild(document.createTextNode('Incomplet'));
    }
}

// Calcul initial
recalcTotal();
</script>
<?php include '../includes/notif_bell.php'; ?>
</body>
</html>

